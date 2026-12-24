<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Booking_Page {

	static $cache = [];

    public function __construct($version)
    {
		$this->version = $version;
        $this->plugin_dir_url_file = plugin_dir_url( __FILE__ );
		add_action('wp', [$this, 'validate_request'], 1, 0);
		add_action('wp', [$this, 'load_scripts'], 10, 0);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

	public function validate_request(): void
	{
		if (secure_server('REQUEST_METHOD') === 'GET' && Dynamicpackages_Payment_Link::has_parameters()) {
			// Page-view and error trackers can read the full URL, including on invalid links.
			foreach (['dy_gtag_tracking_id', 'dy_google_ads_id', 'dy_facebook_pixel_id', 'dy_sentry_api_key'] as $option) {
				add_filter('pre_option_' . $option, '__return_empty_string', PHP_INT_MAX);
			}
			if (!headers_sent()) {
				nocache_headers();
				header('Referrer-Policy: no-referrer');
				header('X-Robots-Tag: noindex, nofollow');
			}
		}

		if (is_booking_page()) {
			dy_validators::validate_booking_page_request();
		}
	}

	public function is_valid(): bool
	{
		if (dy_errors::has_errors()) {
			return false;
		}

		if (is_booking_page()) {
			return dy_validators::validate_booking_page_request();
		}

		// Contact shortcodes also share checkout assets on ordinary GET pages.
		if (
			!did_action('wp')
			|| !in_array(
				Dynamicpackages_Resolver::current(),
				[Dynamicpackages_Resolver::NONE, Dynamicpackages_Resolver::PACKAGE],
				true
			)
			|| secure_server('REQUEST_METHOD') !== 'GET'
			|| is_admin()
			|| wp_doing_ajax()
			|| wp_doing_cron()
			|| (defined('REST_REQUEST') && REST_REQUEST)
		) {
			return false;
		}

		$post = get_queried_object();

		return $post instanceof WP_Post
			&& $post->post_status === 'publish'
			&& has_shortcode($post->post_content, 'package_contact');
	}

    public function enqueue_scripts()
    {
        if($this->is_valid())
        {
			$strings = array(
				'submit_error' => __('Please check the following fields', 'dynamicpackages'),
				'correct_form' => __('Correct fields', 'dynamicpackages')
			);

			wp_enqueue_script('dynamicpackages-form-feedback', $this->plugin_dir_url_file . 'js/dynamicpackages-form-feedback.js', ['jquery', 'dy-core-utilities'], $this->version, true);
			wp_enqueue_script('dynamicpackages-booking', $this->plugin_dir_url_file . 'js/dynamicpackages-booking-page.js', ['dynamicpackages-form-feedback', 'jquery', 'dy-core-utilities', 'cloudflare-turnstile', 'cloudflare-turnstile-widgets'], $this->version, true );
            wp_add_inline_script('dynamicpackages-booking', $this->checkout_args(), 'before');
            wp_localize_script('dynamicpackages-booking', 'dyPackageBookingArgs', $strings);
        }
    }


	public function checkout_args()
	{
		global $post;

		$description = $this->get_description();
		$coupon_code = null;
		$coupon_discount = 0;
		
		if (dy_validators::validate_coupon()) {
			$coupon_params = dy_utilities::get_active_coupon_params();
			$coupon_code = $coupon_params->code;
			$coupon_discount = (float) $coupon_params->discount;

			$description .= sprintf(
				'. %s %s . %s%% %s',
				__('Coupon', 'dynamicpackages'),
				$coupon_code,
				$coupon_discount,
				__('off', 'dynamicpackages')
			);
		}

		
		$add_ons = (array) apply_filters('dy_get_add_ons', []);
		$payment = Dynamicpackages_Gateways::payment_details();

		$data = $payment + [
			'post_id' => (int) $post->ID,
			'description' => $description,
			'coupon_code' => $coupon_code,
			'coupon_discount' => $coupon_discount,
			'coupon_discount_amount' => $coupon_discount > 0 ? $payment['regular_amount'] - $payment['amount'] : 0,
			'start_date' => get_has('start_date') ? dy_tx::request_value('start_date') : null,
			'additional_time' => get_has('additional_time') ? dy_tx::request_value('additional_time') : null,
			'start_hour' => esc_html(dy_utilities::start_hour()),
			'end_date' => get_has('end_date') ? dy_tx::request_value('end_date') : null,
			'end_hour' => (string) dy_utilities::end_hour(),
			'duration' => (string) dy_utilities::show_duration(),
			'pax_num' => (int) dy_utilities::pax_num(),
			'pax_regular' => dy_tx::request_value('pax_regular'),
			'pax_discount' => dy_tx::request_value('pax_discount'),
			'pax_free' => dy_tx::request_value('pax_free'),
			'package_code' => (string) package_field('package_trip_code'),
			'title' => (string) $post->post_title,
			'package_type' => (string) dy_utilities::get_package_type($post->ID),
			'categories' => (array) dy_get_taxo_names('package_category', $post->ID),
			'locations' => (array) dy_get_taxo_names('package_location', $post->ID),
			'package_not_included' => (string) dy_implode_taxo_names('package_not_included', __('or', 'dynamicpackages'), '❌'),
			'package_included' => (string) dy_implode_taxo_names('package_included', __('and', 'dynamicpackages'), '✅'),
			'TERMS_CONDITIONS' => (array) $this->accept(),
			'url' => get_permalink(),
			'currency_name' => currency_name(),
			'currency_symbol' => currency_symbol(),
			'add_ons' => $add_ons,
		];

		return 'const defaultCheckoutArgs = '.wp_json_encode($data).';';			
	}


	
	public function get_description()
	{
		$output = (string) apply_filters('dy_description', '');

		if (dy_validators::has_deposit()) {
			$deposit = (float) dy_utilities::payment_amount();
			$total = (float) dy_utilities::total();
			$outstanding = $total - $deposit;

			$output .= sprintf(
				' - %s %s - %s %s',
				__('deposit', 'dynamicpackages'),
				wrap_money_full($deposit),
				__('outstanding balance', 'dynamicpackages'),
				wrap_money_full($outstanding)
			);
		}

		return $output;
	}

	
	public function accept() : array {
		$terms = (array) dy_get_taxonomies('package_terms_conditions');

		if (empty($terms)) {
			return [];
		}

		return array_map(function ($term) {
			return [
				'term_taxonomy_id' => $term->term_taxonomy_id,
				'name'             => $term->name,
				'url'              => get_term_link($term->term_taxonomy_id),
			];
		}, $terms);
	}

	public function load_scripts(): void
	{
		if (!$this->is_valid()) {
			return;
		}

		$GLOBALS['dy_load_turnstile_scripts'] = true;
		$GLOBALS['dy_load_request_form_utilities_scripts'] = true;
	}

}

?>
