# Hosted Events preflight — November 20, 2026

Target: [LFAR hosted WordPress](https://mediumorchid-crocodile-944465.hostingersite.com/).
Public read-only scan observed at **21:30 UTC / 3:30 pm Central**. No sign-in,
form submission, installation, configuration change or deployment was performed.

## Result

**No conflicting public change was found against the Events release baseline.**
This is a public-surface comparison, not verification of the private hosting
filesystem/database. Keep the theme-first/plugin-second installation order.

| Area | Observed result | Effect on release |
| --- | --- | --- |
| Public theme files | All **66 non-PHP files** in the packaged hosted 0.2.6 theme were fetched and matched byte for byte: CSS, JavaScript, images, fonts, icons, JSON, block templates and other public files | No public-file drift to merge into the theme ZIP |
| Theme version | Hosted `style.css` advertises **0.2.6**, matching the baseline | Expected predecessor of candidate 0.3.0 |
| Home | Page 8, last modified October 8; current public REST-rendered HTML exactly matches the earlier audit | No observed homepage content drift |
| Events | Page 28, last modified November 4; current public REST-rendered HTML exactly matches the earlier audit | Supports the existing baseline; public output cannot prove the raw saved blocks are still a pattern reference |
| Adopt / Happy Tails | Same page modification time as the prior audit. HTML is identical after excluding generated form-instance/input IDs, request-path fields and randomized hidden honeypot labels | No observed owner-copy or form-definition change; the raw byte difference is generated form markup |
| WordPress | Pages advertise **7.1.5** | Matches tested core |
| Site timezone | Public REST index reports **America/Los_Angeles**, UTC offset -8 | Matches tested event-date configuration |
| Fluent Forms | Hosted assets advertise **6.2.17**; the actual Local plugin header also reports **6.2.17** | No observed Local/hosted version mismatch. Older deployment notes listing 6.2.16 are not the current installed version |
| PHP | All seven page responses advertise **PHP/8.5.13**; Events integration tests ran with **PHP 8.2.30** | Hosted runtime is a different test target; verify activation/importing/image processing on the host or a matching staging runtime |
| Page responses | Home, Events, Adopt, About, Get Involved, Contact and Donate all returned **200**, without the checked fatal-error markers | No immediate public rendering failure |
| Existing Events API | Public REST index contains no `/lfar/` routes | No publicly registered route collision was observed; this does not establish the complete installed plugin list |
| Cache | Sampled HTML responses, including a repeated Events request, report `x-hcdn-cache-status: BYPASS` | No cache hit was observed. Host/CDN cache policy and future event transitions still require verification after installation |
| Site addresses | REST index reports `url` with **http**, while `home`, canonical public links and page links use **https** | Review WordPress Address, Site Address and host HTTPS/proxy handling. This is a configuration observation, not a confirmed Events failure; do not change addresses blindly |

## Before overwriting the hosted theme

1. Back up the current hosted database, theme/plugins and complete uploads directory.
2. Download or inspect the current hosted theme and compare its **18 PHP files** with
   the known 0.2.6 package. Public HTTP cannot verify PHP source, including
   `functions.php`, Instagram integration or PHP patterns. The full 0.3.0 ZIP would
   replace those files; merge any genuine private-source changes before uploading.
3. Inspect current Events raw block content to confirm pattern-backed versus
   independently saved content. Use the optional guarded migration helper only if
   necessary; do not replace all page content.
4. Check active plugins, existing connection/tag options, the one hourly Instagram
   job and hosting image-processing support. These private settings were not exposed
   by the public scan and were not inferred from public markup.
5. Account for the PHP 8.5 runtime difference when verifying the release. Keep the
   hosted Fluent Forms installation and form data; do not upload an older Local
   database or bundle over it.
6. Verify HTTPS address/proxy handling, then after upload verify that the Events
   endpoint is HTTPS, uncached and usable. Exclude Events/API URLs from full-page
   caching; exclude Home or keep its cache lifetime at five minutes or less.

The public scan found no reason to redesign or change the Events implementation.
It does not replace those private preflight checks or the normal post-install
scheduled-sync verification.

## Evidence

- [Hosted theme stylesheet](https://mediumorchid-crocodile-944465.hostingersite.com/wp-content/themes/lfar/style.css)
- [Public site metadata](https://mediumorchid-crocodile-944465.hostingersite.com/wp-json/)
- [Public Events page metadata/content](https://mediumorchid-crocodile-944465.hostingersite.com/wp-json/wp/v2/pages/28)
- Reproducible scan: `python tools/events/audit-hosted.py` (public GET requests only).
- Detailed response headers, hashes, fetched public files and page comparisons are
  retained locally under ignored `wordpress-exports/hosted-events-preflight/`.
  They are excluded from installable ZIPs.
