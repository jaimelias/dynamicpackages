

jQuery(() => {
	const syncCardYears = bindCardYears();
	bindPackageCheckoutForm();
	selectGateway();
	addOnsCalc();
	reValidateDate(syncCardYears);
	bindAuthorizedLink();
});

const cardExpiryYear = (timestamp, timeZone, siteOffset) => {
	// WordPress also accepts fixed offsets, which older Intl implementations reject.
	const pattern = /^([+-])(\d{2}):(\d{2})$/;
	let offset = pattern.exec(timeZone);
	if (!offset) {
		try {
			return Number(new Intl.DateTimeFormat('en-US', {timeZone, year: 'numeric'}).format(timestamp));
		} catch {
			// The browser may lack the site's timezone data.
			offset = pattern.exec(siteOffset);
		}
	}
	if (!offset) return new Date(timestamp).getUTCFullYear();
	const minutes = (Number(offset[2]) * 60 + Number(offset[3])) * (offset[1] === '-' ? -1 : 1);
	return new Date(timestamp + minutes * 60000).getUTCFullYear();
};

const bindCardYears = () => {
	const select = document.querySelector('#dy_cc_form select[name="ExpYear"][data-timezone]');
	if (!select) return;

	const yearCount = 10;
	let clockOffset = 0;
	let siteOffset = dyCoreArgs.site_offset;
	const refresh = () => {
		const first = cardExpiryYear(Date.now() + clockOffset, select.dataset.timezone, siteOffset);
		if (select.options[1]?.value === String(first) && select.options.length === yearCount + 1) return;

		const selected = select.value;
		// Defer a backward shift only while the selected year is still valid for validate_card().
		const yearsAhead = Number(selected) - first;
		if (yearsAhead >= yearCount && yearsAhead <= 20) return;
		select.options.length = 1; // Keep the empty placeholder.
		for (let year = first; year < first + yearCount; year++) {
			const value = String(year);
			select.add(new Option(value, value, false, value === selected));
		}
	};

	// Populate before gateway selection, then correct the clock when /args arrives.
	refresh();
	select.addEventListener('focus', refresh);
	window.addEventListener('pageshow', event => {
		if (event.persisted) refresh();
	});
	return (args, requestedAt) => {
		if (!Number.isFinite(args?.site_timestamp) || args.site_timestamp <= 0) return;
		const receivedAt = Date.now();
		// A server reading within the request window is consistent with the device clock.
		clockOffset = args.site_timestamp >= requestedAt && args.site_timestamp <= receivedAt
			? 0 : args.site_timestamp - receivedAt;
		siteOffset = args.package_utc_offset || args.site_offset || siteOffset;
		refresh();
	};
};

const localRegex = /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?$/;

