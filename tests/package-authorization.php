<?php

require_once __DIR__ . '/booking-bootstrap.php';

class dy_utilities
{
	public static function webhook(string $option, array $payload): bool
	{
		$GLOBALS['webhook'] = $payload;
		return true;
	}
	public static function all_dy_request_types(): array { return ['test', 'yappy_v2', 'estimate_request', 'contact']; }
	public static function start_date(): int|false { return strtotime(dy_tx::request_value('start_date')); }
	public static function end_date(): int|false { return strtotime(dy_tx::request_value('end_date')); }
	public static function min_range(int $id): int { return strtotime('2030-01-01 +' . package_field('package_booking_from', $id) . ' days'); }
	public static function max_range(int $id): int { return strtotime('2030-01-01 +' . package_field('package_booking_to', $id) . ' days'); }
	public static function start_hour(): string { return Dynamicpackages_Schedule::resolve('start_hour', dy_tx::request_value('start_hour')); }
	public static function end_hour(): string { return Dynamicpackages_Schedule::resolve('end_hour', dy_tx::request_value('end_hour')); }
	public static function normalize_coupon_code(string $code): ?string { return $code === '' ? null : strtolower($code); }
	public static function get_option_hot_chart(string $name): array { return []; }
	public static function get_package_hot_chart(string $name): array
	{
		return match ($name) {
			'package_coupons' => ['coupons' => [['special rate', 10]]],
			'package_enabled_dates' => ['enabled_dates' => [['2030-01-13', '2030-01-14']]],
			default => [],
		};
	}
	public static function get_active_coupon_params(): object
	{
		return (object) ['code' => 'special rate', 'discount' => $GLOBALS['discount'] ?? 10, 'expiration' => $GLOBALS['coupon_expiration'] ?? '', 'min_duration' => 0,
			'max_duration' => 0, 'bookings_after_expires' => false];
	}
	public static function get_min_nights(): int { return 1; }
	public static function get_date_range(string $from, string $to, bool $inclusive): array { return [$from]; }
	public static function get_price_regular(?string $regular = null, ?string $type = null): float
	{
		$amount = self::total($regular);
		$guests = (int) dy_tx::request_value('pax_regular') + (int) dy_tx::request_value('pax_discount');
		return $type === 'total' ? $amount : $amount / max(1, $guests);
	}
	public static function get_price_discount(?string $regular = null, ?string $type = null): float
	{
		return self::get_price_regular($regular, $type);
	}
	public static function round_amount(float $amount): float { return round($amount, 2); }
	public static function get_deposit(): int { return (int) package_field('package_deposit'); }
	public static function payment_type(): string { return 'deposit'; }
	public static function show_duration(): string { return '1'; }
	public static function total(?string $regular = null): float
	{
		return $regular === 'regular' ? ($GLOBALS['regular'] ?? $GLOBALS['total']) : $GLOBALS['total'];
	}
	public static function pax_num(): int { return 2; }
	public static function get_price_chart(): array { return []; }
	public static function starting_at(): string { return '100'; }
	public static function get_package_type(?int $id = null): string { return 'one-day'; }
}

function package_form(): string
{
	(new ReflectionProperty(Dynamicpackages_Forms::class, 'cache'))->setValue(null, []);
	$forms = (new ReflectionClass(Dynamicpackages_Forms::class))->newInstanceWithoutConstructor();
	ob_start();
	$forms->check_prices_form();
	return (string) ob_get_clean();
}

function validate_checkout(array $fields): bool
{
	start_request('POST', $fields + ['dy_request' => 'estimate_request', 'start_date' => '2030-01-04', 'duration' => '1', 'pax_num' => 2]);
	return dy_validators::validate_booking_details() && dy_validators::validate_booking_calendar();
}

function tracking_scripts(array $fields): string
{
	start_request('GET', $fields);
	$GLOBALS['scripts'] = [];
	$page = new Dynamicpackages_Booking_Page('test');
	$core = new Dynamic_Core_Public('test');
	$page->validate_request();
	$core->enqueue_scripts();
	ob_start();
	$core->gtag_tracking_script();
	$core->facebook_pixel_tracking_script();
	return trim((string) ob_get_clean());
}

function yappy_retry(): string
{
	return Dynamicpackages_Payment_Link::retry_url(get_dy_id());
}

