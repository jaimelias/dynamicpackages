<?php

if (!defined('WPINC')) exit;

/** A project owns its categories. Only a getter for that category activates its rules. */
abstract class Dy_Params
{
    private static array $matrices = [];
    private static array $registered = [];

    abstract protected static function definitions(): array;

    public static function field(
        int $limit,
        string $sanitize = 'sanitize_text_field',
        string|int|float|bool|null $default = '',
        string $source = 'POST',
        ?Closure $validate = null,
        ?Closure $error = null,
        ?string $storage = null
    ): array {
        return [
            'waf' => ['scalar' => true, 'max_length' => $limit, 'sanitizer' => 'strval'],
            'source' => $source,
            'sanitize' => $sanitize,
            'default' => $default,
            'form' => ['validate' => $validate, 'error' => $error],
            'storage' => $storage,
        ];
    }

    protected static function integer(int $limit, string $source = 'POST', ?Closure $validate = null): array
    {
        return self::field($limit, 'absint', 0, $source, $validate);
    }

    protected static function choice(int $limit, array $allowed, string $source = 'POST'): array
    {
        return self::field($limit, 'sanitize_key', source: $source,
            validate: static fn(string $value): bool => in_array($value, $allowed, true));
    }

    public static function scope(string $category): string
    {
        return static::class . '.' . $category;
    }

    public static function register(): void
    {
        if (isset(self::$registered[static::class])) return;
        foreach (static::definitions() as $category => $fields) {
            static::register_fields($category, $fields);
        }
        self::$registered[static::class] = true;
    }

    /** Dynamic names must come from trusted configuration, e.g. the configured languages. */
    protected static function register_fields(string $category, array $fields): void
    {
        $scope = static::scope($category);
        $rules = [];
        foreach ($fields as $key => $field) {
            if (isset(self::$matrices[static::class][$category][$key])) continue;
            $field['waf']['error'] ??= "Invalid $key parameter.";
            $field['form']['error'] ??= static fn(): string =>
                sprintf(__('Invalid request parameter: %s.', 'dycore'), $key);
            $sanitize = $field['sanitize'];
            $source = $field['source'];
            $field['getter'] = static function (mixed $input = null) use ($key, $source, $scope, $sanitize): string|int|float|bool|null {
                $method = $source === 'METHOD' ? secure_server('REQUEST_METHOD') : $source;
                if ($method === 'REST') {
                    $value = Dy_WAF::try_filter($scope, $key, $input);
                    return $value === null ? null : $sanitize($value);
                }
                return match ($method) {
                    'GET' => secure_get($key, null, $sanitize, $scope),
                    'POST' => secure_post($key, null, $sanitize, $scope),
                    'REQUEST' => secure_request($key, null, $sanitize, $scope),
                    'COOKIE' => secure_cookie($key, null, $sanitize, $scope),
                    'ROUTE' => self::route($scope, $key, $sanitize),
                    'TRANSACTION' => $sanitize(Dy_WAF::filter($scope, $key, dy_tx::request_value($key))),
                    default => null,
                };
            };
            $rules[$key] = $field['waf'];
            self::$matrices[static::class][$category][$key] = $field;
        }
        // A second consumer of a shared scope must never reset a plugin override.
        if ($rules) Dy_WAF::add($rules, $scope, replace: false);
    }

    private static function route(string $scope, string $key, string $sanitize): mixed
    {
        $value = get_query_var($key, null);
        return $value === null ? null : $sanitize(Dy_WAF::filter($scope, $key, $value));
    }

    public static function fields(string $category): array
    {
        static::register();
        return self::$matrices[static::class][$category]
            ?? throw new LogicException("Unknown category $category");
    }

    public static function present(string $category, string $key): bool
    {
        $field = static::fields($category)[$key] ?? throw new LogicException("Unknown field $category.$key");
        // A malformed number is still present. A structured input must reach the WAF first.
        if ($field['getter']() !== null) return true;
        $source = $field['source'] === 'METHOD' ? secure_server('REQUEST_METHOD') : $field['source'];
        return match ($source) {
            'GET' => get_has($key),
            'POST' => post_has($key),
            'REQUEST' => request_has($key),
            'COOKIE' => cookie_has($key),
            default => false,
        };
    }

    public static function get(string $category, string $key): string|int|float|bool|null
    {
        $field = static::fields($category)[$key] ?? throw new LogicException("Unknown field $category.$key");
        return $field['getter']() ?? $field['default'];
    }

    public static function group(string $category): array
    {
        $values = [];
        foreach (static::fields($category) as $key => $field) {
            $values[$key] = $field['getter']() ?? $field['default'];
        }
        return $values;
    }

    /** Run cross-field checks only after every field has been read. */
    public static function errors(string $category, array $values): array
    {
        $errors = [];
        foreach (static::fields($category) as $key => $field) {
            $form = $field['form'];
            if (!$form['validate']) continue;
            // Typed getters return null on malformed numbers. A default such as zero
            // must not make that input pass a choice or range check.
            $invalid_number = in_array($field['sanitize'], ['absint', 'floatval', 'intval'], true)
                && $field['getter']() === null && static::present($category, $key);
            if ($invalid_number || !$form['validate']($values[$key] ?? null, $values)) {
                $errors[$key] = $form['error']();
            }
        }
        return $errors;
    }

    public static function validate(string $category): bool
    {
        $errors = static::errors($category, static::group($category));
        if (!$errors) return true;
        dy_errors::add(array_values($errors));
        return false;
    }

    /** WordPress REST requests may use JSON or route values outside the PHP form sources. */
    protected static function rest_field(string $category, string $key, Closure $valid): array
    {
        $field = static::fields($category)[$key];
        $scope = static::scope($category);
        return [
            'required' => true,
            'sanitize_callback' => static function (mixed $v) use ($field, $scope, $key, $valid): mixed {
                $clean = Dy_WAF::try_filter($scope, $key, $v);
                if ($clean === null || ($clean !== (string) $v && !$valid($clean))) {
                    return new WP_Error('rest_invalid_param', $field['form']['error'](), ['status' => 400]);
                }
                return $field['sanitize']($clean);
            },
            'validate_callback' => static fn(mixed $v): bool => (is_string($v) || is_int($v))
                && Dy_WAF::allows($scope, $key, $v) && $valid($v),
        ];
    }

    public static function boolean(mixed $value): bool
    {
        return (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
