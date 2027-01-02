<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class paguelo_facil_on{
	
	private static $cache = [];
	private static $txt_status = null;

	function __construct($plugin_id)
	{
		$this->plugin_id = $plugin_id;
		$this->id = 'paguelo_facil_on';
		Dynamicpackages_Params::register_gateway($this->id, [
			'checkout' => [
				'gateway_fee' => Dynamicpackages_Params::zero_fee(),
				'CCNum' => Dynamicpackages_Params::field(32, validate: static fn(string $v): bool => luhn_check($v),
					error: static fn(): string => __('Invalid Credit Card. Please return to the previous page to correct the numbers.', 'dynamicpackages')),
				'ExpMonth' => Dynamicpackages_Params::field(2, 'absint', 0, validate: static fn(int $v): bool => $v >= 1 && $v <= 12,
					error: static fn(): string => __('Invalid expiration month.', 'dynamicpackages')),
				'ExpYear' => Dynamicpackages_Params::field(4, 'absint', 0, validate: static function (int $v): bool {
					$year = (int) wp_date('Y');
					return $v >= $year && $v <= $year + 20;
				}, error: static fn(): string => __('Invalid expiration year.', 'dynamicpackages')),
				'CVV2' => Dynamicpackages_Params::field(4, validate: static fn(string $v): bool => preg_match('/^[0-9]{3}$/D', $v) === 1,
					error: static fn(): string => __('Invalid CVV (security code on the back of the card).', 'dynamicpackages')),
				'country' => Dynamicpackages_Params::field(3, validate: static function (string $v): bool {
					$countries = wp_json_file_decode(dirname(__DIR__, 3) . '/dy-core/json/countries/en.json', ['associative' => true]);
					return is_array($countries) && in_array($v, array_column($countries, 0), true);
				}, error: static fn(): string => __('Invalid country.', 'dynamicpackages')),
				'city' => Dynamicpackages_Params::field(128, validate: static fn(string $v): bool => !empty($v),
					error: static fn(): string => __('Invalid city.', 'dynamicpackages')),
				'address' => Dynamicpackages_Params::field(512, validate: static fn(string $v): bool => !empty($v),
					error: static fn(): string => __('Invalid address.', 'dynamicpackages')),
			],
			'settings' => [
				$this->id => Dynamicpackages_Params::field(4096),
				$this->id . '_min' => Dynamicpackages_Params::field(32, 'floatval'),
				$this->id . '_max' => Dynamicpackages_Params::field(32, 'floatval'),
				$this->id . '_show' => Dynamicpackages_Params::field(1, 'intval'),
				$this->id . '_debug_email' => Dynamicpackages_Params::field(254, 'sanitize_email'),
			],
		]);

		add_action('dy_prepare_gateway_submission_' . $this->id, [$this, 'prepare_submission']);
		add_action('init', [$this, 'init']);
		add_action('admin_init', [$this, 'settings_init'], 1);
		add_action('admin_menu', [$this, 'add_settings_page'], 100);
		add_action('dy_process_gateway_submission_' . $this->id, [$this, 'checkout']);
		add_filter('dy_request_the_content', [$this, 'the_content']);
		add_filter('dy_request_the_title', [$this, 'the_title']);
		add_filter('dy_list_gateways', [$this, 'add_gateway'], 1);
		add_filter('dy_debug_instructions', [$this, 'debug_instructions']);
		add_filter('dy_purchase_event_gateways', [$this, 'purchase_event_gateways']);
		add_filter('all_dy_request_types', [$this, 'register_dy_request_type']);
	}
	

	public function init()
	{
		$this->order_status = 'paid';
		
		$this->short_name = __('Paguelo Facil', 'dynamicpackages');
		$this->name = __('Paguelo Facil On-site', 'dynamicpackages');
		$this->type = 'card-on-site';
		$this->brands = ['Mastercard', 'Visa'];
		$this->cards_accepted = implode_last($this->brands, __('or', 'dynamicpackages'));
		$this->cclw = (string) get_option($this->id, '');
		$this->show = (int) get_option($this->id . '_show', 0);
		$min = (float) dy_get_option($this->id . '_min', '0');
		$max = (float) dy_get_option($this->id . '_max', '0');
		$this->valid_limits = $min > 0 && $max >= $min;
		$this->min = round($min, 2);
		$this->max = round($max, 2);

		$this->color = '#fff';
		$this->background_color = '#262626';
		$this->dummy_cc = '4321502106746398';

		$debug_email = dy_sanitize_email(
			(string) get_option($this->id . '_debug_email', '')
		);

		$this->debug_email = is_email($debug_email)
			? $debug_email
			: dy_sanitize_email((string) get_option('admin_email', ''));


		$this->debug_mode = $this->debug();

		$this->production_url = 'https://secure.paguelofacil.com/rest/ccprocessing/';
		$this->sandbox_url = 'https://sandbox.paguelofacil.com/rest/ccprocessing/';
		$this->endpoint = ($this->debug_mode === -1)
			? $this->production_url
			: $this->sandbox_url;

		$this->plugin_dir_url = plugin_dir_url(__DIR__);
		$this->website_name = get_bloginfo('name');
		$this->icon = '<span class="dashicons dashicons-cart"></span>';
		$this->gateway_coupon = Dynamicpackages_Gateways::COUPONS[$this->id];
	}

	public function register_dy_request_type (array $request_types): array {
        $request_types[] = $this->id;

        return $request_types;
    }

	public function validate_card(): bool
	{
		$category = "gateway.$this->id.checkout";
		$values = Dynamicpackages_Params::group($category);
		$errors = Dynamicpackages_Params::errors($category, $values);
		if (!isset($errors['ExpMonth']) && $values['ExpYear'] === (int) wp_date('Y')
			&& $values['ExpMonth'] < (int) wp_date('n')) {
			$errors['ExpMonth'] = __('The card has expired.', 'dynamicpackages');
		}
		if (!$errors) return true;
		dy_errors::add(array_values($errors));
		return false;
	}

	/** Called only by the submission controller after validation and persistent claim. */
	public function checkout(object $tx): void
	{
		self::$txt_status = $this->resolve_checkout_status();
		$tx->status = match (self::$txt_status) {
			2 => 'success',
			1 => 'declined',
			default => 'error',
		};
		if (isset($this->error_codes)) {
			write_log($this->error_codes);
		}
		$this->configure_result();
	}

	public function purchase_event_gateways($gateways = [])
	{
		if(
			self::$txt_status === 2
			&& $this->debug_mode === -1
		)
		{
			$gateways[] = $this->id;
		}

		return $gateways;
	}


	private function resolve_checkout_status()
	{
		if($this->debug_mode >= 0 && $this->debug_mode !== 3)
		{
			return $this->debug_mode;
		}

		$response = $this->process_request();

		if(!is_array($response))
		{
			$this->error_codes = array(
				'error' => 'invalid_response_format'
			);

			return 0;
		}

		if(array_key_exists('error', $response))
		{
			$this->error_codes = array(
				'error' => (string) $response['error']
			);

			return 0;
		}

		$status = isset($response['Status'])
			? (string) $response['Status']
			: '';

		if($status === 'Approved')
		{
			return 2;
		}

		if($status === 'Declined')
		{
			$this->error_codes = array(
				'RespText' => (string) ($response['RespText'] ?? ''),
				'RespCode' => (string) ($response['RespCode'] ?? '')
			);

			return 1;
		}

		$this->error_codes = array(
			'error' => 'unexpected_gateway_status'
		);

		return 0;
	}

	public function prepare_submission(object $submission_context): void
	{
		if (!Dynamicpackages_Submit::is_submission() || Dynamicpackages_Params::get('transaction_details', 'dy_request') !== $this->id) {
			return;
		}
		if (!$this->show()) {
			dy_errors::add(__('This payment method is unavailable for this booking.', 'dynamicpackages'));
			return;
		}
		if (!$this->validate_card()) return;
		$submission_context->fields = [];
		foreach (['address', 'city', 'country'] as $key) {
			$submission_context->fields[$key] = Dynamicpackages_Params::get("gateway.$this->id.checkout", $key);
		}
		$submission_context->accepted = true;
	}

	private function configure_result(): void
	{
		add_filter('dy_email_message', array($this, 'message'));
		add_filter('dy_email_message', array($this, 'email_message_bottom'));
		add_filter('dy_email_subject', array($this, 'subject'));
		add_filter('dy_email_intro', array($this, 'intro'));
		add_filter('dy_email_notes', array($this, 'email_notes'));
		add_filter('dy_order_status', function(){
			return $this->order_status;
		});

		if(self::$txt_status === 2)
		{
			add_filter('dy_totals_area', array($this, 'totals_area'));

			add_filter('dy_webhook_option', function(){
				return 'dy_webhook';
			});

			add_filter('dy_confirmation_message', array($this, 'confirmation_message'));
			add_filter('dy_email_label_doc', function(){
				return esc_html(__('Invoice', 'dynamicpackages'));
			});
		}
		else
		{
			add_filter('dy_fail_checkout_gateway_name', function(){
				return $this->id;
			});
		}
	}
	
	public function subject($output)
	{		
		if(self::$txt_status !== null)
		{
			$first_name = dy_tx::request_value('first_name');
			$title = Dynamicpackages_Params::get('checkout_details', 'title');
			$payment_amount = dy_utilities::payment_amount();
			
			if(self::$txt_status === 2)
			{
				$payment = (dy_validators::has_deposit()) ? __('Deposit', 'dynamicpackages') : __('Payment', 'dynamicpackages');
				$output = '✔️ ' . sprintf(__('%s, Thank You for Your %s of %s: %s', 'dynamicpackages'), $first_name, $payment, wrap_money_full($payment_amount), $title);
			}
			else if(self::$txt_status === 1)
			{
				$output = '⚠️ ' . sprintf(__('%s, Your Payment to %s for %s was Declined', 'dynamicpackages'), $first_name, $this->website_name, wrap_money_full($payment_amount)) . ' ⚠️';
			}
			else if(self::$txt_status === 0)
			{
				$output = '⚠️ ' . sprintf(__('%s, %s is having problems processing your payment', 'dynamicpackages'), $first_name, $this->website_name) . ' ⚠️';
			}
		}
		
		return $output;
	}

	public function intro($output)
	{		
		if(self::$txt_status !== null)
		{
			$title = Dynamicpackages_Params::get('checkout_details', 'title');
			$payment_amount = dy_utilities::payment_amount();
			
			if(self::$txt_status === 2)
			{
				$payment = (dy_validators::has_deposit()) ? __('Deposit', 'dynamicpackages') : __('Payment', 'dynamicpackages');
				$output = '✔️ ' . sprintf(__('Thank You for Your %s of %s: %s', 'dynamicpackages'), $payment, wrap_money_full($payment_amount), $title);
			}
			else if(self::$txt_status === 1)
			{
				$output = '⚠️ ' . sprintf(__('Your Payment to %s for %s was Declined', 'dynamicpackages'), $this->website_name, wrap_money_full($payment_amount)) . ' ⚠️';
			}
			else if(self::$txt_status === 0)
			{
				$output = '⚠️ ' . sprintf(__('%s is having problems processing your payment', 'dynamicpackages'), $this->website_name) . ' ⚠️';
			}
		}
		
		return $output;
	}
	
	public function email_message_bottom($output)
	{
		if(self::$txt_status !== null)
		{
			if(self::$txt_status === 2)
			{
				$terms_conditions = dy_get_taxonomies('package_terms_conditions');
				
				if(is_array($terms_conditions))
				{
					if(count($terms_conditions) > 0)
					{
						$output .= '<p>🗎 ' . __('The Terms & Conditions you accepted are attached to this email.', 'dynamicpackages') . '</p>';
					}
				}
				
				$output .= '<p>'. __('Take your time to review our invoice in detail.', 'dynamicpackages') . '</p>';
			}
		}
		
		return $output;
	}
	
	public function message($output)
	{
		if(self::$txt_status !== null)
		{
			if(self::$txt_status === 2)
			{	
				$output = '<p>⚠️ ' . __('To complete this reservation we require images of the passports (foreigners) or valid Identity Documents (nationals) of each participant. The documents you send will be compared against the originals at the meeting point.', 'dynamicpackages') . '</p>';
				$output .= $this->email_notes(null);
				$output .= '<p>❌ '. __('It is not allowed to book for third parties.', 'dynamicpackages') . '</p>';
			}
			else if(self::$txt_status === 1)
			{
				$output = '<p>☎️ ' . esc_html(__('Please contact your bank to authorize the transaction.', 'dynamicpackages')) . ' ☎️</p>';
				$output .= $this->get_errors();
			}
			else
			{
				$output = '<p>' . esc_html(__('Please try again in a few minutes. Our staff will be in touch with you very soon.', 'dynamicpackages')) . '</p>';
				$output .= $this->get_errors();
			}
		}
		
		return $output;
	}	

	public function is_active(): bool
	{
		return !empty($this->cclw) && $this->valid_limits;
	}

	public function show(): bool
	{
		return is_singular('packages') && $this->is_valid();
	}

	public function is_request_submitted(): bool
	{
		return Dynamicpackages_Submit::is_submission()
			&& Dynamicpackages_Params::get('transaction_details', 'dy_request') === $this->id
			&& self::$txt_status !== null;
	}
	
	public function the_content(mixed $output = '') : string {
		$output = is_string($output) ? $output : '';

		if($this->is_request_submitted())
		{
			if(self::$txt_status === 2)
			{
				$payment = (dy_validators::has_deposit()) ? __('deposit', 'dynamicpackages') : __('payment', 'dynamicpackages');
				
				$output = '<p class="minimal_success strong"><span class="dashicons dashicons-yes"></span> ' . sprintf(__('Thank you for your %s of %s.', 'dynamicpackages'), $payment, wrap_money_full(dy_utilities::payment_amount())) . '</p>';
				
				$output .= '<div class="bottom-20">' . apply_filters('dy_description', '') . '</div>';
				$output .= '<div class="bottom-20">' . $this->message(null) . '</div>';
				
				$output .= '<p class="minimal_success strong"><span class="dashicons dashicons-email"></span> '.esc_html(sprintf(__('We have sent you an email to %s with more details and the confirmation of this booking.', 'dynamicpackages'), dy_tx::request_value('email'))).'</p>';
				
				$add_to_calendar = apply_filters('dy_add_to_calendar', null);
				
				if($add_to_calendar)
				{
					$output .= '<div class="text-center">'. $add_to_calendar .'</div>';
				}					
			}
			else if(self::$txt_status === 1)
			{
				$output = '<p class="minimal_alert strong">' . esc_html(__('Please contact your bank to authorize the transaction.', 'dynamicpackages')) . '</p>';
				$output .= $this->get_errors();
			}
			else
			{
				$output = '<p class="minimal_alert strong">' . esc_html(__('Please try again in a few minutes. Our staff will be in touch with you very soon.', 'dynamicpackages')) . '</p>';
				$output .= $this->get_errors();
			}
		}
		return $output;
	}
		
		
	public function get_errors()
	{
		$output = '';

		if(isset($this->error_codes))
		{
			foreach($this->error_codes as $k => $v)
			{
				$output .= '<p class="minimal_alert strong">' . esc_html($k . ': ' . $v) . '</p>';
			}			
		}
		
		return $output;
	}		
		
	public function the_title(mixed $output): string
	{
		$output = is_string($output) ? $output : '';

		if($this->is_request_submitted())
		{
			if(self::$txt_status === 2)
			{
				$output = __('Payment Approved', 'dynamicpackages');
			}
			else if(self::$txt_status === 1)
			{
				$output = __('Payment Declined', 'dynamicpackages');
			}
			else
			{
				$output = __('Checkout Error', 'dynamicpackages');
			}
		}
		return $output;
	}

	public function email_notes($output)
	{
		if(self::$txt_status !== null)
		{
			if(self::$txt_status === 2)
			{
				$output = '';
				$message = package_field('package_confirmation_message');
				$details = apply_filters('dy_details', false); 
				$output .= ($details) ? $details : null;
				$output .= ($message) ? '<br/><br/>' . esc_html($message) : null;				
			}
		}
		
		return $output;
	}

	

	public function is_valid(): bool
	{
		return self::$cache[$this->id . '_is_valid'] ??= $this->is_active()
			&& Dynamicpackages_Gateways::payment_allowed($this->id, $this->min, $this->max, $this->show);
	}

	public function settings_init()
	{
		Dynamicpackages_Params::gateway_settings($this->id);

		add_settings_section(
			$this->id . '_control_section', 
			__( 'General Settings', 'dynamicpackages' ), 
			'', 
			$this->id . '_settings'
		);		
		
		add_settings_section(
			$this->id . '_settings_section', 
			sprintf(__( '%s Settings', 'dynamicpackages' ), $this->name), 
			'', 
			$this->id . '_settings'
		);
				
		add_settings_field( 
			$this->id, 
			__( 'CCLW', 'dynamicpackages' ), 
			['dy_input_option', 'text'], 
			$this->id . '_settings', 
			$this->id . '_settings_section', 
			[
				'key' => $this->id,
				'label_for' => $this->id,
			]
		);

		add_settings_field( 
			$this->id . '_min', 
			__( 'Min. Amount', 'dynamicpackages' ), 
			['dy_input_option', 'price'], 
			$this->id . '_settings', 
			$this->id . '_control_section', 
			[
				'key' => $this->id . '_min',
				'label_for' => $this->id . '_min',
				'append' => currency_symbol(),
			]
		);

		add_settings_field( 
			$this->id . '_max', 
			__( 'Max. Amount', 'dynamicpackages' ), 
			['dy_input_option', 'price']	, 
			$this->id . '_settings', 
			$this->id . '_control_section', 
			[
				'key' => $this->id . '_max',
				'label_for' => $this->id . '_max',
				'append' => currency_symbol(),
			]
		);
		

		add_settings_field( 
			$this->id . '_show', 
			__( 'Show', 'dynamicpackages' ), 
			['dy_select_option', 'custom'], 
			$this->id . '_settings', 
			$this->id . '_control_section',
			[
				'key' => $this->id . '_show',
				'label_for' => $this->id . '_show',
				'options' => [
					0 => __('Full Payments and Deposits', 'dynamicpackages'),
					1 => __('Only Deposits', 'dynamicpackages'),
				]
			]
		);
		
		add_settings_field( 
			$this->id . '_debug_email', 
			__( 'Debug Email', 'dynamicpackages' ), 
			['dy_input_option', 'email'],
			$this->id . '_settings', 
			$this->id . '_control_section', 
			[
				'key' => $this->id . '_debug_email',
				'label_for' => $this->id . '_debug_email',
			]
		);
	}

	public function add_settings_page()
	{
		add_submenu_page( $this->plugin_id, $this->name, '💸 '. $this->short_name, 'manage_options', $this->id, [$this, 'settings_page']);
	}
	public function settings_page()
		 { 
		?><div class="wrap">
		<form action="options.php" method="post">
			
			<h1><?php esc_html_e($this->name); ?></h1>	
			<?php echo $this->debug_instructions(); ?>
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

		$min = $this->min;
		$max = $this->max;
		if ($this->show() || ($this->is_active()
			&& Dynamicpackages_Gateways::can_offer_with_add_ons($this->id, $min, $max, $this->show)))
		{
			if(is_singular('packages'))
			{
				$add = true;
			}

			$request_type = Dynamicpackages_Params::get('transaction_details', 'dy_request');
			$failed_gateway = apply_filters('dy_fail_checkout_gateway_name', null);
			
			if(
				in_array(
					$request_type,
					['estimate_request', $failed_gateway],
					true
				)
				&& Dynamicpackages_Submit::is_submission()
				&& dy_validators::validate_request()
			)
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
				'min' => $min,
				'max' => $max,
				'gateway_coupon' => $this->gateway_coupon
            );
		}
		
		return $array;	
	}
	
	public function totals_area($output)
	{
		if(dy_validators::has_deposit())
		{
			$outstanding = wrap_money_full(dy_utilities::outstanding_amount());
			$total =  wrap_money_full(dy_utilities::payment_amount());
			$date = dy_tx::request_value('start_date');
			
			$output .= '<br/><strong style="color: #666666;">'.__('Paid', 'dynamicpackages').'<br/><span class="sm-hide">('.$date.')</span></strong><br/> -'.$total;
			$output .= '<br/><strong style="color: #666666;">'.__('Amount Due', 'dynamicpackages').'</strong><br/> '.$outstanding;
		}
		
		return $output;
	}
	
	public function build_request()
	{
		// IP con preferencia a Cloudflare si existe
		$ip = get_ip_address();

		// Datos principales
		$CCNum  = Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CCNum');
		$CVV2   = Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CVV2');
		$email  = dy_tx::request_value('email');
		$phone  = dy_tx::request_value('country_calling_code') . dy_tx::request_value('phone');

		$ExpYear = Dynamicpackages_Params::get("gateway.$this->id.checkout", 'ExpYear');
		$ExpYear = sprintf('%02d', $ExpYear % 100);

		$ExpMonth = Dynamicpackages_Params::get("gateway.$this->id.checkout", 'ExpMonth');
		$ExpMonth = sprintf('%02d', $ExpMonth);

		// Hash secreto
		$hash = $CCNum . $CVV2 . $email;

		// Armar payload
		return [
			'CCLW'       => $this->cclw,
			'txType'     => 'SALE',
			'CMTN'       => dy_utilities::payment_amount(),
			'CDSC'       => substr(apply_filters('dy_description', ''), 0, 150),
			'CCNum'      => $CCNum,
			'ExpMonth'   => $ExpMonth,
			'ExpYear'    => $ExpYear,
			'CVV2'       => $CVV2,
			'Name'       => dy_tx::request_value('first_name'),
			'LastName'   => dy_tx::request_value('lastname'),
			'Email'      => $email,
			'Address'    => Dynamicpackages_Params::get("gateway.$this->id.checkout", 'address'),
			'Tel'        => $phone,
			'Ip'         => $ip,
			'SecretHash' => hash('sha512', $hash),
		];
	}

	
	public function process_request(): array
	{
		$ch = curl_init();

		curl_setopt_array($ch, [
			CURLOPT_URL => $this->endpoint,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query($this->build_request()),
			CURLOPT_HTTPHEADER => [
				'Content-Type: application/x-www-form-urlencoded',
				'Accept: */*',
			],
			CURLOPT_AUTOREFERER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 120,
		]);

		$result = curl_exec($ch);

		if ($result === false) {
			return ['error' => 'curl_error: ' . curl_error($ch)];
		}

		$decoded_result = json_decode($result, true);

		return is_array($decoded_result)
			? $decoded_result
			: ['error' => 'json_error: ' . (json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : 'unexpected response format')];
	}

	public function debug()
	{
		if(
			post_has('CCNum')
			&& post_has('CVV2')
			&& post_has('email')
			&& Dynamicpackages_Params::get('transaction_details', 'dy_request') === $this->id
			&& Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CCNum') === $this->dummy_cc
			&& $this->user_can_debug()
			&& dy_tx::request_value('email') === $this->debug_email
		)
		{
			if(Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CVV2') === '222')
			{
				return 2;
			}

			if(Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CVV2') === '111')
			{
				return 1;
			}

			if(Dynamicpackages_Params::get("gateway.$this->id.checkout", 'CVV2') === '000')
			{
				return 0;
			}

			return 3;
		}

		return -1;
	}
	
	public function user_can_debug()
	{
		$output = false;
		
		if(is_user_logged_in())
		{
			if(current_user_can('editor') || current_user_can('administrator'))
			{
				$output = true;
			}
		}
		
		return $output;
	}
	
	
		
	public function debug_instructions()
	{
		if($this->user_can_debug())
		{
			return '<p style="line-height: 2; color: #696969; background-color: #ADD8E6; padding: 10px;">🤖 '.sprintf(__('Use the card %s together with the email %s to test Paguelo Facil Development Enviroment. Use the CVV code 222 to generate approved transactions, 111 to generate declined transaction and 000 to generate errors and any other number will retreive Paguelo Facil original response.', 'dynamicpackages'), '<strong>'.esc_html($this->dummy_cc).'</strong>', '<strong>'.esc_html($this->debug_email).'</strong>').'</p>';			
		}
	}

	public function confirmation_message()
	{
		
		global $post;
		$output = '';

		if($post instanceof WP_Post)
		{
			$the_id = $post->ID;
			
			if($post->post_parent > 0)
			{
				$the_id = $post->post_parent;
			}
			
			
			$current_language = current_language();
			$default_language = default_language();
			$value = (string) package_field('package_confirmation_message_'.$current_language, $the_id)
    			?: (string) package_field('package_confirmation_message_'.$default_language, $the_id);

			if($value !== '') {
				$Parsedown = new Parsedown();
				$output = $Parsedown->text($value);			
			}
		}

		return $output;
	}

	public function branding()
	{
		$output = '<p><img src="'.esc_url($this->plugin_dir_url.'assets/visa-mastercard.svg').'" width="250" height="50" /></p>';
		$output .= '<p class="large text-muted">'.sprintf(__('Pay with %s thanks to %s', 'dynamicpackages'), $this->cards_accepted, $this->short_name).'</p>';
		return $output;
	}
}