$total = 100;
$resolver->resolve();
check(!defined('DONOTCACHEPAGE'), 'A public package page should be cacheable');
check(controls($gateway) === '', 'A guest saw editor controls');
check(package_field('package_auto_booking') === '0', 'Payment enabled without a link');
$logged_in = true;
$editable_id = 7;
check(controls($gateway) === '', 'Parent access granted child controls');
$editable_id = 42;
check(str_contains(controls($gateway), 'dy_force_availability_link'), 'Editor missing force button');
check(!str_contains(controls($gateway), 'dy_copy_link'), 'Copy button outside checkout');
check(!str_contains(package_form(), 'name="force_availability"'), 'Editor override activated by default');
$input = ['force_availability' => 'true'];
dy_tx::$cache = [];
check(str_contains(package_form(), 'name="force_availability"'), 'Editor override missing from calendar');
$logged_in = false;
check(!str_contains(package_form(), 'name="force_availability"'), 'Guest calendar forwarded an override');

// Package 42 normally takes inquiries. Guests cannot turn on either override themselves.
$ordinary = ['start_date' => '2030-01-04', 'pax_regular' => '2'];
start_request('GET', $ordinary);
$resolver->resolve();
check(DONOTCACHEPAGE === true, 'Checkout should bypass page caching');
check(dy_validators::validate_booking_page_request() && !$gateway->has_gateway(), 'Normal inquiry changed');
check(controls($gateway) === '', 'A guest saw editor controls at checkout');
check(validate_checkout(checkout_fields()), 'Normal inquiry rejected');
check(!validate_checkout(['dy_request' => 'test']) && dy_errors::$status === 403, 'Unsigned payment accepted');
foreach ([
	['enable_payment' => 'true'], ['force_availability' => 'true'],
	['enable_payment' => 'true', 'force_availability' => 'true'], ['dy_force' => 'payment'],
] as $flags) {
	check(!validate_link($ordinary + $flags) && dy_errors::$status === 403, 'Unsigned override accepted on GET');
	check(!validate_checkout($ordinary + $flags) && dy_errors::$status === 403, 'Unsigned override accepted on POST');
	check(package_field('package_auto_booking') === '0' && !dy_validators::is_availability_forced(42),
		'Unsigned flags changed the package');
}

