<?php

if ( !defined( 'WPINC' ) ) exit;

#[AllowDynamicProperties]
class Dy_WAF {
    protected $max_array_depth = 6;
    private const PREFIX = '[WAF - Bad Request]';
    private static array $scopes = [];
    private static array $revisions = [];
    private static array $secured_params = [];

    public function __construct() {
        // Theme functions.php can load dy-core and register rules before this hook.
        add_action('after_setup_theme', [$this, 'validate_params'], PHP_INT_MIN);
    }

    private static function reject_param(
        string $message,
        bool $ban_candidate = false
    ): void {
        $prefix = self::PREFIX;

        if ($ban_candidate) {
            cloudflare_ban_ip_address("$prefix = $message");
        } else {
            write_log("$prefix = $message", false, false);
        }

        wp_die(
            esc_html($message),
            $prefix,
            ['response' => 400]
        );
    }

    /**
     * Register rules on plugins_loaded or directly in the theme's functions.php
     * after loading dy-core. Validation runs at the start of after_setup_theme.
     * The last valid rule for each name and scope replaces the previous rule.
     * A named scope runs at its owner's secure getter, never on unrelated requests.
     * Sanitizers receive one unslashed string and must return a scalar.
     * max_length applies per value. max_items counts across nested arrays.
     *
     * @param array<string, array{max_length: positive-int, sanitizer: callable, max_items?: positive-int, scalar?: bool, error?: string}> $params
     */
    public static function add(array $params, string $scope = '', bool $replace = true): void {
        foreach ($params as $name => $rules) {
            if (!is_string($name) || ($name = trim($name)) === '' || !is_array($rules)) {
                continue;
            }

            ['max_length' => $max_length, 'sanitizer' => $sanitizer, 'max_items' => $max_items] =
                $rules + ['max_length' => null, 'sanitizer' => null, 'max_items' => null];

            if (
                !is_int($max_length) || $max_length < 1
                || !is_callable($sanitizer)
                || !is_bool($rules['scalar'] ?? false)
                || (isset($rules['error']) && (!is_string($rules['error']) || trim($rules['error']) === ''))
                || ($max_items !== null && (!is_int($max_items) || $max_items < 1))
            ) {
                continue;
            }

            $rule = [
                'max_length' => $max_length,
                'sanitizer' => $sanitizer,
                ...($max_items !== null ? ['max_items' => $max_items] : []),
            ] + array_intersect_key($rules, ['scalar' => true, 'error' => true]);

            if (!$replace && ($scope === '' ? isset(self::$secured_params[$name]) : isset(self::$scopes[$scope][$name]))) continue;
            if ($scope === '') {
                self::$secured_params[$name] = $rule;
            } else {
                self::$scopes[$scope][$name] = $rule;
                self::$revisions[$scope] = (self::$revisions[$scope] ?? 0) + 1;
            }
        }
    }

    public static function revision(string $scope): int {
        return self::$revisions[$scope] ?? 0;
    }

    public static function allows(string $scope, string $key, mixed $value): bool {
        $spec = self::$scopes[$scope][$key] ?? throw new LogicException("Unknown WAF rule $scope.$key");
        return is_scalar($value) && self::within_limit((string) $value, $spec['max_length']);
    }

    /** REST endpoints retain their own error responses. */
    public static function try_filter(string $scope, string $key, mixed $value): ?string {
        if (!self::allows($scope, $key, $value)) return null;
        $clean = self::$scopes[$scope][$key]['sanitizer']((string) $value);
        return is_scalar($clean) ? (string) $clean : null;
    }

    /** Scoped fields are read as scalars. Never rewrite other consumers' input. */
    public static function filter(string $scope, string $key, mixed $value): string {
        $clean = self::try_filter($scope, $key, $value);
        if ($clean === null) self::reject_param(self::$scopes[$scope][$key]['error'] ?? "Invalid $key parameter.");
        return $clean;
    }

