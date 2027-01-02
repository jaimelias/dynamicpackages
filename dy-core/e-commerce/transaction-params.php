<?php

if (!defined('WPINC')) exit;

final class Dy_Transaction_Params extends Dy_Params
{
    public const COUPON_MAX_LENGTH = 255;

    // The signed checkout depends on the order of these fields and their scalar types.
    public static function definitions(): array
    {
        static $definitions;
        if (isset($definitions)) return $definitions;

        $count = self::field(4, 'absint', 0, 'METHOD', storage: 'absint');
        $text = static fn(int $limit): array => self::field($limit, source: 'METHOD', storage: 'sanitize_text_field');
        return $definitions = [
            'booking_details' => [
                'pax_regular' => $count,
                'pax_discount' => $count,
                'pax_free' => $count,
                'transport_type' => $text(1),
                'route' => $text(1),
                'start_date' => $text(10),
                'start_hour' => $text(10),
                'end_date' => $text(10),
                'end_hour' => $text(10),
                'additional_time' => self::field(6, 'absint', 0, 'METHOD', storage: 'absint'),
                'coupon_code' => $text(self::COUPON_MAX_LENGTH),
                'force_availability' => self::field(5, 'Dy_Params::boolean', false, 'METHOD', storage: 'Dy_Params::boolean'),
            ],
            'contact_details' => self::contact_fields('METHOD') + [
                'inquiry' => self::field(4000, 'sanitize_textarea_field', source: 'METHOD', storage: 'sanitize_textarea_field'),
            ],
        ];
    }

    public static function contact_fields(string $source): array
    {
        $persistent = $source === 'METHOD';
        $required = static fn(string $value): bool => !empty($value);
        $text = static fn(int $limit): array => self::field($limit, source: $source, validate: $required, storage: $persistent ? 'sanitize_text_field' : null);
        $email = self::field(254, 'sanitize_email', source: $source,
            validate: static fn(string $value): bool => (bool) is_email($value), storage: $persistent ? 'dy_sanitize_email' : null);
        return [
            'first_name' => $text(100),
            'lastname' => $text(100),
            'phone' => $text(32),
            'country_calling_code' => $text(6),
            'email' => $email,
            'repeat_email' => $email,
        ];
    }

    public static function identity_fields(): array
    {
        return [
            'dy_id' => self::integer(20, validate: static fn(int $id): bool => $id > 0),
            'dy_request' => self::field(64, 'sanitize_key'),
            'cf-turnstile-response' => self::field(2048),
        ];
    }

    public static function rest_args(): array
    {
        self::register_fields('transaction_details', self::identity_fields() + ['action' => self::field(64)]);
        $text = static fn(mixed $v): bool => is_string($v);
        return [
            'dy_id' => self::rest_field('transaction_details', 'dy_id', static fn(mixed $v): bool =>
                filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false),
            'email' => self::rest_field('contact_details', 'email',
                static fn(mixed $v): bool => is_string($v) && is_email($v)),
            'dy_request' => self::rest_field('transaction_details', 'dy_request', static fn(mixed $v): bool => is_string($v) && $v !== ''),
            'cf-turnstile-response' => self::rest_field('transaction_details', 'cf-turnstile-response', $text),
            'action' => self::rest_field('transaction_details', 'action', $text),
        ];
    }

    public static function payload(): array
    {
        $payload = [];
        $seen = [];
        foreach (self::definitions() as $category => $fields) {
            $payload[$category] = self::group($category);
            // request_value() flattens the groups. A collision would silently discard a field.
            if (array_intersect_key($seen, $fields) || array_keys($fields) !== array_keys($payload[$category])) {
                write_log("Invalid transaction contract for $category", true, false, 'payload_contract_error');
                wp_die('The booking request could not be processed because of a server configuration error.',
                    'Transaction Payload Configuration Error', ['response' => 500]);
            }
            $seen += $fields;
        }
        return $payload;
    }

    /** Partial writes never fill absent fields with defaults or persist form metadata. */
    public static function sanitize_storage(array $payload): array
    {
        $output = [];
        foreach (self::definitions() as $category => $fields) {
            $output[$category] = [];
            $section = (array) ($payload[$category] ?? []);
            foreach ($fields as $key => $field) {
                $value = array_key_exists($key, $section) ? $section[$key] : ($payload[$key] ?? null);
                if ($field['storage'] && is_scalar($value)) {
                    $output[$category][$key] = $field['storage']($value);
                }
            }
        }
        return $output;
    }
}
