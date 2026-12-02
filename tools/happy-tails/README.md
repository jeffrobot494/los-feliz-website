# LFAR Happy Tails update

This one-time deployment consists of the LFAR 0.2.6 theme and a temporary
administrator-only migration plugin. See [UPLOAD-INSTRUCTIONS.md](UPLOAD-INSTRUCTIONS.md)
for the dashboard workflow, expected changes, and recovery steps.

## Build

Run `python tools/happy-tails/build.py` from the repository. It reads the named
2026-11-19 `.wpress` snapshot under `wordpress-exports/`, extracts its theme and
database into a private build directory, applies the eight targeted theme edits,
and bumps the theme to 0.2.6. It also updates those files in `theme/lfar/`.

The delivered full theme is based on the hosted snapshot, not unrelated local
changes. In particular its `functions.php` retains the hosted adoption lookup.
The script checks the expected source structure before editing the story row or
render condition. It produces updated-theme, original-theme, and temporary-plugin
ZIPs, installation instructions, and SHA-256 hashes in
`wordpress-exports/happy-tails-delivery/`.

Private exports, extracted databases, test credentials/logs, and output packages
are excluded from Git by `wordpress-exports/` in the root `.gitignore`. No
database, account records, connection tokens, or complete migration backups are
included in the theme/plugin ZIPs or the downloadable migration report.

## Validation

`test-migration.php` runs against a disposable WordPress installation and an
isolated loopback MariaDB imported from the hosted snapshot. It exercises:

- read-only planning, case-sensitive output, custom-tag preservation, and content escaping;
- stale page/tag previews, active edit locks, and permission/nonce rejection;
- atomic rollback when a database/query filter changes the result;
- successful application, repeated no-op application, and recovery;
- protection of newer content and unrelated settings during update/recovery;
- pattern-backed and independently saved Home pages, including ambiguous layouts;
- the real live-story render hook with arbitrary button wording;
- checksums rejecting incomplete theme uploads.

`setup-test.py` is the Windows fixture setup used for this session. It uses the
already-installed Local PHP/MariaDB/WordPress runtimes. It disables active plugins,
outbound HTTP, scheduled HTTP cron, and real Instagram tokens in the disposable
copy. It verifies that the database process uses the private test data directory
before importing anything. It never imports into the existing Local site or
Hostinger. Shut down that dedicated database after the test run.

`test-browser.mjs` uses the existing `tools/check-blocks` jsdom dependency to
execute the actual Adopt and Instagram scripts. It covers full and partial final
batches, renamed controls, and final links with/without the live feed. It also
prepares private migrated-page fixtures and custom-block metadata for the
repository's WordPress block validator.

Run the normal pattern check:

```text
node tools/check-blocks/check.mjs
```

After running the isolated PHP integration suite, run:

```text
node tools/happy-tails/test-browser.mjs
node tools/check-blocks/check.mjs wordpress-exports/happy-tails-build/migrated-blocks
```

`test-admin-save.php` runs in an admin POST context with
`DISALLOW_UNFILTERED_HTML` enabled and an additional destructive editorial save
filter installed. It verifies exact migration and recovery of the existing
markup, including all 19 SVG elements on the exported Adopt page. Version 1.0.1
uses controlled database updates for the planned fields, so the existing HTML
is preserved without changing user permissions or removing any site filters.

The HTML fixtures and database remain private under `wordpress-exports/`.
Historical design mockups remain unchanged; they are not theme inputs.
