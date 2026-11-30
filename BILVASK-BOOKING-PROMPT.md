# Bilvask monthly subscriptions — complete project prompt

**Authorization update — 30 November 2026:** Tron approved this prompt and the attached final proposal and authorized development on Simply staging in bilvask-staging using Quickpay test mode. Earlier awaiting-approval/hold wording below describes the proposal history and is superseded for staging development only. Production publishing remains on hold. See release-state notes for actual verification.

Prepared for Tron's approval, 30 November 2026. This replaces the earlier booking-system scope. Keep this filename for existing links. No implementation or production release is authorized by saving this proposal.

## 1. Assignment and scope

Develop Bilvask.fo's monthly machine-wash subscription system as its own WordPress plugin on Simply.com staging. It must connect the existing product comparison to Quickpay recurring payments and a practical Admin panel inside WP Admin.

Work in the confirmed Bilvask.fo project folder. Preserve the existing WordPress/Gutenberg/Extendable child theme, Faroese branding, shared header/footer, mobile navigation and tested contact-form/email flow. Reuse established components and source patterns before introducing alternatives. Do not redesign unrelated sections or introduce another framework/commerce platform by default.

First release covers three monthly subscriptions only. Confirmed activation is automatic after successful captured payment; staff approval is for exceptions only. Initial purchase fulfillment is separately marked Pending Customer Service for chip-key handover and operating instructions. Monthly renewals remain automatic. Bilrøkt (previously 1,499 kr. incl. VAT), flight-service Bilrøkt and other general requests continue through the contact form and customer-service phone. Single machine washes are bought on site. No appointment calendar, booking availability, parking/flight allocation, online Bilrøkt checkout or fleet-pricing changes. Preserve /floti/.

## 2. Environment, repository and authorization

- Production: https://bilvask.fo/ on Simply.com. Publishing remains on hold until Tron explicitly approves it.
- Development/test staging: https://staging1795180219.bilvask.fo/ . Use HTTPS for login and customer/payment operations; login endpoint is https://staging1795180219.bilvask.fo/wp-login.php. Do not assume staging.bilvask.fo is an alias.
- Simply staging was scheduled for deletion December 11, 2026 at 14:11:11. Plan work accordingly and confirm its availability when authorized implementation starts. Do not renew, clone or publish without applicable authorization.
- Target repository: https://github.com/ymskliplybl/bilvask-staging.git . Read-only remote check November 30 succeeded but advertised no HEAD/main refs; it appears uninitialized. Do not claim write permission or a configured CI pipeline has been verified.
- Current local checkout has a different remote, https://github.com/ymskliplybl/bilvask.git . Do not silently replace it. After implementation approval, establish the staging repository as an explicit isolated checkout with the correct baseline; keep the existing source and any uncommitted work intact.
- Reuse the project's approved staging arrangement; do not repeat broad isolation audits. Never run staging test renewals against real live subscriptions or unintentionally mail real customers.
- Keep the existing tested email flow unchanged. The prepared background email queue is deferred and undeployed.
- Saving this prompt does not authorize implementation, real charges, account/configuration changes, production publishing or a staging-to-production clone.

## 3. Confirmed products and editable catalogue

| Monthly programme | Regular price |
| --- | ---: |
| Bronsa | 299 DKK |
| Silvur | 399 DKK |
| Gull | 449 DKK |

Gull is definitively 449, not the prototype's 450. No existing subscribers require migration.

Keep the existing three-column Bronsa/Gull/Silvur comparison and highlighted Gull presentation. Monthly catalogue records in the plugin are the single source for website monthly prices, signup, charge requests and receipts. Keep the existing single-wash presentation separate; do not accidentally change its prices or create online single-wash sales.

Authorized staff must be able to edit programme names, descriptions, monthly prices and active availability through WP Admin. Preserve the Gutenberg layout instead of replacing the page with a hardcoded application. Choose the smallest supported dynamic block/integration for shared monthly data.

