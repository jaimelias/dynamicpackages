<?php
if (!defined('WPINC')) exit;

$package_id = (int) get_the_ID();
if (have_comments()):
	$rating = apply_filters('dy_reviews_get_rating', $package_id);
	?>
	<div id="dy_reviews">
		<h3>
			<?php if ($rating !== false): ?>
				<?php echo apply_filters('dy_reviews_wp_star_rating', $rating); ?>
				<?php esc_html_e('Rated', 'dynamicpackages'); ?> <span><?php echo esc_html($rating); ?></span>
			<?php endif; ?>
			<?php esc_html_e('Based on', 'dynamicpackages'); ?>
			<span><?php echo esc_html(get_comments_number($package_id)); ?></span>
			<?php esc_html_e('Review(s)', 'dynamicpackages'); ?>
		</h3>

		<div class="navigation">
			<div class="alignleft"><?php previous_comments_link(); ?></div>
			<div class="alignright"><?php next_comments_link(); ?></div>
		</div>

		<ul class="reviewlist small list-style-none">
			<?php do_action('dy_package_review_list'); ?>
		</ul>

		<div class="navigation">
			<div class="alignleft"><?php previous_comments_link(); ?></div>
			<div class="alignright"><?php next_comments_link(); ?></div>
		</div>
	</div>
<?php endif; ?>

<?php do_action('dy_package_review_form', $package_id); ?>
