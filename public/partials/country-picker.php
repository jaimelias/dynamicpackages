<?php
if (!defined('WPINC')) exit;

$picker_title = $include_calling_codes
	? __('Choose a country calling code', 'dynamicpackages')
	: __('Choose a billing country', 'dynamicpackages');
$picker_search = $include_calling_codes
	? __('Search by country, ISO code or calling number', 'dynamicpackages')
	: __('Search by country name or ISO code', 'dynamicpackages');
$picker_hint = $include_calling_codes
	? __('Country, code or number', 'dynamicpackages')
	: __('Country name or ISO code', 'dynamicpackages');
$picker_list = $include_calling_codes
	? __('Countries and calling codes', 'dynamicpackages')
	: __('Billing countries', 'dynamicpackages');
$picker_error = $include_calling_codes
	? __('Could not load country codes.', 'dynamicpackages')
	: __('Could not load countries.', 'dynamicpackages');
?>
<span class="dy-calling-label" aria-hidden="true"></span>
<span class="dy-calling-choice" id="<?php echo esc_attr($country_picker_id . '-choice'); ?>"></span>
<div class="dy-calling-picker" id="<?php echo esc_attr($country_picker_id); ?>" role="dialog"
	aria-label="<?php echo esc_attr($picker_title); ?>" hidden>
	<div class="dy-calling-search">
		<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
			<circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/>
		</svg>
		<input type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
			aria-controls="<?php echo esc_attr($country_picker_id . '-list'); ?>"
			aria-label="<?php echo esc_attr($picker_search); ?>"
			placeholder="<?php echo esc_attr($picker_hint); ?>"
			autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="done">
		<button type="button" aria-label="<?php echo esc_attr__('Clear search', 'dynamicpackages'); ?>" hidden>&times;</button>
	</div>
	<ul class="list-style-none" id="<?php echo esc_attr($country_picker_id . '-list'); ?>" role="listbox"
		aria-label="<?php echo esc_attr($picker_list); ?>"></ul>
	<div role="status"
		data-loading="<?php echo esc_attr__('Loading countries…', 'dynamicpackages'); ?>"
		data-empty="<?php echo esc_attr__('No matching countries.', 'dynamicpackages'); ?>"
		data-error="<?php echo esc_attr($picker_error); ?>"></div>
	<button class="dy-calling-retry" type="button" hidden><?php echo esc_html__('Try again', 'dynamicpackages'); ?></button>
</div>
