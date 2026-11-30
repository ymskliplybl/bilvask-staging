# Bilvask operational Admin workspace

Implemented 30 November 2026, subscription plugin 0.2.1, staging only.

## User workflow

Open WordPress → Bilvask hald. The overview links to subscriptions, Customer
Service key tasks, orders/payments, products/campaigns, email flow/templates,
email history, enquiries, activity and protected setup. The workspace uses the
Bilvask green palette and the supplied Starvsportal2 reference's navigation,
cards, filters, tables and detail disclosure. WordPress authentication remains
the entry point; no new customer/staff authentication system is introduced.

- Subscriptions: search names, email, plate and reference; filter state; 25 rows
  per page; open the existing operational record and its protected actions.
- Customer Service: initial key handover, manual enable/disable and exceptions.
  Financial entitlement and physical key actions remain independent.
- Payments: cross-customer orders with amount including MVG, MVG, state,
  attempt count and provider references. No manual mark-paid action is added.
- Products: editable name, description, monthly price and availability.
  Existing campaign validation, audiences and protected price changes remain.
- Email templates: eleven subscription event categories, subject/body editing
  and saved-template previews. {{message}} is mandatory exactly once in the
  body to preserve generated payment facts, notices, deadlines and secure links.
  Other tokens: {{subject}}, {{customer}}, {{plate}}, {{product}}. Plain text only.
  Saving a template does not send email. No global delivery settings are changed.
- Email history: searchable recipient, event and subject; state filter; dated
  entries and redacted previews for new messages. Historical bodies were not
  stored and are explicitly unavailable. Transport acceptance is not delivery.
- Enquiries: observe only the existing Bilvask contact Admin-message subject
  through WordPress mail success/failure hooks. New private records support
  new/in-progress/completed status and staff notes. The observer never retries,
  suppresses or alters contact mail; its failures cannot fail the contact form.
  Historical enquiries are not imported. The deferred enquiry queue is excluded.
- Activity: dated engine/Admin events and staff IDs, with search and pagination.

## Architecture and boundaries

`AdminWorkspace.php` reads the existing `Store` and delegates existing actions
to `Admin.php` / `Engine.php`. It does not implement another billing engine.
`MailTemplates.php` supplies shared rendering, validation and preview redaction.
`Engine::email` still enforces the staging recipient allowlist and deduplication;
the outgoing message contains its secure link while stored previews redact it.
The main plugin registers contact observation only on the staging hostname.

Admin and Editor retain operational capability. Gateway credentials and API
diagnostics still require manage_options. Nonces protect all mutation forms.
Public routes cannot read the Admin workspace, logs or templates. No secrets,
plaintext identification PINs, or reusable login links are exposed in previews.

## Verification and remaining limits

- 100 dependency-free assertions pass using simulated WP, database, mail and
  provider adapters; all PHP files pass syntax checks.
- Real PR CI run 46469371127 passed for code commit 6fee481.
- Installed 0.2.0 then 0.2.1 through the staging WordPress plugin updater.
- Browser verified overview with three existing test subscriptions; customer
  search QPTEST03 returns one record; product editor desktop/mobile; email log
  with three historical verification emails; template save with original defaults.
- Initial browser checks had no paid orders or enquiries. A subsequent authorized
  end-to-end contact test on 30 November created enquiry #25, reference
  BV-CONTACT-20261130-A. Form success, persisted content, completed status and
  staff note were browser-verified. WP Mail Logging successful records #18
  (Admin notification to the existing info@bilvask.fo) and #19 (confirmation to
  info@mediatron.dk) were verified at 17:09:30/32 as displayed in that log.
  Inbox delivery was not independently verified. Provider tests were not resumed.
  Contact emails remain in WP Mail Logging; the workspace email-history view
  currently contains subscription messages only.
- Responsive checks: 1440×1000 desktop and 390×844 mobile; temporary viewport reset.
- Third-party review/setup advertisements are hidden only inside this workspace.
- Existing contact templates are preserved in the enquiry plugin and are not
  editable here. Subscription templates are editable here. No bulk destructive
  actions, CSV export or historical email import are included in this version.
- Read views scan records in batches before filtering/pagination. This is suitable
  for the current small dataset; indexed SQL filtering should precede large-scale use.

Production and Starvsportal2 were not changed. Tron's report that card submission
and the subscription model work is recorded as user-confirmed; the last agent-run
provider test remained blocked by disabled Clearhaus subscription support. Bilvask's
dedicated Quickpay/Clearhaus connection will be tested later when accounts are ready.

## Recovery

No schema change or destructive migration. Previous ZIP 0.1.5 is retained locally.
Reinstalling it rolls back code while retaining records/options (including new
templates/enquiry history, which old code will not display). A database restoration
was not tested or performed. This is not authorization to publish to production.
