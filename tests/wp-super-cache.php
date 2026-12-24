<?php

// Run in a separate PHP process with "php tests/wp-super-cache.php".
if (PHP_SAPI !== 'cli' || defined('WPINC')) exit;

define('WPINC', 'wp-includes');
define('WP_ADMIN', true);
define('WPCACHEHOME', '/plugins/wp-super-cache/');

function check(bool $passed, string $message): void
{
	if (!$passed) {
		throw new RuntimeException($message);
	}
}

// In-memory WordPress hooks and WP Super Cache configuration.
function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): void
{
	$GLOBALS['actions'][$hook] = $callback;
}

function add_cacheaction(string $hook, callable $callback): void
{
	$GLOBALS['cache_actions'][$hook] = $callback;
}

function wpsc_add_plugin(string $file): void { $GLOBALS['extensions'][$file] = true; }
function wpsc_delete_plugin(string $file): void { unset($GLOBALS['extensions'][$file]); }
function wp_cache_setting(string $name, array $value): void { $GLOBALS[$name] = $value; }
function plugin_basename(string $path): string { return substr($path, strlen('/plugins/')); }
function home_url(string $path): string { return 'https://example.test/site' . $path; }
function wp_parse_url(string $url, int $part): string { return parse_url($url, $part); }
function is_admin(): bool { return true; }
function wp_doing_ajax(): bool { return false; }
function is_multisite(): bool { return false; }
function is_plugin_active(string $plugin): bool { return $GLOBALS['active']; }
function is_user_logged_in(): bool { return false; }
function esc_html(string $text): string { return $text; }
function __(string $text, string $domain): string { return $text; }

class dy_validators
{
	public static function has_children(): bool { return false; }
}

$wp_rewrite = new class {
	public function wp_rewrite_rules(): array
	{
		return [
			'packages/help/?$' => 'index.php?pagename=help',
			'packages/(.+?)/feed/?$' => 'index.php?packages=$matches[1]&feed=rss2',
			'packages/(.+?)/?$' => 'index.php?packages=$matches[1]',
			'(en|es)/packages/(.+?)/?$' => 'index.php?lang=$matches[1]&packages=$matches[2]',
			'(en|es)/?$' => 'index.php?lang=$matches[1]',
			'(.+?)/?$' => 'index.php?pagename=$matches[1]',
		];
	}
};

require_once __DIR__ . '/../includes/class-dynamicpackages-super-cache.php';
require_once __DIR__ . '/../gateways/class-dynamicpackages-gateways.php';
$extensions = ['other.php' => true];
$dynamicpackages_wpsc_routes = ['home' => '/site/', 'rules' => ['packages/(.+?)/?$' => true]];
new Dynamicpackages_Super_Cache();
$actions['wp_loaded']();
$extension = dirname(__DIR__) . '/includes/wp-super-cache.php';
check(isset($extensions[$extension]), 'Extension was not registered');
require $extension;

$active = true;
$actions['admin_init']();
check(isset($extensions[$extension]), 'Active extension was removed');

foreach ([
	'/site/packages/help/' => false,
	'/site/packages/h%65lp/' => false,
	'/site/packages/hotel/feed/' => false,
	'/site/packages/hotel/room/' => true,
	'/site/es/packages/hotel/room/' => true,
	'/site/?packages=hotel' => true,
	'/site/?packages=hotel%2Froom' => true,
	'/site/?lang=es&packages=hotel' => true,
	'/site/es/?packages=hotel' => true,
	'/site/index.php?post_type=packages&p=12' => true,
	'/site/?post_type=packages&name=hotel' => true,
	'/site/?post_type=packages' => false,
	'/site/?packages=' => false,
	'/site/?packages[]=hotel' => false,
	'/site/?packages=hotel&feed=rss2' => false,
	'/site/news/?packages=hotel' => false,
	'/other/?packages=hotel' => false,
] as $uri => $expected) {
	check(Dynamicpackages_Super_Cache::is_package_request($uri, $dynamicpackages_wpsc_routes) === $expected, $uri);
}

// A new translation must respect the position of the catch-all page rule.
$translation = ['de/reisen/(.+?)/?$' => 'index.php?lang=de&packages=$matches[1]'];
$rules = $wp_rewrite->wp_rewrite_rules();
$actions['update_option_rewrite_rules']([], $rules + $translation);
check(!Dynamicpackages_Super_Cache::is_package_request('/site/de/reisen/tour/', $dynamicpackages_wpsc_routes), 'Page should win');
$actions['update_option_rewrite_rules']([], $translation + $rules);
check(Dynamicpackages_Super_Cache::is_package_request('/site/de/reisen/tour/', $dynamicpackages_wpsc_routes), 'Package should win');

// Either plugin can deactivate first. The other extension must survive both paths.
foreach ([$actions['deactivate_wp-super-cache/wp-cache.php'], [Dynamicpackages_Super_Cache::class, 'unregister']] as $deactivate) {
	$deactivate();
	check($extensions === ['other.php' => true] && $dynamicpackages_wpsc_routes === [], 'Stale registration');
	$actions['wp_loaded']();
	check(isset($extensions[$extension]) && !empty($dynamicpackages_wpsc_routes), 'Reactivation failed');
}

// Reactivating WP Super Cache alone must also remove an old, orphaned registration.
$active = false;
$actions['admin_init']();
check($extensions === ['other.php' => true] && $dynamicpackages_wpsc_routes === [], 'Orphaned extension');
$active = true;
$actions['wp_loaded']();

$gateway = (new ReflectionClass(Dynamicpackages_Gateways::class))->newInstanceWithoutConstructor();
$wp_cache_request_uri = '/site/?packages=hotel';
foreach ([null, ['true'], 'true', 'false', '0', ''] as $cookie) {
	$_COOKIE = $cookie === null ? [] : ['has_user_logged_in' => $cookie];
	if (!is_string($cookie)) {
		$cache_actions['cache_init']('input');
		check(!defined('WPSC_SERVE_DISABLED') && !defined('DONOTCACHEPAGE'), 'Unexpected bypass');
	}
	ob_start();
	$gateway->force_availability_link();
	$button = str_contains(ob_get_clean(), 'dy_force_availability_link');
	check($button === is_string($cookie), 'Cookie visibility mismatch');
}

// Set the process-wide constants last. An empty string still counts as a present cookie.
check($cache_actions['cache_init']('input') === 'input', 'Cache filter chain changed');
check(WPSC_SERVE_DISABLED === true && DONOTCACHEPAGE === true, 'Cache read or write bypass missing');

echo "WP Super Cache regression checks passed.\n";
