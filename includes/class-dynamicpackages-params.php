<?php

if (!defined('WPINC')) exit;

final class Dynamicpackages_Params extends Dy_Params
{
    public static function scope(string $category): string
    {
        // dy_tx and the form must use the same scoped overrides.
        return in_array($category, ['booking_details', 'contact_details', 'transaction_details'], true)
            ? Dy_Transaction_Params::scope($category)
            : 'dynamicpackages.' . $category;
    }

    protected static function definitions(): array
    {
        $params = Dy_Transaction_Params::definitions();
        $booking = &$params['booking_details'];
        $booking['pax_regular']['form']['validate'] = static fn(): bool =>
            secure_server('REQUEST_METHOD') === 'GET'
                ? dy_validators::validate_pax_regular(get_dy_id())
                : dy_utilities::pax_num() > 0;
        foreach (['pax_discount', 'pax_free', 'additional_time'] as $key) {
            $booking[$key]['form']['validate'] = static fn(int $value): bool => $value >= 0;
        }
        $booking['start_date']['form']['validate'] = static fn(): bool =>
            dy_validators::validate_start_date(secure_server('REQUEST_METHOD') === 'GET' ? get_dy_id() : get_queried_object_id());
        $booking['start_hour']['form']['validate'] = static fn(string $hour): bool =>
            Dynamicpackages_Schedule::resolve('start_hour', $hour) !== null;
        $booking['end_date']['form']['validate'] = static fn(string $date): bool =>
            $date === '' || dy_utilities::end_date() !== false;
        $booking['end_hour']['form']['validate'] = static fn(string $hour, array $values): bool =>
            $values['end_date'] === '' || Dynamicpackages_Schedule::resolve('end_hour', $hour) !== null;
        foreach (['transport_type', 'route'] as $key) {
            $booking[$key]['form']['validate'] = static fn(string $value): bool => in_array($value, ['', '0', '1'], true);
        }
        foreach ($booking as $key => $field) {
            $booking[$key]['form']['error'] = static fn(): string => secure_server('REQUEST_METHOD') === 'GET'
                ? sprintf(__('Invalid request parameter: %s.', 'dynamicpackages'), $key)
                : sprintf(__('Invalid %s.', 'dynamicpackages'), $key === 'pax_regular' ? 'pax_num' : $key);
        }

        $contact = &$params['contact_details'];
        $contact['inquiry']['form']['validate'] = static fn(string $value): bool =>
            $value === '' || (!empty($value) && !dy_validators::is_spam($value));
        foreach ([
            'first_name' => static fn(): string => __('First name is empty.', 'dynamicpackages'),
            'lastname' => static fn(): string => __('Lastname is empty.', 'dynamicpackages'),
            'phone' => static fn(): string => __('Phone is empty.', 'dynamicpackages'),
            'country_calling_code' => static fn(): string => __('Country Calling Code is empty.', 'dynamicpackages'),
            'email' => static fn(): string => __('Invalid email.', 'dynamicpackages'),
            'repeat_email' => static fn(): string => __('Invalid repeated email.', 'dynamicpackages'),
            'inquiry' => static fn(): string => __('Inquiry is empty.', 'dynamicpackages'),
        ] as $key => $error) {
            $contact[$key]['form']['error'] = $error;
        }

        return $params + [
            'transaction_details' => Dy_Transaction_Params::identity_fields() + [
                'tx_id' => self::field(36),
                'dy_nonce' => self::field(12),
            ],
            'payment_link' => [
                'dy_force' => self::field(12, source: 'METHOD'),
                'dy_expires' => self::integer(10, 'METHOD'),
                'dy_signature' => self::field(64, source: 'METHOD'),
                'enable_payment' => self::field(5, source: 'REQUEST'),
            ],
            'checkout_details' => [
                'add_ons' => self::field(2048),
                'duration' => self::field(128, validate: static fn(string $label): bool => !empty($label),
                    error: static fn(): string => __('Invalid duration.', 'dynamicpackages')),
                'resolved_duration' => self::field(6),
                'checkout_date' => self::field(10),
                'amount' => self::field(32),
                'total' => self::field(32),
                'currency_name' => self::field(16),
                'payment_type' => self::field(64),
                'title' => self::field(255),
            ],
            'preferences' => ['add_ons' => self::field(2048, default: null, source: 'REQUEST')],
            'notification_details' => [
                'post_id' => self::field(20), 'description' => self::field(20000),
                'pax_num' => self::field(6), 'package_code' => self::field(128),
                'package_type' => self::field(128), 'package_not_included' => self::field(20000),
                'package_included' => self::field(20000), 'url' => self::field(2048),
                'currency_symbol' => self::field(32),
            ],
            'search_filters' => [
                'keywords' => self::field(128, source: 'GET'),
                'category' => self::field(200, source: 'GET'),
                'location' => self::field(200, source: 'GET'),
                'sort' => self::field(16, 'sanitize_key', source: 'GET'),
            ],
            'review_details' => [
                'dy_rating' => self::integer(1),
                'dy_alias' => self::field(80),
                'dy_review_nonce' => self::field(12),
            ],
            'add_on_details' => [
                'tax_add_ons' => self::field(65536, validate: self::valid_add_on_prices(...),
                    error: static fn(): string => __('Invalid add-on price table.', 'dynamicpackages')),
                'tax_add_ons_max' => self::field(10, 'absint', 1, validate: static fn(int $v): bool => $v >= 1 && $v <= 500),
                'tax_add_ons_type' => self::integer(10, validate: static fn(int $v): bool => $v >= 0 && $v <= 3),
            ],
            'admin_details' => [
                'package_nonce' => self::field(12),
                'tax_title_modifier' => self::field(255),
                'dy_schedule_invalid' => self::field(1, source: 'GET'),
                'dy_coupon_error' => self::field(32, source: 'GET'),
            ],
        ];
    }

