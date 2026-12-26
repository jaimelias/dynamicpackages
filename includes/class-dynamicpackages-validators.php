<?php

if ( !defined( 'WPINC' ) ) exit;

function is_package_page(): bool {
	return Dynamicpackages_Resolver::current() === Dynamicpackages_Resolver::PACKAGE;
}

function is_booking_page(): bool
{
	return dy_validators::is_booking_page();
}

function has_package()
{
	return dy_validators::has_package();
}

function is_post_type_packages() : bool
{
	return dy_validators::is_post_type_packages();
}


#[AllowDynamicProperties]
class dy_validators
{
	private static $cache = [];

	public static function can_edit_package(?int $package_id): bool
	{
		return $package_id > 0
			&& is_user_logged_in()
			&& get_post_type($package_id) === 'packages'
			&& current_user_can('edit_post', $package_id);
	}

	public static function is_availability_forced(?int $package_id): bool
	{
		if (Dynamicpackages_Payment_Link::has_parameters()) {
			return in_array(Dynamicpackages_Payment_Link::mode($package_id), ['availability', 'both'], true);
		}

		return request_has('force_availability') && dy_tx::request_value('force_availability') === true
			&& self::can_edit_package($package_id);
	}

	private static function validate_booking_override(): bool
	{
		$package_id = get_queried_object_id();
		if (Dynamicpackages_Payment_Link::has_parameters()) {
			if (Dynamicpackages_Payment_Link::mode($package_id) !== null) return true;
		} elseif (!request_has('enable_payment')
			&& (!request_has('force_availability') || self::is_availability_forced($package_id))) {
			return true; // Ordinary booking or the editor's own calendar override.
		}

		if (!dy_errors::has_errors()) {
			dy_errors::add(__('This booking link is invalid or has expired. Please request a new link.', 'dynamicpackages'), 403);
		}
		return false;
	}

	public static function is_post_type_packages(): bool
	{
		$the_id = get_dy_id();

		if(!is_numeric($the_id) || (int)$the_id <= 0) {
			return false;
		}

		$post = get_post((int)$the_id);

		return $post instanceof WP_Post
			&& $post->post_type === 'packages'
			&& $post->post_status === 'publish';
	}
	
	public static function validate_quote(): bool
	{
		$the_id = get_dy_id();
		$cache_key = 'dy_validate_quote_' . $the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if(!self::validate_the_id($the_id)) {
			write_log('invalid the_id');
			return self::$cache[$cache_key] = false;
		}

		return self::$cache[$cache_key] = Dynamicpackages_Pricing::current()->is_bookable();
	}

	/** Reject stale paid checkouts before a gateway can claim the transaction. */
	public static function validate_payment_quote(): bool
	{
		$request = secure_post('dy_request', '', 'sanitize_key');
		if ($request === 'contact') return true;
		if ($request === 'estimate_request') {
			if (Dynamicpackages_Pricing::matches_stay()) return true;
			dy_errors::add(__('Your stay has changed. Please review the new dates before requesting a quote.', 'dynamicpackages'), 409);
			return false;
		}
		if (isset(self::$cache['payment_quote'])) return self::$cache['payment_quote'];

		$pricing = Dynamicpackages_Pricing::current();
		$gateway = Dynamicpackages_Gateways::coupon_gateway($pricing->coupon_code);
		if (($gateway !== null && $request !== $gateway)
			|| !$pricing->is_bookable() || !$pricing->matches_checkout()) {
			dy_errors::add(__('Your stay, price or payment options have changed. Return to the booking page and review the updated quote before paying.', 'dynamicpackages'), 409);
			return self::$cache['payment_quote'] = false;
		}

		return self::$cache['payment_quote'] = true;
	}

	public static function validate_start_date(?int $the_id = null): bool
	{
		$cache_key = 'dy_validate_start_date_' . $the_id;
		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if (!self::validate_the_id($the_id)) {
			return self::$cache[$cache_key] = false;
		}

		$start = dy_utilities::start_date();
		return self::$cache[$cache_key] = $start !== false
			&& $start >= dy_utilities::min_range($the_id)
			&& $start <= dy_utilities::max_range($the_id);
	}

	public static function has_package()
	{

		if(secure_server('REQUEST_METHOD') !== 'GET') {
			return false;
		}

		$output = false;
		$cache_key = 'dy_has_package';
		
        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		if(is_singular('packages'))
		{
			$output = true;
		}
		else if(is_tax('package_category') ||is_tax('package_location') || is_post_type_archive('packages'))
		{
			$output = true;
		}
		else if(is_page())
		{
			global $post;
			
			if(is_object($post))
			{
				if(has_shortcode($post->post_content, 'packages'))
				{
					$output = true;
				}					
			}
		}	

        //store output in $cache
        self::$cache[$cache_key] = $output;

		return $output;
	}

