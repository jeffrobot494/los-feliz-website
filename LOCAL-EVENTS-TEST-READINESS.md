# Local Events development readiness

## Current status — alignment completed November 20, 2026

All four differences identified in the audit below have now been addressed on the actual Local site:

| Item | Verified current state |
| --- | --- |
| WordPress | Updated through Local's updater to **7.1.5**, matching hosted |
| Timezone | **America/Los_Angeles**, with the current UTC offset -8 |
| Saved Adopt content | Existing guarded Happy Tails 1.0.1 migration applied; no old branding remains in the rendered Adopt page |
| Instagram Adopt site tags | Migrated to `happytails`; the updater reports no remaining page/tag changes |
| Adoption form lookup | `Adoption application`, resolving existing Fluent Forms form ID 3; form markup renders on Adopt |
| Theme files | All **84 files** now match the packaged hosted LFAR 0.2.6 release byte for byte |
| Local services | Site is running in Local |
| Saved SQL export | `app/sql/local.sql` refreshed from the aligned database so future copies use the updated settings/content |

Verification after alignment:

- Home, Events, Adopt, and the public REST index return HTTP 200 with the normal active local plugins.
- Events renders Upcoming and Past sections. Home and Events raw page content hashes are unchanged.
- Home and Adopt render Happy Tails. Adopt renders the actual adoption form and no old Happy Tales wording.
- The date parser interprets November 28, 2026, 2 pm as **22:00 UTC**, as expected in Los Angeles.
- The existing hourly Instagram job remains scheduled. No permanent HTTP/cron restrictions were added; restrictions used by the CLI migration applied only to that process.
- Theme patterns already passed the full block validator in the preceding audit; the alignment changes no pattern markup.

Private database and core backups, the guarded migration plan/recovery record, and validation results are under the ignored `wordpress-exports/local-alignment-backup/` directory. The original saved SQL snapshot is retained there too. The migration helper was invoked from the CLI and was not installed as a persistent plugin. The hosted site was not modified.

Local is ready for Events implementation and functional testing. This alignment addresses the identified differences; it does not claim an exact copy of all current hosted records, cached Instagram media, or inaccessible private server files. The historical findings below describe the state **before** alignment and are retained for context, not as outstanding work.

### Existing runtime notice

Local's installed PHP 8.2.30 Imagick extension emits an ImageMagick build-version warning in CLI output. It predates this alignment; verified web pages return normal responses and the event/date/form checks pass. It is separate from the four local/hosted differences addressed here. Do not hide the warning by broadly suppressing WordPress errors. If image processing becomes part of a failing test, check Local's PHP service package before changing application code.

## Historical audit — before alignment

Checked November 20, 2026. This audit did not modify the existing Local site, its database/configuration, or the hosted site. Disposable database copies were used for PHP runtime checks, with external HTTP and automatic cron blocked and plugins disabled. The actual stopped Local database files were also copied and queried separately to verify that findings from its older SQL export still applied. Both temporary audit database servers were shut down afterward.

## Verdict

The checkout is a valid starting point for implementing and testing the Events revision. It is not a complete current production replica. Correct the test site's timezone before event-date acceptance tests, and use a current hosted baseline for final cross-page regression and deployment checks.

## Verified comparisons

| Item | Finding | Consequence |
| --- | --- | --- |
| Local theme connection | `C:/Users/jeffr/Local Sites/los-feliz-animal-rescue/app/public/wp-content/themes/lfar` is a junction to this repository's `theme/lfar` | Repository edits already reach the Local theme; no theme copying is needed for ordinary development |
| Theme version | Both repository and current hosted `style.css` are 0.2.6; the public style file matches byte for byte | The local theme is not an old pre-release version |
| Hosted public assets | `base.css`, `home.css`, `adjust.css`, `forms.css`, `home.js`, `instagram.js`, and `adopt.js` match repository files byte for byte | Relevant current public theme assets align |
| Last packaged hosted release | Every repository theme file matches the release-build copy except `functions.php` | No Events-specific file drift was found against that release baseline |
| Exact source difference | Local adoption form lookup is `adoption`; packaged hosted lookup is `Adoption application`. The actual Local form is titled `Adoption application` | An existing unrelated local lookup mismatch; reconcile before adoption/form regression tests and preserve the correct target lookup in the release ZIP |
| WordPress core | Local 7.1.4; current hosted HTML reports 7.1.5 | Suitable for initial implementation; align/test the current hosted core version before final acceptance |
| Timezone | Both the actual Local database copy and its SQL snapshot use UTC; hosted snapshot and current hosted public REST metadata use `America/Los_Angeles` | Must align the development test site to Los Angeles before validating event end times and archive transitions |
| Local services | Configured PHP 8.2.30, MySQL 8.4.0, nginx 1.26.1; site web/DB ports were stopped | Start the Local site before interactive browser, editor, or default-WP-Cron testing |
| Local saved database | `app/sql/local.sql` last modified November 5 | Do not mistake this saved snapshot for a current full hosted database |
| Hosted snapshot | Available private export is from November 19, before the live Happy Tails saved-content update | Useful baseline, but importing it alone will not reproduce the latest live Adopt content |