// The editor can copy any mode without first forcing dates.
$logged_in = true;
$editable_id = 7;
start_request('GET', $ordinary);
check(controls($gateway) === '' && Dynamicpackages_Payment_Link::create('both') === '', 'Parent editor signed a child package');
$editable_id = 42;
$total = 0;
check(!str_contains(controls($gateway), 'dy_copy_link'), 'Zero-total payment link');
$total = 100;
check(Dynamicpackages_Payment_Link::create('unknown') === '', 'Unknown mode signed');
$issued = time();
$links = rendered_links($gateway);
$logged_in = false;
$sign = new ReflectionMethod(Dynamicpackages_Payment_Link::class, 'signature');
foreach ($links as $mode => $link) {
	$params = link_params($link);
	$force_dates = $mode !== 'payment';
	$force_payment = $mode !== 'availability';
	check($params['dy_force'] === $mode && preg_match('/^[a-f0-9]{64}$/', $params['dy_signature']), "$mode missing signature");
	check($params['dy_expires'] >= $issued + DAY_IN_SECONDS && $params['dy_expires'] <= time() + DAY_IN_SECONDS,
		"Incorrect expiry for $mode");
	check(!isset($params['enable_payment']) && !isset($params['force_availability']), "$mode included legacy flags");
	check(validate_link(array_reverse($params)), "$mode GET rejected");
	check(Dynamicpackages_Payment_Link::mode(42) === $mode && Dynamicpackages_Payment_Link::mode(7) === null,
		"Incorrect package scope for $mode");
	check($gateway->has_gateway() === $force_payment, "$mode changed the wrong payment setting");
	check(dy_validators::is_availability_forced(42) === $force_dates, "$mode changed the wrong calendar setting");
	check(str_contains(checkout_form(), 'data-availability-forced="' . ($force_dates ? 'true' : 'false') . '"'),
		"Incorrect browser calendar setting for $mode");
	check(controls($gateway) === '' && Dynamicpackages_Payment_Link::create($mode) === '', 'Guest could issue links');
	$form = checkout_fields();
	$original = dy_tx::get_sanitized_request_payload()['booking_details'];
	unset($original['force_availability']);
	check($form['dy_force'] === $mode && !isset($form['force_availability']) && !isset($form['enable_payment']),
		"Incorrect hidden fields for $mode");
	if ($force_payment) $form['dy_request'] = 'yappy_v2';
	check(validate_checkout($form) && dy_validators::is_availability_forced(42) === $force_dates, "$mode POST rejected");
	check((int) package_field('package_auto_booking') === (int) $force_payment, "$mode payment setting changed on POST");
	if ($force_payment) {
		check(yappy_retry() === $link, "$mode retry changed the authorization");
	} else {
		check(!validate_checkout(['dy_request' => 'test'] + $form) && dy_errors::$status === 403,
			'Availability-only link allowed payment on an inquiry package');
	}

	// Availability may change after the guest opens the link.
	$calendar_response = ['body' => '["2030-01-04"]'];
	check(validate_checkout($form) === $force_dates, "$mode handled an API closure incorrectly");
	unset($calendar_response);
	foreach (array_diff(array_keys($links), [$mode]) as $other) {
		check(!validate_link(['dy_force' => $other] + $params) && dy_errors::$status === 403, "$mode changed to $other on GET");
		check(!validate_checkout(['dy_force' => $other] + $form) && dy_errors::$status === 403, "$mode changed to $other on POST");
	}
	foreach (['enable_payment', 'force_availability'] as $flag) {
		check(!validate_link($params + [$flag => 'true']) && !validate_checkout($form + [$flag => 'true']),
			"$mode accepted a legacy $flag flag");
	}
	$expired = ['dy_expires' => time() - 1];
	$expired['dy_signature'] = $sign->invoke(null, 42, $original, $mode, $expired['dy_expires']);
	check(!validate_link($expired + $params) && dy_errors::$status === 403, "Expired $mode GET accepted");
	check(!validate_checkout($expired + $form) && dy_errors::$status === 403, "Expired $mode POST accepted");
	check(yappy_retry() === '', "Retry renewed $mode");
	check(tracking_scripts($expired + $params) === '', "Expired $mode link emitted tracking scripts");
	check(tracking_scripts($params) === '', "$mode emitted tracking scripts");
}

// Package 43 already accepts payments. An availability override must leave them enabled.
$post->ID = $editable_id = 43;
$post->post_parent = 0;
check(validate_link($ordinary) && $gateway->has_gateway(), 'Ordinary payment disabled');
check(validate_checkout(['dy_request' => 'yappy_v2'] + checkout_fields()), 'Ordinary payment rejected');
$retry = link_params(yappy_retry());
check(!array_intersect(['enable_payment', 'force_availability', 'dy_force', 'dy_expires', 'dy_signature'], array_keys($retry))
	&& validate_link($retry) && $gateway->has_gateway(), 'Ordinary retry introduced an override');
$logged_in = true;
start_request('GET', $ordinary);
$available = Dynamicpackages_Payment_Link::create('availability');
$logged_in = false;
check(validate_link(link_params($available)) && $gateway->has_gateway(), 'Availability override disabled existing payments');
check(validate_checkout(['dy_request' => 'yappy_v2'] + checkout_fields()) && yappy_retry() === $available,
	'Availability override changed the Yappy retry');
$post->ID = $editable_id = 42;
$post->post_parent = 7;

// An editor can still select a date before the guest booking window.
$booking = [
	'start_date' => '2030-01-01', 'end_date' => '2030-01-03', 'pax_regular' => '2',
	'pax_discount' => '1', 'pax_free' => '1', 'additional_time' => '2',
	'route' => '0', 'transport_type' => '1', 'coupon_code' => 'SPECIAL RATE',
];
check(!validate_link($booking), 'Normal link bypassed guest availability');
$logged_in = true;
start_request('GET', $booking + ['force_availability' => 'true', 'email' => 'private@example.org']);
check(str_contains(controls($gateway), 'minimal_warning'), 'Editor override warning missing');
check(str_contains(checkout_form(), 'name="force_availability"'), 'Editor override missing from checkout');
check(package_field('package_booking_from') === '0' && package_field('package_booking_to') === '365', 'Missing child override');
check(package_field('package_day_mon') === '' && package_field('package_disabled_dates_api') === '', 'Missing availability override');
$early = rendered_links($gateway);
$editor_form = checkout_fields();
check(validate_checkout($editor_form), 'Editor override rejected');
$editable_id = 7;
check(!validate_checkout($editor_form) && dy_errors::$status === 403, 'Wrong package override accepted');
$editable_id = 42;
$logged_in = false;
check(!validate_checkout($editor_form) && dy_errors::$status === 403, 'Logged-out override accepted');
check(!validate_link(link_params($early['payment'])), 'Payment-only link bypassed the booking window');
check(validate_link(link_params($early['availability'])) && validate_checkout(checkout_fields()),
	'Availability-only link could not request an early date');
