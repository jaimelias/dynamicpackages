
jQuery(async () => {
	timePicker();
	validateCheckPricesForm();
	forceAvailability();

	const containers = jQuery('.dy_package_booking_form_container');
	if (!containers.length && !document.querySelector('[data-coupon-expires]')) return;

	const setDefaultCoupon = bindCouponFields();
	try {
		const args = await getNonce();
		if (!Number.isFinite(args?.site_timestamp) || args.site_timestamp <= 0) {
			throw new Error('Missing site timestamp');
		}
		watchCouponExpiry(args.site_timestamp, setDefaultCoupon);
		if (!containers.length) return;

		await datePicker(args);
		containers.find('button.dy_check_prices').prop('disabled', false);
	} catch {
		containers.each(function () {
			const form = jQuery(this).find('.dy_package_booking_form');
			form.find('button.dy_check_prices').prop('disabled', true);
			const message = jQuery('<p>', {role: 'alert'}).text(form.attr('data-calendar-error'));
			const retry = jQuery('<button>', {type: 'button', class: 'pure-button'})
				.text(form.attr('data-calendar-retry')).on('click', () => window.location.reload());
			form.append(message, retry);
		});
	}
});

const forceAvailability = () => {

	if(jQuery('.dy_force_availability_link').length === 0)
	{
		return true;
	}

    jQuery('.dy_force_availability_link').on('click', function () {
        // Use the URL constructor to modify the URL
        let url = new URL(window.location.href);
        url.searchParams.set('force_availability', 'true');
		window.location = url.href;
    });

}

const datePicker = async ({site_timestamp, dy_nonce}) => {
	const formContainer = jQuery('.dy_package_booking_form_container');
	const {wpJsonUrl, post_id} = dyCoreArgs;

	if(!jQuery('#availability_calendar').length)
{
		jQuery('<div>', {
			id: 'availability_calendar'
		}).appendTo('body');
	}

	const buildPicker = async () => {
		
		const endpoint = new URL(`${wpJsonUrl}/dynamicpackages/disabled-dates/${post_id}`);
		endpoint.searchParams.set('dy_nonce', dy_nonce);
		endpoint.searchParams.set('stamp', Date.now());

		const datePickerState = {
			start_date: null,
			end_date: null
		};

		const forms = formContainer.find('.dy_package_booking_form');
		const isForced = form => form.find('input[name="force_availability"]').val() === 'true';
		const requests = [];
		// An editor can still force a date when the external calendar is unavailable.
		if (forms.toArray().some(form => !isForced(jQuery(form)))) {
			requests.push('start_date');
			if (forms.find('input.dy_date_picker[name="end_date"]').length) requests.push('end_date');
		}

		await Promise.all(
			requests.map(async name => {

				const url = new URL(endpoint.href);

				if(name === 'end_date')
				{
					url.searchParams.set('return', 'true');
				}

				const response = await fetch(url);

				if(!response.ok)
				{
					throw new Error(`Error ${response.status}: ${response.statusText}`);
				}

				datePickerState[name] = await response.json();

			})
		);

		const today = new Date(site_timestamp);
		const hour = today.getHours();
		const weekDay = today.getDay();
		let officeClose = 17;

		forms.each(function () {
			const thisForm = jQuery(this);
			const forceAvailability = isForced(thisForm);
			const fields = thisForm.find('input.dy_date_picker');

			fields.each(function(){
				
				const field = jQuery(this);
				const name = field.attr('name');

				let args = {
					container: '#availability_calendar',
					format: 'yyyy-mm-dd',
					firstDay: 1,
					...datePickerState[name === 'end_date' ? 'end_date' : 'start_date']
				};

				console.log({weekDay, hour, today});

				//by default 0 0 today is converted into a true boolean
				if(args.min === 1)
				{
					if(weekDay === 0 || weekDay === 6)
					{
						officeClose = 16;
					}
					
					if(hour >= officeClose)
					{
						args.min++;
					}
				}

				if(forceAvailability)
				{
					args = {...args, min: true, max: 365, disable: []};
				}

				if(name === 'end_date')
				{
					args.onOpen = () => {

						const bookingDatePicker = thisForm
							.find('input.dy_date_picker[name="start_date"]')
							.pickadate('picker');

						const bookingDateVal = bookingDatePicker.get('select');
						const endDate = thisForm
							.find('input.dy_date_picker[name="end_date"]');

						if(bookingDateVal && endDate.length !== 0)
						{
							const endDatePicker = endDate.pickadate('picker');

							endDatePicker.set({min: bookingDateVal}, { muted: true });
							endDatePicker.set('clear');
							endDatePicker.render();
						}

					}; 
				}

				const type = field.attr('type');

				if(type === 'text' || type === 'date')
				{
					if(type === 'date')
					{
						field.attr('type', 'text');
					}

					field.pickadate(args);
				}
				
				field.removeAttr('disabled').attr({
					'placeholder': null
				});

			});		

		});
	};

	await buildPicker();

	formContainer.each(function(){
		const thisForm = jQuery(this).find('.dy_package_booking_form');
		
		thisForm.find('select.booking_select').change(function(){

			thisForm.find('input.dy_date_picker').each((_, input) => {
				const field = jQuery(input);
				const picker = field.pickadate('picker');
				if (picker) picker.clear();
				else field.val('');
			});
			thisForm.find('input.dy_time_picker').val('');
		});
	});
};