Public asset reads cannot prove that every currently deployed PHP file matches the local checkout. No authenticated hosted filesystem/database access was used. Full PHP-source parity is verified only against the last packaged release, not the current live filesystem.

## Events and Home content

- Local and November 19 hosted database copies contain the same raw Events content hash. Both use the 48-byte `lfar/page-events` pattern reference, rather than an independently saved Events block tree.
- The actual stopped Local database copy confirms exactly the same Home, Events, and Adopt raw content hashes as the saved Local SQL snapshot. Local's newer table-file timestamps do not indicate newer content for those pages.
- Whitespace-normalized rendered Events text matches between both snapshot runtime renders and the current hosted public Events response.
- Both contain the same pattern-backed Home content. No homepage content migration is needed for the planned shared data-source integration.
- Current hosted public Events metadata reports the same Events page ID (28) and modification time (November 4, 2026, 17:52:34) as both database copies. This supports the same baseline, but public rendered content is not an authenticated read of raw block content.
- Current hosted Adopt modification time is November 19. Local and the earlier export retain the older saved Happy Tales content; use the existing guarded Happy Tails migration or a current export when preparing whole-site regression tests. Do not rerun a package builder that overwrites unrelated working-tree changes.

## Executed checks

1. Compared repository files with Local's linked theme and with the packaged 0.2.6 release-build directory.
2. Read the hosted Events page, public page metadata/content, public timezone metadata, and the listed public theme assets.
3. Initialized a disposable loopback-only MySQL audit database under the ignored `wordpress-exports/events-setup-audit/` directory, importing copies of both SQL snapshots into separate audit schemas.
4. Loaded WordPress 7.1.4 and a copied repository LFAR theme against each isolated database. Both registered the Events pattern, rendered Upcoming and Past sections, and passed an event-date parser smoke check. Theme activation fields in the exported hosted copy were restored only inside the disposable copy, as the export leaves them empty.
5. Confirmed both snapshots use the event tags `event events`. The older Local snapshot contains 114 cached Instagram posts; the hosted snapshot contains 121. Neither count establishes a permanent event archive.
6. Ran `node tools/check-blocks/check.mjs`: all theme patterns passed, including the 28-block Events pattern and 80-block Home pattern.
7. Copied the stopped Local MySQL data directory into a separate private workspace directory, verified the audit server's data path, and read only the relevant settings, page metadata/content hashes, and form titles. Confirmed active LFAR, UTC timezone, matching page baselines, and the local adoption form title mismatch. No original Local table files were opened by the audit server.

These checks verify server rendering, source relationships, and block validity. They do not constitute browser visual QA, authenticated live editor inspection, plugin-interaction testing, a live Instagram API test, or default WP-Cron execution. The audit deliberately prevented external Instagram calls and scheduled work.

## Before implementing/testing Events

1. Start Los Feliz Animal Rescue in Local. The configured domain is `los-feliz-animal-rescue.local`; the site HTTP and MySQL service ports are 10010 and 10011 respectively in the inspected Local configuration. Prefer Local's own start controls over hand-starting its managed services.
2. On the development copy, set Settings → General → Timezone to **Los Angeles** (`America/Los_Angeles`), matching production. Do not use a fixed UTC-8 offset because it does not follow daylight saving time.
3. Keep the junction to the repository theme. Build the new plugin locally as described in the implementation plan, and use explicitly marked dummy events to test all archive states.
4. Use the current checkout for Events development. Reconcile the unrelated adoption-form lookup before full form regression tests: the actual Local form title is `Adoption application`, while the checkout searches for `adoption`. Do not accidentally ship this mismatch over the correct hosted form lookup. The audit did not change the code.
5. Test both pattern-backed and independently saved Events page fixtures; the latter remains important migration coverage even though this baseline is pattern-backed.
6. For final whole-site regression, use a fresh hosted export if available, or carefully reconcile the November 19 snapshot with the already-delivered Happy Tails update. Do not restore an old full database over production or the owner's current work.
7. Match WordPress 7.1.5 in the final test environment and test with the intended active plugins. Existing isolated Happy Tails test tooling disables HTTP/cron, so it is appropriate for deterministic tests but cannot validate the automatic hourly scheduler.
8. Test default WP-Cron separately in a normal local/staging environment. Make intentional choices about live Instagram access; synthetic fixtures and mocked responses should cover most automated tests without touching real settings.

No full local rebuild is required to begin Events development. Timezone alignment and starting Local are the immediate prerequisites for realistic interactive event-date testing; current whole-site data/core parity is a final release requirement.
