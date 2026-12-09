# Bilvask.fo release preparation — 9 December 2026

Status: HOLD — 0.3.0 test-accepted on staging; live activation, final manual setup and migration remain unexecuted. Current owner-directed section at the end supersedes historical preparation items.
Target: https://bilvask.fo/. Production untouched. No publishing, cloning, live configuration, live payments or production cron changes authorized until Tron explicitly approves a concrete release.

## Owner decisions and inputs

| Item | Confirmed decision / outstanding input |
| --- | --- |
| Dedicated Bilvask Quickpay/Clearhaus | Tron accepts the current merchant for initial launch and will handle intercompany settlement himself. Dedicated Bilvask accounts are not ready and are a later credential migration, not an owner-imposed launch prerequisite. Keep current credentials; enter replacements securely when ready. Provider live recurring capability and intended live merchant/mode still need validation; do not infer contractual approval or transfer funds. |
| Live support/Admin email | info@bilvask.fo; Tron confirms access now works. Staging test recipient stays info@mediatron.dk. |
| Terms and privacy | Tron says approved final wording exists and will provide it. Await full final text, effective/version date and approved privacy page text/link. Reconcile legal entity/V-number/address/support details against it; do not infer approval from the existing email footer. Current deployed terms.txt remains an unapproved test draft with placeholders. |
| Staging deadline | Tron handles Simply directly. Still recorded as 11 December 2026 14:11:11; no extension confirmed. Need outcome/new date when available to schedule work. |
| Publishing | Final explicit approval only after a concrete reviewed candidate and final release report. No launch date inferred. |

Already approved, do not reopen without a reason: Bronsa 299 / Silvur 399 / Gull 449 DKK incl. 25% MVG; prorated first month, first-of-month renewals; cancellation through next calendar month end; automatic activation only after captured payment; +24/+48 permitted retries and +72h suspension; no new debt while suspended; manual physical-key tasks; no customer password accounts; six-digit car-wash code emailed for reference.

## Engineering work before a releasable candidate

1. Implement explicit, fail-closed staging/production configuration. Current Gateway::staging(), main bootstrap/activation, Front and Cron deliberately reject bilvask.fo. Production must remain disabled until configuration and launch approval; never make it live by just deleting guards.
2. Select/validate the intended merchant and mode on every authorization/payment/callback and recurring precheck. Current Gateway and Engine unattended path require test_mode=true and BILVASK_TEST_* / encrypted test options. Production must reject test resources, staging must reject live resources; shared code must preserve amount/reference/currency/merchant validation and uncertain-charge reconciliation/idempotency.
3. Prepare independent live checkout enablement, recipient configuration, signed callback/return URLs and scheduler configuration. The current mail allowlist intentionally permits only the staging test recipient; it cannot ship as a live customer rule. Remove customer-facing TEST labels only through the reviewed production profile. Keep staging labels and restrictions effective.
4. Install approved terms/privacy wording in the appropriate editable WordPress sources and checkout. Snapshot the accepted full immutable terms/version with the first agreement and supply a durable copy in the initial confirmation. Current orders store a draft version identifier and receipts link to an editable terms URL: that does not complete this requirement. Implement any approved withdrawal/refund/consent workflow that is absent; do not invent its legal terms.
5. Reconcile complete current source into the existing codex/monthly-subscriptions PR; review the focused diff, run existing PHP/contracts/JS/package checks and verify real PR CI before merging. Existing CI can be reused. No new framework/scanner/workflow is required. Current head ded0e15, latest changes are local/uncommitted; 0.2.20 deployed via ZIP. No claim that current head has passing remote CI.

## Current evidence and remaining acceptance

Staging 0.2.19: 198 simulated assertions, plugin PHP lint and package boundary check passed. Signup #196 / CODE001 creates an unverified, unpaid test subscription with no orders; verification mail to info@mediatron.dk was transport accepted, and staff preview redacts the identification code. Customer inbox receipt and real browser code-change email still need confirmation. Code-change financial invariance is covered by simulated tests.

Earlier Quickpay test evidence: actual initial/monthly captured payments, generic recurring decline, suspension and key tasks; eligible retry calendar boundaries tested with explicit adapters and controlled clock. Simply staging job 98229 also performed a genuine unattended test retry capture and suspension, HTTP 200 / zero errors. These do not replace dedicated merchant/card/callback acceptance or a real elapsed monthly/72h lifecycle.

Before release, run dedicated Bilvask merchant test-mode signup -> verification -> hosted payment -> signed callback/capture -> active subscription -> receipt -> initial key handover; card change, cancellation, permitted retry/suspension and key enable/disable invariance. Confirm live mailbox inbox delivery/branding and live sender alignment without changing the existing tested contact flow. Production-mode mismatch/replay/idempotency tests can be simulated offline; any real-money acceptance requires explicit authorization and an agreed amount/refund plan.

## Migration plan for approval

