<?php

if (!defined('WPINC')) exit;

/** Publish the package routes to WP Super Cache before it serves subsequent requests. */
final class Dynamicpackages_Super_Cache
{
	private const EXTENSION = __DIR__ . '/wp-super-cache.php';
	private const ROUTES = 'dynamicpackages_wpsc_routes';
	private const ROUTE_VERSION = 2;

	public function __construct()
	{
		// Also handles plugin updates and installing WP Super Cache after DynamicPackages.
		add_action('wp_loaded', [$this, 'register'], PHP_INT_MAX);
		add_action('add_option_rewrite_rules', [$this, 'rewrite_rules_updated'], 10, 2);
		add_action('update_option_rewrite_rules', [$this, 'rewrite_rules_updated'], 10, 2);
	}

	public function register(): void
	{
		global $wp_rewrite;

		if (!function_exists('wpsc_add_plugin')) {
			return;
		}

		// WP Super Cache retains its configuration when deactivated. Clean up while its API is loaded.
		$plugin = defined('WPCACHEHOME') ? plugin_basename(WPCACHEHOME . 'wp-cache.php') : 'wp-super-cache/wp-cache.php';
		add_action('deactivate_' . $plugin, [self::class, 'unregister'], 0, 0);

		// WP Super Cache persists the extension path only if it isn't already registered.
		wpsc_add_plugin(self::EXTENSION);
		if (($GLOBALS[self::ROUTES]['version'] ?? null) !== self::ROUTE_VERSION || (is_admin() && !wp_doing_ajax())) {
			$this->save_routes($wp_rewrite->wp_rewrite_rules());
		}
	}

	public function rewrite_rules_updated(mixed $option_or_old_rules, mixed $rules): void
	{
		if (function_exists('wpsc_add_plugin') && is_array($rules)) {
			$this->save_routes($rules);
		}
	}

	/** @param array<string, string> $rules WordPress rules including Polylang's language prefixes. */
	private function save_routes(array $rules): void
	{
		$ordered = [];
		$last_candidate = 0;
		foreach ($rules as $pattern => $query) {
			$target = 'other';
			if (is_string($query) && preg_match('/^index\.php\?lang=[^&]+$/', $query)) {
				// A Polylang language root can also carry a plain package permalink.
				$target = 'home';
			} elseif (is_string($query) && preg_match('/[?&]packages=[^&]+/', $query)
				&& !preg_match('/[?&](feed|embed|tb|rest_route)=/', $query)) {
				$target = 'package';
			}
			$ordered[$pattern] = $target;
			if ($target !== 'other') {
				$last_candidate = count($ordered);
			}
		}

		// WordPress stops at the first match. Keep all rules preceding a possible package.
		$routes = [
			'version' => self::ROUTE_VERSION,
			'home' => wp_parse_url(home_url('/'), PHP_URL_PATH),
			'rules' => array_slice($ordered, 0, $last_candidate, true),
		];
		if (($GLOBALS[self::ROUTES] ?? null) !== $routes) {
			wp_cache_setting(self::ROUTES, $routes);
		}
	}

	/** Called before WordPress and Polylang load. Only use the saved rules and the cache request URI. */
	public static function is_package_request(string $uri, array $routes): bool
	{
		$home = $routes['home'] ?? null;
		$url = parse_url($uri);
		$path = $url['path'] ?? '';
		if (($routes['version'] ?? null) !== self::ROUTE_VERSION || !is_string($home) || $home === '') {
			return false;
		}
		if ($path !== rtrim($home, '/') && !str_starts_with($path, $home)) {
			return false;
		}

		$request = trim(substr($path, strlen($home)), '/');
		$query = [];
		if (isset($url['query'])) {
			parse_str($url['query'], $query);
			if (!empty($query['feed']) || ($query['embed'] ?? '') === 'true'
				|| !empty($query['tb']) || !empty($query['rest_route'])) {
				return false;
			}
		}

		if ($request === '' || $request === 'index.php') {
			return self::is_plain_package($query);
		}

		$decoded = urldecode($request);
		foreach ($routes['rules'] as $pattern => $target) {
			if (preg_match("#^$pattern#", $request)
				|| ($request !== $decoded && preg_match("#^$pattern#", $decoded))) {
				return $target === 'package' || ($target === 'home' && self::is_plain_package($query));
			}
		}
		return false;
	}

	private static function is_plain_package(array $query): bool
	{
		$slug = $query['packages'] ?? null;
		if (($query['post_type'] ?? null) === 'packages') {
			$id = $query['p'] ?? null;
			if (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id)) {
				return true;
			}
			$slug ??= $query['name'] ?? null;
		}
		return is_string($slug) && trim($slug, ' /') !== '';
	}

	public static function unregister(): void
	{
		if (function_exists('wpsc_delete_plugin')) {
			wpsc_delete_plugin(self::EXTENSION);
			if (!empty($GLOBALS[self::ROUTES])) {
				wp_cache_setting(self::ROUTES, []);
			}
		}
	}
}
