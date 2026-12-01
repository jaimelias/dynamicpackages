(() => {
    'use strict';

    const instances = new WeakMap();
    const forms = new WeakMap();
    const messages = window.dyTableMessages;
    const selector = '[data-dy-table]';
    const field = index => `c${index}`;
    const isFormula = value => typeof value === 'string' && value.startsWith('=');
    const rowHeight = 40;
    let activeTable = null;

    const setActiveTable = table => {
        if (table === activeTable) return;
        activeTable?.classList.remove('dy-table-active');
        activeTable = table;
        activeTable?.classList.add('dy-table-active');
    };

    const trackActiveTable = event => {
        if (!(event.target instanceof Element)) return;
        // These controls belong to the current grid but are rendered outside it.
        if (event.target.closest('#dy-table-datepickers, .tabulator-menu')) return;
        const table = event.target.closest(selector);
        setActiveTable(table && instances.has(table) ? table : null);
    };

    const parseObject = value => {
        try {
            const data = JSON.parse(value);
            if (Array.isArray(data) && data.length === 0) return {};
            return data && typeof data === 'object' && !Array.isArray(data) ? data : null;
        } catch {
            return null;
        }
    };

    const read = textarea => {
        const value = textarea.value;
        if (!value.trim()) return {};

        const data = parseObject(value);
        if (data || !value.includes('&')) return data;

        // Older saves HTML-escaped the complete JSON document.
        const decoder = document.createElement('textarea');
        decoder.innerHTML = value.replaceAll('<', '&lt;');
        return parseObject(decoder.value);
    };

    const update = (textarea, change) => {
        const data = read(textarea);
        if (!data) return false;

        const before = JSON.stringify(data);
        change(data);
        const after = JSON.stringify(data);
        if (before !== after) textarea.value = after;
        return true;
    };

    const configure = (element, config) => {
        element.id = config.container;
        element.dataset.dyTable = JSON.stringify(config);
        element.classList.add('dy-table');
        return element;
    };

    const resizeRows = (rows, count, types) => Array.from({length: count}, (_, index) => (
        Array.isArray(rows[index]) ? rows[index].slice() : types.map(type => type === 'checkbox' ? false : '')
    ));

    const toObjects = (rows, types) => rows.map((row, index) => {
        const result = {index, original: row};
        types.forEach((_, column) => { result[field(column)] = row[column]; });
        return result;
    });

    const toArrays = (rows, types) => rows.map(row => {
        const result = row.original.slice();
        // Keep short legacy rows and any extra columns that the editor does not display.
        types.forEach((_, column) => {
            if (row[field(column)] !== undefined) result[column] = row[field(column)];
        });
        return result;
    });

    const normalize = (value, type, dropdown) => {
        if (value === '' || value === null) return value;
        if (isFormula(value) && ['text', 'numeric', 'currency'].includes(type)) return value;
        if (type === 'numeric' || type === 'currency') {
            if (typeof value === 'string' && !value.trim()) return '';
            const number = Number(value);
            return Number.isFinite(number) ? number : undefined;
        }
        if (type === 'date') {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return undefined;
            const date = new Date(`${value}T00:00:00Z`);
            return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value ? value : undefined;
        }
        if (type === 'dropdown') return dropdown.includes(String(value)) ? String(value) : undefined;
        if (type === 'checkbox') {
            if ([true, 'true', 'TRUE', '1', 1].includes(value)) return true;
            if ([false, 'false', 'FALSE', '0', 0].includes(value)) return false;
            return undefined;
        }
        return value;
    };

    const validDateRanges = (row, ranges) => ranges.every(([from, to]) => {
        const start = row[field(from)];
        const end = row[field(to)];
        return !start || !end || start <= end;
    });

    const evaluate = rows => {
        if (!rows.some(row => row.some(isFormula))) return rows;
        if (!window.dyTableFormulaEngine) return null;

        // The previous editor saved the calculated values returned by Handsontable.getData().
        let engine;
        try {
            engine = window.dyTableFormulaEngine.buildFromArray(rows, {licenseKey: 'gpl-v3'});
            const values = engine.getSheetValues(0);
            let valid = true;
            const result = rows.map((row, y) => row.map((value, x) => {
                if (!isFormula(value)) return value;
                const calculated = values[y]?.[x];
                if (calculated === undefined || (calculated !== null && typeof calculated === 'object')) valid = false;
                return calculated;
            }));
            return valid ? result : null;
        } catch {
            return null;
        } finally {
            engine?.destroy();
        }
    };

    const showMessage = (element, message) => {
        let notice = element.nextElementSibling;
        if (!notice?.classList.contains('dy-table-message')) {
            if (!message) return;
            notice = document.createElement('p');
            notice.className = 'dy-table-message';
            notice.setAttribute('role', 'alert');
            element.after(notice);
        }
        if (message) notice.textContent = message;
        else notice.remove();
    };

    const flush = element => {
        const state = instances.get(element);
        if (!state) return true;
        state.finishDateEdit?.();
        const input = document.activeElement;
        const cell = state.editingCell?.getElement();
        if (cell?.contains(input)) input.blur();
        // Tabulator may complete an unchanged edit without emitting cellEdited.
        if (!cell?.classList.contains('tabulator-editing')) state.editingCell = null;
        return !state.editingCell && state.valid;
    };

    const trackForm = (form, element) => {
        if (!form) return;
        if (!forms.has(form)) {
            const grids = new Set();
            form.addEventListener('submit', event => {
                const valid = [...grids].map(flush).every(Boolean);
                if (!valid) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            }, true);
            forms.set(form, grids);
        }
        forms.get(form).add(element);
    };

    const mount = (element, {prepareRows = rows => rows} = {}) => {
        if (!element || instances.has(element)) return;
        if (!window.Tabulator) {
            showMessage(element, messages.unavailable);
            return;
        }

        const {container, textarea: name, max, headers, type: types, dropdown = [], dateRanges = [], disabled} = JSON.parse(element.dataset.dyTable);
        const textarea = document.getElementById(name);
        const countField = document.getElementById(max);
        if (!textarea || !countField) return;

        const data = read(textarea);
        let savedRows = data?.[container];
        // Older grids could save a flat array of empty cells instead of a row matrix.
        if (Array.isArray(savedRows) && savedRows.every(value => value === null || value === '')) savedRows = [];
        if (!data || (Object.hasOwn(data, container) && (!Array.isArray(savedRows) || !savedRows.every(Array.isArray)))) {
            showMessage(element, messages.invalidData);
            return;
        }

        const getCount = () => Math.max(0, Number.parseInt(countField.value, 10) || 0);
        const readOnly = disabled === 'disabled' || disabled === true;
        const choices = dropdown.map(String);
        const columnIndexes = new Map(types.map((_, index) => [field(index), index]));
        const state = {form: textarea.form, countField, editingCell: null, valid: true};
        let count = getCount();
        let batching = false;
        let ready = false;
        let selectedCell;
        const undoStack = [];
        const redoStack = [];
        const initialRows = prepareRows(resizeRows(savedRows ?? [], count, types));
        let computed = evaluate(initialRows);

        const setSaveLock = locked => {
            if (Boolean(state.saveLocked) === locked) return;
            const editor = window.wp?.data?.dispatch('core/editor');
            const action = locked ? 'lockPostSaving' : 'unlockPostSaving';
            editor?.[action]?.(`dy-table-${container}`);
            state.saveLocked = locked;
        };
        state.setSaveLock = setSaveLock;

        const sync = rows => {
            computed = evaluate(toArrays(rows, types));
            state.valid = computed !== null && update(textarea, current => { current[container] = computed; });
            setSaveLock(!state.valid);
            showMessage(element, state.valid ? '' : (computed === null ? messages.invalidFormula : messages.invalidData));
            if (ready && rows.some(row => types.some((_, index) => isFormula(row[field(index)])))) table.redraw(true);
            return state.valid;
        };

        const dateEditor = (cell, onRendered, success, cancel) => {
            if (typeof window.jQuery?.fn.pickadate !== 'function') {
                showMessage(element, messages.unavailable);
                return false;
            }

            let popup = document.getElementById('dy-table-datepickers');
            if (!popup) {
                popup = document.createElement('div');
                popup.id = 'dy-table-datepickers';
                document.body.append(popup);
            }

            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'datepicker dy-table-date-editor';
            input.value = cell.getValue() ?? '';
            input.setAttribute('aria-label', cell.getColumn().getDefinition().title);
            let picker;
            let finished = false;
            const cleanup = () => {
                finished = true;
                state.finishDateEdit = null;
                state.cleanupDateEdit = null;
                // Let Pickadate finish its current select/close callback before destroying it.
                queueMicrotask(() => picker?.stop());
            };
            const finish = (commit = true) => {
                if (finished) return;
                const value = picker?.get('select', 'yyyy-mm-dd') ?? input.value;
                cleanup();
                if (commit) success(value);
                else cancel();
            };
            state.finishDateEdit = () => finish();
            state.cleanupDateEdit = cleanup;
            input.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    finish(false);
                }
                if (event.key === 'Tab') finish();
            });
            input.addEventListener('blur', () => {
                if (!picker?.get('open')) finish();
            });
            const bounds = {};
            const column = columnIndexes.get(cell.getField());
            const row = cell.getRow().getData();
            for (const [from, to] of dateRanges) {
                const limit = column === to ? row[field(from)] : column === from ? row[field(to)] : null;
                if (!limit || normalize(limit, 'date', choices) === undefined) continue;
                const [year, month, day] = limit.split('-').map(Number);
                bounds[column === to ? 'min' : 'max'] = [year, month - 1, day];
            }
            onRendered(() => {
                picker = window.jQuery(input).pickadate({
                    format: 'yyyy-mm-dd',
                    // Locales may define formatSubmit; the grid already owns form serialization.
                    formatSubmit: false,
                    firstDay: 1,
                    container: '#dy-table-datepickers',
                    ...bounds,
                    onSet: context => {
                        if ('select' in context || 'clear' in context) finish();
                    },
                    onClose: () => queueMicrotask(() => finish(false)),
                }).pickadate('picker');
                input.focus();
                picker.open();
            });
            return input;
        };

        const cols = headers.map((header, index) => {
            const type = types[index];
            const col = {
                title: header,
                titleFormatter: () => document.createTextNode(header),
                field: field(index),
                minWidth: {date: 120, checkbox: 100, numeric: 100, currency: 110, dropdown: 100, readonly: 160}[type] ?? 140,
                widthGrow: type === 'checkbox' ? 0 : type === 'text' ? 2 : 1,
                hozAlign: type === 'checkbox' ? 'center' : ['numeric', 'currency'].includes(type) ? 'right' : 'left',
                vertAlign: 'middle',
                formatter: cell => {
                    const raw = cell.getValue();
                    const value = isFormula(raw) ? (computed?.[cell.getRow().getIndex()]?.[index] ?? raw) : raw;
                    if (type === 'checkbox') {
                        const label = document.createElement('label');
                        label.className = 'dy-table-checkbox';
                        const input = document.createElement('input');
                        input.type = 'checkbox';
                        input.checked = normalize(value, type, choices) === true;
                        input.disabled = readOnly;
                        input.setAttribute('aria-label', `${header}, ${messages.row} ${cell.getRow().getPosition()}`);
                        // Only the checkbox toggles; the rest of the cell remains a range-selection target.
                        for (const eventName of ['mousedown', 'click', 'dblclick']) {
                            label.addEventListener(eventName, event => event.stopPropagation());
                        }
                        input.addEventListener('keydown', event => {
                            if (event.key === ' ') event.stopPropagation();
                        });
                        input.addEventListener('change', () => {
                            if (readOnly) return;
                            applyRangeChanges([[cell, input.checked]]);
                            cell.getElement().querySelector('input')?.focus({preventScroll: true});
                        });
                        label.append(input);
                        return label;
                    }
                    if (type === 'currency' && value !== null && String(value).trim() && Number.isFinite(Number(value))) {
                        return document.createTextNode(Number(value).toFixed(2));
                    }
                    return document.createTextNode(value ?? '');
                },
            };
            if (readOnly || type === 'readonly') return col;

            col.editor = {date: dateEditor, dropdown: 'list', checkbox: false}[type] ?? 'input';
            col.contextMenu = [
                {label: messages.edit, action: (_, cell) => window.requestAnimationFrame(() => {
                    if (type === 'checkbox') cell.getElement().querySelector('input')?.focus();
                    else cell.edit();
                })},
                {label: messages.undo, action: () => changeHistory(undoStack, redoStack, 'before')},
                {label: messages.redo, action: () => changeHistory(redoStack, undoStack, 'after')},
            ];
            if (type === 'dropdown') col.editorParams = {values: choices};
            col.validator = (cell, value) => normalize(value, type, choices) !== undefined
                && validDateRanges({...cell.getRow().getData(), [field(index)]: value}, dateRanges);
            col.mutatorEdit = value => normalize(value, type, choices);
            return col;
        });

        const getRangeCells = () => {
            // Tabulator returns a row matrix; range writes need individual cell components.
            const cells = table.getRanges()[0]?.getCells().flat() ?? (selectedCell ? [selectedCell] : []);
            return cells.filter(cell => columnIndexes.has(cell.getField()));
        };

        const getCellType = cell => types[columnIndexes.get(cell.getField())];

        const recordHistory = changes => {
            if (!changes.length) return;
            undoStack.push(changes);
            redoStack.length = 0;
        };

        const historyChange = (cell, before, after) => ({
            row: cell.getRow().getIndex(), field: cell.getField(), before, after,
        });

        const writeChanges = changes => {
            batching = true;
            try {
                changes.forEach(([cell, value]) => cell.setValue(value));
            } finally {
                batching = false;
            }
            sync(table.getData());
        };

        // Store whole user actions so range undo never exposes a half-restored date pair.
        const changeHistory = (source, destination, valueKey) => {
            if (readOnly) return;
            state.editingCell?.cancelEdit();
            const changes = source.pop();
            if (!changes) return;
            const focused = document.activeElement;
            const focusedCell = focused?.matches('input[type="checkbox"]') ? focused.closest('.tabulator-cell') : null;
            const checkbox = focusedCell && changes.find(change => table.getRow(change.row).getCell(change.field).getElement() === focusedCell);
            writeChanges(changes.map(change => [table.getRow(change.row).getCell(change.field), change[valueKey]]));
            destination.push(changes);
            if (checkbox) table.getRow(checkbox.row).getCell(checkbox.field).getElement().querySelector('input')?.focus({preventScroll: true});
        };

        const historyKeydown = event => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey
                || event.target.closest('.tabulator-editing, textarea, select, [contenteditable], input:not([type="checkbox"])')) return;
            const key = event.key.toLowerCase();
            if (key !== 'z' && key !== 'y') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            if (key === 'y' || event.shiftKey) changeHistory(redoStack, undoStack, 'after');
            else changeHistory(undoStack, redoStack, 'before');
        };

        // The pinned Tabulator's native range writes bypass editor validation and read-only columns.
        const applyRangeChanges = changes => {
            if (changes.some(([, value]) => value === undefined)) {
                showMessage(element, messages.invalidPaste);
                return [];
            }
            // Validate the complete pasted result, not intermediate cell-by-cell updates.
            const proposed = new Map();
            for (const [cell, value] of changes) {
                const row = cell.getRow();
                const index = row.getIndex();
                if (!proposed.has(index)) proposed.set(index, {...row.getData()});
                proposed.get(index)[cell.getField()] = value;
            }
            if ([...proposed.values()].some(row => !validDateRanges(row, dateRanges))) {
                showMessage(element, messages.invalidDateRange);
                return [];
            }
            const edits = changes.filter(([cell, value]) => !Object.is(cell.getValue(), value));
            if (!edits.length) return [];

            recordHistory(edits.map(([cell, value]) => historyChange(cell, cell.getValue(), value)));
            writeChanges(edits);
            return [...new Set(edits.map(([cell]) => cell.getRow()))];
        };

        const paste = rows => {
            if (readOnly || !rows.length) return [];
            let targets = getRangeCells();
            if (!targets.length) return [];

            const startRow = targets[0].getRow().getIndex();
            const startColumn = columnIndexes.get(targets[0].getField());
            if (targets.length === 1) {
                // A single selected cell is the anchor for the entire pasted block.
                targets = [];
                const rowEnd = Math.min(count, startRow + rows.length);
                const columnEnd = Math.min(types.length, startColumn + rows[0].length);
                for (let row = startRow; row < rowEnd; row++) {
                    const destination = table.getRow(row);
                    if (!destination) break;
                    for (let column = startColumn; column < columnEnd; column++) {
                        targets.push(destination.getCell(field(column)));
                    }
                }
            }

            // A larger selection is the destination rectangle. Repeat shorter clipboard data to fill it.
            const changes = targets.filter(cell => getCellType(cell) !== 'readonly').map(cell => {
                const y = cell.getRow().getIndex() - startRow;
                const x = columnIndexes.get(cell.getField()) - startColumn;
                const row = rows[y % rows.length];
                return [cell, normalize(row[x % row.length], getCellType(cell), choices)];
            });
            return applyRangeChanges(changes);
        };

        const clearRange = event => {
            if (!['Backspace', 'Delete'].includes(event.key) || event.defaultPrevented
                || event.ctrlKey || event.metaKey || event.altKey
                || event.target.closest('.tabulator-editing, input, textarea, select, [contenteditable]')) return;

            const cells = getRangeCells().filter(cell => getCellType(cell) !== 'readonly');
            if (!cells.length) return;
            event.preventDefault();
            event.stopPropagation();
            applyRangeChanges(cells.map(cell => [cell, getCellType(cell) === 'checkbox' ? false : '']));
        };

        const table = new window.Tabulator(element, {
            data: toObjects(initialRows, types),
            columns: cols,
            rowHeader: {
                formatter: 'rownum', cssClass: 'range-header-col', editor: false,
                frozen: true, resizable: false, hozAlign: 'center', width: 43,
            },
            columnDefaults: {headerSort: false, headerHozAlign: 'center', resizable: 'header'},
            index: 'index',
            layout: 'fitColumns',
            // Let Tabulator include wrapped headers and scrollbars in short grids.
            maxHeight: 525,
            rowHeight,
            movableRows: false,
            movableColumns: false,
            history: false,
            keybindings: {undo: false, redo: false},
            editTriggerEvent: 'dblclick',
            selectableRows: false,
            selectableRange: 1,
            selectableRangeColumns: true,
            selectableRangeRows: true,
            selectableRangeAutoFocus: false,
            selectableRangeClearCells: false,
            clipboard: readOnly ? 'copy' : true,
            clipboardCopyStyled: false,
            clipboardCopyRowRange: 'range',
            clipboardCopyConfig: {columnHeaders: false, rowHeaders: false},
            clipboardPasteParser: value => value.replace(/\r\n?/g, '\n').replace(/\n$/, '').split('\n').map(row => row.split('\t')),
            clipboardPasteAction: paste,
        });
        const redrawVisibleTable = () => {
            if (instances.has(element) && element.offsetWidth && table.getData().length && !element.querySelector('.tabulator-row')) {
                table.redraw(true);
            }
        };
        table.on('tableBuilt', () => {
            ready = true;
            window.requestAnimationFrame(redrawVisibleTable);
            if (window.IntersectionObserver) {
                state.visibility = new window.IntersectionObserver(entries => {
                    if (entries.some(entry => entry.isIntersecting)) redrawVisibleTable();
                });
                state.visibility.observe(element);
            }
        });
        table.on('cellClick', (_, cell) => { selectedCell = cell; });
        table.on('cellEditing', cell => { state.editingCell = cell; });
        table.on('cellEdited', cell => {
            if (!batching && !readOnly && !Object.is(cell.getOldValue(), cell.getValue())) {
                recordHistory([historyChange(cell, cell.getOldValue(), cell.getValue())]);
            }
            state.cleanupDateEdit?.();
            state.editingCell = null;
        });
        table.on('cellEditCancelled', () => {
            state.cleanupDateEdit?.();
            state.editingCell = null;
            setSaveLock(!state.valid);
            if (state.valid) showMessage(element, '');
        });
        table.on('validationFailed', () => {
            setSaveLock(true);
            showMessage(element, messages.invalidCell);
        });
        table.on('dataChanged', rows => { if (ready && !batching && !readOnly) sync(rows); });

        state.table = table;
        if (!readOnly) {
            element.addEventListener('keydown', historyKeydown, true);
            state.historyKeydown = historyKeydown;
            element.addEventListener('keydown', clearRange, true);
            state.clearRange = clearRange;
        }
        state.resize = () => {
            const nextCount = getCount();
            if (!ready || readOnly || count === nextCount) return;
            if (!flush(element)) {
                countField.value = String(count);
                return;
            }
            const rows = toObjects(prepareRows(resizeRows(toArrays(table.getData(), types), nextCount, types)), types);
            count = nextCount;
            selectedCell = undefined;
            undoStack.length = 0;
            redoStack.length = 0;
            table.replaceData(rows);
            sync(rows);
        };
        instances.set(element, state);
        trackForm(state.form, element);
        countField.addEventListener('change', state.resize);
    };

    const mountAll = (root = document) => {
        if (root.matches?.(selector)) mount(root);
        root.querySelectorAll(selector).forEach(element => mount(element));
    };

    const destroy = element => {
        const state = instances.get(element);
        if (!state) return;
        if (activeTable === element) setActiveTable(null);
        state.cleanupDateEdit?.();
        state.setSaveLock(false);
        state.visibility?.disconnect();
        if (state.historyKeydown) element.removeEventListener('keydown', state.historyKeydown, true);
        if (state.clearRange) element.removeEventListener('keydown', state.clearRange, true);
        state.countField.removeEventListener('change', state.resize);
        forms.get(state.form)?.delete(element);
        state.table.destroy();
        instances.delete(element);
    };

    document.addEventListener('pointerdown', trackActiveTable, true);
    document.addEventListener('focusin', trackActiveTable, true);

    window.dyTables = {configure, destroy, flush, mount, mountAll, read, update};
})();
