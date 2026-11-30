# Booking-system architecture and user-flow reference for Bilvask.fo

Prepared 19 November 2026 for a separate WordPress application hosted on Simply.com, using Gutenberg and an Extendable child theme.

## Purpose and evidence

This reference translates reusable application patterns into a proposed car-wash booking system. It is understandable independently of the source application.

The source application is a job-advertising web application. Its architecture and recorded tests demonstrate staged forms, isolated drafts, private management links, separate operational and billing statuses, payment-provider callbacks, transactional email templates, staff filters, bilingual interfaces, scheduled processing, and source backup verification.

The reviewed source does **not establish an implemented appointment-booking system**. Availability calculation, resource reservations, appointment cancellation, staff rosters and calendar synchronization below are proposed Bilvask.fo designs. They require implementation and acceptance testing. Existing source verification does not prove they will work in WordPress.

Bilvask.fo's current plugins, hosting facilities, payment agreements and booking implementation were not audited for this reference. Recommendations describe acceptance criteria for choosing or extending a booking solution.

## 1. Customer booking steps

**Problem solved.** Customers need a short, understandable path to a valid booking, with an opportunity to correct details before committing.

**Source pattern and evidence.** The source uses a staged customer form with preview, draft saving and final submission. Recorded browser tests cover two independent drafts in one session, private-link delivery, resuming one draft and submitting it without modifying the other. Site-language switching preserves entered values.

**Proposed flow.**

1. Choose a service and vehicle category. Show the price, duration and relevant exclusions.
2. Choose a location if multiple locations exist, followed by an available date and time.
3. Enter the minimum contact and vehicle details. Explain which details staff need.
4. Review service, appointment time, location, total price and cancellation terms. Select an available payment method.
5. Submit once. Show a booking reference and an accurate confirmation or pending status, followed by the next action.

Use one primary action per step, a visible Back action and a persistent summary. Preserve answers when moving backwards or switching language. Recalculate time and price when the service changes, and ask the customer to select a new slot when the previous selection becomes invalid.

**Dependencies and limitations.** Server validation must repeat browser validation. Each form instance needs its own draft identifier. Browser storage alone cannot establish ownership or reserve capacity. A draft may be saved without holding a time slot. Avoid automatically creating an account unless ongoing accounts are an owner requirement.

## 2. Availability and temporary holds

**Problem solved.** Displayed time slots can become unavailable before a customer finishes checkout.

**Proposed mechanism.** Calculate availability from location opening hours, service duration, required resources, staff availability, closures, existing reservations and preparation buffers. Recheck and reserve capacity atomically when the customer commits or starts a payment hold.

For example, a 45-minute service with a 15-minute preparation buffer occupies a resource for 60 minutes. Display the service duration separately from the resource occupancy period. An occupied interval overlaps another when its start is before the other's end and its end is after the other's start. Adjacent intervals may meet at the same endpoint.

Store appointment instants consistently, preferably in UTC, and display them using the business's configured timezone. Test daylight-saving transitions, including ambiguous and nonexistent local times.

A short hold may reserve a slot during online payment. Store its expiry and release expired holds during availability checks as well as scheduled cleanup. Resolve the race between hold expiry and a successful payment explicitly, for example by confirming only if capacity remains reserved, otherwise flagging a paid booking for immediate staff resolution and refund handling.

**Source connection.** The source payment engine uses locks, conditional updates and provider confirmation to coordinate payment processing. This supports the principle of serialized state transitions. It does not supply appointment overlap protection.

**Dependencies and limitations.** Two customers booking the same final slot must produce one successful reservation. A simple read-then-insert sequence is insufficient. Use the chosen plugin's proven reservation mechanism or transactionally lock the relevant resource/day and check overlaps before writing. A unique start-time constraint alone does not protect bookings of different durations. Public cached availability is advisory. Never cache final reservation decisions.

## 3. Services, durations and price snapshots

**Problem solved.** Marketing content, displayed durations and the actual reservation must agree, including after an administrator updates the catalogue.

**Source pattern and evidence.** The source separates editable product presentation from pricing and duration settings. Its checkout computes prices from catalogue data. UI changes were tested while retaining those settings.

