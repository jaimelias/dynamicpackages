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

	public function refresh_published(): void
	{
		$attempted = [];
		$page = 1;
		do {
			$packages = get_posts([
				'post_type'              => 'packages',
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH_SIZE,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'lang'                   => '',
				'update_post_term_cache' => false,
			]);

			foreach ($packages as $package) {
				$package_id = $package->ID;
				try {
					$package_id = dy_utilities::resolve_package_date_id($package_id);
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
			$page++;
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
