<?php

if (!defined('WPINC')) exit;

class Dynamicpackages_Reviews
{
	private static array $cache = [];

	public function __construct()
	{
		$this->init();
	}

	public function init(): void
	{
		add_shortcode('package_reviews', [$this, 'get_total_reviews']);
		add_filter('comments_open', [$this, 'comments_open'], 10, 2);
		add_filter('preprocess_comment', [$this, 'require_comment']);
		add_filter('rest_pre_insert_comment', [$this, 'prepare_review'], 10, 2);
		add_action('add_meta_boxes_comment', [$this, 'add_rating_box']);
		add_action('edit_comment', [$this, 'edit_comment'], 10, 2);

		add_action('clean_comment_cache', [$this, 'clear_review_totals']);
		add_action('wp_cache_set_last_changed', [$this, 'clear_review_packages']);
		foreach (['added_comment_meta', 'updated_comment_meta', 'deleted_comment_meta'] as $hook) {
			add_action($hook, [$this, 'rating_meta_changed'], 10, 3);
		}

		add_filter('comments_template', [$this, 'template']);
		add_filter('comments_template_query_args', [$this, 'review_query_args']);
		add_filter('comments_template_top_level_query_args', [$this, 'review_query_args']);
		add_filter('get_comments_number', [$this, 'review_count'], 100, 2);
		add_action('dy_package_review_form', [$this, 'review_form']);
		add_action('dy_package_review_list', [$this, 'review_list']);
		add_action('dy_prepare_archive_reviews', [$this, 'prepare_archive_reviews']);
		add_filter('dy_reviews_stars', [$this, 'stars'], 10, 2);
		add_filter('dy_reviews_get_rating', [$this, 'get_rating']);
		add_filter('dy_reviews_wp_star_rating', [$this, 'get_stars']);
		add_filter('dy_package_aggregate_rating', [$this, 'total_reviews']);
		add_filter('minimal_ld_json', [$this, 'ratings_ld_json']);
	}

	public function comments_open(bool $open, int $post_id): bool
	{
		if (!$open || $post_id <= 0 || get_post_type($post_id) !== 'packages') {
			return $open;
		}

		return dy_validators::can_edit_package($post_id);
	}

	private static function valid_nonce(string $action): bool
	{
		$nonce = Dynamicpackages_Params::get('review_details', 'dy_review_nonce');
		return is_string($nonce) && $nonce !== '' && wp_verify_nonce($nonce, $action) !== false;
	}

	private static function get_submitted_rating(?WP_REST_Request $request = null): ?int
	{
		$value = $request ? $request->get_param('dy_rating') : Dynamicpackages_Params::get('review_details', 'dy_rating');
		if (is_string($value) && strlen($value) === 1 && ctype_digit($value)) {
			$value = (int) $value;
		}
		return is_int($value) && $value >= 1 && $value <= 5 ? $value : null;
	}

	public function require_comment(array $data): array
	{
		$review = $this->prepare_review($data);
		if ($review instanceof WP_Error) {
			wp_die(esc_html($review->get_error_message()), '', ['response' => $review->get_error_data()['status']]);
		}
		return $review;
	}

	// The REST controller authenticates the request and inserts without preprocess_comment.
	public function prepare_review(array|WP_Error $data, ?WP_REST_Request $request = null): array|WP_Error
	{
		if ($data instanceof WP_Error) {
			return $data;
		}
		$post_id = (int) ($data['comment_post_ID'] ?? 0);
		if ($post_id <= 0 || get_post_type($post_id) !== 'packages') {
			return $data;
		}

		if (!dy_validators::can_edit_package($post_id) || (!$request && !self::valid_nonce('dy_review_' . $post_id))) {
			return new WP_Error('dy_review_forbidden', __('You cannot add a review to this package.', 'dynamicpackages'), ['status' => 403]);
		}
		$rating = self::get_submitted_rating($request);
		if ($rating === null) {
			return new WP_Error('dy_invalid_rating', __('Please select a rating from 1 to 5.', 'dynamicpackages'), ['status' => 400]);
		}

		$data['comment_meta']['dy_rating'] = $rating;
		if (!$request) {
			$alias = Dynamicpackages_Params::get('review_details', 'dy_alias');
			if (is_string($alias) && $alias !== '') {
				$data['comment_author'] = wp_slash($alias);
			}
		}
		return $data;
	}