**Proposed adaptation.** Give each service a stable ID, localized name, description, base duration, price, active flag, eligible vehicle categories, resource requirements and optional buffers. Extras may affect both price and duration.

Snapshot the agreed service name, duration, price, tax treatment and cancellation policy onto the booking. Later catalogue changes should apply to new bookings. Staff changes to an existing booking require an explicit recalculation and customer notification.

**Dependencies and limitations.** The owner must specify whether vehicle size or condition changes the duration or price, whether prices include applicable taxes, and whether an inspection can lead to a revised quotation. Do not silently increase a confirmed booking's price. Deactivating a service should preserve historical bookings.

## 4. Resources and staff capacity

**Problem solved.** A calendar can show an opening even though the required wash bay, equipment or qualified employee is occupied.

**Proposed mechanism.** Model locations, bays and any scarce equipment separately from services. Define which resources a service requires and reserve all required resources together. If a service needs one bay and one employee, both must be available throughout their required intervals.

Use staff working hours, breaks, leave and service qualifications where staffing limits capacity. Begin with the smallest accurate model. A single capacity pool is sufficient only when every booking consumes interchangeable capacity.

**Dependencies and limitations.** Resource allocation is a booking recommendation, not a verified source feature. Multi-resource reservations must succeed or fail as a unit. Define whether simultaneous work, shared preparation equipment or unattended waiting time permit overlapping phases before implementing such complexity.

## 5. Confirmations, private links and billing

**Problem solved.** Customers need to understand whether their appointment is confirmed, while staff need an accurate distinction between booking readiness and payment.

**Source pattern and evidence.** The source has separate verification, management, approval, captured-payment and invoice-arrangement emails. Recorded local and live checks cover invoice references, separate optional customer notes, bilingual templates and private management links. Billing recipients are separate from the contact authorized to manage the listing.

**Proposed adaptation.** Track booking and payment independently. Suggested booking states are held, pending approval, confirmed, completed, cancelled and no-show. Suggested payment states are unpaid, pending, authorized, paid, invoice requested, invoice arranged, refund pending and refunded.

Send a confirmation only after the applicable booking condition succeeds. An invoice request can be acknowledged before staff accept the arrangement. An invoice arrangement is not evidence of settlement. Payment success must come from a verified provider event or reconciliation, with duplicate callbacks handled safely.

Booking emails should include service, location, date and time with timezone, booking reference, payment summary and cancellation instructions. Keep invoice references and customer notes as separate fields. Send management links to the authorized booking contact, not automatically to a separate billing recipient.

**Dependencies and limitations.** Use a queue/outbox with an event key, retries and delivery diagnostics to avoid duplicate confirmations. Provider acceptance does not prove inbox receipt. Private links should use high-entropy, expiring tokens, stored as hashes where practical. Validate ownership and purpose server-side. Opening a link should show a review screen rather than immediately cancelling a booking. Avoid placing personal data in URLs.

## 6. Cancellation and rescheduling

**Problem solved.** Customers need a clear route to change plans, and released capacity must become available reliably.

**Proposed flow.** A management link opens the booking summary and available actions. Show the cancellation deadline and any fee before the customer confirms. Persist cancellation and release resources consistently, then queue a confirmation.

For rescheduling, acquire the new allocation and update the booking within one transaction. Keep the original reservation if the replacement fails. Rescheduling may require a price difference, staff approval or a new payment authorization.

**Dependencies and limitations.** Appointment cancellation and rescheduling are proposed features. The source's listing closure and payment cancellation cannot be treated as a ready-made booking implementation. Refunds are separate provider operations that can fail or remain pending after a booking is cancelled. Staff need a recovery queue for these cases.

## 7. Staff administration

**Problem solved.** Staff must see today's work and outstanding actions without reading every booking.

**Source pattern and evidence.** The source Admin uses compact rows, visible pending-action badges, search, status filters, expandable message views and payment logs. Recorded tests cover search and filters, reset actions, billing confirmation and desktop/mobile layout.

**Proposed adaptation.** Provide a day view and a searchable booking list with time, service, customer identifier, assigned resource, operational status and payment status. Highlight pending approval, unassigned work, failed notifications and refund issues.

