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
and no-referrer. From 0.2.19, the submitted identification PIN is included in initial customer verification email and customer PIN-change email, per Tron’s updated instruction. Only its hash is stored in subscription data; staff mail previews redact the code. It is not an online authentication credential. Mail transport is the existing wp_mail;
no background mail queue is installed. Per-event mail records prevent routine replay;
transport acceptance does not prove inbox delivery.

Financial paid status, customer entitlement, first-key handover and subsequent
physical-key actions are separate. Cross-month arrears recovery requires staff-reviewed
positive current-period proposal and explicit customer acceptance, with no back-billing.

Approved prompt/attachments are immutable reference snapshots; local status and
remaining verification are recorded in RELEASE-STATE.md.


## Simply staging scheduler (0.2.18)

Simply cron calls the GET /wp-json/bilvask-sub/v1/scheduler endpoint every five minutes. It is registered only on the exact staging hostname through the staging-only plugin bootstrap. A random 256-bit query secret is generated from protected Admin setup; only its SHA-256 hash is stored. Rotating revokes the old URL; disabling rejects all credentials. The one-time setup field is visible only to manage_options and must be copied into Simply, not the repository. Responses are no-store and return 503 for incomplete/failed scheduler runs, with private last-run/last-success diagnostics in Uppseting. Existing production wp-cron job remains separate.

The endpoint reuses Engine::tick and its scheduler/subscription advisory locks, cursor pagination and bounded work budget. Frozen lifecycle fixtures are skipped. Unattended recurring requests first fetch and verify the saved provider authorization's merchant/resource/test_mode=true/accepted state; no recurring POST is sent if verification fails. Payment reconciliation still validates the payment identity and test mode before applying status or capture. Provider uncertainty never authorizes a duplicate charge. Local suspension/deadline processing remains possible when provider responses are unavailable.

The staging host has a previously displayed deletion date of 11 December 2026; cron does not preserve or extend hosting. A staging cron URL must never be copied into production configuration.

## Local 0.3.0 payment candidate (not deployed)

Gateway defines canonical HTTPS staging and explicitly configured production profiles. Production needs BILVASK_SUB_ENVIRONMENT=production, separate live credentials/options, reviewed terms and explicit BILVASK_SUB_LIVE_PAYMENTS=true before checkout/provider mutations/billing. New agreement records bind origin/environment/merchant; live rejects legacy test records. Provider resources are strictly checked against the profile, including a GET authorization check before every live recurring POST. Initial agreement/order snapshots contain full accepted terms and the initial receipt delivers them. Live Cron state/credentials are separate from staging. See PRODUCTION-PAYMENTS.md for setup, limits and release gates. Hosted staging remains 0.2.20.
