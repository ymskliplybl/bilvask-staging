# Subscription staging state — 30 November 2026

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