const timePicker = () => {

	if(jQuery('input.dy_time_picker').length === 0)
	{
		return;
	}

	let args = {};

	const min = dyPackageEnabledTimes?.min;
	const max = dyPackageEnabledTimes?.max;
	
	if(min)
	{
		args.min = min;
	}

	if(max)
	{
		args.max = max;
	}

	console.log(args);
	
	jQuery('.dy_package_booking_form').find('input.dy_time_picker').each(function()
	{
		jQuery(this).pickatime(args);
	});	
}

const bindCouponFields = () => {
	const urlCode = new URL(window.location.href).searchParams.get('coupon');
	const automatic = new Set();

	document.querySelectorAll('.dy_package_booking_form .coupon_code_container').forEach(container => {
		const field = container.querySelector('input[name="coupon_code"]');
		const toggle = container.querySelector('.dy_coupon_toggle');
		const expand = open => {
			field.classList.toggle('hidden', !open);
			toggle.setAttribute('aria-expanded', String(open));
		};

		// An explicit ?coupon= suppresses the default, even when left empty.
		if (!field.value && urlCode !== null) field.value = urlCode.trim();
		if (field.value) expand(true);
		else if (urlCode === null) {
			const applyCode = code => {
				field.value = code;
				if (code) expand(true);
			};
			automatic.add(applyCode);
			field.addEventListener('input', () => automatic.delete(applyCode), {once: true});
		}

		toggle.addEventListener('click', () => {
			const open = field.classList.contains('hidden');
			expand(open);
			(open ? field : toggle).focus();
		});
	});
	return code => automatic.forEach(applyCode => applyCode(code));
};

// Recheck open tabs at the next cutoff without relying on the visitor's timezone.
const watchCouponExpiry = (siteTimestamp, setDefaultCoupon) => {
	const banners = document.querySelectorAll('.dy_coupon');
	const started = performance.now();
	let previous = '';
	const refresh = () => {
		const now = siteTimestamp + (performance.now() - started);
		let code = '';
		let next = Infinity;
		banners.forEach(banner => {
			const expires = Number(banner.dataset.couponExpires ?? Infinity);
			banner.hidden = !(now < expires);
			if (banner.hidden) return;
			next = Math.min(next, expires);
			if (!code && banner.dataset.autoCoupon) code = banner.dataset.autoCoupon;
		});
		if (code !== previous) {
			setDefaultCoupon(code);
			previous = code;
		}
		if (next < Infinity) setTimeout(refresh, Math.min(next - now, 86400000));
	};
	refresh();
};

