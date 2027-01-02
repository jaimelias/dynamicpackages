<?php

if ( !defined( 'WPINC' ) ) exit;


#[AllowDynamicProperties]
class dy_utilities {

	private static $cache = [];

	public static function get_package_type($the_id = null)
	{
		$cache_key = $the_id.'_get_package_type';
		$output = '';

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		$all_types = [
			'0' => 'one-day',
			'1' => 'multi-day',
			'2' => 'rental-per-day',
			'3' => 'rental-per-hour',
			'4' => 'transport',
		];

		if($the_id !== null)
		{
			$post = get_post($the_id);
		} else {
			
			global $post;

			if($post->post_parent > 0)
			{
				$the_id = $post->post_parent;
			}
		}

		$type = (string) package_field('package_type', $the_id);

		if(!array_key_exists($type, $all_types)) {
			return '';
		}

		$output = $all_types[$type];

		self::$cache[$cache_key] = $output;

		return $output;
		
	}

	public static function sort_by_arr() : array {
		return ['new', 'low', 'high', 'today', 'tomorrow', 'week', 'month'];
	}

	public static function start_date() : int|bool {
		$cache_key = 'dy_start_date';

		if( array_key_exists($cache_key, self::$cache) ) {
			return self::$cache[$cache_key];
		}

		$start_date = dy_tx::request_value('start_date');

		if(!is_valid_short_date($start_date)) {
			return self::$cache[$cache_key] = false;
		}

		//strtotime returns false on invalid param
		return self::$cache[$cache_key] = strtotime($start_date.' 00:00:00');
	}

	public static function end_date() : int|bool {
		$cache_key = 'dy_end_date';

		if( array_key_exists($cache_key, self::$cache) ) {
			return self::$cache[$cache_key];
		}

		$end_date = dy_tx::request_value('end_date');

		if(!is_valid_short_date($end_date)) {
			return self::$cache[$cache_key] = false;
		}
		
		//strtotime returns false on invalid param
		return self::$cache[$cache_key] =  strtotime($end_date.' 00:00:00');
	}

	public static function get_multi_day_duration(int|false $start, int|false $end): int
	{
		if ($start === false || $end === false || $end <= $start) return 0;

		// Calendar days can be shorter or longer than 24 hours.
		$from = new DateTimeImmutable(date('Y-m-d', $start));
		$to = new DateTimeImmutable(date('Y-m-d', $end));
		return (int) $from->diff($to)->days;
	}

	public static function min_range($the_id = null)
	{
		// get number of days offset (default to 0)
		$date_from = (int) package_field('package_booking_from', $the_id);

		// today at midnight as a base timestamp
		$base = strtotime('today 00:00');

		if($date_from === 0)
		{
			return $base;
		}

		$min_range = strtotime("+{$date_from} days", $base);
		//$min_range = strtotime("-1 day", $min_range);

		// return the final timestamp
		return $min_range;
	}

	public static function max_range($the_id = null)
	{
		$date_to = package_field('package_booking_to', $the_id);
		$date_to  = ($date_to) ? $date_to : 365;;
		return strtotime("+ {$date_to} days", strtotime('today midnight'));		
	}
	
	public static function pax_num(): int
	{
		return self::$cache['pax_num'] ??= dy_tx::request_value('pax_regular')
			+ dy_tx::request_value('pax_discount')
			+ dy_tx::request_value('pax_free');
	}

	public static function normalize_coupon_code($value) {
		if (!is_string($value)) {
			return null;
		}

		$value = preg_replace(
			'/[^A-Za-z0-9 ]/',
			'',
			strtolower($value)
		);

		if (!is_string($value)) {
			return null;
		}

		$value = trim($value);

		return preg_match('/[a-z0-9]/', $value) === 1
			? $value
			: null;
	}
	

