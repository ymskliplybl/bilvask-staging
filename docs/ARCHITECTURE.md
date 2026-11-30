# Subscription implementation

- `Rules.php`: pure calendar/proration/cancellation/discount/retry rules.
- `Store.php`: versioned plugin-owned records, unique kind/reference and MySQL
  connection-scoped advisory locks. Existing theme and enquiry storage are untouched.
- `Gateway.php`: Quickpay v10 hosted subscriptions, protected test-only settings,
  merchant/mode/resource verification and signed callbacks.
- `Engine.php`: subscription/order/attempt state, durable attempts before requests,
  reconciliation, calendar renewals, suspension debt pause, cancellation and mail events.
- `Front.php`: Faroese signup and explicit email verification, secure cookie session,
  server-rendered management and provider-hosted card update.
- `Admin.php`: operational role capability, products/campaigns, payment/fulfillment
  review and Administrator-only integration settings.

No customer WP users. PINs and email tokens are hashed. Private pages use no-store
and no-referrer. PINs are never emailed. Mail transport is the existing wp_mail;
no background mail queue is installed. Per-event mail records prevent routine replay;
transport acceptance does not prove inbox delivery.

Financial paid status, customer entitlement, first-key handover and subsequent
physical-key actions are separate. Cross-month arrears recovery requires staff-reviewed
positive current-period proposal and explicit customer acceptance, with no back-billing.

Approved prompt/attachments are immutable reference snapshots; local status and
remaining verification are recorded in RELEASE-STATE.md.
