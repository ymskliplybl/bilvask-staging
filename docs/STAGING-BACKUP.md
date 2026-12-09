# Staging preservation — 9 December 2026

## Backup status

**Backup integrity and reconstruction inputs verified; no isolated restore tested.**

All five archives and wp-config.php are saved in the git-ignored
`artifacts/staging-backup-2026-12-09/` folder (140,733,744 bytes in total).
All four ZIPs passed full CRC checks, with no unsafe paths; the database gzip
fully decompressed to 2,483,984 bytes of SQL with its completion statements.
SHA256 checksums, file sizes and verification results are saved beside them in
SHA256SUMS.txt and verification.json. These hashes are a local integrity baseline,
not an independent comparison with provider-side hashes.

The export contains 47 tables for active prefix clk3616dbbf05_, matching the saved
configuration's staging database wpstaging_1795180219. The 125 tables with other
prefixes observed in phpMyAdmin are not part of this active WordPress export.
Expected subscription IDs 31, 42, 53, 77, 96, 103, 126, 142, 167 and 171 are present;
13 subscription, 14 order and 14 attempt tuples were found. Encrypted Quickpay
settings and scheduler options are present, as are all eight authentication key/salt
constants in wp-config.php. Decryption was not executed.
All 17 subscription files exactly match the packaged 0.2.18 artifact. Parent and
child theme stylesheets, uploads and extra wp-content files are included.

Completion: saved the correct 8,860-byte staging root configuration as
`staging-root.htaccess`, matching the Simply editor text fingerprint. The supplied
13-byte `htaccess` is only backup-directory protection. No user-downloaded
version.php was present; the execution log identifies WordPress 7.1.5. Saved the
official matching core ZIP and extracted its version.php as core-version.php.
All 3,783 official WordPress.org core file checksums and core ZIP CRC passed.
This supports standard-core reconstruction, not a byte-for-byte deployed core image.
The recovery folder now includes RESTORE.md, updated manifests and the execution log.
No further files from the supplied wp-content screenshot are needed: cache and
upgrade files are disposable; remaining files are in the four content ZIPs.

UpdraftPlus 1.26.17 reported “The backup succeeded and is now complete” at
2026-12-09 00:09:52 in its displayed server time (Simply File Manager showed
01:09 Copenhagen). Set bb179239d99f is manually retained, with no scheduled
backups or remote storage configured. UpdraftPlus was then deactivated; WordPress
confirmed “Plugin deactivated” and shows its Activate link. No subscription purchased.

Simply File Manager confirms these files under
`staging-1795180219/wp-content/updraft/`:

| File suffix (prefix `backup_2026-12-09-0008_Bilvaskfo_bb179239d99f-`) | Updraft displayed size |
| --- | --- |
| db.gz | 328.31 KB |
| plugins.zip | 91.97 MB |
| themes.zip | 16.94 MB |
| uploads.zip | 24.97 MB |
| others.zip | 8.21 KB |

Tron downloaded all five archives after automated downloads failed. The
backup execution log has also been saved and identifies the exact core version.

Staging `wp-config.php` was successfully downloaded and copied to the git-ignored
`artifacts/staging-backup-2026-12-09/` folder. SHA256:
`a63912f2a95ec90c94fbbd89f85631a7097e1c2e4a23231e3f6d25fe74a9203f`.
Treat this file and the database archive as confidential. Do not commit or share them.
The root configuration gap is resolved by the editor copy and the core dependency
by the verified official matching package. The 47 active WordPress tables are
preserved; this is not an export of all 172 tables on the staging database.

No isolated restore has been attempted. Disable outbound mail, cron and payment
access in any restore before running WordPress. Quickpay encrypted settings depend
on existing WordPress secrets; cron's raw URL is held separately in Simply, not the
database. The database snapshot was taken before UpdraftPlus deactivation, so disable
that plugin in a restored copy rather than assuming it is inactive in the snapshot.

## Keeping staging running

Simply's WordPress overview still displays deletion **11 December 2026 14:11:11**.
Neither its overview nor staging Manage WordPress page exposes an extension control.
Its support search returned no documented extension procedure. This does not prove
support cannot extend it; provider confirmation is required. No extension, migration,
paid service, production copy or support message was performed.

Suggested question for Simply support: “Can you postpone automatic deletion of
test environment 16845, staging1795180219.bilvask.fo, currently scheduled for
11 December 2026 14:11:11, without changing production? Please confirm the new
deletion date and whether there is a charge.”

If an extension is unavailable, propose a permanent test installation with a separate
directory and database, restored from this staging copy. Obtain approval first.
A hostname change also requires reviewing the plugin's exact staging-host guards,
Quickpay callbacks/return URLs, WordPress URLs, mail recipients and cron job. Never
copy staging into production as a preservation workaround. Production untouched.


## Current 0.3.0 recovery update — 9 December 2026

Use the original content/core/configuration files plus bilvask-subscriptions-0.3.0.zip
as the subscription-plugin code overlay. The original 00:08 database is retained
unchanged as a historical snapshot. To preserve the latest #202 checkout/renewal,
use backup_2026-12-09-0117_Bilvaskfo_207c9aa5afa9-db.gz INSTEAD of the old db.gz,
never import both as additive snapshots. This fresh SQL contains 47 active WordPress
tables and both provider payment references (632273361 / 632273445).

The fresh database was made while UpdraftPlus was temporarily active. Disable
UpdraftPlus before starting a restored instance. Lifecycle QA was inactive at backup
time and must remain inactive; its 0.1.5 test utility is not a runtime dependency.
The original plugins archive contains an older copy of that inactive utility.
Original theme/uploads/other content files are reused; this is a code + fresh-database
update, not a new whole-host filesystem image. There is no schema change in 0.3.0.

ACCEPTANCE-0.3.0.md records the captured 333.13 DKK initial payment and 449.00 DKK
January test renewal, one attempt per paid order, one receipt per order and no repeat
handover. Code 003030 delivery was owner-confirmed. Receipt/Admin mail evidence is
transport acceptance. #202 is artificial test data, active and paid to 1 February;
exclude all test records from any production release. The January boundary was a
request-local QA clock, not a host-clock or global scheduler change.

Production remains untouched; publishing requires explicit approval. Current
Quickpay merchant branding is deliberately unchanged. Final terms/privacy text,
live release configuration, remote CI and separate release approval remain pending.
Staging still expires 11 December 2026 at 14:11:11 as previously displayed by Simply;
no extension confirmed. Tron handles the deadline. No isolated restore tested.