	public static function validate_the_id($the_id = 0) {

		$cache_key = 'validate_the_id_' . $the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if (!is_numeric($the_id) || (int) $the_id <= 0 || (int) $the_id != $the_id) {
			return self::$cache[$cache_key] = false;
		}

		return self::$cache[$cache_key] = true;
	}

	public static function is_booking_page(): bool
	{
		return Dynamicpackages_Resolver::current() === Dynamicpackages_Resolver::BOOKING;
	}

	/** Validate booking GET input without changing the resolved screen. */
	public static function validate_booking_page_request(): bool
	{
		if (!self::is_booking_page()) {
			return false;
		}

		$cache_key = 'dy_validate_booking_page_request';

		if(array_key_exists($cache_key, self::$cache)) {
			return (bool) self::$cache[$cache_key];
		}

		if (!self::validate_booking_override()) {
			return self::$cache[$cache_key] = false;
		}

		$the_id = get_dy_id();
		$invalid_params = [];

		if(!self::validate_start_date($the_id)) {
			$invalid_params[] = 'start_date';
		}

		if(!self::validate_pax_regular($the_id)) {
			$invalid_params[] = 'pax_regular';
		}

		if(
			!self::validate_package_hour(
				'start_hour',
				(string) dy_tx::request_value('start_hour')
			)
		) {
			$invalid_params[] = 'start_hour';
		}

		$has_return = (string) dy_tx::request_value('end_date') !== '';
		if ($has_return && dy_utilities::end_date() === false) {
			$invalid_params[] = 'end_date';
		}

		if(
			$has_return
			&& !self::validate_package_hour(
				'end_hour',
				(string) dy_tx::request_value('end_hour')
			)
		) {
			$invalid_params[] = 'end_hour';
		}

		if($invalid_params === []) {
			return self::$cache[$cache_key] = self::validate_stay_duration();
		}

		dy_errors::add(array_map(
			static fn(string $param): string => sprintf(
				__('Invalid request parameter: %s.', 'dynamicpackages'),
				$param
			),
			$invalid_params
		));

		return self::$cache[$cache_key] = false;
	}
	
	public static function validate_pax_regular($the_id = 0) {

		$cache_key = 'dy_validate_pax_regular_' . $the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if(!self::validate_the_id($the_id)) {
			return self::$cache[$cache_key] = false;
		}

		$pax_regular = dy_tx::request_value('pax_regular');

		if ($pax_regular <= 0) {
			dy_errors::add(__('Invalid param: pax_regular.', 'dynamicpackages'));
			return self::$cache[$cache_key] = false;
		}

		$pax_sum = dy_utilities::pax_num();

		$package_min_persons = (int) package_field('package_min_persons');
		$package_max_persons = (int) package_field('package_max_persons');
		$package_increase_persons = (int) package_field('package_increase_persons');
		$hard_max_persons = $package_max_persons + $package_increase_persons;

		if ($package_min_persons <= 0) {
			dy_errors::add(
				__('No valid package_min_persons configured — treat as invalid rather than auto-passing.', 'dynamicpackages'),
				500
			);
			return self::$cache[$cache_key] = false;
		}

		if ($package_max_persons <= 0) {
			dy_errors::add(
				__('No valid package_max_persons configured — treat as invalid rather than auto-passing.', 'dynamicpackages'),
				500
			);
			return self::$cache[$cache_key] = false;
		}

		if ($package_increase_persons < 0) {
			dy_errors::add(
				__('No valid package_increase_persons configured — treat as invalid rather than auto-passing.', 'dynamicpackages'),
				500
			);
			return self::$cache[$cache_key] = false;
		}

		if($pax_sum < $package_min_persons) {

			dy_errors::add(__('You have not reached the minimum number of participants required for this package.', 'dynamicpackages'));
			return self::$cache[$cache_key] = false;
		}

		if($pax_sum > $hard_max_persons) {

			dy_errors::add(__('You have exceeded the maximum number of participants allowed for this package', 'dynamicpackages'));
			return self::$cache[$cache_key] = false;
		}

		return self::$cache[$cache_key] = true;
	}

	public static function validate_request(): bool
	{
		return Dynamicpackages_Submit::validate_request();
	}