const reValidateDate = async onSiteTime => {
    // Disables booking form if the date is also disabled by the API endpoint


	const thisForm = jQuery('#dy_package_request_form');
	const requestedAt = Date.now();

	if (thisForm.attr('data-availability-forced') === 'true')
	{
		// Non-card gateways also render hidden card fields. Add-ons can enable a disabled card button.
		if (onSiteTime && document.querySelector('#dy_payment_buttons button[data-type="card-on-site"]')) {
			onSiteTime(await getNonce().catch(() => null), requestedAt);
		}
		return true;
	}

    if (!jQuery('body').hasClass('single-packages')) return false;

	const disableBookingForm = (form, failed = false) => {
		if (!form.length) return;
		form.attr('data-availability-blocked', 'true');
		form.prop('disabled', true).find('input, select, textarea, button').prop('disabled', true);
		let notice = form.prev('.dy-availability-notice');
		if (!notice.length) notice = jQuery('<div>', {class: 'dy-availability-notice'}).insertBefore(form);
		notice.empty().append(jQuery('<p>', {role: 'alert'})
			.text(form.attr(failed ? 'data-availability-error' : 'data-availability-unavailable')));
		notice.append(jQuery('<a>', {href: atob(form.attr('data-action')), class: 'pure-button bottom-20'})
			.text(form.attr('data-availability-change')));
		if (failed) notice.append(jQuery('<button>', {type: 'button', class: 'pure-button bottom-20'})
			.text(form.attr('data-availability-retry')).on('click', () => window.location.reload()));
	};

    const isDateBefore23h = (min, today, bookingDate) => {

		if(typeof min === 'boolean') return false

		

        const limitDate = new Date(today);
        limitDate.setHours(23, 59, 59, 999);
        if (min > 1) limitDate.setDate(today.getDate() + 1);
        return bookingDate <= limitDate;
    };

	const isDateBeforeOrEqualMin = (min, today, bookingDate) => {
		if(typeof min === 'boolean') return false
		if(typeof min !== 'number') return true

		const limitDate = new Date(today)
		limitDate.setHours(0, 0, 0, 0)
		limitDate.setDate(limitDate.getDate() + (min-1))
		return bookingDate <= limitDate
	}

	const getDayOfTheWeek = date => date.getDay()

    try {

        const {wpJsonUrl, post_id} = dyCoreArgs;
        const args = await getNonce();
        onSiteTime?.(args, requestedAt);
        const { site_timestamp, dy_nonce } = args ?? {};
        const today = site_timestamp ? new Date(site_timestamp) : new Date();

		const endpoint = new URL(`${wpJsonUrl}/dynamicpackages/disabled-dates/${post_id}`);
		endpoint.searchParams.set('dy_nonce', dy_nonce);
		endpoint.searchParams.set('stamp', Date.now());

		const url = new URL(window.location.href);
		const startDate = url.searchParams.get('start_date');

		if(!startDate)
		{
			return false;
		}

		const bookingDateStr = `${startDate} 00:00:00`;

		if(!localRegex.test(bookingDateStr))
		{
			return false;
		}

		const bookingDate = new Date(bookingDateStr);

		if(Number.isNaN(bookingDate.getTime()))
		{
			return false;
		}

		const checkout = defaultCheckoutArgs.checkout_date;
		const endDateParam = checkout ? null : url.searchParams.get('end_date');
		const endDateStr = endDateParam ? `${endDateParam} 00:00:00` : '';
		let endDate;

		if(localRegex.test(endDateStr))
		{
			const parsedEndDate = new Date(endDateStr);

			if(!Number.isNaN(parsedEndDate.getTime()))
			{
				endDate = parsedEndDate;
			}
		}

		const hasValidEndDate = Boolean(endDate);

        const response = await fetch(endpoint);
        if (!response.ok) throw new Error(`Error ${response.status}: ${response.statusText}`);

        const data = await response.json();
        const { disable, min } = data;
        let officeClose = [0, 6].includes(today.getDay()) ? 16 : 17;


        if (today.getHours() >= officeClose && isDateBefore23h(min, today, bookingDate)) {
            disableBookingForm(thisForm)
        }
		if(isDateBeforeOrEqualMin(min, today, bookingDate))
		{
			disableBookingForm(thisForm)
		}

		// Use the server's final stay. Explicit closures include arrival and exclude checkout.
		const closed = disable.some(entry => {
			if (!Array.isArray(entry) || entry.length !== 3) return false;
			const [year, month, day] = entry;
			const date = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
			return checkout ? date >= startDate && date < checkout
				: date === startDate || (hasValidEndDate && date === endDateParam);
		});
		if (closed) return disableBookingForm(thisForm);

		const bookingDayOfTheWeek = getDayOfTheWeek(bookingDate)
		const endDayOfTheWeek = hasValidEndDate ? getDayOfTheWeek(endDate) : undefined
		// The picker uses ISO Sunday 7. Date.getDay() and older calendars use 0.
		const disableDaysOfTheWeek = disable.filter(Number.isInteger).map(day => day === 7 ? 0 : day);
		const forcedEnabledDates = disable
			.filter(d => Array.isArray(d) && d.length === 4 && d[3] === 'inverted')
			.map(([year, month, day]) => `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')} 00:00:00`);


		if(disableDaysOfTheWeek.includes(bookingDayOfTheWeek))
		{

			let disableByBookingDay = true

			
			if(forcedEnabledDates.includes(bookingDateStr))
			{
				disableByBookingDay = false
			}


			if(disableByBookingDay)
			{
				
				disableBookingForm(thisForm);
			}
		}

		if(localRegex.test(endDateStr) && disableDaysOfTheWeek.includes(endDayOfTheWeek))
		{
			let disableByEndDay = true

			if(forcedEnabledDates.includes(endDateStr))
			{
				disableByEndDay = false
			}

			if(disableByEndDay)
			{
				disableBookingForm(thisForm);
			}
		}

    } catch (error) {
        disableBookingForm(thisForm, true);
        console.error('Unable to revalidate booking availability:', error);
    }
};


const setCardFields = active => {
	const fields = jQuery('.dy_card_form_fields').toggleClass('hidden', !active).find('[name]');
	fields.toggleClass('required', active);
	// Clear card details on deactivation. The picker keeps the saved ISO for a later return.
	if (!active) fields.val('').removeClass('invalid_field');
	fields.filter('input.countrylist').each((_, field) => {
		if (field.required === active) return;
		field.required = active;
		field.disabled = !active;
		countryPickers.get(field)?.refresh();
	});
};

