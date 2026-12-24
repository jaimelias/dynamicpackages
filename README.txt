== WP Super Cache ==

Use Simple delivery and leave has_user_logged_in out of the global Rejected
Cookies list. Keep the normal exclusion for logged-in users. Expert delivery
can serve files before this PHP extension runs.

With both plugins active, open the WordPress dashboard once. DynamicPackages
registers its extension and saves the relevant WordPress rewrite rules in
priority order. Permalink changes refresh these rules. Deactivating either
plugin removes the registration.

On package URLs, any scalar has_user_logged_in cookie value, including an
empty string, bypasses cache reads and writes. This covers nested packages,
Polylang paths and plain links such as /?packages=hotel%2Froom. Other URLs
retain their existing cache policy. If personalized package HTML was
previously cached, clear the affected pages once.

Run the isolated regression checks with `php tests/wp-super-cache.php`.
