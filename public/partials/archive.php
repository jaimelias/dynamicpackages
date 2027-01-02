<?php

/**
 * Dynamic Packages archive template.
 *
 * Builds the package query, applies archive filters and renders
 * the package grid, pagination and ItemList structured data.
 */

if (!defined('WPINC')) {
	exit;
}

$GLOBALS['dy_is_archive'] = true;

$posts_per_page = (int) ($dis_imp ?? 12);
$paged = (int) current_page_number();

$is_package_taxonomy = !($is_shortcode ?? false) && is_tax(['package_location', 'package_category']);

$args = [
	'post_type' => 'packages',
	'orderby' => 'menu_order',
	'order' => 'ASC',
	'post_parent' => 0, // Package hierarchy is independent of the selected taxonomy depth.
	'meta_query' => [],
	'paged' => $paged,
];

$term = $is_package_taxonomy ? get_queried_object() : null;
$active_filters = [];
$keywords = trim((string) Dynamicpackages_Params::get('search_filters', 'keywords'));

if ($keywords !== '') {
	$args['search_tax_query'] = true;
	$args['s'] = $keywords;
	$active_filters[] = '“' . $keywords . '”';
}

// A taxonomy URL fixes its own term. The other filter can narrow it further.
$args['tax_query'] = [];
foreach (['category' => $cat_imp ?? null, 'location' => $loc_imp ?? null] as $name => $terms) {
	$taxonomy = 'package_' . $name;

	if ($term instanceof WP_Term && $term->taxonomy === $taxonomy) {
		$args['tax_query'][] = [
			'taxonomy' => $taxonomy,
			'field' => 'term_id',
			'terms' => $term->term_id,
		];
		continue;
	}

	if ($is_package_taxonomy) {
		$terms = sanitize_title(Dynamicpackages_Params::get('search_filters', $name));
	}

	if (!$terms || $terms === 'any') {
		continue;
	}

	$args['tax_query'][] = [
		'taxonomy' => $taxonomy,
		'field' => 'slug',
		'terms' => $terms,
	];

	if (get_has($name)) {
		foreach ((array) $terms as $slug) {
			$selected_term = get_term_by('slug', $slug, $taxonomy);
			$active_filters[] = $selected_term instanceof WP_Term ? $selected_term->name : $slug;
		}
	}
}

if (count($args['tax_query']) > 1) {
	$args['tax_query']['relation'] = 'AND';
}

$sort = $is_package_taxonomy ? Dynamicpackages_Params::get('search_filters', 'sort') : ($sort_imp ?? null);
if ($sort && get_has('sort')) {
	$sort_labels = Dynamicpackages_Forms::archive_sort_options();
	if (isset($sort_labels[$sort])) {
		$active_filters[] = $sort_labels[$sort];
	}
}

$sort_args = match ($sort) {
	'new' => [
		'orderby' => 'date',
		'order' => 'DESC',
	],
	'low', 'high' => [
		'orderby' => 'meta_value_num',
		'meta_key' => 'package_starting_at',
		'order' => $sort === 'low' ? 'ASC' : 'DESC',
	],
	default => [],
};
$args = [...$args, ...$sort_args];

// Taxonomy archives and [packages] share the effective sort after URL overrides.
$days_ahead = match ($sort) {
	'today' => 0,
	'tomorrow' => 1,
	'week' => 7,
	'month' => 30,
	default => null,
};

if ($days_ahead !== null) {
	if (!defined('DONOTCACHEPAGE')) {
		define('DONOTCACHEPAGE', true);
	}

	// Preserve the inclusive date windows, including today through tomorrow.
	$today = new DateTimeImmutable('today');
	$args['meta_query'][] = [
		'key' => 'package_date',
		'type' => 'DATE',
		'value' => $today->format('Y-m-d'),
		'compare' => $days_ahead === 0 ? '=' : '>=',
	];
	if ($days_ahead > 0) {
		$args['meta_query'][] = [
			'key' => 'package_date',
			'type' => 'DATE',
			'value' => $today->modify("+$days_ahead days")->format('Y-m-d'),
			'compare' => '<=',
		];
	}
}

/*
 * Hide packages explicitly marked as package_display = 1.
 */
$args['meta_query'][] = [
	'key' => 'package_display',
	'value' => '1',
	'compare' => '!=',
];

$args['posts_per_page'] = $posts_per_page;

$archive_query = new WP_Query($args);
do_action('dy_prepare_archive_reviews', $archive_query);

$cols = max(1, (int) ($col_imp[0] ?? 3));
$show_excerpt = !dy_get_option('dy_archive_hide_excerpt');
$itemlist_elements = [];
?>

<?php if ($is_package_taxonomy): ?>
	<?php if ($term instanceof WP_Term && $term->description !== ''): ?>
		<div class="bottom-20 large">
			<?php echo (new Parsedown())->text(do_shortcode($term->description)); ?>
		</div>
	<?php endif; ?>
	<?php do_action('dy_package_filter_form'); ?>
<?php endif; ?>