	public function add_rating_box(WP_Comment $comment): void
	{
		if (dy_validators::can_edit_package((int) $comment->comment_post_ID) && current_user_can('edit_comment', $comment->comment_ID)) {
			add_meta_box('dy_rating', __('Dynamic Packages', 'dynamicpackages'), [$this, 'edit_field'], 'comment', 'normal');
		}
	}

	public function edit_field(WP_Comment $comment): void
	{
		wp_nonce_field('dy_edit_review_' . $comment->comment_ID, 'dy_review_nonce', false);
		$this->rating_field((int) get_comment_meta($comment->comment_ID, 'dy_rating', true));
	}

	public function edit_comment(int $comment_id, array $data): void
	{
		if (!self::valid_nonce('dy_edit_review_' . $comment_id)
			|| !dy_validators::can_edit_package((int) ($data['comment_post_ID'] ?? 0))
			|| !current_user_can('edit_comment', $comment_id)) {
			return;
		}

		$rating = self::get_submitted_rating();
		if ($rating !== null) {
			update_comment_meta($comment_id, 'dy_rating', $rating);
		}
	}

	public function review_form(int $post_id): void
	{
		if (!is_user_logged_in()) {
			return;
		}

		// comment_form() checks comments_open() before rendering the logged-in fields.
		$fields = function () use ($post_id): void {
			wp_nonce_field('dy_review_' . $post_id, 'dy_review_nonce', false);
			$alias_id = wp_unique_id('dy-review-alias-');
			?>
			<div>
				<label for="<?php echo esc_attr($alias_id); ?>"><?php esc_html_e('Alias', 'dynamicpackages'); ?></label>
				<input type="text" id="<?php echo esc_attr($alias_id); ?>" name="dy_alias" value="" />
			</div><br/>
			<?php
			$this->rating_field();
		};

		add_action('comment_form_logged_in_after', $fields);
		comment_form([
			'title_reply'  => __('Leave a Review', 'dynamicpackages'),
			'label_submit' => __('Post a Review', 'dynamicpackages'),
		], $post_id);
		remove_action('comment_form_logged_in_after', $fields);
	}

