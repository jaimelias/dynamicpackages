jQuery(() => {
	'use strict';

	// One link covers the card. Filter, pagination and editor links are independent.
	document.querySelectorAll('.dy_archive .dy_package_link').forEach(link => {
		link.addEventListener('click', () => {
			const startingAt = parseInt(link.dataset.startingAt, 10);

			if (typeof gtag !== 'undefined' && typeof sendGa4Event === 'function' && startingAt) {
				sendGa4Event('view_item', {
					currency: 'USD',
					value: startingAt,
					items: [link.title],
				});
			}

			if (typeof fbq === 'function') {
				fbq('track', 'ViewContent');
			}
		});
	});

	document.querySelectorAll('.dy_package_filter_form').forEach(form => {
		const filters = ['location', 'category', 'sort']
			.map(name => form.elements[name])
			.filter(Boolean);
		const initial = new Map(filters.map(field => [field, field.value]));

		form.addEventListener('submit', event => {
			if (event.defaultPrevented) return;

			// One event per applied search. Keep the original name-value labels
			// and keep free-text keywords out of both analytics providers.
			const searchTerm = filters
				.filter(field => field.value !== initial.get(field))
				.map(field => `${field.name}-${field.value}`)
				.join(' ');
			if (searchTerm) {
				if (typeof sendGa4Event === 'function') {
					sendGa4Event('search', {search_term: searchTerm});
				}
				if (typeof fbq === 'function') {
					fbq('track', 'Search');
				}
			}

			// Refine the current term in place. Combined filters use native GET.
			const terms = form.querySelectorAll('select:not([name="sort"]) option:checked:not([value="any"])');
			if (terms.length !== 1 || !terms[0].dataset.url) {
				return;
			}

			const keywords = form.elements.keywords.value.trim();
			const sort = form.elements.sort.value;
			if ((keywords || sort !== 'any') && !terms[0].hasAttribute('data-current-term')) {
				return;
			}

			const url = new URL(terms[0].dataset.url, window.location.href);
			if (keywords) url.searchParams.set('keywords', keywords);
			if (sort !== 'any') url.searchParams.set('sort', sort);

			event.preventDefault();
			window.location.assign(url.href);
		});
	});
});
