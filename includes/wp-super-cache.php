<?php

// Loaded from advanced-cache.php before WordPress, Polylang and DynamicPackages initialize.
if (!defined('WPINC') || !function_exists('add_cacheaction')) {
	return;
}

// Recover registrations left by older versions when WP Super Cache was disabled first.
if (defined('WP_ADMIN') && WP_ADMIN && function_exists('add_action')) {
	add_action('admin_init', static function (): void {
		// A single site's plugin list cannot establish inactivity across a network.
		if (defined('DYNAMICPACKAGES_VERSION') || is_multisite() || !function_exists('is_plugin_active')
			|| is_plugin_active(plugin_basename(dirname(__DIR__) . '/dynamicpackages.php'))) {
			return;
		}

		require_once __DIR__ . '/class-dynamicpackages-super-cache.php';
		Dynamicpackages_Super_Cache::unregister();
	});
}

add_cacheaction('cache_init', static function (mixed $value): mixed {
	global $wp_cache_request_uri, $dynamicpackages_wpsc_routes;

	if (!isset($dynamicpackages_wpsc_routes['version'])) {
		return $value;
	}

	// Skip the rewrite rules entirely for visitors without the cookie.
	require_once dirname(__DIR__) . '/dy-core/helpers/queries.php';
	if (!cookie_has('has_user_logged_in')) {
		return $value;
	}

	require_once __DIR__ . '/class-dynamicpackages-super-cache.php';
	if (!Dynamicpackages_Super_Cache::is_package_request($wp_cache_request_uri ?? '', $dynamicpackages_wpsc_routes)) {
		return $value;
	}

	if (!defined('WPSC_SERVE_DISABLED')) {
		define('WPSC_SERVE_DISABLED', true);
	}
	if (!defined('DONOTCACHEPAGE')) {
		define('DONOTCACHEPAGE', true);
	}

	return $value;
});
