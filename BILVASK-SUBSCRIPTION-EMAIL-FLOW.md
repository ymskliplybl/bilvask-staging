# Bilvask subscription email flow

Specification proposal, updated November 30, 2026. Companion to [complete project prompt](BILVASK-BOOKING-PROMPT.md). No email templates have been deployed and no messages sent for this work.

## Purpose and boundaries

Use the established Bilvask WordPress mail transport. Preserve the tested contact-form flow and leave the deferred background queue undeployed. Add only transactional subscription messages. Faroese is the customer-facing language; editable operational instructions must use approved business facts. No marketing sequence, CRM, new email provider or password/customer-profile system.

Payment, subscription entitlement and chip-key fulfillment are separate. A welcome email may truthfully say “paid and active” while also explaining “Customer Service will arrange your chip-key; physical use requires the handover.” Do not label the order unpaid or awaiting payment because a chip-key has not been handed over.

## Event and recipient flow

| Event | Recipient | Message and action | Repeat handling |
| --- | --- | --- | --- |
| Customer requests initial email verification | Entered customer email only | Verify ownership and continue the same signup. Preserve selected plan; no payment/activation claim. Expiring link, no password creation. | Rate-limit requests; sending a new valid link must not create another purchase. |
| Initial prorated charge is verified captured | Verified customer email | One combined activation confirmation/first receipt: plan, vehicle registration, subscription/order reference, exact amount and covered dates, next renewal date/amount, cancellation rule, Customer Service handover explanation and secure management/help route. | One logical notification per captured initial billing order; repeated callbacks do not send another welcome. Mail failure does not undo paid status or trigger another charge. |
| First paid order creates a Customer Service task | Configured Admin notification email (proposed default: WP Administration Email Address) | New paid subscription requires chip-key/instructions. Include order/subscription reference, programme, customer name, phone, email and registration needed to serve the customer, and a WP Admin record link. | One task and logical staff notification for the first purchase. Never include customer access tokens, PINs or card secrets. |
| Monthly renewal capture succeeds | Verified customer email | Monthly receipt: programme, amount/discount where relevant, billing period, reference and next renewal. | One logical receipt per billing order. No repeated welcome email or new chip-key task. |
| Initial payment fails | Verified customer email, only when an actionable result is established | Explain the subscription has not activated; provide a safe route to resume/reauthorize payment. For a customer still on the website, show the result there too. | No campaign for every abandoned browser session. Do not send “failure” for a still-uncertain provider result. Rate-limit/deduplicate actionable notices. |
| Renewal fails or requires customer action | Verified customer email; staff see an exception and can receive a configured operational alert | State payment problem, actual access/grace status under the approved policy, amount/period and secure link to replace/reauthorize a card. Hard/no-retry declines must not be presented as “we will keep trying.” | Track the billing event and actual status. A notification retry must never retry the payment itself. |
| Hosted card replacement/reauthorization succeeds | Verified customer email | Confirm the recorded payment authorization was updated. This does not itself prove an outstanding payment was captured. | One notice for the verified replacement operation; keep the existing subscription and billing history. |
| Customer confirms cancellation request | Verified customer email | Acknowledge request date, exact effective end date, access until that date and any remaining scheduled charge. No immediate-ended claim if next month is still covered. | One acknowledgement per accepted request; revisiting a link must not submit another cancellation. |
| Entitlement is suspended or reaches its cancellation end | Verified customer email; staff operational view | Explain actual status/effective date and help or restoration options. For ended subscriptions, explain the agreed chip-key procedure only if approved. | Only on the actual transition. Any manual machine/key action is flagged separately; email cannot deactivate a physical key. |
| Customer requests access again/from another device | Customer email on the subscription | A fresh, purpose-bound expiring link to permitted subscription actions; no account or password registration. | Neutral on-screen response, rate limiting and bounded token/session lifetime; do not reveal other customers' records. |

## Confirmed failure and price-notice content

Initial payment failure means inactive subscription. For temporary renewal failures, the first notice states the original due time, exact three-day grace deadline, and permitted retry times at due+24h and due+48h. Expired cards/invalid authorizations receive a replacement request without automatic retries on that credential; the original grace deadline remains. At due+72h without confirmed capture, send a suspension notice. A later confirmed current-period capture restores access and generates the outstanding order receipt, retaining the original billing schedule. Card replacement alone must not be described as payment or restored access.

