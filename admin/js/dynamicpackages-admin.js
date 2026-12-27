jQuery(() => {
	'use strict';
	

	if(jQuery('.timepicker').length > 0 && typeof jQuery.fn.pickatime === 'function') {
		jQuery('.timepicker:enabled').pickatime({interval: 15});
	}
	initPackageSchedules();
	
	if(jQuery('.datepicker').length > 0 &&  typeof jQuery.fn.pickadate === 'function') {
		jQuery('.datepicker').pickadate({format: 'yyyy-mm-dd'});
	}

	handleParentAttr();
	handlePackageType();
	handlePackageSchema();
	handlePackagePayment();
	handleMinMaxPax();
	initPackageTables();

	if(jQuery('#package_payment').length !== 0)
	{
		jQuery('#package_payment').change(() => {
			handlePackagePayment();
		})
	}

	const packageType = document.getElementById('package_type');
	const seasonCount = document.getElementById('package_num_seasons');
	let previousType = packageType?.value;

	jQuery(packageType).on('change', () => {
		const previousCount = seasonCount?.value;
		handlePackageType();
		handlePackageSchema();

		if (seasonCount && seasonCount.value !== previousCount) {
			seasonCount.dispatchEvent(new Event('change', { bubbles: true }));
		}
		renderPackageOccupancyTables({ reset: previousType === '1' && packageType.value !== '1' });
		previousType = packageType.value;
		handleSaveAndRefresh();
	});

	seasonCount?.addEventListener('change', () => {
		if (packageType?.value === '1') {
			renderPackageOccupancyTables({ pruneSeasons: true });
		}
	});

	jQuery('#package_min_persons').on('change', handleMinMaxPax);

	if(jQuery('#package_by_hour').length !== 0){
		jQuery('#package_by_hour').change(function () {
			const byHourVal = jQuery(this).val()

			console.log({byHourVal})

			if(byHourVal === '0')
			{
				jQuery('#package_min_hour').val('')
				jQuery('#package_max_hour').val('')
			}
			else if(byHourVal === '1')
			{
				jQuery('#package_min_hour').val('12:00 AM')
				jQuery('#package_max_hour').val('11:30 PM')
			}
		})
	}
	
});

const initPackageSchedules = () => {
	jQuery('[data-package-schedule]:not([data-inherited])').each((_, element) => {
		const editor = jQuery(element);
		const rows = editor.find('[data-schedule-rows]');
		const hourField = editor.find('[data-schedule-hours]');
		let nextRowIndex = rows.children().length;
		const updateMoveButtons = () => {
			const items = rows.children();
			items.find('[data-move-schedule-row]').prop('disabled', false);
			items.first().find('[data-move-schedule-row="up"]').prop('disabled', true);
			items.last().find('[data-move-schedule-row="down"]').prop('disabled', true);
		};
		updateMoveButtons();
		const encode = values => values.length > 1 ? JSON.stringify(values) : (values[0] ?? '');
		const sync = () => {
			const hours = [];
			const checkIns = [];
			rows.find('[data-schedule-row]').each((_, row) => {
				const hour = jQuery(row).find('[data-schedule-hour]').val().trim();
				const checkIn = jQuery(row).find('[data-schedule-check-in]').val().trim();
				if (hour || checkIn) {
					hours.push(hour || null);
					checkIns.push(checkIn || null);
				}
			});
			hourField.val(encode(hours));
			editor.find('[data-schedule-check-ins]').val(encode(checkIns));
		};

		editor.on('input change', '[data-schedule-hour], [data-schedule-check-in]', sync);
		editor.on('click', '[data-add-schedule-row]', () => {
			const row = element.querySelector('template').content.cloneNode(true);
			const rowIndex = nextRowIndex++;
			row.querySelectorAll('input').forEach((input, index) => {
				input.id = `${hourField.attr('id')}-choice-${rowIndex}-${index}`;
				input.previousElementSibling.htmlFor = input.id;
			});
			const inputs = jQuery(row.querySelectorAll('input'));
			rows.append(row);
			if (typeof jQuery.fn.pickatime === 'function') {
				inputs.pickatime({interval: 15});
			}
			updateMoveButtons();
			inputs.first().trigger('focus');
		});
		editor.on('click', '[data-move-schedule-row]', event => {
			const button = jQuery(event.currentTarget);
			const row = button.closest('[data-schedule-row]');
			if (button.attr('data-move-schedule-row') === 'up') {
				row.insertBefore(row.prev());
			} else {
				row.insertAfter(row.next());
			}
			updateMoveButtons();
			sync();
		});
		editor.on('click', '[data-remove-schedule-row]', event => {
			const row = jQuery(event.currentTarget).closest('[data-schedule-row]');
			row.find('input').each((_, input) => jQuery(input).data('pickatime')?.stop?.());
			row.remove();
			updateMoveButtons();
			sync();
		});
	});
};

const packageSeasonId = (row, index) => row?.[4] || `seasons_chart_${index + 1}`;