$url = $early['both'];
$signed = link_params($url);
check(str_starts_with($url, get_permalink()) && !isset($signed['email']), 'Link included unrelated request data');
check($signed['start_hour'] === '08:00 AM' && $signed['coupon_code'] === 'special rate', 'Checkout values were not resolved');
check(validate_link($signed) && $gateway->has_gateway(), 'Combined link could not open early checkout');
$fields = ['dy_request' => 'yappy_v2', 'email' => 'guest@example.org', 'url' => 'https://example.org/other/'] + checkout_fields();
check(validate_checkout($fields) && dy_validators::is_availability_forced(42), 'Signed form did not survive POST');
check(yappy_retry() === $url, 'Yappy changed the signed URL or extended the authorization');
check(validate_link(link_params(yappy_retry())), 'Guest could not open the Yappy retry');

foreach (array_keys($signed) as $key) {
	$changed = match ($key) {
		'dy_expires' => (string) ($signed[$key] - 30),
		'start_date' => '2030-01-05',
		default => $signed[$key] . '1',
	};
	check(!validate_link([$key => $changed] + $signed) && dy_errors::$status === 403, "Modified GET $key accepted");
	check(!validate_checkout([$key => $changed] + $fields) && dy_errors::$status === 403, "Modified POST $key accepted");
}
foreach (['dy_expires', 'dy_signature', 'dy_force'] as $key) {
	check(!validate_link(array_diff_key($signed, [$key => true])), "GET without $key accepted");
	check(!validate_checkout(array_diff_key($fields, [$key => true])), "POST without $key accepted");
}
check(!validate_checkout(['dy_id' => '7'] + $fields), 'POST for a different package accepted');
check(!validate_checkout(['dy_request' => 'contact'] + $fields), 'Authorization used for contact form');
check(!validate_link(['dy_signature' => $signed['dy_signature']]) && dy_errors::$status === 403, 'Incomplete signed URL ignored');
$unsigned = ['dy_request' => 'estimate_request'] + array_diff_key($fields, array_flip(['dy_signature', 'dy_expires', 'dy_force']));
check(!validate_checkout($unsigned), 'Removing the override bypassed the booking window');
check(!validate_checkout(['start_date' => '2030-01-07', 'end_date' => ''] + $unsigned), 'Closed weekday accepted');
check(!validate_checkout(['start_date' => '2030-01-04', 'end_date' => '2030-01-05'] + $unsigned), 'API-blocked return date accepted');
check(!validate_checkout(['start_date' => '2030-01-06', 'end_date' => ''] + $unsigned), 'Closed Sunday accepted');
check(!validate_checkout(['start_date' => '2030-01-04', 'end_date' => '2030-01-06'] + $unsigned), 'Closed Sunday return accepted');
check(validate_checkout(['start_date' => '2030-01-13', 'end_date' => ''] + $unsigned), 'Reopened Sunday rejected');
check(validate_checkout(['start_date' => '2030-01-14', 'end_date' => ''] + $unsigned), 'Reopened date rejected');
$post->ID = 7;
check(!validate_link($signed) && !validate_checkout(['dy_id' => '7'] + $fields), 'Link worked on another package');
$post->ID = 42;
$site_id = 2;
check(!validate_link($signed) && !validate_checkout($fields), 'Link worked on another site');
$site_id = 1;

