<?php
if ( !defined( 'WPINC' ) ) exit;
$billing_fields = Dynamicpackages_Params::fields('gateway.paguelo_facil_on.checkout');
?>

<div id="dy_cc_form">
	<hr>

	<div class="dy_card_form_fields hidden">
		<h3><?php echo esc_html__('Billing Address', 'dynamicpackages'); ?></h3>

		<div class="pure-g gutters">
			<div class="pure-u-1 pure-u-lg-1-3">

				<label for="address">
					<?php echo esc_html__('Address', 'dynamicpackages'); ?>
				</label>

				<input
					type="text"
					name="address"
					id="address"
					maxlength="<?php echo (int) $billing_fields['address']['waf']['max_length']; ?>"
					class="bottom-20"
					autocomplete="section-payment billing address-line1"
				>


			</div>

			<div class="pure-u-1 pure-u-lg-1-3">
				<label for="city">
					<?php echo esc_html__('City', 'dynamicpackages'); ?>
				</label>

				<input
					type="text"
					name="city"
					id="city"
					maxlength="<?php echo (int) $billing_fields['city']['waf']['max_length']; ?>"
					class="bottom-20"
					autocomplete="section-payment billing address-level2"
				>
			</div>

			<div class="pure-u-1 pure-u-lg-1-3">
				<label for="country">
					<?php echo esc_html__('Country', 'dynamicpackages'); ?>
				</label>

				<?php $country_picker_id = wp_unique_id('dy-billing-country-'); ?>
				<div class="dy-calling-code dy-billing-country bottom-20">
					<input
						type="text"
						name="country"
						id="country"
						class="countrylist"
						role="combobox"
						aria-haspopup="dialog"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr($country_picker_id); ?>"
						aria-describedby="<?php echo esc_attr($country_picker_id . '-choice'); ?>"
						autocomplete="section-payment billing country"
						inputmode="none"
						placeholder="<?php echo esc_attr__('Choose country', 'dynamicpackages'); ?>"
						disabled
					>
					<?php
					$include_calling_codes = false;
					require dirname(__DIR__, 2) . '/public/partials/country-picker.php';
					?>
				</div>
			</div>
		</div>

		<hr>
	</div>

	<div class="dy_card_form_fields hidden">
		<h3><?php echo esc_html__('Card Details', 'dynamicpackages'); ?></h3>

		<?php echo apply_filters('dy_debug_instructions', null); ?>

		<p>
			<label for="CCNum">
				<?php echo esc_html__('Card Number', 'dynamicpackages'); ?>
			</label>

			<input
				type="text"
				inputmode="numeric"
				pattern="[0-9]{13,19}"
				maxlength="19"
				autocomplete="section-payment cc-number"
				class="large"
				name="CCNum"
				id="CCNum"
			>
		</p>

		<div class="pure-g gutters">
			<div class="pure-u-1 pure-u-lg-1-3">
				<label for="ExpMonth">
					<?php echo esc_html__('Expiration Month', 'dynamicpackages'); ?>
				</label>

				<select
					name="ExpMonth"
					id="ExpMonth"
					class="bottom-20"
					autocomplete="section-payment cc-exp-month"
				>
					<option value="">--</option>

					<?php for($month = 1; $month <= 12; $month++) : ?>
						<option value="<?php echo esc_attr($month); ?>">
							<?php echo esc_html(sprintf('%02d', $month)); ?>
						</option>
					<?php endfor; ?>
				</select>
			</div>

			<div class="pure-u-1 pure-u-lg-1-3">
				<label for="ExpYear">
					<?php echo esc_html__('Expiration Year', 'dynamicpackages'); ?>
				</label>

				<select
					name="ExpYear"
					id="ExpYear"
					class="bottom-20"
					autocomplete="section-payment cc-exp-year"
					data-timezone="<?php echo esc_attr(wp_timezone_string()); ?>"
				>
					<option value="">--</option>
				</select>
			</div>

			<div class="pure-u-1 pure-u-lg-1-3">
				<label for="CVV2">CVV</label>

				<input
					type="text"
					inputmode="numeric"
					pattern="[0-9]{3}"
					maxlength="3"
					autocomplete="section-payment cc-csc"
					name="CVV2"
					id="CVV2"
					class="bottom-20"
				>
			</div>
		</div>

		<hr>
	</div>
</div>
