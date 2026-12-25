== Authorized booking links ==

Only users who can edit the selected package can create links. At checkout,
choose an action under Create authorized link and select Copy Link.

* Force Availability allows the selected dates and keeps the package's
  usual payment settings.
* Force Payment enables online payment with normal availability checks.
* Force Both allows the selected dates and enables online payment.

To select a restricted date, use Force availability on the package calendar.
The action you choose at checkout determines what the guest can do.

The HMAC-SHA256 signature covers the mode, site, package, booking details
and expiration. Links expire 24 hours after the editor loads checkout.
Copying the link again or retrying with Yappy keeps the original deadline.
If a coupon expires or the schedule changes, review the updated booking
and issue a fresh link. Reissue links created with the previous buttons
after upgrading.

Treat authorized links as private. DynamicPackages skips its Google tags,
Meta Pixel and Sentry on pages opened with these links. Exclude those URLs
from any tracking scripts added separately by your theme or other plugins.

Saved booking details and webhooks report the verified mode in `dy_force`
(`availability`, `payment`, `both`, or an empty string for ordinary bookings).
The booleans `force_availability` and `enable_payment` indicate overrides.
Check the payment gateway's confirmation for payment status. Webhooks send
amounts as numbers. Without an active deposit, `total` is the full quote
and `outstanding` is zero.

The discounted package subtotal rounds to cents before applying the full
deposit percentage. Half cents round up. Add-ons are due in full and do
not change coupon savings or the outstanding balance. Saved bookings and
webhooks use the validated coupon and prices at submission.

Cuanto, PayPal.Me, Yappy Direct, USDT and USDC accept amounts starting at
1.00, subject to the configured gateway limits. Checkout updates payment
options when guests change add-ons. If the amount due falls outside the
selected method's limits, the guest must choose again.

== Page caching ==

Exclude logged-in users from full-page caching. DynamicPackages marks booking,
submission, confirmation and error responses as non-cacheable.

If the previous version registered a cache extension, deactivate that version
while the caching plugin is active to remove the registration and saved routes.
After upgrading, reactivate DynamicPackages and clear cached package pages.

== Regression tests ==

Run `php tests/package-authorization.php`, `php tests/booking-pricing.php`
and `node --test tests/booking.js`.
