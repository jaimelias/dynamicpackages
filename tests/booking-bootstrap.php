<?php

// Shared CLI fixture. Transactions and notification payloads stay in memory.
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
function get_post_type(int $id): string
{
	return in_array($id, [7, 42, 43], true) || isset($GLOBALS['packages'][$id]) ? 'packages' : 'page';
}
function get_posts(array $args): array { return $args['post_parent'] === 7 ? [42] : []; }
function get_post_meta(int $id, string $name, bool $single): string
{
	return $GLOBALS['packages'][$id][$name] ?? match ($name) {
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
function secure_request(string $key, mixed $default = '', string $sanitize = ''): mixed
{
	return secure_server('REQUEST_METHOD') === 'POST'
		? secure_post($key, $default, $sanitize)
		: secure_get($key, $default, $sanitize);
}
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
function secure_cookie(string $key, string $default = ''): string { return $GLOBALS['cookies'][$key] ?? $default; }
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
function currency_name(): string { return $GLOBALS['test_currency'] ?? 'USD'; }
function currency_symbol(): string { return '$'; }
function dy_get_week_days_abbr(): array { return ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']; }
function dy_strtotime(string $date): int { return strtotime($date, strtotime('2030-01-01')); }
function dy_get_taxonomies(string $name): array { return $GLOBALS['test_terms'][$name] ?? []; }
function get_term_link(object $term): string { return home_url() . '/term/' . $term->term_id; }
function wp_date(string $format): string { return date($format); }
function current_time(string $format, bool $utc): string { return gmdate('Y-m-d H:i:s'); }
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
	if ($hook === 'dy_terms_conditions') $GLOBALS['gateway']->terms_conditions();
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
	return $GLOBALS['options'][$name] ?? match ($name) {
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
		'all_dy_request_types' => ['yappy_v2', 'paguelo_facil_on', 'cuanto', 'paypal_me', 'yappy_direct', 'usdt', 'usdc', 'estimate_request', 'contact'],
		'dy_has_add_ons' => !empty($GLOBALS['add_ons']),
		'dy_get_add_ons' => $GLOBALS['add_ons'] ?? [],
		'dy_list_gateways' => ['test' => ['gateway_coupon' => '']],
		'dy_has_gateway' => $GLOBALS['gateway']->has_gateway(),
		default => $value,
	};
}
function home_url(): string { return 'https://example.org'; }
function rest_url(string $path): string { return ($GLOBALS['test_rest_url'] ?? home_url()) . '/wp-json/' . $path; }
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
function dy_get_option(string $key, string $default = ''): string { return $GLOBALS['options'][$key] ?? $default; }
function dy_gtag_queue_server_event(mixed ...$args): void {}
$wpdb = new class {
	public string $prefix = 'test_';
	public int $inserts = 0;
	public ?string $order = null;
	public function prepare(string $sql, string $name): string { return $sql; }
	public function get_var(string $sql): ?string { return str_starts_with($sql, 'SELECT record') ? $this->order : '1'; }
	public function insert(string $table, array $data): int|false
	{
		if (++$this->inserts === 1) return false;
		$this->order = $data['record'];
		return 1;
	}
};

class Dy_Confirmation_Page { public static function is_confirmation_page(): bool { return false; } }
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
require_once __DIR__ . '/../includes/class-dynamicpackages-pricing.php';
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
	if (property_exists(dy_utilities::class, 'cache')) {
		(new ReflectionProperty(dy_utilities::class, 'cache'))->setValue(null, []);
	}
	(new ReflectionProperty(Dynamicpackages_Resolver::class, 'state'))->setValue(null, null);
	(new ReflectionProperty(Dynamicpackages_Pricing::class, 'cache'))->setValue(null, []);
	(new ReflectionProperty(Dynamicpackages_Gateways::class, 'cache'))->setValue(null, []);
	(new ReflectionProperty(Dynamicpackages_Payment_Link::class, 'verified'))->setValue(null, []);
	(new ReflectionProperty(Dynamicpackages_Submit::class, 'submission_valid'))->setValue(null, null);
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, []);
}

function validate_link(array $fields): bool
{
	start_request('GET', $fields);
	return dy_validators::validate_booking_page_request();
}

function link_params(string $url): array
{
	parse_str(parse_url($url, PHP_URL_QUERY), $params);
	return $params;
}

// Combine the rendered hidden inputs with the scalar fields populateCheckoutForm appends.
function checkout_fields(): array
{
	$page = (new ReflectionClass(Dynamicpackages_Booking_Page::class))->newInstanceWithoutConstructor();
	$script = $page->checkout_args();
	$args = json_decode(substr($script, strlen('const defaultCheckoutArgs = '), -1), true, 512, JSON_THROW_ON_ERROR);
	// JavaScript exports the same scalar payment fields as the transaction adapter.
	$pricing = Dynamicpackages_Pricing::current();
	check($args['pricing'] === json_decode(wp_json_encode($pricing), true), 'Checkout pricing differs from the server');
	$fields = array_map('strval', array_filter($args, 'is_scalar') + $pricing->payment_details() + [
		'pax_num' => $pricing->guest_count, 'pax_regular' => $pricing->regular['quantity'],
		'pax_discount' => $pricing->discount['quantity'], 'pax_free' => $pricing->free_quantity,
		'currency_name' => $pricing->currency,
	]);
	preg_match_all('/type="hidden" name="([^"]+)" value="([^"]*)"/', checkout_form(), $matches);
	return array_combine($matches[1], $matches[2]) + $fields;
}

$gateway = (new ReflectionClass(Dynamicpackages_Gateways::class))->newInstanceWithoutConstructor();
$resolver = new Dynamicpackages_Resolver();
$site_id = 1;
$method = 'GET';
$input = [];
$logged_in = false;
$editable_id = 42;

function check_booking_report(string $case, array $form, bool $payment, array $expected): void
{
	global $transients, $webhook, $filters;
	$fields = [
		'tx_id' => 'test-order', 'dy_request' => $payment ? 'yappy_v2' : 'estimate_request',
		'email' => 'guest@example.org', 'repeat_email' => 'guest@example.org',
		'first_name' => 'Guest', 'lastname' => 'Test', 'phone' => '60000000', 'country_calling_code' => '507',
	] + array_fill_keys(['regular_amount', 'outstanding', 'deposit'], '999') + $form;
	if (!$payment) {
		$fields['amount'] = $fields['total'] = $fields['payment_type'] = '999';
	}
	$transients = $webhook = [];
	start_request('POST', $fields);
	check(dy_tx::create('test-order', $fields), "$case transaction creation failed");
	// Skip quote PDF rendering. Capture immediate inquiries and deferred gateway notifications.
	(new ReflectionProperty(dy_validators::class, 'cache'))->setValue(null, ['dy_validate_quote_' . get_dy_id() => false]);
	check((new Dynamicpackages_Submit())->send_data(), "$case submission failed");
	check(!isset($filters['pre_set_transient_tx_id_test-order']), "$case left a transaction filter active");
	if ($expected['coupon_discount'] > 0) {
		check(str_contains($webhook['description'], $expected['coupon_discount'] . '% off'), "$case stale coupon description");
	}
	if ($expected['deposit'] > 0) {
		check(str_contains($webhook['description'], wrap_money_full($expected['total']))
			&& str_contains($webhook['description'], wrap_money_full($expected['outstanding'])), "$case stale deposit description");
	}
	$stored = dy_tx::get_stored_tx('test-order');
	check($stored->status === ($payment ? 'processing' : 'success'), "$case unexpected transaction state");
	if ($payment) {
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
