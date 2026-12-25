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

const pricingFixture = (subtotal, due, savings = 0, deposit = 0) => ({
	subtotal_cents: subtotal, list_subtotal_cents: subtotal + savings, package_due_cents: due,
	booking_total_cents: subtotal, list_total_cents: subtotal + savings, due_now_cents: due,
	outstanding_cents: subtotal - due, deposit_percent: deposit, payment_type: deposit ? 'deposit' : 'full',
	discount_cents: savings, guest_count: 1, add_ons_cents: 0, add_ons: [{id: 7, price: 10}],
	regular: {quantity: 1}, discount: {quantity: 0}, free_quantity: 0, currency: 'USD',
});

const checkoutWithExtras = (pricing, guests = 1) => {
	const args = {pricing, pax_num: guests};
	const {withSelectedAddOns, getUpdatedCheckoutArgs} = runInNewContext(
		script + '\n({withSelectedAddOns, getUpdatedCheckoutArgs})', {defaultCheckoutArgs: args, jQuery() {}});
	return ids => {
		args.pricing = withSelectedAddOns({...pricing, guest_count: guests}, ids);
		return getUpdatedCheckoutArgs();
	};
};

test('checkout keeps the server balance and charges selected add-ons in full', () => {
	for (const [amount, deposit, total, outstanding, withExtra, savings, guests] of [
		[180, 0, 180, 0, 200, 20, 2],
		[180, 25, 45, 135, 65, 20, 2],
		[180, 100, 180, 0, 200, 20, 2],
		[100.02, 25, 25.01, 75.01, 45.01, 0, 2],
		[25.01, 25, 6.25, 18.76, 16.25, 25, 1],
	]) {
		const regular = Number((amount + savings).toFixed(2));
		const pricing = pricingFixture(Math.round(amount * 100), Math.round(total * 100), savings * 100, deposit);
		const checkout = checkoutWithExtras(pricing, guests);
		for (const selected of [false, true, false]) {
			const args = checkout(selected ? [7] : []);
			const extra = selected ? 10 * guests : 0;
			assert.equal(args.amount, Number((amount + extra).toFixed(2)));
			assert.equal(args.regular_amount, Number((regular + extra).toFixed(2)));
			assert.equal(args.coupon_discount_amount, savings);
			assert.equal(args.total, selected ? withExtra : total);
			assert.equal(args.outstanding, outstanding);
			assert.equal(args.deposit, deposit);
			assert.equal(args.payment_type, deposit ? 'deposit' : 'full');
		}
	}
});

