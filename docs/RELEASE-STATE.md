# Subscription staging state — 30 November 2026

## Resume here — current checkpoint, 30 November 2026

This section is the current summary; later sections retain historical evidence.
Update: the alternative account now has a successful first test capture; see the 0.2.7 section below. Dedicated Bilvask-account acceptance remains pending. No further provider
requests, emails, configuration changes or production work were performed to save
this checkpoint.

### Staging status

- Site: https://staging1795180219.bilvask.fo/ ; checkout: /?bilvask-hald=1 ; terms: /solutreytir/ (WordPress page 98).
- Repository: ymskliplybl/bilvask-staging, checkout staging-development, branch codex/monthly-subscriptions, open draft PR #1. Latest application/source commit d93e6affb8ffe3e4f17f3e3f3dcf9ce55f585067 is pushed and plugin 0.2.6 is installed on staging. This documentation checkpoint does not change deployed code.
- Admin workspace has subscription/customer/order/payment views, editable products/discounts, Customer Service tasks, contact submissions, unified email log and editable subscription/contact templates. Existing contact defaults and mail flow remain unchanged.
- Sales terms include the confirmed company details and contractual 14-day unused-subscription withdrawal policy. Footer and checkout link the terms; desktop/mobile navigation nests Dátuvernd and Sølutreytir under Samband. Desktop submenu, mobile hierarchy/link destination, footer and checkout link were checked.
- Current local verification: 120 simulated assertions, changed PHP lint, JavaScript syntax and package boundary passed. These do not prove provider settlement, MySQL concurrency or inbox delivery. New commit CI was not verified: workflow-run lookup returned no runs; earlier CI evidence appears below.
- Previous provider evidence: Tron reports card submission/subscription model working. The last agent-run alternative-account attempt reached Quickpay but stopped at no available payment method. Read-only inspection found Clearhaus subscriptions disabled on that alternative account. Do not treat either result as verification of the new dedicated accounts.
- No production release is authorized. Do not copy the staging database over production or change Starvsportal2. Background email queue remains deferred.

### When the new Quickpay and Clearhaus accounts are ready

1. In protected staging WP Admin, save the matching Quickpay merchant ID, API key and account private key. Never put secrets in this document, repository or chat. Confirm Quickpay/Clearhaus card acquiring and recurring/subscription support are enabled for that merchant and test transactions are allowed. Keep this plugin in test mode and both intended test/Admin notification recipients at info@mediatron.dk unless Tron changes them.
2. Start a fresh artificial subscription and new Quickpay authorization under the new merchant. Do not reuse authorization/payment IDs from Bilvask's earlier or Starvsportal2 merchant. Verify email arrival and email verification, hosted test-card window and return route, signed callback/reconciliation, successful capture and accurate prorated amount/MVG.
3. Confirm capture alone activates entitlement and marks the order paid, while the initial chip-key handover is separately Pending Customer Service. Check exactly one customer receipt and Admin notification, their visible email logs and actual inbox delivery. A browser success redirect alone is not proof of capture.
4. Check a monthly renewal without a duplicate handover task or duplicate charge/mail. Verify first-payment failure stays inactive; temporary renewal failure uses the original +24h/+48h attempts and +72h suspension deadline; invalid/expired credentials need replacement. Check replacement does not itself settle debt and unresolved/in-flight attempts are reconciled before another charge.
5. Check missed scheduler windows without a retry burst, cancellation through the following month's end, no future billing after effective end, old debt retained while suspended months stop new accrual, and cross-month/late captures routed to staff review. Use test data and supported test-only timing; do not alter the host clock or live merchant resources.
6. Configure/verify the persistent server-triggered scheduler before accepting unattended monthly renewals. A manual task run or WordPress visitor traffic is not proof of a functioning schedule. Complete real database concurrency/failure-recovery acceptance where still unverified.

### Before any separately approved live launch

- Review and approve the sales terms for live use, update checkout/versioned consent and confirmation documents consistently, and verify staff can handle unused withdrawal, refunds, immediate termination and chip-key deactivation without the ordinary cancellation notice. The new page/link alone did not implement that workflow or replace the pinned test-terms snapshot.
- Verify notice/price-increase safeguards, discounts and final privacy/payment information; confirm Customer Service handover and manual key disabling/re-enabling procedures.
- Remove or segregate test records, restore approved live settings only with release authorization, and deploy code without overwriting production customer/payment data. Preserve existing tested email behavior.
- Simply's previously displayed staging deletion is 11 December 2026 at 14:11:11 (hosting display time; timezone not independently confirmed). Preserve the staging database/template-part edits and plugin records before expiry or arrange continuation. The Git repository alone does not back up hosted WordPress data. No expiry extension, database export or infrastructure change has been performed here.