const selectGateway = () => {
	const form = jQuery('#dy_package_request_form');
	const buttons = jQuery('#dy_payment_buttons').find('button');
	const crypto = jQuery('#dy_crypto_form');
	const network = crypto.find('select[name="dy_network"]');
	const networkAlert = jQuery('#dy_crypto_alert').attr('aria-live', 'polite');

	network.on('change', function () {
		jQuery('#dy_crypto_network_code').text(this.value.toUpperCase());
		jQuery('#dy_crypto_network_name').text(this.selectedOptions[0]?.text || '');
		networkAlert.toggleClass('hidden', !this.value);
	});

	buttons.attr({'aria-controls': 'dy_package_request_form', 'aria-expanded': 'false', 'aria-pressed': 'false'});
	buttons.on('click', function () {
		if (this.disabled || form.attr('aria-busy') === 'true') return;

		const {id, type, branding, networks} = this.dataset;
		buttons.attr({'aria-expanded': 'false', 'aria-pressed': 'false'});
		jQuery(this).attr({'aria-expanded': 'true', 'aria-pressed': 'true'});
		setCardFields(type === 'card-on-site');
		jQuery('#dy_card_payment_conditions').toggleClass('hidden', !['card-on-site', 'card-off-site'].includes(type));

		const isCrypto = type === 'crypto';
		network.toggleClass('required', isCrypto).html('<option value="" selected>--</option>');
		crypto.toggleClass('hidden', !isCrypto);
		networkAlert.addClass('hidden');
		if (isCrypto) {
			for (const [value, item] of Object.entries(JSON.parse(networks || '{}'))) {
				network.append(jQuery('<option>').val(value).text(item.name));
			}
			setTimeout(() => network.focus(), 200);
		} else {
			form.find('input[name="first_name"]').focus();
		}

		jQuery('#dy_checkout_branding').html(branding);
		form.removeClass('hidden').find('input[name="dy_request"]').val(id);
		form.find('input[name="gateway_fee"]').val(this.dataset.fee || '0');
		dyPackageFormFeedback.get(form[0])?.refresh();
	});
};

// Match add_on_cents in PHP, including ten-decimal precision at half-cent ties.
const checkoutCents = amount => {
	const scaled = Math.round(Number((amount * 1e10).toPrecision(15)));
	return Math.round(scaled / 1e8);
};

const updateGatewayChoices = (total, initial = false) => {
	const group = document.getElementById('dy_payment_buttons');
	if (!group) return;

	const buttons = Array.from(group.querySelectorAll('button'));
	const selected = buttons.find(button => button.getAttribute('aria-pressed') === 'true');
	const available = buttons.filter(({dataset: {min, max, fallback}}) =>
		!fallback && (min === undefined || (total >= Number(min) && total <= Number(max))));
	const hasPayment = available.some(button => button.dataset.id !== 'estimate_request');
	const choices = hasPayment ? available : buttons.filter(button => button.dataset.id === 'estimate_request');
	const choiceSet = new Set(choices);
	for (const button of buttons) {
		button.disabled = button.hidden = !choiceSet.has(button);
		button.classList.toggle('hidden', button.hidden);
	}
	const prompt = document.getElementById('dy_payment_prompt');
	if (prompt) {
		prompt.hidden = !hasPayment;
		document.getElementById('dy_quote_prompt').hidden = hasPayment;
	}

	// Never silently switch a selected payment method to an estimate or another gateway.
	if (selected && (selected.disabled || (group.hidden && choices.length > 1))) {
		if (selected.dataset.type === 'card-on-site') setCardFields(false);
		selected.setAttribute('aria-pressed', 'false');
		selected.setAttribute('aria-expanded', 'false');
		jQuery('#dy_package_request_form').addClass('hidden').find('input[name="dy_request"]').val('');
	}
	if (initial && choices.length === 1) {
		choices[0].click();
		group.hidden = true;
	} else if (choices.length !== 1 || selected?.disabled) {
		group.hidden = false;
	}
};

// Only the selected extras change in the browser. Keep the server's package prices intact.
const withSelectedAddOns = (pricing, ids) => {
	const selectedIds = new Set(ids);
	const selected = pricing.add_ons.filter(item => selectedIds.has(Number(item.id)));
	const extra = selected.reduce((sum, item) => sum + Number(item.price) * pricing.guest_count, 0);
	const cents = checkoutCents(extra);
	return {
		...pricing,
		selected_add_ons: selected,
		add_ons_cents: cents,
		list_total_cents: pricing.list_subtotal_cents + cents,
		booking_total_cents: pricing.subtotal_cents + cents,
		due_now_cents: pricing.package_due_cents + cents,
	};
};

