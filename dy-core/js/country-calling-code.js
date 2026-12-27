const createCountryDirectory = (data, languages, lang) => {
	const fold = text => text.normalize('NFKD').replace(/\p{M}/gu, '').trim().toLowerCase();
	const prefixDigits = text => /^\+?[\d\s().-]+$/.test(text) ? text.replace(/\D/g, '').replace(/^00/, '') : '';

	// Include translated names without fetching a second directory.
	const regions = typeof Intl.DisplayNames === 'function'
		? languages.map(lang => new Intl.DisplayNames(lang, {type: 'region'})) : [];
	const localeIndex = languages.indexOf(lang);
	const countries = data.map(country => {
		const translations = regions.map(region => region.of(country.iso));
		// Some localized directories omit a name even when the country is supported.
		const name = country.name || translations[localeIndex] || country.iso;
		const names = [...new Set([name, ...translations].map(fold))];
		return {...country, name, code: country.iso.toLowerCase(), names};
	}).sort((a, b) => a.name.localeCompare(b.name, lang));

	const resolveCallingCode = (value, iso) => {
		const digits = prefixDigits(value.trim());
		if (!digits) return;
		const matches = countries.filter(country => country.digits === digits);
		if (matches.length <= 1) return matches[0];
		// A saved or autofilled +1 alone cannot tell us which flag to show.
		return matches.find(country => country.iso === iso) || {digits};
	};

	// Address autofill can provide a localized name. Never commit a partial search.
	const resolveCountry = value => {
		const code = value.trim().toLowerCase();
		if (/^[a-z]{2}$/.test(code)) return countries.find(country => country.code === code);
		const name = fold(value);
		if (!name) return;
		const matches = countries.filter(country => country.names.includes(name));
		if (matches.length === 1) return matches[0];
	};

	const search = (text, selected, includeCallingCodes = true) => {
		const query = fold(text);
		if (!query || (includeCallingCodes && query === '+')) return {results: countries, active: countries.indexOf(selected)};
		const digits = includeCallingCodes && prefixDigits(query);
		const exact = [], starts = [], contains = [];
		for (const country of countries) {
			if (digits) {
				if (country.digits === digits) exact.push(country);
				else if (country.digits.startsWith(digits)) starts.push(country);
			} else if (country.code === query || country.names.includes(query)) exact.push(country);
			else if (country.names.some(name => name.startsWith(query))) starts.push(country);
			else if (country.code.startsWith(query) || country.names.some(name => name.includes(query))) contains.push(country);
		}
		const results = [...exact, ...starts, ...contains];
		// A shared prefix needs an explicit choice, even if the first match is visible.
		return {results, active: results.length && exact.length <= 1 ? 0 : -1};
	};

	return {countries, resolveCountry, resolveCallingCode, search};
};