## Authorized target

Tron approved the prompt and final proposal and authorized development on Simply
staging in `bilvask-staging`, Quickpay test mode only. Production remains untouched.

## Baseline and deployment

- Isolated checkout: `staging-development/`, remote bilvask-staging.git.
- Main baseline: c48664c, approved documents and existing local WordPress source.
  This is a source snapshot, not a claim that every baseline file matches the host.
- Development branch: codex/monthly-subscriptions.
- Simply confirmed PHP 8.5 and subdomain root `/staging-1795180219`.
- Plugin 0.1.0 installed and activated through staging WP Admin. Activation, Admin
  view and Faroese customer route visibly verified. Manual task ran successfully
  at 2026-11-30T13:56:36Z with no subscriptions present.
- Existing hosted enquiry plugin remains 1.0.2; it was not replaced by the newer
  deferred local source. Theme, production, SMTP settings and contact mail unchanged.
- 0.1.1 package installed successfully via WP plugin replacement and frontend verified: private pages omit analytics hooks; plugin mail
  excluded from WP Mail Logging only while this plugin sends; homepage monthly
  catalogue/CTA integration uses a staging render filter; scheduler cursor persists.
- Checkout remains disabled. No merchant credentials or intended test mailbox have
  been entered by the agent. No real or provider test charges have been made.

## Checks performed

- Official Windows PHP 8.5.13 downloaded and SHA256 checked against vendor metadata;
  runtime stored locally under ignored `.tools/`.
- All subscription PHP files pass syntax checks.
- 75 dependency-free assertions pass, including payment callback replay, live-mode
  rejection, timeout blocking, debt pause, cancellation and date/money boundaries.
- These use simulated WordPress database, gateway and mail adapters, not live
  merchant settlement or a full WordPress concurrency harness.
- Staging 0.1.1: homepage prices/plan links and selected Gull carried into signup; 390px mobile layout inspected; unapproved artificial recipient rejected before signup/mail. No test subscription was created by this check.
- Package boundary checked: only subscription plugin files; no theme, enquiry queue,
  database dump or credentials.

## Pending verification

- Complete Quickpay test configuration through protected WP Admin settings, intended
  test mailbox, hosted checkout/callback/card replacement and actual email delivery.
- Configure and verify five-minute server cron using actual hosting CLI/SSH access;
  plugin activation/manual task is not a persistent server schedule.
- Real MySQL concurrency/failure recovery and remaining full workflow acceptance.
- Finish exact-wording email templates/resend controls and all production legal details.
- Draft PR #1 CI run 46434362820 passed for commit 4ff64bf. Main protected=false, read-only checked; no rules/settings changed. The deployed 0.1.1 ZIP corresponds to the plugin files in that commit (SHA256 690e7bb83a9a3ed74f75a3a1864d153376d9e4bd8f2e01c5f2fd807fed829245).

## Recovery

First install was additive. Deactivation removes plugin routes/actions without deleting
payment/customer records. Previous generated ZIPs are retained locally for code rollback;
no production database restoration or staging-to-production overwrite is authorized.

## Earlier follow-up without Quickpay credentials

Tron confirmed test API credentials are not currently available and authorized continued
customer/Admin and simulated-payment testing. Checkout remains disabled; do not invent
keys or add a simulation backdoor to the deployed payment callback.

- Commit 30236f648297a77b799d34c36e0fc43fafd3c772 fixes provider reconciliation outages
  postponing suspension, fallback captures after termination, scheduler recovery starting
  a late automatic attempt after grace, and form errors replacing the customer's saved PIN.
- Expanded 75-assertion suite includes actual Engine, Front render and Admin handler paths
  with simulated WordPress/HTTP/mail adapters. No real email or payment was sent.
- PR #1 CI run 46437138100 passed for that code commit (PHP syntax, contracts, package).
- Version 0.1.2 ZIP SHA256:
  17db262f5baa8f0e0ea73e1b323bfb1b7198bd7c75a0a8197d9a29f172e80e79.
- Earlier upload attempt was blocked by a timed-out chooser and Windows access denial.
  Resumed successfully on 30 November: WP installer showed 0.1.1 -> 0.1.2, replacement
  completed and installed plugin list verified active Version 0.1.2.
- Browser regression verified: rejected artificial recipient preserves names, plate,
  six-digit code and all three confirmations; no customer record/email/payment created.
