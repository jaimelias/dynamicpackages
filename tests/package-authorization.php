<?php

// Run in a separate PHP process with "php tests/package-authorization.php".
if (PHP_SAPI !== 'cli' || defined('WPINC')) exit;
define('WPINC', 'wp-includes');

function check(bool $passed, string $message): void
{
	if (!$passed) throw new RuntimeException($message);
}

// Package 42 inherits its booking window from package 7.
class WP_Post
{
	public int $ID = 42;
	public int $post_parent = 7;
	public string $post_type = 'packages';
	public string $post_status = 'publish';
}

$post = new WP_Post();
function get_dy_id(): int { return $GLOBALS['post']->ID; }
function get_queried_object_id(): int { return get_dy_id(); }
function get_queried_object(): WP_Post { return $GLOBALS['post']; }
function get_post_type(int $id): string { return in_array($id, [7, 42], true) ? 'packages' : 'page'; }
function get_posts(array $args): array { return $args['post_parent'] === 7 ? [42] : []; }
function get_post_meta(int $id, string $name, bool $single): string
{
	return match ($name) {
		'package_booking_from' => $id === 7 ? '3' : '1',
		'package_booking_to' => '60',
		'package_day_mon' => '1',
		'package_disabled_dates_api' => 'https://example.org/dates',
		'package_auto_booking' => '0',
		'package_max_persons' => '6',
		default => '',
	};
}

function is_user_logged_in(): bool { return $GLOBALS['logged_in']; }
function current_user_can(string $capability, int $id): bool
{
	return $capability === 'edit_post' && $id === $GLOBALS['editable_id'];
}

function secure_server(string $key): string { return $GLOBALS['method']; }
function request_has(string $key): bool { return isset($GLOBALS['input'][$key]); }
function get_has(string $key): bool { return $GLOBALS['method'] === 'GET' && request_has($key); }
function secure_get(string $key, mixed $default = ''): mixed { return $GLOBALS['input'][$key] ?? $default; }
function secure_post(string $key, mixed $default = ''): mixed { return $GLOBALS['input'][$key] ?? $default; }
function dy_get_week_days_abbr(): array { return ['mon']; }
function dy_get_taxonomies(string $name): array { return []; }
function is_valid_date(string $date): bool { return $date === '2030-01-01'; }
function get_languages(): array { return ['en']; }
function is_singular(string $type): bool { return $type === 'packages'; }
function is_admin(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
function did_action(string $hook): int { return 1; }
function add_action(string $hook, callable $callback): void {}
function do_action(string $hook): void {}
function apply_filters(string $hook, mixed $value): mixed
{
	return match ($hook) {
		'dy_list_gateways' => ['test' => []],
		'dy_has_gateway' => $GLOBALS['gateway']->has_gateway(),
		default => $value,
	};
}
function get_permalink(): string { return 'https://example.org/room/'; }
function get_the_title(): string { return 'Room'; }
function plugin_dir_url(string $path): string { return 'https://example.org/'; }
function wp_unique_id(string $prefix): string { return $prefix . '1'; }
function esc_url(string $url): string { return $url; }
function absint(mixed $value): int { return abs((int) $value); }
function get_turnstile_site_key(): string { return ''; }
function __(string $text, string $domain = ''): string { return $text; }
function esc_html(string $text): string { return $text; }
function esc_attr(string $text): string { return $text; }
function esc_attr__(string $text, string $domain): string { return $text; }
function esc_html__(string $text, string $domain): string { return $text; }

class Dy_Confirmation_Page { public static function is_confirmation_page(): bool { return false; } }
class dy_utilities
{
	public static function total(): int { return $GLOBALS['total']; }
	public static function pax_num(): int { return 2; }
	public static function get_price_chart(): array { return []; }
	public static function starting_at(): string { return '100'; }
	public static function get_package_type(?int $id = null): string { return 'one-day'; }
}
class dy_errors
{
	public static int $status = 0;
	public static function add(string|array $message, int $status = 400): void { self::$status = $status; }
	public static function has_errors(): bool { return self::$status !== 0; }
}

require_once __DIR__ . '/../dy-core/e-commerce/transactions.php';
require_once __DIR__ . '/../dy-core/helpers/fields.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-fields.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-validators.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-resolver.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-schedule.php';
require_once __DIR__ . '/../gateways/class-dynamicpackages-gateways.php';
require_once __DIR__ . '/../public/class-dynamicpackages-forms.php';

function controls(Dynamicpackages_Gateways $gateway): string
{
	ob_start();
	$gateway->force_availability_link();
	$gateway->copy_payment_link();
	return (string) ob_get_clean();
}

function package_form(): string
{
	(new ReflectionProperty(Dynamicpackages_Forms::class, 'cache'))->setValue(null, []);
	$forms = (new ReflectionClass(Dynamicpackages_Forms::class))->newInstanceWithoutConstructor();
	ob_start();
	$forms->check_prices_form();
	return (string) ob_get_clean();
}

function checkout_form(): string
{
	ob_start();
	require __DIR__ . '/../public/partials/quote-form.php';
	return (string) ob_get_clean();
}

function validate_checkout(array $fields): bool
{
	$GLOBALS['method'] = 'POST';
	$GLOBALS['input'] = $fields + ['dy_request' => 'test', 'start_date' => '2030-01-01', 'duration' => '1', 'pax_num' => 2];
	dy_tx::$cache = [];
	dy_errors::$status = 0;
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, []);
	return dy_validators::validate_booking_details();
}

