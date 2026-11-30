# Quickpay implementation handoff for Bilvask.fo

Prepared 20 November 2026 for a separate WordPress project on Simply.com, using Gutenberg and an Extendable child theme.

## Scope and evidence

The source application sells job advertising. Its payment coordinator links Quickpay to orders and job publication. It contains **no appointment booking engine, resource reservations, temporary slot holds or rescheduling coordinator**. Consequently, no booking-capacity source file exists to export. The accompanying BOOKING-REFERENCE-FOR-BILVASK.md covers proposed booking architecture.

The package derives from the latest verified local source archive recorded by the source project. Payment coordinator/provider modules matched the previously reviewed release checkout before sanitization. This documentation task made no independent check of the current live release.

All 18 packaged payment-engine tests passed locally on 20 November 2026 using in-memory SQLite, simulated providers and fake HTTP responses. HMAC verification and request construction are exercised directly. These results establish code behavior under fixtures. They do not establish Bilvask merchant acceptance or settlement.

Other API, invoice and customer-email tests were inspected for context. They depend on the full source application and are not packaged as runnable tests. Historical architecture notes describe prior invoice/email checks. Bilvask requires its own acceptance tests.

Source origins and fixed contact literals were replaced by reserved example domains. Test IDs and keys are synthetic fixtures. Source code, configuration, accounts and data remain separate from Bilvask. No credentials, database exports or deployment identifiers are included.

## 1. Architecture and source map

The lifecycle is customer checkout → authenticated API → payment coordinator → provider adapter → Quickpay payment window. Callbacks, status refreshes and scheduled reconciliation inspect the payment server-to-server. Only verified captured payment may fulfill an eligible order.

| Original path under source/ | Responsibility | Adaptation |
| --- | --- | --- |
| src/payment-providers.mjs | HMAC, Basic authentication, v10 HTTP calls, link/create/capture/cancel/refund, state projection | Main Quickpay protocol reference. Also contains Stripe compatibility |
| src/payment-engine.mjs | Durable lease, attempts, eligibility, capture intent, settlement, cancellation, invoice override, reconciliation | Main payment-state implementation. Replace job publication with booking coordination |
| src/quickpay-settings.mjs | Secret defaults and AES-GCM encrypted overrides | Replace with Bilvask secret storage and recovery design |
| src/store.mjs | Local SQLite conditional writes and transactional batches | Runnable fixture repository |
| src/cloudflare-store.mjs | D1 storage implementation | Storage contract reference, not a WordPress adapter |
| src/stripe.mjs | Shared orderFingerprint and Stripe functions | Fingerprint is imported by the coordinator |
| src/domain.mjs | Date validation and job-domain rules | Replace dates/eligibility for bookings |
| src/customer-email.mjs | Notification outbox, private tokens and capture/invoice messages | Preserve recipient boundaries, replace booking wording and transport |
| src/notifications.mjs | Templates and rendering | Job-specific content |
| src/job-alerts.mjs | Helpers imported by customer-email | Transitive dependency, outside booking scope |
| src/category-catalogue.mjs and public/lib modules | Domain dependencies | Included to resolve imports |
| tests/payment-engine.test.mjs | Coordinator, HMAC and adapter tests | Runnable with no account or external service |

Actual route statements from src/api.mjs are in source-excerpts/src/api-payment-routes.mjs. Worker wiring and scheduled tick are in source-excerpts/worker-payment-wiring.mjs. These are labeled context excerpts, dependent on surrounding authentication, repository and response helpers. They are not standalone servers.

## 2. Implemented payment flow

| Phase | Actual behavior | Limitation |
| --- | --- | --- |
| Checkout | Lock job, reread order, validate dates, positive safe-integer total and matching fingerprint | No booking allocation check |
| Creation | Persist attempt/order ID, query Quickpay by order_id, then create if absent | Multiple matches require review. No explicit Quickpay idempotency header |
| Link | Create/update hosted link, persist URL, enforce expected HTTPS payment-window prefix | Return paths and brand are source-specific |
| Authorization | Inspect provider operations and trust completed successful authorization | Authorization is not captured money or reserved appointment capacity |
| Capture | Application calls capture when eligible and job start date has arrived, or for a test attempt | Capture timing is specific to advertising |
| Settlement | Verify full captured amount, conditional job publication/paid update, audit and notification hook | Separate remote/local operations |
| Cancellation | Disable fulfillment, delete link, inspect, cancel authorization if needed, inspect again | Pending, captured or ambiguous results block invoice conversion/replacement |
| Refund | Inspect captured payment, request full amount refund, inspect/save | Partial refunds and robust ambiguous-refund retries are absent |
| Failed checkout | Failed/pending/mismatched operations cannot publish | Some failures need manual recovery |
| Abandonment | Existing attempt/link can be resumed | No automatic cart/slot expiry |
| Reconciliation | tick scans up to 20 qualifying attempts and inspects each | No cursor/backoff or complete exception queue |