- Updated Admin panel verified with checkout unchecked/disabled and empty test settings.
  Manual empty scheduler task completed at 2026-11-30T14:59:19Z (15:59:19 Copenhagen).
  This does not establish automatic hosting cron or a provider integration test.
- Deployed ZIP SHA256 matches the recorded 0.1.2 artifact above, sourced from code
  commit 30236f6. Production and the tested contact-mail flow remain untouched.

## Quickpay test integration — 30 November 2026

- Supersedes the earlier missing-credentials/disabled-checkout status: saved credentials
  are readable and the authenticated read-only Quickpay subscriptions API check passed.
- Deployed plugin 0.1.5 from commit 76a4a232fff96460df338b3f5929d7ca8ba8f3ef.
  ZIP SHA256: 34c917e42c4d489fab1f351c2a2fc3401eb16327c8c8e8bef934517130afb082.
- All 81 local assertions passed. PR CI run 46448593815 completed successfully.
- Staging test checkout enabled. At Tron's instruction, the existing Admin notification
  address is the intended test recipient. Blank test mailbox defaults to that address;
  only operational staff see the prefilled address on the signup form.
- Artificial signup #4 (QPTEST01, Gull) is unverified, with no payment order yet.
  Its verification notification is transport_accepted; inbox arrival is not established.
- Await customer email verification before the hosted official test-card flow. No
  captured test payment or signed provider callback has been verified yet.
- Production, fleet page and existing contact-mail configuration remain untouched.

- Recipient correction: Tron cannot access the original mailbox and authorized info@mediatron.dk. Staging subscription test/customer and Admin notification recipients now use that address (the plugin requires matching intended recipients). Fresh artificial signup #9/QPTEST02/Gull is unverified; its verification email is transport_accepted. Original #4 remains unpaid/unverified. No production mail settings changed.

- Alternative-account retest: Tron confirmed all three credentials saved successfully with matching info@mediatron.dk recipients. Authenticated read-only API check passed again. Fresh signup #18/QPTEST03/Gull created, verification transport accepted. Use this fresh subscription rather than #9, whose authorization was created under the previous merchant. Await email verification in the in-app browser; no hosted card payment/capture/callback verified yet. Production untouched.

- Hosted retest after user verification: #18/QPTEST03 became verified, checkout successfully created/reached a Quickpay subscription window, then Quickpay returned 'No available payment-method for transaction' before showing a card form. No test card submitted, no capture or callback success verified; subscription remains pending_auth. Quickpay Manager requires interactive login in the in-app browser. Account/acquirer configuration remains the blocker to investigate; production untouched.

## Admin workspace — 30 November 2026

- Plugin 0.2.1 installed and browser-verified on Simply staging only; code 6fee4810b26e26375686ce55c282e819a8b0ddee, package SHA256 d84b267971cc7c188de87313809c362613975c3726ba6fa41d87995ec71fdab6.
- 100 simulated assertions, full PHP lint and PR CI run 46469371127 passed.
- Desktop/mobile overview, search, product view, mail history and unchanged-default template save verified. No paid orders or contact records existed; contact capture remains adapter-tested only.
- Detailed capabilities, boundaries and recovery: docs/ADMIN-WORKSPACE.md. Production, Starvsportal2 and existing contact delivery unchanged; no provider test resumed.


## Contact end-to-end test — 30 November 2026

- Authorized test submitted through the staging homepage contact form with info@mediatron.dk, artificial details and reference BV-CONTACT-20261130-A.
- Success response observed. Admin enquiry #25 persisted exact content; completed status and staff note saved successfully.
- WP Mail Logging successful records #18 Admin notification (existing info@bilvask.fo recipient) and #19 customer confirmation (info@mediatron.dk) verified; notification body matched the test reference. Transport acceptance, not inbox delivery.
- No code, SMTP settings, production site or Starvsportal2 changes. Contact templates/delivery unchanged. New subscription Admin email log currently covers subscription messages; contact email evidence is in the existing WP Mail Logging screen.

## Unified contact/subscription email log — 0.2.2

- Installed and verified on Simply staging only, code 3ccd2382a64275d435c5cabb9619e75c34cba769.
- Package SHA256 cc3ab233089414aed923133c4115579570536dd405f9396a5cd8e773f86121dc.
- 107 simulated assertions, full PHP lint, package boundary and real PR CI 46471252585 passed.
- Existing WP Mail Logging contact records are read-only projections; no mail-flow, SMTP, template or enquiry changes. Eight merged rows observed; prior test records #18/#19 visible. Contact source filter, recipient search and preview verified.
- No emails sent/resubmitted. Production untouched. Rollback: retained 0.2.1 plugin ZIP; no schema/data migration.

## Contact template editors — 0.2.5