- Prefer deploying reviewed code and explicit settings/content changes while preserving production data. A full Simply staging-to-production copy overwrites the production database, users, content and settings. It is not a routine code release.
- If Tron still chooses the full-copy route, first inventory production changes since 20 November clone and reconcile them, take a fresh production files/database backup under release approval, and prepare cleanup on an isolated candidate. Preserve the existing live enquiry/mail flow and fleet page.
- Remove all artificial subscription/order/attempt/token/mail/audit fixtures, provider test IDs, saved test credentials/allowlists and temporary QA/backup utilities from the release candidate with an explicit reviewed cleanup plan. Do not delete operational evidence from current staging during preparation. Existing #4/#9/#18/#31/#42/#53/#77 plus marked lifecycle fixtures and #196 are test data, not customers to migrate or charge.
- Confirm target WordPress salts before carrying encrypted settings: a salt change makes current encrypted settings unreadable. Enter intended live credentials securely; do not copy alternative merchant secrets into production.
- Create a fresh private pre-release candidate backup after cleanup/configuration. Current recovery kit is a historical 0.2.18 DB/content snapshot with 0.2.19 code overlay; it is not a cleaned launch image. No isolated restore tested.
- Configure independent production cron only during approved release; never repoint staging cron to live. Keep checkout/billing disabled until hostname, merchant, callbacks, mail, terms and cleanup checks pass. Avoid two environments billing the same resources.
- Final review shows exact artifact/hash, diff and CI results, content/settings migration, cleanup counts, launch switch, backup/rollback steps and unresolved risks. Request publishing approval then; preparation is not approval.

## Release execution and rollback (not yet authorized)

After approval: perform named backup, apply approved migration, verify TLS/URLs/portal/Admin/terms/contact/fleet, then explicitly enable intended checkout/scheduler. Check first scheduler response and provider reconciliation. No silent live test charges.

On an incident: disable only subscription checkout/billing through the approved production control and investigate; retain callback reconciliation for already-submitted charges. Code rollback does not undo provider charges. Once real customer/payment records exist, do not restore an older whole database over them; preserve and reconcile records first. Releasing is a separate task.

## References

- docs/RELEASE-STATE.md, docs/LIFECYCLE-ACCEPTANCE.md, docs/STAGING-CRON.md.
- Recovery kit: C:/Users/skaal/OneDrive/Documents/ChatGPT/Bilvask.fo/staging-development/artifacts/staging-backup-2026-12-09; see RESTORE.md and verification.json.
- Original approved business scope: ../BILVASK-BOOKING-PROMPT.md. Current final terms from Tron will supersede draft legal wording.

## Admin update / merchant decision — 9 December

Staging subscription Admin notification mailbox saved as info@bilvask.fo and customer test mailbox kept at info@mediatron.dk, visually verified after reload. 0.2.20 removes the same-mailbox restriction and keeps each audience explicitly restricted to its own configured address. 201 simulated assertions pass. Quickpay credentials, production and global WordPress/contact email settings untouched. No new Admin test email sent. Current merchant accepted by Tron pending later replacement; no live mode enabled by this decision.

## Payment candidate 0.3.0 — prepared locally

Production-capable payment implementation and 248 simulated contracts are complete locally; see PRODUCTION-PAYMENTS.md for exact controls and remaining real acceptance. Not installed or published. Hosted staging stays 0.2.20. Final terms/privacy remain pending, real PR CI and provider live acceptance remain unverified. Earlier engineering checklist is historical planning; the candidate implements explicit profile/merchant/mode/mail/cron/data-binding and durable initial terms support, but does not complete legal/privacy integration or migration cleanup.

## Current owner-directed launch preparation — 9 December 2026

0.3.0 is installed/test-accepted on staging. Final terms/privacy and the launch merchant credentials will be installed manually by Tron later. Do not treat either as completed or enable live checkout before they are configured. Tron accepts the host's automatic 24-hour production backup; agent has not verified its latest timestamp or restore.

Authorized staging cleanup completed: 15 known artificial subscriptions and 190 related subscription/order/attempt/token/mail/event records moved to recoverable qa_archived rows; their original rows are saved in private non-autoload option bilvask_qa_archive_030. Hald and Kundatænasta show zero records. Enquiries, products, templates, credentials and contact flow unchanged. Existing Lifecycle QA updated to 0.1.6 for guarded archive/restore and then deactivated. The fresh 01:17 pre-cleanup database remains in the verified recovery kit. Archive/restore is a staging rollback aid, not production data: exclude qa_archived rows and bilvask_qa_archive_030 from the final release candidate. No hard deletion or provider cancellation/refund occurred.

URL preparation: the runtime source has exactly one staging hostname reference, the deliberate Gateway::staging guard. Customer links, payment returns/callbacks, REST endpoints and terms links derive from home_url/rest_url. On the approved target set WordPress home and siteurl to https://bilvask.fo and perform a serialization-safe staging-origin to live-origin search/replace in copied CMS content/settings, including navigation, media and block/template data; inspect dry-run counts first. Do NOT change the currently running staging home/siteurl, callback origin, staging-only guard or Simply staging cron URL to live. Staging-to-live copying and this target-only URL operation remain unexecuted because production is on hold.

Source is being synchronized to the existing codex/monthly-subscriptions branch / draft PR #1. Do not deploy the repository wholesale into public_html: only the reviewed WordPress plugin/theme artifacts belong in the site, not tests/docs/artifacts or the QA utility. Git source synchronization is not publishing or approval to merge/deploy. Checkout/renewal/code email evidence is completed as recorded; same-browser return, replacement/cancellation and changed-code inbox delivery were not all repeated in the #202 run.