	public static function is_white_listed_from_rate_limits() : bool {
		if ( ! is_local_host() ) {
			return false;
		}

		$the_id = secure_post('dy_id', null, 'intval');

		if ( empty( $the_id ) || $the_id <= 0 ) {
			return false;
		}

		return current_user_can( 'edit_post', $the_id );
	}
	
	public static function validate_submission_rate_limits(): bool
	{
		if(self::is_white_listed_from_rate_limits()) {
			return true;
		}

		$ip = get_ip_address();
		$host = get_resolved_host(); //return '' if the values in wp_options for home missing or invalid

		$cache_key = 'dy_validate_submission_rate_limits';

		if(array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if(secure_server('REQUEST_METHOD') !== 'POST') {
			return self::$cache[$cache_key] = true;
		}

		self::$cache[$cache_key] = false;

		$log = static function(mixed $details): void
		{
			write_log(
				$details,
				false,
				false,
				'ERROR'
			);
		};

		$reject = static function(
			$reason,
			$http_status = 500
		) use ($log) {
			dy_errors::add(
				__('Unable to validate this submission. Please try again later.', 'dynamicpackages'),
				$http_status
			);

			$log([
				'message' => 'Submission rate limit validation failed',
				'reason'  => $reason,
			]);

			return false;
		};

		if($host === '') {
			return $reject('Invalid configured site hostname', 500);
		}

		$required = ['dy_request', 'dy_id', 'phone', 'country_calling_code', 'email', 'first_name', 'lastname'];
		$contract_fields = ['phone', 'country_calling_code', 'email', 'first_name', 'lastname'];

		foreach($required as $param) {
			$value = in_array($param, $contract_fields, true)
				? dy_tx::request_value($param)
				: secure_post($param);

			if(!post_has($param) || $value === '') {
				return $reject('Missing or invalid parameter: ' . $param, 400);
			}
		}

		$dy_request = secure_post('dy_request', '', 'sanitize_key');
		$dy_id = secure_post('dy_id', 0, 'absint');
		$calling_code = preg_replace('/\D+/', '', dy_tx::request_value('country_calling_code'));
		$phone = preg_replace('/\D+/', '', dy_tx::request_value('phone'));
		$email = strtolower(dy_tx::request_value('email'));
		$normalize_name = static function($name) {
			$name = trim((string) preg_replace('/\s+/u', ' ', $name));
			return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
		};
		$first_name = $normalize_name(dy_tx::request_value('first_name'));
		$lastname = $normalize_name(dy_tx::request_value('lastname'));

		if($dy_request === '' || $dy_id <= 0 || $calling_code === '' || $phone === '' || !is_email($email) || $first_name === '' || $lastname === '') {
			return $reject('Invalid normalized submission parameters', 400);
		}

		$phone = '+' . $calling_code . $phone;
		

		if(!filter_var($ip, FILTER_VALIDATE_IP)) {
			return $reject('Unable to determine a valid client IP', 500);
		}

		$subjects = [
			'request_phone' => [$dy_request, $phone],
			'package_phone' => [$dy_id, $phone],
			'request_email' => [$dy_request, $email],
			'package_email' => [$dy_id, $email],
			'ip' => [$ip],
			'request_name' => [$dy_request, $first_name, $lastname],
			'package_name' => [$dy_id, $first_name, $lastname]
		];
		$windows = [
			'd' => [DAY_IN_SECONDS, 10, DAY_IN_SECONDS],
			'h' => [HOUR_IN_SECONDS, 5, 2 * HOUR_IN_SECONDS]
		];
		$blocked_until = 0;
		$ban_ip = false;
		$new_blocks = [];
		$storage_failed = false;
		$salt = wp_salt('auth');

		global $wpdb;

		// A transient-based lock would have the same read/write race as the counters.
		$lock_name = 'dy_rl_' . substr(hash('sha256', $wpdb->prefix . $salt), 0, 56);

		if((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 1)', $lock_name)) !== '1') {
			return $reject('Unable to acquire submission rate limit lock', 503);
		}

		try {
			$now = time();
			$external_cache = wp_using_ext_object_cache();

			if(!$external_cache) {
				wp_cache_delete('notoptions', 'options');
			}

			foreach($subjects as $dimension => $parts) {
				$digest = hash_hmac('sha256', wp_json_encode([$dimension, $parts]), $salt);

				foreach($windows as $period => [$window, $limit, $duration]) {
					$key = 'dy_rl_v1_' . $period . '_' . $digest;

					if(!$external_cache) {
						// Discard options cached before this request acquired the lock.
						wp_cache_delete('_transient_' . $key, 'options');
						wp_cache_delete('_transient_timeout_' . $key, 'options');
					}

					$state = get_transient($key);

					if($state === false) {
						$state = ['attempts' => [], 'blocked_until' => 0];
					}

					if($state['blocked_until'] <= $now) {
						$state['attempts'] = array_values(array_filter(
							$state['attempts'],
							static function($timestamp) use ($now, $window) {
								return $timestamp > $now - $window;
							}
						));
						$state['attempts'][] = $now;
						$state['blocked_until'] = 0;

						if(count($state['attempts']) >= $limit) {
							$state['blocked_until'] = $now + $duration;
							$new_blocks[] = $dimension . ':' . $period;
						}

						$ttl = max($window, $state['blocked_until'] - $now);

						if(!set_transient($key, $state, $ttl)) {
							$storage_failed = true;
						}
					}

					if($state['blocked_until'] > $now) {
						$blocked_until = max($blocked_until, $state['blocked_until']);

						if($period === 'd') {
							$ban_ip = true;
							break;
						}
					}
				}
			}
		} finally {
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
		}

		if($new_blocks) {
			$log([
				'message' => 'Submission rate limit reached',
				'limits' => $new_blocks,
				'blocked_until' => $blocked_until
			]);
		}

		if($ban_ip) {
			// Failure to ban remotely must never allow a locally blocked submission.
			cloudflare_ban_ip_address('DynamicPackages submission rate limit: 10 attempts in 24 hours');
		}

		if($storage_failed) {
			return $reject('Unable to persist submission rate limit state', 503);
		}

		if($blocked_until > 0) {
			dy_errors::add(
				__('Too many submissions. Please try again later.', 'dynamicpackages'),
				429
			);
			return false;
		}

		return self::$cache[$cache_key] = true;
	}

	public static function validate_post_id_rate_limits(): bool
	{
		$the_id = secure_post('dy_id', 0, 'absint');

		return $the_id === 0 
			? false 
			: self::validate_rate_limit_bucket('dy_id', $the_id);
	}

	public static function validate_gateway_rate_limits(): bool
	{
		// Gateway IDs are names (for example, paguelo_facil_on), not integers.
		$dy_request = secure_post('dy_request', '', 'sanitize_key');

		return self::validate_rate_limit_bucket('gateway', $dy_request);
	}

	/**
	 * Count each POST once per request, with independent rolling windows.
	 * Longer windows keep counting while a shorter cooldown is active.
	 */
	private static function validate_rate_limit_bucket($scope, $suffix): bool
	{
		if(self::is_white_listed_from_rate_limits() || secure_server('REQUEST_METHOD') !== 'POST') {
			return true;
		}

		$cache_key = 'dy_validate_rate_limits_' . $scope . '_' . $suffix;

		if(array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		self::$cache[$cache_key] = false;

		$reject = static function($seconds, $reason = '', $http_status = 429) use ($scope) {
			$seconds = max(1, (int) $seconds);
			$minutes = (int) ceil($seconds / MINUTE_IN_SECONDS);
			$cooldown = $seconds >= MINUTE_IN_SECONDS
				? sprintf(_n('%d minute', '%d minutes', $minutes, 'dynamicpackages'), $minutes)
				: sprintf(_n('%d second', '%d seconds', $seconds, 'dynamicpackages'), $seconds);
			$message = sprintf(
				__('We cannot accept this submission right now. Please try again in %s.', 'dynamicpackages'),
				$cooldown
			);

			dy_errors::add($message, $http_status);

			if($reason !== '') {
				write_log(['message' => 'Rate limit validation failed', 'scope' => $scope, 'reason' => $reason]);
			}

			return false;
		};

		if($suffix === '' || $suffix === 0) {
			return $reject(MINUTE_IN_SECONDS, 'Missing or invalid rate limit identifier', 400);
		}

		// Change thresholds and cooldowns here for both public validators.
		$rules = [
			'30s' => ['window' => 30, 'limit' => 5, 'cooldown' => MINUTE_IN_SECONDS],
			'5m' => ['window' => 5 * MINUTE_IN_SECONDS, 'limit' => 15, 'cooldown' => 10 * MINUTE_IN_SECONDS],
			'1h' => ['window' => HOUR_IN_SECONDS, 'limit' => 30, 'cooldown' => HOUR_IN_SECONDS]
		];
		$blocked_until = 0;
		$new_blocks = [];
		$storage_failed = false;

		global $wpdb;

		// Serialize updates to this bucket so concurrent requests cannot lose attempts.
		$lock_name = 'dy_rl_' . substr(hash('sha256', $wpdb->prefix . $cache_key), 0, 56);

		if((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 1)', $lock_name)) !== '1') {
			return $reject(MINUTE_IN_SECONDS, 'Unable to acquire rate limit lock', 503);
		}

		try {
			$now = time();
			$external_cache = wp_using_ext_object_cache();

			if(!$external_cache) {
				wp_cache_delete('notoptions', 'options');
			}

			foreach($rules as $period => $rule) {
				$key = 'dy_rl_v1_' . $scope . '_' . $period . '_' . $suffix;

				if(!$external_cache) {
					wp_cache_delete('_transient_' . $key, 'options');
					wp_cache_delete('_transient_timeout_' . $key, 'options');
				}

				$state = get_transient($key);

				if($state === false) {
					$state = ['attempts' => [], 'blocked_until' => 0];
				}

				if($state['blocked_until'] <= $now) {
					$state['attempts'] = array_values(array_filter(
						$state['attempts'],
						static function($timestamp) use ($now, $rule) {
							return $timestamp > $now - $rule['window'];
						}
					));
					$state['attempts'][] = $now;
					$state['blocked_until'] = 0;

					if(count($state['attempts']) >= $rule['limit']) {
						$state['blocked_until'] = $now + $rule['cooldown'];
						$new_blocks[] = $period;
					}

					$ttl = max($rule['window'], $state['blocked_until'] - $now);

					if(!set_transient($key, $state, $ttl)) {
						$storage_failed = true;
					}
				}

				$blocked_until = max($blocked_until, $state['blocked_until']);
			}
		} finally {
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
		}

		if($new_blocks) {
			write_log([
				'message' => 'Rate limit reached',
				'scope' => $scope,
				'key_suffix' => $suffix,
				'limits' => $new_blocks,
				'blocked_until' => $blocked_until
			]);
		}

		if($storage_failed) {
			return $reject(max(MINUTE_IN_SECONDS, $blocked_until - time()), 'Unable to persist rate limit state', 503);
		}

		if($blocked_until > time()) {
			return $reject($blocked_until - time());
		}

		return self::$cache[$cache_key] = true;
	}

	public static function validate_tx_id(): bool
	{
		$tx_id = secure_post('tx_id');
		$email = dy_tx::request_value('email');
		$dy_request = secure_post('dy_request', '', 'sanitize_key');
		$dy_id = secure_post('dy_id', 0, 'absint');

		if (!is_string($tx_id) || $tx_id === '') return false;
		if (!is_email($email)) return false;
		if($dy_id === 0 || $dy_request === '') return false;

		$all_dy_request_types = dy_utilities::all_dy_request_types();

		if(!in_array($dy_request, $all_dy_request_types, true)) {
			return false;
		}

		return dy_tx::validate(
			$tx_id,
			[$tx_id, $email, $dy_request, $dy_id]
		);
	}

	public static function validate_contact_details()
	{
		$cache_key = 'dy_validate_contact_details';

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}


		$first_name = dy_tx::request_value('first_name');
		$lastname = dy_tx::request_value('lastname');
		$phone = dy_tx::request_value('phone');
		$country_calling_code = dy_tx::request_value('country_calling_code');
		$email = dy_tx::request_value('email');
		$repeat_email = dy_tx::request_value('repeat_email');
		$inquiry = dy_tx::request_value('inquiry');
		$invalids = [];

		if(in_array(null, [
			$first_name,
			$lastname,
			$phone,
			$country_calling_code,
			$email,
			$repeat_email
		], true)) {
			$invalids[] = __('Invalid Request.', 'dynamicpackages');
		} else {
			if(!is_email($email)) {
				$invalids[] = __('Invalid email.', 'dynamicpackages');
			}

			if(!is_email($repeat_email)) {
				$invalids[] = __('Invalid repeated email.', 'dynamicpackages');
			}

			if($email !== $repeat_email) {
				$invalids[] = __('Email and repeated email are not equal.', 'dynamicpackages');
			}

			if(empty($first_name)) {
				$invalids[] = __('First name is empty.', 'dynamicpackages');
			}

			if(empty($lastname)) {
				$invalids[] = __('Lastname is empty.', 'dynamicpackages');
			}

			if(empty($phone)) {
				$invalids[] = __('Phone is empty.', 'dynamicpackages');
			}

			if(empty($country_calling_code)) {
				$invalids[] = __('Country Calling Code is empty.', 'dynamicpackages');
			}

			if($inquiry !== '' && (empty($inquiry) || self::is_spam($inquiry))) {
				$invalids[] = __('Inquiry is empty.', 'dynamicpackages');
			}
		}

		$output = count($invalids) === 0;

		if(!$output) {
			dy_errors::add($invalids);
		}

		return self::$cache[$cache_key] = $output;
	}
	
	
	public static function requires_terms(): bool
	{
		if (!is_singular('packages') || (int) package_field('package_auto_booking') !== 1) return false;
		if (is_booking_page() || secure_post('dy_request') === 'estimate_request') {
			// Quote-only requests outside the bookable range have no payment form.
			return Dynamicpackages_Pricing::current()->is_bookable();
		}
		return true;
	}

	public static function validate_terms_conditions(): bool
	{
		if (!self::requires_terms()) return true;

		foreach ((array) dy_get_taxonomies('package_terms_conditions') as $term) {
			$accepted = secure_post('terms_conditions_' . $term->term_taxonomy_id, false);
			if (!filter_var($accepted, FILTER_VALIDATE_BOOLEAN)) {
				dy_errors::add(__('Please you must accept our Terms & Conditions before booking', 'dynamicpackages'));
				return false;
			}
		}

		return true;
	}

	private static function validate_package_hour(string $type, string $request_hour): bool
	{
		return Dynamicpackages_Schedule::resolve($type, $request_hour) !== null;
	}

	private static function validate_stay_duration(): bool
	{
		if (dy_utilities::get_package_type() !== 'multi-day' || dy_utilities::get_min_nights() !== null) {
			return true;
		}

		dy_errors::add(__('The minimum stay for these dates exceeds the maximum duration of this package. Please choose another arrival date.', 'dynamicpackages'), 409);
		return false;
	}

	public static function validate_booking_details()
	{
		$cache_key = 'dy_validate_booking_details';		
		

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		if (!self::validate_booking_override()) {
			return self::$cache[$cache_key] = false;
		}

		$request = secure_post('dy_request', '', 'sanitize_key');
		if ($request === 'contact') {
			return self::$cache[$cache_key] = true;
		}

		// A calendar override alone cannot turn an inquiry into a payment.
		if ($request !== 'estimate_request' && (int) package_field('package_auto_booking') !== 1) {
			dy_errors::add(__('Online payment is unavailable for this booking.', 'dynamicpackages'), 403);
			return self::$cache[$cache_key] = false;
		}

		$output = true;
		$invalids = [];

		if (!self::validate_start_date(get_queried_object_id())) {
			$invalids[] = __('Invalid start_date.', 'dynamicpackages');
		}

		$start_hour = (string) dy_tx::request_value('start_hour');
		$is_valid_start_hour = self::validate_package_hour('start_hour', $start_hour);

		if(!$is_valid_start_hour) {
			$invalids[] = __('Invalid start_hour.', 'dynamicpackages');
		}

		$has_return = dy_tx::request_value('end_date') !== '';
		if ($has_return && dy_utilities::end_date() === false) {
			$invalids[] = __('Invalid end_date.', 'dynamicpackages');
		}
		$end_hour = (string) dy_tx::request_value('end_hour');
		$is_valid_end_hour = self::validate_package_hour('end_hour', $end_hour);

		if($has_return && !$is_valid_end_hour) {
			$invalids[] = __('Invalid end_hour.', 'dynamicpackages');
		}

		if(empty(secure_post('duration'))) {
			$invalids[] = __('Invalid duration.', 'dynamicpackages');
		}
		if (!dy_utilities::pax_num()) {
			$invalids[] = __('Invalid pax_num.', 'dynamicpackages');
		}
		if(!self::validate_terms_conditions()) {
			$invalids[] = __('Invalid terms_conditions.', 'dynamicpackages');
		}

		if(count($invalids) > 0) {
			dy_errors::add($invalids);
			$output = false;
		}
        
		return self::$cache[$cache_key] = $output && self::validate_stay_duration() && self::validate_payment_quote();
	}
	
	/** Recheck ordinary submissions against the same calendar used by the date picker. */
	public static function validate_booking_calendar(): bool
	{
		$post = get_queried_object();
		if (secure_post('dy_request') === 'contact' || $post->post_type !== 'packages'
			|| self::is_availability_forced($post->ID)) {
			return true;
		}

		$calendar = Dynamicpackages_WP_JSON::disabled_dates($post);
		if (isset($calendar['error'])) {
			dy_errors::add(__('Unable to verify availability. Please reload and try again.', 'dynamicpackages'), 503);
			return false;
		}

		if (self::calendar_conflict($calendar['disable'])) {
			dy_errors::add(__('The selected dates are no longer available. Please choose another date.', 'dynamicpackages'));
			return false;
		}
		return true;
	}

	private static function calendar_conflict(array $disabled): bool
	{
		$stay = Dynamicpackages_Pricing::stay_details();
		$dates = [dy_utilities::start_date()];
		if ($stay) {
			// Explicit inventory closures apply to every occupied date, excluding checkout.
			$arrival = dy_tx::request_value('start_date');
			foreach ($disabled as $entry) {
				if (!is_array($entry) || count($entry) !== 3) continue;
				$day = sprintf('%04d-%02d-%02d', $entry[0], $entry[1] + 1, $entry[2]);
				if ($day >= $arrival && $day < $stay['checkout_date']) return true;
			}
		} else {
			$dates[] = dy_utilities::end_date();
		}

		// Recurring weekday rules govern arrivals and transport returns.
		foreach ($dates as $date) {
			if ($date === false) continue;

			// The picker uses zero-based months and ISO weekdays. Its error fallback uses Sunday 0.
			$day = [(int) date('Y', $date), (int) date('n', $date) - 1, (int) date('j', $date)];
			$weekday = (int) date('N', $date);
			$closed = in_array($weekday, $disabled, true) || ($weekday === 7 && in_array(0, $disabled, true));
			if (in_array($day, $disabled, true) || ($closed && !in_array([...$day, 'inverted'], $disabled, true))) {
				return true;
			}
		}
		return false;
	}

	public static function has_coupon(): bool
	{
		return absint(package_field('package_max_coupons')) > 0 && dy_utilities::get_package_coupons() !== [];
	}

	/** Only an empty date from the validated coupon table means no cutoff. */
	public static function coupon_expiry(?string $date): ?DateTimeImmutable
	{
		if ($date === null || $date === '') return null;

		return (new DateTimeImmutable($date, wp_timezone()))->setTime(0, 0);
	}

	public static function coupon_expired(?DateTimeImmutable $expiry): bool
	{
		return $expiry !== null && $expiry->getTimestamp() <= dy_strtotime('now');
	}

	public static function validate_coupon(): bool
	{
		$key = 'dy_validate_coupon';
		if (isset(self::$cache[$key])) return self::$cache[$key];

		$code = dy_utilities::normalize_coupon_code(dy_tx::request_value('coupon_code'));
		if ($code === null || !self::has_coupon()) return self::$cache[$key] = false;

		$coupon = dy_utilities::get_active_coupon_params();
		if (!$coupon || $coupon->code !== $code || $coupon->discount <= 0 || $coupon->discount > 100) {
			return self::$cache[$key] = false;
		}

		$duration = dy_utilities::get_min_nights();
		if ($duration === null || $duration < $coupon->min_duration || ($coupon->max_duration > 0 && $duration > $coupon->max_duration)) {
			return self::$cache[$key] = false;
		}
		$expiry = self::coupon_expiry($coupon->expiration);
		if (self::coupon_expired($expiry)) return self::$cache[$key] = false;
		if ($expiry === null || $coupon->bookings_after_expires) return self::$cache[$key] = true;

		$date = dy_tx::request_value('start_date');
		if (!is_valid_short_date($date)) return self::$cache[$key] = false;
		$type = dy_utilities::get_package_type();
		if ($type === 'multi-day') {
			$days = dy_utilities::stay_period($duration)['days'] ?? [];
			return self::$cache[$key] = $days && $days[array_key_last($days)] <= $expiry->format('Y-m-d');
		}

		$start = new DateTimeImmutable($date, wp_timezone());
		if (in_array($type, ['transport', 'one-day'], true)) {
			return self::$cache[$key] = $start < $expiry;
		}

		// The last rental day may fall on the expiry date.
		if ($type === 'rental-per-hour') {
			$time = hour_to_seconds(dy_utilities::start_hour());
			if ($time === false) return self::$cache[$key] = false;

			// Count elapsed hours, even when the local day has a daylight saving change.
			$start = $start->setTime(
				intdiv($time, HOUR_IN_SECONDS),
				intdiv($time % HOUR_IN_SECONDS, MINUTE_IN_SECONDS)
			);
			$end = $start->getTimestamp() + $duration * HOUR_IN_SECONDS;
			return self::$cache[$key] = $end <= $expiry->modify('tomorrow midnight')->getTimestamp();
		}

		$last = max(0, $duration - 1);
		return self::$cache[$key] = $start->modify("+$last days") <= $expiry;
	}

	public static function validate_category_location(): bool
	{
		$cache_key = 'dy_validate_category_location';

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		$location = false;
		$category = false;
		$sort_by = false;
		$search = !empty(secure_get('keywords', ''));

		if (get_has('location')) {
			$package_location = secure_get('location');

			if (!empty($package_location)) {
				$location = get_term_by(
					'slug',
					$package_location,
					'package_location'
				);
			}
		}

		if (get_has('category')) {
			$package_category = secure_get('category');

			if (!empty($package_category)) {
				$category = get_term_by(
					'slug',
					$package_category,
					'package_category'
				);
			}
		}

		if (get_has('sort')) {
			$sort_by_arr = dy_utilities::sort_by_arr();
			$sort_by_value = secure_get('sort');

			if (
				!empty($sort_by_value)
				&& $sort_by_value !== 'any'
				&& in_array($sort_by_value, $sort_by_arr, true)
			) {
				$sort_by = true;
			}
		}

		$output = !empty($location)
			|| !empty($category)
			|| $sort_by
			|| $search;

		self::$cache[$cache_key] = $output;

		return $output;
	}
	
	public static function deposit_enabled(): bool
	{
		return package_field('package_auto_booking')
			&& package_field('package_payment') == 1
			&& package_field('package_deposit') > 0;
	}

	public static function has_deposit(): bool
	{
		if (is_booking_page() || Dynamicpackages_Submit::is_submission()) {
			return Dynamicpackages_Pricing::current()->deposit_percent > 0;
		}
		return self::deposit_enabled() && dy_utilities::total() > 0;
	}
	
	public static function is_child($the_id = null)
	{
		$output = false;

		if($the_id)
		{
			$post = get_post($the_id);
		}
		else
		{
			global $post;
		}

		if($post instanceof WP_Post)
		{
			if(property_exists($post, 'ID') && self::validate_the_id($post->ID))
			{
				$cache_key = $post->ID.'_is_child';

				if (array_key_exists($cache_key, self::$cache)) {
					return self::$cache[$cache_key];
				}

				if($post->post_parent > 0)
				{
					$output = true;				
				}

				//store output in $cache
				self::$cache[$cache_key] = $output;
			}
		}
		
		return $output;
	}

	public static function has_children($the_id = 0): bool
	{
		$output = false;

		if($the_id)
		{
			$post = get_post($the_id);
		}
		else
		{
			global $post;
		}

		if($post instanceof WP_Post)
		{
			if(property_exists($post, 'ID') && self::validate_the_id($post->ID))
			{
				$cache_key = 'dy_has_children_' . $post->ID;

				if(array_key_exists($cache_key, self::$cache)) {
					return self::$cache[$cache_key];
				}

				$children = get_posts([
					'post_type'      => 'packages',
					'post_parent'    => $post->ID,
					'posts_per_page' => 1,
					'fields'         => 'ids',
				]);

				$output = !empty($children);
				self::$cache[$cache_key] = $output;
			}
		}

		return $output;
	}

	public static function is_parent_with_no_child($the_id = null)
	{
		$output = false;

		if(!$the_id) {
			$the_id = get_dy_id();
		}
		
		$cache_key = 'dy_is_parent_with_no_child_' . $the_id;
		
        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		if(!self::validate_the_id($the_id)) {
			return self::$cache[$cache_key] = false;
		}
		
		if(!self::has_children($the_id) && !self::is_child($the_id))
		{
			$output = true;
		}        
		
		return self::$cache[$cache_key] = $output;
	}
	
	public static function is_valid_schema($the_id = 0)
	{
		$output = false;
		$cache_key = 'dy_is_valid_schema_' . $the_id;
		
        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		if(!self::validate_the_id($the_id)) {
			return self::$cache[$cache_key] = false;
		}

		if(get_comments_number() > 0)
		{
			if(is_singular('packages'))
			{
				if(dy_utilities::starting_at() > 0)
				{
					$output = true;
				}
			}
			else
			{
				if(dy_utilities::starting_at_archive() > 0)
				{
					$output = true;
				}
			}	
		}
		
        //store output in $cache
        self::$cache[$cache_key] = $output;
		
		return $output;
	}

	public static function is_spam($str) {

		$str = html_entity_decode(sanitize_text_field($str));
		$emailRegex = '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/';
		$domainRegex = '/\b(?:https?:\/\/)?(?:www\.)?([A-Za-z0-9.-]+\.[A-Za-z]{2,})\b/';
		$urlRegex = '/\bhttps?:\/\/[^\s]+\b/';

		return (
			preg_match($emailRegex, $str) ||
			preg_match($domainRegex, $str) ||
			preg_match($urlRegex, $str)
		);
	}

}




?>