test('fractional add-ons round once before adding to a full payment or deposit', () => {
	const precise = checkoutWithExtras({...pricingFixture(300, 300), add_ons: [{id: 7, price: 1.00499999995}]});
	assert.equal(precise([7]).total, 4.01);
	const large = checkoutWithExtras({...pricingFixture(300, 300), add_ons: [{id: 7, price: 28415.66499999995}]});
	assert.equal(large([7]).total, 28418.67);
	const add_ons = [{id: 7, price: 7.145}, {id: 8, price: 1.005}];
	const full = checkoutWithExtras({...pricingFixture(2500, 2500, 2500), add_ons})([7]);
	assert.equal(full.total, 32.15);
	assert.equal(full.amount, 32.15);
	assert.equal(full.regular_amount, 57.15);
	assert.equal(full.coupon_discount_amount, 25);
	const checkout = checkoutWithExtras({...pricingFixture(2500, 625, 2500, 25), add_ons});
	assert.equal(checkout([7]).total, 13.40);
	assert.equal(checkout([7, 8]).total, 14.40);
	assert.equal(checkout([7, 8]).outstanding, 18.75);
	assert.equal(checkout([]).total, 6.25);
	for (const [guests, price, expected] of [[5, 67108.915, 335544.58], [11, 50878.755, 559666.31]]) {
		const quote = checkoutWithExtras({...pricingFixture(500, 500), add_ons: [{id: 7, price}]}, guests)([7]);
		assert.equal(quote.total, expected + 5);
	}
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
	const option = {value: '1', dataset: {id: '7'}};
	const form = {
		length: 1, addClass() { return this; }, prev() { return this; }, text() {}, attr: () => '',
		find(selector) {
			return selector === 'input[name="dy_request"]' ? {val: value => request = value} : this;
		},
		on(event, handler) { change = handler; }, toArray: () => [option], val() {},
	};
	const base = pricingFixture(10000, 2500, 0, 25);
	const args = {pricing: base, pax_num: 1};
	const bind = runInNewContext(script + '\naddOnsCalc', {
		defaultCheckoutArgs: args, document: {getElementById: id => nodes[id]},
		jQuery: () => form,
	});
	bind(); // Restored selection makes the initial total $35.
	assert.equal(args.pricing.due_now_cents, 3500);
	assert.ok(pay.disabled && pay.hidden);
	assert.equal(request, 'estimate_request');
	option.value = '0';
	change();
	assert.equal(args.pricing.due_now_cents, 2500);
	assert.ok(!pay.disabled && !group.hidden);
	assert.equal(request, '');
	pay.click();
	base.package_due_cents = base.due_now_cents = 2000;
	option.value = '1';
	change();
	assert.equal(request, 'cuanto'); // Exactly at the maximum.
	base.package_due_cents = base.due_now_cents = 2500;
	change();
	assert.ok(pay.disabled && pay.hidden && !quote.hidden);
	assert.equal(request, '');
	assert.equal(pay['aria-pressed'], 'false');
	assert.equal(nodes.dy_payment_prompt.hidden, true);
	base.package_due_cents = base.due_now_cents = 99;
	option.value = '0';
	change();
	assert.ok(pay.disabled);
	option.value = '1';
	change();
	assert.ok(!pay.disabled && !pay.hidden);
	assert.equal(nodes.dy_quote_prompt.hidden, true);
	quote.dataset.fallback = '1';
	base.package_due_cents = base.due_now_cents = 100;
	option.value = '0';
	change();
	assert.ok(!pay.disabled && quote.hidden);
	base.package_due_cents = base.due_now_cents = 99;
	change();
	assert.ok(pay.disabled && !quote.hidden);

	delete quote.dataset.fallback;
	const other = button({id: 'paypal_me', min: '5', max: '50'});
	group.querySelectorAll = () => [pay, other, quote];
	base.package_due_cents = base.due_now_cents = 2500;
	change();
	pay.click();
	option.value = '1';
	change();
	assert.equal(request, '');
	assert.ok(pay.disabled && !other.disabled && !quote.hidden && !group.hidden);
	assert.equal(nodes.dy_payment_prompt.hidden, false);

	other.dataset.max = '34.99';
	change();
	assert.ok(other.disabled, 'PayPal total including its fee exceeds the maximum');
	other.dataset.max = '35';
	change();
	assert.ok(!other.disabled, 'PayPal total including its fee equals the maximum');
});

test('the rendered prices, form and analytics use the same current quote on retries', () => {
	const pricing = {
		...pricingFixture(1359, 340, 151, 25), guest_count: 3, discount: {quantity: 1}, free_quantity: 1, coupon_code: 'special rate', coupon_percent: 10,
		add_ons: [{id: 7, price: 7.145}, {id: 8, price: 1.005}],
	};
	const fields = pricing.add_ons.map(({id}) => ({value: '1', dataset: {id: String(id)}}));
	const hidden = [];
	const display = {};
	let change, ids;
	const form = {
		length: 1,
		find(selector) {
			if (selector === '[name="add_ons"]') return {val: value => ids = value};
			if (selector === '.dy-checkout-field') return {remove: () => hidden.splice(0)};
			return this;
		},
		append: input => hidden.push(input),
		toArray: () => fields,
		on: (event, callback) => change = callback,
		prev() { return this; }, attr: () => '', text() {},
	};
	const api = runInNewContext(script + '\n({addOnsCalc, getUpdatedCheckoutArgs, populateCheckoutForm, getCheckoutEventArgs})', {
		defaultCheckoutArgs: {pricing},
		document: {getElementById: () => null},
		jQuery(selector) {
			if (selector === '<input>') return {attr: input => input};
			if (String(selector).startsWith('.dy_calc_')) return {text: value => display[selector] = value};
			return form;
		},
	});
	api.addOnsCalc();
	for (const selected of [true, false, true]) {
		for (const field of fields) field.value = selected ? '1' : '0';
		change();
		const args = api.getUpdatedCheckoutArgs();
		api.populateCheckoutForm(form, args);
		const event = api.getCheckoutEventArgs(args);
		const values = Object.fromEntries(hidden.map(({name, value}) => [name, value]));
		assert.equal(hidden.length, Object.keys(values).length);
		assert.equal(ids, selected ? '7,8' : '');
		assert.equal(values.amount, selected ? 38.04 : 13.59);
		assert.equal(values.total, selected ? 27.85 : 3.4);
		assert.equal(values.outstanding, 10.19);
		assert.equal(values.coupon_code, 'special rate');
		assert.deepEqual([values.pax_regular, values.pax_discount, values.pax_free, values.pax_num], [1, 1, 1, 3]);
		assert.equal(display['.dy_calc_amount'], values.amount);
		assert.equal(display['.dy_calc_total'], values.total);
		assert.equal(event.value, values.amount);
		assert.equal(event.coupon, values.coupon_code);
		assert.equal(event.currency, 'USD');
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
		prop() {},
		next: () => form,
		remove() {},
		each() {},
		append() {},
		text() {},
	};
	const submit = runInNewContext(script + '\ncheckoutFormSubmit', {
		jQuery: () => form,
		dyPackageFormFeedback: {get: () => ({report: () => []})},
		defaultCheckoutArgs: {pricing: pricingFixture(5000, 5000), pax_num: 1},
		fbq: (action, event) => events.push(event),
		gtag() {},
		sendGa4Event: event => events.push(event),
		hasTurnstileWidgets: () => true,
		createFormSubmit: () => { submissions++; },
	});
	submit();
	assert.deepEqual(events, []);
	signed = false;
	submit();
	assert.deepEqual(events, ['Lead', 'begin_checkout', 'add_payment_info']);
	assert.equal(submissions, 2);
});

