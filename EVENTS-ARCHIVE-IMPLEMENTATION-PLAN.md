# LFAR Events archive: implementation handoff

## Purpose and approved scope

Implement the approved standalone Events prototype in the existing WordPress site. Instagram is the owner's event content editor. WordPress automatically imports recent event posts, keeps them permanently, and serves upcoming events plus a searchable past-events archive.

This file is an implementation plan, not evidence that implementation or deployment has occurred. The only new feature artifact already created is the standalone prototype.

The implementing agent should execute the development work, explain progress in plain language, and provide concrete owner instructions at each milestone. Do not ask the owner to make routine technical decisions. Do not publish or alter a hosted site merely because this handoff describes deployment: establish deployment authorization and the intended target first. Complete local work and reviewable packages before requesting any required deployment approval.

## Approved user experience

- Keep Upcoming events above Past events. Search and pagination apply only to Past events.
- Display 20 matching past events per page, newest event first.
- Search the complete saved archive, including full captions and hashtags, not just currently visible cards or caption excerpts.
- Search is case-insensitive; `adoption` and `#adoption` behave alike. Multiple whitespace-separated terms narrow results: every term must match somewhere in the full caption, using literal substring matching as in the prototype. Punctuation must not become regular expression or SQL syntax.
- Update results after a brief typing pause, approximately 250 ms; reset to page 1 on a changed search.
- Include a result count, clear control, clickable hashtag shortcuts, numbered pagination, Previous/Next, and an empty-results state.
- Preserve search and page in the URL. Refresh, shared links, and browser Back/Forward must work.
- Use the theme's existing brand, fonts, photographs, and responsive layout. Preserve the prototype's overall UX; adapt markup for valid WordPress blocks and accessibility.
- The entire Upcoming or Past event card is clickable: its image, title, date, caption, and card spacing open the original Instagram post in a new tab. Hashtag shortcuts remain separate archive-search links. Use accessible native links, avoid nested links, and show a visible keyboard focus outline around the card. Full-card navigation must work without JavaScript. The prototype's simulated post dialog is for testing only and must not ship on the real page.

## Owner controls: final decisions

Only these controls are required:

| Area | Controls |
| --- | --- |
| Events page editor | Hero photo, introduction, section headings, search label/placeholder/help wording |
| Settings → LFAR Instagram | Existing connection/access token, Instagram account ID, event hashtags; read-only connection/sync status and errors |

Default event tags are `event events` (either qualifies; matching ignores capitalization). Do not add an event editor, manual creation, visibility flag, hide/restore controls, manual sync/“Update now” button, or duplicate settings screen.

Other Instagram-powered sections already have settings and hide behavior. Preserve their behavior and saved settings; do not broaden this feature into removing those controls across the site. The new Events queries must not depend on the legacy hidden-post list. Remove the existing manual-fetch button from the shared settings screen and its user-facing handler path while retaining normal scheduled fetching. Saving a newly configured connection may initialize the normal hourly job; do not silently turn ordinary settings saves into manual refreshes.

## Explicit exclusions

- No initial Instagram history import or older-page traversal.
- No historical refresh job.
- No deletion detection or deletion propagation.
- No host/system cron setup; use WordPress's default scheduler.
- No ticketing, RSVP, calendar view, standalone event detail pages, external search service, or front-end framework.
- No homepage redesign, homepage content migration, or edits to `patterns/page-home.php` for this feature.
- No automatic deletion of stored archive data on plugin deactivation.

Future history import should be possible through the same storage/upsert functions. It is not part of this delivery. Older Instagram posts generally lack event hashtags, so do not promise a complete pre-existing history.

## Existing repository and verified integration points

Read `LOCAL-EVENTS-TEST-READINESS.md` before setting up tests. The November 20 alignment is complete: Local runs WordPress 7.1.5 with timezone `America/Los_Angeles`; the saved Adopt content and Instagram site tags have the guarded Happy Tails migration applied; the adoption-form lookup correctly uses `Adoption application`; and all 84 repository theme files match the packaged hosted 0.2.6 release. Home and Events remain unchanged pattern references. Local is running and its saved SQL export has been refreshed. These previously identified differences do not need to be fixed again. Continue to verify the actual target before deployment rather than assuming its private PHP/database state has never changed.

Workspace used for planning: `C:\Users\jeffr\Documents\los-feliz-website`. Resolve paths relative to the actual checkout if moved.