// Simulate a retry near the deadline, then a correctly signed but expired link.
start_request('GET', $signed);
$details = dy_tx::get_sanitized_request_payload()['booking_details'];
unset($details['force_availability']);
$near_expiry = ['dy_expires' => time() + 60];
$near_expiry['dy_signature'] = $sign->invoke(null, 42, $details, 'both', $near_expiry['dy_expires']);
check(validate_checkout($near_expiry + $fields), 'Unexpired POST rejected');
check((int) link_params(yappy_retry())['dy_expires'] === $near_expiry['dy_expires'], 'Retry restarted the 24-hour clock');
$too_long = ['dy_expires' => time() + DAY_IN_SECONDS + 60];
$too_long['dy_signature'] = $sign->invoke(null, 42, $details, 'both', $too_long['dy_expires']);
check(!validate_link($too_long + $signed) && !validate_checkout($too_long + $fields), 'Link valid for over 24 hours');

// Default optional fields stay absent from the URL and round-trip as empty values.
$logged_in = true;
start_request('GET', ['start_date' => '2030-01-01', 'pax_regular' => '2', 'force_availability' => 'true']);
$simple = link_params(Dynamicpackages_Payment_Link::create('both'));
$logged_in = false;
check(!isset($simple['additional_time']) && !isset($simple['coupon_code']), 'Empty fields included in signed URL');
check(validate_link($simple), 'Simple guest link rejected');
check(validate_checkout(['dy_request' => 'test'] + checkout_fields()), 'Simple guest POST rejected');

// The private URL must never reach the shared page-view scripts, even on an error page.
check(tracking_scripts($signed) === '', 'Signed checkout emitted tracking scripts');
check(!isset($scripts['sentry-lazy-load']), 'Signed checkout enabled error tracking');
check(!str_contains($scripts['dy-core-utilities'], 'google_analytics_id'), 'Signed checkout enabled analytics events');
check(tracking_scripts(['dy_signature' => 'incomplete']) === '', 'Invalid link emitted tracking scripts');
$tracking = tracking_scripts($ordinary);
check(str_contains($tracking, 'G-TEST') && str_contains($tracking, 'AW-123') && str_contains($tracking, 'fbq('),
	'Normal payment link lost tracking');
check(isset($scripts['sentry-lazy-load']) && str_contains($scripts['dy-core-utilities'], 'G-TEST'),
	'Normal payment link lost tracking configuration');

// A valid signature can outlive a coupon or a fixed departure/return time.
$coupon_expiration = '2030-01-01';
check(!validate_link($signed) && dy_errors::$status === 409, 'Expired coupon reached the checkout form');
check(!validate_checkout($fields) && dy_errors::$status === 409, 'Coupon expired after opening checkout');
check(yappy_retry() === '', 'Retry offered a stale coupon');
check(validate_link($simple), 'Coupon expiry affected a link without a coupon');
unset($coupon_expiration);
foreach (['start_hour', 'end_hour'] as $hour) {
	// Simulate a link issued when the configured time was different.
	$old = [$hour => '09:00 AM'];
	$old['dy_signature'] = $sign->invoke(null, 42, array_replace($details, $old), 'both', (int) $signed['dy_expires']);
	check(!validate_link($old + $signed) && dy_errors::$status === 409, "Changed $hour reached checkout");
	check(!validate_checkout($old + $fields) && dy_errors::$status === 409, "Changed $hour accepted on POST");
	check(yappy_retry() === '', "Retry offered a stale $hour");
}
check(validate_link($signed) && validate_checkout($fields), 'Unchanged booking rejected');

// A failed calendar lookup must not be mistaken for an empty list of disabled dates.
$api = new Dynamicpackages_WP_JSON();
foreach ([
	['body' => '[{"message":"temporarily unavailable"}]'],
	['body' => '["2030-01-05", []]'],
	['body' => '[null]'],
	['body' => '["not a date"]'],
	['body' => '["2030-02-30"]'],
	['body' => '["2030-01-05\u0000"]'],
	['body' => '{"error":"busy"}'],
	['body' => 'invalid JSON'],
	['body' => []],
	['body' => null],
	[],
	['status' => 503, 'body' => '[]'],
] as $calendar_response) {
	start_request('GET', []);
	check($api->disabled_dates_endpoint(['dy_id' => 42])->status === 503, 'Calendar failure returned a successful REST response');
	check(!validate_checkout($ordinary) && dy_errors::$status === 503, 'Calendar failure did not block ordinary checkout');
	check(validate_checkout($fields), 'Calendar failure blocked an authorized checkout');
}
$calendar_response = ['body' => '[]'];
start_request('GET', []);
check($api->disabled_dates_endpoint(['dy_id' => 42])->status === 200, 'Empty calendar failed REST lookup');
check(validate_checkout($ordinary), 'Empty calendar rejected');
$calendar_response = ['body' => '["2030-01-13"]'];
check(!validate_checkout(['start_date' => '2030-01-13'] + $ordinary) && dy_errors::$status === 400,
	'Reopened Sunday took precedence over an explicit API closure');