- Installed on Simply staging only. Deployed code cc5ffeb5f37f5d6a4ae8fc2d5e3fdc476eb9a379.
- ZIP SHA256 15e66d172e9a8d1afb803278b3d62a80f5674f91ddc33472526c8c1559a8ac7d.
- Temporary edited-subject/intro contact test sent via existing form: WP Mail Logging #20/#21, both transport accepted. Date and unconfirmed-booking warning retained. Existing recipients and Reply-To verified.
- Unified history recognizes edited subjects after WordPress/header-storage compatibility fix. First test enquiry was not captured before that fix; normalized-header capture is regression-tested locally. No fabricated history or extra test send.
- Both templates restored to current original wording, saved and preview-verified. No SMTP, recipient, queue, production or Starvsportal2 change.
- Deployed-code PR CI 46473285980 passed; 120 local assertions and full PHP lint passed (including added test-only commit 783eebc).
- Final test-only commit 783eebc PR CI run 46473554946 passed (120 assertions).

## Sales terms page — 30 November 2026

- Created staging WordPress page 98, `https://staging1795180219.bilvask.fo/solutreytir/`, titled Sølutreytir. Publicly viewable on staging, explicitly labelled review draft; not activated as production or checkout terms.
- Assigned existing hosted `bilvask-d-tuvernd` template through the visual editor. It supplies shared header/footer and the document wrapper; its post content supplies its own H1. No template, shared navigation, plugin, email, payment setting or production change was made.
- Source: `wordpress/bilvask-extendable/content/sales-terms.html`, native editable Gutenberg headings, paragraphs, table and linked contents. Twelve sections cover agreed subscription rules, payment failures, cancellation, price protection, key handover, privacy and contact-only services.
- Tron confirmed supplier: Sp/f stv14, V-tal FO566764, Lauritsargøta 7, 100 Tórshavn, Føroyar; +298 716060; info@bilvask.fo. These supersede the provisional details read from GDPR; GDPR itself was not edited.
- Desktop and 390px mobile visual checks passed. One document H1, all contents anchors resolve, mobile document has no horizontal overflow (client/scroll width both 375px after scrollbar); price table and fixed mobile navigation inspected. Viewport reset afterward.
- Withdrawal-rights applicability, deadline and refund wording still require final Faroese legal review before live sales. No assumed EU 14-day period was inserted. References consulted: https://www.bruk.fo/keyp-av-voerum-og-taenastum/nethandil ; https://www.bruk.fo/loggava/brukaraavtalulogin ; https://www.logir.fo/Lov/139-af-29-03-1978-om-visse-forbrugeraftaler-som-sat-i-kraft-ved-anordning-nr-483 .
- No new merchant-account test was run in this task. Save the new matching account credentials in protected staging settings and confirm Quickpay/Clearhaus recurring and test permissions before a fresh test signup; verify capture, callbacks, activation, fulfillment and emails, then renewal/failure/card replacement/cancellation. Persistent server scheduling remains to be verified before launch. Simply staging scheduled expiry remains 11 December 2026.

### Withdrawal section completed for staging review

- Tron directed a 14-day withdrawal right unless the product is used. Section 9 now grants that right contractually for the monthly subscription, counted from agreement, with first wash defined as use. Payment/activation/key collection alone do not exhaust it. Timely unused withdrawal ends the agreement without normal cancellation notice, stops future billing and refunds the purchase; staff handle key deactivation/return.
- Replaced the section placeholder and the banner's pending-withdrawal wording on staging page 98. Full page remains a review draft. Provider/payment/refund automation, checkout acceptance text, email flow and production were not changed by this content edit. Before live use, ensure staff can verify wash use and process withdrawal/refund/termination as a distinct exception, without applying the ordinary notice period.
- Verified the saved frontend section and its cancellation cross-link. Local native-block source updated.
- Legal distinction: Brúkaraumboðið FAQ https://www.bruk.fo/vinnurekandi/ofta-spurt-um-vinnurekandi does not establish a general statutory 14-day online-service right. The enacted Faroese consumer-contract law has specific off-premises service and mail-order goods rules (chapters 3/4); the draft preserves mandatory rights rather than denying every possible statutory withdrawal. The chosen 14-day policy is Bilvask's contractual benefit, not a claim that EU/Danish 14-day legislation automatically applies in the Faroes.

## Terms links and contact submenu — 0.2.6