    private function format_param_name(string|int $name): string {
        $name = preg_replace('/[^\x20-\x7E]/', '?', (string) $name);
        $name = is_string($name) ? $name : '';

        return $name !== '' ? substr($name, 0, 191) : '(empty)';
    }

    private function validate_non_scalar_param(string $param_key, string $path, mixed $value, int $depth = 1): int {
        if (!is_array($value)) {
            $message = sprintf(
                '%s param %s type %s is not allowed',
                $param_key,
                $path,
                gettype($value)
            );
            self::reject_param($message);
        }

        $max_depth = max(1, (int) $this->max_array_depth);

        if ($depth > $max_depth) {
            $message = sprintf(
                '%s param %s array depth > %d',
                $param_key,
                $path,
                $max_depth
            );

            $route = secure_request('rest_route', null);
            $request_path = wp_parse_url(secure_server('REQUEST_URI'), PHP_URL_PATH);

            $is_batch = (
                $route === '/batch/v1'
                || $request_path === '/wp-json/batch/v1'
            );

            $ban_candidate = (
                $param_key === 'post'
                && $is_batch
                && str_contains($path, '[roles]')
            );

            self::reject_param($message, $ban_candidate);
        }

        // Count leaves across the whole parameter, including empty child arrays.
        $items = 0;
        foreach ($value as $key => $item) {
            if (is_scalar($item)) {
                ++$items;
                continue;
            }

            $child_path = sprintf(
                '%s[%s]',
                $path,
                $this->format_param_name($key)
            );

            $items += max(1, $this->validate_non_scalar_param(
                $param_key,
                $child_path,
                $item,
                $depth + 1
            ));
        }

        return $items;
    }

    /** Match exact names before prefixes, with the longest prefix first. */
    private static function rule_matcher(array $allowed): Closure {
        $exact = [];
        $prefixes = [];

        foreach ($allowed as $name => $spec) {
            if (!empty($spec['prefix']) && $name !== '') {
                $prefixes[$name] = $spec;
            } else {
                $exact[$name] = $spec;
            }
        }

        uksort($prefixes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        return static function (string $key) use ($exact, $prefixes): ?array {
            if (isset($exact[$key])) {
                return $exact[$key];
            }

            foreach ($prefixes as $prefix => $spec) {
                if (str_starts_with($key, $prefix)) {
                    return $spec;
                }
            }

            return null;
        };
    }

    public static function within_limit(string $value, int $limit): bool {
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        return $length <= $limit;
    }

    private static function sanitize_allowed_value(string $source, string $name, mixed $value, array $spec): string|array {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::sanitize_allowed_value($source, $name, $item, $spec);
            }

            return $value;
        }

        $raw = (string) $value;
        $limit = (int) $spec['max_length'];
        if (
            $source === 'get' && $name === 'page' && !isset(self::$secured_params['page'])
            && $raw !== '' && !ctype_digit($raw) && is_admin()
        ) {
            $limit = 128;
        }

        if (!self::within_limit($raw, $limit)) {
            self::reject_param($spec['error'] ?? "{$source} param {$name} length > {$limit}");
        }

        $sanitizer = is_callable($spec['sanitizer']) ? $spec['sanitizer'] : 'sanitize_text_field';
        $clean = $sanitizer($raw);
        if (!is_scalar($clean)) {
            self::reject_param($spec['error'] ?? "{$source} param {$name} has an invalid sanitizer result");
        }

