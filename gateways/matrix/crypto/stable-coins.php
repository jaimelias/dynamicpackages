<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class stable_coins {

    private static $cache = [];

	private const NETWORKS = array(
		'trx' => array('name' => 'Tron (TRC-20)'),
		'eth' => array('name' => 'Ethereum (ERC-20) Network'),
		'bsc' => array('name' => 'Binance Smart Chain (BEP-20)'),
		'matic' => array('name' => 'Poligon (MATIC) Network'),
		'sol' => array('name' => 'Solana Network'),
		'avax' => array('name' => 'Avalanche Network'),
	);

	private const ASSETS = array(
		'usdt' => array(
			'name' => 'Tether (USDT)',
			'background_color' => '#50AF95',
			'networks' => array('trx', 'eth', 'bsc', 'matic', 'sol', 'avax'),
		),
		'usdc' => array(
			'name' => 'USD Coin (USDC)',
			'background_color' => '#2775CA',
			'networks' => array('eth', 'bsc', 'matic', 'sol', 'avax'),
		),
	);

    public function __construct($plugin_id, $id)
    {
        if (!isset(self::ASSETS[$id])) {
            throw new InvalidArgumentException('Unsupported stable USD gateway.');
        }

        $this->plugin_id = $plugin_id;
        $this->id = $id;
		$addresses = [];
		foreach (self::ASSETS[$id]['networks'] as $network) {
			$addresses[$id . '_' . $network] = Dynamicpackages_Params::field(255, 'sanitize_user');
		}
		Dynamicpackages_Params::register_gateway($this->id, [
			'checkout' => [
				'gateway_fee' => Dynamicpackages_Params::zero_fee(),
				'dy_network' => Dynamicpackages_Params::field(16, 'sanitize_key',
					validate: fn(string $network): bool => isset($this->enabled_networks[$network]),
					error: static fn(): string => __('Select an available payment network.', 'dynamicpackages')),
			],
			'settings' => [
				$this->id => Dynamicpackages_Params::field(255, 'sanitize_user'),
				$this->id . '_show' => Dynamicpackages_Params::field(1, 'intval'),
				$this->id . '_max' => Dynamicpackages_Params::field(32, 'floatval'),
				...$addresses,
			],
		]);


		add_action('dy_prepare_gateway_submission_' . $this->id, array($this, 'prepare_submission'));
		add_action('init', array($this, 'init'));
		add_action( 'admin_init', array($this, 'settings_init'), 1);
		add_action('admin_menu', array($this, 'add_settings_page'), 100);	
		add_filter('dy_request_the_content', array($this, 'filter_content'), 101);
		add_filter('dy_request_the_title', array($this, 'title'), 101);
		add_filter('dy_list_gateways', array($this, 'add_gateway'), 2);
		add_filter('dy_lead_event_gateways', array($this, 'lead_event_gateways'));
		add_filter('all_dy_request_types', [$this, 'register_dy_request_type']);
    }

    public function init()
    {
        $config = self::ASSETS[$this->id];

        $this->order_status = 'pending';
        $this->name = $config['name'];
        $this->brands = array($this->name);
        $this->type = 'crypto';
        $this->all_networks = $this->get_all_networks();
        $this->enabled_networks = $this->get_enabled_networks();
        $this->show = (int) get_option($this->id . '_show', 0);
        $this->max  = (float) get_option($this->id . '_max', 0.0);
        $this->color = '#fff';
        $this->background_color = $config['background_color'];
        $this->plugin_dir_url = plugin_dir_url(__DIR__);
        $this->gateway_coupon = Dynamicpackages_Gateways::COUPONS[$this->id];

        $this->icon = sprintf(
            '<img width="15" height="15" src="%s" alt="%s" />',
            esc_url($this->plugin_dir_url . 'assets/' . $this->id . '_icon.svg'),
            esc_attr($this->name)
        );
    }

	public function register_dy_request_type (array $request_types): array {
        $request_types[] = $this->id;

        return $request_types;
    }


    public function get_all_networks()
    {
        $networks = [];

        foreach (self::ASSETS[$this->id]['networks'] as $network_id) {
            $networks[$network_id] = self::NETWORKS[$network_id];
        }

        return $networks;
    }

	public function get_enabled_networks()
	{
		$output = [];

		foreach($this->all_networks as $key => $value)
		{
			if(!empty(get_option($this->id . '_' . $key)))
			{
				$output[$key] = $value;
			}
		}

		return $output;
	}

	public function prepare_submission($submission_context)
	{
		if(!$this->is_request_submitted())
		{
			return;
		}

		$submission_context->fields = ['dy_network' => Dynamicpackages_Params::get("gateway.$this->id.checkout", 'dy_network')];
		$submission_context->accepted = true;

		add_filter('dy_email_notes', array($this, 'message'));
		add_filter('dy_email_label_notes', array($this, 'label_notes'));
		add_filter('dy_email_intro', array($this, 'subject'));
		add_filter('dy_email_subject', array($this, 'subject'));
		add_filter('dy_order_status', function(){
			return $this->order_status;
		});
	}

	public function subject(): string
	{
		return Dynamicpackages_Gateways::payment_subject($this->name);
	}

	public function label_notes()
	{
		return sprintf(__('%s Payment Instructions', 'dynamicpackages'), $this->name);
	}
	
	public function filter_content(mixed $content = '') : string {
		$content = is_string($content) ? $content : '';

		if($this->is_request_submitted())
		{
			$content = $this->message('');		
		}
		return $content;
	}

	public function title(mixed $title): string
	{
		$title = is_string($title) ? $title : '';

		if($this->is_request_submitted())
		{
			$title = esc_html(sprintf(__('You have chosen %s as your payment method!', 'dynamicpackages'), $this->name));
		}
		return $title;
	}
	
	
	public function is_active(): bool
	{
		return !empty($this->enabled_networks);
	}

	public function show(): bool
	{
		return is_singular('packages') && $this->is_valid();
	}

	public function is_request_submitted()
	{
		return Dynamicpackages_Submit::is_submission()
			&& Dynamicpackages_Params::get('transaction_details', 'dy_request') === $this->id
			&& !dy_errors::has_errors()
			&& $this->is_valid()
			&& Dynamicpackages_Params::validate("gateway.$this->id.checkout");
	}
	
	public function is_valid(): bool
	{
		return self::$cache[$this->id . '_is_valid'] ??= $this->is_active()
			&& Dynamicpackages_Gateways::payment_allowed($this->id, 1, $this->max, $this->show);
	}

	public function settings_init()
	{		
		Dynamicpackages_Params::gateway_settings($this->id);

		add_settings_section(
			$this->id . '_settings_section', 
			__( 'General Settings', 'dynamicpackages' ), 
			'', 
			$this->id . '_settings'
		);
	
		add_settings_field(
			$this->id . '_max',
			__('Max. Amount', 'dynamicpackages'),
			['dy_input_option', 'price'],
			$this->id . '_settings',
			$this->id . '_settings_section',
			[
				'key' => $this->id . '_max',
				'label_for' => $this->id . '_max',
				'append' => currency_symbol(),
			]
		);

		add_settings_field(
			$this->id . '_show',
			__('Show', 'dynamicpackages'),
			['dy_select_option', 'custom'],
			$this->id . '_settings',
			$this->id . '_settings_section',
			[
				'key' => $this->id . '_show',
				'label_for' => $this->id . '_show',
				'options' => 				[
					0 => __('Full Payments and Deposits', 'dynamicpackages'),
					1 => __('Only Deposits', 'dynamicpackages'),
				]
			]
		);
		
		foreach ($this->all_networks as $key => $value) {
			$setting_key = $this->id . '_' . $key;

			add_settings_field(
				$setting_key,
				sprintf( __('%s Contract Address', 'dynamicpackages'), $value['name'] ),
				['dy_input_option', 'text'],
				$this->id . '_settings',
				$this->id . '_settings_section',
				[
					'key'   => $setting_key,
					'label_for' => $setting_key,
					'style' => 'width: 450px;',
				]
			);
		}

	}

	public function add_settings_page()
	{
		add_submenu_page( $this->plugin_id, $this->name, '💸 '. $this->name, 'manage_options', $this->id, [$this, 'settings_page']);
	}

	public function settings_page()
		 { 
		?><div class="wrap">
		<form action="options.php" method="post">
			
			<h1><?php esc_html_e($this->name); ?></h1>	
			<?php
			settings_fields( $this->id . '_settings' );
			do_settings_sections( $this->id . '_settings' );
			submit_button();
			?>			
		</form>
		
		<?php
	}	

	public function add_gateway($array)
	{
		
		$add = false;

		$min = 1;
		$max = $this->max;
		if ($this->show() || ($this->is_active() && Dynamicpackages_Gateways::can_offer_with_add_ons($this->id, $min, $max, $this->show)))
		{
			if(is_singular('packages'))
			{
				$add = true;
			}
			
			if(Dynamicpackages_Submit::is_submission() && dy_validators::validate_request())
			{
				if(in_array(Dynamicpackages_Params::get('transaction_details', 'dy_request'), ['estimate_request', apply_filters('dy_fail_checkout_gateway_name', null)]))
				{
					$add = true;
				}	
			}
		}
		
		if($add)
		{
			$array[$this->id] = array(
                'id' => $this->id,
                'name' => $this->name,
                'type' => $this->type,
                'color' => $this->color,
				'networks' => $this->enabled_networks,
                'background_color' => $this->background_color,
				'brands' => $this->brands,
				'branding' => $this->branding(),
				'icon' => $this->icon,
				'min' => $min,
				'max' => $max,
				'gateway_coupon' => $this->gateway_coupon
            );
		}
		
		return $array;	
	}
	
	public function branding()
	{
		return '<img src="'.esc_url($this->plugin_dir_url.'assets/'.$this->id.'.svg').'" width="50" height="50" alt="'.esc_attr($this->name).'" />';
	}
	
	public function message(string $message = '') : string {
		$amount = wrap_money_full(dy_utilities::payment_amount());
		$network = Dynamicpackages_Params::get("gateway.$this->id.checkout", 'dy_network');
		$address = get_option($this->id . '_' . $network);
		$network_name = $this->enabled_networks[$network]['name'];

		$label = __('full payment of', 'dynamicpackages');
		
		if(dy_validators::has_deposit())
		{
			$label = __('deposit of', 'dynamicpackages');
		}
		
		$styleAttr = ' style="padding: 10px 0; color: '.esc_attr($this->color).'; background-color: '.esc_attr($this->background_color).';" ';

		$message .= '<p class="large">'.esc_html(sprintf(__('Please send us the %s %s to complete these booking.', 'dynamicpackages'), $label, $amount)).'</p>';
		$message .= '<p class="large">'.esc_html(sprintf(__('When paying with %s you must make sure that you use the %s network.', 'dynamicpackages'), $this->name, $network_name)).'</p>';
		$message .= '<p class="large">'.esc_html(__('Our payment address is as follows:', 'dynamicpackages')).'</p>';
		$message .= '<p class="large copyToClipboard pointer" '.$styleAttr.'><strong '.$styleAttr.'>'.esc_html($address).'</strong> <span class="dashicons dashicons-clipboard"></span></p>';
		
		return $message;
	}	
	public function lead_event_gateways($arr = []) {
		$arr[] = $this->id;

		return $arr;
	}

}