| Path / symbol | Role |
| --- | --- |
| `design/experiments/events-archive.html` | Approved self-contained, offline prototype; 83 past events, 3 upcoming; embedded fonts/images and simulated search |
| `theme/lfar/patterns/page-events.php` | Existing Events page pattern, static fallback cards, editable hero/headings |
| `theme/lfar/inc/instagram.php` | Existing connection, fetching, caption/date parsing, local images, scheduling, settings, and front-end replacements |
| `lfar_ig_events_split()` | Currently reads tagged cached posts, splits upcoming/past, caps past results at 24 |
| `lfar_ig_home_columns()` | Calls `lfar_ig_events_split()` and selects its first upcoming event; preserves cross-column deduplication by Instagram ID |
| `lfar_ig_column_card()` | Existing homepage/event card renderer |
| `lfar_ig_home_columns_html()` | Renders homepage next event, urgent need, and update cards |
| `lfar_ig_live()` | Currently requires a token and nonempty recent-feed cache; must not gate access to a permanent saved archive |
| `lfar_ig_fetch()` | Fetches recent posts and updates cached captions; currently skips replacement of already-downloaded images |
| `lfar_ig_cron`, `lfar_ig_cron_more` | Existing hourly fetch hook and bounded follow-up image work |
| `theme/lfar/functions.php` | Loads Instagram integration, maps Events assets to Home, creates initial pages |
| `theme/lfar/assets/css/home.css`, `adjust.css` | Existing layout and event-card styling |
| `theme/lfar/templates/page.html` | Shared header, page content, newsletter, footer |
| `tools/check-blocks/check.mjs` | WordPress pattern/block validation |
| `tools/happy-tails/` | Prior deployment/migration tooling; inspect for useful patterns, not as authority to rerun an unrelated release |
| `deploy/railway/README.md` | Preview deployment workflow; currently documents snapshot replacement and nonpersistent uploaded media |

Current cache constants retain 200 total posts and fetch two API pages of 50. Archive persistence cannot rely on that capped option array. Current cleanup deletes local images absent from the cache; protect archive images from it.

The homepage needs only a backend integration change: its existing next-event lookup can return plugin-backed event data with the same card data shape. Its page content, renderer/design, wording, and “See all events” link can stay intact. Check the live-mode guard and image URL helpers as well as the lookup itself.

Important: the working tree had numerous unrelated modifications when this plan was written, including Happy Tails changes. Inspect current status and applicable AGENTS.md instructions before editing. Preserve unrelated work and the completed Local alignment. Verify the actual deployment baseline; repository documentation may lag the hosted site. Do not run a prior build script that overwrites theme files as a shortcut.

## Proposed architecture

Use a small installable plugin, suggested source directory `plugins/lfar-instagram/`, for shared Instagram importing/scheduling/settings and durable event storage/query logic. The theme retains visual rendering and styles. If a better existing directory convention is present, follow it and document the choice.

There must be one owner for connection settings, one importer, and one hourly schedule. Prefer extracting shared integration code into the plugin while keeping compatibility wrappers for theme callers. Keep presentation functions in the theme where practical. Preserve existing option names/token constant support and other section behavior. Avoid running old and new integration code simultaneously.

Use an internal, non-public custom post type with no standard editing UI or default REST exposure. Store raw caption/content and normalized derived fields separately. Minimum fields:

- Account ID and Instagram media ID (logical unique identity; retain string IDs without numeric precision loss).
- Original caption, media type, permalink, and publication timestamp.
- Normalized hashtags, parsed title/excerpt, event start/end, whether a clock time was supplied, event eligibility, and effective sort date.
- Local image reference and enough import metadata to refresh/retry safely.

No website-content overrides or visibility field. Eligibility is derived from the configured event tags. Update previously saved records encountered in a sync even when their event tag has been removed, so they cease qualifying. Keep their stored data. Re-evaluate stored caption eligibility when event-tag settings change; this does not fetch unsaved historical posts.

Use core WordPress storage/query mechanisms appropriate to this scale, with prepared/escaped SQL only where needed. Avoid a custom database table unless evidence justifies it. Encapsulate persistence and queries so future changes do not leak into templates.

## Implementation steps and owner actions

### Step 1 — Inspect, establish baseline, and map responsibilities

Agent work:

1. Read repository instructions, inspect Git status, runtime versions, theme/plugin structure, and current deployment tooling.
2. Trace the shared Instagram integration, all callers, option names, scheduled jobs, image cleanup, and other page renderers.
3. Inspect how the current Events page is stored: unresolved pattern reference versus independently saved blocks. Use local/disposable WordPress if available; do not assume theme uploads rewrite saved content.
4. Identify a safe local development instance and an accurate release baseline. Use a disposable copy for destructive tests.
5. Record a concise code ownership map and intended file changes before extraction.