// Keep the existing dollar fields at the form and analytics boundary.
const getUpdatedCheckoutArgs = () => {
	const {pricing, ...booking} = defaultCheckoutArgs;
	return {
		...booking,
		pax_num: pricing.guest_count,
		pax_regular: pricing.regular.quantity,
		pax_discount: pricing.discount.quantity,
		pax_free: pricing.free_quantity,
		currency_name: pricing.currency,
		amount: pricing.booking_total_cents / 100,
		regular_amount: pricing.list_total_cents / 100,
		coupon_code: pricing.coupon_code,
		coupon_discount: pricing.coupon_percent,
		coupon_discount_amount: pricing.discount_cents / 100,
		total: pricing.due_now_cents / 100,
		outstanding: pricing.outstanding_cents / 100,
		payment_type: pricing.payment_type,
		deposit: pricing.deposit_percent,
	};
};

const addOnsCalc = () => {
	const fields = jQuery('#dynamic_table').find('select.add_ons');
	const form = jQuery('#dy_package_request_form');
	const {pricing} = defaultCheckoutArgs;
	const update = initial => {
		const ids = fields.toArray().filter(field => field.value === '1').map(field => Number(field.dataset.id));
		form.find('[name="add_ons"]').val(ids.join(','));
		const quote = ids.length ? withSelectedAddOns(pricing, ids) : pricing;
		defaultCheckoutArgs.pricing = quote;
		const total = quote.due_now_cents / 100;
		updateGatewayChoices(total, initial);
		if (initial && !ids.length) return;

		const amount = quote.booking_total_cents / 100;
		const outstanding = quote.outstanding_cents / 100;
		jQuery('.dy_calc_amount').text(amount);
		jQuery('.dy_calc_regular').text(quote.list_total_cents / 100);
		jQuery('.dy_calc_total').text(total);
		jQuery('.dy_calc_outstanding').text(outstanding);
		let status = form.prev('.dy-total-status');
		if (!status.length) status = jQuery('<p>', {class: 'dy-total-status', role: 'status'}).insertBefore(form);
		status.text((form.attr('data-total-status') || '').replace('%1$s', amount).replace('%2$s', total).replace('%3$s', outstanding));
	};
	fields.on('change', () => update(false));
	update(true);
};

const getPackageCheckoutInvalids = thisForm => {
	const invalids = [];
	const yappy = thisForm.find('[name="dy_request"]').val() === 'yappy_v2';
	formToArray(thisForm).forEach(({name, value}) => {
		if (yappy && ((name === 'country_calling_code' && !/^\+?507$/.test(value))
			|| (name === 'phone' && !/^\d{8}$/.test(value)))) {
			invalids.push(name);
			return;
		}
		if (thisForm.find(`[name="${name}"]`).hasClass('required')
			&& (!value || !isValidValue({name, value, thisForm}))) invalids.push(name);
	});
	return invalids;
};

const bindPackageCheckoutForm = () => {
	const form = jQuery('#dy_package_request_form');
	if (!form.length) return;
	jQuery('<p>', {class: 'dy-submit-status', role: 'status'}).insertAfter(form);
	jQuery('<p>', {class: 'dy-total-status', role: 'status'}).insertBefore(form);
	bindPackageFormFeedback(form, () => getPackageCheckoutInvalids(form), dyPackageBookingArgs.submit_error, control => {
		if (!control.value || (control.type === 'checkbox' && !control.checked)) return form.attr('data-field-required');
		if (['country_calling_code', 'phone'].includes(control.name) && form.find('[name="dy_request"]').val() === 'yappy_v2') {
			return form.attr('data-yappy-phone');
		}
		if (control.name === 'repeat_email') return form.attr('data-email-mismatch');
		if (control.name === 'email') return form.attr('data-email-invalid');
		return form.attr('data-field-invalid');
	});
	form.on('submit', event => {
		event.preventDefault();
		if (form.attr('data-availability-blocked') === 'true' || form.attr('aria-busy') === 'true') return;
		checkoutFormSubmit();
	});
	form.find('button[type="submit"]').prop('disabled', false);
	// Returning via browser history can restore a submitted form and its signing lock.
	window.addEventListener('pageshow', event => {
		if (event.persisted && form.attr('aria-busy') === 'true') window.location.reload();
	});
};

