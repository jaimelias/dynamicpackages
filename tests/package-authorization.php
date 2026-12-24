<?php

// Run in a separate PHP process with "php tests/package-authorization.php".
if (PHP_SAPI !== 'cli' || defined('WPINC')) exit;
define('WPINC', 'wp-includes');
define('WP_CONTENT_DIR', dirname(__DIR__, 3));
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('DY_CORE_TX_SIGN_SLUG', 'test');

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
	public string $post_title = 'Room';
}

class WP_REST_Response
{
	public function __construct(public array $data, public int $status) {}
	public function set_headers(array $headers): void {}
}

$post = new WP_Post();
function get_dy_id(): int { return $GLOBALS['post']->ID; }
function get_queried_object_id(): int { return get_dy_id(); }
function get_queried_object(): WP_Post { return $GLOBALS['post']; }
function get_post(int $id): ?WP_Post { return $id === get_dy_id() ? get_queried_object() : null; }
function is_post_publicly_viewable(WP_Post $post): bool { return $post->post_status === 'publish'; }
function get_post_type(int $id): string { return in_array($id, [7, 42, 43], true) ? 'packages' : 'page'; }
function get_posts(array $args): array { return $args['post_parent'] === 7 ? [42] : []; }
function get_post_meta(int $id, string $name, bool $single): string
{
	return match ($name) {
		'package_booking_from' => $id === 7 ? '3' : '1',
		'package_booking_to' => '60',
		'package_day_mon', 'package_day_sun' => '1',
		'package_disabled_dates_api' => 'https://example.org/dates',
		'package_auto_booking' => $id === 43 ? '1' : '0',
		'package_payment' => '1',
		'package_deposit' => '25',
		'package_min_persons' => '1',
		'package_max_persons' => '6',
		'package_max_coupons' => '1',
		'package_start_hour' => '08:00 AM',
		'package_end_hour' => '05:00 PM',
		default => '',
	};
}

function is_user_logged_in(): bool { return $GLOBALS['logged_in']; }
function current_user_can(string $capability, int $id): bool
{
	return $capability === 'edit_post' && $id === $GLOBALS['editable_id'];
}