	/**
	 * The editor rejects the whole change on error. Existing tables can still
	 * supply valid, unambiguous coupons in their original order.
	 *
	 * @return array{coupons: array<int|string, object>, error: ?string}
	 */
	public static function parse_coupons(array $rows): array
	{
		$coupons = [];
		$seen = [];
		$error = null;

		foreach ($rows as $row) {
			// Empty rows are placeholders for unused slots in the editor.
			if ($row === null || $row === '') continue;
			if (!is_array($row) || !array_is_list($row)) {
				$error ??= 'row';
				continue;
			}
			if (!array_filter($row, static fn(mixed $cell): bool => !in_array($cell, [null, '', false], true))) continue;

			$code = self::normalize_coupon_code($row[0] ?? null);
			if ($code === null) {
				$error ??= 'row';
				continue;
			}

			if (!Dy_WAF::within_limit($row[0], Dy_Transaction_Params::COUPON_MAX_LENGTH)) {
				$error ??= 'length';
				continue;
			}

			// Reserve codes before checking validity, publication or expiration.
			if (isset($seen[$code])) {
				unset($coupons[$code]);
				$error = 'duplicate';
				continue;
			}
			$seen[$code] = true;

			$discount = $row[1] ?? null;
			if (!is_numeric($discount) || !is_finite((float) $discount) || $discount <= 0 || $discount > 100) {
				$error ??= 'row';
				continue;
			}

			$expiration = $row[2] ?? '';
			if (!is_string($expiration) || str_contains($expiration, "\0")
				|| ($expiration !== '' && !is_valid_date($expiration))) {
				$error ??= 'date';
				continue;
			}

			$publish = filter_var($row[3] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			$after = filter_var($row[6] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			if ($publish === null || $after === null) {
				$error ??= 'flags';
				continue;
			}

			$coupons[$code] = (object) [
				'code' => $code,
				'display_code' => $row[0],
				'discount' => (float) $discount,
				'expiration' => substr($expiration, 0, 10),
				'publish' => $publish,
				'min_duration' => is_numeric($row[4] ?? null) ? absint($row[4]) : 0,
				'max_duration' => is_numeric($row[5] ?? null) ? absint($row[5]) : 0,
				'bookings_after_expires' => $after,
			];
		}

		return ['coupons' => $coupons, 'error' => $error];
	}

	public static function get_package_coupons(): array
	{
		$key = 'package_coupons_' . get_dy_id();
		if (isset(self::$cache[$key])) return self::$cache[$key];

		$rows = self::get_package_hot_chart('package_coupons')['coupons'] ?? [];
		$coupons = is_array($rows) ? self::parse_coupons($rows)['coupons'] : [];

		// Check duplicates first. Only coupons that limit the rental end date need a departure.
		if ($coupons && self::get_package_type() === 'rental-per-hour' && !Dynamicpackages_Schedule::has_start_time()) {
			$coupons = array_filter($coupons, static fn(object $coupon): bool =>
				$coupon->expiration === '' || $coupon->bookings_after_expires);
		}

		return self::$cache[$key] = $coupons;
	}

	public static function get_active_coupon_params(): ?object
	{
		$code = self::normalize_coupon_code(dy_tx::request_value('coupon_code'));
		return $code === null ? null : (self::get_package_coupons()[$code] ?? null);
	}

	public static function total($regular = null)
	{
		if (!is_booking_page() && !Dynamicpackages_Submit::is_submission()) {
			return self::starting_at();
		}

		$pricing = Dynamicpackages_Pricing::current();
		return ($regular === null ? $pricing->booking_total_cents : $pricing->list_total_cents) / 100.0;
	}

	public static function round_amount(float $amount): float
	{
		// Drop floating-point noise (e.g. 10.754999999999999) before rounding half cents.
		return round(round($amount, 10), 2);
	}

	public static function subtotal($regular = null, $the_id = 0): float
	{
		$pricing = Dynamicpackages_Pricing::current();
		return ($regular === null ? $pricing->subtotal_cents : $pricing->list_subtotal_cents) / 100.0;
	}

	/**
	 * Returns the translated duration label for a given unit and value.
	 *
	 * Units:
	 * 0 = minute
	 * 1 = hour
	 * 2 = day
	 * 3 = night
	 * 4 = week
	 */
	public static function duration_label(int $unit, int|float $value): string
	{
		return match ($unit) {
			0 => _n('minute', 'minutes', $value, 'dynamicpackages'),
			1 => _n('hour', 'hours', $value, 'dynamicpackages'),
			2 => _n('day', 'days', $value, 'dynamicpackages'),
			3 => _n('night', 'nights', $value, 'dynamicpackages'),
			4 => _n('week', 'weeks', $value, 'dynamicpackages'),
			default => '',
		};
	}

	public static function show_duration($max = false)
	{
		$duration_label = '';
		$the_id = get_dy_id();
		$cache_key = 'dy_show_duration_'.$the_id.'_'.$max;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		$duration = (float) package_field('package_duration');
		$duration_label = (string) $duration;
		$duration_unit = (int) package_field('package_length_unit');
		$duration_max = (float) package_field('package_max_duration');
		
		$min_nights = self::get_min_nights();
		if ($min_nights !== null || !empty($duration))
		{
			if ($min_nights !== null)
			{
				$duration = $min_nights;
				$duration_label = (string) $duration;
			}
			else
			{
				if($duration_max > $duration)
				{
					$duration_label = (string) $duration;
					
					if($max === true)
					{
						$duration_label .= ' - '.$duration_max;
					}
				}			
			}
			
			
			$duration_label_max = $min_nights ?? max($duration, $duration_max);
			$duration_label .= ' '.self::duration_label($duration_unit, $duration_label_max);

		}
		
		//store output in $cache
		self::$cache[$cache_key] = $duration_label;

		return $duration_label;
	}


	public static function starting_at_archive($the_id = null)
	{	
		if(!$the_id)
		{
			$the_id = get_dy_id();
		}
		
		$name = 'dy_start_archive';
		$cache_key = $name.'_'.$the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}		

		$output = self::starting_at($the_id);
		
		if(in_the_loop() || is_singular('packages'))
		{
			$prices = [];
			$children = get_posts([
				'post_type'      => 'packages',
				'post_parent'    => $the_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]);

			foreach($children as $child_id)
			{
				$child_starting_at = (float) self::starting_at($child_id);

				if($child_starting_at > 0) {
					$prices[] = $child_starting_at;
				}
			}

			if(!empty($prices)) {
				$output = min($prices);
			}
		}
		
		//store output in $cache
		self::$cache[$cache_key] = $output;

		return $output;
	}

	public static function starting_at(int|null $the_id = null) : float|int {

		if ($the_id === null) {
			$the_id = get_dy_id();
		}

		if ($the_id <= 0) {
			return 0;
		}

		$output = 0;
		$cache_key = 'dy_starting_at_'. $the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if(!dy_validators::validate_the_id($the_id)) {
			return self::$cache[$cache_key] = 0;
		}

		$post = get_post($the_id);

		if(!$post instanceof WP_Post || $post->post_status === 'trash')
		{
			return self::$cache[$cache_key] = 0;
		}

		$is_child = $post->post_parent > 0;
	
		$prices = [];
		$max = (int) package_field('package_max_persons', $the_id);
		$min = (int) package_field('package_min_persons', $the_id);

		if($min <= 0 || $max <= 0 || $max < $min || $max > 500) {
			return self::$cache[$cache_key] = 0;
		}
		
		$price_chart = self::get_price_chart($the_id);
		$occupancy_chart = self::get_occupancy_chart($the_id);

		$occupancy_chart = (is_array($occupancy_chart)) 
			? (array_key_exists('occupancy_chart', $occupancy_chart)) 
			? $occupancy_chart['occupancy_chart'] 
			: null 
			: null; // can be null

		if(!is_array($price_chart) || count($price_chart) < $min)
		{
			return self::$cache[$cache_key] = 0;
		}

		//configuration vars
		$price_type = $is_child 
			? intval(package_field('package_fixed_price', $post->post_parent)) 
			: intval(package_field('package_fixed_price', $the_id));

		$duration = $is_child 
			? floatval(package_field('package_duration', $post->post_parent)) 
			: floatval(package_field('package_duration', $the_id));

		if($duration <= 0) {
			return self::$cache[$cache_key] = 0;
		}
			
		$duration_max = $is_child 
			? intval(package_field('package_max_duration', $post->post_parent))
			: intval(package_field('package_max_duration', $the_id));
			
		$package_type = $is_child 
			? self::get_package_type($post->post_parent) 
			: self::get_package_type($the_id);
				
		for($t = 0; $t < $max; $t++)
		{
			$pax_row_number = $t + 1;

			if($pax_row_number < $min || $pax_row_number > $max) continue;

			$base_price = 0;
			$occupancy_price = 0;
			
			if(is_array($price_chart))
			{
				if(isset($price_chart[$t][0]))
				{
					if(!empty($price_chart[$t][0]))
					{
						$base_price = (float) $price_chart[$t][0];
					}
				}
			}
			if(is_array($occupancy_chart))
			{
				if(isset($occupancy_chart[$t][0]))
				{
					if(!empty($occupancy_chart[$t][0]))
					{
						
						$occupancy_price = (float) $occupancy_chart[$t][0];
						
						if($duration_max === 0 && $package_type !== 'multi-day')
						{
							$occupancy_price = $occupancy_price * $duration;
						}
					}
				}
			}
			
			if($base_price > 0 && $occupancy_price > 0 && $duration > 1 && $package_type === 'multi-day')
			{
				$price = ($base_price + ($occupancy_price * $duration)) / $duration;
			}
			else
			{
				$price = $base_price + $occupancy_price;
			}

			if($price_type === 1)
			{
				$price = $price * $pax_row_number;
			}

			$prices[] = $price;	
	}
						
		if(is_array($prices))
		{
			if(count($prices) > 0)
			{
				$output = min($prices);
			}
		}

		return self::$cache[$cache_key] = $output;
	}


	public static function get_price_chart($the_id = null)
	{
		if($the_id === null)
		{
			$the_id = get_dy_id();
		}
		
		$output = [];
		$cache_key = 'price_chart_'.$the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}
		
		$price_chart = self::get_package_hot_chart('package_price_chart', $the_id);
	
		if (
			is_array($price_chart)
			&& array_key_exists('price_chart', $price_chart)
			&& is_array($price_chart['price_chart'])
		) {
			$output = $price_chart['price_chart'];
		}

		//store output in $cache
		self::$cache[$cache_key] = $output;

		return $output;
	}
	