const initPackageTables = () => {
	const tables = window.dyTables;
	if (!tables) return;

	const seasons = document.querySelector('#package-b #seasons_chart[data-dy-table]');
	if (seasons) {
		tables.mount(seasons, {
			prepareRows: rows => rows.map((row, index) => {
				row[4] = packageSeasonId(row, index);
				return row;
			}),
		});
	}

	['package-b', 'package-c', 'package-d', 'package-g'].forEach(id => {
		const metabox = document.getElementById(id);
		if (metabox) tables.mountAll(metabox);
	});

	const settings = document.getElementById('dy_disabled_dates')?.closest('form');
	const addOnTable = document.querySelector('#tax_add_ons_c[data-dy-table]');
	if (settings) tables.mountAll(settings);
	if (addOnTable) tables.mount(addOnTable);

	renderPackageOccupancyTables();
};

const renderPackageOccupancyTables = ({ pruneSeasons = false, reset = false } = {}) => {
	const tables = window.dyTables;
	const region = document.getElementById('special_seasons');
	const field = document.getElementById('package_occupancy_chart');
	if (!tables || !region || !field) return;

	const config = JSON.parse(region.dataset.occupancyConfig);
	const multiDay = document.getElementById('package_type')?.value === '1';
	const rowCount = parseInt(document.getElementById(config.max)?.value, 10) || 0;
	const seasonCount = parseInt(document.getElementById('package_num_seasons')?.value, 10) || 0;
	const seasonField = document.getElementById('package_seasons_chart');
	const seasonData = seasonField ? tables.read(seasonField)?.seasons_chart : null;
	const seasons = Array.isArray(seasonData) ? seasonData : seasonData?.seasons_chart;
	const seasonRows = Array.isArray(seasons) ? seasons : [];
	const seasonKeys = new Set(seasonRows.map((row, index) => config.container + packageSeasonId(row, index)));
	const title = document.getElementById('package_variable_duration_price_title')?.textContent || '';
	const active = new Map();

	if (multiDay) {
		active.set(config.container, '');
		for (let index = 0; index < seasonCount; index++) {
			const row = seasonRows[index];
			const id = packageSeasonId(row, index);
			const suffix = row?.[0] ? ` [${row[0]}]` : '';
			active.set(config.container + id, `${title} - ${id}${suffix}`);
		}
	}

	const mounted = new Map();
	for (const container of region.querySelectorAll('[data-dy-table]')) {
		tables.flush(container);
		mounted.set(container.id, container);
		seasonKeys.add(container.id);

		if (!active.has(container.id)) {
			tables.destroy(container);
			container.parentElement.remove();
		}
	}

	if (multiDay || reset) {
		tables.update(field, data => {
			if (reset || !Array.isArray(data[config.container])) {
				data[config.container] = Array.from({ length: rowCount }, () => ['', '']);
			}
			for (const key of active.keys()) {
				if (!Array.isArray(data[key])) {
					data[key] = Array.from({ length: rowCount }, () => [null, null]);
				}
			}
			if (pruneSeasons || reset) {
				for (const key of Object.keys(data)) {
					const isSeason = key !== config.container
						&& (seasonKeys.has(key) || /^occupancy_chartseasons_chart_\d+$/.test(key));
					if (isSeason && !active.has(key)) delete data[key];
				}
			}
		});
	}

	for (const [key, label] of active) {
		const existing = mounted.get(key);
		if (existing) {
			if (label) existing.previousElementSibling.textContent = label;
			continue;
		}

		const wrapper = document.createElement('div');
		if (label) {
			const heading = document.createElement('h3');
			heading.textContent = label;
			wrapper.append(heading);
		}
		const container = document.createElement('div');
		tables.configure(container, { ...config, container: key });
		wrapper.append(container);
		region.append(wrapper);
		tables.mount(container);
	}
};

const handlePackageType = () => {

	if(jQuery('#package_type').length === 0)
	{
		return false;
	}	

	jQuery('#package_type').each(function(){
		const isChild = jQuery(this).prop('disabled');
		const packageType = parseInt(jQuery(this).val());
		
		const duration_max = jQuery('#package_max_duration');
		const lengthUnitField = jQuery('#package_length_unit');
		const lengthUnitFieldValue = parseInt(jQuery(lengthUnitField).val());
		const num_seasons = jQuery('#package_num_seasons');
		const allLengthUnits = [4, 3, 2, 1, 0];
		const disableLengthUnits = [];
		const hasMaxDuration = [1, 2, 3];
		const isLengthUnitSelected = false;

		if(packageType === 1)
		{
			jQuery('#package_variable_duration_price_title').removeClass('hidden');
			
			jQuery(num_seasons).prop('disabled', isChild);
			disableLengthUnits.push(0, 1);
		}
		else
		{
			jQuery('#package_variable_duration_price_title').addClass('hidden');
			
			jQuery(num_seasons).val('0').prop('disabled', true);

			if(packageType === 0)
			{
				disableLengthUnits.push(4, 3, 2);
			}
			else if(packageType === 2)
			{
				disableLengthUnits.push(4, 3, 1, 0);
			}
			else if(packageType === 3)
			{
				disableLengthUnits.push(4, 3, 2, 0);
			}
			else if(packageType === 4)
			{
				disableLengthUnits.push(4);
			}
		}

		if(!isChild) {
			if(hasMaxDuration.includes(packageType))
			{
				jQuery(duration_max).prop('disabled', false);
			}
			else
			{
				jQuery(duration_max).val('').prop('disabled', true);
			}
		}


		const lengthUnitFieldValueValid = !disableLengthUnits.includes(lengthUnitFieldValue);

		allLengthUnits.forEach(v => {

			let option = jQuery(lengthUnitField).find(`option[value="${v}"]`);
			

			if(!disableLengthUnits.includes(v))
			{
				jQuery(option).prop('disabled', false);

				if(!isLengthUnitSelected && !lengthUnitFieldValueValid)
				{
					jQuery(option).prop('selected', true);
				}
			}
			else
			{
				jQuery(option).prop({
					selected: false,
					disabled: true
				});
			}
		});

	});
};