const checkoutFormSubmit = async () => {
	const thisForm = jQuery('#dy_package_request_form');
	if (thisForm.attr('data-availability-blocked') === 'true' || thisForm.attr('aria-busy') === 'true') return false;
	const invalids = dyPackageFormFeedback.get(thisForm[0]).report();
	if (invalids.length > 0) {
		// Either country field may have been autofilled before its directory loaded.
		if (invalids.includes('country_calling_code') || invalids.includes('country')) {
			countryDropdown();
		}
		return false;
	}

	const status = thisForm.next('.dy-submit-status');
	if (typeof hasTurnstileWidgets !== 'function' || !hasTurnstileWidgets()) {
		status.text(thisForm.attr('data-verification-error'));
		return false;
	}

	const checkoutArgs = getUpdatedCheckoutArgs();
	populateCheckoutForm(thisForm, checkoutArgs);
	// A theme may also load trackers that collect the current URL.
	const signed = thisForm.find('input[name="dy_signature"]').length > 0;
	if (!signed && typeof fbq !== 'undefined') fbq('track', 'Lead');
	if (!signed && typeof gtag !== 'undefined') {
		const dyRequestVal = thisForm.find('[name="dy_request"]').val();
		const excludedPurchase = ['contact', 'estimate_request'];
		if (!excludedPurchase.includes(dyRequestVal)) {
			const checkoutEventArgs = getCheckoutEventArgs(checkoutArgs);
			sendGa4Event('begin_checkout', checkoutEventArgs);
			sendGa4Event('add_payment_info', {...checkoutEventArgs, payment_type: dyRequestVal});
		}
	}
	// Only restore controls that were eligible when signing started.
	const choices = jQuery('#dy_payment_buttons button:enabled, #dynamic_table select.add_ons:enabled');
	choices.prop('disabled', true);
	thisForm.attr('aria-busy', 'true');
	status.text(thisForm.attr('data-submitting'));
	try {
		if (await createFormSubmit(thisForm) !== false) return;
	} catch (error) {
		console.error('Unable to submit booking form:', error);
	}
	choices.prop('disabled', false);
	thisForm.removeAttr('aria-busy');
	thisForm.find('button[type="submit"]').prop('disabled', thisForm.attr('data-availability-blocked') === 'true');
	status.text(thisForm.attr('data-submit-error'));
};

const getCheckoutEventArgs = checkoutArgs => {
	
	let {post_id, title, pax_num, amount, regular_amount, coupon_code, coupon_discount, coupon_discount_amount, categories} = checkoutArgs;

	if(!regular_amount)
	{
		regular_amount = amount;
	}

	let item1 = {
		item_name: title,
		item_id: `post_${post_id}`,
		price: (regular_amount / pax_num),
		quantity: pax_num
	};

	if(Array.isArray(categories))
	{
		if(categories.length > 0)
		{
			categories.forEach((c, i) => {
				let txt = document.createElement('textarea');
				txt.innerHTML = c;
				const category = txt.value;
				const key = (!i) ? 'item_category' : `item_category${i+2}`;
				item1[key] = category;
			});
		}
	}

	let output = {
		value : amount,
		currency: checkoutArgs.currency_name,
		items: [item1],
	};

	if(coupon_code && coupon_discount > 0 && coupon_discount_amount > 0)
	{
		output.coupon = coupon_code;
		output.items[0].coupon = coupon_code;
		output.items[0].discount = (coupon_discount_amount / pax_num);
	}

	return output;
};

const populateCheckoutForm = (form, checkoutArgs) => {
	// Replace the generated fields if the user retries after a failed submission.
	form.find('.dy-checkout-field').remove();
	for (const [name, value] of Object.entries(checkoutArgs)) {
		if (typeof value === 'string' || typeof value === 'number' || value === null) {
			form.append(jQuery('<input>').attr({type: 'hidden', class: 'dy-checkout-field', name, value}));
		}
	}
};

const bindAuthorizedLink = () => {
	const controls = document.querySelector('.dy_authorized_link');
	if (!controls) return;

	const select = controls.querySelector('select');
	const button = controls.querySelector('.dy_copy_link');
	const status = controls.querySelector('[role="status"]');

	const update = () => {
		const option = select.selectedOptions[0];
		button.disabled = !option.dataset.url;
		status.textContent = option.dataset.description || '';
	};
	select.addEventListener('change', update);
	update();

	button.addEventListener('click', async () => {
		const {url} = select.selectedOptions[0].dataset;
		if (!url) return;

		try {
			await navigator.clipboard.writeText(url);
			status.textContent = button.dataset.copied;
		} catch {
			status.textContent = button.dataset.error;
		}
	});
};
