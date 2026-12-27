<?php 
	if ( !defined( 'WPINC' ) ) exit;
	
	$has_gateway = apply_filters('dy_has_gateway', false);
	$authorization = Dynamicpackages_Payment_Link::verified_parameters(get_dy_id());
	$availability_forced = dy_validators::is_availability_forced(get_dy_id());
	$hide_form = ($has_gateway) ? 'class="hidden"' : null;
	$submit_form = ($has_gateway) ? __('Proceed', 'dynamicpackages') : __('Submit', 'dynamicpackages');
	$header_form = (is_singular('packages')) ? __('Send Your Request', 'dynamicpackages') : __('Contact Us', 'dynamicpackages');
	$request_form = (is_singular('packages')) ? 'estimate_request' : 'contact';

	$autocomplete_scope = $has_gateway
		? 'section-payment billing'
		: 'section-contact';
	$calling_code_picker = wp_unique_id('dy-calling-code-');
	
	$site_key = get_turnstile_site_key();
?>

<form id="dy_package_request_form" <?php echo $hide_form;?> novalidate data-method="post" data-action="<?php echo esc_attr(base64_encode(get_permalink())); ?>"
	data-availability-forced="<?php echo $availability_forced ? 'true' : 'false'; ?>"
	data-availability-unavailable="<?php echo esc_attr__('The selected dates are no longer available. Please choose another date.', 'dynamicpackages'); ?>"
	data-availability-error="<?php echo esc_attr__('Unable to verify availability. Please reload and try again.', 'dynamicpackages'); ?>"
	data-availability-retry="<?php echo esc_attr__('Reload availability', 'dynamicpackages'); ?>"
	data-availability-change="<?php echo esc_attr__('Choose another date', 'dynamicpackages'); ?>"
	data-submitting="<?php echo esc_attr__('Submitting your request…', 'dynamicpackages'); ?>"
	data-verification-error="<?php echo esc_attr__('Verification is unavailable. Please reload the page and try again.', 'dynamicpackages'); ?>"
	data-yappy-phone="<?php echo esc_attr__('Yappy requires a Panamanian phone number with eight digits.', 'dynamicpackages'); ?>"
	data-submit-error="<?php echo esc_attr__('Unable to submit your request. Please try again.', 'dynamicpackages'); ?>"
	data-field-required="<?php echo esc_attr__('Please complete this field.', 'dynamicpackages'); ?>"
	data-field-invalid="<?php echo esc_attr__('Please check this value.', 'dynamicpackages'); ?>"
	data-email-mismatch="<?php echo esc_attr__('Enter the same email address.', 'dynamicpackages'); ?>"
	data-email-invalid="<?php echo esc_attr__('Enter a valid email address.', 'dynamicpackages'); ?>"
	data-total-status="<?php echo esc_attr__('Total: %1$s. Due now: %2$s. Outstanding: %3$s.', 'dynamicpackages'); ?>">

	    <div class="text-center bottom-20" id="dy_checkout_branding">
			<p class="large text-muted">
				<?php echo esc_html(__($header_form)); ?>
			</p>
		</div>
		
		<hr />


		<?php if($has_gateway) : ?>
			<div id="dy_crypto_form" class="hidden small">
				<?php do_action('dy_crypto_form'); ?>
				<hr />
			</div>
		<?php endif; ?>
	
		<!-- Config -->
		<input type="hidden" name="tx_id" value="" />
		<input type="hidden" name="dy_request" value="<?php echo esc_attr($request_form); ?>" />
		<input type="hidden" name="add_ons" value=""/>
		<input type="hidden" name="gateway_fee" value="0"/>
		<input type="hidden" name="dy_id" value="<?php echo esc_attr(get_dy_id()); ?>"/>

		<?php foreach (['route', 'transport_type'] as $field): ?>
			<?php if (get_has($field)): ?>
				<input type="hidden" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr(dy_tx::request_value($field)); ?>"/>
			<?php endif; ?>
		<?php endforeach; ?>
		
		<?php foreach ($authorization as $field => $value): ?>
			<input type="hidden" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($value); ?>"/>
		<?php endforeach; ?>
		<?php if (!$authorization && $availability_forced): ?>
			<input type="hidden" name="force_availability" value="true"/>
		<?php endif; ?>

		<div>
			<h3><?php echo esc_html(__('Contact Details', 'dynamicpackages')); ?></h3>
			<div class="pure-g gutters">
				<div class="pure-u-1 pure-u-md-1-2">
					<label for="first_name"><?php echo esc_html(__('Name', 'dynamicpackages')); ?></label>
					<input
						type="text"
						name="first_name"
						id="first_name"
						class="bottom-20 required"
						autocomplete="<?php echo esc_attr($autocomplete_scope . ' given-name'); ?>"
						autocapitalize="words"
						required
					>
				</div>
				<div class="pure-u-1 pure-u-md-1-2">
					<label for="lastname"><?php echo esc_html(__('Last Name', 'dynamicpackages')); ?></label>
					<input
						type="text"
						name="lastname"
						id="lastname"
						class="bottom-20 required"
						autocomplete="<?php echo esc_attr($autocomplete_scope . ' family-name'); ?>"
						autocapitalize="words"
						required
					>
				</div>
			</div>
			<div class="pure-g gutters">
				<div class="pure-u-1 pure-u-md-1-2">
					<label for="email"><?php echo esc_html(__('Email', 'dynamicpackages')); ?></label>
					<input
						type="email"
						name="email"
						id="email"
						class="bottom-20 required"
						autocomplete="<?php echo esc_attr($autocomplete_scope . ' email'); ?>"
						autocapitalize="none"
						autocorrect="off"
						spellcheck="false"
						required
					>				
				</div>
				<div class="pure-u-1 pure-u-md-1-2">
						<label for="repeat_email"><?php echo esc_html(__('Repeat Email', 'dynamicpackages')); ?></label>
						<input
							type="email"
							name="repeat_email"
							id="repeat_email"
							class="bottom-20 required"
							autocomplete="off"
							autocapitalize="none"
							autocorrect="off"
							spellcheck="false"
							required
						>
				</div>
			</div>
			
			<div class="pure-g gutters">
				<div class="pure-u-1 pure-u-md-1-2">
					<div class="bottom-20">
						<label for="phone"><?php echo esc_html(__('Phone', 'dynamicaviation')); ?></label>
						<div class="dy-phone">
							<div class="dy-calling-code">
								<input
									type="text"
									name="country_calling_code"
									id="country_calling_code"
									class="countryCallingCode required"
									role="combobox"
									aria-haspopup="dialog"
									aria-expanded="false"
									aria-controls="<?php echo esc_attr($calling_code_picker); ?>"
									aria-describedby="<?php echo esc_attr($calling_code_picker . '-choice'); ?>"
									aria-label="<?php echo esc_attr__('Country calling code', 'dynamicpackages'); ?>"
									autocomplete="<?php echo esc_attr($autocomplete_scope . ' tel-country-code'); ?>"
									inputmode="none"
									placeholder="--"
									required
								>
								<span class="dy-calling-label" aria-hidden="true"></span>
								<span class="dy-calling-choice" id="<?php echo esc_attr($calling_code_picker . '-choice'); ?>"></span>
								<div class="dy-calling-picker" id="<?php echo esc_attr($calling_code_picker); ?>" role="dialog"
									aria-label="<?php echo esc_attr__('Choose a country calling code', 'dynamicpackages'); ?>" hidden>
									<div class="dy-calling-search">
										<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
											<circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/>
										</svg>
										<input type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
											aria-controls="<?php echo esc_attr($calling_code_picker . '-list'); ?>"
											aria-label="<?php echo esc_attr__('Search by country, ISO code or calling number', 'dynamicpackages'); ?>"
											placeholder="<?php echo esc_attr__('Country, code or number', 'dynamicpackages'); ?>"
											autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="done">
										<button type="button" aria-label="<?php echo esc_attr__('Clear search', 'dynamicpackages'); ?>" hidden>&times;</button>
									</div>
									<ul class="list-style-none" id="<?php echo esc_attr($calling_code_picker . '-list'); ?>" role="listbox"
										aria-label="<?php echo esc_attr__('Countries and calling codes', 'dynamicpackages'); ?>"></ul>
									<div role="status"
										data-loading="<?php echo esc_attr__('Loading countries…', 'dynamicpackages'); ?>"
										data-empty="<?php echo esc_attr__('No matching countries.', 'dynamicpackages'); ?>"
										data-error="<?php echo esc_attr__('Could not load country codes.', 'dynamicpackages'); ?>"></div>
									<button class="dy-calling-retry" type="button" hidden><?php echo esc_html__('Try again', 'dynamicpackages'); ?></button>
								</div>
							</div>
							<div>
								<input
									type="tel"
									inputmode="tel"
									name="phone"
									id="phone"
									class="required"
									autocomplete="<?php echo esc_attr($autocomplete_scope . ' tel-national'); ?>"
									aria-label="<?php echo esc_attr__('Phone Number', 'dynamicpackages'); ?>"
									required
								>
							</div>
						</div>
					</div>
				</div>							
			</div>	
			
		</div>

		<div id="dy_card_payment_conditions" class="hidden small">
			<?php do_action('dy_cc_warning'); ?>
		</div>
		
		<?php if($has_gateway) : ?>
			<?php do_action('dy_cc_form'); ?>
		<?php endif; ?>
		<?php if (dy_validators::requires_terms()) : ?>
			<?php do_action('dy_terms_conditions'); ?>
		<?php endif; ?>
		
		<?php do_action('dy_contact_inquiry_textarea'); ?>
		
		<?php if($site_key !== ''): ?>
			<div class="dy-turnstile-submit">

				<div class="bottom-20">
					<div id="turnstile-container-1"></div>
					<div id="turnstile-container-2"></div>
				</div>


				<button
					type="submit" disabled
					class="pure-button pure-button-primary strong large">
					<?php echo esc_html(__($submit_form)); ?>
				</button>
			</div>
	<?php else: ?>
		<p role="alert"><?php echo esc_html__('Verification is unavailable. Please contact us to complete your request.', 'dynamicpackages'); ?></p>
	<?php endif; ?>
<noscript><p><?php echo esc_html__('JavaScript is required to submit this request securely.', 'dynamicpackages'); ?></p></noscript>
</form>
