<?php 

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Reviews
{
	private static $cache = [];

	function __construct()
	{
		$this->init();
	}
	
	public function init(): void
	{
		add_shortcode('package_reviews', [$this, 'get_total_reviews']);
		add_action('comment_form_logged_in_after', [$this, 'field']);
		add_action('comment_form_after_fields', [$this, 'field']);
		add_action('comment_post', [$this, 'save_comment'], 10);
		add_action('edit_comment', [$this, 'edit_comment'], 10);
		add_action('clean_comment_cache', [$this, 'clear_review_totals']);
		add_action('wp_cache_set_last_changed', [$this, 'clear_review_packages']);
		foreach (['added_comment_meta', 'updated_comment_meta', 'deleted_comment_meta'] as $hook) {
			add_action($hook, [$this, 'rating_meta_changed'], 10, 3);
		}
		add_filter('preprocess_comment', [$this, 'require_comment']);
		add_action('admin_init', [$this, 'run']);
		add_filter('comments_template', [$this, 'template']);
		add_filter('comment_reply_link', [$this, 'reply_link']);
		add_filter('wp_list_comments_args', [$this, 'add_callback']);
		add_filter('comments_array', [$this, 'ppl_merge_comments'], 10, 2);
		add_filter('comments_array', [$this, 'order_by_date'], 200, 2);
		add_filter('get_comments_number', [$this, 'ppl_merge_comment_count'], 100, 2);
		add_action('wp', [$this, 'ppl_remove_comments_filter']);
		add_filter('comment_form_defaults', [$this, 'comment_defaults']);
		add_action('wp_head', [$this, 'css']);
		add_filter('dy_reviews_stars', [$this, 'stars'], 10, 2);
		add_filter('dy_reviews_get_rating', [$this, 'get_rating'], 10);
		add_filter('dy_reviews_wp_star_rating', [$this, 'get_stars'], 10);
		add_filter('dy_package_aggregate_rating', [$this, 'total_reviews']);
		add_filter('minimal_ld_json', [$this, 'ratings_ld_json'], 10);
	}
	

	public function ratings_ld_json($arr = []) {

		if(is_array($arr) && array_key_exists('organization', $arr)) {

			$rating = apply_filters('dy_package_aggregate_rating', []);

			if(is_array($rating) && array_key_exists('reviewCount', $rating) && intval($rating['reviewCount']) > 0) {
				$arr['organization']['aggregateRating'] = $rating;
			}
			
		}

		return $arr;

	}

	public function stars($the_id, bool $compact = false)
	{
		if (!has_package()) {
			return '';
		}

		$count = get_comments_number();
		if ($count <= 0) {
			return '';
		}

		if ($compact) {
			$rating = $this->get_rating($the_id);
			if (!$rating) {
				return '';
			}

			return sprintf(
				'<span class="dashicons dashicons-star-filled" aria-hidden="true"></span> %s <span>(%s)</span>',
				esc_html(number_format_i18n((float) $rating, 1)),
				/* translators: %s is the number of reviews. */
				esc_html(sprintf(_n('%s review', '%s reviews', $count, 'dynamicpackages'), number_format_i18n($count)))
			);
		}

		require_once ABSPATH . 'wp-admin/includes/template.php';

		$rating_html = $this->wp_star_rating($this->get_rating($the_id));
		$reviews_txt = esc_html(__('reviews', 'dynamicpackages'));
		$count_txt   = esc_html($count);

		if (is_singular('packages')) {
			// e.g. <a href="#dy_reviews">[stars] 12 reviews</a>
			$stars = sprintf('%s %s %s', $rating_html, $count_txt, $reviews_txt);
			return sprintf('<a href="#dy_reviews">%s</a>', $stars);
		}

		// e.g. <span>[stars] <span>12</span> reviews</span>
		$stars = sprintf('%s <span>%s</span> %s', $rating_html, $count_txt, $reviews_txt);
		return sprintf('<span>%s</span>', $stars);
	}

	
	public function template($template)
	{		
		if(has_package())
		{
			$template = plugin_dir_path(dirname( __FILE__ )) . 'public/partials/reviews-template.php';
		}
				
		return $template;
	}
	
	public function run()
	{
		add_meta_box('dy_rating', __('Dynamic Packages'), array($this, 'field'), 'comment', 'normal');
	}
	
	public function field($field) {
		
		$selected = 0;
		$field_prefix = wp_unique_id('dy-review-');
		
		if(is_admin())
		{
			$comment_meta = get_comment_meta($field->comment_ID, 'dy_rating', true);
			
			if($comment_meta)
			{
				if($comment_meta > 0)
				{
					$selected = $comment_meta;
				}
			}
			
		}
		
		?>
			<?php if(!is_admin() && is_user_logged_in()): ?>
				<?php $user = wp_get_current_user(); $allowed_roles = array('editor', 'administrator', 'author', 'contributor'); ?>
				<?php if( array_intersect($allowed_roles, $user->roles ) ): ?> 
					<div>
						<div>
							<label for="<?php echo esc_attr($field_prefix . '-alias'); ?>"><?php echo (esc_html__('Alias', 'dynamicpackages')); ?></label>
						</div>
						<div>
							<input type="text" id="<?php echo esc_attr($field_prefix . '-alias'); ?>" name="dy_alias" value="" />
						</div>
					</div><br/>
					<?php endif; ?>
			<?php endif; ?>

			<div>
				<div>
					<label for="<?php echo esc_attr($field_prefix . '-rating'); ?>"><?php echo (esc_html__('Rating', 'dynamicpackages')); ?></label>
				</div>
				<div>
					<select id="<?php echo esc_attr($field_prefix . '-rating'); ?>" name="dy_rating" class="bottom-20">
						<option value="5" <?php selected($selected, 5); ?>><?php echo $this->get_stars(5); ?> - <?php echo (esc_html__('Excellent', 'dynamicpackages')); ?></option>
						<option value="4" <?php selected($selected, 4); ?>><?php echo $this->get_stars(4); ?> - <?php echo (esc_html__('Good', 'dynamicpackages')); ?></option>
						<option value="3" <?php selected($selected, 3); ?>><?php echo $this->get_stars(3); ?> - <?php echo (esc_html__('Average', 'dynamicpackages')); ?></option>
						<option value="2" <?php selected($selected, 2); ?>><?php echo $this->get_stars(2); ?> - <?php echo (esc_html__('Bad', 'dynamicpackages')); ?></option>
						<option value="1" <?php selected($selected, 1); ?>><?php echo $this->get_stars(1); ?> - <?php echo (esc_html__('Very Bad', 'dynamicpackages')); ?></option>
					</select>
				</div>
			</div>
		<?php
	}

	public static function is_valid_dy_rating_value() {
		$dy_rating = secure_post('dy_rating', 0, 'absint');
		return $dy_rating >= 1 && $dy_rating <= 5;
	}
	
	public function save_comment($comment_id)
	{
		$dy_rating = secure_post('dy_rating', 0, 'absint');

		if(!$this->is_valid_dy_rating_value()) {
			return;
		}

		add_comment_meta($comment_id, 'dy_rating', $dy_rating );
	}
	
	public function edit_comment($comment_id)
	{
		$dy_rating = secure_post('dy_rating', 0, 'absint');

		if(!$this->is_valid_dy_rating_value()) {
			return;
		}

		update_comment_meta( $comment_id, 'dy_rating', $dy_rating );
	}
	
	public function require_comment($commentdata) {

		if (!is_admin() && !$this->is_valid_dy_rating_value()) {
			wp_die(
				__(
					'Error: You did not add a rating. Hit the Back button on your Web browser and resubmit your comment with a rating.',
					'dynamicpackages'
				)
			);
		}
		
		if(post_has('dy_alias'))
		{
			$commentdata['comment_author'] = secure_post('dy_alias');
			
			
			//random date
			$start = strtotime('-4 months');
			$end = strtotime('now');
			$random = mt_rand($start, $end);
			$commentdata['comment_date'] = esc_html(date('Y-m-d H:i:s', $random));
		}
		
		return $commentdata;
	}

	public function get_comments($id)
	{
		$comments = [];
		$cache_key = 'dy_get_comments_' . $id;

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		$comments = get_approved_comments($id);		
		global $polylang;
		
		if(isset($polylang))
		{
			$translationIds = PLL()->model->post->get_translations($id);
			$batches = [];
			
			foreach ( $translationIds as $key => $translationID )
			{
				if( $translationID !== $id ) 
				{
					$translatedPostComments = get_approved_comments($translationID);

					if($translatedPostComments)
					{
						$batches[] = $translatedPostComments;
					}
				}

			}
			if ($batches) $comments = array_merge($comments, ...$batches);
		}

        //store output in $cache
        self::$cache[$cache_key] = $comments;
        
		
		return $comments;
	}

	public function get_rating($id)
	{

		$output = false;
		$cache_key = 'dy_get_rating_' . $id;

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		$comments = $this->get_comments($id);

		if ( $comments )
		{
			$i = 0;
			$total = 0;
			
			foreach( $comments as $comment )
			{
				$rate = get_comment_meta( $comment->comment_ID, 'dy_rating', true );
				
				if( isset( $rate ) && '' !== $rate )
				{
					$i++;
					$total += $rate;
				}
			}

			if ( $i !== 0  )
			{
				$output = money($total / $i);
			}
		}

        //store output in $cache
        self::$cache[$cache_key] = $output;

		return $output;
		
	}

	public function reply_link($args)
	{
		return null;
	}
	public function add_callback($args)
	{
		if(has_package())
		{
			$args['callback'] = array($this, 'review_callback');
		}
		return $args;
	}
	public function get_stars($number)
	{
		$number = intval($number);

		if($number > 0)
		{
			if($number === 1)
			{
				return '&#9733;';
			}
			else if($number === 2)
			{
				return '&#9733;&#9733;';
			}
			else if($number === 3)
			{
				return '&#9733;&#9733;&#9733;';
			}
			else if($number === 4)
			{
				return '&#9733;&#9733;&#9733;&#9733;';
			}
			else if($number === 5)
			{
				return '&#9733;&#9733;&#9733;&#9733;&#9733;';
			}			
		}
	}
	
	public function review_callback($comment, $args, $depth) {
		if ( 'div' === $args['style'] ) {
			$tag       = 'div';
			$add_below = 'review';
		} else {
			$tag       = 'li';
			$add_below = 'div-review';
		}?>
		<<?php echo $tag; ?> <?php comment_class( empty( $args['has_children'] ) ? '' : 'parent' ); ?> id="review-<?php comment_ID() ?>"><?php 
		if ( 'div' != $args['style'] ) { ?>
			<div id="comment-<?php comment_ID() ?>" class="dy_review"><?php
		} ?>
		
		<?php global $post; ?>
			
		
			<?php if($comment->comment_approved == '0' ){ ?>
				<em class="review-awaiting-moderation"><?php echo esc_html(__( 'Your review is awaiting moderation.', 'dynamicpackages' )); ?></em><br/><?php 
			} ?>
			
			<p class="semibold large">
				<span><strong><?php echo get_comment_author().'</strong> <small>'.$this->wp_star_rating(get_comment_meta($comment->comment_ID, 'dy_rating', true)).'</small>'; ?></span>
				<span class="text-muted"><?php echo get_comment_date(); ?></span> <small><?php edit_comment_link(__('Edit', 'dynamicpackages'), ' ', ' ' ); ?></small>
			</p>

			<div><?php comment_text(); ?></div>

		<div class="reply"><?php
				comment_reply_link([
					...$args,
					'add_below' => $add_below,
					'depth'     => $depth,
					'max_depth' => $args['max_depth'],
				]); ?>
		</div>
		<?php 
			if ( 'div' != $args['style'] ) : ?>
				</div><hr/><?php 
			endif;
	}
	
	public function order_by_date($comments, $post_ID)
	{
		if(!is_admin() && has_package())
		{
			global $review_order_by_date;
			
			if(isset($review_order_by_date))
			{
				return $review_order_by_date;
			}
			else
			{
				if(is_array($comments))
				{
					if(count($comments) > 0)
					{
						$comments = $this->array_sort($comments);
					}
				}
				
				$GLOBALS['review_order_by_date'] = $comments;
			}
		}
		
		return $comments;
	}
	
	public function array_sort($comments)
	{
		$output = [];
		
		for($x = 0; $x < count($comments); $x++)
		{
			$item = $comments[$x];
			$item->int_date = strtotime($item->comment_date);
			$output[] = $item;
		}
		
		usort($output, function($a, $b) { return $b->int_date - $a->int_date; });
		
		return $output;
	}	
	
	public function ppl_merge_comments($comments, $post_ID)
	{
		global $polylang;
		
		if(!is_admin() && has_package() && isset($polylang))
		{
			$translationIds = PLL()->model->post->get_translations($post_ID);
			$batches = [];
			
			foreach ( $translationIds as $key=>$translationID )
			{
				if( $translationID != $post_ID )
				{					
					$translatedPostComments = get_approved_comments($translationID);
					
					if ( $translatedPostComments )
					{
						$batches[] = $translatedPostComments;
					}
				}
			}
			
			if ($batches) $comments = array_merge($comments, ...$batches);
			if ( count($translationIds) >1 ) {
				usort($comments, array($this, 'ppl_sort_merged_comments'));
			}
		}
		return $comments;
	}
	public function ppl_sort_merged_comments($a, $b)
	{
		return $a->comment_ID - $b->comment_ID;
	}
	public function ppl_merge_comment_count($count, $post_ID)
	{
		global $polylang;
		
		if(!is_admin() && has_package() && isset($polylang))
		{
			$translationIds = PLL()->model->post->get_translations($post_ID);
		
			foreach ( $translationIds as $key=>$translationID ){
				if( $translationID != $post_ID ) {
					$translatedPost = get_post($translationID);
					if ( $translatedPost ) {
						$count = $count + $translatedPost->comment_count;
					}
				}
			}
		}
		return $count;
	}
	public function ppl_remove_comments_filter()
	{
		global $polylang;
		
		if(!is_admin() && has_package() && isset($polylang))
		{
			remove_filter('comments_clauses', array(&$polylang->filters, 'comments_clauses'));			
		}
	}
	public function comment_defaults($args)
	{
		if(!is_admin() && has_package())
		{
			$args['title_reply']  = __( 'Leave a Review', 'dynamicpackages');
			$args['label_submit'] = __( 'Post a Review', 'dynamicpackages');
			
			//production	
			if(!is_user_logged_in())
			{
				$args['must_log_in'] = null;
				$args['title_reply'] = null;
			}
		}

		return $args;
	}
	
	public function css()
	{
		?><style type="text/css">

			.star-rating .star-full:before {
				content: "\f155";
			}

			.star-rating .star-half:before {
				content: "\f459";
			}

			.star-rating .star-empty:before {
				content: "\f154";
			}

			.star-rating .star{
				color: orange;
				display: inline-block;
				font-family: dashicons;
				font-style: normal;
				line-height: 1;
				text-align: center;
				text-decoration: inherit;
				width: 20px;
				text-shadow: 1px 1px 1px rgba(0,0,0,0.2);
			}
		</style>		
		<?php
	}
	
	public function wp_star_rating( $rating ) {

		$output = '';

		if ( $rating !== null && $rating !== '' ) {
			// Normaliza a float y acota entre 0 y 5
			$rating = (float) $rating;
			$rating = max( 0.0, min( 5.0, $rating ) );

			

			// Cálculo de estrellas
			$full_stars = (int) floor( $rating );
			$fraction   = $rating - $full_stars;
			// Muestra media estrella sólo si la fracción >= 0.5 (ajusta el umbral si quieres)
			$half_stars = ( $fraction >= 0.5 ) ? 1 : 0;
			$empty_stars = 5 - $full_stars - $half_stars;

			// Guardas extras por si acaso (siempre 0..5)
			$full_stars  = max( 0, min( 5, $full_stars ) );
			$half_stars  = max( 0, min( 1, $half_stars ) );
			$empty_stars = max( 0, min( 5, $empty_stars ) );

			$output .= '<span class="star-rating" aria-label="' . ( function_exists( 'esc_attr' ) ? esc_attr( $rating ) : $rating ) . ' out of 5">';
			$output .= str_repeat( '<span class="star star-full" aria-hidden="true"></span>',  $full_stars );
			$output .= str_repeat( '<span class="star star-half" aria-hidden="true"></span>',  $half_stars );
			$output .= str_repeat( '<span class="star star-empty" aria-hidden="true"></span>', $empty_stars );
			$output .= '</span>';
		}

		return $output;
	}

	
	public function clear_review_totals(): void
	{
		unset(self::$cache['total_reviews']);
	}

	public function clear_review_packages(string $group): void
	{
		if ($group === 'posts' || $group === 'terms') {
			unset(self::$cache['review_package_ids'], self::$cache['total_reviews']);
		}
	}

	public function rating_meta_changed(int|array $meta_ids, int $comment_id, string $key): void
	{
		if ($key === 'dy_rating') {
			$this->clear_review_totals();
		}
	}

	public function total_reviews($output = [])
	{
		global $wpdb;

		$languages = get_languages();
		$version = get_bloginfo('version');
		$package_key = $wpdb->comments . ':' . get_current_user_id() . ':' . implode(',', $languages);
		$cache_key = $package_key . ':' . $version;
		if (isset(self::$cache['total_reviews'][$cache_key])) {
			return self::$cache['total_reviews'][$cache_key] ?: $output;
		}

		// Let WordPress and Polylang determine which parents this visitor can see.
		$args = [
			'post_parent'    => 0,
			'post_type'      => 'packages',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'no_found_rows'  => true,
		];
		if ($languages !== []) {
			$args['lang'] = $languages;
		}

		// Rating and moderation changes only require a fresh aggregate.
		$ids = self::$cache['review_package_ids'][$package_key] ??= (new WP_Query($args))->posts;
		if (!$ids) {
			self::$cache['total_reviews'][$cache_key] = [];
			return $output;
		}

		// Match the default comment types returned by get_approved_comments().
		$types = '';
		if (version_compare($version, '6.9', '>=')) {
			$types = " AND c.comment_type <> 'note'";
		}
		if (version_compare($version, '7.2', '>=')) {
			$types .= " AND c.comment_type <> 'reaction'";
		}

		// Count unrated comments too. The first meta row matches get_comment_meta(..., true).
		$placeholders = implode(',', array_fill(0, count($ids), '%d'));
		$row = $wpdb->get_row($wpdb->prepare(
			"SELECT COUNT(*) AS review_count,
			        SUM((SELECT m.meta_value FROM {$wpdb->commentmeta} m
			             WHERE m.comment_id = c.comment_ID AND m.meta_key = 'dy_rating'
			             ORDER BY m.meta_id LIMIT 1)) AS rating_sum
			 FROM {$wpdb->comments} c
			 WHERE c.comment_approved = '1' AND c.comment_post_ID IN ($placeholders) $types",
			$ids
		));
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
	

	public function get_total_reviews()
	{
		$output = '';
		$reviews = $this->total_reviews();

		if(is_array($reviews))
		{
			if(array_key_exists('ratingValue', $reviews) && array_key_exists('reviewCount', $reviews))
			{
				$output = $this->print_total_reviews($reviews);
			}
		}

		return $output;
	}

	public function print_total_reviews($reviews)
	{
		ob_start();
		
		?>
			<div class="dy_total_reviews">
					<div>
						<?php bloginfo('name'); ?> <?php echo (esc_html__('is rated', 'dynamicpackages')).' <span class="rating">'.esc_html($reviews['ratingValue']).'</span>'; ?>
					</div>
					<div>
						<?php echo $this->wp_star_rating($reviews['ratingValue']).' <span class="count">'.esc_html($reviews['reviewCount']).'</span> '.esc_html(__('reviews', 'dynamicpackages')); ?>
					</div>
			</div>
		<?php
		$output = ob_get_contents();
		ob_end_clean();		
		return $output;
	}
}

?>
