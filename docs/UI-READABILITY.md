# Public typography and spacing — 9 December 2026

Tron requested a live mobile/desktop UI review using four annotated screenshots. Applied focused changes to the existing `bilvask-extendable` child theme on **bilvask.fo**, through Simply's existing file editor. Staging hosting was not edited.

- Supporting text now uses 14–16px: travel benefits/notes, service descriptions, form help, preview notices, fleet table, contact/footer and document text. Eyebrows and the development banner are at least 12px.
- Enquiry layout uses an explicit 36px row gap (32px on phones), replacing the percentage row gap that made the form overflow into the contact section. Phone form/contact boundary has 56px separation; contact content also has top padding.
- Notice padding is 22px desktop / 20px mobile. Adjacent form buttons have 12px horizontal spacing on desktop and vertical spacing on phones. Inputs use 16px text and comfortable heights.
- Travel benefits and explanatory feature cards stack on phones. Pricing cards use the existing readable single-column treatment through 900px; desktop retains the three-column comparison with Gull highlighted.
- Mobile shortcut labels are 13px. Cookie preference control sits above the fixed shortcuts.
- `functions.php` now versions `design.css` with its file modification time. W3 Total Cache reported “All caches successfully emptied.” No cache settings were changed.

## Verification

The saved live editor source was reloaded and compared exactly with the intended stylesheet and the one-line PHP change (normalizing CRLF/LF). Both local theme copies were updated. The pre-edit deployed source matched the local source before editing.

Browser review covered homepage, `/floti/`, `/solutreytir/` and `/gdpr/`, with checks at 360px, 390px, 768px and 1280px. No horizontal page overflow in the inspected layouts. At 360/390px the enquiry form/contact gap measured 56px and button gap 12px; notice text was 14px and padding 20px. At 768px pricing grid became one 460px column with 16px feature text. Desktop preserved three pricing columns and form buttons measured a 12px horizontal gap. Mobile menu opened/closed successfully. Document copy computed to 16px; fleet table amounts to 14px.

Unauthenticated public homepage HTML independently returned the new stylesheet version `1796807721` and retained the development notice after cache refresh. Browser rendering and public PHP enqueue execution succeeded. The existing local portable PHP executable could not start (exit -1058471934); no local PHP-lint pass is claimed. No new tools were installed and no payment or mail tests were performed for this presentation change.

## Source and rollback

Changed files: `wordpress/bilvask-extendable/design.css` and `functions.php`. Local original-project mirror has the same changes. GitHub synchronization uses `codex/ui-readability` with a draft pull request targeting `main`; the prior 0.3.0 merged release remains the historical baseline. The existing pull-request workflow also lints the child theme's PHP; its other checks and permissions are unchanged. See the pull request and the live backup manifest for the final commit and CI result.

`artifacts/ui-readability-2026-12-09/` contains the exact pre-edit files, current-file overlay, manifest and SHA-256 checksums. This is a theme-file delta, not a fresh database/full-site backup. The earlier complete live backup remains `artifacts/live-backup-2026-12-09/`; use this overlay for the latest theme presentation. No isolated restore tested.

## Preserved decisions

Tron explicitly deferred removal of test-site/development labels until the Quickpay credential update. All copy remains. Checkout and billing remain disabled; no payment profile, credentials, cron, subscription records, SMTP or email routing changed. No new plugins/services or CMS content import were used.