function secure_server(string $key): string { return $GLOBALS['method']; }
function request_has(string $key): bool { return is_scalar($GLOBALS['input'][$key] ?? null); }
function secure_request(string $key): string { return $GLOBALS['input'][$key] ?? ''; }
function get_has(string $key): bool { return $GLOBALS['method'] === 'GET' && request_has($key); }
function post_has(string $key): bool { return $GLOBALS['method'] === 'POST' && request_has($key); }
function secure_get(string $key, mixed $default = '', string $sanitize = ''): mixed
{
	if (!get_has($key)) return $default;
	return $sanitize === 'absint' ? absint($GLOBALS['input'][$key]) : $GLOBALS['input'][$key];
}
function secure_post(string $key, mixed $default = '', string $sanitize = ''): mixed
{
	if (!post_has($key)) return $default;
	return $sanitize === 'absint' ? absint($GLOBALS['input'][$key]) : $GLOBALS['input'][$key];
}
function get_current_blog_id(): int { return $GLOBALS['site_id']; }
function wp_salt(string $scheme): string { return 'test-only-' . $scheme; }
function add_query_arg(array $args, string $url): string
{
	$pairs = [];
	foreach ($args as $name => $value) $pairs[] = $name . '=' . $value;
	return $url . '?' . implode('&', $pairs);
}
function wp_remote_get(string $url): array { return $GLOBALS['calendar_response'] ?? ['body' => '["2030-01-05"]']; }
function is_wp_error(mixed $response): bool { return false; }
function wp_remote_retrieve_response_code(array $response): int { return $response['status'] ?? 200; }
function wp_json_encode(mixed $value): string { return json_encode($value, JSON_THROW_ON_ERROR); }
function dy_get_taxo_names(string $name, int $id): array { return []; }
function dy_implode_taxo_names(string $name, string $separator, string $icon): string { return ''; }
function currency_name(): string { return 'USD'; }
function currency_symbol(): string { return '$'; }
function dy_get_week_days_abbr(): array { return ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']; }
function dy_strtotime(string $date): int { return strtotime($date, strtotime('2030-01-01')); }
function dy_get_taxonomies(string $name): array { return []; }
function get_locale(): string { return 'en_US'; }
function is_singular(string $type): bool { return $type === 'packages'; }
function is_admin(): bool { return false; }
function wp_doing_ajax(): bool { return false; }
function wp_doing_cron(): bool { return false; }
function did_action(string $hook): int { return 1; }
function add_action(string $hook, callable $callback): void {}
function add_shortcode(string $name, callable $callback): void {}
function do_action(string $hook, mixed ...$args): void
{
	if ($hook === 'dy_prepare_gateway_submission_yappy_v2') $args[0]->accepted = true;
	if ($hook === 'dy_process_gateway_submission_yappy_v2') $args[0]->status = 'processing';
}
function nocache_headers(): void {}
function wp_get_nocache_headers(): array { return []; }
function __return_empty_string(): string { return ''; }
function add_filter(string $hook, callable $callback, int $priority = 10): void
{
	$GLOBALS['filters'][$hook] = $callback;
}
function remove_filter(string $hook, callable $callback): void
{
	if (($GLOBALS['filters'][$hook] ?? null) === $callback) unset($GLOBALS['filters'][$hook]);
}
function get_option(string $name): string
{
	$filter = $GLOBALS['filters']['pre_option_' . $name] ?? null;
	if ($filter) return $filter(false);
	return match ($name) {
		'dy_gtag_tracking_id' => 'G-TEST',
		'dy_google_ads_id' => 'AW-123',
		'dy_facebook_pixel_id' => '123',
		'dy_sentry_api_key' => 'test-key',
		default => '',
	};
}
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
	if (isset($GLOBALS['filters'][$hook])) return $GLOBALS['filters'][$hook]($value, ...$args);
	if ($hook === 'dy_store_deferred_notifications') {
		$GLOBALS['webhook'] = $args[1]['webhook']['payload'];
		return true;
	}
	return match ($hook) {
		'dy_defer_transaction_notifications' => $args[0]->dy_request === 'yappy_v2',
		'dy_list_gateways' => ['test' => ['gateway_coupon' => '']],
		'dy_has_gateway' => $GLOBALS['gateway']->has_gateway(),
		default => $value,
	};
}
function home_url(): string { return 'https://example.org'; }
function rest_url(string $path): string { return home_url() . '/wp-json/' . $path; }
function get_permalink(): string { return 'https://example.org/room/'; }
function get_the_permalink(): string { return get_permalink(); }
function wp_enqueue_script(string $handle, string $url): void { $GLOBALS['scripts'][$handle] = $url; }
function wp_add_inline_script(string $handle, string $script): void { $GLOBALS['scripts'][$handle] .= $script; }
function get_the_title(): string { return 'Room'; }
function plugin_dir_url(string $path): string { return 'https://example.org/'; }
function wp_unique_id(string $prefix): string { return $prefix . '1'; }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES); }
function absint(mixed $value): int { return abs((int) $value); }
function get_turnstile_site_key(): string { return ''; }
function __(string $text, string $domain = ''): string { return $text; }
function esc_html(string $text): string { return $text; }
function esc_attr(string $text): string { return $text; }
function esc_attr__(string $text, string $domain): string { return $text; }
function esc_html__(string $text, string $domain): string { return $text; }

// Exercise the real transaction write and reload without a database, gateway or outbound requests.
function wp_using_ext_object_cache(): bool { return true; }
function wp_mail(string $to, string $subject, string $body): bool { return true; }
function set_transient(string $key, mixed $value, int $expiration): bool
{
	$GLOBALS['transients'][$key] = serialize(apply_filters('pre_set_transient_' . $key, $value));
	return true;
}
function get_transient(string $key): mixed
{
	return isset($GLOBALS['transients'][$key]) ? unserialize($GLOBALS['transients'][$key]) : false;
}
function plugin_dir_path(string $file): string { return dirname($file) . '/'; }
function sanitize_key(string $value): string { return $value; }
function sanitize_text_field(?string $value): string { return trim((string) $value); }
function sanitize_textarea_field(string $value): string { return trim($value); }
function sanitize_email(string $value): string { return trim($value); }
function is_email(string $value): bool { return (bool) filter_var($value, FILTER_VALIDATE_EMAIL); }
function wp_kses_post(string $value): string { return $value; }
function validate_turnstile(string $token, string $action): bool { return $action === 'submit-transaction'; }
function get_ip_address(): string { return '192.0.2.100'; }
function get_resolved_host(): string { return 'example.org'; }
function is_local_host(): bool { return false; }
function dy_get_option(string $key, string $default = ''): string { return $default; }
function dy_gtag_queue_server_event(mixed ...$args): void {}
$wpdb = new class {
	public string $prefix = 'test_';
	public function prepare(string $sql, string $name): string { return $sql; }
	public function get_var(string $sql): string { return '1'; }
};