Store accepted product details, regular/effective price, discount, billing period, currency and terms version on orders. Never rewrite previous orders when the catalogue changes. Existing-subscription price changes require email notice at least one month before they take effect, as confirmed by Tron. Ordinary catalogue edits must not silently reprice existing agreements. Confirmed safeguard: protect customers from an increase until they have had an opportunity to cancel before it applies. Preserve the old price through the earliest termination date available when notice is sent, under the current-month-plus-next-month cancellation rule. Apply an increase only on a subsequent monthly renewal and at least one month after notification. For example, notice sent December 10 allows cancellation ending January 31: keep the old price through January, with the increase no earlier than February 1. The notice must clearly state the cancellation deadline, effective date and old/new prices. A cancelled subscription receives no increased final bill under that notice. If notice is not sent or its delivery attempt fails, hold the increase for that customer and flag the problem for Admin rather than silently charging more. Record the intended effective date, old/new amount and notification outcome. Manual discounts do not stack. Confirmed: all advertised prices include 25% MVG. Bronsa 299, Silvur 399 and Gull 449 DKK are final monthly totals; never add MVG on top. Store and display consistent gross, net and tax amounts on receipts.

### Limited dated percentage discounts

Tron added this to first-release scope: staff can configure a percentage discount such as -20% for selected products over a start/end date span. This is not an introductory free period or automatic special offer; the normal catalogue is full-price unless an authorized dated campaign is active.

Keep it minimal: selected products, percentage, start/end dates, enabled flag, Admin-selected audience and clear price display. Confirmed audience choices: new subscriptions only, existing subscriptions only, or both. Require an explicit selection before enabling a discount. New means the initial signup order; existing means subsequent renewal orders. Do not retroactively discount paid orders or carry a new-signup discount into later renewals unless their selected audience and dates also qualify. Validate percentage, dates and currency arithmetic. Confirmed: no free periods. Every billable initial/renewal order must remain positive after discount, proration and rounding. Reject zero-producing discounts, including 100%, with an Admin explanation; never silently reduce the discount or round a charge up. Validate at configuration and before charge submission. Paused billing during suspension is not a free entitlement period and must not create zero-value renewal orders. No coupon engine, stacking, loyalty scheme, bundles or personalized pricing.

Proposed policy for approval: one discount per programme at a time; reject overlapping campaigns. Determine eligibility using the original billing-period start/due date, not the date a delayed job or retry happens to run. Apply an eligible percentage to the regular amount for that billed period, including a prorated first period, then round once to the nearest ore. Show the end date and regular price after the campaign before acceptance. Admin chooses the audience for each campaign; it is not a hardcoded global policy. Show and snapshot the chosen audience and resulting charge when applicable. Do not activate a campaign until its scope and resulting customer charges are unambiguous. A disclosed, agreed discount expiry returning to the already accepted regular price is distinct from a new base-price increase; changing that accepted regular price still requires the notice and cancellation safeguard.

## 4. Calendar-month billing and cancellation

Subscriptions activate during the month, cover the remaining calendar days and renew for full calendar months. There is no signup-anniversary billing.

First charge is **proportionate to the remaining days**, confirmed by Tron. Proposed exact convention: count the activation date as a covered day and include the final day of the month. First charge = regular monthly amount multiplied by covered days / days in that month, rounded once to the nearest ore after an applicable approved discount. December 10–31 contains 22 days: Gull is 449 × 22 / 31 = 318.65 DKK before any campaign; January is 449 DKK.

Use Atlantic/Faroe calendar boundaries for customer business dates, store instants consistently, and calculate actual month lengths including leap years. Display the first amount and the next regular charge date/amount before payment. Persist each signup quote with programme/price/discount snapshot, coverage dates, quoted amount, expiry and customer acceptance. Recommended quote expiry: the earlier of 30 minutes after creation or the next Atlantic/Faroe midnight. Recheck before submitting the initial charge: an expired, unsubmitted quote must be recalculated and explicitly accepted again, including when midnight changes the prorated amount within the same month. An email-verification link does not extend a price quote.

Once a charge request has been submitted, preserve its accepted amount and period; never reprice or resubmit it simply because the quote expired. If a verified capture arrives on a later date within the same agreed month, honor that accepted charge and coverage end, activating only after capture; do not add another charge for the date difference. If capture crosses into a different covered month, reconcile and flag Admin review of coverage/refund resolution. Do not silently move the purchased period, grant current-month entitlement from an expired period, or create an additional charge. Surface the exception to the customer without claiming current access is active. These are exception safeguards, not a new refund engine.

Renewal due time is 00:00 Atlantic/Faroe on the first day of each calendar month. Store that due instant separately from scheduled/run/attempt timestamps. Initial processing is targeted for 00:05 local time, with the five-minute scheduler; retries and suspension remain anchored to the stored due time, not cron execution. For example, a December 1 00:00 due time gives December 2/3 00:00 retry targets and December 4 00:00 grace expiry. Apply elapsed +24/+48/+72 hours from the stored instant consistently. Scheduler delays do not extend access; delayed processing must use the original due period and must not generate duplicate bills or shift the customer's calendar. Store money in integer ore, not floating-point ledger values.

