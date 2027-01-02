<?php

if (!defined('WPINC')) exit;

final class Dynamicpackages_Payment_Link
{
	private const MODES = ['availability', 'payment', 'both'];
	private static array $verified = [];

	public static function create(string $mode): string
	{
		$package_id = get_queried_object_id();
		if (!in_array($mode, self::MODES, true) || !is_booking_page()
			|| !dy_validators::can_edit_package($package_id)
			|| !dy_validators::validate_booking_page_request()) {
			return '';
		}

		$details = self::checkout_details();
		$expires = time() + DAY_IN_SECONDS;

		return self::url($package_id, $details, [
			'dy_force' => $mode,
			'dy_expires' => $expires,
			'dy_signature' => self::signature($package_id, $details, $mode, $expires),
		]);
	}

	private static function request_details(): array
	{
		$details = dy_tx::get_sanitized_request_payload()['booking_details'];
		// The editor's date picker setting is independent of the guest's signed mode.
		unset($details['force_availability']);
		return $details;
	}

	/** Resolve the same hours and coupon that the checkout form will submit. */
	private static function checkout_details(): array
	{
		$details = self::request_details();
		$details['start_hour'] = dy_utilities::start_hour();
		$details['end_hour'] = dy_utilities::end_hour();
		$details['coupon_code'] = dy_validators::validate_coupon() ? dy_utilities::get_active_coupon_params()->code : '';
		return $details;
	}

	public static function has_parameters(): bool
	{
		return Dynamicpackages_Params::present('payment_link', 'dy_force')
			|| Dynamicpackages_Params::present('payment_link', 'dy_signature')
			|| Dynamicpackages_Params::present('payment_link', 'dy_expires');
	}

	public static function mode(?int $package_id): ?string
	{
		return self::verified_parameters($package_id)['dy_force'] ?? null;
	}

	/** Only forward the original authorization after verifying this request. */
	public static function verified_parameters(?int $package_id): array
	{
		if (!$package_id || !did_action('wp') || $package_id !== get_queried_object_id()
			|| !self::has_parameters() || request_has('force_availability') || Dynamicpackages_Params::present('payment_link', 'enable_payment')) {
			return [];
		}

		$key = get_current_blog_id() . '_' . $package_id;
		return self::$verified[$key] ??= self::verify($package_id);
	}

	private static function verify(int $package_id): array
	{
		$state = Dynamicpackages_Resolver::current();
		if ($state === Dynamicpackages_Resolver::SUBMISSION) {
			if (Dynamicpackages_Params::get('transaction_details', 'dy_id') !== $package_id || Dynamicpackages_Params::get('transaction_details', 'dy_request') === 'contact') {
				return [];
			}
		} elseif ($state !== Dynamicpackages_Resolver::BOOKING) {
			return [];
		}

		$mode = Dynamicpackages_Params::get('payment_link', 'dy_force');
		$expires = Dynamicpackages_Params::get('payment_link', 'dy_expires');
		$signature = Dynamicpackages_Params::get('payment_link', 'dy_signature');
		$now = time();
		if (!in_array($mode, self::MODES, true) || $expires <= $now || $expires > $now + DAY_IN_SECONDS) {
			return [];
		}

		$details = self::request_details();
		if (!hash_equals(self::signature($package_id, $details, $mode, $expires), $signature)) {
			return [];
		}

		// A valid link can outlive its coupon or a scheduled departure. Check on GET and POST.
		if ($details !== self::checkout_details()) {
			dy_errors::add(__('The schedule or coupon for this booking has changed. Please request a new booking link.', 'dynamicpackages'), 409);
			return [];
		}

		return ['dy_force' => $mode, 'dy_expires' => $expires, 'dy_signature' => $signature];
	}

	public static function retry_url(int $package_id): string
	{
		$params = self::verified_parameters($package_id);
		if (self::has_parameters() && !$params) return '';

		return self::url($package_id, self::request_details(), $params);
	}

	private static function url(int $package_id, array $details, array $params): string
	{
		$permalink = get_permalink($package_id);
		if (!$permalink) return '';

		// Omit empty defaults but keep route and transport type "0".
		$args = array_filter($details, static fn(int|string $value): bool => $value !== '' && $value !== 0);
		return add_query_arg(array_map('rawurlencode', $args + $params), $permalink);
	}

	private static function signature(int $package_id, array $details, string $mode, int $expires): string
	{
		$key = hash_hmac('sha256', 'dynamicpackages-forced-booking-v1', wp_salt('auth'), true);
		$data = json_encode([get_current_blog_id(), $package_id, $mode, $expires, $details], JSON_THROW_ON_ERROR);
		return hash_hmac('sha256', $data, $key);
	}
}