    /** register_fields installs each gateway's defaults through Dy_WAF::add in its own scope. */
    public static function register_gateway(string $id, array $matrix): void
    {
        foreach ($matrix as $group => $fields) {
            self::register_fields("gateway.$id.$group", $fields);
        }
    }

    public static function zero_fee(): array
    {
        return self::field(32, default: '0',
            validate: static fn(string $v): bool => is_numeric($v) && (float) $v === 0.0,
            error: static fn(): string => __('Invalid gateway fee.', 'dynamicpackages'));
    }

    /** WordPress passes unslashed option values to these callbacks, including during internal updates. */
    public static function gateway_settings(string $id): void
    {
        $group = $id . '_settings';
        $category = "gateway.$id.settings";
        $scope = self::scope($category);
        foreach (self::fields($category) as $key => $field) {
            $sanitize = $field['sanitize'];
            register_setting($group, $key, static function (mixed $value) use ($group, $scope, $key, $sanitize): mixed {
                if (secure_post('option_page') === $group && secure_post('action') === 'update') {
                    $value = Dy_WAF::filter($scope, $key, $value ?? '');
                }
                return $sanitize($value ?? '');
            });
        }
    }

    /** The gateway owns the HTTP status and authentication checks on its REST endpoints. */
    public static function gateway_rest(string $category, array $input): ?array
    {
        $values = [];
        foreach (self::fields($category) as $key => $field) {
            if (!is_string($input[$key] ?? null)) return null;
            $value = $field['getter']($input[$key]);
            if ($value === null || !$field['form']['validate']($value)) return null;
            $values[$key] = $value;
        }
        return $values;
    }

    private static function valid_add_on_prices(string $value): bool
    {
        if ($value === '') return true;
        $table = json_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $rows = $table->tax_add_ons_c ?? null;
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 500) return false;
        foreach ($rows as $row) {
            if (!is_array($row) || array_keys($row) !== [0]) return false;
            $price = $row[0];
            if ($price === '' || $price === null) continue;
            if (!is_numeric($price) || !is_finite((float) $price) || $price < 0) return false;
        }
        return true;
    }

    public static function calendar_args(): array
    {
        return [
            'dy_id' => self::rest_field('transaction_details', 'dy_id', static fn(mixed $value): bool => dy_validators::validate_the_id($value)),
            'dy_nonce' => self::rest_field('transaction_details', 'dy_nonce', static fn(mixed $value): bool =>
                is_string($value) && wp_verify_nonce($value, 'dy_nonce')),
        ];
    }

    public static function term(int $term_id): string
    {
        $key = 'terms_conditions_' . $term_id;
        self::register();
        self::register_fields('terms', [$key => self::field(5)]);
        return self::get('terms', $key);
    }

    public static function add_ons_cookie(int $id): string
    {
        $key = 'dy_add_ons_' . $id;
        self::register();
        self::register_fields('cookies', [$key => self::field(2048, source: 'COOKIE')]);
        return self::get('cookies', $key);
    }

    /** Only the metadata save handler supplies names and sanitizers from its field lists. */
    public static function metadata(string $key, string $sanitize, mixed $default): mixed
    {
        $max = match ($sanitize) {
            'absint', 'intval', 'floatval' => 32,
            'esc_url' => 2048,
            'sanitize_key' => 128,
            'sanitize_textarea_field' => 65536,
            default => in_array($key, ['package_coupons', 'package_disabled_dates', 'package_enabled_dates',
                'package_seasons_chart', 'package_price_chart', 'package_occupancy_chart'], true) ? 1048576 : 4096,
        };
        self::register();
        self::register_fields('admin_details', [$key => self::field($max, $sanitize, null)]);
        return self::get('admin_details', $key) ?? $default;
    }
}