Cancellation notice is the **remainder of the current calendar month plus the whole next calendar month**. Request December 10 -> effective end January 31, not a rolling 30-day calculation. Continue the normal final January charge and entitlement through January 31 if the subscription remains unsuspended; the confirmed suspension billing pause takes precedence for periods starting while suspended. No February charge. Cancellation requested December 31 has the same January 31 end date. A January 1 request ends February 28/29. Show the effective date before confirmation and in acknowledgement. Ending a subscription must prevent later renewals, including concurrent or replayed jobs.

Activation is immediate **after verified successful capture of the first required payment**. Use autocapture if appropriate and supported for Bilvask's subscription arrangement; otherwise request capture immediately after authorization and confirm capture server-side. Subscription/card authorization alone is not paid entitlement. Do not promise activation from a browser return or while a capture is pending/uncertain.

## 5. Customer signup and car-wash identification

1. Select Bronsa, Silvur or Gull from the current comparison.
2. Collect first name, surname, phone number, email and vehicle registration (all required).
3. Confirm eligible vehicle, programme, first prorated amount, next monthly charge, cancellation rule and terms. Preserve answers when going back.
4. Customer enters their own six-digit identification PIN or accepts a securely generated six-digit value.
5. Verify ownership of the email through an expiring verification link and continue the same signup in a secure browser session. Then authorize recurring payments in Quickpay hosted checkout and take the first required charge. Preserve entered answers; do not require a WordPress user/customer profile.
6. Prefer Quickpay autocapture where supported for Bilvask's arrangement; otherwise request capture immediately and confirm success server-side. Activate automatically after verified capture; no routine Admin approval gate.
7. Show payment paid, subscription active and initial-order fulfillment Pending Customer Service. Explain chip-key collection/handover and what the customer can do next. Send the combined activation/first-payment confirmation to the verified customer and a separate Admin notification of the flagged Customer Service task. Do not imply a chip-key has already been issued or can be used before handover.

The six-digit value is **car-wash identification only**, explicitly confirmed by Tron. It is not the customer's website password, a WordPress password or a credential authorizing payments/cancellation/card replacement. Do not build password-based customer accounts or a new account dashboard around it.

Treat the PIN as a six-character numeric string, preserving leading zeros. Generate with secure randomness. Store a salted one-way hash, not plaintext. Identify the subscription by numberplate/reference before checking its PIN; do not rely on a six-digit code alone as a globally unique customer identity. Do not expose hashes or let staff retrieve plaintext PINs. Provide the minimum secure reissue/reset path, with verification through the customer's email or recorded staff procedure. Show a generated PIN privately at creation, allow copy/reveal, and record that the customer has retained it. No bulk PIN lists, plaintext logging or inclusion in ordinary receipts. Rate-limit failed checks and record suspicious repeated attempts.

Staff need a registration lookup and PIN-check action to establish current programme entitlement. Customers also receive a physical chip-key for scanning, arranged by Customer Service. First release records that operational handover; it does not program keys or integrate the machine. The six-digit PIN remains identification only and must not substitute for email verification or authorize financial changes. Exact chip-key/machine protocols are outside this release unless separately specified.

Eligible launch vehicles: cars and smaller vans that fit the equipment. Require an eligibility confirmation during signup. Uncertain/larger vehicles, including lorries until exact equipment limits are confirmed, are referred to customer service rather than accepted by an invented dimension rule. Collect exact technical limits later without blocking the agreed simple launch check. Washing is presented as unlimited for one registered eligible vehicle, subject to approved use terms; do not introduce a quota.

## 6. WordPress plugin and Admin panel

Proposed plugin folder: wordpress/bilvask-subscriptions/ . Use a dedicated plugin for operational rules and data; keep presentation in the existing child theme. Propose versioned tables/records using the WordPress prefix, minimal supported endpoints and catalogue block integration. Avoid a generic commerce engine.

Minimum records: product/price/campaign; subscription and registered customer/vehicle/PIN hash; verified email and expiring hashed access tokens/bounded browser sessions; accepted terms; billing order and period; payment attempts/provider references; initial-order Customer Service fulfillment status/handover reference; cancellation request/effective date; short event and notification history. These are operational customer records, not WordPress user profiles. Store no raw card number or CVC.