const handleMinMaxPax = () => {


	const disabledOptions = new Set();

	jQuery('#package_min_persons').each(function(){

		
		const minField = jQuery(this);
		const minFieldValue = parseInt(jQuery(minField).val());

		jQuery(minField).find('option').each(function() {
			const thisOption = jQuery(this);
			const optionValue = parseInt(jQuery(thisOption).val());

			if(minFieldValue >= optionValue)
			{
				disabledOptions.add(optionValue);
			}
		});

		const maxField = jQuery('#package_max_persons');
		let maxFieldValue = parseInt(jQuery(maxField).val());

		if(minFieldValue >= maxFieldValue)
		{
			maxFieldValue = minFieldValue+1;
		}

		const previousMaxValue = maxField.val();
		maxField.val(maxFieldValue);

		jQuery(maxField).find('option').each(function(){
			const thisOption = jQuery(this);
			const optionValue = parseInt(jQuery(thisOption).val());

			if(disabledOptions.has(optionValue))
			{
				jQuery(thisOption).prop('selected', false).prop('disabled', true);
			}
			else
			{
				jQuery(thisOption).prop('disabled', false);
			}
		});
		if (maxField.val() !== previousMaxValue) {
			maxField[0].dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

};

const handlePackageSchema  = () => {

	if(jQuery('#package_schema').length === 0 || jQuery('#package_type').length === 0)
	{
		return false;
	}

	const eventPackageTypes = [0, 1];
	const schemaField = jQuery('#package_schema');
	const packageTypeValue = parseInt(jQuery('#package_type').val());
	const eventOption = jQuery(schemaField).find(`option[value="0"]`);
	const productOption = jQuery(schemaField).find(`option[value="1"]`);

	if(!eventPackageTypes.includes(packageTypeValue))
	{
		jQuery(productOption).prop('selected', true).prop('disabled', false);
		jQuery(eventOption).prop('selected', false).prop('disabled', true);
	}
	else
	{
		jQuery(eventOption).prop('disabled', false);
		jQuery(productOption).prop('disabled', false);
	}
};

const handlePackagePayment  = () => {

	if(jQuery('#package_payment').length === 0 || jQuery('#package_deposit').length === 0)
	{
		return false;
	}

	const paymentType = jQuery('#package_payment')
	const depositAmount = jQuery('#package_deposit')

	if(parseFloat(paymentType.val()) === 0)
	{
		jQuery(depositAmount).val('').prop('disabled', true)
	}
	else
	{
		jQuery(depositAmount).prop('disabled', false)

		if(Number(depositAmount.val()) === 0)
		{
			jQuery(depositAmount).val('25')
		}
	}
};

const handleParentAttr = () => {

	if(jQuery('#package_type').length === 0)
	{
		return false;
	}	

	const { subscribe } = wp.data;
	let prevParentId = undefined;
	let changed = false;

	subscribe(() => {

		const thisParentId = wp.data.select( 'core/editor' ).getEditedPostAttribute( 'parent' );
		prevParentId = (typeof prevParentId === 'undefined' && thisParentId !== '') 
			? thisParentId 
			: prevParentId;

		if(prevParentId !== thisParentId && !changed)
		{
			changed = true;
			console.log({prevParentId, thisParentId});

			setTimeout(() => {
				wp.data.dispatch('core/editor').savePost().then(() => {
				
					if(wp.data.select('core/editor').didPostSaveRequestSucceed() === true)
					{
						
						const {location} = window;
						const url = new URL(location);
						url.searchParams.append('dy_parent', thisParentId);
						window.location.replace(url.href);						
					}
				});
			}, 500);
		}
	});

};


const handleSaveAndRefresh = () => {

	const { subscribe } = wp.data;
	let updated = false;

	subscribe(() => {

		setTimeout(() => {


			if(updated === false)
			{
				wp.data.dispatch('core/editor').savePost().then(r => {
				
					if(wp.data.select('core/editor').didPostSaveRequestSucceed() === true)
					{
						const {location} = window;
						const url = new URL(location);
						window.location.replace(url.href);
						updated = true;	
					}
				});

			}


		}, 500);
	});

}
