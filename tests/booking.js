// Run with node --test tests/booking.js
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const test = require('node:test');
const {runInNewContext} = require('node:vm');

const script = readFileSync(join(__dirname, '../public/js/dynamicpackages-booking-page.js'), 'utf8');
const pickerScript = readFileSync(join(__dirname, '../public/js/dynamicpackages-package-page.js'), 'utf8');
const site = {
	URL,
	dyCoreArgs: {wpJsonUrl: 'https://example.org/api', post_id: 42},
	getNonce: async () => ({site_timestamp: new Date(2030, 0, 1, 10).getTime(), dy_nonce: 'test'}),
};

test('the copy button requires a selection and copies each server-issued URL unchanged', async () => {
	const handlers = {};
	const bind = (event, callback) => { handlers[event] = callback; };
	const select = {selectedOptions: [{dataset: {}}], addEventListener: bind};
	const button = {dataset: {copied: 'Copied', error: 'Failed'}, addEventListener: bind};
	const status = {};
	const elements = {select, '.dy_copy_link': button, '[role="status"]': status};
	const controls = {querySelector: selector => elements[selector]};
	const copies = [];
	const clipboard = {writeText: async url => copies.push(url)};
	const initialize = runInNewContext(script + '\nbindAuthorizedLink', {
		jQuery() {},
		document: {querySelector: selector => selector === '.dy_authorized_link' ? controls : null},
		navigator: {clipboard},
	});
	initialize();
	assert.equal(button.disabled, true);
	await handlers.click();
	assert.equal(copies.length, 0);

	for (const mode of ['availability', 'payment', 'both']) {
		const url = `https://example.org/room/?dy_force=${mode}&dy_expires=123&dy_signature=example`;
		select.selectedOptions = [{dataset: {url, description: mode}}];
		handlers.change();
		assert.equal(button.disabled, false);
		assert.equal(status.textContent, mode);
		await handlers.click();
		assert.equal(copies.at(-1), url);
		assert.equal(status.textContent, 'Copied');
	}
	clipboard.writeText = async () => { throw new Error('Permission denied'); };
	await handlers.click();
	assert.equal(status.textContent, 'Failed');
	select.selectedOptions = [{dataset: {}}];
	handlers.change();
	assert.equal(button.disabled, true);
	assert.equal(status.textContent, '');
});

test('checkout keeps the server balance and charges selected add-ons in full', () => {
	const option = {val: () => '1', attr: () => '7'};
	let selected = false;
	const form = {
		find() { return this; },
		val() {},
		each(callback) { if (selected) callback.call(option); },
	};
	for (const [deposit, total, outstanding] of [[0, 180, 0], [25, 45, 135], [100, 180, 0]]) {
		const checkout = runInNewContext(script + '\ngetUpdatedCheckoutArgs', {
			defaultCheckoutArgs: {
				amount: 180, regular_amount: 200, deposit, total, outstanding,
				pax_num: 2, add_ons: [{id: 7, price: 10}],
			},
			jQuery: element => element === option ? option : form,
		});
		for (selected of [false, true, false]) {
			const args = checkout();
			const extra = selected ? 20 : 0;
			assert.equal(args.amount, 180 + extra);
			assert.equal(args.regular_amount, 200 + extra);
			assert.equal(args.total, total + extra);
			assert.equal(args.outstanding, outstanding);
		}
	}
});

test('checkout skips the calendar only when the server confirms forced availability', async () => {
	let requests = 0;
	const form = {attr: name => name === 'data-availability-forced' ? 'true' : ''};
	const validate = runInNewContext(script + '\nreValidateDate', {
		jQuery: () => form,
		fetch: async () => { requests++; },
	});
	assert.equal(await validate(), true);
	assert.equal(requests, 0);
});

