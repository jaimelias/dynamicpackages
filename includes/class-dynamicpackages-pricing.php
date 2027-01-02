<?php

if (!defined('WPINC')) exit;

/** One server-calculated quote per package and request. Only settled amounts use cents. */
final class Dynamicpackages_Pricing
{
	private static array $cache = [];
	private array $gateway_amounts = [];

	public readonly string $currency;
	public readonly array $regular;
	public readonly array $discount;
	public readonly int $free_quantity;
	public readonly int $guest_count;
	public readonly string $coupon_code;
	public readonly float $coupon_percent;
	public readonly int $discount_cents;
	public readonly int $list_subtotal_cents;
	public readonly int $subtotal_cents;
	public readonly array $add_ons;
	public readonly array $selected_add_ons;
	public readonly int $add_ons_cents;
	public readonly string $payment_type;
	public readonly float $deposit_percent;
	public readonly int $package_due_cents;
	public readonly int $list_total_cents;
	public readonly int $booking_total_cents;
	public readonly int $due_now_cents;
	public readonly int $outstanding_cents;

	public static function current(): self
	{
		return self::$cache[get_dy_id()] ??= new self();
	}

	private function __construct()
	{
		$this->currency = currency_name();
		$coupon = dy_validators::validate_coupon() ? dy_utilities::get_active_coupon_params() : null;
		$this->coupon_code = $coupon->code ?? '';
		$this->coupon_percent = (float) ($coupon->discount ?? 0);

		$adults = (int) dy_tx::request_value('pax_regular');
		$children = (int) dy_tx::request_value('pax_discount');
		$this->free_quantity = (int) dy_tx::request_value('pax_free');
		$this->guest_count = dy_utilities::pax_num();

		// Apply the coupon to raw unit rates before multiplying by each group's size.
		$list_regular = dy_utilities::get_price_regular('regular');
		$list_discount = $children ? dy_utilities::get_price_discount('regular') : 0.0;
		$factor = self::coupon_factor($this->coupon_percent);
		$regular = $list_regular * $factor;
		$discount = $list_discount * $factor;
		$regular_total = $regular * $adults;
		$discount_total = $discount * $children;
		$this->regular = self::line($adults, $regular, $regular_total);
		$this->discount = self::line($children, $discount, $discount_total);

		// Displayed unit and line prices may lose fractions of a cent. Settle the group separately.
		$this->subtotal_cents = $children
			? self::group_cents($regular_total, $discount_total, $children)
			: $this->regular['subtotal_cents'];
		$this->list_subtotal_cents = $coupon ? self::group_cents(
			$list_regular * $adults,
			$list_discount * $children,
			$children
		) : $this->subtotal_cents;
		$this->discount_cents = $this->list_subtotal_cents - $this->subtotal_cents;

		// GET supplies the available options. On POST only the submitted IDs select server rates.
		$selected = (string) Dynamicpackages_Params::get('checkout_details', 'add_ons');
		$load_add_ons = is_booking_page() || ($selected !== '' && apply_filters('dy_has_add_ons', false));
		$this->add_ons = $load_add_ons ? array_values((array) apply_filters('dy_get_add_ons', [])) : [];
		$ids = $selected === '' ? [] : array_flip(array_map('absint', explode(',', $selected)));
		$items = [];
		$sum = 0.0;
		foreach ($this->add_ons as $item) {
			if (!isset($ids[absint($item['id'] ?? 0)])) continue;
			$items[] = $item;
			$sum += $this->guest_count * (float) ($item['price'] ?? 0);
		}
		$this->selected_add_ons = $items;
		$this->add_ons_cents = $items ? self::add_on_cents($sum) : 0;
		$this->booking_total_cents = is_booking_page() || Dynamicpackages_Submit::is_submission()
			? $this->subtotal_cents + $this->add_ons_cents
			: self::cents(dy_utilities::starting_at());
		$this->list_total_cents = $this->booking_total_cents + $this->discount_cents;

		$deposit = $this->booking_total_cents > 0 && dy_validators::deposit_enabled();
		$this->deposit_percent = $deposit ? dy_utilities::get_deposit() : 0.0;
		$this->payment_type = $deposit ? ($GLOBALS['dy_payment_type'] ?? 'deposit') : 'full';
		$this->package_due_cents = $deposit && $this->deposit_percent < 100
			? self::percentage_cents($this->subtotal_cents, $this->deposit_percent) : $this->subtotal_cents;
		$this->due_now_cents = $this->package_due_cents + $this->add_ons_cents;
		$this->outstanding_cents = $this->booking_total_cents - $this->due_now_cents;
	}

	private static function cents(float $amount): int
	{
		// Settle in dollars first. Scaling before rounding changes some large half-cent ties.
		return (int) round(dy_utilities::round_amount($amount) * 100);
	}

	private static function add_on_cents(float $amount): int
	{
		// Match checkoutCents. Normalize the sum to ten decimal places before
		// settling it in cents. Fifteen significant digits remove binary noise.
		$scaled = round((float) sprintf('%.15H', $amount * 1e10));
		return (int) round($scaled / 1e8);
	}

