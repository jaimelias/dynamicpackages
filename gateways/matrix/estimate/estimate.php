<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class estimate_request{
	
	private static $cache = [];

	function __construct($plugin_id)
	{
		$this->id = 'estimate_request';
		Dynamicpackages_Params::register_gateway($this->id, [
			'checkout' => [
				'gateway_fee' => Dynamicpackages_Params::zero_fee(),
			],
		]);

		add_action('dy_prepare_gateway_submission_' . $this->id, static function (object $context): void {
			$context->accepted = Dynamicpackages_Params::validate('gateway.estimate_request.checkout');
		});
		add_filter('init', [$this, 'init']);
		add_filter('dy_list_gateways', [$this, 'add_gateway'], 10);
		add_filter('all_dy_request_types', [$this, 'register_dy_request_type']);
	}
	
	public function init() {
		$this->name = __('request an estimate', 'dynamicpackages');
		$this->brands = [$this->name];
		$this->type = 'alt';
		$this->color = '#444';
		$this->background_color = '#ccc';
		$this->only_estimate = __('Get a quote in seconds! Quick, easy, and hassle-free. Just ask, and your estimate will be in your inbox in no time.', 'dynamicpackages');
		$this->icon = '<span class="dashicons dashicons-email"></span>';
		$this->gateway_coupon = '';
	}

	public function register_dy_request_type (array $request_types): array {
        $request_types[] = $this->id;

        return $request_types;
    }


	public function is_active()
	{
		$output = false;
		$cache_key = $this->id.'_is_active';
		
        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		$output = true;

        //store output in $cache
        self::$cache[$cache_key] = $output;
		
		return $output;
	}
	public function show()
	{
		$output = false;
		$cache_key = $this->id.'_show';

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		if(is_singular('packages') && $this->is_active())
		{
			if($this->is_valid())
			{
				$output = true;
			}			
		}


		return self::$cache[$cache_key] = $output;
	}
	
	public function is_valid()
	{
		$output = false;
		$cache_key = $this->id . '_is_valid';

        if (array_key_exists($cache_key, self::$cache)) {
            return self::$cache[$cache_key];
        }

		
		if($this->is_active())
		{
			$output = true;
		}
		
        
        //store output in $cache
        self::$cache[$cache_key] = $output;

		return $output;
	}
	
	public function add_gateway($array)
	{
		
		$add = false;
		
		if($this->show())
		{
			if(is_package_page() || is_booking_page())
			{
				$add = true;
			}
		}
		
		if($add)
		{
			$array[$this->id] = array(
                'id' => $this->id,
                'name' => $this->name,
                'type' => $this->type,
                'color' => $this->color,
                'background_color' => $this->background_color,
				'brands' => $this->brands,
				'branding' => $this->branding(),
				'icon' => $this->icon,
				'gateway_coupon' => $this->gateway_coupon
            );
		}
		
		return $array;	
	}

	public function branding()
	{
		return '<p class="large">'.__('Request a Quote', 'dynamicpackages').'</p>';
	}
}