$gateway = (new ReflectionClass(Dynamicpackages_Gateways::class))->newInstanceWithoutConstructor();
$resolver = new Dynamicpackages_Resolver();
$method = 'GET';
$input = [];
$total = 100;
$logged_in = false;
$editable_id = 42;
$resolver->resolve();
check(!defined('DONOTCACHEPAGE'), 'A public package page should be cacheable');
check(controls($gateway) === '', 'A guest saw editor controls');
check(package_field('package_auto_booking') === '0', 'Payment enabled without a link');
$logged_in = true;
$editable_id = 7;
check(controls($gateway) === '', 'Parent access granted child controls');
$editable_id = 42;
check(str_contains(controls($gateway), 'dy_force_availability_link'), 'Editor missing force button');
check(!str_contains(controls($gateway), 'dy_copy_payment_link'), 'Payment button outside checkout');
check(!str_contains(package_form(), 'name="force_availability"'), 'Editor override activated by default');
$input = ['force_availability' => 'true'];
dy_tx::$cache = [];
check(str_contains(package_form(), 'name="force_availability"'), 'Editor override missing from calendar');
$logged_in = false;
check(!str_contains(package_form(), 'name="force_availability"'), 'Guest calendar forwarded an override');

// Simulate a direct visit to a shared payment link, including an old override parameter.
$input = ['start_date' => '2030-01-01', 'enable_payment' => 'true', 'force_availability' => 'true'];
dy_tx::$cache = [];
(new ReflectionProperty(Dynamicpackages_Resolver::class, 'state'))->setValue(null, null);
$resolver->resolve();
check(DONOTCACHEPAGE === true, 'Checkout should bypass page caching');
check(controls($gateway) === '', 'A guest saw editor controls at checkout');
check(package_field('package_auto_booking') === '1', 'Guest payment link disabled');
check($gateway->has_gateway(), 'Guest payment link did not expose a payment method');
$form = checkout_form();
check(str_contains($form, 'name="enable_payment"'), 'Guest payment flag missing from checkout');
check(!str_contains($form, 'name="force_availability"'), 'Guest checkout forwarded an override');
check(package_field('package_booking_from') === '3', 'Guest override changed the booking window');

$logged_in = true;
$editable_id = 7;
check(controls($gateway) === '' && package_field('package_booking_to') === '60', 'Wrong package authorized');
$editable_id = 42;
check(str_contains(controls($gateway), 'dy_copy_payment_link'), 'Editor missing direct payment link');
check(str_contains(controls($gateway), 'minimal_warning'), 'Editor override warning missing');
check(str_contains(checkout_form(), 'name="force_availability"'), 'Editor override missing from checkout');
check(package_field('package_booking_from') === '0' && package_field('package_booking_to') === '365', 'Missing child override');
check(package_field('package_day_mon') === '' && package_field('package_disabled_dates_api') === '', 'Missing availability override');
$total = 0;
check(!str_contains(controls($gateway), 'dy_copy_payment_link'), 'Zero-total payment link');
$input['force_availability'] = 'false';
dy_tx::$cache = [];
check(!dy_validators::is_availability_forced(42), 'A false flag activated the override');

// Recheck the actual package at submission, even if the editor previously saw the form.
$total = 100;
$payment = ['enable_payment' => 'true'];
$override = $payment + ['force_availability' => 'true'];
check(validate_checkout($override), 'Authorized override rejected');
$editable_id = 7;
check(!validate_checkout($override) && dy_errors::$status === 403, 'Wrong package override accepted');
$editable_id = 42;
$logged_in = false;
check(!validate_checkout($override) && dy_errors::$status === 403, 'Logged-out override accepted');
check(validate_checkout($payment) && package_field('package_auto_booking') === '1', 'Guest payment submission rejected');

echo "Package authorization checks passed.\n";
