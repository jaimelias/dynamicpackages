<?php

require_once __DIR__ . '/booking-bootstrap.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-utilities.php';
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

function checkout_page(array $booking): string
{
	$_GET = $booking;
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

function check_gateway_submission(string $case, array $form, bool $allowed): void
{
	global $channels;
	foreach ($channels as $id => $channel) {
		start_request('POST', ['dy_request' => $id, 'dy_network' => 'eth'] + $form);
		(new ReflectionProperty($channel, 'cache'))->setValue(null, []);
		check(dy_validators::validate_booking_details(), "$case invalid $id booking");
		check($channel->show() === $allowed, "$case incorrect $id limits on submission");
		// Stop before card validation or Yappy order storage.
		if ($channel instanceof paguelo_facil_on || $channel instanceof yappy_v2) continue;
		$context = (object) ['accepted' => false];
		$channel->prepare_submission($context);
		check($context->accepted === $allowed, "$case incorrect $id acceptance");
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
		check(str_contains(checkout_page($booking), 'id="dynamic_table"'), "$case missing prices and add-ons");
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
			check_gateway_submission("$case with $extra extras", $form, $payment >= 1 && $payment <= $maximum);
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
echo "Booking pricing checks passed.\n";
