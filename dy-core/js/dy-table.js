(() => {
    'use strict';

    const instances = new WeakMap();
    const forms = new WeakMap();
    const messages = window.dyTableMessages;
    const selector = '[data-dy-table]';
    const field = index => `c${index}`;
    const isFormula = value => typeof value === 'string' && value.startsWith('=');
    const rowHeight = 29;
    const gridHeight = count => Math.min(525, 34 + count * rowHeight);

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

        const {container, textarea: name, max, headers, type: types, dropdown = [], disabled} = JSON.parse(element.dataset.dyTable);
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

        const cols = headers.map((header, index) => {
            const type = types[index];
            const col = {
                title: header,
                titleFormatter: () => document.createTextNode(header),
                field: field(index),
                minWidth: 75,
                formatter: cell => {
                    const raw = cell.getValue();
                    const value = isFormula(raw) ? (computed?.[cell.getRow().getIndex()]?.[index] ?? raw) : raw;
                    if (type === 'checkbox') return document.createTextNode(normalize(value, type, choices) === true ? '☑' : '☐');
                    if (type === 'currency' && value !== null && String(value).trim() && Number.isFinite(Number(value))) {
                        return document.createTextNode(Number(value).toFixed(2));
                    }
                    return document.createTextNode(value ?? '');
                },
            };
            if (readOnly || type === 'readonly') return col;

            col.editor = {date: 'date', dropdown: 'list', checkbox: 'tickCross'}[type] ?? 'input';
            col.contextMenu = [
                {label: messages.edit, action: (_, cell) => window.requestAnimationFrame(() => cell.edit())},
                {label: messages.undo, action: () => table.undo()},
                {label: messages.redo, action: () => table.redo()},
            ];
            if (type === 'dropdown') col.editorParams = {values: choices};
            col.validator = (_, value) => normalize(value, type, choices) !== undefined;
            col.mutatorEdit = value => normalize(value, type, choices);
            return col;
        });

        const getRangeCells = () => {
            // Tabulator returns a row matrix; range writes need individual cell components.
            const cells = table.getRanges()[0]?.getCells().flat() ?? (selectedCell ? [selectedCell] : []);
            return cells.filter(cell => columnIndexes.has(cell.getField()));
        };

        const getCellType = cell => types[columnIndexes.get(cell.getField())];

        // The pinned Tabulator's native range writes bypass editor validation and read-only columns.
        const applyRangeChanges = changes => {
            if (changes.some(([, value]) => value === undefined)) {
                showMessage(element, messages.invalidPaste);
                return [];
            }
            const edits = changes.filter(([cell, value]) => !Object.is(cell.getValue(), value));
            if (!edits.length) return [];

            batching = true;
            try {
                edits.forEach(([cell, value]) => cell.setValue(value));
            } finally {
                batching = false;
            }
            sync(table.getData());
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
            // Gutenberg can build metabox grids before their layout becomes visible.
            height: gridHeight(count),
            rowHeight,
            movableRows: false,
            movableColumns: false,
            history: !readOnly,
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
        table.on('cellEdited', () => { state.editingCell = null; });
        table.on('cellEditCancelled', () => {
            state.editingCell = null;
            setSaveLock(!state.valid);
            if (state.valid) showMessage(element, '');
        });
        table.on('validationFailed', () => {
            setSaveLock(true);
            showMessage(element, messages.invalidCell);
        });
        table.on('dataChanged', rows => { if (ready && !batching && !readOnly) sync(rows); });
        table.on('historyUndo', () => sync(table.getData()));
        table.on('historyRedo', () => sync(table.getData()));

        state.table = table;
        if (!readOnly) {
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
            table.replaceData(rows);
            table.setHeight(gridHeight(count));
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
        state.setSaveLock(false);
        state.visibility?.disconnect();
        if (state.clearRange) element.removeEventListener('keydown', state.clearRange, true);
        state.countField.removeEventListener('change', state.resize);
        forms.get(state.form)?.delete(element);
        state.table.destroy();
        instances.delete(element);
    };

    window.dyTables = {configure, destroy, flush, mount, mountAll, read, update};
})();
