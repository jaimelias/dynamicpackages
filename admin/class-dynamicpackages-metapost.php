<?php

if ( !defined( 'WPINC' ) ) exit;

class Dynamicpackages_Metapost
{

	static $valid_package_types = [0, 1, 2, 3, 4];
	static $post_id = null;

	public function __construct()
	{
		add_action('save_post', [$this, 'package_save'], 10, 3);
		add_action('admin_notices', [$this, 'schedule_notice']);
		add_action('admin_notices', [$this, 'coupon_notice']);
	}

	public static function package_save($post_id)
	{
		$post_id = absint($post_id);

		if($post_id === 0) return;
		if(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if(wp_is_post_revision($post_id)) return;
		if(get_post_type($post_id) !== 'packages') return;
		if(!post_has('package_nonce')) return;

		$nonce = Dynamicpackages_Params::get('admin_details', 'package_nonce');

		if(!is_string($nonce) || !wp_verify_nonce($nonce, '_package_nonce')) return;
		if(!current_user_can('edit_post', $post_id)) return;

		self::$post_id = $post_id;
		$languages = get_languages();
		$package_post = get_post($post_id);
		$is_child = (
			$package_post instanceof WP_Post
			&& (int) $package_post->post_parent > 0
		);

		self::save_package_type_fields($post_id);

		self::save_simple_fields($post_id);
		if (!$is_child) {
			self::save_schedules($post_id);
			self::save_coupons($post_id);
		}
		self::save_duration_fields($post_id, $is_child);
		self::save_defaulted_numeric_fields($post_id);
		self::save_hot_fields($post_id, $is_child);
		self::save_parent_fields($post_id, $is_child);
		self::save_language_fields($post_id, $languages);
		self::save_week_day_fields($post_id);

		if(post_has('package_type'))
		{
			update_post_meta(
				$post_id,
				'package_starting_at',
				dy_utilities::starting_at($post_id)
			);
		}
	}

	private static function get_package_type() {

		return self::get_posted_scalar(
			'package_type',
			null,
			'absint'
		) ?? absint(package_field('package_type', self::$post_id));
	}

	private static function save_simple_fields($post_id)
	{
		$fields = [
			'package_fixed_price'       => 'absint',
			'package_show_pricing'      => 'absint',
			'package_display'           => 'absint',
			'package_schema'            => 'absint',
			'package_trip_code'         => 'sanitize_text_field',
			'package_auto_booking'      => 'absint',
			'package_disabled_num'      => 'absint',
			'package_disabled_dates_api'=> 'esc_url',
			'package_booking_from'      => 'absint',
			'package_badge'             => 'absint',
			'package_badge_color'       => 'sanitize_key',
			'package_increase_persons'  => 'absint',
			'package_payment'           => 'absint',
			'package_num_seasons'       => 'absint',
			'package_by_hour'           => 'absint',
			'package_max_hour'          => 'sanitize_text_field',
			'package_min_hour'          => 'sanitize_text_field',
			'package_start_address'     => 'sanitize_textarea_field',
			'package_return_address'    => 'sanitize_textarea_field',
			'package_redirect_page'     => 'absint',
		];

		foreach($fields as $key => $sanitizer)
		{
			self::update_posted_meta($post_id, $key, $sanitizer);
		}
	}

	private static function save_schedules(int $post_id): void
	{
		$invalid = false;
		foreach (Dynamicpackages_Schedule::CHECK_IN_FIELDS as $type => $check_in_field) {
			$hour_field = 'package_' . $type;
			$posted_hours = self::get_posted_scalar($hour_field, null, 'sanitize_textarea_field');
			$posted_check_ins = self::get_posted_scalar($check_in_field, null, 'sanitize_textarea_field');
			if ($posted_hours === null && $posted_check_ins === null) {
				continue;
			}
			$stored_hours = get_post_meta($post_id, $hour_field, true);
			$stored_check_ins = get_post_meta($post_id, $check_in_field, true);
			$stored_hours = is_string($stored_hours) ? $stored_hours : '';
			$stored_check_ins = is_string($stored_check_ins) ? $stored_check_ins : '';
			$hours = $posted_hours ?? $stored_hours;
			$check_ins = $posted_check_ins ?? $stored_check_ins;
			$rows = Dynamicpackages_Schedule::parse($hours, $check_ins);
			if ($rows === null || (count($rows) > 1 && ($posted_hours === null || $posted_check_ins === null))) {
				$invalid = true;
				continue;
			}
			$new_hours = Dynamicpackages_Schedule::encode(array_column($rows, 'hour'));
			$new_check_ins = Dynamicpackages_Schedule::encode(array_column($rows, 'check_in'));
			$update_hours = $posted_hours !== null && $new_hours !== $stored_hours;
			if ($update_hours && !update_post_meta($post_id, $hour_field, $new_hours)) {
				$invalid = true;
				continue;
			}
			if ($posted_check_ins !== null && $new_check_ins !== $stored_check_ins
				&& !update_post_meta($post_id, $check_in_field, $new_check_ins)) {
				if ($update_hours) {
					update_post_meta($post_id, $hour_field, $stored_hours, $new_hours);
				}
				$invalid = true;
			}
		}
		if ($invalid) {
			add_filter('redirect_post_location', static fn(string $location): string => add_query_arg('dy_schedule_invalid', '1', $location));
		}
	}

	public function schedule_notice(): void
	{
		if (Dynamicpackages_Params::get('admin_details', 'dy_schedule_invalid') === '1') {
			echo '<div class="notice notice-error"><p>' . esc_html__('Could not save a schedule. Check that each row has a unique departure time and a valid or empty check-in time.', 'dynamicpackages') . '</p></div>';
		}
	}

	private static function save_coupons(int $post_id): void
	{
		// A new, untouched table has an empty textarea. A cleared table contains empty rows.
		$value = self::get_posted_scalar('package_coupons');
		if ($value !== '' && $value !== null) {
			$chart = json_decode(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
			$rows = $chart['coupons'] ?? null;
			$error = is_array($rows) && array_is_list($rows) ? dy_utilities::parse_coupons($rows)['error'] : 'row';
			if ($error === null) {
				$encoded = wp_json_encode($chart);
				if (!is_string($encoded) || ($encoded !== get_post_meta($post_id, 'package_coupons', true)
					&& !update_post_meta($post_id, 'package_coupons', wp_slash($encoded)))) {
					$error = 'save';
				}
			}
			if ($error !== null) {
				add_filter('redirect_post_location', static fn(string $location): string =>
					add_query_arg(['dy_coupon_error' => $error], $location));
				return;
			}
		}
		self::update_posted_meta($post_id, 'package_max_coupons', 'absint');
	}

	public function coupon_notice(): void
	{
		$message = match (Dynamicpackages_Params::get('admin_details', 'dy_coupon_error')) {
			'duplicate' => __('Coupons were not saved. Use unique codes, including for expired and unpublished coupons. Case and punctuation are ignored.', 'dynamicpackages'),
			'length' => sprintf(__('Coupons were not saved. Use at most %d characters per code.', 'dynamicpackages'), Dy_Transaction_Params::COUPON_MAX_LENGTH),
			'date' => __('Coupons were not saved. Enter a valid expiration date or leave it empty.', 'dynamicpackages'),
			'flags' => __('Coupons were not saved. Check the Publish and Bookings After Expires settings.', 'dynamicpackages'),
			'row' => __('Coupons were not saved. Each nonempty row needs a code and a discount greater than 0% and at most 100%.', 'dynamicpackages'),
			'save' => __('Could not save coupons. Please try again.', 'dynamicpackages'),
			default => '',
		};
		if ($message !== '') {
			echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
		}
	}

	private static function save_package_type_fields($post_id)
	{
		if(!post_has('package_type')) return;

		$package_type = self::get_posted_scalar(
			'package_type',
			null,
			'absint'
		);

		if($package_type === null) return;

		if(!in_array($package_type, self::$valid_package_types, true)) {
			write_log("Invalid package_type=$package_type detected in Dynamicpackages_Metapost::save_package_type_fields($post_id)");
			return;
		}

		$package_type = (int) $package_type;

		if($package_type === 2)
		{
			update_post_meta($post_id, 'package_length_unit', 2);
		}
		elseif($package_type === 3)
		{
			update_post_meta($post_id, 'package_length_unit', 1);
		}
		elseif(post_has('package_length_unit'))
		{
			$length_unit = self::get_posted_scalar(
				'package_length_unit',
				null,
				'absint'
			);

			if($length_unit !== null)
			{
				update_post_meta($post_id, 'package_length_unit', $length_unit);
			}
		}

		update_post_meta($post_id, 'package_type', $package_type);
	}

	private static function save_duration_fields($post_id, $is_child)
	{
		if(!post_has('package_duration') || $is_child) return;

		$duration = self::get_posted_scalar(
			'package_duration',
			null,
			'absint'
		);


		if($duration === null) return;

		$duration = max(1, $duration);

		update_post_meta($post_id, 'package_duration', $duration);

		$package_type = self::get_package_type();

		if(!in_array($package_type, self::$valid_package_types, true)) return;

		if(!in_array($package_type, [1, 2, 3], true))
		{
			delete_post_meta($post_id, 'package_max_duration');
			return;
		}

		if(!post_has('package_max_duration')) return;

		$duration_max = self::get_posted_scalar(
			'package_max_duration',
			null,
			'absint'
		);

		if($duration_max === null) return;

		if(
			intval($duration_max) >= 1
			&& intval($duration) > intval($duration_max)
		)
		{
			$duration_max = intval($duration) + 1;
		}

		update_post_meta($post_id, 'package_max_duration', $duration_max);
	}

	private static function save_defaulted_numeric_fields($post_id)
	{
		if(post_has('package_booking_to'))
		{
			$booking_to = self::get_posted_scalar(
				'package_booking_to',
				0,
				'absint'
			);

			if($booking_to !== null)
			{
				update_post_meta(
					$post_id,
					'package_booking_to',
					$booking_to > 0 ? $booking_to : 365
				);
			}
		}

		foreach(['package_min_persons', 'package_max_persons'] as $key)
		{
			if(!post_has($key)) continue;

			$value = self::get_posted_scalar($key, 0, 'absint');

			if($value !== null)
			{
				update_post_meta($post_id, $key, $value > 0 ? $value : 1);
			}
		}

		if(post_has('package_deposit'))
		{
			$deposit = self::get_posted_scalar(
				'package_deposit',
				0,
				'floatval'
			);

			if($deposit !== null)
			{
				update_post_meta(
					$post_id,
					'package_deposit',
					$deposit > 0 ? $deposit : 25
				);
			}
		}

		foreach(['package_free', 'package_discount'] as $key)
		{
			if(!post_has($key)) continue;

			$value = self::get_posted_scalar($key, 0, 'absint');

			if($value !== null)
			{
				update_post_meta($post_id, $key, $value > 0 ? $value : 0);
			}
		}
	}

	private static function save_hot_fields($post_id, $is_child)
	{
		$fields = [
			'package_disabled_dates'  => 'disabled_dates',
			'package_seasons_chart'   => 'seasons_chart',
			'package_price_chart'     => 'price_chart',
			'package_occupancy_chart' => 'occupancy_chart',
		];

		foreach($fields as $key => $container)
		{
			self::update_hot_field($post_id, $key, $container);
		}

		if(!$is_child)
		{
			self::update_hot_field(
				$post_id,
				'package_enabled_dates',
				'enabled_dates'
			);
		}
	}

	private static function save_parent_fields($post_id, $is_child)
	{
		if($is_child) return;

		$fields = [
			'package_enabled_num'         => 'absint',
			'package_start_address_short' => 'sanitize_text_field',
			'package_return_address_short'=> 'sanitize_text_field',
			'package_one_way_surcharge'   => 'floatval',
		];

		foreach($fields as $key => $sanitizer)
		{
			self::update_posted_meta($post_id, $key, $sanitizer);
		}
	}

	private static function save_language_fields($post_id, $languages)
	{
		if(!is_array($languages)) return;

		foreach($languages as $lang)
		{
			self::update_posted_meta(
				$post_id,
				'package_confirmation_message_' . $lang,
				'sanitize_textarea_field'
			);

			self::update_posted_meta(
				$post_id,
				'package_child_title_' . $lang,
				'sanitize_text_field'
			);

			self::update_posted_meta(
				$post_id,
				'package_redirect_url_' . $lang,
				'esc_url'
			);
		}
	}

	private static function save_week_day_fields($post_id)
	{
		$week_days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

		foreach($week_days as $day)
		{
			$day_key = 'package_day_' . $day;

			update_post_meta(
				$post_id,
				$day_key,
				post_has($day_key) ? 1 : ''
			);

			self::update_posted_meta(
				$post_id,
				'package_week_day_surcharge_' . $day,
				'absint'
			);
		}
	}

	private static function update_hot_field($post_id, $key, $container)
	{
		if(!post_has($key)) return;

		$value = self::get_posted_scalar(
			$key,
			null,
			'sanitize_text_field'
		);

		if($value === null) return;

		$decoded = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		if(!is_safe_json($decoded)) {
			write_log("Invalid json string in update_hot_field post_id=$post_id key=$key container=$container.");
			return;
		}

		$arr = json_decode($decoded, true);

		if(!is_array($arr) || !array_key_exists($container, $arr)) return;

		$encoded = wp_json_encode($arr);

		if(!is_string($encoded)) return;

		update_post_meta($post_id, $key, $encoded);
	}

	private static function update_posted_meta(
		$post_id,
		$key,
		$sanitizer = 'sanitize_text_field'
	) {
		if(!post_has($key)) return;

		$value = self::get_posted_scalar($key, null, $sanitizer);

		if($value === null) return;

		update_post_meta($post_id, $key, $value);
	}

	private static function get_posted_scalar(
		$key,
		$default = '',
		$sanitizer = 'sanitize_text_field'
	) {
		$value = Dynamicpackages_Params::metadata($key, $sanitizer, $default);

		return is_scalar($value) ? $value : null;
	}
}
