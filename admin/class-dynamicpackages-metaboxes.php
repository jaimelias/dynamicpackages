<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dynamicpackages_Metaboxes
{

    public function __construct()
    {
		add_action('add_meta_boxes_packages', [$this, 'package_add_meta_box']);
    }

    public function package_add_meta_box(WP_Post $post): void
    {

		$this->set_args($post);

        add_meta_box('package-a', __('Description', 'dynamicpackages') , [$this,
            'package_description_html'
        ] , 'packages', 'normal', 'default');
        add_meta_box('package-b', __('Pricing Controls', 'dynamicpackages') , [$this,
            'package_pricing_html'
        ] , 'packages', 'normal', 'default');

        if (!$this->has_children)
        {
            add_meta_box('package-c', __('Rates', 'dynamicpackages') , [$this,
                'package_rates_html'
            ] , 'packages', 'normal', 'default');
        }

        add_meta_box('package-d', __('Availability', 'dynamicpackages') , [$this,
            'package_availability_html'
        ] , 'packages', 'normal', 'default');

        if (!$this->is_child)
        {

            add_meta_box('package-f', __('Messages', 'dynamicpackages') , [$this,
                'package_messages_html'
            ] , 'packages', 'normal', 'default');
        }

		if(!$this->is_child || ($this->is_transport && $this->is_child))
		{
            add_meta_box('package-e', __('Departure', 'dynamicpackages') , [$this,
                'package_departure_html'
            ] , 'packages', 'normal', 'default');
		}

		add_meta_box('package-g', __('Coupons', 'dynamicpackages') , [$this,
			'package_coupon_html'
		] , 'packages', 'normal', 'default');


		add_meta_box('package-h', __('Controls', 'dynamicpackages') , [$this,
			'package_controls_html'
		] , 'packages', 'normal', 'default');


    }

	public function set_args(WP_Post $post): void
	{
		$post_id = $post->ID;
		$this->coupons = package_field('package_coupons', $post_id);
		$this->price_chart = package_field('package_price_chart', $post_id);
		$this->occupancy_chart = package_field('package_occupancy_chart', $post_id);
		$this->disabled_dates = package_field('package_disabled_dates', $post_id);
		$this->enabled_dates = package_field('package_enabled_dates', $post_id);
		$this->seasons_chart = package_field('package_seasons_chart', $post_id);
        $this->package_type = (int) package_field('package_type', $post_id);
		$this->length_unit = (int) package_field('package_length_unit', $post_id);
		$this->fixed_price = (int) package_field('package_fixed_price', $post_id);
        $this->show_pricing = (int) package_field('package_show_pricing', $post_id);
        $this->auto_booking = (int) package_field('package_auto_booking', $post_id);
        $this->payment = (int) package_field('package_payment', $post_id);
        $this->deposit = (float) package_field('package_deposit', $post_id);
		$this->max_coupons = (int) package_field('package_max_coupons', $post_id);
		$this->min_persons = (int) package_field('package_min_persons', $post_id);
		$this->max_persons = (int) package_field('package_max_persons', $post_id);
		$this->free = (int) package_field('package_free', $post_id);
		$this->discount = (int) package_field('package_discount', $post_id);
		$this->num_seasons = (int) package_field('package_num_seasons', $post_id);
		$this->booking_from = (int) package_field('package_booking_from', $post_id);
		$this->booking_to = (int) package_field('package_booking_to', $post_id);
		$this->disabled_num = (int) package_field('package_disabled_num', $post_id);
		$this->enabled_num = (int) package_field('package_enabled_num', $post_id);
		$this->package_check_in_end_hour = package_field('package_check_in_end_hour', $post_id);
		$this->check_in_hour = package_field('package_check_in_hour', $post_id);
		$this->one_way_surcharge = package_field('package_one_way_surcharge', $post_id);
		$this->start_hour = package_field('package_start_hour', $post_id);
		$this->start_address = package_field('package_start_address', $post_id);
		$this->start_address_short = package_field('package_start_address_short', $post_id);
		$this->end_hour = package_field('package_end_hour', $post_id);
		$this->return_address = package_field('package_return_address', $post_id);
		$this->return_address_short = package_field('package_return_address_short', $post_id);
		$this->increase_persons = (int) package_field('package_increase_persons', $post_id);
		$this->by_hour = (int) package_field('package_by_hour', $post_id);
		$this->min_hour = package_field('package_min_hour', $post_id);
		$this->max_hour = package_field('package_max_hour', $post_id);
		$this->disabled_dates_api = package_field('package_disabled_dates_api', $post_id);
		$this->display = (int) package_field('package_display', $post_id);
		$this->code = package_field('package_trip_code', $post_id);
		$this->duration = (float) package_field('package_duration', $post_id);
		$this->duration_max = (float) package_field('package_max_duration', $post_id);
		$this->badge = (int) package_field('package_badge', $post_id);
		$this->badge_color = package_field('package_badge_color', $post_id);
		$this->schema = (int) package_field('package_schema', $post_id);
		$this->is_child = $post->post_parent > 0;
		$this->disable_child = $this->is_child ? 'disabled' : '';
		$this->has_children = (bool) get_posts([
			'post_type'      => 'packages',
			'post_parent'    => $post_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		]);
		$this->is_parent_with_no_child = !$this->is_child && !$this->has_children;
		$this->is_transport = dy_utilities::get_package_type($post_id) === 'transport';
		$this->languages = get_languages();
		$this->count_languages = count($this->languages);
		$this->week_days = dy_get_week_days_abbr();
		$this->week_day_names = dy_get_week_day_names_long();
		$this->set_lang_fields($post_id);
		$this->set_week_day_fields($post_id);
		$this->set_table_args();
		$this->redirect_page = (int) package_field('package_redirect_page', $post_id);
	}

	public function set_week_day_fields(int $post_id): void
	{
		$week_day_fields = ['week_day_surcharge', 'day'];

		for($x = 0; $x < 7; $x++)
		{
			for($w = 0; $w < count($week_day_fields); $w++)
			{
				$id =  $week_day_fields[$w].'_'.$this->week_days[$x];
				$name = 'package_' . $id;
				$this->$id = (int) package_field($name, $post_id);
			}
		}
	}

	public function set_lang_fields(int $post_id): void
	{
		//handles language based fields
		$lang_fields = ['confirmation_message', 'child_title', 'redirect_url'];

		for($x = 0; $x < count($lang_fields); $x++)
		{
			for($l = 0; $l < $this->count_languages; $l++)
			{
				$id =  $lang_fields[$x].'_'.$this->languages[$l];
				$name = 'package_' . $id;
				$this->$id = package_field($name, $post_id);
			}
		}		
	}

	public function set_table_args()
	{
		$this->coupon_args = [
			'container' => 'coupons',
			'textarea' => 'package_coupons',
			'headers' => [
				__('Code', 'dynamicpackages') ,
				__('Discount (%)', 'dynamicpackages') ,
				__('Expiration', 'dynamicpackages') ,
				__('Publish', 'dynamicpackages') ,
				__('Min. Duration', 'dynamicpackages') ,
				__('Max. Duration', 'dynamicpackages'),
				__('Bookings After Expires', 'dynamicpackages'),
			] ,
			'type' => [
				'text',
				'numeric',
				'date',
				'checkbox',
				'numeric',
				'numeric',
				'checkbox',
			] ,
			'min' => 'package_max_coupons',
			'max' => 'package_max_coupons',
			'value' => $this->coupons,
			'disabled' => $this->disable_child
		];

		$this->price_chart_args = [
			'container' => 'price_chart',
			'textarea' => 'package_price_chart',
			'headers' => [
				__('Regular', 'dynamicpackages') ,
				__('Discount', 'dynamicpackages')
			] ,
			'type' => [
				'currency',
				'currency'
			] ,
			'min' => 'package_min_persons',
			'max' => 'package_max_persons',
			'value' => $this->price_chart
		];

		$this->occupancy_chart_args = [
			'container' => 'occupancy_chart',
			'textarea' => 'package_occupancy_chart',
			'headers' => $this->price_chart_args['headers'],
			'type' => $this->price_chart_args['type'],
			'max' => 'package_max_persons'
		];

		$this->disabled_dates_args = [
			'container' => 'disabled_dates',
			'dateRanges' => [[0, 1]],
			'textarea' => 'package_disabled_dates',
			'headers' => [
				__('From', 'dynamicpackages') ,
				__('To', 'dynamicpackages')
			] ,
			'type' => [
				'date',
				'date'
			] ,
			'min' => 'package_disabled_num',
			'max' => 'package_disabled_num',
			'value' => $this->disabled_dates
		];

		$this->enabled_dates_args = [
			'container' => 'enabled_dates',
			'dateRanges' => [[0, 1]],
			'textarea' => 'package_enabled_dates',
			'headers' => [
				__('From', 'dynamicpackages') ,
				__('To', 'dynamicpackages')
			] ,
			'type' => [
				'date',
				'date'
			] ,
			'min' => 'package_enabled_num',
			'max' => 'package_enabled_num',
			'value' => $this->enabled_dates,
			'disabled' => $this->disable_child
		];


		$this->seasons_args = [
			'container' => 'seasons_chart',
			'dateRanges' => [[1, 2]],
			'textarea' => 'package_seasons_chart',
			'headers' => [
				__('Name', 'dynamicpackages') ,
				__('From', 'dynamicpackages') ,
				__('To', 'dynamicpackages') ,
				__('Duration', 'dynamicpackages') ,
				__('ID', 'dynamicpackages')
			] ,
			'type' => [
				'text',
				'date',
				'date',
				'dropdown',
				'readonly'
			] ,
			'dropdown' => [
				1,
				2,
				3,
				4,
				5,
				6,
				7
			] ,
			'min' => 'package_num_seasons',
			'max' => 'package_num_seasons',
			'value' => $this->seasons_chart,
			'disabled' => $this->disable_child
		];
	}

    public function select_number($name, $min = 1, $max = 50, $attr = '')
    {
		$max = $max + $min;
        $options = '';
        $value = $this->$name;
		$name_attr = 'package_'.$name;

        for ($x = $min; $x < $max; $x++)
        {
            $selected = '';

            if ($value == $x)
            {
                $selected = 'selected';
            }

            $options .= '<option ' . esc_attr($selected) . '>' . $x . '</option>';
        }

        echo '<select id="' . esc_attr($name_attr) . '" name="' . esc_attr($name_attr) . '" ' . esc_attr($attr) . '>' . $options . '</select>';

    }

    public function package_coupon_html($post)
    { 
		?>
		<?php if ($this->package_type === 3 && !Dynamicpackages_Schedule::has_start_time($post->ID)): ?>
			<p class="description"><?php echo esc_html__('Hourly coupons with an expiration date and Bookings After Expires turned off are inactive. Set a Departure Hour or enable Book by Hour with a valid time range to activate them.', 'dynamicpackages'); ?></p>
		<?php endif; ?>
		<p><label><?php echo esc_html(__('Number of coupons', 'dynamicpackages')); ?> <?php $this->select_number('max_coupons', 1, 10, $this->disable_child); ?></label></p>
		
		<?php echo dy_table($this->coupon_args); ?>
		
		<?php
    }

    public function package_messages_html($post)
    { ?>

		<?php
			for($x = 0; $x < $this->count_languages; $x++)
			{
				$lang = $this->languages[$x];
				$id = 'confirmation_message_' . $lang;
				$name = 'package_' . $id;
				?>
					<p>
						<label for="<?php echo esc_attr($name); ?>"><?php echo esc_html(__('Confirmation Message', 'dynamicpackages')); ?> - <?php esc_html_e($lang); ?></label></br>
						<textarea cols="40" rows="6" type="text" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($name); ?>"><?php echo esc_textarea($this->$id); ?></textarea>
					</p>
				<?php
			}
		?>
		
		<?php
    }

    public function package_controls_html($post)
    { ?>

		<?php
			for($x = 0; $x < $this->count_languages; $x++)
			{
				$lang = $this->languages[$x];
				$id = 'redirect_url_' . $lang;
				$name = 'package_' . $id;
				?>
					<p>
						<label for="<?php echo esc_attr($name); ?>"><?php echo esc_html(__('Redirect URL', 'dynamicpackages')); ?> - <?php esc_html_e($lang); ?></label></br>
						<input class="width-100" type="url" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($name); ?>" value="<?php echo esc_url($this->$id); ?>" />
					</p>
				<?php
			}

			
		?>

			<select name="package_redirect_page" id="package_redirect_page">
				<option value="0" <?php echo ($this->redirect_page == 0) ? 'selected' : ''; ?>>Package Page</option>
				<option value="1" <?php echo ($this->redirect_page == 1) ? 'selected' : ''; ?>>Booking Page</option>
			</select>
		
		<?php
    }

    public function package_departure_html($post)
    { ?>

		<?php if ($this->is_transport): ?>
			<h3><?php echo esc_html(__('Transport', 'dynamicpackages')); ?></h3>

			<p>
			<label for="package_one_way_surcharge"><?php echo esc_html(__('One-way Surcharge', 'dynamicpackages')); ?></label></br>
			<input type="number" step="0.01" min="0" name="package_one_way_surcharge" id="package_one_way_surcharge" value="<?php echo esc_attr($this->one_way_surcharge); ?>" <?php echo esc_attr($this->disable_child); ?>>%
		</p>

		<?php
        endif; ?>

		<?php $this->schedule_editor('start_hour', $this->start_hour, $this->check_in_hour, __('Departure Hour', 'dynamicpackages')); ?>
		<p>
			<label for="package_start_address"><?php echo esc_html(__('Departure Address', 'dynamicpackages')); ?></label></br>
			<textarea cols="60" type="text" name="package_start_address" id="package_start_address" <?php echo esc_attr($this->disable_child); ?>><?php echo esc_textarea($this->start_address); ?></textarea>
		</p>

		<?php if ($this->is_transport): ?>

			<p>
				<label for="package_start_address_short"><?php echo esc_html(__('Departure Address Short', 'dynamicpackages')); ?></label></br>
				<input type="text" name="package_start_address_short" id="package_start_address_short" value="<?php echo esc_attr($this->start_address_short); ?>" <?php echo esc_attr($this->disable_child); ?>> 
			</p>

			<h3><?php esc_html_e('Return', 'dynamicpackages'); ?></h3>
			
			<?php $this->schedule_editor('end_hour', $this->end_hour, $this->package_check_in_end_hour, __('Return Hour', 'dynamicpackages')); ?>
			<p>
				<label for="package_return_address"><?php echo esc_html(__('Departure Address', 'dynamicpackages')); ?></label></br>
				<textarea cols="60" type="text" name="package_return_address" id="package_return_address" <?php echo esc_attr($this->disable_child); ?>><?php echo esc_textarea($this->return_address); ?></textarea>
			</p>
			
			<p>
				<label for="package_return_address_short"><?php echo esc_html(__('Short Departure Address', 'dynamicpackages')); ?></label></br>
				<input type="text" name="package_return_address_short" id="package_return_address_short" value="<?php echo esc_attr($this->return_address_short); ?>" <?php echo esc_attr($this->disable_child); ?>>
			</p>		
			
		<?php endif; ?>

		<?php
    }

	private function schedule_editor(string $type, string $hours, string $check_ins, string $label): void
	{
		$hour_field = 'package_' . $type;
		$check_in_field = Dynamicpackages_Schedule::CHECK_IN_FIELDS[$type];
		$rows = Dynamicpackages_Schedule::parse($hours, $check_ins) ?: [['hour' => '', 'check_in' => null]];
		$render_row = function (array $row, int $index) use ($hour_field, $label): void {
			$hour_id = $hour_field . '-choice-' . $index . '-0';
			$check_in_id = $hour_field . '-choice-' . $index . '-1';
			?>
			<div data-schedule-row>
				<div class="dy-schedule-field">
					<label for="<?php echo esc_attr($hour_id); ?>"><?php echo esc_html($label); ?></label>
					<input type="text" class="timepicker" id="<?php echo esc_attr($hour_id); ?>" data-schedule-hour value="<?php echo esc_attr($row['hour']); ?>" <?php disabled($this->is_child); ?>>
				</div>
				<div class="dy-schedule-field">
					<label for="<?php echo esc_attr($check_in_id); ?>"><?php esc_html_e('Check-in Hour', 'dynamicpackages'); ?></label>
					<input type="text" class="timepicker" id="<?php echo esc_attr($check_in_id); ?>" data-schedule-check-in value="<?php echo esc_attr($row['check_in'] ?? ''); ?>" <?php disabled($this->is_child); ?>>
				</div>
				<div class="dy-schedule-actions">
					<button type="button" class="button" data-move-schedule-row="up" <?php disabled($this->is_child); ?>><?php esc_html_e('Move up', 'dynamicpackages'); ?></button>
					<button type="button" class="button" data-move-schedule-row="down" <?php disabled($this->is_child); ?>><?php esc_html_e('Move down', 'dynamicpackages'); ?></button>
					<button type="button" class="button" data-remove-schedule-row <?php disabled($this->is_child); ?>><?php esc_html_e('Remove', 'dynamicpackages'); ?></button>
				</div>
			</div>
			<?php
		};
		?>
		<div data-package-schedule <?php if ($this->is_child) echo 'data-inherited'; ?>>
			<textarea hidden data-schedule-hours name="<?php echo esc_attr($hour_field); ?>" id="<?php echo esc_attr($hour_field); ?>" <?php disabled($this->is_child); ?>><?php echo esc_textarea($hours); ?></textarea>
			<textarea hidden data-schedule-check-ins name="<?php echo esc_attr($check_in_field); ?>" id="<?php echo esc_attr($check_in_field); ?>" <?php disabled($this->is_child); ?>><?php echo esc_textarea($check_ins); ?></textarea>
			<div data-schedule-rows>
				<?php foreach ($rows as $index => $row) { $render_row($row, $index); } ?>
			</div>
			<template><?php $render_row(['hour' => '', 'check_in' => null], 0); ?></template>
			<button type="button" class="button" data-add-schedule-row <?php disabled($this->is_child); ?>><?php esc_html_e('Add time', 'dynamicpackages'); ?></button>
		</div>
		<?php
	}

    public function package_pricing_html($post)
    { ?>		
		<?php if (!$this->is_child): ?>	
				<p>
					<label for="package_show_pricing"><?php echo esc_html(__('Show Price Table', 'dynamicpackages')); ?></label><br />
					<select name="package_show_pricing" id="package_show_pricing">
						<option value="0" <?php echo ($this->show_pricing == 0) ? 'selected' : ''; ?> ><?php echo esc_html__('Yes', 'dynamicpackages'); ?> (<?php echo esc_html__('default', 'dynamicpackages'); ?>)</option>			
						<option value="1" <?php echo ($this->show_pricing == 1) ? 'selected' : ''; ?> ><?php echo esc_html__('No', 'dynamicpackages'); ?></option>			
					</select>
				</p>

				<p>
					<label for="package_auto_booking"><?php echo esc_html(__('Enable Automatic Booking', 'dynamicpackages')); ?></label><br />
					<select name="package_auto_booking" id="package_auto_booking">
						<option value="0" <?php echo ($this->auto_booking == 0) ? 'selected' : ''; ?> >No</option>
						<option value="1" <?php echo ($this->auto_booking == 1) ? 'selected' : ''; ?> >Yes</option>
					</select>
				</p>				
			<?php
        endif; ?>
			
			<?php if ($this->is_child || $this->is_parent_with_no_child): ?>
			
			<p>
				<label for="package_min_persons"><?php echo esc_html(__('Minimum Number of participants', 'dynamicpackages')); ?></label><br />
				
				<?php $this->select_number('min_persons', 1, 99); ?>
				
			</p>
			<p>
				<label for="package_max_persons"><?php echo esc_html(__('Maximum Number of participants', 'dynamicpackages')); ?></label><br />
				<?php $this->select_number('max_persons', 1, 500); ?>
			</p>
			<p>
				<label for="package_free"><span><?php echo esc_html(__('Children free up to', 'dynamicpackages')); ?></span></br>
				<?php $this->select_number('free', 0, 17); ?>
				 <?php echo esc_html(__('year old', 'dynamicpackages')); ?></label>
			</p>
			<p>
				<label for="package_discount"><span><?php echo esc_html(__('Children Discount up to', 'dynamicpackages')); ?></span></br>
				<?php $this->select_number('discount', 0, 17); ?>
				 <?php echo esc_html(__('year old', 'dynamicpackages')); ?></label>
			</p>
			<p>
				<label for="package_increase_persons"><?php echo esc_html(__('Increase maximum number of participants by', 'dynamicpackages')); ?></label><br />
				<span><input type="number" min="0" name="package_increase_persons" id="package_increase_persons" value="<?php echo esc_attr($this->increase_persons); ?>"> <?php echo esc_html(__('get more leads even if the prices are not defined', 'dynamicpackages')); ?>.</span>
			</p>	
		<?php
        endif; ?>
			
		<?php if (!$this->is_child): ?>
			<p>
				<label for="package_payment"><?php echo esc_html(__('Payment', 'dynamicpackages')); ?></label><br />
				<select name="package_payment" id="package_payment">
					<option value="0" <?php echo ($this->payment === 0) ? 'selected' : ''; ?> ><?php echo esc_html__('Full Payment', 'dynamicpackages'); ?></option>
					<option value="1" <?php echo ($this->payment === 1) ? 'selected' : ''; ?> ><?php echo esc_html__('Deposit', 'dynamicpackages'); ?></option>
				</select>
				<label for="package_deposit"><input type="number" step="0.1" name="package_deposit" id="package_deposit" value="<?php echo esc_attr($this->deposit); ?>">%</label>
			</p>
		<?php endif; ?>


		<fieldset>	

			<h3><?php echo esc_html(__('Number of Special Seasons', 'dynamicpackages')); ?> <?php $this->select_number('num_seasons', 0, 10, $this->disable_child); ?></h3>
		
			<?php echo dy_table($this->seasons_args); ?>
	
		</fieldset>
		
		<?php
    }


	public function build_week_day_surcharge_fields()
	{
		$output = '<h3 id="week_day_surcharges">' . esc_html(__('Surcharge per day of the week', 'dynamicpackages')) . '</h3>';

		for ($x = 0; $x < 7; $x++)
		{
			$day = $this->week_days[$x];
			$id = 'week_day_surcharge_'.$day;
			$name = 'package_' . $id;
			$output .= '<p><label for="' . esc_attr($name) . '">';
			$output .= '<input value="' . esc_attr($this->$id) . '" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" type="number" />% ';
			$output .= $day . '</label></p>';
		}

		return $output;
	}

    public function package_rates_html($post)
    { ?>
		

		<fieldset>
			<?php echo '<h3>'.esc_html(__('Base Prices - Per Person', 'dynamicpackages')).'</h3>'; ?>
			<?php echo dy_table($this->price_chart_args); ?>
		</fieldset>
		

		<fieldset>			
			<h3 id="package_variable_duration_price_title"><?php echo esc_html(__('Variable Duration Prices - Per Person', 'dynamicpackages')); ?></h3>
			
			<?php echo dy_table_field('package_occupancy_chart', $this->occupancy_chart); ?>
			<div id="special_seasons" data-occupancy-config="<?php echo esc_attr(wp_json_encode($this->occupancy_chart_args)); ?>"></div>

			<?php echo $this->build_week_day_surcharge_fields(); ?>
		</fieldset>
		
		<?php
    }

    public function package_availability_html($post)
    { 
		?>
		
		<?php if (!$this->is_child): ?>
			<h4><?php echo esc_html(__('Accept Bookings', 'dynamicpackages')); ?></h4>
			<p>
				<label for="package_booking_from"><?php echo esc_html(__('Between', 'dynamicpackages')); ?> 
				<?php $this->select_number('booking_from', 0, 366); ?>
				</label> <?php echo esc_html(__('to', 'dynamicpackages')); ?>
				<label for="package_booking_to">
				<?php $this->select_number('booking_to', 0, 366); ?> 
				<?php echo esc_html(__('days', 'dynamicpackages')); ?></label>
			</p>		
			


			<h4><?php echo esc_html(__('Book by Hour', 'dynamicpackages')); ?></h4>
			<p>
				<select name="package_by_hour" id="package_by_hour">
					<option value="0" <?php echo ($this->by_hour === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('No', 'dynamicpackages')); ?></option>			
					<option value="1" <?php echo ($this->by_hour === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Yes', 'dynamicpackages')); ?></option>			
				</select>
				<?php echo esc_html(__('between', 'dynamicpackages')); ?>
				<input type="text" class="timepicker" name="package_min_hour" id="package_min_hour" value="<?php echo esc_attr($this->min_hour); ?>" > 
				<?php esc_html_e('and', 'dynamicpackages'); ?>
				<input type="text" class="timepicker" name="package_max_hour" id="package_max_hour" value="<?php echo esc_attr($this->max_hour); ?>" > 			
			</p>	
		<?php endif; ?>
		<fieldset>
			

		<?php if(!$this->has_children): ?>

			<h4><?php echo esc_html(__('Disable Days', 'dynamicpackages')); ?></h4>
			<p>
				<?php echo $this->build_disabled_days(); ?>
			</p>

			<h3><?php esc_html_e('Disabled Dates', 'dynamicpackages'); ?> <?php $this->select_number('disabled_num', 1, 30); ?></h3>
			
			<?php echo dy_table($this->disabled_dates_args); ?>
		<?php endif; ?>
		
		<h3><?php esc_html_e('Disabled Dates API Endpoint', 'dynamicpackages'); ?></h3>
		<p><input type="url" class="width-100" name="package_disabled_dates_api" id="package_disabled_dates_api" value="<?php echo esc_url($this->disabled_dates_api); ?>" > </p>
		</fieldset>
		
		<h3><?php echo esc_html(__('Force Enabled Dates', 'dynamicpackages')); ?> <?php $this->select_number('enabled_num', 1, 20, $this->disable_child); ?></h3>
		
		<?php echo dy_table($this->enabled_dates_args); ?>
	
		<?php
    }

	public function build_disabled_days()
	{
		$output = '';

		for($x = 0; $x < 7; $x++)
		{
			$day = $this->week_days[$x];
			$label = $this->week_day_names[$x];
			$id = 'day_' . $day;
			$name = 'package_'.$id;
			$checked = ($this->$id === 1) ? ' checked="checked" ' : '';
			$output .= '<label for="'.esc_attr($name).'"><input type="checkbox" name="'.esc_attr($name).'" id="'.esc_attr($name).'" value="1"  '.$checked.'/> '.esc_html($label).' </label>';
			$output .= '<br/>';
		}	

		return $output;
	}

    public function package_description_html($post)
    { ?>
		
		<?php

			wp_nonce_field('_package_nonce', 'package_nonce');

			if ($this->is_child || $this->has_children)
			{


				for($x = 0; $x < $this->count_languages; $x++)
				{
					$lang = $this->languages[$x];
					$id = 'child_title_'.$lang;
					$name = 'package_'.$id;
					$prefix = ($this->is_child) ? __('Subpackage Short Title', 'dynamicpackages') : __('Parent Category Title', 'dynamicpackages'); 

					?>
						<p>
							<label for="<?php echo esc_attr($name); ?>"><?php echo esc_html($prefix); ?> - <?php echo esc_html($lang); ?></label></br>
							<input type="text" value="<?php echo esc_attr($this->$id); ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($name); ?>">
						</p>			
					<?php
				}
			}
		?>		
		
		<?php if (!$this->is_child): ?>
			<p>
				<label for="package_display"><?php echo esc_html(__('Hide Package', 'dynamicpackages')); ?></label><br />
				<select name="package_display" id="package_display">
					<option value="0" <?php echo ($this->display === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('No', 'dynamicpackages')); ?> (<?php echo esc_html(__('default', 'dynamicpackages')); ?>)</option>
					<option value="1" <?php echo ($this->display === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Yes', 'dynamicpackages')); ?></option>
				</select>
			</p>
			
			<p>
				<label for="package_schema"><?php echo esc_html(__('Schema Type', 'dynamicpackages')); ?></label><br />
				<select name="package_schema" id="package_schema">
					<option value="0" <?php echo ($this->schema === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('Event', 'dynamicpackages')); ?> (<?php echo esc_html(__('default', 'dynamicpackages')); ?>)</option>
					<option value="1" <?php echo ($this->schema === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Product', 'dynamicpackages')); ?></option>
				</select>
			</p>			
			
			<p>
				<label for="package_trip_code"><?php echo esc_html(__('Code', 'dynamicpackages')); ?></label><br />
				<input type="text" name="package_trip_code" id="package_trip_code" value="<?php echo esc_attr($this->code); ?>">
			</p>
		<?php endif; ?>

		<p>
			<label for="package_type"><?php echo esc_html(__('Package Type', 'dynamicpackages')); ?></label><br />
			<select name="package_type" id="package_type" <?php echo esc_attr($this->disable_child); ?>>
				<option value="0" <?php echo ($this->package_type === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('One day', 'dynamicpackages')); ?></option>
				<option value="1" <?php echo ($this->package_type === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Multi-day', 'dynamicpackages')); ?></option>
				<option value="2" <?php echo ($this->package_type === 2) ? 'selected' : ''; ?> ><?php echo esc_html(__('Rental (per day)', 'dynamicpackages')); ?></option>
				<option value="3" <?php echo ($this->package_type === 3) ? 'selected' : ''; ?> ><?php echo esc_html(__('Rental (per hour)', 'dynamicpackages')); ?></option>
				<option value="4" <?php echo ($this->package_type === 4) ? 'selected' : ''; ?> ><?php echo esc_html(__('Transport', 'dynamicpackages')); ?></option>	
			</select>
		</p>	
		<p>
			<label for="package_length_unit"><?php echo esc_html(__('Length Unit', 'dynamicpackages')); ?></label><br />
			<select name="package_length_unit" id="package_length_unit" <?php echo esc_attr($this->disable_child); ?>>
					<option value="0" <?php echo ($this->length_unit === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('Minutes', 'dynamicpackages')); ?></option>		
					<option value="1" <?php echo ($this->length_unit === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Hours', 'dynamicpackages')); ?></option>
					<option value="2" <?php echo ($this->length_unit === 2) ? 'selected' : ''; ?> ><?php echo esc_html(__('Days', 'dynamicpackages')); ?></option>
					<option value="3" <?php echo ($this->length_unit === 3) ? 'selected' : ''; ?> ><?php echo esc_html(__('Nights', 'dynamicpackages')); ?></option>		
					<option value="4" <?php echo ($this->length_unit === 4) ? 'selected' : ''; ?> ><?php echo esc_html(__('Weeks', 'dynamicpackages')); ?></option>
			</select>
		</p>

		<p>
			<label for="package_duration"><?php echo esc_html(__('Duration', 'dynamicpackages')); ?></label><br />
			<input type="number" step="1" min="1" name="package_duration" id="package_duration" <?php echo esc_attr($this->disable_child); ?> value="<?php echo esc_attr($this->duration > 0) ? $this->duration : 1; ?>">
		</p>

		<p>
			<label for="package_max_duration"><?php echo esc_html(__('Maximum Duration', 'dynamicpackages')); ?></label><br />
			<input type="number" step="1" min="1" name="package_max_duration" <?php echo esc_attr($this->disable_child); ?> id="package_max_duration" value="<?php echo esc_attr($this->duration_max); ?>">
		</p>

		<?php if (!$this->is_child): ?>

			<p>
				<label for="package_fixed_price"><?php echo esc_html(__('Show Prices Per Person', 'dynamicpackages')); ?></label><br />
				<select name="package_fixed_price" id="package_fixed_price">
					<option value="0" <?php echo ($this->fixed_price === 0) ? 'selected' : ''; ?> ><?php echo esc_html(__('Yes', 'dynamicpackages')); ?> (<?php echo esc_html(__('default', 'dynamicpackages')); ?>)</option>
					<option value="1" <?php echo ($this->fixed_price === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('No', 'dynamicpackages')); ?> (<?php echo esc_html(__('fixed prices', 'dynamicpackages')); ?>)</option>				
				</select>
			</p>
			
			<p>
				<label for="package_badge"><?php echo esc_html(__('Show Badge', 'dynamicpackages')); ?></label><br />
				<select name="package_badge" id="package_badge">
					<option value="0" <?php echo ($this->badge === 0) ? 'selected' : ''; ?> >None</option>			
					<option value="1" <?php echo ($this->badge === 1) ? 'selected' : ''; ?> ><?php echo esc_html(__('Best Seller', 'dynamicpackages')); ?></option>
					<option value="2" <?php echo ($this->badge === 2) ? 'selected' : ''; ?> ><?php echo esc_html(__('New', 'dynamicpackages')); ?></option>
					<option value="3" <?php echo ($this->badge === 3) ? 'selected' : ''; ?> ><?php echo esc_html(__('Offer', 'dynamicpackages')); ?></option>
					<option value="4" <?php echo ($this->badge === 4) ? 'selected' : ''; ?> ><?php echo esc_html(__('Featured', 'dynamicpackages')); ?></option>
					<option value="5" <?php echo ($this->badge === 5) ? 'selected' : ''; ?> ><?php echo esc_html(__('Last Minute Deal', 'dynamicpackages')); ?></option>					
				</select>
			</p>
			
			<p>
				<label for="package_badge_color"><?php echo esc_html(__('Badge Color', 'dynamicpackages')); ?></label><br />
				<select  name="package_badge_color" id="package_badge_color">

				<option value="white" <?php echo ($this->badge_color === 'white') ? 'selected' : ''; ?> ><?php echo esc_html(__('White', 'dynamicpackages')); ?></option>
				
				<option value="black" <?php echo ($this->badge_color === 'black') ? 'selected' : ''; ?> ><?php echo esc_html(__('Black', 'dynamicpackages')); ?></option>
				
				<option value="grey" <?php echo ($this->badge_color === 'grey') ? 'selected' : ''; ?> ><?php echo esc_html(__('Grey', 'dynamicpackages')); ?></option>
				
				<option value="blue" <?php echo ($this->badge_color === 'blue') ? 'selected' : ''; ?> ><?php echo esc_html(__('Blue', 'dynamicpackages')); ?></option>	
				
				<option value="green" <?php echo ($this->badge_color === 'green') ? 'selected' : ''; ?> ><?php echo esc_html(__('Green', 'dynamicpackages')); ?></option>	
				
				<option value="turquoise" <?php echo ($this->badge_color === 'turquoise') ? 'selected' : ''; ?> ><?php echo esc_html(__('Turquoise', 'dynamicpackages')); ?></option>	
				
				<option value="purple" <?php echo ($this->badge_color === 'purple') ? 'selected' : ''; ?> ><?php echo esc_html(__('Purple', 'dynamicpackages')); ?></option>	
				
				<option value="red" <?php echo ($this->badge_color === 'red') ? 'selected' : ''; ?> ><?php echo esc_html(__('Red', 'dynamicpackages')); ?></option>
				
				<option value="orange" <?php echo ($this->badge_color === 'orange') ? 'selected' : ''; ?> ><?php echo esc_html(__('Orange', 'dynamicpackages')); ?></option>	
				
				<option value="yellow" <?php echo ($this->badge_color === 'yellow') ? 'selected' : ''; ?> ><?php echo esc_html(__('Yellow', 'dynamicpackages')); ?></option>				
				</select>
			</p>		
		<?php
        endif; ?>
		<?php
    }
}

?>
