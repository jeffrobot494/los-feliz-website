# Events release validation — November 20, 2026

## Candidate and actual Local installation

- Theme: **LFAR 0.3.0**. Permanent plugin: **LFAR Instagram 1.0.0**.
- Actual Local: WordPress **7.1.5**, timezone **America/Los_Angeles**.
- The Local database was backed up before plugin installation, under the ignored
  `wordpress-exports/events-local-backup/` directory. The prior theme ZIP is retained there.
- Final Local plugin files match release source byte for byte. Existing connection
  options/token and raw Home, Events and Adopt page hashes were preserved.
- One hourly Instagram job is scheduled on Local. No fixture account/records were
  installed there. No manual fetch was invoked during installation.
- Local's Events page remains its original pattern reference and needs no page
  content migration. At installation no qualifying cached event posts existed:
  actual Local shows zero upcoming and zero archived events until qualifying imports.
- No hosted site or Railway deployment was changed. Hosted deployment remains subject
  to review and authorization for a named target.
- Final read-only HTTP checks of actual Local Home, Events, About, Get Involved and
  Adopt all returned 200 without fatal errors. Events includes its search interface
  and no development fixture content. The separate preview reports 83 past events
  across five pages.

## Executed automated checks

| Check | Result |
| --- | --- |
| `python tools/events/dev-environment.py test` | **98 passing WordPress integration assertions** |
| `python tools/events/dev-environment.py lifecycle` | Fresh-process inactive fallback, activation, and plugin independence from LFAR theme pass |
| `python tools/events/dev-environment.py legacy` | Legacy-declaration activation is safely rejected; updated theme/plugin restored |
| `python tools/events/cron-process-test.py` | Ordinary visit spawned default WP-Cron, executed mocked importer successfully and retained hourly recurrence |
| `node tools/events/events-js-test.mjs` | Debounce, request cancellation, stale-response rejection, retry, Escape, URL and popstate tests pass |
| `node tools/check-blocks/check.mjs` | All 12 theme patterns pass; Events contains 17 valid blocks |
| PHP `-l` on changed/new runtime and test PHP | Pass |
| `node --check` on Events scripts | Pass |
| `git diff --check` | Pass |
| `python tools/events/package-release.py` | Prior 84-file hosted package baseline verified, ZIP structure/content hashes checked |

The integration assertions cover exact **20/20/20/20/3** pagination, full-caption
body-only matches, case/hashtag normalization, AND terms, literal `%`, `_`, brackets
and SQL-like punctuation, accent-sensitive literal matches, malformed UTF-8 and other
inputs, original-caption searching despite WordPress content filtering, length/page bounds, removed tags,
retained disqualified records, local eligibility re-evaluation, repeat upserts,
large string IDs, timezone/DST/range formats, end boundaries without synchronization,
undated fallback, tie ordering, Home/Events agreement, archive availability without
token/cache or despite legacy hidden IDs, recoverable writer locks, sanitized sync
failure, two-page import bounds, archive-image survival, failed image retry,
successful versioned replacement and signed-URL stability, public endpoint shape,
real server links/forms, no manual refresh UI, and retained data after deactivation.

Saved-page migration tests cover pattern references and independent saved blocks,
custom copy preservation, idempotent transformation, ambiguous layout rejection,
active editor locks, stale previews, exact reversal and refusing reversal over later
edits. The optional helper is not installed on the actual Local site.

## Browser and HTTP checks

The disposable WordPress copy uses separate code/config/content/database state,
with the updated theme/plugin linked to this checkout and Fluent Forms active.
Its external HTTP and automatic cron are normally blocked. Only the dedicated
cron test temporarily enabled visit-triggered execution with a local transport
mock, and restored its config/options afterward.

- Inspected the Events desktop and **390 × 844** mobile layouts in the in-app browser.
  The mobile page measured a 390-pixel viewport with no horizontal overflow.