- Tron approved linking the staging terms page in footer, navigation and subscription checkout. Shared header now uses native Gutenberg Samband submenu with Dátuvernd and Sølutreytir children; shared footer has Sølutreytir before the existing design-reference link. Edits were made to hosted template-part records, not imported over existing pages. Local source parts record the same structural additions while preserving their asset placeholders. Previous hosted content remains in WordPress revisions for rollback.
- Plugin 0.2.6 installed through staging WP Admin replacement. Package SHA256 d522ba06e770cac89da58225b7a2f3e404e4073743b21b8fbed49662ca1689b9. Retained 0.2.5 ZIP supplies code rollback. No data migration.
- Front render includes a same-site Sølutreytir link before signup/checkout content, opening a new tab with noopener/noreferrer. Existing test consent and pinned terms text were not changed; no new signup, email or provider request was made.
- Existing theme mobile navigation flattens desktop links. The staging subscription plugin's presentation integration restores groups from the native desktop submenu after that theme script runs, moving existing cloned links with their handlers intact. Scoped CSS gives a dark desktop submenu and indented mobile group. No whole-theme upload or edit to production resources.
- Desktop submenu verified with both links; mobile drawer at 390px shows both links in an accessible Samband group. Clicking mobile Sølutreytir closes the drawer and loads the correct page. Mobile footer link inspected. Checkout link href/target verified; viewport reset. No cache purge was needed to see current content.
- 120 simulated assertions pass, changed PHP files lint clean, navigation JavaScript syntax and package boundary pass. Existing PR workflow extended with the applicable JS syntax check; no new workflow/dependency/framework or security settings.
- Production, Quickpay configuration, payment lifecycle, test email flow, contact templates and Starvsportal2 remain untouched.

## Read-only Quickpay card-option diagnosis — 30 November 2026

- Re-inspected the signed-in Quickpay Manager account 244644 (Starvsportal) in Chrome. Integration default payment methods is creditcard and Allow test transactions is visibly ON. Clearhaus processing is visibly ON, but Enable subscription is visibly OFF; the UI states that recurring requires a separate Clearhaus agreement.
- Reviewed Bilvask Gateway::checkout: it requests /subscriptions/{id}/link with amount/language/return/cancel/callback URLs and no payment_methods restriction. It supplies Bilvask's callback URL explicitly instead of changing the shared merchant's Starvsportal callback default.
- The disabled recurring capability is the current observed account configuration blocker consistent with the previously reproduced no-available-payment-method error. Initial subscription record creation is successful and is separate from card authorization. No new hosted-link request/card submission/capture was performed in this inspection; existing records were not modified.
- Official sources: https://quickpay.net/helpdesk/acquirers/clearhaus/ explains Clearhaus must activate recurring support on the agreement; https://quickpay.net/helpdesk/test-transactions/ and https://learn.quickpay.net/tech-talk/appendixes/test/ describe official test-card testing. Test cards cannot fix an absent card form. Use official Quickpay test cards only once a supported recurring method is available, and verify test_mode=true in provider data.
- No account toggles, credentials, callbacks, Starvsportal application/configuration, production resources or Bilvask code were changed. Do not enable a shared-account capability under the instruction to keep Starvsportal2 unchanged. Ask the owner/provider to arrange recurring support or use the dedicated Bilvask test merchant before resuming the full card/capture flow.

## First successful Quickpay test capture and return feedback — 0.2.7

- Tron enabled the Clearhaus subscription switch himself and submitted Quickpay's official approved Visa test card through existing subscription #31 / DE12345 / Bronsa. User screenshots show Quickpay subscription 630482063 active and flagged as a test-card authorization. The earlier no-card-option blocker is resolved; the agent made no shared-account setting change.
- Read-only fresh staging Admin inspection confirmed subscription #31 active, paid_through and next_due 1 December 2026 00:00 WET, and separate pending_customer_service handover. Order #37 / November is paid for 9.97 DKK including 1.99 DKK MVG, one attempt, captured provider payment 630488222 (attempt btdddd93ce41e5da39).
- Receipt event receipt:37 and Admin event handover appear in the unified mail log at 30 November 21:43 (site display), both to info@mediatron.dk and transport_accepted. Inbox delivery is not independently verified. No duplicate charge/email was initiated during this inspection. User's browser success redirect alone was not used as payment evidence.
- The initially static return/Admin screenshots preceded the observed paid state; the asynchronous update completed without manual marking paid or manual reconciliation. Customer's continued verified session explains why signup/email verification was not repeated. The agent's in-app browser has a different/expired customer session and does not inherit the user's Edge cookie.
- Plugin 0.2.7 installed on staging via WP Admin replacement. Package SHA256 b63e9da8a4053a03b3eb9b52de82f7c922a712f4e5ce786004301de8655462da. Retain 0.2.6 ZIP for code rollback; no data migration or payment-engine/gateway change.
- Payment return now renders pending, paid, failed, expired-quote or staff-review feedback from server records. Pending return polls authenticated same-origin GET/no-store at 3-second intervals for up to 20 checks, reloads on a final state, and offers manual status refresh. GET status reads do not create/retry charges or resend emails. Script absent-marker/expired session stops polling. Confirmed current coverage is required before showing paid success.
- 125 simulated PHP assertions pass, PHP lint and JS syntax pass. Dependency-free JS checks cover delayed capture, GET-only reads, bounded outages, ended sessions and final results. Existing PR workflow includes the JS test. Staging anonymous return smoke check loads versioned payment-status.js and exposes no subscription status without a session. The new automatic delayed-to-paid feedback was simulated-tested, not replayed through another real checkout; no extra provider transaction was created just to retest it.
- Remaining acceptance: user refresh of existing authenticated return page to see the new success message; later fresh checkout verifies delayed feedback end-to-end. Dedicated Bilvask merchant, renewals/retries/replacement/cancellation, persistent server scheduling and other prelaunch checks remain outstanding. Production, Starvsportal2 application/account settings and existing email flow were untouched by the agent.