Search across booking reference, permitted customer contact fields and service. Offer filters for date, location, resource, staff member, booking status and payment status. Use readable labels and retain filter state after an action.

Separate staff permissions for viewing bookings, editing availability, accepting invoices, issuing refunds and exporting personal data. Log who changed an appointment, what changed and when. Confirm disruptive actions and show the result.

**Dependencies and limitations.** WordPress authentication, server-side capabilities and record access checks are required. Nonces support request verification but do not replace authorization. Manual bookings, phone bookings and staff changes must use the same capacity checks as public checkout. Concurrent staff edits need conflict detection.

## 8. Suggested data structure

This conceptual model can map to an established booking plugin. It is not a requirement to build custom tables.

| Entity | Main fields | Relationship and purpose |
| --- | --- | --- |
| Service | ID, localized content, duration, price, active status | Defines what can be booked |
| Location | ID, timezone, address, opening rules | Owns local operating rules |
| Resource | ID, location, type, capacity, active status | Represents a bay or equipment |
| Staff availability | staff ID, working intervals, exceptions, qualifications | Constrains staffing capacity |
| Booking | ID, reference, contact, service snapshot, start/end, operational status, version | Authoritative appointment |
| Allocation | booking ID, resource/staff ID, occupied interval, hold expiry | Prevents capacity conflicts |
| Payment | booking ID, provider reference, amount, currency, state, event key | Separates financial state |
| Management token | token hash, booking ID, purpose, expiry, revoked timestamp | Controls private access |
| Notification | booking ID, event key, language, template version, attempt state | Supports retryable delivery |
| Audit event | booking ID, actor, timestamp, action, relevant change | Supports staff accountability |

Minimize personal data. Set retention periods for cancelled appointments, completed bookings, messages and audit records. Restrict access to backups and exports. Include deletion and recovery behavior in the design.

