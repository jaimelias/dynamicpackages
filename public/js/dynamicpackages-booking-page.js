

jQuery(() => {
	bindPackageCheckoutForm();
	selectGateway();
	addOnsCalc();
	reValidateDate();
	bindAuthorizedLink();
});

const localRegex = /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?$/;

const reValidateDate = async () => {
    // Disables booking form if the date is also disabled by the API endpoint


	const thisForm = jQuery('#dy_package_request_form');

	if (thisForm.attr('data-availability-forced') === 'true')
	{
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
        const { site_timestamp, dy_nonce } = (await getNonce()) ?? {};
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

		const endDateParam = url.searchParams.get('end_date');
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

        if (Array.isArray(disable) && disable.length > 0) {
            const formattedDisabledDates = disable
                .filter(d => Array.isArray(d) && d.length === 3)
                .map(([year, month, day]) => `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')} 00:00:00`);

            if (formattedDisabledDates.includes(bookingDateStr) || (hasValidEndDate && formattedDisabledDates.includes(endDateStr))) {
                disableBookingForm(thisForm);
            }
        }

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


const selectGateway = () => {
	
	const thisForm = jQuery('#dy_package_request_form');
	const cardRequiredFields = ['country', 'city', 'address', 'CCNum', 'ExpMonth', 'ExpYear', 'CVV2'];

	const buttons = jQuery('#dy_payment_buttons').find('button');
	buttons.attr({'aria-controls': 'dy_package_request_form', 'aria-expanded': 'false', 'aria-pressed': 'false'});
	jQuery('#dy_crypto_alert').attr('aria-live', 'polite');

	jQuery(buttons).each(function(){

		jQuery(this).click(function(){
			if (this.disabled) return;

			const thisButton = jQuery(this);
			buttons.attr({'aria-expanded': 'false', 'aria-pressed': 'false'});
			thisButton.attr({'aria-expanded': 'true', 'aria-pressed': 'true'});
			const id = jQuery(thisButton).attr('data-id');
			const type = jQuery(thisButton).attr('data-type');
			const branding = jQuery(thisButton).attr('data-branding');
			let networks = jQuery(thisButton).attr('data-networks') || '';
			const cryptoForm = jQuery('#dy_crypto_form');
			const networkSelect = jQuery(cryptoForm).find('select[name="dy_network"]');

			jQuery(networkSelect).removeClass('required').html('<option value="" selected>--</option>');
			jQuery('#dy_crypto_alert').addClass('hidden');

			if(type === 'card-on-site')
			{
				jQuery('#dy_card_payment_conditions').removeClass('hidden');
				jQuery('.dy_card_form_fields').removeClass('hidden');

				cardRequiredFields.forEach(name => {
					jQuery(thisForm).find('[name="'+name+'"]').addClass('required');
				});
			}
			else
			{
				if(type === 'card-off-site')
				{
					jQuery('#dy_card_payment_conditions').removeClass('hidden');
				}
				else 
				{
					jQuery('#dy_card_payment_conditions').addClass('hidden');
				}
				
				jQuery('.dy_card_form_fields').addClass('hidden');

				cardRequiredFields.forEach(name => {
					jQuery(thisForm).find('[name="'+name+'"]').removeClass('required').removeClass('invalid_field');
				});
			}

			if(type === 'crypto')
			{
				
				jQuery(networkSelect).addClass('required');
				jQuery(cryptoForm).removeClass('hidden');

				networks = JSON.parse(networks);

				for (let k in networks) 
				{
					const options = jQuery('<option></option>').attr({'value': k}).html(networks[k].name);
					jQuery(networkSelect).append(options);
				}

				setTimeout(()=>{
					jQuery(networkSelect).focus();
				}, 200)

				jQuery(networkSelect).change(function(){
					const thisField = jQuery(this);
					const value = jQuery(thisField).val();
					const text = jQuery(thisField).find('option:selected').text();

					jQuery('#dy_crypto_network_code').text(value.toUpperCase());
					jQuery('#dy_crypto_network_name').text(text);
					jQuery('#dy_crypto_alert').removeClass('hidden');
				});

			}
			else
			{
				jQuery(thisForm).find('input[name="first_name"]').focus();
				jQuery('#dy_crypto_form').addClass('hidden');
			}

			jQuery('#dy_checkout_branding').html(branding);
			jQuery(thisForm).removeClass('hidden');
			jQuery(thisForm).find('input[name="dy_request"]').val(id);
			dyPackageFormFeedback.get(thisForm[0])?.refresh();
		});
	});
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
	for (const button of buttons) {
		button.disabled = button.hidden = !choices.includes(button);
		button.classList.toggle('hidden', button.hidden);
	}
	const prompt = document.getElementById('dy_payment_prompt');
	if (prompt) {
		prompt.hidden = !hasPayment;
		document.getElementById('dy_quote_prompt').hidden = hasPayment;
	}

	// Never silently switch a selected payment method to an estimate or another gateway.
	if (selected && (selected.disabled || (group.hidden && choices.length > 1))) {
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

const getUpdatedCheckoutArgs = () => {
		
	if(defaultCheckoutArgs)
	{
		const {amount, regular_amount, total, add_ons = [], pax_num} = defaultCheckoutArgs;
		const add_ons_id = [];

		const thisForm = jQuery('#dy_package_request_form');
		
		jQuery('#dynamic_table').find('select.add_ons').each(function(){
			const field = jQuery(this);
			
			if(parseInt(jQuery(field).val()) === 1)
			{
				add_ons_id.push(parseFloat(jQuery(field).attr('data-id')));
			}
		});
		
		jQuery(thisForm).find('[name="add_ons"]').val(add_ons_id.join(','));
		
		// Match PHP: round the combined extras once, then add them in full as cents.
		const extra = add_ons.reduce((sum, item) =>
			add_ons_id.includes(Number(item.id)) ? sum + Number(item.price) * pax_num : sum, 0);
		const cents = Math.round(Number((extra * 100).toFixed(8)));
		const withExtras = base => (Math.round(base * 100) + cents) / 100;
		return {
			...defaultCheckoutArgs,
			total: withExtras(total),
			amount: withExtras(amount),
			regular_amount: withExtras(regular_amount),
		};
	}
};

const addOnsCalc = () => {
	const fields = jQuery('#dynamic_table').find('select.add_ons');
	const update = initial => {
		const {amount, regular_amount, total, outstanding} = getUpdatedCheckoutArgs();
		updateGatewayChoices(total, initial);
		if (initial && !fields.toArray().some(field => field.value === '1')) return;
		const values = {dy_calc_amount: amount, dy_calc_regular: regular_amount, dy_calc_total: total, dy_calc_outstanding: outstanding};
		jQuery('.dy_calc').each(function () {
			Object.entries(values).forEach(([klass, value]) => {
				if (jQuery(this).hasClass(klass)) jQuery(this).text(value);
			});
		});
		const form = jQuery('#dy_package_request_form');
		let status = form.prev('.dy-total-status');
		if (!status.length) status = jQuery('<p>', {class: 'dy-total-status', role: 'status'}).insertBefore(form);
		status.text((form.attr('data-total-status') || '').replace('%1$s', amount).replace('%2$s', total).replace('%3$s', outstanding));
	};
	fields.on('change', () => update(false));
	update(true);
};

const getPackageCheckoutInvalids = thisForm => {
	const invalids = [];
	formToArray(thisForm).forEach(({name, value}) => {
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
};

const checkoutFormSubmit = () => {
	const thisForm = jQuery('#dy_package_request_form');
	if (thisForm.attr('data-availability-blocked') === 'true' || thisForm.attr('aria-busy') === 'true') return false;
	const invalids = dyPackageFormFeedback.get(thisForm[0]).report();
	if (invalids.length > 0) {
		if (invalids.includes('country') || invalids.includes('country_calling_code')) countryDropdown();
		return false;
	}

	const checkoutArgs = getUpdatedCheckoutArgs();
	populateCheckoutForm(thisForm);
	// A theme may also load trackers that collect the current URL.
	const signed = thisForm.find('input[name="dy_signature"]').length > 0;
	if (!signed && typeof fbq !== 'undefined') fbq('track', 'Lead');
	if (!signed && typeof gtag !== 'undefined') {
		const dyRequestVal = thisForm.find('[name="dy_request"]').val();
		const excludedPurchase = ['contact', 'estimate_request'];
		if (!excludedPurchase.includes(dyRequestVal)) {
			const checkoutEventArgs = getCheckoutEventArgs({...checkoutArgs});
			sendGa4Event('begin_checkout', checkoutEventArgs);
			sendGa4Event('add_payment_info', {...checkoutEventArgs, payment_type: dyRequestVal});
		}
	}
	thisForm.attr('aria-busy', 'true');
	let status = thisForm.next('.dy-submit-status');
	if (!status.length) status = jQuery('<p>', {class: 'dy-submit-status', role: 'status'}).insertAfter(thisForm);
	status.text(thisForm.attr('data-submitting'));
	Promise.resolve(createFormSubmit(thisForm)).then(result => {
		if (result === false) { thisForm.removeAttr('aria-busy'); status.text(''); }
	}).catch(error => {
		thisForm.removeAttr('aria-busy');
		thisForm.find('button').prop('disabled', false);
		status.text(thisForm.attr('data-submit-error'));
		console.error('Unable to submit booking form:', error);
	});
	return false;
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
		currency: 'USD',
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

const populateCheckoutForm = form => {
	
	const checkoutArgs = getUpdatedCheckoutArgs();

	for(let key in checkoutArgs)
	{
		if(checkoutArgs.hasOwnProperty(key))
		{
			const value = checkoutArgs[key];

			if(typeof value === 'string' || typeof value === 'number' || value === null)
			{
				jQuery(form).append(jQuery('<input>').attr({'type': 'hidden', 'name': key, 'value': value}));						
			}
		}
	}		
}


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
