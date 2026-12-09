# Staging lifecycle acceptance — 9 December 2026

Target: https://staging1795180219.bilvask.fo/ only. Normal subscription plugin 0.2.16. Production and Starvsportal2 source/configuration were not changed. The previously approved alternative test merchant was used without changing its settings. No real card or funds used.

## Method and evidence boundary

A temporary Admin-only, nonce-protected, exact-staging-host QA utility created dedicated artificial records, marked lifecycle_qa=2026-12-09 and bvqa references. Prior-period paid/handed-over state was seeded as a fixture, not claimed as a new verified signup. Test authorization was verified against Quickpay test_mode=true and the saved merchant before use. Source #77 was read and its existing approved test authorization reused without modifying that record.

The utility called the existing Engine::process for one allowlisted fixture under its normal subscription lock. It never invoked tick across other records. A request-local namespaced test clock exercised offsets from 1 December 00:00 WET, without altering server time. Provider callbacks and unrelated requests used real time. Thus this is a staged lifecycle acceptance test, not proof of an unattended cron running for 72 wall-clock hours.

Quickpay's official recurring-rejected Visa test card was authorized through its hosted form. Permitted temporary-decline retries used an explicitly labelled HTTP adapter on the staging database because the documented generic rejection card does not provide our allowlisted insufficient-funds code. Synthetic payment IDs 900000106/111/116 are adapter records, not Quickpay resources. Real and simulated evidence must remain distinct.

## Observed results before fixture cleanup

| Scenario | Evidence | Result |
| --- | --- | --- |
| Real monthly renewal #96 | Order #98, 399.00 DKK incl. MVG 79.80, attempt #99 / btc2704b9031555add, provider 632270439 captured | Paid, active, paid_through/next_due 1 Jan 2027, handover stayed completed. Exactly one receipt #102 accepted. Repeated +0h run made no new attempt/order/receipt or handover. |
| Transient failure #103 (simulated adapter) | Order #105, 399.00 DKK; authorize-shaped completed declines with qp 40000 / aq 40413 | Initial attempt #106; +23h no retry; +24h #111; repeat +24h no extra attempt; +47h no retry; +48h #116; repeat +48h no extra attempt. Still payment_issue at +71h; +72h suspended and disable_pending. One failure mail #108 and suspension mail #122 accepted. |
| Suspension debt pause #103 (simulated adapter) | At +744h (1 Jan 2027), same unpaid order #105, three attempts, consumed=2 | No new January order, debt or attempt. Existing debt retained. Customer Service showed engine-generated disable task; completing it changed only key_action to disabled. |
| Real generic decline #126, before fix | Payment 632270483: test_mode=true, state=rejected, accepted=false, operation recurring, pending=false, qp 40000 / aq 40000 | Exposed terminal recurring failure incorrectly left pending. Initial asynchronous pending was normal, but completed provider rejection remained unclassified. Fixed and reconciled as failed; one attempt retained. |
| Fresh real decline regression #142 | Order #144; attempt #145 / bt7d5c06ccaa26cdab, provider 632270555 | Correctly failed and payment_issue; retry_allowed=false. +24/+48h made no extra attempt. +72h suspended and disable_pending; one failure #147 and suspension #153 mail accepted. |
| Real current-period recovery #142 | After disabling test key, fixture received source #77 approved test authorization; explicit one-off QA recovery charge against existing order #144 | Provider 632270564, attempt #156 / btbed25bc15dbd489f captured 399.00 DKK. Same order became paid, active, paid_through/next_due 1 Jan. Engine generated enable_pending; one receipt #158 accepted, no new handover. |
| Resulting staff tasks | Completed #103 and #126 disable tasks; #142 disable then recovery-enable tasks in Kundatænasta | Financial states remained suspended/unpaid for failures, and active/paid after verified recovery. No hardware operated. Original #53/#42/#31 handovers left untouched. |

## Confirmed fix

Quickpay returned a terminal failed operation named recurring. Engine amount validation/failure classification and Rules::retryAllowed previously recognized only authorize (and capture where applicable). 0.2.16 recognizes recurring as well, keeps genuinely pending responses pending, rejects amount mismatch and retains the conservative qp40000/aq40413-only retry policy. Generic aq40000 is never promoted to a retryable failure.

182 simulated assertions passed, including six regressions for terminal recurring decline, generic rejection, eligible transient code, actual pending operations and amount mismatch. Existing payment-return JS checks pass. Changed PHP and QA utility syntax passed. Normal plugin artifact SHA256 170ecc535ed99619562457b2b80008b6863af4b750b70c52ddc4ce7e546ff1e5; WP Admin visibly replaced 0.2.15 with 0.2.16 successfully. Previous packages retained, no schema migration. Real PR CI/remote synchronization remain pending; no merge.

## Cleanup and remaining limits

All four fixtures #96/#103/#126/#142 were frozen after observations: authorized=false, next_due=0, end set to actual cleanup time and qa_frozen=true. Paid/unpaid orders and attempts retained as evidence. Current fixture fields therefore differ from the pre-cleanup outcomes above. Their nonzero end also prevents an accidentally requested later charge. The temporary utility was deactivated and WordPress showed Activate | Delete for version 0.1.3. It remains installed but inactive; its source is tools/lifecycle-qa/bilvask-lifecycle-qa.php, outside the normal plugin package. No scheduling service or time override remains active. All QA key tasks were cleared; three original handover tasks remain.

Transient retry results are hosted staging/adapter evidence, not three actual Quickpay insufficient-funds transactions. The new recurring-shaped transient response is covered by the unit regressions; the hosted transient run used the earlier authorize-shaped adapter. Mail acceptance was observed, not inbox delivery. Card expiry, persistent cron activation, real concurrency/outage behavior and dedicated Bilvask merchant acceptance remain separate prelaunch work. No global billing run, host-clock change, production deployment, refund or account setting change occurred.

Provider reference: https://learn.quickpay.net/tech-talk/appendixes/test/