	public static function get_occupancy_chart($the_id = '')
	{
		if($the_id === '')
		{
			$the_id = get_dy_id();
		}		
		
		$cache_key = 'occupancy_chart_'.$the_id;
		
		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		$chart = self::get_package_hot_chart('package_occupancy_chart', $the_id);
		
		//store output in $cache
		self::$cache[$cache_key] = $chart;

		return $chart;
	}

	/** Apply the editor's row count before skipping empty or invalid slots. */
	public static function get_season_chart(): array
	{
		$key = 'seasons_chart_' . get_dy_id();
		if (isset(self::$cache[$key])) return self::$cache[$key];

		// Legacy charts may have no saved count. An explicit zero disables every row.
		$count = package_field('package_num_seasons');
		if ($count !== '' && (int) $count <= 0) return self::$cache[$key] = [];

		$chart = self::get_package_hot_chart('package_seasons_chart');
		$rows = $chart['seasons_chart'] ?? null;
		if (!is_array($rows)) return self::$cache[$key] = [];
		if ($count !== '') $rows = array_slice($rows, 0, (int) $count);

		$chart['seasons_chart'] = [];
		foreach ($rows as $row) {
			if (!is_array($row) || !is_string($row[1] ?? null) || !is_string($row[2] ?? null)
				|| str_contains($row[1], "\0") || str_contains($row[2], "\0")
				|| !is_valid_date($row[1]) || !is_valid_date($row[2])) {
				continue;
			}

			$row[1] = substr($row[1], 0, 10);
			$row[2] = substr($row[2], 0, 10);
			if ($row[1] <= $row[2]) $chart['seasons_chart'][] = $row;
		}
		return self::$cache[$key] = $chart;
	}