Administrators and Editors can access and administer the operational plugin panel, as Tron specified. Use explicit capabilities granted to these roles; WordPress subscriber/customer roles receive no staff privileges. Reuse WP authentication, permissions, server validation and CSRF protection. Editors can manage products/discounts, subscriptions and operational actions. Host secrets, code/plugin installation and WordPress user/role administration remain existing privileged configuration functions, not new Editor powers. Never display saved payment secrets in plaintext to either role.

Three compact Admin areas:
- **Subscriptions:** search registration/name/email/reference, filter status, see programme, vehicle, paid-through period, next renewal and scheduled end; validate PIN/entitlement; filter Pending Customer Service; record chip-key handover, cancellation/support requests and controlled corrections.
- **Orders/payments:** related subscription, billed period, accepted amounts and discounts, Quickpay references, attempts, capture/decline/uncertainty, cancellation and notification outcomes; initial-order Pending Customer Service/completed status; reconciliation and safe staff exception resolution.
- **Products/settings:** edit three programmes and monthly prices, configure dated percentage discounts, approved billing/failure settings, integration status and scheduler health. Use protected secret configuration, not public settings or source-controlled credentials.

No separate CRM, analytics dashboard, staff calendar or email platform. Financial provider facts must not be overwritten by an unrecorded manual status toggle. Record who changed product prices, discounts, cancellations and operational corrections.

## 7. Quickpay/Clearhaus integration

Quickpay is the hosted payment gateway; Clearhaus is the acquirer. Recurring capability means the customer's authorization and merchant agreements permit subsequent merchant-initiated monthly charges. Bilvask's Quickpay account and Clearhaus arrangement must support this; support in the API alone does not establish merchant readiness.

Official Quickpay flow: create a subscription, let the customer authorize it through a hosted link, then request each charge through that subscription. Merely authorizing the subscription withdraws no funds. The plugin requests the initial prorated payment and subsequent calendar-month payments, validates callbacks and reconciles actual payment state.

Inspect supplied Quickpay source and handoff for reusable authentication, callback, state, locking and recovery patterns. It is not an implemented WordPress recurring engine. Use Quickpay's current documented subscription API and approved merchant/acquirer behaviour. Do not add direct Clearhaus processing alongside Quickpay unless required by the supported integration.

Requirements: separate Bilvask test/live settings; protected secrets; verified callback signatures and expected merchant/mode/references/amount/currency; server-to-server state; stable unique billing-period orders and separately tracked attempts; locks/idempotent processing so retries/callbacks/concurrent jobs cannot double-charge; recoverable signup/capture failures; safe card reauthorization/replacement through hosted provider facilities without creating another commercial subscription or duplicate billing schedule. Cancellation stops future billing at the agreed effective end, not immediately upon notice.

### Timeout recovery and persisted payment attempts

Before sending any recurring charge request, commit the local billing order, immutable amount/currency/period, attempt record and unique Quickpay order_id. A missing response is an uncertain outcome, not proof of failure. Reconcile the persisted reference against provider records/callbacks even if the local system never received a Quickpay payment ID. Verify the supported lookup/reconciliation route during implementation; do not invent an API endpoint or assume order_id uniqueness guarantees idempotent replay. If the attempt cannot be resolved safely, block replacement charges for that billing obligation and flag Admin review. Once resolved, only an eligible unpaid order may receive a new recorded attempt. Customer card replacement, manual recovery, callbacks and cron share the same order locks and duplicate-payment checks.

Failed-charge handling follows actual provider/acquirer response rules and merchant guidance. Distinguish temporary failures from expired cards, authentication-required responses, cardholder blocks and other no-retry outcomes. Never blindly retry all declines or retry uncertain charges before reconciliation. A callback-delivery retry is not a retry of a failed customer charge.

### Confirmed failed-payment policy

The screenshot's subscription rules are adopted as Bilvask policy, not claimed as universal Quickpay/Clearhaus defaults. Provider/acquirer restrictions always govern whether a particular retry is allowed.