	private static function line(int $quantity, float $unit, float $total): array
	{
		$unit_cents = $quantity ? self::cents($unit) : 0;
		return [
			'quantity' => $quantity,
			'unit_cents' => $unit_cents,
			'subtotal_cents' => $quantity > 1 ? self::cents($total) : $unit_cents,
		];
	}

	private static function group_cents(float $regular, float $discount, int $children): int
	{
		// A missing rate for requested discounted guests invalidates the entire package price.
		return $children && $discount <= 0 ? 0 : self::cents($regular + $discount);
	}

	public static function coupon_factor(float $percent): float
	{
		return (100 - $percent) / 100;
	}

	public function is_bookable(): bool
	{
		$min = (int) package_field('package_min_persons');
		return $this->subtotal_cents > 0 && $this->regular['quantity'] > 0 && $this->regular['subtotal_cents'] > 0
			&& $min > 0 && $this->guest_count >= $min && $this->guest_count <= (int) package_field('package_max_persons');
	}

	/** Configured minimum, before the guest's selection or seasonal adjustments. */
	public static function minimum_duration(?int $id = null): int
	{
		return max(1, absint(package_field('package_duration', $id)));
	}

	/** Keep the guest's original selection separate from the stay being quoted. */
	public static function stay_details(): array
	{
		if (dy_utilities::get_package_type() !== 'multi-day') return [];

		$duration = dy_utilities::get_min_nights();
		if ($duration === null) return [];

		$period = dy_utilities::stay_period($duration);
		if (!$period) return [];
		return [
			'resolved_duration' => $duration,
			'checkout_date' => $period['checkout_date'],
		];
	}

	/** A new seasonal minimum can change the stay without changing its total. */
	public static function matches_stay(): bool
	{
		$stay = self::stay_details();
		if (!$stay) return !post_has('resolved_duration') && !post_has('checkout_date');

		return Dynamicpackages_Params::get('checkout_details', 'resolved_duration') === (string) $stay['resolved_duration']
			&& Dynamicpackages_Params::get('checkout_details', 'checkout_date') === $stay['checkout_date'];
	}

	/** Only compare the displayed quote. All amounts used for payment come from this object. */
	public function matches_checkout(): bool
	{
		$amount = Dynamicpackages_Params::get('checkout_details', 'amount');
		$due = Dynamicpackages_Params::get('checkout_details', 'total');
		return self::matches_stay()
			&& is_numeric($amount) && (float) $amount === $this->booking_total_cents / 100.0
			&& is_numeric($due) && (float) $due === $this->payment_amount()
			&& Dynamicpackages_Params::get('checkout_details', 'currency_name') === $this->currency
			&& Dynamicpackages_Params::get('checkout_details', 'payment_type') === $this->payment_type;
	}

	/** Apply a decimal percentage to settled cents, including exact half-cent ties. */
	private static function percentage_cents(int $cents, float $percent): int
	{
		$parts = explode('e', strtolower((string) $percent));
		$decimals = strlen(explode('.', $parts[0])[1] ?? '') - (int) ($parts[1] ?? 0);
		$scale = 10 ** $decimals;
		return (int) round($cents * round($percent * $scale) / (100 * $scale));
	}

	/** Gateway fees apply only to the amount requested by that gateway. */
	public function payment_amount(float $service_fee = 0.0): float
	{
		if ($service_fee <= 0) return $this->due_now_cents / 100.0;

		return $this->gateway_amounts[(string) $service_fee] ??= self::with_fee($this->due_now_cents, $service_fee);
	}

	private static function with_fee(int $cents, float $percent): float
	{
		return ($cents + self::percentage_cents($cents, $percent)) / 100.0;
	}

	/** Express the gateway's final limits in base amounts so JS never has to calculate a fee. */
	public static function base_limits(float $min, float $max, float $fee): array
	{
		if ($fee <= 0) return [$min, $max];

		$factor = 1 + $fee / 100;
		$low = (int) round($min * 100 / $factor);
		$high = (int) round($max * 100 / $factor);
		// Check the nearest cent with the same rounding used to build the payment link.
		if (self::with_fee($low, $fee) < $min) $low++;
		if (self::with_fee($high, $fee) > $max) $high--;

		return [$low / 100, $high / 100];
	}

	/** Preserve the existing fields and dollar amounts for transactions and notifications. */
	public function payment_details(): array
	{
		return [
			'amount' => $this->booking_total_cents / 100.0,
			'regular_amount' => $this->list_total_cents / 100.0,
			'coupon_code' => $this->coupon_code,
			'coupon_discount' => $this->coupon_percent,
			'coupon_discount_amount' => $this->discount_cents / 100.0,
			'total' => $this->payment_amount(),
			'outstanding' => $this->outstanding_cents / 100.0,
			'payment_type' => $this->payment_type,
			'deposit' => $this->deposit_percent,
		];
	}
}