        return (string) $clean;
    }

    public function validate_params(): void {
        $default_params = [
            'post'   => $this->default_post_params([]),
            'get'    => $this->default_get_params([]),
            'cookie' => $this->default_cookie_params([]),
        ];
        $request_rule = self::rule_matcher($this->default_request_params([]));

        // Unslash once at the source
        $sg_post   = wp_unslash($_POST);
        $sg_get    = wp_unslash($_GET);
        $sg_cookie = wp_unslash($_COOKIE);

        $superglobals = [
            'post'   => $sg_post,
            'get'    => $sg_get,
            'cookie' => $sg_cookie,
        ];

        foreach ($default_params as $source => $allowed) {
            $source_rule = self::rule_matcher($allowed);

            foreach ($superglobals[$source] as $key => $value) {
                // Only the winning POST or GET value can use a request fallback.
                $in_request = $source === 'post' || ($source === 'get' && !array_key_exists($key, $sg_post));
                $spec = $source_rule($key);
                if ($spec === null && $in_request) {
                    $spec = $request_rule($key);
                }

                $name = $this->format_param_name($key);
                if (!is_scalar($value)) {
                    if (!empty($spec['scalar'])) {
                        self::reject_param($spec['error'] ?? "Invalid $name parameter.");
                    }
                    $items = $this->validate_non_scalar_param($source, $name, $value);
                    if (isset($spec['max_items']) && $items > $spec['max_items']) {
                        self::reject_param($spec['error'] ?? "{$source} param {$name} items > {$spec['max_items']}");
                    }
                }

                if ($spec === null) {
                    continue;
                }

                $clean = self::sanitize_allowed_value($source, $name, $value, $spec);
                $slashed = wp_slash($clean);
                if ($source === 'post') {
                    $_POST[$key] = $slashed;
                } elseif ($source === 'get') {
                    $_GET[$key] = $slashed;
                } else {
                    $_COOKIE[$key] = $slashed;
                }

                // Reuse the sanitized value, even for non-idempotent callbacks.
                if ($in_request) {
                    $_REQUEST[$key] = $slashed;
                }
            }
        }
    }

    public function default_get_params($arr = []) {
        // 1) Pull known public query vars (include 3rd-party via filter)
        global $wp;
        $public_vars = [];
        if (isset($wp) && is_array($wp->public_query_vars)) {
            $public_vars = $wp->public_query_vars;
        }

        // 2) Include taxonomy query vars (public taxonomies only)
        $tax_objects = get_taxonomies(['public' => true], 'objects');
        foreach ($tax_objects as $tax) {
            if (!empty($tax->query_var)) {
                $public_vars[] = $tax->query_var;
            }
        }

        // Deduplicate while preserving order
        $public_vars = array_values(array_unique($public_vars));

        // 3) Start with a sane default spec for every public var
        $defaults = [];
        foreach ($public_vars as $var) {
            // default sanitizer is conservative text
            $defaults[$var] = [
                'max_length' => 300,
                'sanitizer'  => 'sanitize_text_field',
            ];
        }

        // 4) Targeted, stricter overrides for well-known vars
        $overrides = [
            // Search
            's'             => ['max_length' => 128,  'sanitizer' => 'sanitize_text_field'],

            // Pagination
            'paged'         => ['max_length' => 6,    'sanitizer' => 'sanitize_text_field'],
            'page'          => ['max_length' => 6,    'sanitizer' => 'sanitize_text_field'],
            'cpage'         => ['max_length' => 6,    'sanitizer' => 'sanitize_text_field'],

            // Dates / time
            'year'          => ['max_length' => 4,    'sanitizer' => 'sanitize_text_field'],
            'monthnum'      => ['max_length' => 2,    'sanitizer' => 'sanitize_text_field'],
            'day'           => ['max_length' => 2,    'sanitizer' => 'sanitize_text_field'],
            'm'             => ['max_length' => 6,    'sanitizer' => 'sanitize_text_field'], // yyyymm

            // Posts & Pages
            'p'             => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'name'          => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],
            'pagename'      => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],
            'page_id'       => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'attachment_id' => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'attachment'    => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],

            // Taxonomies
            'cat'           => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'category_name' => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],
            'tag'           => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],
            'tag_id'        => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'taxonomy'      => ['max_length' => 64,   'sanitizer' => 'sanitize_text_field'],
            'term'          => ['max_length' => 200,  'sanitizer' => 'sanitize_text_field'],

            // Authors
            'author'        => ['max_length' => 11,   'sanitizer' => 'sanitize_text_field'],
            'author_name'   => ['max_length' => 60,   'sanitizer' => 'sanitize_text_field'],

            // Ordering
            'orderby'       => ['max_length' => 50,   'sanitizer' => 'sanitize_text_field'],
            'order'         => ['max_length' => 4,    'sanitizer' => 'sanitize_text_field'], // asc|desc

            // Feeds & formats
            'feed'          => ['max_length' => 16,   'sanitizer' => 'sanitize_text_field'],
            'withcomments'  => ['max_length' => 8,    'sanitizer' => 'sanitize_text_field'],

            // Misc
            'error'         => ['max_length' => 32,   'sanitizer' => 'sanitize_text_field'],
            // If you expose URLs via query vars (rare), you can force URL sanitizer:
            // 'redirect_to' => ['max_length' => 2048, 'sanitizer' => 'esc_url_raw'],

            'has_published_posts' => [
                'max_length' => 20,
                'max_items'  => 100,
                'sanitizer'  => 'sanitize_key',
            ],
        ];

        return array_replace($defaults, $overrides, self::$secured_params, $arr);
    }


    public function default_post_params($arr) {
        return array_replace([
            // Login (wp-login.php)
            'log' => ['max_length' => 60,    'sanitizer' => 'sanitize_text_field'],
            // Passwords must reach WordPress unchanged after the length check.
            'pwd' => ['max_length' => 128,   'sanitizer' => 'strval'],
            'rememberme' => ['max_length' => 16,    'sanitizer' => 'sanitize_text_field'], // "1"|"forever"
            'redirect_to' => ['max_length' => 2048,  'sanitizer' => 'esc_url_raw'],
            'testcookie' => ['max_length' => 32,    'sanitizer' => 'sanitize_text_field'],

            // Registration (if enabled publicly)
            'user_login' => ['max_length' => 60,    'sanitizer' => 'sanitize_text_field'],
            'user_email' => ['max_length' => 254,   'sanitizer' => 'sanitize_email'],
            'user_pass' => ['max_length' => 128,   'sanitizer' => 'strval'],
            'user_pass2' => ['max_length' => 128,   'sanitizer' => 'strval'],

            // Password Reset / Lost Password
            // (user_login appears again in core flows)
            'pass1' => ['max_length' => 128,   'sanitizer' => 'strval'],
            'pass2' => ['max_length' => 128,   'sanitizer' => 'strval'],
            'rp_key' => ['max_length' => 64,    'sanitizer' => 'sanitize_text_field'],

            // Commenting (wp-comments-post.php)
            'comment' => ['max_length' => 10000, 'sanitizer' => 'sanitize_textarea_field'],
            'author' => ['max_length' => 60,    'sanitizer' => 'sanitize_text_field'],
            'email' => ['max_length' => 254,   'sanitizer' => 'sanitize_email'],
            'url' => ['max_length' => 2048,  'sanitizer' => 'esc_url_raw'],
            'comment_post_ID' => ['max_length' => 11,    'sanitizer' => 'sanitize_text_field'],
            'comment_parent' => ['max_length' => 11,    'sanitizer' => 'sanitize_text_field'],

            // Security tokens (appear in most forms)
            '_wpnonce' => ['max_length' => 12,    'sanitizer' => 'sanitize_text_field'],
            '_wp_http_referer'=> ['max_length' => 2048,  'sanitizer' => 'esc_url_raw'],

            // General form action
            'action' => ['max_length' => 64,    'sanitizer' => 'sanitize_text_field'],
            'submit' => ['max_length' => 32,    'sanitizer' => 'sanitize_text_field'],
        ], self::$secured_params, $arr);
    }

    public function default_cookie_params($arr) {
        $defaults = [
            // Core WP cookies (front-end)
            'wordpress_test_cookie' => ['max_length' => 64,    'sanitizer' => 'sanitize_text_field'],

            // Commenter convenience cookies (public commenting)
            'comment_author' => ['max_length' => 60,    'sanitizer' => 'sanitize_text_field'],
            'comment_author_email' => ['max_length' => 254,   'sanitizer' => 'sanitize_email'],
            'comment_author_url' => ['max_length' => 2048,  'sanitizer' => 'esc_url_raw'],

            // Hashed variants (prefix matches)
            'comment_author_' => ['max_length' => 60,    'sanitizer' => 'sanitize_text_field', 'prefix' => true],
            'comment_author_email_' => ['max_length' => 254,   'sanitizer' => 'sanitize_email',       'prefix' => true],
            'comment_author_url_' => ['max_length' => 2048,  'sanitizer' => 'esc_url_raw',          'prefix' => true],

            // User preferences (prefix; user id appended)
            'wp-settings-' => ['max_length' => 128,    'sanitizer' => 'sanitize_text_field', 'prefix' => true],
            'wp-settings-time-' => ['max_length' => 128,    'sanitizer' => 'sanitize_text_field', 'prefix' => true],

            // Logged-in / auth (prefix; hash appended)
            'wordpress_logged_in_' => ['max_length' => 255,   'sanitizer' => 'strval', 'prefix' => true],
            'wordpress_sec_' => ['max_length' => 255,   'sanitizer' => 'strval', 'prefix' => true],

            // WooCommerce (public storefronts)
            'woocommerce_cart_hash' => ['max_length' => 64,    'sanitizer' => 'sanitize_text_field'],
            'woocommerce_items_in_cart' => ['max_length' => 6,     'sanitizer' => 'sanitize_text_field'],
            'wp_woocommerce_session' => ['max_length' => 128,   'sanitizer' => 'strval', 'prefix' => true], // wp_woocommerce_session_{HASH}

            // CF / infra (often present)
            'cf_chl_' => ['max_length' => 512,   'sanitizer' => 'sanitize_text_field', 'prefix' => true],
            'cf_clearance' => ['max_length' => 2746,   'sanitizer' => 'sanitize_text_field'],

            'PHPSESSID' => ['max_length' => 128,  'sanitizer' => 'sanitize_text_field'],
        ];

        // Keep matching hashed cookie names when a plugin replaces a prefix rule.
        foreach (self::$secured_params as $name => $rule) {
            $defaults[$name] = $rule + ($defaults[$name] ?? []);
        }

        return array_replace($defaults, $arr);
    }

    public function default_request_params($arr = []) {
        // Request is deliberately POST + GET only.
        $get = (array) $this->default_get_params([]);
        $post = (array) $this->default_post_params([]);
        $cookie = (array) $this->default_cookie_params([]);

        // Merge while preserving more-specific definitions (POST > GET > COOKIE)
        // array_replace keeps rightmost duplicates; adjust order to taste.
        $merged = array_replace($cookie, $get, $post);

        // Add extra public tokens/selectors common in AJAX/forms
        $extras = [
            '_ajax_nonce' => ['max_length' => 12,    'sanitizer' => 'sanitize_text_field'],
            'cf-turnstile-response' => ['max_length' => 2048,  'sanitizer' => 'sanitize_text_field'],
            'action' => ['max_length' => 64,    'sanitizer' => 'sanitize_text_field'],
            'submit' => ['max_length' => 32,    'sanitizer' => 'sanitize_text_field'],
        ];

        // Ensure canonical presence of certain keys used across flows
        // (these may already exist from GET/POST; extras will not override existing)
        foreach ($extras as $k => $v) {
            if (!isset($merged[$k])) {
                $merged[$k] = $v;
            }
        }

        return array_replace($merged, $arr);
    }

}


?>
