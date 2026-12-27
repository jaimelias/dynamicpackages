let dyPackageFieldErrorIndex = 0;
const dyPackageFormFeedback = new WeakMap();

// Keep the existing validators authoritative; this controller only presents their results.
const bindPackageFormFeedback = (form, getInvalidNames, summaryMessage, getMessage) => {
	const element = form[0];
	let attempted = false;
	const controls = () => [...element.querySelectorAll('input, select, textarea')];
	const describe = (control, id, add) => {
		const ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(value => value && value !== id);
		if (add) ids.push(id);
		if (ids.length) control.setAttribute('aria-describedby', ids.join(' '));
		else control.removeAttribute('aria-describedby');
	};
	const syncRequired = () => {
		controls().forEach(control => {
			if (!control.required && control.classList.contains('required')) control.setAttribute('aria-required', 'true');
			else control.removeAttribute('aria-required');
		});
	};
	const render = (invalids, report = false) => {
		const invalidNames = new Set(invalids);
		const active = [];
		syncRequired();
		controls().forEach(control => {
			if (control.type === 'hidden') return;
			const wasInvalid = control.dataset.dyPackageInvalid === 'true';
			if (!report && !wasInvalid) return;
			const invalid = invalidNames.has(control.name);
			let error = document.getElementById(control.dataset.dyPackageErrorId || '');
			control.classList.toggle('invalid_field', invalid && control.type !== 'checkbox');
			control.closest('label')?.classList.toggle('invalid_checkmark', invalid && control.type === 'checkbox');
			if (invalid) {
				control.dataset.dyPackageInvalid = 'true';
				control.setAttribute('aria-invalid', 'true');
				if (!error) {
					error = document.createElement('p');
					error.id = `dy-package-field-error-${++dyPackageFieldErrorIndex}`;
					error.className = 'dy-package-field-error';
					control.dataset.dyPackageErrorId = error.id;
					(control.closest('label') || control).insertAdjacentElement('afterend', error);
				}
				error.textContent = getMessage(control);
				describe(control, error.id, true);
				active.push(control);
			} else {
				delete control.dataset.dyPackageInvalid;
				control.removeAttribute('aria-invalid');
				if (error) { describe(control, error.id, false); error.remove(); }
			}
		});
		let summary = element.querySelector('.dy-form-errors');
		if (report) {
			summary?.removeAttribute('aria-live');
			showDyFormErrors(form, invalids, summaryMessage);
			summary = element.querySelector('.dy-form-errors');
		} else if (summary) {
			if (!active.length) summary.remove();
			else {
				// Corrections update the summary without interrupting typing or moving focus.
				summary.setAttribute('aria-live', 'off');
				const labels = [...new Set(active.map(control => control.labels?.[0]?.textContent.trim().replace(/\s+/g, ' ')
					|| control.getAttribute('aria-label') || control.name))];
				summary.textContent = `${summaryMessage}: ${labels.join(', ')}`;
			}
		}
		const summaryId = element.dataset.dyErrorId;
		if (summaryId) controls().forEach(control => describe(control, summaryId, false));
	};
	const controller = {
		report: () => { attempted = true; const invalids = getInvalidNames(); render(invalids, true); return invalids; },
		refresh: () => { syncRequired(); if (attempted) render(getInvalidNames()); }
	};
	form.on('input change', 'input[name], select[name], textarea[name]', controller.refresh);
	syncRequired();
	dyPackageFormFeedback.set(element, controller);
	return controller;
};
