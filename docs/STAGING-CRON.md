# Simply staging cron

Prepared and configured 9 December 2026. **Unattended scheduled run verified**; exact evidence below.

- Normal plugin: 0.2.18, artifact SHA256 e7fd64108a1d5e3c2c067058cac94d0aefc7a65e5ec50541cea41b0fb5f4aa40. WP Admin visibly replaced 0.2.16 → 0.2.17 → 0.2.18.
- Hosting job: 98229, staging1795180219.bilvask.fo only, */5 * * * *, Europe/Copenhagen. Direct HTTPS REST URL; no redirect. Secret deliberately omitted.
- Production job 87781 remains http://bilvask.fo/wp-cron.php?doing_wp_cron, 4 * * * *, Europe/Copenhagen; not edited.
- Setup: Bilvask hald → Uppseting → Stovna / endurnýggja cron-slóð. URL appears once; store it in Simply Website → Cron jobs. Rotation invalidates the previously configured URL. Óvirkja cron-atgongd is the emergency stop; also disable/delete only hosting job 98229 when retiring staging.
- Missing-secret request independently returned rest_forbidden / HTTP 401. No authorized manual HTTP request or manual scheduler run was used for this acceptance.
- 191 simulated assertions and existing payment-return checks pass. Tests cover generated/hash-only/rotated/disabled secret, no-store run diagnostics, frozen-record skip and refusal of a live authorization before recurring POST.

## Unattended acceptance fixtures

Dedicated #167 (cron_retry) and #171 (cron_suspend), source artificial #77, seeded through temporary Admin-only utility 0.1.4 with explicitly artificial existing failed renewal state. There is no forged provider response/callback or fake capture in these fixtures. #167 has a seeded eligible prior failure and a +24h deadline about one minute after creation; the scheduled retry will use actual Quickpay test authorization. #171 has a seeded unpaid order reaching +72h about one minute after creation; cron should suspend and create a disable task without charging. No virtual clock for these runs. The global scheduler may legitimately suspend older overdue staging test records; production is excluded by hostname.

- #167 order #168, 399 DKK incl. MVG 79.80, seeded attempt #169 (not a Quickpay transaction). due 1796686613, attempts=1, retry_allowed=true.
- #171 order #172, 399 DKK incl. MVG 79.80, seeded attempt #173 (not a Quickpay transaction). due 1796513814, attempts=1, retry_allowed=false.

## Actual unattended result

Simply reported job 98229 started/finished 2026-12-08T23:41:12Z (9 Dec 00:41:12 Europe/Copenhagen), HTTP 200, duration 0.83791 seconds, no error message. WordPress independently showed the identical last HTTP/last successful timestamp, HTTP 200 and zero errors. No authorized manual HTTP request, manual Run button or QA Process action was used to obtain this result. The first dispatch followed the 00:40 configured boundary by about 72 seconds; do not promise execution at the exact second.

- #167 automatically retried order #168: consumed=1, attempts=2 including the seeded failed attempt, new real attempt #187 / bt7332665e50b3ec67, Quickpay payment 632271106 captured 399.00 DKK in test mode. paid_at=1796773273 (23:41:13Z), state active, paid_through/next_due 1 Jan 2027, handover stayed completed. Exactly one renewal receipt #191 was transport_accepted. The prior failure was fixture-seeded, not a real insufficient-funds payment; the scheduled retry/capture was real Quickpay test mode.
- #171 automatically suspended at its +72h deadline: order #172 remained unpaid 399.00 DKK, consumed=0, attempts=1 (seeded only), no additional provider attempt. Suspension mail #189 was transport_accepted and key_action became disable_pending. Kundatænasta showed the generated task; manually completing it removed it from the queue, set physical key disabled and left financial state suspended/unpaid. No physical hardware operated.
- Original overdue staging test subscriptions were also eligible for the existing overdue-period suspension policy; no global test-clock change, forced mark-paid action, catch-up charge or production change was used. Frozen lifecycle QA records were excluded from scans.

## Cleanup and operating limits

#167/#171 were frozen after acceptance (authorized=false, next_due=0, end set to cleanup time, qa_frozen=true); historical order/attempt/mail evidence retained. Temporary QA utility version 0.1.4 was deactivated and WordPress showed Activate | Delete. Normal 0.2.18 remains active with cron enabled. The production hourly job was neither edited nor invoked; read-only inventory confirmed it remained unchanged. Secret cleared from the browser automation variable and omitted from this repository.

The unattended request proves the hosting-to-WordPress trigger and real-clock due retry/suspension processing. It does not claim that a real calendar-month boundary or 72 full wall-clock hours elapsed during this acceptance; those time rules have separate lifecycle/adapter tests (LIFECYCLE-ACCEPTANCE.md). Existing engine monthly creation is run by the same tick, and successful real monthly renewal was previously verified. No persistent monitoring/notification service was added; Admin status flags a last success older than 15 minutes only when viewed. Check Simply last-run HTTP status and Uppseting for failures. Re-run acceptance after any credential/merchant/hosting change. Staging preservation/extension is still separate: previously displayed expiry 11 Dec 2026 14:11:11, timezone not independently confirmed.