Owner action: none if the local environment and baseline are available. If not, ask only for the missing local-site/export or target information. Do not request credentials be pasted into source files or committed.

Completion evidence: baseline identified, unrelated changes protected, and a single-importer extraction strategy documented.

### Step 2 — Create the plugin and durable storage

Agent work:

1. Add plugin bootstrap, internal record type, schema/version upgrade handling, and storage functions.
2. Implement upserts keyed by account/media ID, with duplicate prevention and error handling. Enforce a single writer for scheduled ingestion; retries must be idempotent.
3. Preserve the existing connection/settings option names and `LFAR_IG_TOKEN` support; ensure no token reaches logs, public HTML, REST responses, or delivery ZIPs.
4. Extract shared importing/scheduling/settings code without duplicating function declarations or breaking existing theme callers. Do not merely include theme files from the plugin: plugin operation must not require that theme to be active.
5. Use activation/deactivation handling to maintain one scheduled job and remove owned jobs on deactivation. Preserve records/settings/images on deactivation.
6. Handle existing matching cached posts deliberately: copy already-local qualifying data through the same upsert path, idempotently, to preserve any current next event. This is a local data migration, not an Instagram history import. Do not invent archive entries from sample page cards.

Owner action: none during development. The agent installs/activates the plugin on the approved local instance.

Completion evidence: plugin activates cleanly, repeated migration/import creates no duplicates, settings persist, and the theme has a safe plugin-inactive path without fatal errors.

### Step 3 — Connect scheduled recent-post importing

Agent work:

1. Keep the existing bounded recent-post window, initially the existing newest 100 posts. Do not follow pagination beyond that window.
2. Feed matching posts and previously imported records found in that window through the durable upsert path.
3. Use a bounded, recoverable lock to prevent hourly, follow-up, and activation work from overlapping; release it on failure and allow recovery from abandoned runs.
4. Keep the last successful data on API errors. Track last successful sync and useful, sanitized errors separately.
5. Keep image work bounded. Preserve the old usable image until replacement succeeds, use versioned image references or equivalent cache handling, and retry failed downloads later. Do not use an expiring signed source URL as a permanent archive image. Avoid deciding an image changed merely because its signed URL changed.
6. Isolate archive-owned images from legacy feed cleanup, or explicitly exclude referenced archive images. Confirm other sections can still resolve their images.
7. Preserve existing non-event feed caching and section behavior. No automated record removal when a post disappears from the response.
8. Remove the user-facing manual refresh action/button. Keep the normal hourly WP-Cron schedule; follow-up batches for bounded image processing are acceptable, not a second polling system.
9. Ensure stored content remains available during temporary connection failure or disconnection. Do not require a current token or nonempty recent cache to query the saved archive.

Owner action: normally none. If a valid connection is missing, explain exactly where to configure it in Settings → LFAR Instagram. Do not add an Update now instruction.

Completion evidence: scheduled hooks update events safely; old events/images survive feed-cache pruning; no duplicate schedules or manual-refresh UI remains.

### Step 4 — Implement shared dates, search, and pagination

Agent work:

1. Reuse the existing tested caption/date parser; support its documented written dates, ISO dates, US dates, AM/PM times, and date ranges. Use the WordPress site timezone, not the host timezone.
2. Preserve current classification: a dated event remains upcoming through its end; an undated post is upcoming only while it is the newest qualifying event post. Other undated posts are past.
3. Upcoming order: ascending event end, followed by the eligible newest undated event. Past order: descending event end, or publication timestamp for undated entries, with a deterministic tie-breaker.
4. Put these rules in one query service. Do not calculate search/pagination independently in browser code. Do not inherit the old 24-result archive cap.
5. Implement case-insensitive literal multi-term search across full captions/hashtags. Escape LIKE wildcards for literal input. Normalize leading `#` consistently with the prototype.
6. Filter eligible past events first, count the matching set, order consistently, and then apply a 20-record limit and offset. Return counts/page metadata from the same rules.
7. Validate scalar query/page input, cap search length (prototype: 160 characters), clamp invalid/out-of-range pages, and use dedicated Events parameters that do not interfere with WordPress's global search/main query.
8. Expose a read-only public endpoint returning only card data/rendered results and pagination metadata. Share query and rendering code with initial HTML. Never expose raw internal records or settings.
9. Avoid caching initially unless justified. If a page cache exists, ensure the next-event transition and archive results refresh within a documented reasonable interval; database time-based queries alone cannot invalidate full-page caches.

Owner action: none. Explain the undated-post fallback and recommend captions include explicit year/date and AM/PM times.

Completion evidence: shared query tests cover date boundaries, sorting, search semantics, page totals, malformed input, and archive availability without Instagram access.

