== Package controls and payment links ==

Force availability and Copy payment link require a logged-in user who can
edit the selected package. Guests can use shared payment links. An editor's
availability override does not transfer to the guest.

== Page caching ==

Exclude logged-in users from full-page caching. DynamicPackages marks booking,
submission, confirmation and error responses as non-cacheable.

If the previous version registered a cache extension, deactivate that version
while the caching plugin is active to remove the registration and saved routes.
After upgrading, reactivate DynamicPackages and clear cached package pages.

Run the isolated regression checks with `php tests/package-authorization.php`.