test('checkout waits for verification and locks the quote until signing fails or navigation starts', async () => {
	const attrs = {'data-verification-error': 'Reload', 'data-submit-error': 'Retry'};
	let ready = false, finish, submissions = 0, disabled = false, notice;
	const form = {
		length: 1,
		attr(name, value) { if (value !== undefined) attrs[name] = value; return attrs[name]; },
		removeAttr(name) { delete attrs[name]; },
		next() { return this; },
		find() { return this; },
		remove() {}, append() {}, prop() {},
		text(value) { notice = value; },
	};
	const choices = {prop(name, value) { assert.equal(name, 'disabled'); disabled = value; }};
	const submit = runInNewContext(script + '\ncheckoutFormSubmit', {
		jQuery: selector => selector === '#dy_payment_buttons button:enabled, #dynamic_table select.add_ons:enabled'
			? choices : form,
		dyPackageFormFeedback: {get: () => ({report: () => []})},
		defaultCheckoutArgs: {pricing: pricingFixture(5000, 5000)},
		hasTurnstileWidgets: () => ready,
		createFormSubmit() { submissions++; return new Promise(resolve => { finish = resolve; }); },
	});
	await submit();
	assert.equal(submissions, 0);
	assert.equal(notice, 'Reload');
	ready = true;
	const pending = submit();
	assert.ok(disabled);
	await submit();
	assert.equal(submissions, 1);
	finish(false);
	await pending;
	assert.ok(!disabled && !attrs['aria-busy']);
	assert.equal(notice, 'Retry');
	const retry = submit();
	finish();
	await retry;
	assert.equal(submissions, 2);
	assert.ok(disabled && attrs['aria-busy'] === 'true');
});

test('switching gateways clears card details and replaces crypto network choices', () => {
	const handlers = {};
	const fields = {
		toggleClass(name, active) { this[name] = active; return this; },
		val(value) { this.value = value; return this; },
		removeClass() {}, focus() {},
	};
	const network = {
		...fields, html() { this.options = []; return this; },
		append(option) { this.options.push(option.value); },
		on(event, callback) { handlers[event] = callback; },
	};
	const request = {...fields};
	const fee = {...fields};
	const element = {
		...fields, ...network,
		attr() { return this; }, removeClass() { return this; }, addClass() {}, text() { return this; },
		find(selector) {
			if (selector === '[name]') return fields;
			if (selector.includes('dy_request')) return request;
			if (selector.includes('gateway_fee')) return fee;
			if (selector.includes('dy_network')) return network;
			return this;
		},
	};
	const bind = runInNewContext(script + '\nselectGateway', {
		jQuery: selector => selector === '<option>' ? {...element} : element,
		dyPackageFormFeedback: new WeakMap(), setTimeout() {},
	});
	bind();
	const choose = (id, type, networks) => handlers.click.call({dataset: {id, type, networks: JSON.stringify(networks)}});
	choose('paguelo_facil_on', 'card-on-site');
	assert.ok(fields.required);
	fields.val('test');
	choose('usdt', 'crypto', {trx: {name: 'Tron'}, eth: {name: 'Ethereum'}});
	assert.equal(fields.value, '');
	assert.ok(!fields.required && network.required);
	assert.deepEqual(network.options, ['trx', 'eth']);
	choose('usdc', 'crypto', {eth: {name: 'Ethereum'}});
	assert.deepEqual(network.options, ['eth']);
	assert.equal(request.value, 'usdc');
	choose('cuanto', 'card-off-site');
	assert.ok(!network.required);
	assert.deepEqual(network.options, []);
	handlers.click.call({dataset: {id: 'paypal_me', type: 'alt', fee: '3.5'}});
	assert.equal(fee.value, '3.5');
	choose('cuanto', 'card-off-site');
	assert.equal(fee.value, '0');
});