### Step 5 — Build the Events blocks and theme integration

Agent work:

1. Register explicit Upcoming events and Past events archive dynamic blocks, with simple editor previews. Use server rendering and stable block attributes; avoid a large editor framework/build chain unless already needed.
2. Let the owner edit the agreed page text in ordinary blocks or clearly labeled block attributes. Keep functional layout content-locked/protected consistently with the theme.
3. Adapt `page-events.php` and theme assets to the approved prototype. Use proper heading levels, visible labels/focus states, readable contrast, and responsive layouts.
4. Keep normal page header/newsletter/footer integration. Do not copy prototype-only navigation, demo banners/footer copy, embedded dummy dataset, or simulated post dialog into production.
5. Render initial results, search form, and actual pagination links server-side. No-JavaScript search submission must work. Use the same card renderer for live results. Extend the native Instagram link across the entire event card, including all text and spacing, while keeping hashtag search links independently clickable and avoiding nested links. Preserve new-tab behavior and provide a whole-card keyboard focus outline.
6. Add JavaScript only on Events: debounce input, cancel or ignore stale responses, maintain URL/history, restore state on Back/Forward, show loading and retry states, and leave usable server links/form when enhancement fails.
7. Preserve query text across pages; reset page on search/tag changes; handle Escape/clear and zero results. Announce counts accessibly without moving focus on every keystroke. Move pagination focus/scroll intentionally after navigation.
8. Route homepage event selection through the plugin-backed query, returning the compatible record shape expected by `lfar_ig_column_card()` and image/date helpers. Preserve the Instagram ID used to prevent duplicates across homepage columns.
9. Adjust live-mode guards so saved event cards are not suppressed just because recent-feed/token state is unavailable. Preserve other columns and the Happy Tails rendering rules.
10. Do not modify homepage saved content, pattern, CSS, or card design unless a verified dependency makes a minimal adjustment necessary; explain that evidence before broadening scope.

Owner action: review the local page against the prototype, then try search, tags, and pagination. Explain how to change the hero/headings/search wording in the editor.

Completion evidence: Events UX matches the approved behavior, no-JavaScript fallback works, and Home requires no content migration or redesign.

### Step 6 — Safely update existing Events page content

Agent work:

1. Handle pattern-backed pages through the updated pattern where possible.
2. For independently saved Events content, prepare a narrow migration that replaces only the old event-list groups with the new blocks. Preserve hero photo, owner text/headings, unrelated blocks, slug, and page identity.
3. Make it idempotent, verify expected source structure, save a recoverable copy, and reject ambiguous layouts rather than overwriting them. Respect active edit locks and detect page changes between preview and application.
4. Provide a concrete migration preview/report and a safe reversal path that does not overwrite later owner edits. A deployment-only migration helper is acceptable; do not add an ongoing event-management screen.
5. Do not reset `lfar_pages_v`, delete/recreate pages, or replace all Events content with the default pattern.

Owner action: on the target site, review the listed Events page changes and run the provided migration step if the agent is not performing the authorized deployment. No homepage editor action is required.

Completion evidence: pattern-backed and saved-page variants both work; applying the migration twice has no extra effect; custom copy and recovery are tested.

### Step 7 — Seed fixtures and verify end to end

Agent work:

1. Create a development-only loader for about 83 past and 3 upcoming events, using actual persistence/upsert paths and local images.
2. Include repeated tags/keywords, title-only and body-only matches, date ranges, undated posts, equal dates, non-event candidates, and future events excluded from the past archive.
3. Clearly namespace fixtures and provide exact targeted cleanup. Do not overwrite credentials, schedules, or real entries. Guard loading to explicitly chosen development/disposable environments.
4. Test repeated imports, removed tags, tag-setting changes, missing dates, sync failures, image retry/replacement, lock recovery, and cache pruning.
5. Test 20/20/20/20/3 archive pagination, filtered page counts, case/# normalization, literal special characters, long/malformed input, zero results, reset, shareable URLs, Back/Forward, and stale response handling.
6. Verify timezone/end-time transitions without requiring Instagram updates, and agreement between Home's next event and Events' first upcoming event.
7. Test plugin active/inactive states and ensure no duplicate jobs, declarations, settings pages, or errors. Regression-check About, Get Involved, Adopt/Happy Tails, and homepage urgent/update columns.
8. Validate changed PHP syntax, meaningful WordPress integration behavior, editor save/reopen, and blocks. Run `node tools/check-blocks/check.mjs` with the appropriate dependencies; extend registration support for the new blocks if needed.
9. Visually inspect desktop and mobile in a real browser, plus keyboard/dialog-free navigation, reduced motion, image failure, loading errors, and no-JavaScript operation. If tooling blocks visual verification, explicitly report the remaining check rather than claiming it passed.