## 0.2.8 — clearer customer communication (2026-11-30)

Staging plugin ZIP replacement visibly completed from 0.2.7 to 0.2.8. Artifact SHA256: 85bc20d34c7bb266079c20726050c6ddf06ec7c8fd1670e2874f592835ec2744. Prior 0.2.7 ZIP remains available for code rollback; no database migration. Production and Starvsportal2 source/configuration unchanged.

- Paid checkout replay returns the payment result under the subscription lock, without initiating another authorization or charge. Prominent server-rendered result shown for active subscriptions, not only provider returns.
- Signup now replaces the form with a distinct check-email panel, explicitly explaining that payment and activation are not complete. Customer key-handover wording no longer displays the internal English task label.
- Subscription template editor now displays editable event-specific subjects, introductions and closing text. Existing custom templates are preserved; untouched legacy wrappers use the new defaults. Mandatory message facts, deadlines and private links remain protected. Contact templates and transport unchanged.
- Fresh Gull signup QPTEST28 created subscription #53. Verification email to info@mediatron.dk displayed transport_accepted in Admin log; no inbox-delivery claim. Browser check confirmed new pending-email panel and real editable template wording.
- Fresh payment, automatic success-page transition, paid Admin record and receipt/handover emails remain PENDING user email verification in IAB. Do not claim this new checkout passed.


## 0.2.9 — subscription email presentation (2026-11-30)

Staging WP Admin replacement visibly succeeded, 0.2.8 → 0.2.9. ZIP SHA256 9f33adf47fb8019fc2759ea1a398e1e6fccdf9dbfa4f7a31252a3d87e34c3a65. Prior ZIP is retained for code rollback; no database migration.

- Per-message HTML delivery with inline Arial typography, 600px responsive table layout, heading, staging banner, own-site action buttons and company/contact footer; plaintext AltBody scoped to the synchronous send. No remote images or tracking. Edited text is escaped. SMTP, recipients, event timing/deduplication, contact emails and payment logic unchanged.
- Receipt no longer appends unfinished internal Markdown terms; includes cancellation summary and staging Sølutreytir link. Customer template wording remains editable; essential facts/links preserved. HTML and text previews available in Admin, with sandboxed HTML preview.
- 131 simulated assertions and existing JS payment-return checks pass. Browser observed new Admin guidance and formatted verification-email preview, including narrow/mobile viewport. Actual inbox rendering and multipart delivery remain unverified; no new email was sent in this presentation update.
- QPTEST28 #53 remains unverified. Previously logged verification email accepted at 30 November 22:05 Atlantic/Faroe (23:05 Europe/Copenhagen); transport acceptance is not inbox delivery. Fresh checkout payment test remains pending. Production and Starvsportal2 source/configuration untouched.


## 0.2.10 — targeted verification resend (2026-11-30)

Installed staging-only plugin through WP Admin ZIP replacement; package SHA256 4ef4879030539f402bfe0a08342253a95ac089eb6dab79039fcce9ab23a98508. Prior 0.2.9 ZIP retained; no database migration. Admin/Editor nonce-protected per-subscription resend for unverified subscriptions only, approved test-recipient enforcement and rate limit of three per hour. Generates a new secure verification link without creating a signup, activating entitlement, requesting payment or emailing other subscriptions. Existing links remain subject to normal expiry/single-use rules.

