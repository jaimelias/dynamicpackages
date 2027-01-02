<?php
if ( ! defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Location_Category {

	private static $cache = [
		'term'        => [], // for translate_term_to_lang_slug: ["$taxonomy:$lang:$key" => "translated-slug"]
		'term_by_id'  => [], // ["$taxonomy:$id" => WP_Term|false]
		'term_by_slug'=> [], // ["$taxonomy:$slug" => WP_Term|false]
	];

	public function __construct() {
		$priority = 10;

		add_action('wp', [$this, 'remove_default_canonicals']);
		add_action('wp_head', [$this, 'location_category_canonical']);
		add_filter('pll_translation_url', [$this, 'location_category_alternate'], $priority, 2);
		add_filter('get_the_archive_title_prefix', [$this, 'archive_title_prefix']);
		add_filter('pre_get_document_title', [$this, 'wp_title'], $priority);
		add_filter('the_title', [$this, 'the_title'], $priority);
		add_filter('get_the_excerpt', [$this, 'get_the_excerpt'], $priority);
		add_action('admin_init', array($this, 'title_modifier'), 10, 2);
	}

	public function title_modifier()
	{
		$taxonomies = ['package_category', 'package_location'];
		
		for($x = 0; $x < count($taxonomies); $x++)
		{
			$tax = $taxonomies[$x];
			add_action($tax.'_edit_form_fields', array($this, 'title_form'), 10, 2);
			add_action( 'create_'.$tax, array($this, 'save_term'), 10, 2);
			add_action( 'edited_'.$tax, array($this, 'save_term'), 10, 2);
		}
	}	

	public function title_form($term)
	{
		$term_id = absint($term->term_id);

		$row = dy_taxonomy_form_row(
			'tax_title_modifier',
			__('Title Modifier', 'dynamicpackages')
		);

		dy_input_term_meta::text([
			'term_id' => $term_id,
			'key'     => 'tax_title_modifier',
			'prepend' => $row->prepend,
			'append'  => $row->append,
		]);
	}

	public function save_term($term_id) {
		
		$term_id = absint($term_id);

		if($term_id === 0 || !current_user_can('edit_term', $term_id))
		{
			return;
		}	
		
		if(post_has('tax_title_modifier'))
		{
			update_term_meta($term_id, 'tax_title_modifier', Dynamicpackages_Params::get('admin_details', 'tax_title_modifier'));
		}
	}



	/* ------------------------------------------------------------
	 * Public API kept identical in behavior
	 * ------------------------------------------------------------ */

	public function get_sort_title_labels() {
		// micro-cache the array so we don't rebuild it every time
		static $labels = null;
		if ( $labels !== null ) return $labels;

		$labels = array(
			'new'      => __('Newest', 'dynamicpackages'),
			'low'      => __('low to high', 'dynamicpackages'),
			'high'     => __('high to low', 'dynamicpackages'),
			'today'    => __('today', 'dynamicpackages'),
			'tomorrow' => __('tomorrow', 'dynamicpackages'),
			'week'     => __('next 7 days', 'dynamicpackages'),
			'month'    => __('next 30 days', 'dynamicpackages'),
		);
		return $labels;
	}

	/** Taxonomy labels can be registered before the frontend language is known. */
	public function archive_title_prefix(string $prefix): string
	{
		if (!is_tax(['package_category', 'package_location'])) {
			return $prefix;
		}

		return match ($prefix) {
			'Category:' => __('Category', 'dynamicpackages') . ':',
			'Location:' => __('Location', 'dynamicpackages') . ':',
			default => $prefix,
		};
	}

	public function the_title(mixed $title): string {
		$title = is_string($title) ? $title : '';

		if(!in_the_loop()) return $title;

		$q = get_queried_object();

		// --- Taxonomy archives: package_location / package_category ---
		if ( is_tax( 'package_location' ) || is_tax( 'package_category' ) ) {
			$base = single_term_title( '', false );
			$meta = ( $q && isset( $q->term_id ) ) ? (string) get_term_meta( (int) $q->term_id, 'tax_title_modifier', true ) : '';

			// Prefer meta if present; otherwise build default for package_location
			if ( $meta !== '' ) {
				$title = $meta;
			} else {
				$title = $base;

				if ( is_tax( 'package_location' ) ) {
					$title = sprintf(
						/* translators: %s: location name (wrapped in span.linkcolor) */
						__( 'Packages in %s', 'dynamicpackages' ),
						sprintf( '<span class="linkcolor">%s</span>', $title )
					);

					if ( ! empty( $q->parent ) ) {
						$parent = $this->get_term_cached( (int) $q->parent, 'package_location' );
						if ( $parent ) {
							$title = sprintf( '%s, %s', $title, $parent->name );
						}
					}
				}
			}

		// --- Filtered page (?keywords / category / location / sort) ---
		} elseif ( is_page() && dy_validators::validate_category_location() ) {
			$bits   = [ __( 'Find Packages', 'dynamicpackages' ) . ':' ];
			$catStr = '';
			$locStr = '';

			// keywords → “term”
			$kw = dy_sanitize_keywords(Dynamicpackages_Params::get('search_filters', 'keywords'));

			if ( $kw !== '' ) {
				$bits[] = sprintf( '“%s”', $kw );
			}

			// category name
			if ( get_has('category') ) {
				$slug = Dynamicpackages_Params::get('search_filters', 'category');
				if ( $slug !== '' && $slug !== 'any' ) {
					$cat = $this->get_term_by_slug_cached( $slug, 'package_category' );
					if ( $cat ) {
						$catStr = $cat->name;
					}
				}
			}
			if ( $catStr !== '' ) {
				$bits[] = $catStr;
			}

			// location name (with parent)
			if ( get_has('location') ) {
				$slug = Dynamicpackages_Params::get('search_filters', 'location');
				if ( $slug !== '' && $slug !== 'any' ) {
					$loc = $this->get_term_by_slug_cached( $slug, 'package_location' );
					if ( $loc ) {
						$locStr = $loc->name;
						if ( ! empty( $loc->parent ) ) {
							$parent = $this->get_term_cached( (int) $loc->parent, 'package_location' );
							if ( $parent ) {
								$locStr = sprintf( '%s, %s', $locStr, $parent->name );
							}
						}
						$bits[] = $locStr;
					}
				}
			}

			// sort label
			$sort = $this->sanitize_sort(Dynamicpackages_Params::get('search_filters', 'sort'));

			if ($sort !== null) {
				$labels = $this->get_sort_title_labels();

				if (isset($labels[$sort])) {
					$bits[] = sprintf('(%s)', $labels[$sort]);
				}
			}

			$title = trim( implode( ' ', $bits ) );
		}

		// pagination suffix
		$paged = $this->current_page_number();
		
		if ( $paged > 1 ) {
			$title = sprintf( '%s | %s %d', $title, esc_html__( 'Page', 'dynamicpackages' ), $paged );
		}

		return $title;
	}

	public function wp_title(mixed $title): string
	{
		$title = is_string($title) ? $title : '';

		$q = get_queried_object();

		if (is_tax()) {
			$base                = single_term_title('', false);
			$is_package_location = is_tax('package_location');
			$is_package_category = is_tax('package_category');

			if ($is_package_location || $is_package_category) {
				$meta = ($q && isset($q->term_id))
					? (string) get_term_meta((int) $q->term_id, 'tax_title_modifier', true)
					: '';

				if ($meta !== '') {
					$base = $meta;
				} elseif ($is_package_location) {
					$place = $base;

					if (!empty($q->parent)) {
						$parent = $this->get_term_cached((int) $q->parent, 'package_location');

						if ($parent) {
							$place = sprintf('%s, %s', $place, $parent->name);
						}
					}

					$base = sprintf(__('Packages in %s', 'dynamicpackages'), $place);
				}
			}

			return $this->build_wp_title([$base]);
		}

		if (is_page() && dy_validators::validate_category_location()) {
			$bits = [
				sprintf('%s:', __('Find Packages', 'dynamicpackages'))
			];

			$keywords = dy_sanitize_keywords(Dynamicpackages_Params::get('search_filters', 'keywords'));

			if ($keywords !== '') {
				$bits[] = sprintf('“%s”', $keywords);
			}

			if (get_has('category')) {
				$slug = Dynamicpackages_Params::get('search_filters', 'category');

				if ($slug !== '' && $slug !== 'any') {
					$category = $this->get_term_by_slug_cached($slug, 'package_category');

					if ($category) {
						$bits[] = $category->name;
					}
				}
			}

			if (get_has('location')) {
				$slug = Dynamicpackages_Params::get('search_filters', 'location');

				if ($slug !== '' && $slug !== 'any') {
					$location = $this->get_term_by_slug_cached($slug, 'package_location');

					if ($location) {
						$location_name = $location->name;

						if (!empty($location->parent)) {
							$parent = $this->get_term_cached((int) $location->parent, 'package_location');

							if ($parent) {
								$location_name = sprintf(
									'%s, %s',
									$location_name,
									$parent->name
								);
							}
						}

						$bits[] = $location_name;
					}
				}
			}

			$sort = $this->sanitize_sort(Dynamicpackages_Params::get('search_filters', 'sort'));

			if ($sort !== null) {
				$labels = $this->get_sort_title_labels();

				if (isset($labels[$sort])) {
					$bits[] = sprintf('(%s)', $labels[$sort]);
				}
			}

			return $this->build_wp_title([
				trim(implode(' ', $bits))
			]);
		}

		return $title;
	}

	private function build_wp_title(array $parts): string
	{
		$paged = $this->current_page_number();

		if ($paged > 1) {
			$parts[] = sprintf(__('Page %d', 'dynamicpackages'), $paged);
		}

		$parts[] = get_bloginfo('name');

		return implode(' | ', $parts);
	}

	public static function remove_default_canonicals() {
		if ( dy_validators::validate_category_location() ) {
			remove_action('wp_head', 'rel_canonical');
		} else {
			// Use the same pagination helper as the rest of the class
			$paged = function_exists('current_page_number') ? (int) current_page_number() : max( 1, (int) get_query_var('paged') );
			if ( $paged > 1 ) {
				remove_action('wp_head', 'rel_canonical');
			}
		}
	}

	/* ------------------------------------------
	 * Canonical tag for location/category pages
	 * ------------------------------------------ */
	public function location_category_canonical(): void
	{
		$paged = $this->current_page_number();
		$filtered = dy_validators::validate_category_location();
		if (!$filtered && $paged <= 1) {
			return;
		}

		// The main WordPress loop points at an individual package on a term archive.
		$is_package_taxonomy = is_tax(['package_location', 'package_category']);
		$term = $is_package_taxonomy ? get_queried_object() : null;
		if ($is_package_taxonomy && !$term instanceof WP_Term) {
			return;
		}
		$url = $is_package_taxonomy ? get_term_link($term) : get_the_permalink();
		if (is_wp_error($url) || !$url) {
			return;
		}

		$url = $this->url_with_paged($url, $paged);
		$args = $filtered ? $this->collect_query_args_from_get(['translate' => false]) : [];
		if ($term instanceof WP_Term) {
			// The permalink already selects this term, even with a conflicting GET value.
			unset($args[$term->taxonomy === 'package_category' ? 'category' : 'location']);
		}

		printf('<link rel="canonical" href="%s" />', esc_url($args ? add_query_arg($args, $url) : $url));
	}

	/* ------------------------------------------
	 * Polylang alternate URL filter
	 * ------------------------------------------ */
	public function location_category_alternate( $url, $lang ) {
		if ( empty( $url ) ) {
			return $url; // no translation available
		}

		$args = $this->collect_query_args_from_get([
			'translate' => true,
			'lang'      => $lang,
		]);

		// Strip then add clean args.
		$url = remove_query_arg( ['location', 'category', 'sort', 'keywords'], $url );
		return ! empty( $args ) ? add_query_arg( $args, $url ) : $url;
	}

	/* ======================================================================
	 * Helpers (private)
	 * ====================================================================== */

	private function current_page_number() : int {
		// Avoid calling external helpers more than needed.
		if ( function_exists('current_page_number') ) {
			return (int) current_page_number();
		}
		// Sensible fallback if custom helper is absent.
		$paged = get_query_var('paged');
		return $paged ? (int) $paged : 1;
	}

	private function url_with_paged(string $base, int $paged): string
	{
		if ($paged <= 1) {
			return $base;
		}

		global $wp_rewrite;
		if (!$wp_rewrite->using_permalinks()) {
			return add_query_arg('paged', $paged, $base);
		}

		// Preserve any language query string after the page path.
		$parts = explode('?', $base, 2);
		$path = trailingslashit($parts[0]) . $wp_rewrite->pagination_base . '/' . $paged;
		return user_trailingslashit($path, 'paged') . (isset($parts[1]) ? '?' . $parts[1] : '');
	}

	/**
	 * Collects sanitized package-filter query arguments.
	 *
	 * Taxonomy and sort values equal to "any" are omitted because they
	 * represent the absence of a filter. Taxonomy terms can optionally be
	 * translated to their equivalent Polylang term slug.
	 *
	 * @param array{
	 *     translate?: bool,
	 *     lang?: string|null
	 * } $opts Collection options.
	 *
	 * @return array<string, string> Normalized query arguments.
	 */
	private function collect_query_args_from_get(array $opts): array
	{
		$translate = !empty($opts['translate']);
		$lang = isset($opts['lang'])
			? (string) $opts['lang']
			: null;

		$args = [];


		$location = Dynamicpackages_Params::get('search_filters', 'location');

		if ($location !== '') {
			if ($translate && $lang !== null) {

				$location = $this->translate_term_to_lang_slug(
					$location,
					'package_location',
					$lang
				);
			}

			if ($location !== '') {
				$args['location'] = $location;
			}
		}

		$category = Dynamicpackages_Params::get('search_filters', 'category');

		if ($category !== '') {
			if ($translate && $lang !== null) {
				$category = $this->translate_term_to_lang_slug(
					$category,
					'package_category',
					$lang
				);
			}

			if ($category !== '') {
				$args['category'] = $category;
			}
		}

		$sort = $this->sanitize_sort(Dynamicpackages_Params::get('search_filters', 'sort'));

		if ($sort !== null) {
			if ($sort !== null) {
				$args['sort'] = $sort;
			}
		}

		if (get_has('keywords')) {
			$keywords = Dynamicpackages_Params::get('search_filters', 'keywords');

			if (is_string($keywords) && $keywords !== '') {
				$args['keywords'] = $keywords;
			}
		}

		return $args;
	}

	private function sanitize_sort(string $sort): ?string
	{
		$sort = sanitize_key($sort);

		if ($sort === '' || $sort === 'any') {
			return null;
		}

		if (method_exists('dy_utilities', 'sort_by_arr')) {
			$allow = dy_utilities::sort_by_arr();

			return (
				is_array($allow)
				&& in_array($sort, $allow, true)
			) ? $sort : null;
		}

		return preg_match('/^[a-z0-9_-]{1,30}$/i', $sort)
			? $sort
			: null;
	}

	/* ---------- tiny WP_Term caches to avoid repeat lookups ---------- */

	private function get_term_cached( int $id, string $taxonomy ) {
		$key = "{$taxonomy}:{$id}";
		if ( array_key_exists( $key, self::$cache['term_by_id'] ) ) {
			return self::$cache['term_by_id'][ $key ] ?: null;
		}
		$t = get_term( $id, $taxonomy );
		self::$cache['term_by_id'][ $key ] = ( $t && ! is_wp_error( $t ) ) ? $t : false;
		return self::$cache['term_by_id'][ $key ] ?: null;
	}

	private function get_term_by_slug_cached( string $slug, string $taxonomy ) {
		$key = "{$taxonomy}:{$slug}";
		if ( array_key_exists( $key, self::$cache['term_by_slug'] ) ) {
			return self::$cache['term_by_slug'][ $key ] ?: null;
		}
		$t = get_term_by( 'slug', $slug, $taxonomy );
		self::$cache['term_by_slug'][ $key ] = ( $t && ! is_wp_error( $t ) ) ? $t : false;
		return self::$cache['term_by_slug'][ $key ] ?: null;
	}

	/**
	 * Translate a term value (id/slug/name) to a target language slug.
	 * Caches results aggressively in self::$cache['term'].
	 */
	private function translate_term_to_lang_slug( $value, string $taxonomy, string $lang ) : string {
		if ( ! function_exists('pll_get_term') ) return '';

		$key = sprintf(
			'%s:%s:%s',
			$taxonomy,
			$lang,
			is_scalar( $value ) ? (string) $value : md5( serialize( $value ) )
		);
		if ( isset( self::$cache['term'][ $key ] ) ) {
			return self::$cache['term'][ $key ];
		}

		$term = '';

		if ( is_numeric( $value ) ) {
			$term = $this->get_term_cached( (int) $value, $taxonomy );
		}
		if ( ! $term ) {
			$term = get_term_by( 'slug', (string) $value, $taxonomy );
			if ( $term && is_wp_error( $term ) ) {
				$term = '';
			}
		}
		if ( ! $term ) {
			$term = get_term_by( 'name', (string) $value, $taxonomy );
			if ( $term && is_wp_error( $term ) ) {
				$term = '';
			}
		}
		if ( ! $term ) {
			return '';
		}

		$translated_id = pll_get_term( (int) $term->term_id, $lang );
		if ( empty( $translated_id ) ) {
			return '';
		}

		$translated = $this->get_term_cached( (int) $translated_id, $taxonomy );
		if ( ! $translated ) {
			return '';
		}

		// Cache and return slug.
		return self::$cache['term'][ $key ] = (string) $translated->slug;
	}

	public function get_the_excerpt(mixed $excerpt): string {
		$excerpt = is_string($excerpt) ? $excerpt : '';

		// Fast bail-outs first
		if ( ! is_page() || ! dy_validators::validate_category_location() ) {
			return $excerpt;
		}

		$post = get_post();
		if ( ! $post ) {
			return $excerpt;
		}

		// Memoize per post ID to avoid repeated has_shortcode() work
		static $has_packages_sc = [];
		$pid = (int) $post->ID;

		if ( ! array_key_exists( $pid, $has_packages_sc ) ) {
			// has_shortcode() is already efficient (uses strpos first), just cache its result
			$has_packages_sc[ $pid ] = has_shortcode( (string) $post->post_content, 'packages' );
		}

		if ( $has_packages_sc[ $pid ] ) {
			return ''; // keep exact original behavior
		}

		return $excerpt;
	}

	/**
	 * Sanitizes keywords used in generated package titles.
	 *
	 * @param string $kw Raw keyword value.
	 *
	 * @return string Sanitized keyword value.
	 */
	private function sanitize_keywords(string $kw): string
	{
		if ($kw === '') {
			return '';
		}

		$kw = sanitize_text_field(wp_unslash($kw));

		if ($kw === '') {
			return '';
		}

		$kw = strtolower($kw);
		$kw = preg_replace('/[^a-zA-Z0-9áéíóúüñÁÉÍÓÚÜÑ\s]/', '', $kw);
		$kw = preg_replace('/\s+/', ' ', $kw);

		return substr($kw, 0, 25) ?: '';
	}

}

?>