const getPackageBookingInvalids = thisForm => {
	const invalids = [];
	let required = ['start_date', 'start_hour', 'route', 'transport_type'];
	const data = formToArray(thisForm);
	const bookingDate = data.find(value => value.name === 'start_date');
	const endDate = data.find(value => value.name === 'end_date');
	const transport = thisForm.find('[name="transport_type"]');
	if (transport.length && transport.val() === '') invalids.push('transport_type');
	data.forEach(({name, value}) => {
		if (name === 'end_date' && value !== '') required = [...required, 'end_date', 'end_hour'];
	});
	data.forEach(({name, value}) => {
		if (required.includes(name) && value === ''
			&& !thisForm.find('[name="' + name + '"]').is('[data-scheduled-hour]:not([required])')) invalids.push(name);
	});
	if (bookingDate && endDate && new Date(bookingDate.value) > new Date(endDate.value)) {
		invalids.push('start_date', 'end_date');
	}
	return invalids;
};

const validateCheckPricesForm = () => {

	const {post_id} = dyCoreArgs;

	const formContainer = jQuery('.dy_package_booking_form_container');

	if(formContainer.length === 0)
	{
		return false;
	}

	jQuery(formContainer).each(function () {

		const thisForm = jQuery(this).find('.dy_package_booking_form');
		const submitButton = jQuery(thisForm).find('button.dy_check_prices');
		const startingAt = parseInt(jQuery(thisForm).attr('data-starting-at'));
		const title = jQuery(thisForm).attr('data-title');
		const transportTypeField = jQuery(thisForm).find('[name="transport_type"]');
		const departureContainer = jQuery(thisForm).find('.departure_route_container');
		const returnContainer = jQuery(thisForm).find('.return_route_container');
		const routeField = jQuery(thisForm).find('[name="route"]')
		const scheduleField = jQuery(thisForm).find('input.schedule')
		const scheduleConfig = thisForm.find('[data-schedule-options]');
		const scheduleOptions = scheduleConfig.data('schedule-options');
		const updateScheduleHours = () => {
			if (!scheduleOptions) return;

			const reverse = routeField.val() === '1';
			const oneWay = transportTypeField.val() === '0';
			const checkInLabel = scheduleConfig.data('check-in-label');
			thisForm.find('[data-scheduled-hour]').each((_, select) => {
				const isReturn = select.name === 'end_hour';
				const direction = isReturn !== reverse ? 'end_hour' : 'start_hour';
				const options = isReturn && oneWay ? [] : scheduleOptions[direction];
				const previous = select.dataset.direction === direction ? select.value : '';
				select.replaceChildren(new Option('---', ''));
				options.forEach(({hour, check_in}) => {
					const label = check_in ? `${hour} (${checkInLabel} ${check_in})` : hour;
					select.add(new Option(label, hour));
				});
				select.value = options.length === 1 ? options[0].hour : previous;
				if (select.selectedIndex < 0) select.selectedIndex = 0;
				select.dataset.direction = direction;
				select.required = options.length > 0;
				jQuery(select).closest('[data-scheduled-hour-field]').prop('hidden', options.length === 0);
			});
		};

		formToArray(thisForm).forEach(v => {
			const {name, value} = v;
			const cookieName = `${name}_${post_id}`;
			const cookieValue = getCookie(cookieName);
			const field = jQuery(thisForm).find('[name="'+name+'"]');

			if(value === '' && cookieValue && !name.startsWith('coupon_code'))
			{
				jQuery(field).val(cookieValue);
			}
		});


		const showHideTransportContainers = (transportTypeField, routeField) => {

			if(transportTypeField.length === 0 || routeField.length === 0) return;

			const transportTypeVal = jQuery(transportTypeField).find('option:selected').val();
			const routeSelect = jQuery(routeField).find('option:selected')
			const routeSelectVal = jQuery(routeSelect).val();
			const routeSelectText = jQuery(routeSelect).text();
			const [routeOrigin = '', routeDestination = ''] = routeSelectText.split(' - ');
			const scheduleArr = (scheduleField.length !== 0) ? scheduleField.val().split(' - ') : [];
			let departureSchedule = ''
			let returnSchedule = ''

			if(scheduleArr.length === 2) {
				if(routeSelectVal === '0')
				{
					departureSchedule = ` (${scheduleArr[0]})`
					returnSchedule = ` (${scheduleArr[1]})`
				}
				else if(routeSelectVal === '1')
				{
					departureSchedule = ` (${scheduleArr[1]})`
					returnSchedule = ` (${scheduleArr[0]})`
				}
			}

			if(transportTypeVal === '0')
			{
				departureContainer.removeClass('hidden')
				returnContainer.addClass('hidden')
				jQuery(thisForm).find('.departure_route_label').html(`${routeOrigin} &raquo; ${routeDestination}${departureSchedule}`)
				jQuery(thisForm).find('.return_route_label').text('')
				jQuery(thisForm).find('[name="end_date"]').val('');
				jQuery(thisForm).find('[name="end_hour"]').val('');
			}
			else if(transportTypeVal === '1')
			{
				departureContainer.removeClass('hidden')
				returnContainer.removeClass('hidden')
				jQuery(thisForm).find('.departure_route_label').html(`${routeOrigin} &raquo; ${routeDestination}${departureSchedule}`)
				jQuery(thisForm).find('.return_route_label').html(`${routeDestination} &raquo; ${routeOrigin}${returnSchedule}`)
			}
			else{
				jQuery(departureContainer).addClass('hidden')
				jQuery(returnContainer).addClass('hidden')
				jQuery(thisForm).find('.departure_route_label').text('')
				jQuery(thisForm).find('.return_route_label').text('')		
			}


		}

		updateScheduleHours();
		transportTypeField.add(routeField).on('change', updateScheduleHours);
		if(transportTypeField.length !== 0)
		{
			showHideTransportContainers(transportTypeField, routeField)

			transportTypeField.change(function() {

				showHideTransportContainers(this, routeField)
			})

			routeField.change(function() {
				showHideTransportContainers(transportTypeField, this)
			})
		}


		const feedback = bindPackageFormFeedback(thisForm, () => getPackageBookingInvalids(thisForm),
			thisForm.attr('data-validation-error'), control => {
				const start = thisForm.find('[name="start_date"]').val();
				const end = thisForm.find('[name="end_date"]').val();
				if (['start_date', 'end_date'].includes(control.name) && start && end && new Date(start) > new Date(end)) {
					return thisForm.attr('data-date-order');
				}
				return thisForm.attr(control.value ? 'data-field-invalid' : 'data-field-required');
			});
		thisForm.on('submit', async event => {
			event.preventDefault();
			if (submitButton.prop('disabled')) return;
			const data = formToArray(thisForm);
			const invalids = feedback.report();
			let paxNum = 0;

			if(invalids.length === 0)
			{
				data.forEach(v => {
					const {name, value} = v;

					if(['pax_regular', 'pax_discount', 'pax_free'].includes(name))
					{
						paxNum += parseInt(value);
					}
				});

				formToArray(thisForm).forEach(v => {
					const {name, value} = v;
					
					if(name && name !== 'force_availability')
					{
						if(name !== 'hash' || !name.startsWith('coupon_code_'))
						{
							setCookie(`${name}_${post_id}`, value, 1);
						}
					}
				});

				if(typeof gtag !== 'undefined' && startingAt)
				{

					//send to all
					sendGa4Event( 'add_to_cart', {
						currency: 'USD',
						value: startingAt,
						items : [title]
					});

					//send to analytics only
					sendGa4Event( 'package_pax_num', {
						value: paxNum
					});
				}

				if(typeof fbq !== 'undefined')
				{
					fbq('track', 'AddToCart');
				}

				createFormSubmit(thisForm);
			}

		});
	});

};