	/** Season dates and the first and last occupied nights are inclusive. */
	private static function matching_seasons(string $first_night, string $last_night): Generator
	{
		foreach (self::get_season_chart()['seasons_chart'] ?? [] as $row) {
			if ($row[1] <= $last_night && $row[2] >= $first_night) yield $row;
		}
	}

	public static function get_date_range($from, $to, $add_extra = true)
	{
		$output = [];

		if(is_valid_date($from) && is_valid_date($to))
		{
			$from = new DateTime($from);
			$to = new DateTime($to);
			
			if($add_extra === true)
			{
				$to = $to->modify('+1 day');
			}

			$range = new DatePeriod($from, new DateInterval('P1D'), $to);

			foreach ($range as $key => $value)
			{
				$output[] = $value->format('Y-m-d');
			}
		}
		
		return $output;
	}

	public static function get_disabled_range(?int $the_id = null): array
	{
		$raw = get_post_meta($the_id ?: get_dy_id(), 'package_disabled_dates', true);
		$disabled = is_string($raw) ? json_decode(html_entity_decode($raw), true) : null;
		$disabled_dates = is_array($disabled) ? ($disabled['disabled_dates'] ?? null) : null;

		return is_array($disabled_dates) ? self::expand_disabled_dates($disabled_dates) : [];
	}

	/** Closure ranges are inclusive. A missing To date closes only the From date. */
	public static function expand_disabled_dates(array $rows): array
	{
		$next_dates = [];
		$one_day = new DateInterval('P1D');
		foreach ($rows as $row) {
			if (!is_array($row)) continue;
			$from = $row[0] ?? '';
			$to = $row[1] ?? '';
			if ($to === '') $to = $from;
			if (!is_string($from) || !is_string($to) || str_contains($from, "\0") || str_contains($to, "\0")
				|| !is_valid_date($from) || !is_valid_date($to)) {
				continue;
			}

			// Keep first-seen order. Each date points past the covered span so
			// later rows can skip overlaps without sorting the output.
			$day = new DateTimeImmutable(substr($from, 0, 10));
			$end = (new DateTimeImmutable(substr($to, 0, 10)))->add($one_day);
			while ($day < $end) {
				$key = $day->format('Y-m-d');
				$next = $next_dates[$key] ?? null;
				if ($next !== null && $next >= $end) break;
				$next_dates[$key] = $end;
				$day = $next ?? $day->add($one_day);
			}
		}
		return array_keys($next_dates);
	}

	/** Null outside booking requests or when the seasonal minimum cannot fit the package. */
	public static function get_min_nights(): ?int
	{
		if (!is_booking_page() && !Dynamicpackages_Submit::is_submission()) return null;

		$the_id = get_dy_id();
		$key = 'dy_get_min_nights_' . $the_id;
		if (array_key_exists($key, self::$cache)) return self::$cache[$key];

		$duration = max(1, absint(package_field('package_duration')));
		$type = self::get_package_type($the_id);
		if (!in_array($type, ['multi-day', 'rental-per-day', 'rental-per-hour'], true)) {
			return self::$cache[$key] = $duration;
		}

		// Only packages offering a longer duration can be extended.
		$maximum = max($duration, absint(package_field('package_max_duration')));
		$duration = min($maximum, max($duration, (int) dy_tx::request_value('additional_time')));
		if ($type !== 'multi-day' || empty(self::get_season_chart()['seasons_chart'])) {
			return self::$cache[$key] = $duration;
		}

		// Added dates can cross into a stricter season. Season minimums and the
		// package maximum are in billing units, including weeks.
		do {
			$previous = $duration;
			$days = self::stay_period($duration)['days'] ?? [];
			if (!$days) return self::$cache[$key] = null;
			foreach (self::matching_seasons($days[0], $days[array_key_last($days)]) as $season) {
				$duration = max($duration, (int) ($season[3] ?? 0));
			}
			if ($duration > $maximum) return self::$cache[$key] = null;
		} while ($duration > $previous);

		return self::$cache[$key] = $duration;
	}