// Only the selected billing ISO or telephone prefix belongs to the checkout form.
const createCountryPicker = (field, retry) => {
	const billing = field.classList.contains('countrylist');
	const group = field.closest('.dy-phone, .dy-billing-country');
	const label = group.querySelector('.dy-calling-label');
	const choice = group.querySelector('.dy-calling-choice');
	const panel = group.querySelector('.dy-calling-picker');
	const search = panel.querySelector('input');
	const clear = panel.querySelector('.dy-calling-search button');
	const list = panel.querySelector('[role="listbox"]');
	const status = panel.querySelector('[role="status"]');
	const retryButton = panel.querySelector('.dy-calling-retry');
	const isoKey = field.name + '_iso';
	// Pickers share directory records, but their options and selection are local.
	const options = new WeakMap();
	let source;
	let directory;
	let selected;
	let results = [];
	let active = -1;

	// Chrome can pair the filter with contact fields even with autocomplete off.
	// Give it a separate form owner without moving the combobox out of the picker.
	const filterForm = document.createElement('form');
	filterForm.id = `${panel.id}-filter`;
	filterForm.hidden = true;
	filterForm.autocomplete = 'off';
	filterForm.addEventListener('submit', event => event.preventDefault());
	field.form.after(filterForm);
	search.setAttribute('form', filterForm.id);
	search.inputMode = 'search';

	const valueOf = country => (billing ? country?.iso : country?.digits) || '';
	const display = country => {
		selected = country;
		field.value = valueOf(country);
		label.textContent = billing ? country?.name || '' : country ? '+' : '';
		if (country?.flag) label.dataset.flag = country.flag;
		else delete label.dataset.flag;
		choice.textContent = country?.name || '';
	};

	const remember = () => {
		dyFormSession.set(field.name, field.value || null);
		if (!billing) dyFormSession.set(isoKey, selected?.iso || null);
	};

	// Autofill can run before the directory arrives, on history traversal or at submit.
	const sync = () => {
		if (!directory || field.disabled || field.value === valueOf(selected)) return;
		display(billing ? directory.resolveCountry(field.value) : directory.resolveCallingCode(field.value, selected?.iso));
		remember();
	};

	const optionFor = country => {
		if (options.has(country)) return options.get(country);
		const option = document.createElement('li');
		option.id = list.id + '-' + country.iso;
		option.setAttribute('role', 'option');
		const parts = [country.flag, country.name, country.iso];
		if (!billing) parts.push('+' + country.prefix);
		for (const value of parts) {
			const span = document.createElement('span');
			span.textContent = value;
			option.append(span);
		}
		option.firstElementChild.setAttribute('aria-hidden', 'true');
		option.lastElementChild.dir = 'ltr';
		options.set(country, option);
		return option;
	};

	const highlight = (index, center = false) => {
		list.querySelector('[data-active]')?.removeAttribute('data-active');
		active = index;
		const option = list.children[index];
		if (!option) {
			search.removeAttribute('aria-activedescendant');
			return;
		}
		option.dataset.active = '';
		search.setAttribute('aria-activedescendant', option.id);
		const top = option.offsetTop;
		const bottom = top + option.offsetHeight;
		if (center) list.scrollTop = (top + bottom - list.clientHeight) / 2;
		else if (top < list.scrollTop) list.scrollTop = top;
		else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
	};

	const filter = () => {
		clear.hidden = !search.value;
		if (!directory) return;
		const matches = directory.search(search.value, selected, !billing);
		highlight(-1);
		results = matches.results;
		list.replaceChildren(...results.map(country => {
			const option = optionFor(country);
			option.setAttribute('aria-selected', String(country === selected));
			return option;
		}));
		status.textContent = results.length ? '' : status.dataset.empty;
		list.scrollTop = 0;
		highlight(matches.active, !search.value);
	};

	// Anchor to the entire phone row or the billing field.
	const anchored = 'popover' in HTMLElement.prototype && CSS.supports('position-area: block-end')
		&& CSS.supports('inline-size: anchor-size(inline)');
	if (anchored) {
		group.style.anchorName = '--' + panel.id;
		panel.style.positionAnchor = '--' + panel.id;
		panel.popover = 'manual';
	}

	const fit = () => {
		const viewport = window.visualViewport;
		const rect = group.getBoundingClientRect();
		const above = rect.top - (viewport?.offsetTop || 0);
		const below = (viewport?.height || window.innerHeight) - above - rect.height;
		panel.toggleAttribute('data-above', below < 320 && above > below);
		panel.style.maxBlockSize = Math.max(112, Math.max(above, below) - 16) + 'px';
	};

	const expand = open => {
		field.setAttribute('aria-expanded', String(open));
		search.setAttribute('aria-expanded', String(open));
		panel.hidden = !open;
	};
	const open = (query = '') => {
		if (field.disabled) return;
		if (panel.hidden) {
			expand(true);
			if (anchored) panel.showPopover();
			fit();
			window.visualViewport?.addEventListener('resize', fit);
		}
		search.value = query;
		filter();
		search.focus();
	};
	const close = (restoreFocus = false) => {
		if (panel.hidden) return;
		window.visualViewport?.removeEventListener('resize', fit);
		if (anchored) panel.hidePopover();
		expand(false);
		search.value = '';
		search.removeAttribute('aria-activedescendant');
		if (restoreFocus) field.focus();
	};
	const notify = () => {
		field.dispatchEvent(new Event('input', {bubbles: true}));
		field.dispatchEvent(new Event('change', {bubbles: true}));
	};
	const choose = country => {
		if (!country || field.disabled) return;
		const changed = selected !== country;
		display(country);
		remember();
		close(true);
		if (changed) notify();
	};

	field.addEventListener('input', sync);
	field.addEventListener('change', sync);
	field.addEventListener('focus', sync);
	field.form.addEventListener('submit', sync, true);
	window.addEventListener('pageshow', sync);
	field.form.addEventListener('reset', () => {
		close();
		queueMicrotask(sync);
	});
	field.addEventListener('click', () => panel.hidden ? open() : close(true));
	field.addEventListener('paste', event => {
		event.preventDefault();
		open(event.clipboardData.getData('text'));
	});
	field.addEventListener('keydown', event => {
		if (event.isComposing || event.keyCode === 229 || event.ctrlKey || event.metaKey) return;
		if (['Enter', ' ', 'ArrowDown', 'ArrowUp', 'Backspace', 'Delete'].includes(event.key)) {
			event.preventDefault();
			open();
		} else if (event.key.length === 1 && !event.altKey) {
			event.preventDefault();
			open(event.key);
		}
	});
	search.addEventListener('input', filter);
	search.addEventListener('keydown', event => {
		if (event.isComposing || event.keyCode === 229) return;
		if (event.key === 'Enter') {
			event.preventDefault();
			choose(results[active]);
		} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			const down = event.key === 'ArrowDown';
			const next = active < 0 ? (down ? 0 : results.length - 1) : active + (down ? 1 : -1);
			highlight(Math.max(0, Math.min(next, results.length - 1)));
		} else if (!search.value && ['Home', 'End'].includes(event.key)) {
			event.preventDefault();
			highlight(event.key === 'Home' ? 0 : results.length - 1);
		}
	});
	panel.addEventListener('keydown', event => {
		if (event.isComposing) return;
		if (event.key === 'Escape') {
			event.preventDefault();
			close(true);
		} else if (event.key === 'Tab' && retryButton.hidden) {
			// Continue from the original field in the form's natural tab order.
			close(true);
		}
	});
	list.addEventListener('mousedown', event => {
		if (event.target.closest('[role="option"]')) event.preventDefault();
	});
	list.addEventListener('click', event => {
		const option = event.target.closest('[role="option"]');
		if (option) choose(results.find(country => options.get(country) === option));
	});
	clear.addEventListener('click', () => open());
	retryButton.addEventListener('click', () => {
		search.focus();
		retry();
	});
	const dismiss = event => {
		if (event.target !== field && !panel.contains(event.target)) close();
	};
	document.addEventListener('pointerdown', dismiss);
	document.addEventListener('focusin', dismiss);

	const refresh = () => {
		// Leaving an on-site card gateway clears the control, not its saved country.
		if (billing && field.disabled) {
			close();
			display();
			return;
		}
		if (!directory) return;
		const value = field.value || dyFormSession.get(field.name) || '';
		display(billing ? directory.resolveCountry(value) : directory.resolveCallingCode(value, dyFormSession.get(isoKey)));
		if (selected) {
			remember();
			notify();
		}
		if (!panel.hidden) filter();
	};

	const load = async request => {
		if (source === request) return;
		source = request;
		status.textContent = status.dataset.loading;
		retryButton.hidden = true;
		const data = await request;
		if (source !== request) return;
		if (!data) {
			status.textContent = status.dataset.error;
			retryButton.hidden = false;
			return;
		}
		directory = data;
		refresh();
	};

	return {load, refresh, isValid: value => !field.disabled && !!selected && valueOf(selected) === value};
};