**Source distinction.** The source stores application records behind a storage abstraction in a document-oriented database table. That storage layout should not be copied mechanically into WordPress. If custom tables are justified, use WordPress table prefixes, versioned migrations and the supported database APIs. WordPress documents plugin table creation and schema updates through dbDelta. [WordPress plugin database guidance](https://developer.wordpress.org/plugins/creating-tables-with-plugins/)

## 9. External integrations

| Integration | Problem and proposed behavior | Dependencies and limitations |
| --- | --- | --- |
| Payment provider | Accept payment and reconcile provider events with the booking | Separate merchant setup, verified callback signatures, retry safety, refunds and settlement checks |
| Transactional email | Deliver confirmations, reminders and management links | Bilvask-owned sender authentication, provider credentials, queue and failure visibility |
| SMS | Optional near-term reminders | Customer contact validation, approved message purpose, costs and delivery failures |
| Calendar | Optional staff calendar projection | Choose one-way display or two-way synchronization. Prevent loops and duplicate events. External edits must pass capacity checks |
| Accounting | Export or create invoices | Define authoritative invoice numbering, tax rules and reconciliation. Keep appointment and invoice references distinct |
| Analytics | Measure booking starts, selected slots and completed confirmations | Exclude personal fields and private URLs. Define consent and reporting rules. A button click is not a completed booking |
| Scheduled processing | Reminders, expired holds and retries | Reliable invocation, idempotent handlers, monitoring and missed-run detection |

Payment callbacks and mail processing are implemented patterns in the source. Calendar, SMS and booking-specific accounting synchronization are proposals. Every provider connection requires Bilvask.fo's own configuration and testing.

## 10. Adapting to WordPress, Gutenberg and Extendable

Use Gutenberg for the service pages, explanatory content and placement of the booking interface. Keep visual styles, templates and typography in the Extendable child theme. Put reservation rules, payment state transitions, background jobs and APIs in a booking plugin so those responsibilities survive theme changes. The child theme should integrate presentation through documented plugin hooks or blocks. [WordPress child-theme guidance](https://developer.wordpress.org/themes/advanced-topics/child-themes/)

Evaluate the existing Bilvask plugin inventory before selecting a booking engine. Prefer one engine that meets the capacity, payment and management requirements over overlapping booking plugins. Use its native services, resources, API and notification hooks where they meet the acceptance criteria.

If a custom extension is necessary, expose a server-rendered or progressively enhanced block through a site-specific plugin. Validate requests server-side, authorize staff operations and escape output. Exclude booking submission, payment callbacks, private management pages and availability responses that must be fresh from inappropriate page caching.

Use WordPress/MySQL as the booking authority. Do not connect the project to the source application's database, accounts, email credentials or deployment resources.

WP-Cron runs through page requests and can execute overdue work when traffic returns. Timely reminders need a reliable scheduling arrangement. Confirm Simply.com's available scheduler or an approved independent trigger before relying on exact execution times. Availability checks must disregard expired holds even if cleanup is late. [WordPress cron documentation](https://developer.wordpress.org/plugins/cron/) and [system-scheduler integration](https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/)

Hosting-dependent prerequisites to verify are supported PHP/database versions, loopback requests, outbound HTTPS, callback accessibility, scheduled execution, backup/export facilities and restore access. No specific Simply.com plan capability is assumed here.

## 11. Decisions for the owner

Resolve these before selecting or extending a booking solution.

- Whether booking is instant, requires staff approval, or varies by service.
- Services, vehicle categories, extras, duration rules and preparation buffers.
- Locations, bays, equipment and actual staff constraints.
- Opening hours, holiday rules, booking horizon and minimum notice.
- Payment on booking, deposit, payment on arrival and invoice eligibility.
- Hold length and what happens when a payment completes after a hold expires.
- Cancellation deadline, refund rules, rescheduling fees and no-show handling.
- Required contact details, optional customer accounts and management-link lifetime.
- Supported languages and who maintains translated templates and content.
- Reminder channels, timing, sender identity and failure escalation.
- Staff permissions and who handles payment, capacity and delivery exceptions.
- Whether calendars and accounting systems are authoritative or receive projections.
- Data retention, backup retention, restore ownership and acceptable data-loss window.

## 12. Acceptance and recovery checks

Treat these as proposed Bilvask acceptance tests.

1. Two customers select the last slot. Exactly one reservation succeeds.
2. Different service lengths and buffers cannot overlap a required resource.
3. Two drafts in one browser remain independent through save, reopen and submission.
4. Double-clicks, retried requests and duplicate provider events create one booking/payment effect.
5. Browser language changes preserve answers and selected valid availability.
6. Email confirmation, invoice request and payment confirmation describe the actual state.
7. Cancellation releases capacity, and a failed refund is visible for staff follow-up.
8. Rescheduling failure preserves the original appointment.
9. Staff unavailability and closures affect both public and staff booking paths.
10. Expired or revoked private links cannot change bookings.
11. Reminder delivery, failed retries and missed scheduled runs are observable.
12. Mobile keyboard navigation, validation, summaries and confirmation pages remain usable.
13. Restore code, database and uploads in isolation, then test reservations and email using sandbox dependencies.

The source application's verified source archives and local restore tests demonstrate a useful recovery discipline. A source ZIP alone does not restore bookings, uploads, provider settings or secret values. Bilvask needs its own coordinated code/database/uploads backup and a separately controlled record of configuration dependencies.

## Source references for the receiving developer

The source project's maintained architecture map, form implementation, payment engine, customer-email module and public language module informed the pattern descriptions. Recorded source tests establish the historical behaviors listed in this document. No new live end-to-end tests were run for this writing task.

Use this document as design input. Before marking a Bilvask feature implemented or verified, record the actual WordPress component, its configuration, its acceptance tests and the observed result.


## Companion requirements: Admin, emails and monthly subscriptions

See [ADMIN-EMAIL-SUBSCRIPTIONS-FOR-BILVASK.md](ADMIN-EMAIL-SUBSCRIPTIONS-FOR-BILVASK.md) for the owner-requested WordPress Admin views, order/vehicle identifiers, recurring billing, private management access, customer requests and email templates. Business timeframes are pending the owner shortlist. These are requirements and proposed adaptations, not implemented or tested features. The existing 24-hour management-token pattern is distinct from cancellation notice periods.