// Exercise the checkout script with a direct link and a simulated calendar response.
const bookingBlocked = async (start, disable, end = '', status = 200) => {
	const url = new URL('https://example.org/room/');
	url.searchParams.set('start_date', start);
	if (end) url.searchParams.set('end_date', end);

	const attributes = {};
	let retry;
	const form = {
		length: 1,
		hasClass: name => name === 'single-packages',
		val: () => undefined,
		attr(name, value) {
			if (value === undefined) return attributes[name] || '';
			attributes[name] = value;
			return this;
		},
		find() { return this; },
		prop() { return this; },
		prev() { return this; },
		empty() { return this; },
		append() { return this; },
		text() { return this; },
		on(event, handler) { if (event === 'click') retry = handler; },
	};
	const validate = runInNewContext(script + '\nreValidateDate', {
		...site, atob, window: {location: url},
		jQuery: () => form,
		fetch: async () => ({ok: status === 200, status, json: async () => ({disable, min: true})}),
		console: {error(message, error) {
			if (status !== 503) throw error;
			assert.match(error.message, /503/);
		}},
	});
	await validate();
	assert.equal(typeof retry === 'function', status === 503);
	return attributes['data-availability-blocked'] === 'true';
};

test('closed Sundays block departure and return on shared links', async () => {
	assert.equal(await bookingBlocked('2030-01-06', [7]), true);
	assert.equal(await bookingBlocked('2030-01-04', [7], '2030-01-06'), true);
	assert.equal(await bookingBlocked('2030-01-06', [0]), true);
	assert.equal(await bookingBlocked('2030-01-05', [7]), false);
	assert.equal(await bookingBlocked('2030-01-07', [1]), true);
});

test('a reopened Sunday respects explicit date closures', async () => {
	const reopened = [7, [2030, 0, 6, 'inverted']];
	assert.equal(await bookingBlocked('2030-01-06', reopened), false);
	assert.equal(await bookingBlocked('2030-01-04', reopened, '2030-01-06'), false);
	assert.equal(await bookingBlocked('2030-01-06', [...reopened, [2030, 0, 6]]), true);
});

test('checkout blocks payment and offers a retry on a calendar outage', async () => {
	assert.equal(await bookingBlocked('2030-01-04', [], '', 503), true);
});

test('an unavailable calendar blocks ordinary pickers and leaves the editor override usable', async () => {
	let forced = false;
	let options;
	const form = {
		length: 1,
		find: selector => selector.includes('name="end_date"') ? {length: 0} : form,
		toArray: () => [form],
		each: callback => callback.call(form),
		val: () => forced ? 'true' : undefined,
		attr: name => name === 'type' ? 'text' : 'start_date',
		removeAttr: () => form,
		change() {},
		pickadate(args) { options = args; },
	};
	const picker = runInNewContext(pickerScript + '\ndatePicker', {
		...site,
		jQuery: () => form,
		fetch: async () => ({ok: false, status: 503}),
	});
	await assert.rejects(picker(), /503/);
	assert.equal(options, undefined);

	forced = true;
	await picker();
	assert.equal(options.min, true);
	assert.equal(options.max, 365);
	assert.equal(options.disable.length, 0);
});

test('signed forms submit without calling tracking functions supplied by the page', () => {
	let signed = true;
	let submissions = 0;
	const events = [];
	const form = {
		length: 1,
		find: selector => selector.includes('dy_signature') ? {length: Number(signed)} : form,
		val: () => 'test',
		attr: () => form,
		next: () => form,
		each() {},
		append() {},
		text() {},
	};
	const submit = runInNewContext(script + '\ncheckoutFormSubmit', {
		jQuery: () => form,
		dyPackageFormFeedback: {get: () => ({report: () => []})},
		defaultCheckoutArgs: {amount: 50, regular_amount: 50, pax_num: 1},
		fbq: (action, event) => events.push(event),
		gtag() {},
		sendGa4Event: event => events.push(event),
		createFormSubmit: () => { submissions++; },
	});
	submit();
	assert.deepEqual(events, []);
	signed = false;
	submit();
	assert.deepEqual(events, ['Lead', 'begin_checkout', 'add_payment_info']);
	assert.equal(submissions, 2);
});
