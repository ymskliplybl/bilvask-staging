# Production payment candidate — 0.3.0

Updated 9 December 2026. **0.3.0 installed and test-accepted on staging; production untouched.**
Hosted staging runs 0.3.0 with its current Quickpay credentials and test mode. #202 checkout and controlled January renewal passed; see RELEASE-STATE.md.
Production untouched. No real-money request, account change or publication was performed.
Use the existing Quickpay merchant initially, as Tron instructed; no new account is required for this candidate.

## Explicit profile and release gates

The package supports HTTPS staging1795180219.bilvask.fo as test mode and HTTPS bilvask.fo as production. Other hosts, non-HTTPS/port variants and a mismatched request Host fail closed. Production also requires an explicit deployment-level profile; a database clone cannot switch it on.

During an authorized deployment only, production wp-config.php would contain:

```php
define('BILVASK_SUB_ENVIRONMENT', 'production');
define('BILVASK_SUB_LIVE_PAYMENTS', false); // remain false until approved launch
```

No such constants were written to a hosted site. This example does not authorize deployment.
Only strict boolean true enables live provider mutations and unattended billing.
A separate bilvask_sub_live_checkout_enabled option also controls checkout; disabling new checkout need not end customer management or callback reconciliation. The deployment-level false switch blocks new live provider POST/PUT/capture requests and scheduler processing. Already-submitted charges must still be reconciled; disabling a switch cannot reverse them.

Use the protected gateway settings on the authorized production target to enter the **current account's** API key, account private key and Merchant ID. Live credentials are encrypted under bilvask_sub_live_secrets; staging retains bilvask_sub_secrets. Optional BILVASK_LIVE_API_KEY / BILVASK_LIVE_PRIVATE_KEY / BILVASK_LIVE_MERCHANT_ID constants override the live encrypted values. There is deliberately no fallback from live to BILVASK_TEST_* or staging secret options. Do not send secrets in chat or commit them. No existing keys were read out, rotated, copied or changed in this task.

Admin recipient is bilvask_sub_live_admin, intended info@bilvask.fo, separately configured from the staging Admin option. Live customer mail goes to that subscription's validated address. Staging customer allowlist remains effective. Identification codes and secure links are delivered only to the customer, with redacted staff previews and the existing private-mail logging exclusion. Production removes staging banners and subject prefixes; review any saved custom templates for test wording before release.

## Terms remain a launch gate

Final wording is pending from Tron. No final legal text or privacy consent was invented.
The candidate reads bilvask_sub_live_terms with fields version (nonempty string), text (approved full text, up to 40,000 bytes), approved (true only after owner review). Placeholder/staging drafts are rejected. Integration of the supplied final text/privacy wording and any required consent workflow is still a separate launch requirement; the gate is not proof of legal compliance.

Production checkout requires this reviewed terms object, configured live credentials, the checkout setting and the deployment-level live gate. Initial signup snapshots accepted version/text into the subscription; initial order stores the immutable text, and initial confirmation includes it. Editing current terms cannot replace the accepted copy. Staging keeps its test terms. Until checkout is ready, the live portal displays an availability message and retains the existing-customer secure-link request form.

## Provider and data safeguards

- Mode is strict: test_mode=true in staging, test_mode=false in production; missing/incorrect values cannot mark an authorization/payment accepted. Reference, merchant, type, currency, expected authorization ID and payment amount checks remain.
- Production recurring requests, including manual paths, first GET the stored authorization, verify its ID, merchant/reference/mode and accepted status, then send one persisted recurring attempt. Existing pending/uncertain attempts prevent duplicate submissions. Callback signatures still cover the raw body with account-private-key HMAC SHA256.
- Callback URLs must use the same canonical HTTPS hostname as home_url. A leftover staging siteurl/REST origin blocks the provider request rather than routing a live callback into staging.
- New subscriptions bind environment, canonical origin and merchant ID. Production rejects unmarked legacy/staging records in authentication, provider processing and Admin mutation paths. Staging still supports its historical untagged test records. Copied test tokens cannot create live sessions. Clean test data from the release candidate anyway; this guard is not a cleanup mechanism.
- Changing the Merchant ID blocks existing merchant-bound authorizations. API-key rotation within the same merchant is distinct from moving agreements between companies/accounts. A later new merchant requires explicit migration/re-authorization planning, not blind credential replacement. No intercompany transfer was performed.
- Live scheduler secret/options have their own bilvask_sub_live_cron_* namespace. A copied staging cron URL cannot authorize production. Scheduler cursor/status/errors are environment scoped. Create the production job only as part of approved release; never repoint the staging job at live.

## Validation performed

248 dependency-free simulated contracts pass, including the 201 existing checks plus production release gating, credential separation, raw callback signatures, strict mode/merchant rejection, copied-token/record rejection, customer/Admin mail routing, terms snapshots/durable receipt, full-month renewal without duplicated key handover, idempotency, origin validation and renderer/settings checks.
Plugin PHP syntax checks, payment-return JS contracts, package boundary and git whitespace checks passed. No provider network calls occur in the contract suite. No hosted production profile, real live transaction, real mailbox delivery or production browser flow was tested. Real PR CI has not been run on this local candidate; no merge performed.

## Before publishing

1. Receive and integrate final terms/privacy; review saved email templates and legal entity/sender identity.
2. Reconcile source into existing draft PR, review and pass real CI. Review current merchant's live recurring capability and intended account using read-only checks; live acceptance charges need explicit authorization and an agreed amount.
3. Prepare the approved migration/cleanup and fresh production backup plan. Avoid overwriting production data; follow GO-LIVE-PLAN.md if a full copy is chosen.
4. Provide exact release artifact/hash, configuration and activation plan for Tron's approval. Only then install/configure the target, save current-account credentials securely, generate a fresh live cron secret and perform approved acceptance checks before enabling public checkout/billing.

Reference: Quickpay callback signing and asynchronous delivery https://learn.quickpay.net/tech-talk/api/callback/ ; test-mode identification https://learn.quickpay.net/tech-talk/appendixes/test/ ; recurring API https://learn.quickpay.net/tech-talk/guides/subscriptions/ . Implementation retains the established API v10 flow.