Owner action: test the preview and report UX changes before release packaging. The fixture loader/cleanup should be run by the agent where authorized, not require the owner to hand-create events.

Completion evidence: concise test report with commands/results, screenshots where available, and any remaining limits. Dummy records are absent from release data/packages.

### Step 8 — Package reviewable deliverables

Agent work:

1. Create a full installable updated theme ZIP containing the verified deployment baseline plus intended changes, and a plugin ZIP with correct top-level directory structure.
2. Include any deployment-only Events migration helper separately and clearly identify whether it stays active.
3. Bump relevant versions/cache identifiers and list included files and checksums. Keep tokens, exports, databases, accounts, uploads backups, fixtures, and private logs out of distributable ZIPs.
4. Provide step-by-step installation instructions and recovery instructions using the exact final filenames and WordPress menu labels.
5. Verify existing deployment scripts actually include the new plugin; do not assume theme-only packaging deploys it. Railway preview currently uses database snapshots and nonpersistent media, so explicitly handle plugin inclusion and preview archive-image survival or disclose those preview-only limits. Do not change production hosting/storage policy without need.

Owner action: inspect the preview and approve the intended deployment target/release when needed. If self-installing, download the supplied packages and follow the installation sheet; no code editing should be required.

Completion evidence: two installable ZIPs, migration mechanism if needed, verified installation instructions, and test report ready for review.

### Step 9 — Deploy and verify on the chosen target

Agent work / installation instructions:

1. Back up the target database, current theme/plugins, and uploads before changes. Retain the prior deployable theme.
2. Upload/install the plugin via Plugins → Add New → Upload Plugin, but coordinate activation with the theme update to avoid old/new function and schedule conflicts.
3. Use the compatibility strategy proven in local tests to activate the plugin and upload/replace the LFAR theme via Appearance → Themes → Add New → Upload Theme. If staging requires a different safe order, document that exact tested order; do not experiment on production.
4. Check Settings → LFAR Instagram: the existing account/token and tag lists should remain intact. Do not ask the owner to re-enter a working token.
5. Apply the narrow Events page migration only if required. Check the editor and frontend. No homepage page-content update is needed.
6. Confirm the normal hourly event is scheduled once. To test real syncing, use a legitimately tagged recent event and normal scheduled execution; developer tests may invoke internal code in the isolated test environment, but there is no owner-facing manual refresh.
7. Verify search, pagination, real post links, homepage agreement, and other Instagram sections. Explain that an empty archive is expected until real tagged events become past.
8. Remove any temporary migration helper once its report/recovery assets are safely retained, as instructed. Leave the permanent integration plugin active.
9. Report the target, deployed versions, migration outcome, scheduled-sync state, and any checks still waiting for the next real sync.

Owner action: if self-installing, perform the exact supplied dashboard steps; otherwise authorize deployment to the named target and let the agent carry it out. Publish/use event hashtags on Instagram going forward. After a sync is due, a visit reaching WordPress normally triggers it in the background; the initial response may still show old content, so a later refresh may be needed. A full-page cache can affect this behavior. Do not promise a strict hourly deadline.

Completion evidence: deployed versions verified, no dummy content present, no manual sync/hide/event-editor UI, and clear owner instructions.

## Final delivery checklist

- [ ] Permanent plugin storage and one scheduled importer; no historical import/refresh or deletion tracking.
- [ ] Archive works independently of current Instagram availability and the capped recent-feed cache.
- [ ] 20-per-page searchable Past events with working URLs and accessible live enhancement.
- [ ] Upcoming events remain above the archive; homepage uses the same next-event rules without a page rewrite.
- [ ] Owner edits only page presentation text/photos and Instagram connection/tag settings.
- [ ] No event editing, hide/restore, visibility field, or Update now control in this Events system.
- [ ] Other Instagram sections, existing site edits, credentials, and custom page copy preserved.
- [ ] Safe existing-page migration, installable theme/plugin packages, tests, and recovery instructions delivered.
- [ ] Local preview reviewed before any authorized target deployment; remaining verification clearly stated.

## Owner-facing completion explanation

Provide a short final note covering what changed, what was tested, where the owner edits page copy, where Instagram settings live, and the exact installation/deployment steps still required. Explain that future posts must carry a configured event hashtag and a clear date in the caption. Edits to posts outside the recent-post window will not automatically reach WordPress. The archive grows from imported tagged events; it is not a reconstruction of all previous Instagram activity.