- Used live full-caption search, a hashtag shortcut, filtered numbered pagination,
  Back and Forward, zero results and Escape-to-clear. Upcoming stayed separate.
- Checked keyboard focus styling and a real Tab move from search to its submit button.
- Verified initial server HTML over HTTP independently of JavaScript: hashtag
  search, body-only search, and page 5 show the correct results and counts.
- Events and Home request no caching; the read-only Events endpoint returns
  `Cache-Control: no-store`. Hosted reverse proxies still require target verification.
- WordPress **code-editor** saved an archive label attribute, reopened it correctly,
  and restored the original wording. Registered content attributes carry `role: content`
  for use inside the theme's protected content-only layout.
- Desktop screenshot: `wordpress-exports/events-delivery/screenshots/events-desktop.jpg`.

## Explicit verification limits

- The WordPress **visual editor canvas remained blank** in the in-app browser for
  both pattern-reference and independently saved variants. A desktop Chrome attempt
  could read the login page but native input reported unavailable geometry. Visual
  editor selection/field editing must therefore be checked in a normal browser
  before hosted deployment. Code-editor save/reopen and block validation passed;
  they do not replace that interaction check.
- Reduced-motion handling and image-error fallback are implemented; their runtime
  browser conditions were not independently forced. Image retry/replacement was
  exercised through actual WordPress image functions with mocked downloads.
- Network-failure/retry and stale-response behavior passed deterministic script
  tests; the browser transport was not independently throttled or interrupted.
- Live Instagram responses, the actual hosted private baseline/cache configuration,
  and the next real scheduled sync remain unverified. The cron test exercised the
  real default background path with mocked API responses, not the live Meta service.
- Railway source packaging includes the plugin, but no Railway build/deployment
  was performed. Its nonpersistent-media limitation is documented in its README.

## Package contents

`wordpress-exports/events-delivery/` contains the full 91-file theme ZIP, the
four-file permanent plugin ZIP, the one-file optional migration-helper ZIP,
`MANIFEST.json` with every included file/hash, and `SHA256SUMS.txt`.
Only four pre-existing theme files differ from the verified hosted 0.2.6 package:
`functions.php`, `inc/instagram.php`, `patterns/page-events.php`, and `style.css`.
Seven new theme files supply the fallback, Events rendering, blocks and assets.
Home pattern/styles and all unrelated theme files match that baseline.

Fixtures, test accounts, databases, uploads, backups, credentials and private logs
are excluded from every distributable ZIP. The disposable preview retains only
its explicitly named development records for owner review. Use
`python tools/events/dev-environment.py fixtures cleanup` for targeted removal.

## Human-review fixture update

The disposable preview now uses a separate varied dataset: eight existing theme
photos, distinct titles/caption lengths, an ongoing range, future evening and newest
undated posts, all-day and single-time dates, tied ISO/US dates, cross-month/year
ranges, invalid and older undated dates, separator/body-only search terms, literal
punctuation, mixed-case tags, Unicode, fallback imagery, identical captions with
different IDs, and one retained ineligible record. Counts remain 83 past / 3 upcoming.
The loader checks counts, ongoing/undated classification, equal dates, duplicate
identity, invalid dates and targeted search results. Browser verification confirmed
`marigold` finds the caption text after a separator while the displayed excerpt
omits that word. See `EVENTS-PREVIEW-CASES.md` for review links and expected results.
Only fixture tooling/documentation and disposable data changed in this update;
the installed Local plugin, production code and release ZIPs are unchanged.

## Full-card link update

Events cards now extend their native Instagram link across the title, date,
caption and card spacing. Hashtag links remain separate archive-search targets.
Browser hit-testing verified title/date/caption targets resolve to the Instagram
link, and an actual title click opened that post in a new tab. A hashtag click
still searched the archive and preserved all three Upcoming cards. The change
uses CSS and native links, with a keyboard focus outline around the card.
PHP syntax and whitespace checks passed, and the theme release ZIP/manifest were
rebuilt. No homepage rendering, plugin code or stored records changed.