	/** Calendar coverage is independent of the unit used for package rates. */
	public static function stay_length_in_days(int $duration): int
	{
		return (int) package_field('package_length_unit') === 4 ? 7 * $duration : $duration;
	}

	/** Occupied calendar dates for a duration in package units, excluding checkout. */
	public static function stay_period(int $duration): array
	{
		$start = dy_tx::request_value('start_date');
		if ($duration < 1 || !is_valid_short_date($start)) return [];

		$length = self::stay_length_in_days($duration);
		$key = 'stay_period_' . $start . '_' . $length;
		if (isset(self::$cache[$key])) return self::$cache[$key];

		$checkout = (new DateTimeImmutable($start))->modify("+$length days")->format('Y-m-d');
		$days = self::get_date_range($start, $checkout, false);
		if (count($days) !== $length) return self::$cache[$key] = [];

		return self::$cache[$key] = ['days' => $days, 'checkout_date' => $checkout];
	}

	public static function get_season($start_date)
	{
		if (!is_booking_page() && !Dynamicpackages_Submit::is_submission()) return null;

		// The last matching rate wins when seasons overlap.
		$season = 'price_chart';
		$night = substr(sanitize_text_field($start_date), 0, 10);
		foreach (self::matching_seasons($night, $night) as $row) {
			$season = $row[4] ?? null;
		}
		return $season;
	}
	
	public static function get_range_week_day_surcharges($days): array
	{
		if (!is_array($days) || !$days) return [];

		$key = 'weekday_surcharges_' . get_dy_id() . '_' . implode(',', $days);
		if (isset(self::$cache[$key])) return self::$cache[$key];

		$surcharges = self::get_week_day_surcharges();
		$output = [];
		foreach ($days as $day) {
			$output[] = $surcharges[(int) date('N', strtotime($day)) - 1];
		}
		return self::$cache[$key] = $output;
	}

	public static function get_price_occupancy($type = null): ?float
	{
		if (!request_has('start_date')) return null;

		$key = 'occupancy_rates_' . get_dy_id();
		$rates = self::$cache[$key] ??= self::occupancy_rates();
		return $rates[$type] ?? null;
	}

	/** A fixed itinerary can be sold solely at its base price. */
	private static function is_flat_price_stay(array $chart, array $days): bool
	{
		if (absint(package_field('package_max_duration')) > absint(package_field('package_duration'))) return false;

		// A seasonal rate is required only if that season covers an occupied night.
		if (self::matching_seasons($days[0], $days[array_key_last($days)])->valid()) return false;
		if (package_field('package_occupancy_chart') === '') return true;

		// The editor creates blank rows even when no nightly prices were entered.
		$rows = $chart['occupancy_chart'] ?? null;
		if (!is_array($rows) || !$rows) return false;
		foreach ($rows as $row) {
			if ($row !== ['', ''] && $row !== [null, null]) return false;
		}
		return true;
	}

	/** An empty result invalidates the whole stay, including any per-person base price. */
	private static function occupancy_rates(): array
	{
		$duration = self::get_min_nights();
		if ($duration === null) return [];

		$chart = self::get_package_hot_chart('package_occupancy_chart');
		if (!is_array($chart)) return [];

		$days = self::stay_period($duration)['days'] ?? [];
		if (!$days) return [];

		$totals = ['regular' => 0.0, 'discount' => 0.0];
		if (self::is_flat_price_stay($chart, $days)) return $totals;

		$surcharges = self::get_range_week_day_surcharges($days);
		$row = dy_tx::request_value('pax_regular') - 1;
		$columns = ['regular' => 0];
		if (dy_tx::request_value('pax_discount') > 0) $columns['discount'] = 1;

		foreach ($days as $index => $day) {
			$season = self::get_season($day);
			if ((!is_string($season) && !is_int($season)) || $season === '') return [];
			$key = $season === 'price_chart' ? 'occupancy_chart' : 'occupancy_chart' . $season;
			$rates = $chart[$key][$row] ?? null;
			if (!is_array($rates)) return [];

			$surcharge = (float) ($surcharges[$index] ?? 0);
			$factor = $surcharge > 0 ? ($surcharge + 100) / 100 : 1.0;
			foreach ($columns as $group => $column) {
				$rate = $rates[$column] ?? null;
				if (!is_numeric($rate) || !is_finite((float) $rate) || (float) $rate <= 0) return [];
				$totals[$group] += (float) $rate * $factor;
			}
		}

		// Each occupied date uses its own rate and surcharge. Prorate weekly rates
		// after summing so individual days never round to cents.
		$days_per_unit = self::stay_length_in_days(1);
		foreach ($totals as $group => $total) {
			$totals[$group] = $total / $days_per_unit;
		}
		return $totals;
	}

	public static function get_price_regular($regular = null, $type = null)
	{
		return self::guest_price('regular', $regular, $type === 'total');
	}

	public static function get_price_discount($regular = null, $type = null)
	{
		return self::guest_price('discount', $regular, $type === 'total');
	}