User explicitly requested QPTEST28 resend to info@mediatron.dk. Clicked once for #53. Email log increased from 17 to 18 entries; verify:e4d279cd9417e357 recorded transport_accepted at 30 November 22:52 Atlantic/Faroe (23:52 Europe/Copenhagen). Logged redacted body confirms Gull / QPTEST28 and pending-payment instructions. Improved HTML layout used by send path; actual inbox rendering/delivery awaits user confirmation. 134 simulated assertions passed. No provider request, payment or production/Starvsportal2 change.


## 0.2.11 — verified/unpaid checkout clarity (2026-12-01)

Installed staging-only through WP Admin ZIP replacement, visibly 0.2.10 → 0.2.11. Package SHA256 9b2be36bb4b03b87e50fbd58c49c1b6b03cec9a98e6d7224f58a8e2bbedcd293. Prior ZIP retained for code rollback; no database migration.

Verified/pending initial checkout now explicitly states email verification succeeded but payment and activation remain incomplete. Valid quotes offer “Gjald og virkja test-haldið í Quickpay”; expired quotes suppress obsolete amount/date details and require “Dagfør prís og halt fram til gjald” before accepting a new quote. Customer card replacement/cancellation/PIN-management controls appear only after a captured paid period exists; previously activated subscribers retain recovery and cancellation options when suspended/payment_issue. Forged initial card/cancel POSTs are rejected. No authorization/capture logic or emails changed.

140 simulated PHP assertions and existing JS payment-return checks pass, including initial/active controls, expired quote and hidden-action guards. Staging anonymous customer route loads; Admin #53 still verified/not_due with no payment. Actual QPTEST28 authenticated UI screenshot remains unverified because customer session is in external browser; Chrome automation inventory mismatch remains unresolved. No test charge submitted. Production and Starvsportal2 unchanged.

Tron approved the received 0.2.9 HTML verification email design: preserve its typography, spacing, green header, clear button and contact/footer structure as the subscription email standard.


## 0.2.12 — expired/used email-link recovery (2026-12-01)

Staging WP Admin replacement visibly succeeded, 0.2.11 → 0.2.12. ZIP SHA256 aa2b4f67186dc5acf0c3ecd0a3a64c7e46740ce8178a9c0af71b36b76b6849ca. Prior ZIP retained for code rollback; no DB migration.

Expired, used, malformed and unknown link pages show recovery instead of the invalid Halt fram action. POST/CSRF-protected recovery resolves only an existing matching verify/access token to its stored recipient, rate limited per IP (8/hour) and subscription (3/hour). No customer email/identity exposed; generic request acknowledgement. Unknown or wrong-purpose tokens cannot send mail. No GET sends, sessions, activation or provider requests. Unverified subscribers receive verification links; already verified subscribers receive one-use access links. Approved HTML layout and private log redaction retained.

149 simulated assertions plus payment-return JS checks passed. Browser visited QPTEST28's previously used verification link: observed recovery button, clicked once, observed check-email acknowledgement. Admin log showed QPTEST28 access event access:a2d9ca94441f0069, transport_accepted, 30 Nov 23:06 Atlantic/Faroe (1 Dec 00:06 Europe/Copenhagen). Another distinct access event access:c53e57c27e6f37ea was also present that minute; only one recovery click was issued by the agent. Body preview confirmed Gull / QPTEST28 and secure link hidden. Inbox delivery not independently verified. Checkout payment remains pending; no charge submitted. Production, Starvsportal2 and contact email flow unchanged.


## 0.2.13 — unified asynchronous payment/card return (2026-12-01)

User confirmed recovery/baby-step flow works, then supplied pending-return screenshot showing contradictory payment-missing panel and repeated checkout; manual refresh showed active success. Before editing, Admin independently confirmed #53 QPTEST28 active, paid_through/next_due 2026-12-01 00:00 WET, pending_customer_service. Order #72 (2026-11) 14.97 DKK inclusive MVG 2.99, paid in one attempt; attempt btda1db9a343644367 captured, provider payment 630510148. Receipt:72 and handover accepted to info@mediatron.dk at 30 Nov 23:13 Atlantic/Faroe (1 Dec 00:13 Europe/Copenhagen). Receipt preview confirmed correct plan/plate/amount/next bill/key instructions, terms link and redacted management link; inbox delivery not independently verified. No reconciliation/force-paid action was used.

Installed staging-only through WP Admin replacement, 0.2.12 → 0.2.13; ZIP SHA256 ecb58f4eec3e45751be311c8a520503ddf8c6ce88de1106f2bf0915642b4abe6. Prior ZIP retained, no DB migration.

