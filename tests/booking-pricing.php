<?php

require_once __DIR__ . '/booking-bootstrap.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-utilities.php';
require_once __DIR__ . '/../admin/class-dynamicpackages-add-ons.php';
require_once __DIR__ . '/../gateways/matrix/cuanto/cuanto.php';
require_once __DIR__ . '/../gateways/matrix/paypal/paypal_me.php';
require_once __DIR__ . '/../gateways/matrix/yappy/yappy_direct.php';
require_once __DIR__ . '/../gateways/matrix/crypto/stable-coins.php';
require_once __DIR__ . '/../gateways/matrix/paguelo_facil/paguelo_facil_on.php';
require_once __DIR__ . '/../gateways/matrix/yappy/yappy_v2.php';
require_once __DIR__ . '/../gateways/matrix/estimate/estimate.php';

function _n(string $one, string $many, int $count): string { return $count === 1 ? $one : $many; }
function get_bloginfo(string $name): string { return 'Test'; }
function wp_parse_url(string $url, int $component): string { return parse_url($url, $component); }
function wp_is_mobile(): bool { return false; }
function the_permalink(): void { echo get_permalink(); }
function get_the_terms(int $id, string $name): array { return $GLOBALS['test_terms'][$name] ?? []; }
function get_term_meta(int $id, string $key, bool $single): string
{
	return $key === 'tax_add_ons_type' ? (string) $id : wp_json_encode(['tax_add_ons_c' => [[10]]]);
}

function checkout_page(): string
{
	ob_start();
	require __DIR__ . '/../gateways/partials/checkout-page.php';
	return (string) ob_get_clean();
}

$options = ['cuanto' => 'merchant', 'paypal_me' => 'merchant', 'yappy_direct' => '60000000',
	'usdt_eth' => 'test', 'usdc_eth' => 'test', 'paguelo_facil_on' => 'merchant', 'paguelo_facil_on_min' => '1',
	'yappy_v2_enabled' => '1', 'yappy_v2_merchant_id' => 'test', 'yappy_v2_secret' => base64_encode('test.key'), 'yappy_v2_min' => '1'];
$gateway->estimate = new estimate_request('test');
$gateway->estimate->init();
$cuanto = new cuanto('test');
$channels = [
	'cuanto' => $cuanto, 'paypal_me' => new paypal_me('test'), 'yappy_direct' => new yappy_direct('test'),
	'usdt' => new stable_coins('test', 'usdt'), 'usdc' => new stable_coins('test', 'usdc'),
	'paguelo_facil_on' => new paguelo_facil_on('test'), 'yappy_v2' => new yappy_v2('test', 'test'),
];
// Bypass installation in the CLI fixture. Only validate the submission, never process a payment.
(new ReflectionProperty(Dy_Yappy_V2_Store::class, 'installed'))->setValue(null, true);