<div id="dy_archive" class="dy_archive" style="--dy-columns: <?php echo esc_attr((string) $cols); ?>">
	<?php if ($active_filters): ?>
		<?php
		$clear_url = remove_query_arg(
			['keywords', 'category', 'location', 'sort', 'paged', 'page'],
			get_pagenum_link(1, false)
		);
		?>
		<div class="dy_active_filters">
			<span><?php echo esc_html(implode(' · ', $active_filters)); ?></span>
			<a href="<?php echo esc_url($clear_url); ?>"><?php esc_html_e('Clear filters', 'dynamicpackages'); ?></a>
		</div>
	<?php endif; ?>

	<?php if ($archive_query->have_posts()): ?>
		<div class="dy_package_grid">
			<?php while ($archive_query->have_posts()): ?>
				<?php
				$archive_query->the_post();
				global $post;

				// A posts filter can inject children after WordPress runs the query.
				if ((int) $post->post_parent !== 0) {
					continue;
				}

				$package_url = Dynamicpackages_Public::archive_package_url($post);
				$starting_at = max(0, (float) dy_utilities::starting_at_archive());
				$duration = dy_utilities::show_duration(true);
				$reviews = apply_filters('dy_reviews_stars', $post->ID, true);

				// For "Description: Name" titles, show both parts and retain the original for tracking.
				$title = $post->post_title;
				$subtitle = '';
				$parts = explode(': ', $title, 2);
				if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
					[$subtitle, $title] = $parts;
				}

				$itemlist_elements[] = [
					'@type' => 'ListItem',
					'position' => count($itemlist_elements) + 1,
					'url' => $package_url,
					'name' => $post->post_title,
				];
				?>
				<article class="dy_package">
					<div class="dy_thumbnail">
						<?php if (has_post_thumbnail()): ?>
							<?php the_post_thumbnail('thumbnail', ['class' => 'img-responsive']); ?>
						<?php else: ?>
							<span class="dy_photo_fallback dashicons dashicons-format-image" aria-hidden="true"></span>
						<?php endif; ?>
						<?php do_action('dy_show_event_date'); ?>
						<div class="dy_photo_labels">
							<?php do_action('dy_show_badge'); ?>
							<?php if ($reviews): ?>
								<div class="dy_reviews"><?php echo $reviews; ?></div>
							<?php endif; ?>
						</div>
					</div>

					<div class="dy_package_intro">
						<h3>
							<a class="dy_package_link" href="<?php echo esc_url($package_url); ?>"
								title="<?php echo esc_attr($post->post_title); ?>"
								data-starting-at="<?php echo esc_attr((string) $starting_at); ?>">
								<?php echo esc_html($title); ?>
							</a>
						</h3>
						<?php if ($subtitle !== ''): ?>
							<p><?php echo esc_html($subtitle); ?></p>
						<?php endif; ?>
						<?php if ($show_excerpt && has_excerpt()): ?>
							<p class="hide-sm"><?php echo wp_kses_post(get_the_excerpt()); ?></p>
						<?php endif; ?>
					</div>

					<div class="dy_package_facts">
						<?php if ($duration): ?>
							<span class="dy_duration">
								<span class="dashicons dashicons-clock" aria-hidden="true"></span>
								<?php echo esc_html($duration); ?>
							</span>
						<?php endif; ?>
						<?php echo apply_filters('dy_details', false); ?>
					</div>

					<footer class="dy_package_footer">
						<?php if ($starting_at > 0): ?>
							<div class="dy_package_price">
								<?php esc_html_e('From', 'dynamicpackages'); ?>
								<strong><?php echo esc_html(wrap_money_rounded($starting_at)); ?></strong>
								<small><?php echo esc_html(apply_filters('dy_price_type', false)); ?></small>
							</div>
						<?php endif; ?>
						<span class="dy_package_cta" aria-hidden="true">
							<?php esc_html_e('Details', 'dynamicpackages'); ?>
							<span class="dashicons dashicons-arrow-right-alt"></span>
						</span>
					</footer>
					<?php do_action('dy_edit_link'); ?>
				</article>
			<?php endwhile; ?>
		</div>
		<?php wp_reset_postdata(); ?>
	<?php else: ?>
		<div class="dy_archive_empty">
			<?php if ($active_filters): ?>
				<p><?php esc_html_e('No packages match your filters. Try another keyword or clear the filters.', 'dynamicpackages'); ?></p>
			<?php else: ?>
				<p><?php esc_html_e('No packages found.', 'dynamicpackages'); ?></p>
				<a href="<?php echo esc_url(Dynamicpackages_Forms::archive_url()); ?>"><?php esc_html_e('View all packages', 'dynamicpackages'); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>

<?php if (
	isset($pagination_imp)
	|| $is_package_taxonomy
): ?>

	<?php
	do_action(
		'dy_archive_pagination',
		[
			'archive_query' => $archive_query,
			'posts_per_page' => $posts_per_page,
		]
	);
	?>

<?php endif; ?>


<?php
if ($itemlist_elements !== []) {
	$ld = [
		'@context' => 'https://schema.org',
		'@type' => 'ItemList',
		'name' => 'Product listing',
		'numberOfItems' => count($itemlist_elements),
		'itemListElement' => $itemlist_elements,
	];

	printf(
		'<script type="application/ld+json" id="json_ld_item_list">%s</script>',
		wp_json_encode(
			$ld,
			JSON_UNESCAPED_SLASHES
			| JSON_HEX_TAG
			| JSON_UNESCAPED_UNICODE
			| JSON_PRETTY_PRINT
		)
	);
}
?>