- Payment return no longer renders the initial payment-missing panel/quote/checkout controls alongside waiting confirmation. Pending result hides repeat payment/card actions. Financial entitlement remains provider-confirmed.
- Poll immediately (previously first check at +3s), bounded 60 checks (previously 20), timeout hung fetch after 10s, cache-busting same-origin GET/no-store, pageshow/visibility wakeups and concurrency guard. Replace the whole main element with authenticated confirmed HTML instead of reloading, so stale copy and controls disappear together. Require matching subscription identity; stop safely for session expiry/identity changes. No provider calls, charge attempts, email sends or state mutation from polling. Exact cause of the earlier browser's missed refresh was not established; old timing/window and reload behavior are now addressed.
- Card replacement links use a distinct resource-bound return query. Pending replacement stays pending; confirmed stored gateway identity renders card-updated confirmation, explicitly not a new payment receipt. Unmatched identity goes to review. Billing/payment execution and retry policies unchanged.
- 155 PHP assertions and expanded JS contract checks pass (immediate/late confirmation, whole-page replacement, card result, no writes, cache bypass, lifecycle handlers, session identity, bounded outages). Staging anonymous return route loads the versioned 0.2.13 script with no logged JS errors and no private subscription data. New delayed-to-confirmed behavior tested with simulated adapters; no extra Quickpay transaction was initiated to replay it live. Production, Starvsportal2 source/configuration, approved email layout and contact flow unchanged.


## Fresh return-page acceptance test started (2026-12-01)

User authorized a fresh Quickpay test-card checkout on 0.2.13. Agent submitted one new Silvur signup QPTEST29 / Return Test / info@mediatron.dk in IAB tab 24. Admin subscription #77, reference bs7a14216950ab38f2, unverified with no paid period or handover. Verification mail log now 23 entries; #77 verify transport_accepted at 30 Nov 23:31 Atlantic/Faroe (1 Dec 00:31 Europe/Copenhagen). No card authorization/payment yet. Waiting for user to open verification link and click Halt fram in IAB (not external Edge/Chrome) so the agent can observe the real automatic pending-to-confirmed transition in the same authenticated browser. This was the starting baseline; the completed result is recorded in the later QPTEST29 acceptance section. No source/deployment changes in this test turn; production and Starvsportal2 unchanged.


## QPTEST29 live test-card acceptance — PASS (2026-12-01)

Completed the fresh customer flow on staging plugin 0.2.13 in IAB tab 14. User supplied the verification link; agent clicked Halt fram and observed Silvur / QPTEST29, email verified / unpaid, a 13.30 DKK quote, consent checkbox and payment action without pre-activation card/cancellation controls. Submitted the official approved Quickpay Visa test card (no real card) through the provider window for reference bs7a14216950ab38f2. Merchant branding remains the authorized alternative Starvsportal test merchant; no merchant/account settings or Starvsportal source changed.

Observed provider redirect to payment=return, displaying one waiting-confirmation panel, status waiting for Quickpay, and no contradictory payment-missing panel, quote or repeat-payment button. The agent did not reload this customer tab, click the manual status link or invoke reconciliation. While waiting, Admin initially remained pending_auth with no charge order, so the intermediate wait reflected actual backend state rather than a false browser success. Later, the same untouched customer return tab automatically displayed “Títt vaskihald er virkið” and confirmed payment text, paid order and key-collection next step. Screenshot and accessibility state both confirmed success and removal of pending/unpaid messaging. Automatic pending-to-success acceptance passed; exact callback/transition latency was not instrumented.

Admin independently confirmed subscription #77 active, paid_through/next_due 2026-12-01 00:00 WET, pending_customer_service. Order #83 / 2026-11: 13.30 DKK including MVG 2.66, paid, one attempt. Attempt bt5891e04e0a1585f8 captured, provider payment 630516797. No manual paid/activation/reconcile action used.

Mail log increased from 23 to 25 entries: exactly one receipt:83 (“Gjaldið er móttikið · Silvur”) and one handover (“Lykil at avgreiða · QPTEST29”), both transport_accepted to info@mediatron.dk at 30 Nov 23:35 Atlantic/Faroe (1 Dec 00:35 Europe/Copenhagen). Receipt preview confirmed correct plan, plate, 13.30 total, 2.66 MVG, covered day, next regular 399 DKK renewal, collection wording and terms/secure management links with token redaction in Admin. Inbox delivery/rendering not independently verified in this acceptance test.

No new source/deployment changes were needed for this test. Production, Starvsportal2 source/configuration, recipient settings and established email flow unchanged. Dedicated Bilvask merchant and broader renewal/retry/replacement/cancellation/server-scheduling acceptance remain separate prelaunch work.