	private static function guest_price(string $group, mixed $regular, bool $total): float
	{
		if (!is_booking_page() && !Dynamicpackages_Submit::is_submission()) return 0.0;

		$quantity = (int) dy_tx::request_value('pax_' . $group);
		if (!$quantity) return 0.0;

		$chart = self::get_price_chart();
		$row = $chart[$quantity - 1] ?? [];
		$column = $group === 'regular' ? 0 : 1;
		$rate = is_array($row) ? (float) ($row[$column] ?? 0) : 0.0;
		$price = self::get_price_calc($rate, $regular, $group);
		return $total ? $price * $quantity : $price;
	}

	public static function get_price_calc($sum, $regular, $type)
	{
		$price = self::package_rate($sum, $type);
		if ($regular === null && dy_validators::validate_coupon()) {
			$price *= Dynamicpackages_Pricing::coupon_factor(self::get_active_coupon_params()->discount);
		}
		return $price;
	}

	// The coupon and list prices share the same occupancy, duration and surcharge calculation.
	private static function package_rate(float $sum, string $type): float
	{
		$cache_key = 'package_rate_' . $sum . '_' . $type . '_' . get_dy_id();
		if (isset(self::$cache[$cache_key])) return self::$cache[$cache_key];

		$package_type = self::get_package_type();
		if ($package_type === 'multi-day') {
			$occupancy = self::get_price_occupancy($type);
			return self::$cache[$cache_key] = $occupancy === null ? 0.0 : $sum + $occupancy;
		}

		$start = dy_tx::request_value('start_date');
		$days = [$start];
		if ($package_type === 'transport') {
			if (!is_valid_date($start)) return self::$cache[$cache_key] = $sum;
			$end = dy_tx::request_value('end_date');
			if (is_valid_date($end)) $days[] = $end;
		} elseif (in_array($package_type, ['rental-per-hour', 'rental-per-day'], true)) {
			$sum *= max(1, absint(self::get_min_nights()));
		}

		$total = 0.0;
		foreach (self::get_range_week_day_surcharges($days) as $surcharge) {
			$total += $sum + (max(0, $surcharge) / 100) * $sum;
		}
		if ($package_type === 'transport' && count($days) === 1) {
			$one_way = max(0, (float) package_field('package_one_way_surcharge'));
			$total += ($one_way / 100) * $total;
		}

		return self::$cache[$cache_key] = $total;
	}

	public static function get_deposit()
	{
		$cache_key = 'dy_get_deposit';

		if(array_key_exists($cache_key, self::$cache))
		{
			return self::$cache[$cache_key];
		}
	
		if(absint(package_field('package_payment' )) === 0) {
			return self::$cache[$cache_key] = 0;
		}
		
		$deposit = floatval(package_field('package_deposit'));

		return self::$cache[$cache_key] = ($deposit > 0 && $deposit <= 100) ? $deposit : 25;
	}

	public static function payment_type(): string
	{
		if (is_booking_page() || Dynamicpackages_Submit::is_submission()) {
			return Dynamicpackages_Pricing::current()->payment_type;
		}

		return $GLOBALS['dy_payment_type'] ?? (package_field('package_payment') == 1
			&& package_field('package_deposit') > 0 ? 'deposit' : 'full');
	}

	public static function get_week_days_list($the_id, bool $stored = false): array {
		$output = [];

		foreach (dy_get_week_days_abbr() as $index => $day) {
			$key = 'package_day_' . $day;
			$value = $stored ? get_post_meta($the_id, $key, true) : package_field($key, $the_id);
			if ((int) $value === 1) {
				$output[] = $index + 1;
			}
		}

		return $output;
	}
		
	public static function start_hour(): string
	{
		return self::resolve_hour('start_hour');
	}


	public static function end_hour(): string
	{
		return self::resolve_hour('end_hour');
	}


	private static function resolve_hour(string $type): string
	{
		if(!in_array($type, ['start_hour', 'end_hour'], true)) {
			return '';
		}

		if ($type === 'end_hour' && Dynamicpackages_Schedule::uses_options()
			&& (string) dy_tx::request_value('end_date') === '') {
			return '';
		}

		$request_hour = (string) dy_tx::request_value($type);
		return Dynamicpackages_Schedule::resolve($type, $request_hour) ?? '';
	}

