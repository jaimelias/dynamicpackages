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
	for (const [amount, deposit, total, outstanding, withExtra, savings, guests] of [
		[180, 0, 180, 0, 200, 20, 2],
		[180, 25, 45, 135, 65, 20, 2],
		[180, 100, 180, 0, 200, 20, 2],
		[100.02, 25, 25.01, 75.01, 45.01, 0, 2],
		[25.01, 25, 6.25, 18.76, 16.25, 25, 1],
	]) {
		const regular = Number((amount + savings).toFixed(2));
		const checkout = runInNewContext(script + '\ngetUpdatedCheckoutArgs', {
			defaultCheckoutArgs: {
				amount, regular_amount: regular, deposit, total, outstanding,
				coupon_discount_amount: savings, pax_num: guests, add_ons: [{id: 7, price: 10}],
			},
			jQuery: element => element === option ? option : form,
		});
		for (selected of [false, true, false]) {
			const args = checkout();
			const extra = selected ? 10 * guests : 0;
			assert.equal(args.amount, Number((amount + extra).toFixed(2)));
			assert.equal(args.regular_amount, Number((regular + extra).toFixed(2)));
			assert.equal(args.coupon_discount_amount, savings);
			assert.equal(args.total, selected ? withExtra : total);
			assert.equal(args.outstanding, outstanding);
		}
	}
});

test('fractional add-ons round once before adding to a full payment or deposit', () => {
	const selected = new Set();
	const form = {
		find() { return this; }, val() {},
		each(callback) { for (const id of selected) callback.call({val: () => '1', attr: () => id}); },
	};
	const args = {
		amount: 25, regular_amount: 50, total: 25, outstanding: 0, coupon_discount_amount: 25, pax_num: 1,
		add_ons: [{id: 7, price: 7.145}, {id: 8, price: 1.005}],
	};
	const checkout = runInNewContext(script + '\ngetUpdatedCheckoutArgs', {
		defaultCheckoutArgs: args, jQuery: item => typeof item === 'string' ? form : item,
	});
	selected.add(7);
	assert.equal(checkout().total, 32.15);
	assert.equal(checkout().amount, 32.15);
	assert.equal(checkout().regular_amount, 57.15);
	assert.equal(checkout().coupon_discount_amount, 25);
	args.total = 6.25;
	args.outstanding = 18.75;
	assert.equal(checkout().total, 13.40);
	selected.add(8);
	assert.equal(checkout().total, 14.40);
	assert.equal(checkout().outstanding, 18.75);
	selected.clear();
	assert.equal(checkout().total, 6.25);
});

test('changing add-ons updates limits and clears an ineligible selection without switching methods', () => {
	const button = dataset => ({
		dataset, classList: {toggle() {}},
		getAttribute(name) { return this[name]; },
		setAttribute(name, value) { this[name] = value; },
		click() { this['aria-pressed'] = 'true'; request = this.dataset.id; },
	});
	const pay = button({id: 'cuanto', min: '1', max: '30'});
	const quote = button({id: 'estimate_request'});
	const group = {querySelectorAll: () => [pay, quote]};
	const nodes = {dy_payment_buttons: group, dy_payment_prompt: {}, dy_quote_prompt: {}};
	let request, change;
	const option = {value: '1', val() { return this.value; }, attr: () => '7'};
	const form = {
		length: 1, addClass() { return this; }, prev() { return this; }, text() {}, attr: () => '',
		find(selector) {
			return selector === 'input[name="dy_request"]' ? {val: value => request = value} : this;
		},
		on(event, handler) { change = handler; }, toArray: () => [option], val() {},
		each(callback) { callback.call(option); },
	};
	const args = {amount: 100, regular_amount: 100, total: 25, pax_num: 1, add_ons: [{id: 7, price: 10}]};
	const bind = runInNewContext(script + '\naddOnsCalc', {
		defaultCheckoutArgs: args, document: {getElementById: id => nodes[id]},
		jQuery: item => item === '.dy_calc' ? {each() {}} : item === option ? option : form,
	});
	bind(); // Restored selection makes the initial total $35.
	assert.ok(pay.disabled && pay.hidden);
	assert.equal(request, 'estimate_request');
	option.value = '0';
	change();
	assert.ok(!pay.disabled && !group.hidden);
	assert.equal(request, '');
	pay.click();
	args.total = 20;
	option.value = '1';
	change();
	assert.equal(request, 'cuanto'); // Exactly at the maximum.
	args.total = 25;
	change();
	assert.ok(pay.disabled && pay.hidden && !quote.hidden);
	assert.equal(request, '');
	assert.equal(pay['aria-pressed'], 'false');
	assert.equal(nodes.dy_payment_prompt.hidden, true);
	args.total = 0.99;
	option.value = '0';
	change();
	assert.ok(pay.disabled);
	option.value = '1';
	change();
	assert.ok(!pay.disabled && !pay.hidden);
	assert.equal(nodes.dy_quote_prompt.hidden, true);
	quote.dataset.fallback = '1';
	args.total = 1;
	option.value = '0';
	change();
	assert.ok(!pay.disabled && quote.hidden);
	args.total = 0.99;
	change();
	assert.ok(pay.disabled && !quote.hidden);

	delete quote.dataset.fallback;
	const other = button({id: 'paypal_me', min: '5', max: '50'});
	group.querySelectorAll = () => [pay, other, quote];
	args.total = 25;
	change();
	pay.click();
	option.value = '1';
	change();
	assert.equal(request, '');
	assert.ok(pay.disabled && !other.disabled && !quote.hidden && !group.hidden);
	assert.equal(nodes.dy_payment_prompt.hidden, false);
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
