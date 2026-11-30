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
- 0.1.1 package prepared for update: private pages omit analytics hooks; plugin mail
  excluded from WP Mail Logging only while this plugin sends; homepage monthly
  catalogue/CTA integration uses a staging render filter; scheduler cursor persists.
- Checkout remains disabled. No merchant credentials or intended test mailbox have
  been entered by the agent. No real or provider test charges have been made.

## Checks performed

- Official Windows PHP 8.5.13 downloaded and SHA256 checked against vendor metadata;
  runtime stored locally under ignored `.tools/`.
- All subscription PHP files pass syntax checks.
- 40 dependency-free assertions pass, including payment callback replay, live-mode
  rejection, timeout blocking, debt pause, cancellation and date/money boundaries.
- These use simulated WordPress database, gateway and mail adapters, not live
  merchant settlement or a full WordPress concurrency harness.
- Package boundary checked: only subscription plugin files; no theme, enquiry queue,
  database dump or credentials.

## Pending verification

- Complete Quickpay test configuration through protected WP Admin settings, intended
  test mailbox, hosted checkout/callback/card replacement and actual email delivery.
- Configure and verify five-minute server cron using actual hosting CLI/SSH access;
  plugin activation/manual task is not a persistent server schedule.
- Real MySQL concurrency/failure recovery and remaining full workflow acceptance.
- Finish exact-wording email templates/resend controls and all production legal details.
- PR CI and actual staged package version correspondence will be recorded after runs.

## Recovery

First install was additive. Deactivation removes plugin routes/actions without deleting
payment/customer records. Previous generated ZIPs are retained locally for code rollback;
no production database restoration or staging-to-production overwrite is authorized.
