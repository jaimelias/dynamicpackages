<?php

// Check the actual amount helpers used by payment gateways and receipts.
if (PHP_SAPI !== 'cli' || defined('WPINC')) exit;
define('WPINC', 'wp-includes');
require_once __DIR__ . '/../includes/class-dynamicpackages-utilities.php';
require_once __DIR__ . '/../gateways/class-dynamicpackages-gateways.php';

function is_booking_page(): bool { return true; }
function get_dy_id(): int { return 42; }
function absint(mixed $value): int { return abs((int) $value); }
function secure_post(string $name): string { return $GLOBALS['extra'] ? '7' : ''; }
function secure_request(string $name, mixed $default): mixed { return $default; }
function apply_filters(string $hook, mixed $value): mixed
{
	return match ($hook) {
		'dy_has_add_ons' => true,
		'dy_get_add_ons' => [['id' => 7, 'price' => 10]],
		default => $value,
	};
}
function package_field(string $name): string
{
	return match ($name) {
		'package_type' => '0',
		'package_payment' => '1',
		'package_deposit' => '25',
		'package_price_chart' => json_encode(['price_chart' => [[0], [$GLOBALS['price']]]], JSON_THROW_ON_ERROR),
		default => '',
	};
}
function dy_get_week_days_abbr(): array { return ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']; }
class dy_tx
{
	public static function request_value(string $key): string|int
	{
		return match ($key) {
			'start_date' => '2030-01-04',
			'pax_regular' => 2,
			default => 0,
		};
	}
}
class dy_validators
{
	public static function has_deposit(): bool { return true; }
	public static function validate_coupon(): bool { return false; }
}

$post = (object) ['post_parent' => 0];
foreach ([[50.01, 25.01, 75.01], [50.03, 25.02, 75.04]] as [$price, $deposit, $balance]) {
	foreach ([false, true] as $extra) {
		(new ReflectionProperty(dy_utilities::class, 'cache'))->setValue(null, []);
		$due = $deposit + ($extra ? 20 : 0);
		$report = Dynamicpackages_Gateways::payment_details();
		if ($report['total'] !== $due || $report['outstanding'] !== $balance
			|| round(dy_utilities::payment_amount(), 2) !== $due
			|| round(dy_utilities::outstanding_amount(), 2) !== $balance) {
			throw new RuntimeException("Expected $due due and $balance outstanding for two at $price");
		}
	}
}
echo "Booking pricing checks passed.\n";