class Dy_Confirmation_Page { public static function is_confirmation_page(): bool { return false; } }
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
	public static function payment_amount(): float
	{
		return dy_validators::has_deposit() ? self::total() * self::get_deposit() / 100 : self::total();
	}
	public static function outstanding_amount(): float { return self::total() - self::payment_amount(); }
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
class dy_errors
{
	public static int $status = 0;
	public static function add(string|array $message, int $status = 400): void { self::$status = $status; }
	public static function has_errors(): bool { return self::$status !== 0; }
}

require_once __DIR__ . '/../dy-core/e-commerce/transactions.php';
require_once __DIR__ . '/../dy-core/helpers/functions.php';
require_once __DIR__ . '/../dy-core/helpers/fields.php';
require_once __DIR__ . '/../dy-core/public/template-parts.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-fields.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-validators.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-payment-link.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-resolver.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-submit.php';
require_once __DIR__ . '/../includes/class-dynamicpackages-schedule.php';
require_once __DIR__ . '/../gateways/class-dynamicpackages-gateways.php';
require_once __DIR__ . '/../public/class-dynamicpackages-forms.php';
require_once __DIR__ . '/../public/class-dynamicpackages-booking-page.php';
require_once __DIR__ . '/../public/class-dynamicpackages-wp-json.php';

function controls(Dynamicpackages_Gateways $gateway): string
{
	ob_start();
	$gateway->force_availability_link();
	$gateway->authorized_link_controls();
	return (string) ob_get_clean();
}

function rendered_links(Dynamicpackages_Gateways $gateway): array
{
	$html = controls($gateway);
	check(substr_count($html, '<select') === 1 && substr_count($html, 'dy_copy_link') === 1,
		'Expected one selector and one copy button');
	check(str_contains($html, '<option value="">') && preg_match('/<button[^>]*dy_copy_link[^>]*disabled/', $html),
		'Copy should require a selection');
	preg_match_all('/<option value="([^"]+)"\s+data-url="([^"]+)"/', $html, $matches);
	$links = array_combine($matches[1], array_map('html_entity_decode', $matches[2]));
	check(array_keys($links) === ['availability', 'payment', 'both'], 'Unexpected override choices');
	return $links;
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

function start_request(string $method, array $fields): void
{
	$GLOBALS['method'] = $method;
	$GLOBALS['input'] = $fields;
	$GLOBALS['filters'] = [];
	dy_tx::$cache = [];
	dy_errors::$status = 0;
	(new ReflectionProperty(Dynamicpackages_Resolver::class, 'state'))->setValue(null, null);
	(new ReflectionProperty(Dynamicpackages_Gateways::class, 'cache'))->setValue(null, []);
	(new ReflectionProperty(Dynamicpackages_Payment_Link::class, 'verified'))->setValue(null, []);
	(new ReflectionProperty(Dynamicpackages_Submit::class, 'submission_valid'))->setValue(null, null);
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, []);
}

function validate_checkout(array $fields): bool
{
	start_request('POST', $fields + ['dy_request' => 'estimate_request', 'start_date' => '2030-01-04', 'duration' => '1', 'pax_num' => 2]);
	return dy_validators::validate_booking_details() && dy_validators::validate_booking_calendar();
}

