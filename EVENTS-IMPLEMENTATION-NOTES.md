# Events implementation record

## Baseline and ownership

Development starts from LFAR 0.2.6 and the November 20 Local alignment. The
pre-existing Happy Tails, Railway, README, ignore, and planning changes remain.
No applicable AGENTS.md was found in this checkout or its parent directories.

The Local theme is linked to `theme/lfar`; edits there affect Local immediately.
Use a separate database/content directory for fixture and failure tests. Hosted
deployment requires a named target and authorization after local review.

| Responsibility | Intended owner |
| --- | --- |
| Connection/options, caption/date parsing, recent feed, settings | `plugins/lfar-instagram/includes/integration.php` |
| Durable records, locks, queries, upgrades, scheduling lifecycle | `plugins/lfar-instagram/` |
| Existing feed cards and replacements | `theme/lfar/inc/instagram.php` |
| Plugin-inactive read-only compatibility | `theme/lfar/inc/instagram-fallback.php` |
| Events blocks, card presentation, search enhancement | `theme/lfar/inc/events.php`, `blocks/`, `assets/css/events.css`, `assets/js/events.js` |
| Narrow saved-page migration, fixtures, integration checks, packaging | `tools/events/` |

The plugin loads before the theme. The updated theme loads its read-only fallback
only when the plugin is absent. Install the updated theme before activating the
plugin; activation must reject a legacy theme that declares the same functions.
One existing hourly hook and bounded image follow-up remain. Theme switching
must no longer remove plugin-owned schedules.

Archive images live under a separate uploads subdirectory. Account and media IDs
remain strings. A recoverable database option lock serializes ingestion and
upserts. The public query service applies classification, literal caption search,
counts and pagination in SQL, with no dependency on connection or feed cache.

Search wording attributes declare `role: content`, so WordPress keeps this block
editable within its protected content-only section. See the official
[WordPress pattern editing guidance](https://make.wordpress.org/core/2026/03/15/pattern-editing-in-wordpress-7-0/).

Events pattern changes replace only the two list groups. Home pattern, saved
content, styles and card design remain unchanged. The homepage uses the shared
archive query through the existing backend lookup and compatible card shape.