- Initial payment fails: keep the subscription inactive; allow checkout retry or a different card. No unpaid initial grace access.
- Temporary monthly-renewal failure, including insufficient funds: retain access for three days from the original renewal due time. Schedule permitted retries at due time +24 hours and +48 hours; notify the customer after the first failure with the amount, deadline and secure card-update/payment route.
- Expired card or invalid recurring authorization/token: do not retry that credential automatically. Request hosted card replacement/reauthorization; retain the same grace deadline. Other hard/no-retry responses follow provider rules and require customer action.
- At the original due time +72 hours, suspend access unless the outstanding renewal has a confirmed capture. Retries, new cards and delayed jobs do not extend this deadline. An uncertain charge must be reconciled before another charge is attempted.
- A confirmed capture for the outstanding current renewal restores entitlement without shifting the original calendar billing schedule. Do not reactivate an already ended/cancelled subscription automatically; flag late payments requiring exception handling.
- Each billing period has one order with separately tracked attempts. Customer-initiated payment and scheduled retries share locks and reconciliation so they cannot collect the same amount twice. Replacing authorization alone is not payment.

### Unpaid periods, scheduled cancellation and late capture

A scheduled cancellation is not effective termination: the normal final in-term monthly bill remains due if its period starts while the subscription is not suspended. The suspension pause takes precedence: do not create a new monthly bill for a period starting while suspended, even during the cancellation notice period. Already accrued bills remain owed. Effective termination stops new automatic charge/retry requests, including retries for older unpaid periods; retain the records for staff resolution rather than deleting or automatically forgiving them. Continue reconciliation of requests already in flight, because stopping local jobs cannot recall an accepted provider transaction. A capture received after termination goes to Admin review, not automatic reactivation or an invented new billing period.

Confirmed suspended-billing policy: keep all existing debt and payment history, but pause new monthly billing and new monthly debt accrual while suspended. Do not create new-period renewal orders or charge the paused months retrospectively when service resumes. Preserve the existing unpaid order; pausing is not a write-off, cancellation or free access. Continue reconciling in-flight transactions without creating replacement charges blindly.

If suspension crosses into another month, do not reset grace, treat an old-period payment as current entitlement, or combine arrears into another charge. Route unresolved arrears and cross-month reinstatement to Admin review, keeping access suspended until current-period paid entitlement is established. Paying an old bill settles that bill only. Staff must explicitly review the applicable new coverage and customer-agreed positive payment before resumption; do not invent a prorated restart charge or silently grant the current month. Keep calendar-month renewal anchors. No automatic back-billing for paused periods. Current-period recovery under the existing confirmed renewal still restores entitlement automatically after verified capture; manual chip-key re-enablement remains separate.

The screenshot's one-off prepaid-booking and pay-on-arrival rows are out of scope. No retry campaign engine or new booking flow.

### Confirmed automatic activation and separate Customer Service fulfillment

Tron confirmed: activate automatically after successful captured payment; monthly renewals automatic; Admin approval only for exceptions. Prefer Quickpay autocapture when supported and appropriate for the merchant agreement. If unavailable, issue an immediate capture request through Quickpay; treat pending/uncertain capture as pending, reconcile it, and do not activate or charge again blindly.

Maintain three independent dimensions:
- Payment/order financial state: awaiting payment, paid, failed or uncertain as appropriate.
- Subscription lifecycle/entitlement: pending payment, active, payment issue/suspended, cancellation scheduled or ended under the approved rules.
- Initial purchase fulfillment: Pending Customer Service -> completed. This tracks chip-key handover and relevant instructions, not whether the payment was captured.

On the first verified captured payment, save the paid order, activate the subscription and create the Pending Customer Service task once, using repeat-safe processing. Show the task in order history and the linked subscription; email the configured Admin notification recipient. Callback replays and payment reconciliation must not create another order/task or duplicate welcome emails. Staff record handover completion, staff member, timestamp and optional non-secret chip/key reference. Do not automatically mark this task completed just because an email was sent. Existing keys can be handled by a documented staff exception without introducing a key-management platform.

Routine monthly charges extend the paid-through period and issue a receipt; they do not recreate chip-key tasks or require staff approval. Cancelling or suspending entitlement does not pretend to deactivate a physical key: without a machine integration, Customer Service must follow the manual operating procedure. Create a visible physical-key disable/re-enable action when entitlement changes require it. Record pending/completed status, responsible staff member and completion time separately from subscription/payment status. Restoring entitlement must not mark physical re-enablement complete automatically. Confirmed: Customer Service handles chip-key disabling and re-enabling manually. No automatic equipment integration or after-hours staffing commitment is implied. The 72-hour deadline changes WordPress entitlement; physical blocking/restoration is complete only when Customer Service records the manual action. Operational equipment instructions and staffing times must not be invented.

