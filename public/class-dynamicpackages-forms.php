<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Forms
{

	private static $cache = [];

	public function __construct()
	{
		add_filter('dy_package_filter_form_cb', array($this, 'package_filter_form'));
		add_action('dy_package_filter_form', array($this, 'package_filter_form_cb'));
		add_action('dy_check_prices_form', array($this, 'check_prices_form'));
		add_action('dy_archive_pagination', array($this, 'pagination'));
	}

	public function package_filter_form_cb()
	{
		echo $this->package_filter_form();
	}
	public function package_filter_form()
	{
		global $polylang;
		
		$package_main = (get_option('dy_breadcrump')) ? get_option('dy_breadcrump') : get_option('page_on_front');
		
		if(isset($polylang))
		{	
			if(pll_current_language() != pll_default_language())
			{
				$package_main = pll_get_post($package_main, pll_current_language());

			}
		}	
		
		ob_start();
		?>
		<form id="dy_package_filter_form" data-action="<?php echo esc_attr(base64_encode(get_permalink($package_main))); ?>" data-method="get" data-home-url="<?php echo esc_url(home_lang()); ?>">
		
			<div class="pure-g gutters">

			
				<div class="pure-u-1 pure-u-md-1-4">
					<div class="bottom-20">
						<?php echo $this->get_all_terms_select('package_location', 'location'); ?>
					</div>
				</div>	
				
				<div class="pure-u-1 pure-u-md-1-4">
					<div class="bottom-20">
						<?php echo $this->get_all_terms_select('package_category', 'category'); ?>
					</div>
				</div>
				<div class="pure-u-1 pure-u-md-1-4">
					<div class="bottom-20">
						<?php echo $this->sort_by(); ?>
					</div>
				</div>
				<div class="pure-u-1 pure-u-md-1-4">
					<div class="pure-g">
						<div class="pure-u-1 pure-u-md-4-5">
							<div class="bottom-20">
								<input aria-label="<?php echo esc_attr__('Search Keyword', 'dynamicpackages'); ?>" placeholder="<?php echo esc_attr(__('Search Keyword', 'dynamicpackages')); ?>" type="text" name="keywords" value="<?php if(isset($_GET['keywords'])) {echo sanitize_text_field(strtolower(substr($_GET['keywords'], 0, 25))); } ?>" />	
							</div>
						</div>
						<div class="pure-u-1 pure-u-md-1-5 small">
							<button class="block borderbox width-100 pure-button pure-button-primary" type="submit" aria-label="<?php echo esc_attr__('Search', 'dynamicpackages'); ?>"><span class="dashicons dashicons-search" aria-hidden="true"></span></button>
						</div>
					</div>
				</div>				
			</div>
				
			</form>		
		<?php
		$output = ob_get_contents();
		ob_end_clean();
		return $output;
	}


	/**
	 * Generates the archive sorting selector.
	 *
	 * Internally, null represents default ordering. The HTML selector exposes
	 * that state through the backward-compatible "any" option value.
	 *
	 * @return string Generated sorting selector HTML.
	 */
	public function sort_by(): string
	{
		$sort = null;

		if (get_has('sort')) {
			$value = secure_get('sort', '');

			if (is_scalar($value)) {
				$value = sanitize_key((string) $value);

				$allowed = dy_utilities::sort_by_arr();

				if (in_array($value, $allowed, true)) {
					$sort = $value;
				}
			}
		}

		/*
		* Translate the internal null state to the HTML boundary value.
		*/
		$selected_sort = $sort ?? 'any';

		ob_start();
		?>
		<select name="sort" aria-label="<?php echo esc_attr__('Sort by', 'dynamicpackages'); ?>">
			<option value="any" <?php selected($selected_sort, 'any'); ?>>
				-- <?php esc_html_e('Sort by', 'dynamicpackages'); ?> --
			</option>
			<option value="new" <?php selected($selected_sort, 'new'); ?>>
				<?php esc_html_e('Newest', 'dynamicpackages'); ?>
			</option>
			<option value="low" <?php selected($selected_sort, 'low'); ?>>
				<?php esc_html_e('Price', 'dynamicpackages'); ?>:
				<?php esc_html_e('low to high', 'dynamicpackages'); ?>
			</option>
			<option value="high" <?php selected($selected_sort, 'high'); ?>>
				<?php esc_html_e('Price', 'dynamicpackages'); ?>:
				<?php esc_html_e('high to low', 'dynamicpackages'); ?>
			</option>
			<option value="today" <?php selected($selected_sort, 'today'); ?>>
				<?php esc_html_e('Date', 'dynamicpackages'); ?>:
				<?php esc_html_e('Today', 'dynamicpackages'); ?>
			</option>
			<option value="tomorrow" <?php selected($selected_sort, 'tomorrow'); ?>>
				<?php esc_html_e('Date', 'dynamicpackages'); ?>:
				<?php esc_html_e('Tomorrow', 'dynamicpackages'); ?>
			</option>
			<option value="week" <?php selected($selected_sort, 'week'); ?>>
				<?php esc_html_e('Date', 'dynamicpackages'); ?>:
				<?php esc_html_e('next 7 days', 'dynamicpackages'); ?>
			</option>
			<option value="month" <?php selected($selected_sort, 'month'); ?>>
				<?php esc_html_e('Date', 'dynamicpackages'); ?>:
				<?php esc_html_e('next 30 days', 'dynamicpackages'); ?>
			</option>
		</select>
		<?php

		return (string) ob_get_clean();
	}
	
	public function check_prices_form()
	{

		$name = 'dy_check_prices_form';
		$the_id = get_dy_id();
		$cache_key = $name.'_'.$the_id;

        if (array_key_exists($cache_key, self::$cache)) {
            echo self::booking_form_instance(self::$cache[$cache_key]);
			return true;
        }

		$auto_booking = package_field('package_auto_booking');
		$price_chart = dy_utilities::get_price_chart();
		$starting_at = dy_utilities::starting_at();
		$title = get_the_title();
		$min = package_field('package_min_persons');
		$max = package_field('package_max_persons');
		$option_disc = package_field('package_discount');
		$option_free = package_field('package_free');
		$uses_hour_range = Dynamicpackages_Schedule::uses_hour_range();
		$uses_options = Dynamicpackages_Schedule::uses_options();
		$package_type = dy_utilities::get_package_type();
		$min_duration = intval(package_field('package_duration'));
		$max_duration = intval(package_field('package_max_duration'));
		$list_durations = ($max_duration > $min_duration) ? (1 + ($max_duration - $min_duration)) : 0;
		$length_unit = package_field('package_length_unit');
		$is_transport = dy_utilities::get_package_type($the_id) === 'transport';
		$date_label = ($is_transport) 
			? __('Departure Date', 'dynamicpackages') . ' &raquo; ' 
			: __('Date', 'dynamicpackages');

		$start_options = Dynamicpackages_Schedule::departures('start_hour');
		$end_options = Dynamicpackages_Schedule::departures('end_hour');

		$start_address_short = package_field('package_start_address_short');
		$return_address_short = package_field('package_return_address_short');
		$has_route = !empty($start_address_short) && !empty($return_address_short);

		$plugin_dir_url = plugin_dir_url( __DIR__ );
		
		$form = '<div class="dy_package_booking_form_container"><form class="dy_package_booking_form" novalidate data-field-required="'.esc_attr__('Please complete this field.', 'dynamicpackages').'" data-field-invalid="'.esc_attr__('Please check this value.', 'dynamicpackages').'" data-date-order="'.esc_attr__('The return date must be on or after the departure date.', 'dynamicpackages').'" data-calendar-error="'.esc_attr__('Unable to load availability. Please retry.', 'dynamicpackages').'" data-calendar-retry="'.esc_attr__('Reload availability', 'dynamicpackages').'" data-validation-error="'.esc_attr__('Please check the following fields', 'dynamicpackages').'" data-starting-at="'.esc_attr($starting_at).'" data-title="'.esc_attr($title).'" data-method="get" data-action="'.esc_attr(base64_encode(get_permalink())).'" >';
		
		if($auto_booking == 1)
		{
			if(package_field('package_payment') == 1)
			{
				$deposit = dy_utilities::get_deposit();
				$percent = '%';
				$form .=  '<div class="strong large bottom-20 text-muted">'.sprintf(__('Book now with a %s%s deposit!', 'dynamicpackages'), $deposit, $percent).'</div>';
				
			}
		}

		$form .= '<div style="max-width: 300px; margin: 0 auto 20px auto;"><img class="img-responsive" width="600" weight="200" alt="visa mastercard paypal yappy crypto usdt usdc btc" src="'.esc_url($plugin_dir_url.'gateways/matrix/assets/pagos.svg').'"  /></div>';


		$form .= '<input type="hidden" value="'.esc_attr(get_dy_id()).'"/>';

		if ($uses_options) {
			$options = wp_json_encode(['start_hour' => $start_options, 'end_hour' => $end_options]);
			$form .= '<div hidden data-schedule-options="' . esc_attr((string) $options)
				. '" data-check-in-label="' . esc_attr__('Check-in', 'dynamicpackages') . '"></div>';
		} elseif (!$uses_hour_range && $start_options !== [] && $end_options !== []) {
			$form .= '<input type="hidden" class="schedule" value="'
				. esc_attr($start_options[0]['hour'] . ' - ' . $end_options[0]['hour']) . '"/>';
		}

		if (dy_validators::is_availability_forced($the_id)) {
			$form .= '<input type="hidden" name="force_availability" value="true"/>';
		}

		$form .= $this->adults_select($price_chart, $min, $max, $option_disc, $option_free);
		$form .= $this->discount_select($price_chart, $min, $max, $option_disc, $option_free);		
		$form .= $this->free_select($price_chart, $min, $max, $option_disc, $option_free);			


		if($is_transport && $has_route)
		{
			$route_a = $start_address_short . ' - ' . $return_address_short;
			$route_b =  $return_address_short . ' - ' . $start_address_short;

			$form .= '<label for="dy-booking-instance-transport_type">'.esc_html(__('Type of trip', 'dynamicpackages')).'</label>';
			$form .= '<p><select id="dy-booking-instance-transport_type" name="transport_type"><option value="">---</option><option value="0">'.esc_html(__('One-way', 'dynamicpackages')).'</option><option value="1">'.esc_html(__('Round trip', 'dynamicpackages')).'</option></select></p>';


			$form .= '<label for="dy-booking-instance-route">'.esc_html(__('Route (Origin - Destination)', 'dynamicpackages')).'</label>';
			$form .= '<p><select id="dy-booking-instance-route" name="route"><option value="">---</option><option value="0">'.esc_html($route_a).'</option><option value="1">'.esc_html($route_b).'</option></select></p>';

		}

		//departure transport hidden start
		$form .= ($is_transport && $has_route) ? '<div class="departure_route_container hidden">' : '';

		$departure_route_label = ($is_transport && $has_route) ? '<div class="small light departure_route_label"></div>' : '';

		$form .= '<hr/><label for="dy-booking-instance-start_date">'.esc_html($date_label).$departure_route_label.'</label>';
		$form .= '<p><input type="text" name="start_date" id="dy-booking-instance-start_date" class="dy_date_picker" placeholder="Loading..." disabled/></p>';	


		if ($uses_options) {
			$form .= self::schedule_select('start_hour', __('Departure Time', 'dynamicpackages'));
		} elseif ($uses_hour_range)
		{
			$form .= '<label for="dy-booking-instance-start_hour">'.esc_html(__('Departure Time', 'dynamicpackages')).' &raquo;'.$departure_route_label.'</label>';
			$form .= '<p><input type="text" name="start_hour" id="dy-booking-instance-start_hour" class="dy_time_picker" /></p>';	
		}

		//departure transport hidden end and start of departure hidden
		$form .= ($is_transport && $has_route) ? '</div><div class="return_route_container hidden">' : '';
		
		if($is_transport)
		{
			$return_route_label = ($has_route) ? '<div class="small light return_route_label"></div>' : '';
			$form .= '<hr/><label for="dy-booking-instance-end_date">'.esc_html(__('Date of Return', 'dynamicpackages')).' &laquo;'.$return_route_label.'</label>';
			$form .= '<p><input type="text" name="end_date" id="dy-booking-instance-end_date" class="dy_date_picker" placeholder="Loading..." disabled/></p>';
			
			if ($uses_options) {
				$form .= self::schedule_select('end_hour', __('Return Time', 'dynamicpackages'));
			} elseif ($uses_hour_range)
			{
				$form .= '<label for="dy-booking-instance-end_hour">'.esc_html(__('Return Time', 'dynamicpackages')).' &laquo;'.$return_route_label.'</label>';
				$form .= '<p><input type="text" name="end_hour" id="dy-booking-instance-end_hour" class="dy_time_picker" /></p>';
			}		
		}

		//departure transport hidden end and start of departure hidden
		$form .= ($is_transport && $has_route) ? '<hr/></div>' : '';
		
		
		if(($package_type === 'multi-day' || $package_type === 'rental-per-day' || $package_type === 'rental-per-hour') && $max_duration > $min_duration)
		{
			
			$time_label = __('Nights', 'dynamicpackages');
						
			if($length_unit == 1)
			{
				$time_label = __('Duration', 'dynamicpackages');
			}
			if($length_unit == 2)
			{
				$time_label = __('Days', 'dynamicpackages');
			}
			
			$form .= '<label for="dy-booking-instance-additional_time">'.esc_html($time_label).'</label>';
			$form .= '<p><select id="dy-booking-instance-additional_time" name="additional_time">';
			
			for($x = 0; $x < $list_durations; $x++)
			{
				$index = $x + $min_duration;
				$select_label = $index;
				
				if($length_unit == 1)
				{
					if($index == 1)
					{
						$select_label .= ' '.__('hour', 'dynamicpackages');
					}
					else
					{
						$select_label .= ' '.__('hours', 'dynamicpackages');
					}
				}
				
				$form .= '<option value="'.esc_attr($index).'">'.esc_html($select_label).'</option>';
			}
			
			$form .= '</select></p>';					
		}
		
		$book_now_text = __('Bookings & Estimates', 'dynamicpackages');
						


		if(dy_validators::has_coupon())
		{
			$get_coupon = '';
			$coupon_hidden = ' class="hidden" ';
			
			if(isset($_GET['coupon']))
			{
				if(!empty($_GET['coupon']))
				{
					$get_coupon = sanitize_text_field($_GET['coupon']);
					$coupon_hidden = '';
				}
			} else
			{
				$coupons = dy_utilities::get_package_hot_chart('package_coupons');

				if(is_array($coupons) && array_key_exists('coupons', $coupons))
				{
					$coupons = (array) $coupons['coupons'];
					$gateways = (array) apply_filters('dy_list_gateways', []);
					$gateway_coupon = array_map(function($obj) {
						return strtolower($obj['gateway_coupon']);
					}, $gateways);

					for($x = 0; $x < count($coupons); $x++)
					{
						if(!empty($coupons[$x][3]) && !empty($coupons[$x][0]))
						{
							$expiration = 0;
							$coupon_code = strtolower($coupons[$x][0]);

							if(is_valid_date($coupons[$x][2]))
							{
								$expiration_date = $coupons[$x][2] . ' 23:59:59';
								$expiration = new DateTime($expiration_date);
								$expiration = $expiration->getTimestamp();
							}

							if($expiration >= strtotime('today 00:00') || $expiration === 0)
							{
								if (Dynamicpackages_Gateways::coupon_gateway($coupon_code) === null && !in_array($coupon_code, $gateway_coupon, true))
								{
									$get_coupon = $coupon_code;
									break;
								}
							}
						}
					}
				}
			}
			
			
			$form .= '<div class="bottom-20 coupon_code_container"><button type="button" class="dy_coupon_toggle semibold bottom-5 block" aria-controls="dy-booking-instance-coupon_code" aria-expanded="'.($coupon_hidden === '' ? 'true' : 'false').'"><span class="dashicons dashicons-awards" aria-hidden="true"></span> '.esc_html(__('Enter coupon code', 'dynamicpackages')).'</button><input id="dy-booking-instance-coupon_code" placeholder="'.esc_html(__('Enter coupon code', 'dynamicpackages')).'" '.$coupon_hidden.' aria-label="'.esc_attr__('Coupon code', 'dynamicpackages').'" type="text" name="coupon_code"  value="'.esc_attr($get_coupon).'" /></div>';
		}		
		
		$form .= '<div><button type="submit" disabled class="width-100 dy_check_prices block pure-button rounded">'.esc_html($book_now_text).' <span class="dashicons dashicons-arrow-right"></span></button></div>';	
		$form .= '<noscript><p>' . esc_html__('JavaScript is required to check availability and continue booking.', 'dynamicpackages') . '</p></noscript></form></div>';
		
		
		self::$cache[$cache_key] = $form;

		echo self::booking_form_instance($form);

	}
	
	private static function booking_form_instance(string $form): string
	{
		$prefix = wp_unique_id('dy-booking-') . '-';
		return str_replace(
			['for="dy-booking-instance-', 'id="dy-booking-instance-', 'aria-controls="dy-booking-instance-'],
			['for="' . $prefix, 'id="' . $prefix, 'aria-controls="' . $prefix],
			$form
		);
	}

	private static function schedule_select(string $type, string $label): string
	{
		return '<p hidden data-scheduled-hour-field><label>' . esc_html($label)
			. ' <select name="' . esc_attr($type) . '" data-scheduled-hour>'
			. '<option value="">---</option></select></label></p>';
	}

	public function adults_select($price_chart, $min, $max, $option_disc, $option_free)
	{	
		$adults_select = null;
		
		if(intval(package_field('package_increase_persons')) > 0)
		{
			$max = intval($max) + intval(package_field('package_increase_persons')); 
		}
		
		for($a = 0; $a < $max; $a++)
		{
			if(($a+1) <= $max && ($a+1) >= $min)
			{				
				$adults_select .= '<option value="'.esc_attr(($a+1)).'" >'.esc_html(($a+1)).'</option>';
			}
		}
		
		if(intval($option_disc) > 0 || intval($option_free) > 0)
		{
			$label_text = __('Adults', 'dynamicpackages');
		}
		else
		{
			$label_text = __('People', 'dynamicpackages');
		}
		
		$adults = '<label for="dy-booking-instance-pax_regular">'.esc_html($label_text).'</label>';
		$adults .= '<p><select id="dy-booking-instance-pax_regular" name="pax_regular" class="booking_select">'.$adults_select.'</select></p>';	
		return $adults;
	}
	public function discount_select($price_chart, $min, $max, $option_disc, $option_free)
	{
		$disc = null;		
		
		if(intval($option_disc) > 0)
		{
			$start = 0;
			
			if(intval($option_free) > 0)
			{
				$start = intval($option_free)+1;
			}
			
			$end = $option_disc;
			$range = $start.' - '.$end;
			
			for($c = 0; $c < (count($price_chart)-$min+1); $c++)
			{
				$disc .= '<option value="'.esc_attr(($c+1)).'" >'.esc_html(($c+1)).'</option>';
			}
			
			if($disc != null)
			{
				$disc = '<option value="0">0</option>'.$disc;
				$output = '<label for="dy-booking-instance-pax_discount">'.esc_html(__('Children', 'dynamicpackages')).' '.esc_html($range).' '.esc_html(__('years old', 'dynamicpackages')).'</label>';		
				$output .= '<p><select id="dy-booking-instance-pax_discount" name="pax_discount" class="booking_select">'.$disc.'</select></p>';
				return $output;				
			}
		}
	}
	/**
	 * Generates the free-children passenger selector.
	 *
	 * @return string|null Selector HTML when free children are enabled, otherwise null.
	 */
	public function free_select(
		$price_chart,
		$min,
		$max,
		$option_disc,
		$option_free
	): ?string {
		$option_free = (int) $option_free;

		if ($option_free <= 0) {
			return null;
		}

		$free = '';

		for ($f = 0; $f <= 2; $f++) {
			$free .= sprintf(
				'<option data-price="0" value="%s">%s</option>',
				esc_attr((string) $f),
				esc_html((string) $f)
			);
		}

		$range = '0 - ' . $option_free;

		$output = '<label for="dy-booking-instance-pax_free">'
			. esc_html__('Children', 'dynamicpackages')
			. ' '
			. esc_html($range)
			. ' '
			. esc_html__('years old', 'dynamicpackages')
			. '</label>';

		$output .= '<p><select name="pax_free" id="dy-booking-instance-pax_free" class="booking_select">'
			. $free
			. '</select></p>';

		return $output;
	}
	
	/**
	 * Generates a taxonomy selector including parent and first-level child terms.
	 *
	 * Internally, null represents no taxonomy restriction. The literal "any"
	 * exists only as the HTML form value used to represent that state.
	 *
	 * GET parameters have priority over package globals.
	 *
	 * @param string $tax  WordPress taxonomy name.
	 * @param string $name GET/select field name.
	 *
	 * @return string Generated HTML selector, or an empty string for an
	 *                invalid taxonomy.
	 */
	public function get_all_terms_select(string $tax, string $name): string
	{
		$taxonomy = get_taxonomy($tax);

		if (!$taxonomy) {
			return '';
		}

		global $package_location;
		global $package_category;

		$global_value = match ($tax) {
			'package_location' => $package_location ?? null,
			'package_category' => $package_category ?? null,
			default => null,
		};

		$raw_value = get_has($name)
			? secure_get($name, '')
			: $global_value;

		$current_value = $this->normalize_select_tax_filter($raw_value);

		/*
		* "any" is deliberately introduced only here, at the HTML boundary.
		*/
		$selected_value = $current_value ?? 'any';

		$terms = get_terms([
			'taxonomy'   => $tax,
			'hide_empty' => true,
			'parent'     => 0,
			'orderby'    => 'name',
		]);

		$output = sprintf(
			'<select name="%s" aria-label="%s" class="width-100 block borderbox">',
			esc_attr($name),
			esc_attr($taxonomy->labels->singular_name)
		);

		$output .= sprintf(
			'<option value="any"%s>-- %s --</option>',
			selected($selected_value, 'any', false),
			esc_html($taxonomy->labels->singular_name)
		);

		if (!is_wp_error($terms) && $terms !== []) {
			foreach ($terms as $term) {
				$output .= sprintf(
					'<option%s id="%s" value="%s">%s</option>',
					selected($selected_value, $term->slug, false),
					esc_attr($term->slug),
					esc_attr($term->slug),
					esc_html($term->name)
				);

				$child_terms = get_terms([
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'parent'     => $term->term_id,
					'orderby'    => 'name',
				]);

				if (
					is_wp_error($child_terms)
					|| $child_terms === []
				) {
					continue;
				}

				foreach ($child_terms as $child_term) {
					$output .= sprintf(
						'<option%s id="%s" value="%s">— %s</option>',
						selected(
							$selected_value,
							$child_term->slug,
							false
						),
						esc_attr($child_term->slug),
						esc_attr($child_term->slug),
						esc_html($child_term->name)
					);
				}
			}
		}

		$output .= '</select>';

		return $output;
	}

	/**
	 * Normalizes a value for a single-value taxonomy selector.
	 *
	 * Arrays containing exactly one value are supported. Multiple taxonomy
	 * values cannot be represented by a single-select control and therefore
	 * resolve to null/"any".
	 *
	 * @param mixed $value Raw filter value.
	 *
	 * @return string|null Selected term slug, or null when unrestricted.
	 */
	private function normalize_select_tax_filter(mixed $value): ?string
	{
		if (is_array($value)) {
			if (count($value) !== 1) {
				return null;
			}

			$value = reset($value);
		}

		if (!is_scalar($value)) {
			return null;
		}

		$value = sanitize_title(trim((string) $value));

		if ($value === '' || $value === 'any') {
			return null;
		}

		return $value;
	}
	
	public function pagination($args)
	{
		$output = '';
		$archive_query = $args['archive_query'];
		$posts_per_page = $args['posts_per_page'];
		
		if($archive_query->found_posts > $posts_per_page)
		{
			$current = max( 1, current_page_number() );

			$pages =  paginate_links( array(
				'current' => $current,
				'total' => $archive_query->max_num_pages,
				'type'  => 'array',
			));
			
			if(is_array($pages))
			{	
				$output .= '<div class="bottom-40 dy_pagination"><ul class="list-style-none text-right small">';
				
				foreach ( $pages as $page )
				{
					$page = str_replace( 'page-numbers', ' pure-button pure-button-bordered page-numbers ', $page);
					$page = str_replace( 'current', ' disabled ', $page);
					$output .= ' <li class="small inline-block">'.html_entity_decode($page).'</li>';
				}
				$output .= '</ul></div>';
			}		 
		}
		
		echo $output;
	}
}


?>