test('only Yappy V2 requires a Panamanian phone number with eight digits', () => {
	let gateway = 'yappy_v2';
	const data = {country_calling_code: '1', phone: '1234567'};
	const form = {find: () => ({val: () => gateway, hasClass: () => true})};
	const invalids = runInNewContext(script + '\ngetPackageCheckoutInvalids', {
		jQuery() {}, isValidValue: () => true,
		formToArray: () => Object.entries(data).map(([name, value]) => ({name, value})),
	});
	assert.deepEqual([...invalids(form)], ['country_calling_code', 'phone']);
	gateway = 'yappy_direct';
	assert.equal(invalids(form).length, 0);
	gateway = 'yappy_v2';
	data.country_calling_code = '+507';
	data.phone = '60000000';
	assert.equal(invalids(form).length, 0);
});

test('Yappy restores the same payment button when a pending order becomes ready', async () => {
	const source = readFileSync(join(__dirname, '../gateways/matrix/yappy/yappy-v2.js'), 'utf8');
	const button = {hidden: false, addEventListener() {}};
	const message = {};
	const root = {querySelector: selector => ({'btn-yappy': button, '[role="status"]': message})[selector]};
	const states = ['creating', 'uncertain', 'ready'];
	let poll;
	runInNewContext(source, {
		URL, document: {readyState: 'complete', querySelector: () => root},
		window: {
			dyYappyV2: {txId: 'test', checkUrl: '/check', uncertain: 'Waiting'},
			location: {origin: 'https://example.invalid'},
			customElements: {get: () => true, whenDefined: async () => {}},
		},
		fetch: async () => ({ok: true, json: async () => ({success: true, status: 'processing', paymentStatus: states.shift()})}),
		clearTimeout() {}, setTimeout(callback) { poll = callback; },
	});
	await new Promise(resolve => setImmediate(resolve));
	assert.ok(button.hidden);
	await poll();
	assert.ok(button.hidden);
	await poll();
	assert.ok(!button.hidden);
	assert.equal(message.textContent, '');
});

test('Yappy checks the server at zero and only offers a retry on confirmed expiry', async () => {
	const source = readFileSync(join(__dirname, '../gateways/matrix/yappy/yappy-v2.js'), 'utf8');
	for (const paymentStatus of ['approved', 'uncertain', 'expired']) {
		const button = {addEventListener() {}};
		const timer = {};
		const root = {querySelector: selector => ({'btn-yappy': button, '#dy-yappy-v2-timer-text': timer})[selector]};
		const expiresAt = Math.floor(Date.now() / 1000) - 1;
		let checks = 0, retries = 0, reloads = 0, poll;
		runInNewContext(source, {
			URL, document: {readyState: 'complete', querySelector: () => root},
			window: {
				dyYappyV2: {txId: 'test', checkUrl: '/check', expiresAt, paymentStatus: 'ready'},
				location: {origin: 'https://example.invalid', reload() { reloads++; }},
				customElements: {get: () => true, whenDefined: async () => {}},
			},
			fetch: async () => {
				checks++;
				const status = paymentStatus === 'approved' ? 'success' : 'processing';
				return {ok: true, json: async () => ({success: true, status, paymentStatus, expiresAt})};
			},
			dyAlert() { retries++; }, setInterval() {}, clearInterval() {},
			clearTimeout() {}, setTimeout(callback) { poll = callback; },
		});
		await new Promise(resolve => setImmediate(resolve));
		assert.equal(timer.textContent, '00:00');
		assert.equal(checks, 1);
		assert.equal(reloads, paymentStatus === 'approved' ? 1 : 0);
		assert.equal(retries, paymentStatus === 'expired' ? 1 : 0);
		assert.equal(Boolean(poll), paymentStatus === 'uncertain');
	}
});