Admin exception actions are permission-controlled and audited. Inspect the current provider state and order before requesting any permitted capture/recovery action. Approval is never evidence of paid status and cannot bypass customer recurring consent or create another charge for an already-paid period.

Subscription billing still begins immediately after capture, as confirmed, even while chip-key fulfillment is pending. Use the supplied collection instructions without promising a handover time. Clearly state that physical key use requires collection; do not silently move the billing date or promise immediate machine access.

## 8. Scheduled processing and email

Quickpay documentation check (November 30): the linked Danish subscription guide requires recurring activation under the acquirer agreement and points to the technical subscription guide. That technical guide explicitly requires the merchant system to create a recurring-payment request each time the customer is charged. A Quickpay subscription holds the authorization; its creation alone does not take payment or define Bilvask's monthly schedule. auto_capture controls capture of a requested transaction, not creation of next month's transaction. Callback delivery retries are not failed-charge retries.

Use Quickpay's actual subscription/recurring service for payment handling, with a small WordPress due-payment task triggered by Simply.com cron for calendar scheduling. No separate billing platform or generic scheduling application is required. If a supported provider-managed scheduling product is later established for Bilvask's merchant account, assess it before replacing this mechanism; the linked guides alone do not establish such a scheduler.

Scheduled processing is a server-triggered task, independent of visitors. Proposed minimum: Simply.com cron invokes an authorized WordPress/plugin task every five minutes. Prefer Simply SSH/Linux crontab invoking the authorized PHP/WordPress task if available on the actual staging plan. Otherwise use a supported authenticated hosting cron route. Inspect supported hosting facilities during authorized implementation and choose the simplest reliable trigger; avoid a public unauthenticated “charge now” URL. Do not rely only on visitor-triggered WP-Cron.

Each run claims due work safely, requests/reconciles charges, applies the approved failure policy and ends subscriptions at their effective dates. Bounded batches, persistent progress, concurrency protection and “last successful run/overdue work” visibility are required. A cron outage must not reset billing dates, double-charge catch-up payments or continue access indefinitely by accident. Payment callbacks may update immediately; they do not replace the scheduler.

On recovery after missed retry windows, never burst all missed attempts. While the original grace period remains open, allow at most one eligible recovery attempt for that billing order in a recovery run; consume missed slots rather than replaying each one, respect provider limits and previous attempt timing, and retain the original deadline. An unresolved in-flight request blocks another charge. Once grace has expired, suspend and continue reconciliation; do not perform missed automatic retry slots. An explicit customer/staff recovery follows the same locked unpaid-order checks and cannot bypass effective termination.

Use the existing tested email transport without changing contact-form delivery. The complete event/recipient/content flow is [BILVASK-SUBSCRIPTION-EMAIL-FLOW.md](BILVASK-SUBSCRIPTION-EMAIL-FLOW.md). Initial email ownership verification, combined activation/first-charge confirmation, Admin notification of the flagged handover order, collection instructions within the initial confirmation, monthly receipt, advance price-change notice, payment-failure/action email, cancellation acknowledgement and effective-end notification are in scope. Do not send both a separate welcome and receipt when one first-payment email covers both. No newsletter, marketing automation or new email platform. The previously deferred background queue remains undeployed and must not be introduced without explicit authorization.

A minimal persistent notification/event record prevents routine repeated sends and shows pending/accepted-by-transport/failed outcomes, recipient, event and timestamp. Do not label a transport acceptance as confirmed inbox delivery. A safe staff resend retries the notification only, never the payment. Customer and staff versions are separate; staff messages must never contain customer management tokens or plaintext PINs. Payment/activation must not roll back because sending email failed. Show failures for staff resolution through the existing transport rather than silently dropping them. Validate authorized test recipients in staging.

### Passwordless browser and email access — no customer profiles

Follow the useful Starvsportal2 pattern for staged forms, browser continuity and email ownership/private links, adapting source rather than assuming another project's credentials or code can be reused directly. Bilvask customers do not create WordPress accounts, usernames, online passwords or an extensive profile portal. Staff continue using their existing WP accounts.

The browser preserves the selected programme and form progress. Local storage alone does not verify identity, authorize a charge or confer access to subscription records. Persist only necessary draft data and keep bearer tokens, PINs and card information out of localStorage and URLs used for analytics. Prefer secure HttpOnly/SameSite cookies for bounded authenticated sessions after verification.

