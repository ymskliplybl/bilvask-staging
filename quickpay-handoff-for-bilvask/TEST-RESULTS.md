# Local verification — 20 November 2026

Command from this package directory:

```sh
cd source
node --test tests/payment-engine.test.mjs
```

Result: **18 passed, 0 failed, 0 skipped**. Node.js 24 or newer is required for the built-in SQLite module; no npm installation is needed.

The suite exercises raw-body HMAC verification, completed-operation state projection, checkout/capture, replay protection, mismatched payments, invoice cancellation, uncertain cancellation, eligibility guards, future starts, concurrent checkout, declines/retries, test/live isolation, adapter amount/callback construction, Stripe compatibility and payment notification enqueue recovery.

These are local fixture tests with in-memory SQLite and simulated provider responses. No Quickpay account, live payment, callback delivery, acquirer settlement, WordPress plugin, MySQL concurrency or booking-capacity system was tested. The reference documents unresolved recovery risks and the acceptance work still required.

The source and both documents are a reference package only. Neither running application was changed.