function validate_link(array $fields): bool
{
	start_request('GET', $fields);
	return dy_validators::validate_booking_page_request();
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

function link_params(string $url): array
{
	parse_str(parse_url($url, PHP_URL_QUERY), $params);
	return $params;
}

function yappy_retry(): string
{
	return Dynamicpackages_Payment_Link::retry_url(get_dy_id());
}

// Combine the rendered hidden inputs with the scalar fields populateCheckoutForm appends.
function checkout_fields(): array
{
	$page = (new ReflectionClass(Dynamicpackages_Booking_Page::class))->newInstanceWithoutConstructor();
	$script = $page->checkout_args();
	$args = json_decode(substr($script, strlen('const defaultCheckoutArgs = '), -1), true, 512, JSON_THROW_ON_ERROR);
	$fields = array_map('strval', array_filter($args, 'is_scalar'));
	preg_match_all('/type="hidden" name="([^"]+)" value="([^"]*)"/', checkout_form(), $matches);
	return array_combine($matches[1], $matches[2]) + $fields;
}

$gateway = (new ReflectionClass(Dynamicpackages_Gateways::class))->newInstanceWithoutConstructor();
$resolver = new Dynamicpackages_Resolver();
$site_id = 1;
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

function check_booking_report(string $case, array $form, bool $deposit, array $expected): void
{
	global $transients, $webhook, $filters;
	$fields = [
		'tx_id' => 'test-order', 'dy_request' => $deposit ? 'yappy_v2' : 'estimate_request',
		'email' => 'guest@example.org', 'repeat_email' => 'guest@example.org',
		'first_name' => 'Guest', 'lastname' => 'Test', 'phone' => '60000000', 'country_calling_code' => '507',
	] + array_fill_keys(['amount', 'regular_amount', 'total', 'outstanding', 'deposit', 'payment_type'], '999') + $form;
	$transients = $webhook = [];
	start_request('POST', $fields);
	check(dy_tx::create('test-order', $fields), "$case transaction creation failed");
	// Skip quote PDF rendering. Capture immediate inquiries and deferred gateway notifications.
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, ['dy_validate_quote_' . get_dy_id() => false]);
	check((new Dynamicpackages_Submit())->send_data(), "$case submission failed");
	check(!isset($filters['pre_set_transient_tx_id_test-order']), "$case left a transaction filter active");
	$stored = dy_tx::get_stored_tx('test-order');
	check($stored->status === ($deposit ? 'processing' : 'success'), "$case unexpected transaction state");
	if ($deposit) {
		$stored->status = 'success';
		check(dy_tx::update($stored), "$case payment confirmation failed");
		$stored = dy_tx::get_stored_tx('test-order');
	}
	foreach (['transaction' => (array) $stored->booking_details, 'webhook' => $webhook] as $source => $report) {
		foreach ($expected as $key => $value) {
			check(($report[$key] ?? null) === $value, "$case incorrect $source $key");
		}
		check(!array_intersect(['dy_signature', 'dy_expires'], array_keys($report)), "$case leaked authorization in $source");
	}
}

// Both packages have a 25% deposit configured. Only 43 takes payments by default.
$overrides = [
	'' => [false, false],
	'availability' => [true, false],
	'payment' => [false, true],
	'both' => [true, true],
];
foreach ([42, 43] as $id) {
	$post->ID = $editable_id = $id;
	$post->post_parent = $id === 42 ? 7 : 0;
	foreach (['ordinary', 'rounding', 'new price', 'new discount'] as $scenario) {
		$booking = $ordinary;
		$discount = 0;
		$regular = $total = $scenario === 'rounding' ? 100.02 : 180.0;
		if (in_array($scenario, ['new price', 'new discount'], true)) {
			$booking['coupon_code'] = 'special rate';
			$regular = 200.0;
			$discount = 10;
		}
		$logged_in = true;
		start_request('GET', $booking);
		$links = rendered_links($gateway);
		$logged_in = false;
		foreach ($overrides as $mode => [$dates, $payment]) {
			$case = "Package $id $scenario " . ($mode ?: 'normal guest');
			check(validate_link($mode === '' ? $booking : link_params($links[$mode])), "$case checkout rejected");
			$form = checkout_fields();
			$deposit = $id === 43 || $payment;
			$due = $scenario === 'rounding' ? 25.01 : 45.0;
			$prices = [
				'amount' => $total, 'regular_amount' => $regular,
				'total' => $deposit ? $due : $total, 'outstanding' => $deposit ? round($total - $due, 2) : 0.0,
				'deposit' => $deposit ? 25.0 : 0.0, 'payment_type' => $deposit ? 'deposit' : 'full',
				'coupon_discount' => (float) $discount, 'coupon_discount_amount' => $discount ? 20.0 : 0.0,
			];
			foreach ($prices as $key => $value) {
				check($form[$key] === (string) $value, "$case incorrect checkout $key");
			}

			// The browser still submits the original coupon details after a rate change.
			$before = [$regular, $total, $discount];
			if ($scenario === 'new price') {
				[$regular, $total, $discount, $due] = [300.0, 270.0, 10, 67.50];
			} elseif ($scenario === 'new discount') {
				[$regular, $total, $discount, $due] = [200.0, 160.0, 20, 40.0];
			} else {
				$form['coupon_discount'] = $form['coupon_discount_amount'] = '999';
			}
			check_booking_report($case, $form, $deposit, [
				'start_date' => $ordinary['start_date'], 'pax_regular' => 2,
				'dy_force' => $mode, 'force_availability' => $dates, 'enable_payment' => $payment,
				'coupon_code' => $booking['coupon_code'] ?? '',
				'coupon_discount' => (float) $discount, 'coupon_discount_amount' => round($regular - $total, 2),
				'regular_amount' => $regular, 'amount' => $total, 'total' => $deposit ? $due : $total,
				'outstanding' => $deposit ? round($total - $due, 2) : 0.0,
			] + $prices);
			[$regular, $total, $discount] = $before;
		}
	}
}

echo "Package authorization checks passed.\n";