	public static function webhook(string $url, mixed $payload = ''): bool
	{
		try {
			$url = get_option($url);

			if (!is_string($url)) {
				return false;
			}

			$url = str_replace('&#038;', '&', $url);

			if (filter_var($url, FILTER_VALIDATE_URL) === false) {
				return false;
			}

			if (is_array($payload) || is_object($payload)) {
				$payload = wp_json_encode($payload);

				if ($payload === false) {
					throw new \RuntimeException('Failed to encode payload: ' . json_last_error_msg());
				}
			}

			$ch = curl_init();

			if ($ch === false) {
				throw new \RuntimeException('Failed to initialize cURL handle.');
			}

			curl_setopt_array($ch, [
				CURLOPT_URL => $url,
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $payload,
				CURLOPT_HTTPHEADER => [
					'Content-Type: application/json',
					'Content-Length: ' . strlen($payload),
				],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 20,
			]);

			$result = curl_exec($ch);

			if ($result === false) {
				throw new \RuntimeException('cURL error (' . curl_errno($ch) . '): ' . curl_error($ch));
			}

			$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

			if ($http_code !== 200) {
				write_log(
					[
						'message'            => 'HTTP request returned an unexpected status.',
						'http_status'        => $http_code,
						'response_excerpt'   => substr($result, 0, 4096),
						'response_truncated' => strlen($result) > 4096,
					],
					false,
					false,
					'ERROR'
				);

				return false;
			}

			return true;
		} catch (\Throwable $e) {
			write_log(
				[
					'message'   => 'HTTP request failed.',
					'exception' => $e::class,
					'error'     => $e->getMessage(),
					'file'      => $e->getFile(),
					'line'      => $e->getLine(),
				],
				false,
				false,
				'ERROR'
			);

			return false;
		}
	}
	
	public static function get_add_ons_total(): float
	{
		return Dynamicpackages_Pricing::current()->add_ons_cents / 100.0;
	}

	public static function payment_amount(float $service_fee = 0.0): float
	{
		return Dynamicpackages_Pricing::current()->payment_amount($service_fee);
	}

	public static function outstanding_amount(): float
	{
		return Dynamicpackages_Pricing::current()->outstanding_cents / 100.0;
	}

	public static function format_date($date) : string {
		return date_i18n(get_option('date_format'), $date);
	}

	public static function get_week_day_surcharges() : array {
		$days = dy_get_week_days_abbr();
		
		return array_map(function($day){
			return (int) package_field('package_week_day_surcharge_' . $day);
		}, $days);
	}

	public static function get_tax_list(
			string $term_name = '', 
			string $label = '', 
			bool $is_link = true, 
			string $icon_class = ''
		) : string {

		
		$icon_class_str = empty($icon_class) ? 0 : 1;
		$suffix_hash = md5($term_name.'_'.md5($label).'_'.$is_link.'_'.$icon_class_str);
		$cache_key = 'dy_get_tax_list_'.$suffix_hash;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		if(in_the_loop())
		{
			global $post;

			$parent_terms = [];
			$current_terms = get_the_terms($post->ID, $term_name);
			$current_terms = (is_array($current_terms)) ? $current_terms : [];

			if($post->post_parent > 0)
			{
				$parent_terms = get_the_terms($post->post_parent, $term_name, ['depth' => 0]);
				$parent_terms = (is_array($parent_terms)) ? $parent_terms : [];
			}
			
			$terms = array_unique([...$current_terms, ...$parent_terms], SORT_REGULAR);
		}
		else
		{
			$terms = get_terms(array('taxonomy' => $term_name));
		}


		$output = '';
		$terms_array = [];

		if ( ! empty( $terms ) && ! is_wp_error( $terms ) )
		{
			foreach ( $terms as $t )
			{
				$url = get_term_link($t);

				if (is_wp_error($url)) {
					continue;
				}
				
				$title_modifier = get_term_meta($t->term_id, 'tax_title_modifier', true);

				$title = (strlen($title_modifier) > strlen($t->name)) ? $title_modifier : $t->name;

				$item = ($is_link) 
					? '<a href="'.esc_url($url).'" title="'.esc_attr($title).'" >'.esc_html($t->name).'</a>' 
					: esc_html($t->name);
				
				$terms_array[] = $item;
			}
		}
		
		
		if (!empty($terms_array)) {
			if ($label) {
				$output .= sprintf('<p class="strong">%s</p>', esc_html($label));
			}

			$icon = $icon_class ? sprintf('<span class="%s"></span>', esc_attr($icon_class)) : '';

			$output .= sprintf(
				'<ul id="%1$s_list" class="dy-list-%1$s bottom-20 dy-list"><li>%2$s %3$s</li></ul>',
				esc_attr($term_name),
				$icon,
				implode(sprintf('</li><li>%s ', $icon), $terms_array)
			);
		}
	
		
		//store output in $cache
		self::$cache[$cache_key] = $output;

		return $output;
	}

	public static function get_option_hot_chart($key_name) {


		$cache_key = 'dy_get_option_hot_chart' . $key_name;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		// Retrieve and decode the JSON data
		$raw_data = get_option($key_name);

		// Check if $raw_data is empty or not a string
		if (empty($raw_data) || !is_string($raw_data)) {
			return [];
		}

		$decoded = html_entity_decode($raw_data);

		if(!is_safe_json($decoded)) {

			write_log("Invalid json string in $cache_key.");
			return [];
		}

		// Decode the JSON data
		$output = json_decode($decoded, true);

		return self::$cache[$cache_key] = $output;
	}


	public static function get_package_hot_chart($key_name, $the_id = null) {

		if(!$the_id)
		{
			$the_id = get_dy_id();
		}

		$cache_key = 'dy_get_package_hot_chart' . $key_name . '_' . $the_id;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}

		// Retrieve and decode the JSON data
		$raw_data = (empty($the_id)) ? package_field($key_name) : package_field($key_name, $the_id);