Use cryptographically random email tokens, stored hashed and bound to customer, purpose and expiry. Retain the proposed 24-hour maximum link expiry; verification/session and sensitive-action lifetimes must be bounded. A request for a new link has a neutral response and is rate-limited. A fresh link cannot transfer access to another email without a verified change process. A new device/browser can request a fresh email link without creating an account.

Do not perform cancellation, capture, card replacement or other consequential changes on a GET merely because an email scanner opened a link. Open a safe verification/confirmation page; establish verified access on explicit interaction and require explicit confirmation for the requested action. Handle one-time token use/replay safely. Customer access only covers their own subscription and approved actions. Reuse shared status/cancellation/card-update rules rather than implementing another workflow for email users.

Customer management is limited to status/paid-through/end date, cancellation request, help and provider-hosted card reauthorization when needed. Never allow a browser “paid” flag to activate entitlement. Exclude signup-private/payment-status/management responses from public caches. Keep sensitive tokens out of ordinary logs, staff previews and emails to unrelated recipients. Financial data and provider truth remain server-side.

## 9. What is deferred

Bilrøkt/flight-service appointment booking and payment, calendars and capacity; fleet pricing/contracts/invoicing; machine/keypad/ANPR integration; WordPress customer accounts, online password login and extensive customer profiles/portal; self-service vehicle or plan changes, upgrades/downgrades and credit/proration engines for those changes; coupons/stacking/loyalty; SMS/apps; multiple locations; advanced reporting/accounting integrations; automated refunds and sophisticated recovery campaigns. Dated percentage discounts and initial-month proration described above are the limited exceptions explicitly requested for this release.

## 10. Readiness and remaining approvals

Confirmed: three prices including Gull 449; prorated first calendar month and first-of-month renewals; month-plus-next-month cancellation; activation after capture; no existing subscribers; required customer fields; Admin/Editor operational access; PIN for car-wash identification only; uncertain/larger vehicles referred to service; editable products and dated percentage discounts; supplied staging URL/repository; no development until Tron approves the complete prompt. Additional confirmed decisions: automatic activation after verified capture, prefer Quickpay autocapture, automatic renewals, staff approval for exceptions only, initial purchase Pending Customer Service for chip-key handover, and passwordless customer access via browser/email links without WordPress profiles.

Confirmed pricing decisions: all prices include 25% MVG; the price-increase cancellation safeguard in section 3 is approved; Admin chooses new subscriptions, existing subscriptions or both for each manual discount. These decisions are settled, while the complete implementation prompt still awaits approval.

Confirmed operational details: flag the first paid order Pending Customer Service and notify Admin. Include this approved collection text in the initial customer confirmation: “Tú kanst heinta tín talgilduga lykil í móttøkuni í Vaskihøllini. Minst til at goyma teldupostin við innritan, og tínari 6-tals kotu”. No promised handover time or additional mandatory ready-for-collection email. Here email access means secure management links, not a customer password account; the PIN is retained privately by the customer and is not added to ordinary emails.

### Three business decisions — approved by Tron

1. **Suspension and debt:** retain existing debt, pause new monthly billing/debt accrual while suspended, and do not back-bill paused months. Route cross-month recovery to Admin review; an old-period payment does not purchase current access. The pause also applies during a scheduled cancellation's remaining notice period; previously accrued bills remain owed and effective termination still stops automatic attempts.
2. **No free periods:** every billable initial/renewal order must have a positive payable amount after discount, proration and rounding. Reject zero-producing discounts with a clear explanation, without silently altering the advertised calculation. No free-period workflow or zero-value renewal orders during suspension.
3. **Manual chip-key enforcement:** Customer Service disables and re-enables keys manually. Track pending/completed actions independently of payment and entitlement. Do not imply WordPress automatically controls the equipment or promise an unagreed after-hours response.

These three business decisions are settled. This documentation update does not authorize development; Tron explicitly instructed that development must not start yet.

### Other approval defaults and launch details (not additional commercial decisions)

The complete prompt still requires Tron's approval, including the recommended inclusive-day proration/rounding, quote expiry, midnight due time and 00:05 processing, period-start discount eligibility, non-overlapping campaigns and recovery safeguards above. Approve/finalize the [Faroese terms draft](BILVASK-SUBSCRIPTION-TERMS-DRAFT.md), applicable statutory withdrawal requirements, business identity/contact details and retention before publication. Confirm Admin email (recommended: WordPress Administration Email Address) and From/reply-to settings. No key fee, deposit, return charge or collection-time guarantee is assumed.