The adapter sets auto_capture false. The application subsequently requests capture through the API. A browser return with payment=return or payment=cancelled only changes the customer's navigation. Provider inspection supplies authoritative payment state.

## 3. API contracts and configuration

### Quickpay requests

The adapter uses HTTPS at api.quickpay.net, Accept-Version v10, JSON, and Basic authentication with empty username and the API key as password. Its HTTP timeout is 20 seconds. Quickpay supports restricted API users. [Quickpay API documentation](https://learn.quickpay.net/tech-talk/api/)

Synthetic creation example

~~~http
POST /payments
Accept-Version: v10
Authorization: Basic <BASE64_OF_COLON_AND_API_KEY>
Content-Type: application/json

{"order_id":"BW000000000000000001","currency":"DKK",
 "shopsystem":{"name":"Bilvask","version":"1"}}
~~~

~~~json
{"id":100001,"merchant_id":900001,"order_id":"BW000000000000000001",
 "currency":"DKK","state":"initial"}
~~~

First query GET /payments?order_id=<STABLE_ORDER_ID>. The source uses a two-letter prefix followed by 18 UUID hexadecimal characters, yielding a 20-character attempt reference. Bilvask needs its own namespace and local uniqueness constraint. Confirm current provider format constraints before altering this scheme. Quickpay requires a unique order number. [Payment guide](https://learn.quickpay.net/tech-talk/guides/payments/)

~~~http
PUT /payments/100001/link

{"amount":50000,"auto_capture":false,"auto_fee":false,"language":"en",
 "payment_methods":"visa,mastercard",
 "continue_url":"https://booking.example.invalid/booking/return?payment=return",
 "cancel_url":"https://booking.example.invalid/booking/return?payment=cancelled",
 "callback_url":"https://booking.example.invalid/wp-json/bilvask/v1/quickpay/callback"}
~~~

~~~json
{"url":"https://payment.quickpay.net/payments/<TOKEN>"}
~~~

The current adapter uses DKK only and integer minor units. An amount of 50000 means DKK 500.00. The server calculates the quote. It never accepts a browser return as proof of payment. Hosted checkout uses English for EN and Danish for FO. Confirm suitable payment-window languages for Bilvask.

| Action | Contract |
| --- | --- |
| Inspect | GET /payments/{id} |
| Capture | POST /payments/{id}/capture with amount and synchronized true |
| Delete checkout link | DELETE /payments/{id}/link |
| Cancel authorization | POST /payments/{id}/cancel with synchronized true |
| Refund | POST /payments/{id}/refund with full amount and synchronized true |

Capture, cancellation and refund also set QuickPay-Callback-Url and perform subsequent inspection.

### Existing application endpoints

| Route | Caller and body | Result |
| --- | --- | --- |
| POST /api/payments/checkout | Managed job session, server identifies order | url, attemptId, status, or existing attempt status |
| POST /api/payments/status | Managed session | status from fresh inspection |
| POST /api/payments/cancel | Managed session | ok/status |
| POST /api/payments/quickpay/callback | Signed provider request with raw JSON | received/status/published, unknown or queued |
| PUT /api/admin/payments | Admin, activeProvider and customerEnabled | ok |
| POST /api/admin/payments/refresh | Admin, id | status |
| POST /api/admin/payments/refund | Admin, attemptId | ok/status |
| POST /api/admin/payments/invoice | Admin, id, reference, optional customerNote | ok |

Checkout can return {"url":"https://payment.quickpay.net/payments/<TOKEN>","attemptId":"<ATTEMPT_ID>","status":"created"}. A successful callback can return {"received":true,"status":"captured","published":true}. The published property describes job fulfillment and must become an explicit booking outcome.

### Configuration names

| Name | Source meaning |
| --- | --- |
| QUICKPAY_API_KEY | API credential |
| QUICKPAY_PRIVATE_KEY | Merchant callback HMAC key |
| PAYMENT_SETTINGS_KEY | Encryption secret for database credential overrides |
| PAYMENTS_LIVE_APPROVED | Server live gate requiring exact string true |
| settings/paymentProviders | activeProvider, customerEnabled, mode |
| paymentSecrets/quickpay | Encrypted override record |
| EMAIL_DELIVERY_ENABLED and EMAIL_FROM | Notification delivery settings |

All values must be Bilvask-owned. No values are supplied. The source additionally supports Gmail and Stripe, neither required for a Quickpay-only port. The vault derives an AES key from the encryption secret, uses random 12-byte IVs and authenticates a version string. Lost encryption keys prevent decrypting overrides.

Required provider capabilities are list/read/create payment, create/update/delete link, capture, cancel and refund where enabled. Source code does not prove the original account's exact permissions. Verify permissions in Bilvask's own account and decide whether refund rights belong in separate staff credentials.

## 4. Callback verification and ordering

The complete callback verifier is exported from src/payment-providers.mjs. This readable rendering preserves its logic.

~~~javascript
export function verifyQuickpay(raw, signature, key) {
  if (!key || !/^[a-f0-9]{64}$/i.test(signature || '')) {
    throw Error('Invalid Quickpay signature');
  }
  const expected = createHmac('sha256', key).update(raw).digest();
  if (!timingSafeEqual(expected, Buffer.from(signature, 'hex'))) {
    throw Error('Invalid Quickpay signature');
  }
  return JSON.parse(raw);
}
~~~

The route passes await req.text() directly before JSON parsing. The adapter also requires QuickPay-Resource-Type payment. Modified whitespace fails HMAC validation. PHP should use the original request body string, hash_hmac and hash_equals, then decode JSON.

Quickpay documents raw-body HMAC with the merchant private key and up to 24 delivery attempts with increasing delays. The implementation should also tolerate delayed/stale callbacks and missed delivery. [Quickpay callbacks](https://learn.quickpay.net/tech-talk/api/callback/)

Actual processing

1. Verify signature and resource type.
2. Match QuickPay-Account-ID to signed merchant_id.
3. Resolve paymentRefs and check saved merchant/payment identity.
4. Record latest verified receipt.
5. Acquire business-record lease and GET current payment.
6. Validate payment ID, merchant, order ID, currency, total and test/live mode.
7. Capture only if eligible, then settle inspected state.

Repeated or older callback bodies cause fresh provider inspection. There is no unique Quickpay event/operation-ID deduplication ledger. paymentCallbacks overwrites its latest receipt per attempt. Replay behavior passes synthetic tests. Full out-of-order and concurrent real-provider scenarios remain acceptance work.

Unknown references return received/unknown with successful acknowledgement. Lease conflict returns received/queued without creating a separate durable callback queue. Existing reconciliation is expected to pick up the attempt. Other route errors, including transient failures, are broadly returned as HTTP 400.

Fetch req.text() decodes bytes as text before HMAC. Valid UTF-8 JSON behavior is tested. Malformed encoding is not tested. Preserve raw bytes in the PHP port and never reconstruct JSON before signature verification.

## 5. State transitions and booking coordination

### Actual implementation

~~~text
creating -> created -> authorized -> capturing -> captured
                  -> pending / failed / cancelled / capture_failed
captureRequested + later authorization-only state -> capture_uncertain
active attempt -> cancelling + disabled -> cancelled
captured -> refund result
invoice conversion -> invoice_pending -> invoice_due
~~~

Eligibility requires verified or checkoutReady, awaiting_payment, unpaid non-invoice order, no administrative block/closure request, matching fingerprint and valid end/deadline dates. Real capture additionally waits for the job start date.

Fingerprint fields include record ID, dates, total/net/tax/discount, product and billing recipient. This detects order changes, independently of HMAC authenticity.

Successful capture conditionally marks the matching job published/promoted/paid and applies requested promotion dates. A changed or disabled job retains the payment attempt with review true and is not published. No automatic refund follows that review state.

### Proposed booking interface

The slot-reservation engine must be built or supplied by Bilvask's chosen booking plugin.

- Reserve capacity atomically before payment, with an allocation ID and expiry.
- Bind the attempt to immutable booking ID, quote version and allocation/hold ID.
- At confirmation, lock booking/allocation state and check the capacity is still reserved.
- If payment arrives after expiry, record the money and route to the owner-approved reallocation or refund procedure.
- On cancellation, release capacity and track provider cancellation/refund separately.
- On rescheduling, acquire replacement capacity atomically and preserve the original appointment if replacement fails.

The source's three-minute job payment lease does not prevent two different bookings from reserving one bay. No hold-expiry, overlapping-resource or rescheduling tests exist in this payment suite.

## 6. Data and recovery

| Collection | Data |
| --- | --- |
| paymentOrders | Business ID, current attempt, method/provider, fingerprint, total and test flag |
| paymentAttempts | Local UUID, stable orderId, jobId, provider reference/merchant, total/currency, status, URL, timestamps, captureRequested, disabled/review/emailPending |
| paymentRefs | Provider/payment ID to attempt mapping |
| paymentLocks | Business ID, token and expiry |
| paymentCallbacks | Latest verified receipt per attempt |
| audit | Selected payment-publication, invoice and refund events |
| outbox | Event key, recipient, rendered message, language, delivery state and metadata |
| tokens/verify | Hashed private token, ownership and expiry |

Capture and invoice emails are separate. Invoice references and optional customer notes are separate fields. Private management links go to the authorized listing contact. Invoice email can use a separate billing recipient and contains no management link.

### Tested protections

The concurrent-checkout fixture creates one transaction. Stable order IDs support recovery after ambiguous creation. captureRequested is persisted before capture, preventing blind repeated capture. Publication uses compare-and-swap. Invoice conversion disables fulfillment before cancelling card attempts. Notification enqueue failures set emailPending and retry without capture. Amount, mode and identity mismatches block fulfillment.

### Recovery limitations requiring attention

- **Refund ambiguity.** Quickpay refund lacks a durable intent/idempotency record. If remote refund succeeds and local update fails, a retry can send another refund because fresh refunded totals are not explicitly checked before requesting it. Add intent persistence and cumulative refund guards.
- **Mapping crash.** Attempt reference and paymentRefs are separate writes. A crash after saving reference can leave an unknown callback. Resume creates the mapping only when reference was absent. Add repair.
- **Capture uncertainty.** Avoiding another capture can leave capture_uncertain for staff investigation.
- **Tick starvation.** Only the first 20 qualifying attempts are scanned, without cursor. Old created/uncertain attempts can delay later ones. Disabled/terminal and some failed records are excluded from reconciliation.
- **Lease expiry.** No renewal or fencing exists for the three-minute lease. Long-running/stale operations need explicit handling.
- **Delivery retries.** The email queue deduplicates enqueue and claims queued rows. Failed deliveries become failed, and a crash may leave sending. The shown sender scans queued only, without an automatic failed/sending recovery policy. Exactly-once external delivery is not guaranteed.
- **Invoice notification.** State is committed before notification. Unlike capture, no invoice emailPending retry flag exists. The invoice event key is per job, which suppresses later confirmations for changed arrangements.
- **Partial writes.** Publication, audit, notification and attempt updates are separate. Specific retries are tested, not atomic execution across all remote/local boundaries.
- **Operation projection.** Any pending operation takes priority, and any positive refunded total projects refunded. General partial capture/refund accounting needs redesign.
- **Creation search.** Order-ID lookup assumes a complete result without pagination handling. Callback API-version header is not checked, and no append-only Quickpay event history is stored.

## 7. Reusable tests and licensing

Run from the package's source directory

~~~sh
node --version
node --test tests/payment-engine.test.mjs
~~~

Use Node.js 24 or later. Built-in crypto, SQLite, Fetch and test modules are sufficient. No npm install or environment credentials are required.

All 18 tests passed. Coverage includes test-card classification, legacy handling, raw-body HMAC, completed-operation state, replay, invalid/failed/pending payments, invoice cancellation and uncertainty, blocked retry, eligibility, activation, future start, parallel checkout, decline retry, real-card mismatch in test mode, request construction, Stripe compatibility and capture-notification retry.

These tests do not prove bank settlement, real Quickpay integration, PHP execution, WordPress permissions, scheduled delivery or booking-capacity correctness.

Replace job-domain rules, publication, hardcoded origins/return paths, shopsystem branding, sender content, catalogue imports and staff/session checks. Original paths remain visible in source and SOURCE-MANIFEST.json. Excerpts have been labeled rather than presented as complete servers.

No LICENSE or COPYING file exists in the inspected archive. The owner requested private adaptation. This package does not establish public redistribution rights. Confirm ownership and applicable terms before external distribution. Runtime and provider terms apply separately.

## 8. WordPress and Simply.com adaptation

Build a dedicated Bilvask plugin containing provider client, verifier, payment repository, booking interface, notification queue and reconciliation worker. Gutenberg and the Extendable child theme should handle presentation.

Use wp_remote_request with TLS verification and explicit errors/timeouts. Register a namespaced callback route accessible to Quickpay without a customer login, then authenticate its body/signature and merchant binding. Staff/customer routes need capability and ownership checks. Read WP_REST_Request::get_body() before JSON decoding. A nonce alone cannot authorize a refund. [WordPress REST endpoints](https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/)

Use InnoDB transactions, unique provider/order references, row versions/locks and intent/event records. Persist intent before a network call and reconcile afterward. Avoid long provider calls inside database transactions. Capacity locking must be owned by the booking engine.

Create separate staff capabilities for viewing, refreshing, invoicing, cancelling authorizations and refunding. Protect secrets outside public content, exports and client scripts. Recover encryption keys separately from database backups.

Confirm Simply.com plan support for PHP/database versions, outbound HTTPS, public REST callbacks, scheduler, secret handling, logs and restores. Standard WP-Cron is traffic-triggered. Use a reliable scheduler for reconciliation and reminders, and ignore expired holds during availability checks even if cleanup is late. [WordPress cron](https://developer.wordpress.org/plugins/cron/)

PHP conversion, MySQL concurrency, booking allocation/expiry/rescheduling, WordPress permissions, mail transport and the recovery improvements above require substantial redevelopment. The supplied JavaScript is implementation reference and executable test material, not an installable WordPress plugin.

## 9. Merchant setup and remaining acceptance tests

Bilvask needs its own merchant account, appropriate acquirer agreement, enabled payment methods, API user/key, merchant private key, sender setup and public callback/return URLs. Confirm capture timing, authorization lifetime, branding and refund policy with the merchant/acquirer. Hosted checkout keeps card entry with Quickpay.

Use official Quickpay test cards and isolated fixtures. Source test_mode handling can reclassify matching official test-card payments after inspection. That branch passes simulations, not a live Bilvask merchant test. Obtain current test-card guidance through Quickpay's account/documentation.

Before live payments verify

1. Merchant/order/amount/currency/mode checks and signed raw callback bodies.
2. Replays, stale callbacks, unknown references, retries and missing browser return.
3. Capture success/rejection and timeout after remote success without duplicate capture.
4. Cancel before/after authorization, uncertain cancellation and late captured payment.
5. Refund success plus timeout/retry without duplicate refund.
6. Parallel checkout and different bookings competing for the last bay.
7. Payment after hold expiry, cancellation during checkout and failed rescheduling.
8. Mail failures/crashes and intended confirmations with correct recipients.
9. Scheduler execution, missed-run detection and restored-state reconciliation.
10. Separately approved live acceptance payment/refund and settlement reconciliation.

Owner decisions include deposit/full/payment-on-arrival, capture timing, invoice eligibility, hold duration, expired-hold recovery, partial refunds, staff permissions, notification channels, languages and accounting.

## Package contents and boundaries

BOOKING-REFERENCE-FOR-BILVASK.md accompanies this document as the proposed booking design. SOURCE-MANIFEST.json records sanitized source hashes. TEST-RESULTS.md records tests executed during this task. The supporting folder preserves relevant original source paths and dependencies. No production database, keys, account values or deployment resources are supplied.


## Companion requirements: Admin, emails and monthly subscriptions

See [ADMIN-EMAIL-SUBSCRIPTIONS-FOR-BILVASK.md](ADMIN-EMAIL-SUBSCRIPTIONS-FOR-BILVASK.md) for the owner-requested WordPress Admin views, order/vehicle identifiers, recurring billing, private management access, customer requests and email templates. Business timeframes are pending the owner shortlist. These are requirements and proposed adaptations, not implemented or tested features. The existing 24-hour management-token pattern is distinct from cancellation notice periods.