$calendar_response = ['body' => '["2030-01-04 00:00:00"]'];
check(!validate_checkout($ordinary) && dy_errors::$status === 400, 'A valid date with time should block only that date');
check(validate_checkout(['start_date' => '2030-01-05'] + $ordinary), 'A valid date with time blocked an unrelated date');
unset($calendar_response);

// Both packages have a 25% deposit configured. Only 43 takes payments by default.
$overrides = [
	'' => [false, false],
	'availability' => [true, false],
	'payment' => [false, true],
	'both' => [true, true],
];
$scenarios = [
	// Regular price, discounted price, discount %, savings, deposit, balance.
	'ordinary' => [180.0, 180.0, 0.0, 0.0, 45.0, 135.0],
	'half-cent deposit' => [100.02, 100.02, 0.0, 0.0, 25.01, 75.01],
	'new price' => [300.0, 270.0, 10.0, 30.0, 67.50, 202.50],
	'new discount' => [200.0, 160.0, 20.0, 40.0, 40.0, 120.0],
];
foreach ([42, 43] as $id) {
	$post->ID = $editable_id = $id;
	$post->post_parent = $id === 42 ? 7 : 0;
	foreach ($scenarios as $scenario => [$price, $amount, $percent, $savings, $due, $balance]) {
		// Both coupon scenarios open with a $200 price and 10% off.
		$booking = $percent ? $ordinary + ['coupon_code' => 'special rate'] : $ordinary;
		$initial = $percent ? [200.0, 180.0, 10.0] : [$price, $amount, 0.0];
		[$regular, $total, $discount] = $initial;
		$logged_in = true;
		start_request('GET', $booking);
		$links = rendered_links($gateway);
		$logged_in = false;
		foreach ($overrides as $mode => [$dates, $payment]) {
			$case = "Package $id $scenario " . ($mode ?: 'normal guest');
			[$regular, $total, $discount] = $initial;
			check(validate_link($mode === '' ? $booking : link_params($links[$mode])), "$case checkout rejected");
			$form = checkout_fields();
			$deposit = $id === 43 || $payment;
			$checkout = [
				'amount' => $total, 'regular_amount' => $regular,
				'deposit' => $deposit ? 25.0 : 0.0, 'payment_type' => $deposit ? 'deposit' : 'full',
				'total' => $deposit ? ($percent ? 45.0 : $due) : $total,
				'outstanding' => $deposit ? ($percent ? 135.0 : $balance) : 0.0,
				'coupon_discount' => $discount, 'coupon_discount_amount' => $percent ? 20.0 : 0.0,
			];
			foreach ($checkout as $key => $value) {
				check($form[$key] === (string) $value, "$case incorrect checkout $key");
			}

			// Submit stale coupon fields, or bogus discounts when no coupon is present.
			[$regular, $total, $discount] = [$price, $amount, $percent];
			if ($deposit && $percent) {
				check(!validate_checkout(['dy_request' => 'yappy_v2'] + $form) && dy_errors::$status === 409,
					"$case paid checkout did not require a fresh quote");
				check(validate_link($mode === '' ? $booking : link_params($links[$mode])), "$case refreshed checkout rejected");
				$form = checkout_fields();
			}
			if (!$percent) $form['coupon_discount'] = $form['coupon_discount_amount'] = '999';
			check_booking_report($case, $form, $deposit, [
				'start_date' => $ordinary['start_date'], 'pax_regular' => 2,
				'dy_force' => $mode, 'force_availability' => $dates, 'enable_payment' => $payment,
				'coupon_code' => $booking['coupon_code'] ?? '',
				'coupon_discount' => $percent, 'coupon_discount_amount' => $savings,
				'regular_amount' => $price, 'amount' => $amount,
				'total' => $deposit ? $due : $amount, 'outstanding' => $deposit ? $balance : 0.0,
				'deposit' => $deposit ? 25.0 : 0.0, 'payment_type' => $deposit ? 'deposit' : 'full',
			]);
		}
	}
}

echo "Package authorization checks passed.\n";