		// Check if $raw_data is empty or not a string
		if (empty($raw_data) || !is_string($raw_data)) {
			return [];
		}

		// Decode the JSON data
		$output = json_decode(html_entity_decode($raw_data), true);

		// Validate the JSON decoding
		if (json_last_error() !== JSON_ERROR_NONE) {
			return [];
		}

		//store output in $cache
		self::$cache[$cache_key] = $output;

		return $output;
	}

	public static function enabled_days($force_long = false)
	{

		$the_id = get_dy_id();
		$cache_key = 'dy_enabled_days_' . $the_id . '_' . (int) $force_long;

		if (array_key_exists($cache_key, self::$cache)) {
			return self::$cache[$cache_key];
		}		

		$output = '';
		$days = dy_get_week_days_abbr();
		$labels = ($force_long === true) ? dy_get_week_day_names_long() : dy_get_week_day_names_short();
		$enabled_days = [];
		
		for($x = 0; $x < count($days); $x++)
		{
			$day = 'package_day_'.$days[$x];
			
			if(package_field($day) != 1)
			{
				$enabled_days[] = $labels[$x];
			}
		}
		
		if(count($enabled_days) == 7)
		{
			$output = __('Everyday', 'dynamicpackages');
		}
		else {
			$output = implode(', ', $enabled_days);
		}

		//store output in $cache
		self::$cache[$cache_key] = $output;

		
		return $output;
	}

	public static function resolve_package_date_id(int $the_id, array &$fallback_sources = []): int
	{
		if (isset($fallback_sources[$the_id])) return $fallback_sources[$the_id];

		if (!function_exists('pll_get_post') || !function_exists('pll_default_language')) {
			return $the_id;
		}

		$default_id = pll_get_post($the_id, pll_default_language('slug'));
		if ($default_id) {
			return (int) $default_id;
		}

		// Share the fallback across batches of this refresh only. A later save
		// or refresh must resolve the current translation group again.
		$ids = self::package_translation_ids($the_id);
		$source = min($ids);
		foreach ($ids as $id) {
			$fallback_sources[$id] = $source;
		}
		return $source;
	}

	public static function package_translation_ids(int $the_id): array
	{
		if (!function_exists('pll_get_post_translations')) {
			return [$the_id];
		}

		$ids = [$the_id => true];
		foreach (pll_get_post_translations($the_id) as $translation_id) {
			$translation_id = (int) $translation_id;
			if ($translation_id <= 0 || isset($ids[$translation_id])) {
				continue;
			}

			if (get_post_type($translation_id) === 'packages') {
				$ids[$translation_id] = true;
			}
		}

		return array_keys($ids);
	}

	public static function update_package_date_in_db(int $the_id, bool $resolve_language = true): string
	{
		if ($the_id <= 0) {
			return '';
		}

		if ($resolve_language) {
			$the_id = self::resolve_package_date_id($the_id);
		}

		// Read saved availability independently of the current request and its cached fields.
		$window_id = wp_get_post_parent_id($the_id) ?: $the_id;
		$from = max(0, (int) get_post_meta($window_id, 'package_booking_from', true));
		$to = (int) get_post_meta($window_id, 'package_booking_to', true);
		$to = $to > 0 ? $to : $from + 365;

		$disabled_dates = array_fill_keys(self::get_disabled_range($the_id), true);
		$disabled_days = array_fill_keys(self::get_week_days_list($the_id, true), true);
		$today = new DateTimeImmutable('today');
		$output = '';

		for ($offset = $from; $offset <= $to; $offset++) {
			$day = $today->modify("+{$offset} days");
			$date = $day->format('Y-m-d');
			if (isset($disabled_dates[$date]) || isset($disabled_days[(int) $day->format('N')])) {
				continue;
			}

			$output = $date;
			break;
		}

		self::sync_package_date($the_id, $output);
		return $output;
	}

	private static function sync_package_date(int $source_id, string $date): void
	{
		// Archive filters read each post's own date, even when Polylang meta sync is off.
		foreach (self::package_translation_ids($source_id) as $post_id) {
			try {
				if ($date !== '') {
					update_post_meta($post_id, 'package_date', $date);
				} else {
					delete_post_meta($post_id, 'package_date');
				}
			} catch (Throwable $error) {
				write_log(
					[
						'message'    => 'Package date metadata update failed.',
						'source_id'  => $source_id,
						'package_id' => $post_id,
						'exception'  => get_class($error),
						'error'      => $error->getMessage(),
					],
					false,
					false,
					'ERROR'
				);
			}
		}
	}

	public static function all_dy_request_types(): array
	{
		$request_types = apply_filters(
			'all_dy_request_types',
			['contact']
		);

		if (!is_array($request_types)) {
			return ['contact'];
		}

		$request_types = array_filter(
			$request_types,
			static fn(mixed $request_type): bool =>
				is_string($request_type) && $request_type !== ''
		);

		$request_types = array_map(
			'sanitize_key',
			$request_types
		);

		return array_values(array_unique($request_types));
	}

}
