<?php

if (!defined('WPINC')) exit;

final class Dynamicpackages_Package_Dates
{
	private const HOOK = 'dynamicpackages_update_package_dates';
	private const BATCH_SIZE = 100;

	public function __construct()
	{
		// Existing installations do not run the activation hook on update.
		add_action('init', [self::class, 'schedule']);
		add_action(self::HOOK, [$this, 'refresh_published']);
		add_action('wp_after_insert_post', [$this, 'refresh_saved'], 10, 2);
	}

	public static function schedule(): void
	{
		if (wp_next_scheduled(self::HOOK) === false) {
			wp_schedule_event(time(), 'hourly', self::HOOK);
		}
	}

	public static function unschedule(): void
	{
		wp_clear_scheduled_hook(self::HOOK);
	}

	// An empty batch ends the scan. Null requests the original paged query.
	private static function next_published_batch(array $args, int &$last_id): ?array
	{
		global $wpdb;

		$ids = $wpdb->get_col($wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type = %s AND post_status = %s AND ID > %d
			ORDER BY ID ASC LIMIT %d",
			$args['post_type'],
			$args['post_status'],
			$last_id,
			self::BATCH_SIZE
		));
		if ($wpdb->last_error !== '') return null;
		if (!$ids) return [];

		$ids = array_map('intval', $ids);
		$next_id = end($ids);
		if ($next_id <= $last_id) return null;

		// WordPress ignores post__not_in when post__in is set, so the IDs alone
		// cannot reveal exclusions added by a pre_get_posts callback.
		$has_exclusions = false;
		$check_exclusions = static function (WP_Query $query) use ($ids, &$has_exclusions): void {
			if ($query->get('post__in') === $ids && $query->get('post__not_in')) {
				$has_exclusions = true;
			}
		};
		add_action('pre_get_posts', $check_exclusions, PHP_INT_MAX);
		try {
			$packages = get_posts($args + ['post__in' => $ids]);
		} finally {
			remove_action('pre_get_posts', $check_exclusions, PHP_INT_MAX);
		}
		if ($has_exclusions || array_map('intval', array_column($packages, 'ID')) !== $ids) {
			return null;
		}

		// Advance by the published post ID, before resolving translations.
		$last_id = $next_id;
		return $packages;
	}

	public function refresh_published(): void
	{
		$attempted = [];
		$fallback_sources = [];
		$args = [
			'post_type'              => 'packages',
			'post_status'            => 'publish',
			'posts_per_page'         => self::BATCH_SIZE,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'lang'                   => '',
			'update_post_term_cache' => false,
		];
		$last_id = 0;
		$use_cursor = true;
		$page = 1;
		do {
			$packages = $use_cursor ? self::next_published_batch($args, $last_id) : null;
			if ($packages === null) {
				// Filters or concurrent edits can shift earlier pages. Keep the attempted groups.
				$use_cursor = false;
				$packages = get_posts($args + ['paged' => $page++]);
			}

			foreach ($packages as $package) {
				$package_id = $package->ID;
				try {
					$package_id = dy_utilities::resolve_package_date_id($package_id, $fallback_sources);
					if (isset($attempted[$package_id])) {
						continue;
					}

					// Translations can appear on later pages, even after a failed refresh.
					$attempted[$package_id] = true;
					dy_utilities::update_package_date_in_db($package_id, resolve_language: false);
				} catch (Throwable $error) {
					write_log(
						[
							'message'    => 'Scheduled package date refresh failed.',
							'source_id'  => $package->ID,
							'package_id' => $package_id,
							'exception'  => get_class($error),
							'error'      => $error->getMessage(),
						],
						false,
						false,
						'ERROR'
					);
				}
			}
		} while (count($packages) === self::BATCH_SIZE);
	}

	public function refresh_saved(int $post_id, WP_Post $post): void
	{
		if ($post->post_type !== 'packages'
			|| in_array($post->post_status, ['auto-draft', 'trash'], true)
			|| (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
			return;
		}

		dy_utilities::update_package_date_in_db($post_id);
	}
}