Technical prerequisites to verify during implementation, before live use: Quickpay/Clearhaus recurring arrangement and capture suitability; test account and keys supplied through protected configuration; safe staging callback URLs; Simply cron and HTTPS; intended test email recipients; repository baseline/write access/CI. These have not been proved by reviewing public documentation or a remote ref listing.

## 11. Implementation and release instructions after approval

1. Establish an isolated checkout of the specified staging repository and review the existing WordPress baseline. Preserve the existing checkout and source; initialize a main baseline deliberately if the supplied repository is empty.
2. Inspect only relevant theme/plugins and supplied payment reference. Propose/record the minimal schema, catalogue integration and payment state transitions; no broad redesign.
3. Implement the plugin on authorized staging: product/monthly pricing and discounts, signup, email verification and identification PIN, Admin and chip-key handover status, test-mode Quickpay/autocapture, reliable scheduling, cancellation, passwordless management and the documented email flow. No real customer charges or production changes.
4. Reuse existing CI. Use one minimal PR validation workflow against main with existing applicable checks/builds; pin actions to verified SHAs, use minimum permissions and no persisted checkout credentials. Do not add a framework/scanner merely for CI. Verification must not require live payment secrets or production data. Verify on a real PR before merge and report actual results. Check branch protections read-only; obtain approval before changing rules, billing, access or visibility.
5. Acceptance: all three prices and product edits; correct prorated first bill (Dec 10 example and short/leap months); normal month-start renewal and cancellation end/final charge; discounts before/inside/after span for new-only, existing-only and both audiences, with no unintended carryover or stacking; customer-entered/generated leading-zero PIN, hash/privacy/throttling; eligible-vehicle confirmation; verified capture-only activation; failed/abandoned/duplicate/concurrent/uncertain payment and callback paths; card replacement without duplicate subscription; initial-failure inactivity; due+24h/+48h permitted retries and due+72h suspension; expired-card no-retry handling; capture restoration without billing-date shift; advance price-change notice and cancellation safeguard, including December 10 notice/February 1 earliest increase and failed-notification holds; midnight quote expiry and reacceptance before submission; delayed capture within/across covered months; timeout after provider acceptance without local payment ID concurrent with retry/card update; missed retry slots with no burst; suspended subscription crossing month boundary under the approved arrears policy; final in-term bill and effective-end retry stop; zero-payable rejection; no new debt/orders while suspended, no retrospective paused-month charges, suspension-pause precedence during cancellation notice, and no current access from old-period payment; physical-key pending/completed disable/re-enable actions; cron outage/recovery; staff roles; independent paid/active/Pending Customer Service state; exactly one initial handover task under replay; no repeat task on renewal; customer verification/new-device access/expired or replayed links and email-scanner-safe actions; notification failure and resend without recharging; mobile navigation and preservation of contact-form email. Use provider test mode and simulated tests appropriately; do not claim these establish live settlement.
6. Include this complete prompt, [email flow](BILVASK-SUBSCRIPTION-EMAIL-FLOW.md), [terms draft](BILVASK-SUBSCRIPTION-TERMS-DRAFT.md) and [Quickpay source reference](quickpay-handoff-for-bilvask/QUICKPAY-REFERENCE-FOR-BILVASK.md) in the implementation checkout/handoff; verify referenced files and required source are actually available there, not merely present in another local folder. Present results and unresolved issues for approval. Production publishing remains separately on hold. Once live subscriptions exist, release code/controlled migrations without replacing production subscription/payment/customer data with a staging database. Preserve recovery/backups before any approved release.

## Official references reviewed for this proposal

- Owner-supplied Danish subscription guide: https://quickpay.net/dk/helpdesk/how-to-use-subscriptions-recurring/

- Quickpay subscriptions: https://learn.quickpay.net/tech-talk/guides/subscriptions/
- Quickpay callbacks: https://learn.quickpay.net/tech-talk/api/callback/
- Quickpay capture: https://quickpay.net/helpdesk/capture/
- Clearhaus recurring transactions: https://www.clearhaus.com/features/recurring-transactions/
- Clearhaus decline FAQ: https://helpdesk.clearhaus.com/faq/
- Simply hosting cron options: https://www.simply.com/en/support/faq/general/
- Clearhaus transaction/response documentation: https://docs.gateway.clearhaus.com/

Interpretation boundary: the provider references establish protocol/response capabilities, not Bilvask's commercial grace period, actual account configuration or operating eligibility for vehicles. The older booking/Quickpay handoffs are references only; this approved scope must govern new work.