function check_gateway_choices(string $case, float $due, float $maximum): void
{
	global $channels, $gateway, $options;
	$choices = [];
	foreach ($channels as $id => $channel) {
		$options[$id . '_max'] = (string) $maximum;
		$channel->init();
		(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
		check($channel->show() === ($due >= 1 && $due <= $maximum), "$case incorrect $id visibility");
		$choices = $channel->add_gateway($choices);
	}
	$choices = $gateway->estimate->add_gateway($choices);
	add_filter('dy_list_gateways', static fn(): array => $choices);
	$html = $gateway->gateway_buttons();
	foreach (array_keys($channels) as $id) {
		if ($due > $maximum) {
			check(!isset($choices[$id]), "$case offered $id above maximum");
			continue;
		}
		check(preg_match('/<button [^>]*data-id="' . $id . '"[^>]*>/', $html, $matches) === 1,
			"$case missing $id option for add-ons");
		check(str_contains($matches[0], 'data-min="1"') && str_contains($matches[0], 'data-max="' . $maximum . '"'),
			"$case missing $id limits");
		check(str_contains($matches[0], 'disabled') === ($due < 1), "$case incorrect initial $id state");
	}
	if (isset($choices['cuanto']) && dy_validators::validate_coupon()) {
		$choices['cuanto']['gateway_coupon'] = 'special rate';
		$restricted = $gateway->list_gateways($choices);
		add_filter('dy_list_gateways', static fn(): array => $restricted);
		check(array_keys($restricted) === ['cuanto', 'estimate_request']
			&& str_contains($gateway->gateway_buttons(), 'data-fallback="1" hidden disabled'),
			"$case incorrect gateway coupon fallback");
	}
}

function check_gateway_submission(string $case, array $form, float $payment, bool $allowed): void
{
	global $channels;
	foreach ($channels as $id => $channel) {
		$input = ['dy_request' => $id, 'dy_network' => 'eth', 'phone' => '60000000', 'country_calling_code' => '507'];
		if ($channel instanceof paguelo_facil_on) {
			$input += ['CCNum' => $channel->dummy_cc, 'CVV2' => '000', 'ExpMonth' => '12',
				'ExpYear' => date('Y') + 1, 'country' => 'PA', 'city' => 'Test', 'address' => 'Test'];
		}
		start_request('POST', $input + $form);
		(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
		check(dy_validators::validate_booking_details(), "$case invalid $id booking");
		check($channel->show() === $allowed, "$case incorrect $id limits on submission");
		check(dy_utilities::payment_amount() === $payment, "$case incorrect $id payment");
		$context = (object) ['accepted' => false];
		$channel->prepare_submission($context);
		check($context->accepted === $allowed, "$case incorrect $id acceptance");
		if ($channel instanceof paguelo_facil_on) {
			check($channel->build_request()['CMTN'] === $payment, "$case incorrect card amount");
			continue;
		}
		if ($channel instanceof yappy_v2) {
			$format = new ReflectionMethod($channel, 'amount_string');
			check($format->invoke($channel, $payment) === number_format($payment, 2, '.', ''), "$case incorrect Yappy amount");
			continue;
		}
		if ($allowed) {
			$message = $channel->message();
			check(str_contains($message, wrap_money_full($payment)), "$case incorrect $id message");
			check(str_contains($channel->subject(), wrap_money_full($payment)), "$case incorrect $id payment subject");
			if ($id === 'paypal_me') {
				check(str_contains($message, '/merchant/' . number_format($payment, 2, '.', '') . '"'), "$case incorrect PayPal link");
			}
		}
	}
}

$post->post_parent = 0;
$start = date('Y-m-d', strtotime('+10 days'));
foreach ([
	// Guests, price per guest, deposit %, coupon %, booking amount, due now, balance (before extras).
	'below minimum' => [1, 3.97, 25, 0, 3.97, 0.99, 2.98],
	'coupon below minimum' => [1, 1.98, 0, 50, 0.99, 0.99, 0.00],
	'exact minimum' => [1, 4.00, 25, 0, 4.00, 1.00, 3.00],
	'rounded minimum' => [1, 4.01, 25, 0, 4.01, 1.00, 3.01],
	'above minimum' => [1, 4.02, 25, 0, 4.02, 1.01, 3.01],
	'maximum with extra' => [1, 80, 25, 0, 80.00, 20.00, 60.00],
	'extra exceeds maximum' => [1, 100, 25, 0, 100.00, 25.00, 75.00],
	'fractional add-on' => [1, 50, 0, 50, 25.00, 25.00, 0.00],
	'large deposit' => [1, 750000.82, 75, 0, 750000.82, 562500.62, 187500.20],
	'full payment' => [1, 11.95, 0, 10, 10.76, 10.76, 0.00],
	'full deposit' => [1, 11.95, 100, 10, 10.76, 10.76, 0.00],
	'full deposit with coupon' => [1, 10.45, 100, 10, 9.41, 9.41, 0.00],
	'half-cent coupon' => [1, 50.01, 25, 50, 25.01, 6.25, 18.76],
	'half-cent full deposit' => [1, 50.01, 100, 50, 25.01, 25.01, 0.00],
	'group coupon' => [3, 10.05, 25, 10, 27.14, 6.79, 20.35],
	'large group half cent' => [5, 91743.75, 25, 30, 321103.13, 80275.78, 240827.35],
	'precise percentage' => [1, 2000, 12.345, 0, 2000.00, 246.90, 1753.10],
	'half-cent deposit' => [2, 50.01, 25, 0, 100.02, 25.01, 75.01],
	'round up' => [2, 50.03, 25, 0, 100.06, 25.02, 75.04],
	'fractional percentage' => [2, 7.50, 33.3, 0, 15.00, 5.00, 10.00],
	'Cuanto cents' => [2, 64.09, 25, 0, 128.18, 32.05, 96.13],
	'coupon' => [2, 150, 25, 10, 270.00, 67.50, 202.50],
] as $name => [$pax, $price, $rate, $discount, $amount, $due, $balance]) {
	$add_ons = [['id' => 7, 'price' => $name === 'fractional add-on' ? 7.145 : 10]];
	$maximum = $name === 'large deposit' ? 1000000.0 : 30.0;
	foreach (['', 'availability', 'payment', 'both'] as $mode) {
		$case = $name . ' ' . ($mode ?: 'guest');
		$force_payment = in_array($mode, ['payment', 'both'], true);
		// Use distinct IDs for cached package settings. Payment links enable an inquiry-only package.
		$editable_id = ++$post->ID;
		$packages[$post->ID] = [
			'package_type' => '0', 'package_duration' => '1', 'package_length_unit' => '2',
			'package_day_mon' => '', 'package_day_sun' => '', 'package_disabled_dates_api' => '',
			'package_auto_booking' => $force_payment ? '0' : '1',
			'package_payment' => $rate ? '1' : '0', 'package_deposit' => (string) $rate,
			'package_price_chart' => wp_json_encode(['price_chart' => array_fill(0, $pax, [$price])]),
			'package_coupons' => wp_json_encode(['coupons' => [['special rate', $discount]]]),
		];
		$booking = ['start_date' => $start, 'pax_regular' => (string) $pax];
		if ($discount) $booking['coupon_code'] = 'special rate';
		if ($mode !== '') {
			$logged_in = true;
			start_request('GET', $booking);
			$booking = link_params(rendered_links($gateway)[$mode]);
			$logged_in = false;
		}
		check(validate_link($booking), "$case checkout rejected");
		check(str_contains(checkout_page(), 'id="dynamic_table"'), "$case missing prices and add-ons");
		$form = checkout_fields();
		$regular = round($pax * $price, 2);
		$savings = round($regular - $amount, 2);
		foreach (['amount' => $amount, 'total' => $due, 'outstanding' => $balance,
			'deposit' => $rate, 'coupon_discount_amount' => $savings] as $key => $value) {
			check($form[$key] === (string) $value, "$case incorrect checkout $key, got $form[$key]");
		}
		check_gateway_choices($case, $due, $maximum);

		foreach ([0, $name === 'fractional add-on' ? 7.15 : 10 * $pax] as $extra) {
			$form['add_ons'] = $extra ? '7' : '';
			$payment = round($due + $extra, 2);
			$form['amount'] = (string) round($amount + $extra, 2);
			$form['total'] = (string) $payment;
			check_gateway_submission("$case with $extra extras", $form, $payment, $payment >= 1 && $payment <= $maximum);
			check_booking_report("$case with $extra extras", $form, true, [
				'dy_force' => $mode, 'enable_payment' => $force_payment,
				'force_availability' => in_array($mode, ['availability', 'both'], true),
				'regular_amount' => round($regular + $extra, 2), 'amount' => round($amount + $extra, 2),
				'deposit' => (float) $rate, 'total' => $payment, 'outstanding' => $balance,
				'payment_type' => $rate ? 'deposit' : 'full', 'coupon_code' => $discount ? 'special rate' : '',
				'coupon_discount' => (float) $discount, 'coupon_discount_amount' => $savings,
			]);
			check(dy_utilities::payment_amount() === $payment, "$case incorrect gateway amount");
			check(dy_utilities::outstanding_amount() === $balance, "$case incorrect receipt balance");
			$link = '/c/' . (int) number_format($payment, 2, '', '') . '"';
			check(str_contains($cuanto->message(), $link), "$case incorrect Cuanto cents");
		}
	}
}
// Mixed rates settle together, even when displayed rows would add up to a cent more.
$packages[++$post->ID] = [
	'package_type' => '0', 'package_duration' => '1', 'package_auto_booking' => '1',
	'package_payment' => '1', 'package_deposit' => '25', 'package_free' => '2', 'package_discount' => '12',
	'package_price_chart' => wp_json_encode(['price_chart' => [[10.05, 5.05]]]),
	'package_coupons' => wp_json_encode(['coupons' => [['special rate', 10]]]),
];
$booking = ['start_date' => $start, 'pax_regular' => '1', 'pax_discount' => '1', 'pax_free' => '1', 'coupon_code' => 'special rate'];
$add_ons = [['id' => 7, 'price' => 7.145], ['id' => 8, 'price' => 1.005]];
start_request('GET', $booking);
$html = checkout_page();
$base = Dynamicpackages_Pricing::current();
check(str_contains($html, '$9.05') && str_contains($html, '$4.55'), 'Incorrect mixed guest display prices');
check($base->subtotal_cents === 1359 && $base->list_subtotal_cents === 1510 && $base->package_due_cents === 340,
	'Rounded the individual guest rates before settling the package');

start_request('POST', ['dy_request' => 'paypal_me', 'add_ons' => '7,8,7,999', 'total' => '999'] + $booking);
$reads = 0;
add_filter('dy_get_add_ons', static function () use (&$reads, $add_ons): array {
	$reads++;
	return $add_ons;
});
$quote = Dynamicpackages_Pricing::current();
check($quote !== $base && $quote === Dynamicpackages_Pricing::current(), 'Pricing must be cached per request');
check($quote->add_ons_cents === 2445 && $quote->booking_total_cents === 3804 && $quote->due_now_cents === 2785,
	'Charge each available selection once for all three guests');
check($quote->outstanding_cents === 1019 && $quote->discount_cents === 151, 'Extras changed the balance or coupon');
check(dy_utilities::payment_amount(3.5) === 28.82 && dy_utilities::payment_amount() === 27.85, 'Service fee changed the base payment');
check(Dynamicpackages_Gateways::payment_details()['total'] === 27.85 && $reads === 1, 'Recalculated add-ons for the same request');
check($quote->guest_count === 3 && $quote->free_quantity === 1, 'Missing free guest in the quote');
$extras = new Dynamicpackages_Taxonomy_Add_Ons();
check($extras->included_add_ons_arr() === $add_ons && $reads === 1, 'Notifications did not use the priced selections');

// Both guest rates share the same season and surcharge for each night.
$packages[++$post->ID] = [
	'package_type' => '1', 'package_duration' => '2', 'package_auto_booking' => '1', 'package_payment' => '0',
	'package_price_chart' => wp_json_encode(['price_chart' => [[10, 5]]]),
	'package_occupancy_chart' => wp_json_encode(['occupancy_chart' => [[20, 10]], 'occupancy_chart1' => [[30, 15]]]),
	'package_seasons_chart' => wp_json_encode(['seasons_chart' => [['high', '2030-01-02', '2030-01-03', 1, 1]]]),
	'package_week_day_surcharge_wed' => '10',
];
start_request('GET', ['start_date' => '2030-01-01', 'pax_regular' => '1', 'pax_discount' => '1']);
$quote = Dynamicpackages_Pricing::current();
check($quote->regular['unit_cents'] === 6300 && $quote->discount['unit_cents'] === 3150, 'Incorrect nightly rates');

foreach ([[5, 67108.915, 33554458], [11, 50878.755, 55966631], [1, 1.00499999995, 101],
	[1, 28415.66499999995, 2841567]] as [$guests, $price, $expected]) {
	$add_ons = [['id' => 7, 'price' => $price]];
	start_request('POST', ['dy_request' => 'cuanto', 'start_date' => $start, 'pax_regular' => $guests, 'add_ons' => '7']);
	check(Dynamicpackages_Pricing::current()->add_ons_cents === $expected, 'Large half-cent add-on rounded down');
}

$add_ons = [];
$packages[++$post->ID] = [
	'package_type' => '0', 'package_duration' => '1', 'package_auto_booking' => '1', 'package_payment' => '0',
	'package_max_persons' => '1', 'package_increase_persons' => '1',
	'package_price_chart' => wp_json_encode(['price_chart' => [[100], [80]]]),
];
$test_terms['package_terms_conditions'] = [(object) ['term_id' => 11, 'term_taxonomy_id' => 17, 'name' => 'Terms']];
$booking = ['start_date' => $start, 'pax_regular' => '1'];
check(validate_link($booking) && dy_validators::validate_quote(), 'Fixed-size booking lost payment instructions');
check(str_contains(checkout_form(), 'name="terms_conditions_17"') && str_contains(checkout_form(), '/term/11'),
	'Incorrect checkbox or term link');
$form = checkout_fields();
start_request('POST', ['dy_request' => 'cuanto'] + $form);
check(!dy_validators::validate_booking_details(), 'Missing terms accepted');
start_request('POST', ['dy_request' => 'cuanto', 'terms_conditions_17' => 'true'] + $form);
check(dy_validators::validate_booking_details(), 'Checked terms rejected');
check(validate_link(['pax_regular' => '2'] + $booking) && !$gateway->has_gateway(), 'Expected quote-only request');
check(!str_contains(checkout_form(), 'terms_conditions_17'), 'Unexpected terms on quote-only form');
start_request('POST', ['dy_request' => 'estimate_request'] + checkout_fields());
check(dy_validators::validate_booking_details(), 'Quote-only form required hidden terms');
unset($test_terms);

// A payment method must enforce the same mode during preparation as on the booking page.
foreach ($channels as $id => $channel) {
	$options[$id . '_max'] = '150';
	$options[$id . '_show'] = '1';
	$channel->init();
}
check_gateway_submission('deposit-only gateway with full payment', $form, 100.0, false);

$paypal = $channels['paypal_me'];
$options['paypal_me_show'] = '0';
$options['paypal_me_service_fee'] = '3.5';
foreach (['100', '103.50'] as $limit) {
	$options['paypal_me_max'] = $limit;
	$paypal->init();
	start_request('GET', $booking);
	(new ReflectionProperty($paypal, 'cache'))->setValue(null, []);
	$allowed = $limit === '103.50';
	check($paypal->show() === $allowed, 'PayPal limits ignored the service fee');
	if ($allowed) {
		add_filter('dy_list_gateways', static fn(): array => $paypal->add_gateway([]));
		$buttons = $gateway->gateway_buttons();
		check(str_contains($buttons, 'data-max="100"') && str_contains($buttons, 'data-fee="3.5"'), 'Incorrect PayPal limit or fee on button');
	}
	start_request('POST', ['dy_request' => 'paypal_me', 'gateway_fee' => '3.5'] + $form);
	(new ReflectionProperty($paypal, 'cache'))->setValue(null, []);
	$context = (object) ['accepted' => false];
	$paypal->prepare_submission($context);
	check($context->accepted === $allowed && dy_utilities::payment_amount() === 100.0, 'Incorrect PayPal submission');
	if ($allowed) {
		check(str_contains($paypal->message(), '/103.50'), 'Incorrect fee-inclusive payment link');
		check(str_contains($paypal->subject(), wrap_money_full(103.50)), 'Incorrect fee-inclusive PayPal subject');
		start_request('POST', ['dy_request' => 'paypal_me'] + $form);
		(new ReflectionProperty($paypal, 'cache'))->setValue(null, []);
		$context = (object) ['accepted' => false];
		$paypal->prepare_submission($context);
		check(!$context->accepted && dy_errors::$status === 409, 'Changed PayPal fee accepted');
	}
}
foreach ([36.22, 36.23, 103.50] as $limit) {
	[$low, $high] = Dynamicpackages_Pricing::base_limits($limit, $limit, 3.5);
	foreach ([$low - 0.01, $low, $high, $high + 0.01] as $value) {
		$value = round($value, 2);
		check(($value >= $low && $value <= $high) === (round($value + round($value * 0.035, 2), 2) === $limit),
			'Browser limits differ from the final PayPal amount');
	}
}

$yappy = $channels['yappy_v2'];
$options['yappy_v2_show'] = '0';
$yappy->init();
start_request('GET', $booking);
$test_currency = 'EUR';
check(!$yappy->is_active(), 'Yappy offered an unsupported currency');
unset($test_currency);
$test_rest_url = 'http://example.org';
check(!$yappy->is_active(), 'Yappy offered an insecure callback');
unset($test_rest_url);
check($yappy->is_active(), 'Yappy unexpectedly unavailable');
start_request('POST', ['dy_request' => 'yappy_v2', 'country_calling_code' => '1', 'phone' => '60000000'] + $form);
(new ReflectionProperty($yappy, 'cache'))->setValue(null, []);
$context = (object) ['accepted' => false];
$yappy->prepare_submission($context);
check(!$context->accepted && dy_errors::has_errors(), 'Yappy accepted a non-Panamanian phone number');

// Use separate package IDs for each price chart to simulate independent requests.
$base = [
	'package_type' => '0', 'package_duration' => '1', 'package_auto_booking' => '1', 'package_payment' => '0',
	'package_day_sun' => '', 'package_day_mon' => '', 'package_disabled_dates_api' => '',
];
foreach ($channels as $id => $channel) {
	$options[$id . '_show'] = '0';
	$options[$id . '_max'] = '250';
	$channel->init();
}
$add_ons = [['id' => 7, 'price' => 10]];
foreach ([90, 0] as $rate) {
	$packages[++$post->ID] = $base + ['package_price_chart' => wp_json_encode(['price_chart' => [[100, $rate]]])];
	start_request('GET', $booking + ['pax_discount' => '1']);
	$fields = ['amount' => '170', 'total' => '170', 'add_ons' => '7'] + checkout_fields();
	foreach ($channels as $id => $channel) {
		start_request('POST', ['dy_request' => $id] + $fields);
		(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
		check(dy_utilities::payment_amount() === ($rate ? 210.0 : 20.0), "Unexpected $id revised price");
		check(!dy_validators::validate_booking_details() && dy_errors::$status === 409 && !$channel->show(),
			"$id accepted a stale checkout");
	}
	if (!$rate) {
		start_request('POST', ['dy_request' => 'cuanto', 'amount' => '20', 'total' => '20'] + $fields);
		check(!dy_validators::validate_quote() && !dy_validators::validate_booking_details(), 'Extras made a missing rate payable');
	}
}

$add_ons = [];
$packages[++$post->ID] = $base + [
	'package_price_chart' => wp_json_encode(['price_chart' => [[200]]]),
	'package_coupons' => wp_json_encode(['coupons' => [['paypal', 50]]]),
];
$options['paypal_me_max'] = '100';
$paypal->init();
start_request('GET', $booking + ['coupon_code' => 'PAYPAL']);
$choices = [];
foreach ($channels as $channel) {
	(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
	$choices = $channel->add_gateway($choices);
}
check(isset($choices['cuanto']) && !isset($choices['paypal_me']), 'Expected a PayPal fee above the limit');
check(array_keys($gateway->list_gateways($gateway->estimate->add_gateway($choices))) === ['estimate_request'],
	'Unavailable PayPal coupon offered another payment method');
$fields = checkout_fields();
start_request('POST', ['dy_request' => 'cuanto'] + $fields);
check(!dy_validators::validate_booking_details() && dy_errors::$status === 409, 'PayPal coupon accepted by Cuanto');
start_request('POST', ['dy_request' => 'estimate_request'] + $fields);
check(dy_validators::validate_booking_details(), 'Coupon prevented a quote request');

$three_dollars = $base + ['package_price_chart' => wp_json_encode(['price_chart' => [[3]]])];
$packages[++$post->ID] = $three_dollars;
start_request('GET', $booking);
check(dy_utilities::payment_amount(3.5) === 3.11, 'PayPal fee lost a half cent');
check(Dynamicpackages_Pricing::base_limits(1, 3.10, 3.5)[1] === 2.99, 'Fee-inclusive limit rounded down');
$packages[++$post->ID] = ['package_payment' => ''] + $three_dollars;
start_request('GET', $booking);
foreach ($channels as $id => $channel) {
	(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
	check($channel->show() === in_array($id, ['yappy_v2', 'paguelo_facil_on'], true), "$id changed the unset payment mode");
}

check(dy_utilities::get_multi_day_duration(strtotime('2030-01-01'), strtotime('2030-01-04')) === 3,
	'Transport duration ignored the return date');
check(dy_utilities::get_multi_day_duration(strtotime('2030-01-01'), false) === 0, 'One-way transport gained extra days');
$test_terms['package_add_ons'] = array_map(static fn(int $type): object =>
	(object) ['term_id' => $type, 'name' => 'Transport extra', 'description' => ''], [1, 2, 3]);
foreach (['' => [10, 20, 10], '2030-01-04' => [40, 50, 20]] as $return => $prices) {
	$packages[++$post->ID] = ['package_type' => '4'] + $base;
	start_request('GET', ['start_date' => '2030-01-01', 'end_date' => $return, 'pax_regular' => '1']);
	$extras = new Dynamicpackages_Taxonomy_Add_Ons();
	check(array_column($extras->get_add_ons(), 'price') === array_map('floatval', $prices), 'Incorrect duration or per-leg charge');
}
unset($test_terms);

// Fail the first in-memory order write and retry the same unlaunched Yappy checkout.
$packages[++$post->ID] = $three_dollars;
start_request('GET', $booking);
$fields = [
	'dy_request' => 'yappy_v2', 'tx_id' => 'pending-order',
	'email' => 'guest@example.org', 'repeat_email' => 'guest@example.org',
	'first_name' => 'Guest', 'lastname' => 'Test', 'phone' => '60000000', 'country_calling_code' => '507',
] + checkout_fields();
$transients = [];
$submit = new Dynamicpackages_Submit();
foreach ([false, true, true] as $attempt => $expected) {
	start_request('POST', $fields);
	if (!$attempt) check(dy_tx::create('pending-order', $fields), 'Could not create pending order');
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, ['dy_validate_quote_' . get_dy_id() => false]);
	add_filter('dy_store_deferred_notifications', [$yappy, 'store_deferred_notifications']);
	check($submit->send_data() === $expected, 'Unexpected Yappy preparation result');
	check(dy_tx::get_stored_tx('pending-order')->status === ($expected ? 'processing' : 'started'),
		'Incomplete Yappy payment became launchable');
}
$order = Dy_Yappy_V2_Store::find_by_tx_id('pending-order');
check($wpdb->inserts === 2 && $order['state'] === 'new' && $order['amount'] === '3.00'
	&& $order['notifications']['webhook']['payload']['total'] === 3
	&& $order['notifications']['email']['to'] === 'guest@example.org', 'Yappy retry lost or repeated order preparation');

echo "Booking pricing checks passed.\n";
