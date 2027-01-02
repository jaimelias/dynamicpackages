<?php

if ( !defined( 'WPINC' ) ) exit;

$post_id = Dynamicpackages_Params::get('transaction_details', 'dy_id');
$today = dy_utilities::format_date(strtotime('today UTC'));
$total = apply_filters('dy_email_total', wrap_money_full(dy_utilities::total()));
$company_name = get_bloginfo('name');
$company_phone = get_option('dy_phone');
$company_email = get_option('dy_email');
$company_contact = ($company_phone) ?  $company_phone . ' / ' . $company_email : $company_email;
$company_address = get_option('dy_address');
$company_tax_id = get_option('dy_tax_id');
$label_doc = apply_filters('dy_email_label_doc', __('Estimate', 'dynamicpackages'));
$label_client = __('Client', 'dynamicpackages');
$client_name = dy_tx::request_value('first_name') . ' ' . dy_tx::request_value('lastname');
$client_email = dy_tx::request_value('email');
$client_phone = dy_tx::request_value('country_calling_code') . dy_tx::request_value('phone');
$label_item = __('Service', 'dynamicpackages');
$label_total = __('Total', 'dynamicpackages');
$label_subtotal = __('Subtotal', 'dynamicpackages');
$description = apply_filters('dy_description', '');
$details = '<strong style="color: #666666">'.esc_html(__('Itinerary', 'dynamicpackages')).':</strong><br/>' . apply_filters('dy_details', false);
$included = (string) dy_implode_taxo_names('package_included', __('and', 'dynamicpackages'));
$label_included = __('Included', 'dynamicpackages');
$not_included = (string) dy_implode_taxo_names('package_not_included', __('or', 'dynamicpackages'));
$label_not_included = __('Not Included', 'dynamicpackages');
$join_gateways = apply_filters('dy_join_gateways', '');
$notes_content = ($join_gateways && Dynamicpackages_Params::get('transaction_details', 'dy_request') === 'estimate_request') ? __('We accept', 'dynamicpackages') .' '. $join_gateways . '.<br/><br/>' : '';
$notes = apply_filters('dy_email_notes', $notes_content);
$label_notes = ($notes) ? apply_filters('dy_email_label_notes', __('Notes', 'dynamicpackages')) : '';
$footer = $company_address;

$totals_area = apply_filters('dy_totals_area', '<strong style="color: #666666">'.$label_total.'</strong><br/>' . $total);
$add_ons = apply_filters('dy_included_add_ons_list', '');

$label_show_package = esc_html(__('Show Package', 'dynamicpackages'));
$package_url = get_the_permalink($post_id);

$email_pdf = <<<HTML
<table style="width: 100%; border: 0;" cellspacing="0" cellpadding="0">
	<tr>
		<td style="width: 50%;">
			<div>
				<h1 style="margin: 0; padding: 0; font-size: 20pt;">{$company_name}</h1>
				<div style="color: #666666;">{$company_tax_id}</div>			
			</div>
		</td>
		<td style="width: 50%;">
			<div style="text-align: right;">
				<strong style="color: #666666;">{$label_doc}</strong>
				<br>
				{$today}
				<br>
				<br>
				<strong style="color: #666666;">{$label_client}</strong>
				<br> 
				{$client_name}
				<br>
				+{$client_phone}
				<br>
				{$client_email}				
			</div>
		</td>
	</tr>			
</table>

<br>
<br>

<table style="width: 100%; border: 0;" cellspacing="0" cellpadding="0">
	<tr>
		<td style="width: 70%; border-top: 1pt solid #cccccc; border-bottom: 1pt solid #cccccc;">
			<strong style="color: #666666;">{$label_item}</strong>
		</td>
		<td style="width: 30%; border-top: 1pt solid #cccccc; border-bottom: 1pt solid #cccccc;">
			<div style="text-align: right;">
				<strong style="color: #666666;">{$label_subtotal}</strong>
			</div>
		</td>
	</tr>
	<tr>
		<td style="width: 70%;">
			{$description}
			<br>
			<strong><a href="{$package_url}">{$label_show_package}</a></strong>
			<hr height="1" style="height:1px; border:0 none; color: #eeeeee; background-color: #eeeeee;" />
			{$details}
			{$add_ons}
			<hr height="1" style="height:1px; border:0 none; color: #eeeeee; background-color: #eeeeee;" />
			<strong style="color: #666666;">{$label_included}:</strong> {$included}
			<hr height="1" style="height:1px; border:0 none; color: #eeeeee; background-color: #eeeeee;" />
			<strong style="color: #666666;">{$label_not_included}:</strong> {$not_included}
		</td>
		<td style="width: 30%;">
			<div style="text-align: right;">{$total}</div>
		</td>
	</tr>
	
	<tr>
		<td style="width: 70%; border-top: 1pt solid #cccccc;"></td>
		<td style="width: 30%; border-top: 1pt solid #cccccc;">
			<div style="text-align: right; line-height: 1.5;">
				{$totals_area}
			</div>
		</td>
	</tr>

	<tr>
		<td style="width: 70%;">
			<hr height="1" style="height:1px; border:0 none; color: #eeeeee; background-color: #eeeeee;" />
			<strong style="color: #666666;">{$label_notes}</strong>
			<br>
			{$notes}			
		</td>
		<td style="width: 30%;"></td>
	</tr>
	
</table>



<div style="line-height: 1.5; text-align: center;">
	{$company_contact}
	<br>
	{$footer}				
</div>
HTML;

?>