	private function rating_field(int $selected = 0): void
	{
		$id = wp_unique_id('dy-review-rating-');
		$labels = [
			5 => __('Excellent', 'dynamicpackages'),
			4 => __('Good', 'dynamicpackages'),
			3 => __('Average', 'dynamicpackages'),
			2 => __('Bad', 'dynamicpackages'),
			1 => __('Very Bad', 'dynamicpackages'),
		];
		?>
		<div>
			<label for="<?php echo esc_attr($id); ?>"><?php esc_html_e('Rating', 'dynamicpackages'); ?></label>
			<select id="<?php echo esc_attr($id); ?>" name="dy_rating" class="bottom-20" required>
				<?php foreach ($labels as $rating => $label): ?>
					<option value="<?php echo (int) $rating; ?>" <?php selected($selected, $rating); ?>>
						<?php echo $this->get_stars($rating); ?> - <?php echo esc_html($label); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	public function template(string $template): string
	{
		return get_post_type() === 'packages'
			? dirname(__DIR__) . '/public/partials/reviews-template.php'
			: $template;
	}

	private static function get_review_post_ids(int $post_id): array
	{
		global $wpdb;
		$site = $wpdb->comments;
		if (isset(self::$cache['translations'][$site][$post_id])) {
			return self::$cache['translations'][$site][$post_id];
		}

		$ids = dy_utilities::package_translation_ids($post_id);
		// Keep the WordPress comment query identical whichever translation loads first.
		sort($ids, SORT_NUMERIC);
		foreach ($ids as $id) {
			self::$cache['translations'][$site][$id] = $ids;
		}
		return $ids;
	}

	// Use the same translation group for the page offset and the actual comments.
	public function review_query_args(array $args): array
	{
		$post_id = (int) ($args['post_id'] ?? 0);
		if ($post_id <= 0 || get_post_type($post_id) !== 'packages') {
			return $args;
		}

		unset($args['post_id']);
		$args['post__in'] = self::get_review_post_ids($post_id);
		if (empty($args['count'])) {
			// WordPress paginates oldest first. Reverse the displayed page in review_list().
			$args['orderby'] = 'comment_date';
			$args['order'] = 'ASC';
		}
		return $args;
	}

	// Only product structured data needs all of the approved comment objects.
	public function get_comments(int $id): array
	{
		if ($id <= 0 || get_post_type($id) !== 'packages') {
			return [];
		}
		return get_comments([
			'post__in' => self::get_review_post_ids($id),
			'status'   => 'approve',
			'orderby'  => 'comment_date',
			'order'    => 'DESC',
		]);
	}

	public function review_list(): void
	{
		wp_list_comments([
			'callback'          => [$this, 'review_callback'],
			'reverse_top_level' => true,
		]);
	}

	public function review_callback(WP_Comment $comment, array $args, int $depth): void
	{
		$div = $args['style'] === 'div';
		$tag = $div ? 'div' : 'li';
		$id = (int) $comment->comment_ID;
		$rating = get_comment_meta($id, 'dy_rating', true);
		?>
		<<?php echo $tag; ?> <?php comment_class(empty($args['has_children']) ? '' : 'parent'); ?> id="review-<?php echo $id; ?>">
			<?php if (!$div): ?>
				<div id="comment-<?php echo $id; ?>" class="dy_review">
			<?php endif; ?>
			<?php if ((string) $comment->comment_approved === '0'): ?>
				<em class="review-awaiting-moderation"><?php esc_html_e('Your review is awaiting moderation.', 'dynamicpackages'); ?></em><br/>
			<?php endif; ?>
			<p class="semibold large">
				<span><strong><?php echo esc_html(get_comment_author($comment)); ?></strong> <small><?php echo $this->wp_star_rating($rating); ?></small></span>
				<span class="text-muted"><?php echo esc_html(get_comment_date('', $comment)); ?></span>
				<small><?php edit_comment_link(__('Edit', 'dynamicpackages'), ' ', ' '); ?></small>
			</p>
			<div><?php comment_text($comment); ?></div>
			<?php if (!$div): ?>
				</div><hr/>
			<?php endif;
	}

	public function prepare_archive_reviews(WP_Query $query): void
	{
		$ids = [];
		foreach ($query->posts as $post) {
			if ($post instanceof WP_Post && $post->post_type === 'packages' && (int) $post->post_parent === 0) {
				$ids[] = $post->ID;
			}
		}
		self::prime_review_stats($ids);
	}

	// Read only the first rating per comment, matching get_comment_meta(..., true).
	private static function review_sql(array $ids, bool $by_post): string
	{
		global $wpdb;

		$version = get_bloginfo('version');
		$types = '';
		if (version_compare($version, '6.9', '>=')) {
			$types = " AND c.comment_type <> 'note'";
		}
		if (version_compare($version, '7.2', '>=')) {
			$types .= " AND c.comment_type <> 'reaction'";
		}

		$columns = $by_post ? "c.comment_post_ID, COUNT(NULLIF(m.meta_value, '')) AS rating_count," : '';
		$group = $by_post ? 'GROUP BY c.comment_post_ID' : '';
		$placeholders = implode(',', array_fill(0, count($ids), '%d'));
		return $wpdb->prepare(
			"SELECT $columns COUNT(*) AS review_count, SUM(m.meta_value) AS rating_sum
			 FROM {$wpdb->comments} c
			 LEFT JOIN {$wpdb->commentmeta} m ON m.meta_id = (
			     SELECT r.meta_id FROM {$wpdb->commentmeta} r
			     WHERE r.comment_id = c.comment_ID AND r.meta_key = 'dy_rating'
			     ORDER BY r.meta_id LIMIT 1
			 )
			 WHERE c.comment_approved = '1' AND c.comment_post_ID IN ($placeholders) $types
			 $group",
			$ids
		);
	}

	// One grouped query per archive page. Translations share a small summary.
	private static function prime_review_stats(array $post_ids): void
	{
		global $wpdb;
		$site = $wpdb->comments;
		$groups = [];
		$pending = [];
		foreach ($post_ids as $post_id) {
			if (isset(self::$cache['stats'][$site][$post_id]) || isset($pending[$post_id])) {
				continue;
			}
			$ids = self::get_review_post_ids($post_id);
			$groups[] = $ids;
			foreach ($ids as $id) {
				$pending[$id] = true;
			}
		}
		if (!$pending) {
			return;
		}

		$rows = $wpdb->get_results(self::review_sql(array_keys($pending), true), OBJECT_K);
		if ($wpdb->last_error) {
			return;
		}
		foreach ($groups as $ids) {
			$count = $rated = 0;
			$sum = 0.0;
			foreach ($ids as $id) {
				$count += (int) ($rows[$id]->review_count ?? 0);
				$rated += (int) ($rows[$id]->rating_count ?? 0);
				$sum += (float) ($rows[$id]->rating_sum ?? 0);
			}
			$stats = ['count' => $count, 'rating' => $rated ? money($sum / $rated) : false];
			foreach ($ids as $id) {
				self::$cache['stats'][$site][$id] = $stats;
			}
		}
	}

	public function get_rating(int $id): string|false
	{
		global $wpdb;
		if ($id <= 0) {
			return false;
		}
		if (!isset(self::$cache['stats'][$wpdb->comments][$id])) {
			if (get_post_type($id) !== 'packages') {
				return false;
			}
			self::prime_review_stats([$id]);
		}
		return self::$cache['stats'][$wpdb->comments][$id]['rating'] ?? false;
	}

	public function review_count(int|string $count, int $post_id): int|string
	{
		global $wpdb;
		if (is_admin() || $post_id <= 0) {
			return $count;
		}

		if (isset(self::$cache['stats'][$wpdb->comments][$post_id])) {
			return self::$cache['stats'][$wpdb->comments][$post_id]['count'];
		}
		if (!function_exists('pll_get_post_translations') || get_post_type($post_id) !== 'packages') {
			return $count;
		}

		// A count alone (e.g. during schema validation) needs no rating query.
		foreach (self::get_review_post_ids($post_id) as $id) {
			if ($id !== $post_id) {
				$count += (int) (get_post($id)->comment_count ?? 0);
			}
		}
		return $count;
	}

	public function stars(int $the_id, bool $compact = false): string
	{
		if ($the_id <= 0 || get_post_type($the_id) !== 'packages') {
			return '';
		}

		$count = (int) get_comments_number($the_id);
		if ($count <= 0) {
			return '';
		}

		$rating = $this->get_rating($the_id);
		if ($rating === false) {
			return '';
		}
		if ($compact) {
			return sprintf(
				'<span class="dashicons dashicons-star-filled" aria-hidden="true"></span> %s <span>(%s)</span>',
				esc_html(number_format_i18n((float) $rating, 1)),
				/* translators: %s is the number of reviews. */
				esc_html(sprintf(_n('%s review', '%s reviews', $count, 'dynamicpackages'), number_format_i18n($count)))
			);
		}

		$rating_html = $this->wp_star_rating($rating);
		$reviews_txt = esc_html__('reviews', 'dynamicpackages');
		$count_txt = esc_html((string) $count);
		if (is_singular('packages')) {
			return sprintf('<a href="#dy_reviews">%s %s %s</a>', $rating_html, $count_txt, $reviews_txt);
		}
		return sprintf('<span>%s <span>%s</span> %s</span>', $rating_html, $count_txt, $reviews_txt);
	}

	public function get_stars(int|float|string|false $number): string
	{
		$number = (int) $number;
		return $number >= 1 && $number <= 5 ? str_repeat('&#9733;', $number) : '';
	}

	public function wp_star_rating(int|float|string|null $rating): string
	{
		if ($rating === null || $rating === '') {
			return '';
		}

		// Clamp between 0 and 5
		$rating = max(0.0, min(5.0, (float) $rating));

		$full_stars = (int) $rating;
		$half_stars = (int) ($rating - $full_stars >= 0.5);
		$empty_stars = 5 - $full_stars - $half_stars;

		return sprintf(
			'<span class="star-rating dy-review-stars" aria-label="%s out of 5">%s%s%s</span>',
			esc_attr((string) $rating),
			str_repeat('<span class="star star-full" aria-hidden="true"></span>', $full_stars),
			str_repeat('<span class="star star-half" aria-hidden="true"></span>', $half_stars),
			str_repeat('<span class="star star-empty" aria-hidden="true"></span>', $empty_stars)
		);
	}

	public function clear_review_totals(): void
	{
		unset(self::$cache['total_reviews'], self::$cache['stats']);
	}

	public function clear_review_packages(string $group): void
	{
		if ($group === 'posts' || $group === 'terms') {
			unset(self::$cache['review_package_ids'], self::$cache['translations']);
			$this->clear_review_totals();
		} elseif ($group === 'comment') {
			$this->clear_review_totals();
		}
	}

	public function rating_meta_changed(int|array $meta_ids, int $comment_id, string $key): void
	{
		if ($key === 'dy_rating') {
			$this->clear_review_totals();
		}
	}

	public function ratings_ld_json(mixed $arr = []): mixed
	{
		if (!is_array($arr) || !array_key_exists('organization', $arr)) {
			return $arr;
		}

		$rating = apply_filters('dy_package_aggregate_rating', []);
		if (is_array($rating) && (int) ($rating['reviewCount'] ?? 0) > 0) {
			$arr['organization']['aggregateRating'] = $rating;
		}
		return $arr;
	}

	private static function visible_package_ids(): array
	{
		$args = [
			'post_parent'    => 0,
			'post_type'      => 'packages',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'none',
			'no_found_rows'  => true,
		];
		$languages = get_languages();
		if ($languages !== []) {
			$args['lang'] = $languages;
		}
		return (new WP_Query($args))->posts;
	}

	public function total_reviews(mixed $output = []): mixed
	{
		global $wpdb;

		// The language list and WordPress version are fixed for this request.
		$cache_key = $wpdb->comments . ':' . get_current_user_id();
		if (isset(self::$cache['total_reviews'][$cache_key])) {
			return self::$cache['total_reviews'][$cache_key] ?: $output;
		}

		// Rating and moderation changes only require a fresh aggregate.
		$ids = self::$cache['review_package_ids'][$cache_key] ??= self::visible_package_ids();
		if (!$ids) {
			self::$cache['total_reviews'][$cache_key] = [];
			return $output;
		}

		// The organization average includes unrated comments in its denominator.
		$row = $wpdb->get_row(self::review_sql($ids, false));
		if (!$row) {
			return $output;
		}

		$count = (int) $row->review_count;
		self::$cache['total_reviews'][$cache_key] = $count > 0 ? [
			'ratingValue' => money((float) $row->rating_sum / $count),
			'reviewCount' => $count,
			'@type' => 'AggregateRating',
		] : [];

		return self::$cache['total_reviews'][$cache_key] ?: $output;
	}

	public function get_total_reviews(): string
	{
		$reviews = $this->total_reviews();

		return is_array($reviews) && isset($reviews['ratingValue'], $reviews['reviewCount'])
			? $this->print_total_reviews($reviews)
			: '';
	}

	public function print_total_reviews(array $reviews): string
	{
		$rating = $reviews['ratingValue'];

		return sprintf(
			'<div class="dy_total_reviews">
				<div>%s %s <span class="rating">%s</span></div>
				<div>%s <span class="count">%s</span> %s</div>
			</div>',
			esc_html(get_bloginfo(show: 'name', filter: 'display')),
			esc_html__('is rated', 'dynamicpackages'),
			esc_html($rating),
			$this->wp_star_rating($rating),
			esc_html($reviews['reviewCount']),
			esc_html__('reviews', 'dynamicpackages')
		);
	}
}
