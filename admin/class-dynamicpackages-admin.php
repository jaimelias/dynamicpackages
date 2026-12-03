<?php


if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Admin {

	private string $settings_hook = '';

	public function __construct($plugin_id, $plugin_name, $version )
	{
		$this->plugin_dir_file = plugin_dir_url( __FILE__ );
		$this->plugin_dir = plugin_dir_url( __DIR__ );
		$this->plugin_name = $plugin_name;
		$this->plugin_id = $plugin_id;
		$this->version = $version;
		add_action('admin_menu', [$this, 'add_settings_page']);
		add_action('admin_init', [$this, 'settings_init']);
		add_action('admin_init', [$this, 'load_scripts']);
		add_editor_style($this->plugin_dir_file . 'css/dynamicpackages-admin.css');
		add_action('admin_enqueue_scripts', [$this, 'enqueue_styles']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
	}

	public function load_scripts()
	{
		global $pagenow;

		if(isset($pagenow))
		{
			
			if(in_array($pagenow, ['post.php', 'term.php', 'admin.php']))
			{
				$GLOBALS['dy_load_picker_scripts'] = true;
			}
		}
		
	}

	public function enqueue_styles() {

		wp_enqueue_style( $this->plugin_id, $this->plugin_dir_file . 'css/dynamicpackages-admin.css', [], $this->version, 'all' );
	}
	
	public function enqueue_scripts(string $hook_suffix): void
	{
		$admin_dep = ['jquery'];
		$screen = get_current_screen();
		$has_package_tables = in_array($hook_suffix, ['post.php', 'post-new.php'], true)
			&& $screen && $screen->post_type === 'packages';
		$has_add_on_table = $hook_suffix === 'term.php'
			&& $screen && $screen->taxonomy === 'package_add_ons';

		if ($has_package_tables || $has_add_on_table || $hook_suffix === $this->settings_hook) {
			dy_enqueue_table_assets();
			$admin_dep[] = 'dy-table-adapter';
		}

		wp_enqueue_script( $this->plugin_id, $this->plugin_dir_file . 'js/dynamicpackages-admin.js', $admin_dep, $this->version, true );
	}

	
	public  function add_settings_page()
	{
		$icon_url = $this->plugin_dir_file . 'assets/rocket.svg';
		$this->settings_hook = add_menu_page($this->plugin_name, $this->plugin_name, 'manage_options',  $this->plugin_id, [$this, 'settings_page'], $icon_url);
	}

	public function settings_init(  ) { 

		//package
		register_setting('dy_settings', 'dy_breadcrump', 'intval');
		register_setting('dy_settings', 'dy_webhook', 'esc_url');
		register_setting('dy_settings', 'dy_kyc', 'esc_url');
		register_setting('dy_settings', 'dy_quote_webhook', 'esc_url');
		register_setting('dy_settings', 'dy_disabled_dates', 'esc_html');	
		register_setting('dy_settings', 'dy_max_disabled_dates', 'intval');	

		//list settings
		register_setting('dy_settings', 'dy_archive_hide_excerpt', 'esc_html');
		register_setting('dy_settings', 'dy_archive_hide_enabled_days', 'esc_html');
		register_setting('dy_settings', 'dy_archive_hide_start_address', 'esc_html');
		register_setting('dy_settings', 'dy_archive_hide_max_persons', 'esc_html');


		add_settings_section(
			'dy_settings_section', 
			__( 'General Settings', 'dynamicpackages' ), 
			'', 
			'dy_settings'
		);
		
		add_settings_section(
			'dy_list_section', 
			__( 'Package List Settings', 'dynamicpackages' ), 
			'', 
			'dy_settings'
		);
		

		
		add_settings_section(
			'dy_gateways_section', 
			__( 'Gateway Settings', 'dynamicpackages' ), 
			'', 
			'dy_settings'
		);

		add_settings_section(
			'dy_integrations_section', 
			__( 'Integrations Settings', 'dynamicpackages' ), 
			'', 
			'dy_settings'
		);

		add_settings_field( 
			'dy_breadcrump', 
			__( 'Package Archive Page', 'dynamicpackages' ), 
			[$this, 'dy_breadcrump_render'], 
			'dy_settings', 
			'dy_settings_section',
			['label_for' => 'dy_breadcrump']
		);

		add_settings_field( 
			'dy_webhook', 
			__( 'Checkout Webhook URL', 'dynamicpackages' ), 
			['dy_input_option', 'url'], 
			'dy_settings', 
			'dy_integrations_section',
			[
				'key' => 'dy_webhook',
				'label_for' => 'dy_webhook',
			]
		);


		add_settings_field( 
			'dy_quote_webhook', 
			__( 'Quote Webhook URL', 'dynamicpackages' ), 
			['dy_input_option', 'url'], 
			'dy_settings', 
			'dy_integrations_section',
			[
				'key' => 'dy_quote_webhook',
				'label_for' => 'dy_quote_webhook',
			]
		);		

		add_settings_field( 
			'dy_kyc', 
			__( 'KYC Form URL', 'dynamicpackages' ), 
			['dy_input_option', 'url'], 
			'dy_settings', 
			'dy_integrations_section',
			[
				'key' => 'dy_kyc',
				'label_for' => 'dy_kyc',
			]
		);


	

		add_settings_field( 
			'dy_max_disabled_dates', 
			__( 'Max. Disabled Dates', 'dynamicpackages' ), 
			['dy_input_option', 'int'], 
			'dy_settings', 
			'dy_settings_section',
			[
				'key' => 'dy_max_disabled_dates',
				'label_for' => 'dy_max_disabled_dates',
				'min' => 1
			]
		);		
		
		add_settings_field( 
			'dy_disabled_dates', 
			__( 'Global Disabled Dates', 'dynamicpackages' ), 
			[$this, 'settings_table'],
			'dy_settings', 
			'dy_settings_section',
			[
				'name' => 'dy_disabled_dates', 
				'value' => null,
				'max' => 'dy_max_disabled_dates', 
				'container' => 'disabled_dates',
				'dateRanges' => [[0, 1]],
				'headers' => [__('From', 'dynamicpackages'), __('To', 'dynamicpackages')],
				'type' => ['date', 'date'],
			]
		);	
		
		//dy list/archive settings
		
		add_settings_field( 
			'dy_archive_hide_excerpt', 
			__( 'Hide Package Description (Excerpt)', 'dynamicpackages' ), 
			['dy_input_option', 'checkbox'], 
			'dy_settings', 
			'dy_list_section',
			[
				'key' => 'dy_archive_hide_excerpt',
				'label_for' => 'dy_archive_hide_excerpt',
			]
		);
		
		add_settings_field( 
			'dy_archive_hide_enabled_days', 
			__( 'Hide Enabled Days', 'dynamicpackages' ), 
			['dy_input_option', 'checkbox'], 
			'dy_settings', 
			'dy_list_section',
			[
				'key' => 'dy_archive_hide_enabled_days',
				'label_for' => 'dy_archive_hide_enabled_days',
			]
		);
		
		add_settings_field( 
			'dy_archive_hide_start_address', 
			__( 'Hide Start Address', 'dynamicpackages' ), 
			['dy_input_option', 'checkbox'], 
			'dy_settings', 
			'dy_list_section',
			[
				'key' => 'dy_archive_hide_start_address',
				'label_for' => 'dy_archive_hide_start_address',
			]
		);

		add_settings_field( 
			'dy_archive_hide_max_persons', 
			__( 'Hide Max. Persons', 'dynamicpackages' ), 
			['dy_input_option', 'checkbox'], 
			'dy_settings', 
			'dy_list_section',
			[
				'key' => 'dy_archive_hide_max_persons',
				'label_for' => 'dy_archive_hide_max_persons',
			]
		);
		
	}


	public function settings_table($arr)
	{		
		$args = [
			'container' => $arr['container'],
			'textarea' => $arr['name'],
			'headers' => $arr['headers'],
			'type' => $arr['type'],
			'dateRanges' => $arr['dateRanges'] ?? [],
			'min' => $arr['max'],
			'max' => $arr['max'],
			'value' => get_option($arr['name'], '')
		];
		
		echo dy_table($args);
	}
	
	
	public function dy_breadcrump_render()
	{
		$front_page = (int) get_option('page_on_front');

		$options = [
			$front_page => sprintf(
				'%s: %s',
				__('Home', 'dynamicpackages'),
				get_the_title($front_page)
			),
		];

		$query_args = [
			'post_parent'    => 0,
			'post_type'      => 'page',
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'post__not_in'   => [$front_page],
		];

		if (function_exists('pll_default_language')) {
			$query_args['lang'] = [pll_default_language()];
		}

		$wp_query = new WP_Query($query_args);

		foreach ($wp_query->posts as $post) {
			$options[$post->ID] = $post->post_title;
		}

		wp_reset_postdata();

		dy_select_option::custom([
			'key'     => 'dy_breadcrump',
			'options' => $options,
		]);
	}

	public function settings_page()
	{ 
		?><div class="wrap">
		<form action="options.php" method="post">
			
			<h1><?php echo esc_html(__('Dynamicpackages', 'dynamicpackages')); ?></h1>	
			<?php
				settings_fields( 'dy_settings' );
				do_settings_sections( 'dy_settings' );
				submit_button();
			?>			
		</form>
		
		<?php
	}	
	
}