Add an essential **advance price-change email** to each affected verified customer, at least one month before the intended increase: programme, old/new VAT-inclusive totals, effective date, cancellation route/deadline and support contact. Confirmed safeguard: retain the old price through the earliest termination date available when notice is sent; apply the increase only on a later monthly renewal and at least one month after notice. December 10 notice means January remains at the old price and February 1 is the earliest increase. State the cancellation deadline explicitly. Hold the increase and flag Admin if notification is unsent or its delivery attempt fails. Catalogue edits alone send no false claim that a notified change is already effective.

Confirmed suspension clarification: explain that existing debt remains due, while new monthly billing pauses during suspension. No back-billing of paused months. Payment for an old period alone does not restore current-month access; cross-month recovery is staff-reviewed. Current-period confirmed renewal capture restores entitlement, with Customer Service handling physical key re-enablement manually. Staff see a pending disable/re-enable action and record its completion; do not tell the customer the physical key is enabled before that action is complete. No free-period or zero-value renewal emails/orders are introduced.

## Customer-facing happy path

1. Choose a plan, enter required personal/vehicle details and the car-wash identification PIN.
2. Receive and explicitly confirm an email-verification link, then continue in the browser to review and Quickpay checkout. No WordPress customer account is created.
3. After provider-verified captured payment, the page shows payment paid, subscription active and Customer Service pending.
4. Customer receives one activation/first-receipt email. Staff separately receive the chip-key task.
5. The initial confirmation already contains collection instructions. Staff record actual chip-key handover completion in Admin; no extra mandatory handover email.
6. Each verified monthly charge produces a receipt. Cancellation and payment exceptions use the event flows above.

## Example contents of initial customer confirmation

Subject proposal: **Títt hald hjá Bilvask.fo er virkið**.

Include these live values rather than fixed sample text:
- Customer first name, programme and registered vehicle.
- First charge amount, calendar dates covered and DKK and the included 25% MVG.
- Next regular monthly amount and charge date; applicable dated discount/end if any.
- Subscription and first order/receipt references.
- Approved collection text: “Tú kanst heinta tín talgilduga lykil í móttøkuni í Vaskihøllini. Minst til at goyma teldupostin við innritan, og tínari 6-tals kotu”. Preserve owner wording for review; do not invent a handover deadline. Email access refers to a secure link, not an account password. Distinguish active entitlement from practical ability to scan before key handover.
- Secure management/help route and the agreed month-plus-next-month cancellation rule.
- Contact phone, privacy information and a durable copy of accepted terms (full text or immutable attachment), with the accepted version recorded. A mutable terms webpage alone is insufficient for the proposed confirmation design.

Do not include the identification PIN, full chip secrets, card details, reusable staff links or a request to create a profile. Do not call a pending or authorized-but-uncaptured transaction paid.

## Verification and management-link rules

Reuse the source project's useful browser-draft/email-link patterns, not its customer database, origins or credentials. The plugin remains the server-side authority. Browser storage is only continuity and cannot verify identity, mark payment paid or authorize cancellation/card changes.

Use purpose-bound, cryptographically random tokens stored hashed; proposed maximum email-link lifetime is 24 hours. Bound any authenticated browser session as well. Do not store bearer tokens/PINs in browser localStorage or ordinary logs. Open email links to a safe page; email scanners following a GET must not cancel a subscription, change a card or charge a customer. Require an explicit verified action for consequences. Fresh-link requests work without creating an account and must not disclose account existence to strangers.

A “Manage subscription” action is a limited protected view for status, relevant dates, cancellation/help and needed hosted card replacement, not a general customer dashboard. A fresh device can use a fresh verification link. Staff use WordPress login as before; customers do not.

## Delivery operations and verification

Record event/template, intended recipient, linked order/subscription, attempt time, transport acceptance/failure/uncertainty and controlled resend outcome. Do not claim SMTP acceptance proves inbox delivery. Redact private tokens from staff previews and records. Repeated financial callbacks should not routinely duplicate emails, but uncertain external mail delivery cannot guarantee exactly-once inbox delivery; make such cases visible instead of blindly resending.

Use the existing mail transport and the smallest per-event state needed for correctness, not an unapproved new background-queue deployment. Test notification resend separately from payment recovery. Neither customer nor staff email failure should cause recapture, revoke successful payment or recreate chip-key tasks.

Before launch confirm the configured Admin notification address and From/reply-to identity, approved terms/business details, remaining implementation defaults in the main prompt. No fee/deposit/return requirement or handover turnaround is assumed. Collection wording and the subscription failure schedule are now supplied by Tron. Restrict staging mail to intended test recipients when email testing is authorized.
