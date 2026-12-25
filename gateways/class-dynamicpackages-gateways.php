<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Gateways
{

	private static $cache = [];

	function __construct(string $plugin_id, string|int $version)
	{
		$this->plugin_id = $plugin_id;
		$this->version = $version;
		$this->load_gateways();
		$this->load_classes();
		$this->init();
	}
	
	public function load_gateways()
	{
		$plugin_dir_path = plugin_dir_path(__FILE__);

		require_once $plugin_dir_path . 'matrix/cuanto/cuanto.php';		
		require_once $plugin_dir_path . 'matrix/paguelo_facil/paguelo_facil_on.php';		
		require_once $plugin_dir_path . 'matrix/paypal/paypal_me.php';		
		require_once $plugin_dir_path . 'matrix/yappy/yappy_direct.php';
		require_once $plugin_dir_path . 'matrix/yappy/yappy_v2.php';
		require_once $plugin_dir_path . 'matrix/estimate/estimate.php';
		require_once $plugin_dir_path . 'matrix/crypto/stable-coins.php';
		
	}	
	
	public function load_classes()
	{
		$this->estimate = new estimate_request($this->plugin_id);
		new dy_Add_To_Calendar();
		new paguelo_facil_on($this->plugin_id);
		new cuanto($this->plugin_id);
		new paypal_me($this->plugin_id);
		new yappy_direct($this->plugin_id);
		new yappy_v2($this->plugin_id, $this->version);
		new stable_coins($this->plugin_id, 'usdt');
		new stable_coins($this->plugin_id, 'usdc');
	}
	public function init()
	{
		add_action('dy_cc_form', [$this, 'cc_form']);
		add_filter('dy_list_gateways', [$this, 'list_gateways'], PHP_INT_MAX); // Ensure this runs after all gateways have been added
		add_action('dy_checkout_area', [$this, 'checkout_area'], 1);
		add_filter('the_content', [$this, 'the_content'], 102);
		add_action('dy_terms_conditions', [$this, 'terms_conditions']);
		add_filter('dy_has_gateway', [$this, 'has_gateway']);
		add_filter('dy_join_gateways', [$this, 'join_gateways']);
		add_action('dy_invalid_min_duration', [$this, 'invalid_min_duration']);
		add_action('dy_coupon_confirmation', [$this, 'coupon_confirmation']);
		add_action('dy_cc_warning', [$this, 'cc_warning']);
		add_action('dy_crypto_form', [$this, 'crypto_form']);		
		add_action('dy_whatsapp_button', [$this, 'whatsapp_button']);
		add_action('dy_authorized_link_controls', [$this, 'authorized_link_controls']);
		add_action('dy_force_availability_link', [$this, 'force_availability_link']);
	}
	


	public function the_content(mixed $content = ''): string
	{
		$content = is_string($content) ? $content : '';

		if (
			!is_booking_page()
			|| !dy_validators::validate_booking_page_request()
			|| dy_errors::has_errors()
		) {
			return $content;
		}

		$package_max_persons = absint(package_field('package_max_persons'));
		$pax_sum = (get_has('pax_regular') ? dy_tx::request_value('pax_regular') : 1)
			+ dy_tx::request_value('pax_discount')
			+ dy_tx::request_value('pax_free');

		if($pax_sum > $package_max_persons)
		{
			$content = sprintf(
				'<p class="minimal_success strong">%s</p><h2>%s - %s</h2>%s',
				esc_html(__('Send us your request and we will send you the quote shortly.', 'dynamicpackages')),
				esc_html(__('Contact The Experts', 'dynamicpackages')),
				esc_html(__('Request Quote', 'dynamicpackages')),
				(string) apply_filters('dy_booking_sidebar', '')
			);					
		}
		else
		{
			ob_start();
			require_once(plugin_dir_path( __DIR__  ) . 'gateways/partials/checkout-page.php');
			$content = (string) ob_get_clean();
		}

		return $content;
	}

	// Keep below-minimum options available to the checkout script only. POST checks the final amount.
	public static function can_offer_with_add_ons(float $min, float $max, int $show): bool
	{
		if (!is_booking_page() || $max < $min || dy_utilities::payment_amount() >= $min
			|| !apply_filters('dy_has_add_ons', false)) {
			return false;
		}

		return dy_validators::has_deposit() || ($show === 0 && (int) package_field('package_payment') === 0);
	}

	public function gateway_buttons()
	{
		$buttons  = [];
		$gateways = (array) apply_filters('dy_list_gateways', []);
		$due = dy_utilities::payment_amount();

		foreach ($gateways as $gateway_id => $obj) {

			$networks = (array_key_exists('networks', $obj)) ?  json_encode($obj['networks']) : '';
			$networks_atr = (empty($networks)) ? '' : sprintf('data-networks="%s"', esc_attr($networks));
			$limits = !empty($obj['fallback']) ? 'data-fallback="1" hidden disabled' : '';
			if (isset($obj['min'], $obj['max'])) {
				$limits = sprintf('data-min="%s" data-max="%s"', esc_attr($obj['min']), esc_attr($obj['max']));
				if ($due < $obj['min'] || $due > $obj['max']) $limits .= ' hidden disabled';
			}

			$buttons[] = sprintf(
				'<button %s %s data-type="%s" data-id="%s" data-branding="%s" style="color: %s; background-color: %s;" class="pure-button bottom-20 rounded" type="button">%s %s</button>',
				$networks_atr,
				$limits,
				esc_attr($obj['type']),
				esc_attr($gateway_id),
				esc_attr($obj['branding']),
				esc_html($obj['color']),
				esc_html($obj['background_color']),
				$obj['icon'],
				esc_html(implode_last($obj['brands'], __('or', 'dynamicpackages')))
			);
		}

		return implode(' ', $buttons);
	}
		
	public function list_gateways($gateways)
	{
		$cache_key = 'dy_list_gateways';

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }
		
		if(dy_validators::validate_coupon())
		{
			$coupon_params = dy_utilities::get_active_coupon_params();
			$coupon_code = $coupon_params->code;

			$coupon_gateways = array_filter($gateways, function ($obj) use ($coupon_code) {
				return strcasecmp($obj['gateway_coupon'], $coupon_code) === 0;
			});

			if(is_array($coupon_gateways) && count($coupon_gateways) === 1)
			{
				if (isset($gateways['estimate_request']) && is_booking_page() && apply_filters('dy_has_add_ons', false)) {
					$coupon_gateways['estimate_request'] = $gateways['estimate_request'] + ['fallback' => true];
				}
				$gateways = $coupon_gateways;
			}
		}

		return self::$cache[$cache_key] = $gateways;
	}
	
	public function join_gateways()
	{
		$arr = $this->get_brands_as_array();
	
		// Ensure $arr is an array before applying array_unique
		if (!is_array($arr) || empty($arr)) {
			return '';
		}
	
		$arr = array_unique(array_map('strval', $arr));
	
		if (count($arr) === 1) {
			return $arr[0];
		}
	
		return implode_last($arr, __('or', 'dynamicpackages'));
	}
	
	
	/** Use the same payment terms for checkout, saved bookings and notifications. */
	public static function payment_details(): array
	{
		$has_deposit = dy_validators::has_deposit();
		$amount = round((float) dy_utilities::total(), 2);
		$regular = round((float) dy_utilities::total('regular'), 2);
		$coupon = dy_validators::validate_coupon() ? dy_utilities::get_active_coupon_params() : null;

		return [
			'amount' => $amount,
			'regular_amount' => $regular,
			'coupon_code' => $coupon->code ?? '',
			'coupon_discount' => (float) ($coupon->discount ?? 0),
			'coupon_discount_amount' => $coupon ? round($regular - $amount, 2) : 0.0,
			'total' => round(dy_utilities::payment_amount(), 2),
			'outstanding' => dy_utilities::outstanding_amount(),
			'payment_type' => $has_deposit ? dy_utilities::payment_type() : 'full',
			'deposit' => $has_deposit ? (float) dy_utilities::get_deposit() : 0.0,
		];
	}

	public function has_gateway()
	{
		$output = false;

		$cache_key = 'dy_has_gateway_' . ((string) get_dy_id());

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		$gateways = (array) apply_filters('dy_list_gateways', []);
		$total = (float) dy_utilities::total();
		$pax_num = (int) dy_utilities::pax_num();
		$max_persons = (int) package_field('package_max_persons');
		$auto_booking = (int) package_field('package_auto_booking');

		if(!is_array($gateways) || count($gateways) === 0) {
			$output = false;
		}
		else if($pax_num > $max_persons || $auto_booking === 0 || $total == 0.0) {
			$output = false;
		} else {
			$output = true;
		}

		self::$cache[$cache_key] = $output;
		
		return $output;
	}

	public function get_brands_as_array() {
		$brands = [];
		$gateways = (array) apply_filters('dy_list_gateways', []);

		foreach ($gateways as $gateway) {
			foreach ($gateway['brands'] ?? [] as $brand) {
				$brands[$brand] = true;
			}
		}

		return array_keys($brands);
	}

	public function choose_gateway()
	{
		
		$brands = $this->get_brands_as_array();

		$payment_gateways = array_diff($brands, [$this->estimate->name]);

		if (empty($payment_gateways)) {
			return '🤖 ' . $this->estimate->only_estimate . ' ⬇️';
		}

		$parts = [__('Pay', 'dynamicpackages')];

		if (dy_validators::has_deposit()) {
			$parts[] = __('the deposit', 'dynamicpackages');
		}

		//do not use wrap_money_full here
		$amount = sprintf(
			' (%s<span class="dy_calc dy_calc_total">%s</span> %s)',
			currency_symbol(), //do not use wrap_money_full here
			money(dy_utilities::payment_amount()), //do not use wrap_money_full here
			currency_name() //do not use wrap_money_full here
		);

		if (apply_filters('dy_has_add_ons', false)) {
			// The available brands change with the selected extras.
			return '<span id="dy_payment_prompt">' . implode(' ', $parts) . $amount . '</span>'
				. '<span id="dy_quote_prompt" hidden>' . esc_html($this->estimate->only_estimate) . '</span>';
		}

		$output = sprintf(
			'%s%s %s %s.',
			implode(' ', $parts),
			$amount,
			__('with', 'dynamicpackages'),
			$this->join_gateways()
		);

		return $output;
	}

	public function checkout_area()
	{
		$output = '';
		
		if($this->has_gateway())
		{
			$output = '<p class="text-center bottom-20 large">'.$this->choose_gateway().'</p><div id="dy_payment_buttons" class="text-center bottom-20">'.$this->gateway_buttons().'</div>';
		}
		else
		{
			$output = '<p class="text-center bottom-20 large">🤖 ' . $this->estimate->only_estimate . ' ⬇️</p>';
		}
		
		$output .= apply_filters('dy_booking_sidebar', '');	
		echo $output;	
	}
	
	public function terms_conditions()
	{
		$terms_conditions = (array) dy_get_taxonomies('package_terms_conditions');
		
		if(empty($terms_conditions)) {
			return;
		}
		
		$output = '<h3>'.esc_html(__('Terms & Conditions', 'dynamicpackages')).'</h3><p>';
		
		for($x = 0; $x < count($terms_conditions); $x++ )
		{
			$term = $terms_conditions[$x];
			$id = $term->term_taxonomy_id;
			$url = get_term_link($id);

			if (is_wp_error($url)) {
				continue;
			}

			$name = $term->name;

			
			$output .= sprintf(
				'<label for="terms_conditions_%1$s" class="checkmark-container"><input type="checkbox" name="terms_conditions_%1$s" id="terms_conditions_%1$s" class="required" /><span class="checkmark"></span> <a href="%2$s" target="_blank">%3$s</a></label>',
				esc_attr( $id ),
				esc_url( $url ),
				esc_html( $name )
			);

		}

		$output .= '</p><hr/>';

		echo $output;
		
	}
	
	public function cc_form()
	{
		ob_start();
		require_once(plugin_dir_path( __DIR__  ) . 'gateways/partials/cc-form.php');
		$content = ob_get_contents();
		ob_end_clean();
		echo $content;
	}

	
	public function coupon_confirmation()
	{
		if (!is_booking_page() || empty(dy_tx::request_value('coupon_code'))) {
			return;
		}

		if (!dy_validators::validate_coupon()) {
			echo '<p class="minimal_alert">' . esc_html__('Invalid or expired coupon', 'dynamicpackages') . '</p>';
			return;
		}

		$coupon_params = dy_utilities::get_active_coupon_params();

		printf(
			'<p class="minimal_success strong">%s</p>',
			esc_html(sprintf(
				__('Coupon %s activated. %s off applied on the rate.', 'dynamicpackages'),
				$coupon_params->code,
				$coupon_params->discount . '%'
			))
		);

		if (!empty($coupon_params->expiration)) {
			$expiration_formatted = date_i18n(get_option('date_format'), strtotime($coupon_params->expiration));

			printf(
				'<p class="minimal_alert strong">%s</p>',
				esc_html(sprintf(__('This coupon expires on %s.', 'dynamicpackages'), $expiration_formatted))
			);
		}
	}
	
	public function invalid_min_duration()
	{
		if(get_has('additional_time') && is_booking_page())
		{
			$min_duration = max(1, absint(dy_utilities::get_min_nights()));
			$additional_time = dy_tx::request_value('additional_time');
			$duration_unit = package_field('package_length_unit');
			
			if($additional_time < $min_duration)
			{
				echo '<p class="minimal_alert strong">'.esc_html(sprintf(__('You have chosen %s %s, but the minimum duration is %s %s.', 'dynamicpackages'), $additional_time, dy_utilities::duration_label($duration_unit, $additional_time), $min_duration, dy_utilities::duration_label($duration_unit, $min_duration))).'</p>';
			}
		}
	}

	public function crypto_form()
	{
		if(is_booking_page())
		{
			ob_start();
			?>
				<h3><label for="dy_network"><?php echo (esc_html__('Choose Network', 'dynamicpackages')); ?></label></h3>
				<p>
					<select id="dy_network" name="dy_network" aria-describedby="dy_crypto_alert">
						<option value="">--</option>
					</select>
				</p>
				<p id="dy_crypto_alert" class="minimal_alert hidden">
					<?php echo (esc_html__('The network you selected is', 'dynamicpackages')); ?>&nbsp;
					<strong id="dy_crypto_network_code"></strong>.&nbsp;
					<?php echo (esc_html__('make sure you use', 'dynamicpackages')); ?>&nbsp;
					<strong id="dy_crypto_network_name"></strong>&nbsp;
					<?php esc_html_e( __('at the time of sending the funds. If the other network does not support it, your assets may be lost.', 'dynamicpackages')); ?>
				</p>
			<?php
			$output = ob_get_contents();
			ob_end_clean();
			echo $output;
		}
	}

	public function cc_warning()
	{
		if(is_booking_page())
		{
			ob_start();
			?>
					<hr/>
					
					<h3><?php echo (esc_html__('Before Booking', 'dynamicpackages')); ?></h3>
					<p class="minimal_warning"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('The cardholder must be the person who makes the purchase or reservation and must participate in its use, either individually or as part of a group. Third-party transactions are not permitted. Transactions that do not meet these conditions may be canceled without notice and use may be denied.', 'dynamicpackages'); ?></p>
					<p class="minimal_warning"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('To complete your reservation, we require a clear image of each participant’s passport (for foreign nationals) or valid national ID (for citizens). These documents are necessary for the safety of all participants. The copies provided will be verified against the originals at the meeting point, either by the company or by the competent local authorities.', 'dynamicpackages'); ?></p>
			<?php
			$output = ob_get_contents();
			ob_end_clean();
			echo $output;
		}
	}
	

	public function whatsapp_button()
	{
		$label = __('Support via Whatsapp', 'dynamicpackages');
		$total = dy_utilities::total();
		$text = apply_filters('dy_description', '');

		if($total > 0)
		{
			$text .= ' $'.money($total);
		}

		echo whatsapp_button($label, $text);
	}

	public function can_user_force_sale(): bool
	{
		return dy_validators::can_edit_package(get_dy_id());
	}

	public function authorized_link_controls(): void
	{
		if (!is_booking_page() || !$this->can_user_force_sale() || dy_utilities::total() <= 0) {
			return;
		}

		$options = [
			'availability' => [
				__('Force Availability', 'dynamicpackages'),
				__('Allow the selected dates and keep the package’s usual payment settings.', 'dynamicpackages'),
			],
			'payment' => [
				__('Force Payment', 'dynamicpackages'),
				__('Enable online payment. The usual date restrictions still apply.', 'dynamicpackages'),
			],
			'both' => [
				__('Force Both', 'dynamicpackages'),
				__('Allow the selected dates and enable online payment.', 'dynamicpackages'),
			],
		];
		?>
		<div class="dy_authorized_link pure-form">
			<label>
				<?php echo esc_html__('Create authorized link', 'dynamicpackages'); ?>
				<select>
					<option value=""><?php echo esc_html__('Select an action', 'dynamicpackages'); ?></option>
					<?php foreach ($options as $mode => [$label, $description]): ?>
						<option value="<?php echo esc_attr($mode); ?>"
							data-url="<?php echo esc_url(Dynamicpackages_Payment_Link::create($mode)); ?>"
							data-description="<?php echo esc_attr($description); ?>"><?php echo esc_html($label); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="button" class="dy_copy_link pure-button rounded pure-button-bordered" disabled
				data-copied="<?php echo esc_attr__('Link copied.', 'dynamicpackages'); ?>"
				data-error="<?php echo esc_attr__('Unable to copy the link. Please try again.', 'dynamicpackages'); ?>">
				<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
				<?php echo esc_html__('Copy Link', 'dynamicpackages'); ?>
			</button>
			<div role="status"></div>
			<small><?php echo esc_html__('Links expire 24 hours after this page loads.', 'dynamicpackages'); ?></small>
		</div>
		<?php
	}

	public function force_availability_link(): void
	{
		if (!$this->can_user_force_sale() || dy_validators::has_children())
		{
			return;
		}

		if (dy_tx::request_value('force_availability') === true)
		{
			echo sprintf(
				'<div class="minimal_warning bottom-20">
					<span class="dashicons dashicons-warning"></span> %s
				</div>',
				esc_html(__('The availability of this package has been forced. Proceed with caution.', 'dynamicpackages'))
			);

			return;
		}

		echo sprintf(
			'<button type="button" class="dy_force_availability_link pure-button rounded pure-button-bordered bottom-20">
				<span class="dashicons dashicons-calendar"></span> %s
			</button>',
			esc_html(__('Force availability', 'dynamicpackages'))
		);

	}
	
}

?>
