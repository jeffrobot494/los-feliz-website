# Events release candidate — local review first

Theme **LFAR 0.3.0** and permanent plugin **LFAR Instagram 1.0.0** implement the
Events archive. Hosted deployment has not been authorized or performed.

## Review locally

- Actual Local: `http://los-feliz-animal-rescue.local/events/`. The plugin is
  installed there with existing connection/settings and saved page content preserved.
  There were no qualifying cached events at installation, so both lists start empty.
- Disposable fixture preview: `http://127.0.0.1:33838/events/`. This separate database
  contains clearly marked development examples for reviewing 83 past and 3 upcoming
  events. Its Instagram links are fixture placeholders; real imports link to their
  actual original posts. No fixture loader or test account ships in the packages.
- The fixture preview can be restarted with `python tools/events/dev-environment.py start`.
  Load/clean only its namespaced events using `fixtures load` / `fixtures cleanup`.
  The disposable copy blocks external HTTP and automatic cron; the actual Local site
  keeps its normal scheduler. These restrictions are not installed on Local/hosting.

## Install on an approved hosting target

Release packages are generated under `wordpress-exports/events-delivery/`:

1. `lfar-events-theme-0.3.0.zip` — full theme, correct top-level `lfar/` directory.
2. `lfar-instagram-1.0.0.zip` — permanent importer/archive plugin.
3. `lfar-events-page-update-1.0.0.zip` — optional temporary saved-page migration tool.

Before installation, identify the exact target, verify its current theme/private
page baseline, and back up its database, current theme/plugins and entire uploads
directory. Retain the previous deployable theme ZIP. Do not restore a Local or
Railway database over the hosting target.

1. **Appearance → Themes → Add New → Upload Theme**: upload
   `lfar-events-theme-0.3.0.zip` and choose **Replace current with uploaded**.
   Keep LFAR active. This theme-first order was tested with the plugin inactive.
   Importing pauses during this brief gap; existing other-section feeds can still
   render cached posts. Do not activate the new plugin against the old theme.
2. **Plugins → Add New → Upload Plugin**: install `lfar-instagram-1.0.0.zip`, then
   **Activate Plugin**. The first normal request copies qualifying already-local
   cached posts into durable storage; repeated requests do not duplicate them.
   Keep this plugin active permanently. It owns the one hourly Instagram schedule.
3. Visit Events and Home. In **Settings → LFAR Instagram**, verify the existing
   account/token and tag settings remain. Do not re-enter a working token. There
   is no manual refresh button. A missing connection is configured on this screen.
4. Pattern-backed Events pages automatically use the updated pattern. If Events
   instead contains independently saved old list blocks, install/activate the
   temporary `lfar-events-page-update-1.0.0.zip`, open **Tools → LFAR Events Page
   Update**, and review its exact Before/After preview. Close any open Events
   editor before choosing **Apply these changes**. Ambiguous layouts or a changed
   page are rejected for review. Verify custom hero/text/headings and both lists.
   Deactivate/remove this helper afterward; its private recovery record remains.
   The permanent LFAR Instagram plugin stays active. Home needs no content migration.
5. Purge host/page caches. Exclude `/events/`, Events query URLs and
   `/wp-json/lfar/v1/events` from full-page caching. Exclude Home too, or keep its
   cache lifetime at **five minutes or less** so next-event transitions agree.
   Application responses request no caching; an upstream cache must honor these
   settings. Verify the actual target cache configuration before release acceptance.
6. Check desktop/mobile, search, hashtags, page links, refresh/shared URLs,
   Back/Forward and original Instagram links. Check About, Get Involved,
   Adopt/Happy Tails, Home urgent/update columns and forms. Verify one hourly
   `lfar_ig_cron` job using the hosting site's existing scheduler inspection method.
   Follow-up image work may use `lfar_ig_cron_more`; it is not a second hourly poll.
7. Confirm a normal scheduled sync and a genuinely tagged recent post on the target.
   There is no owner-facing Update now action. WordPress cron depends on visits:
   a visit after a job becomes due usually triggers background work, and a later
   refresh may be needed. A strict hourly deadline is not promised.

## Owner editing

Use **Pages → Events → Edit** for the hero photograph, introduction and headings.
The **Past events archive** block has labeled fields for search label, placeholder
and help wording. Imported events themselves are edited on Instagram.

Use a configured hashtag, normally `#event` or `#events`, and write the full date
with year and AM/PM times in the caption. A dated event stays upcoming through its
end. An undated post stays upcoming only while it is the newest qualifying event
post; older undated posts move to Past events. Search covers the complete stored
caption, including hashtags, and all search terms must match.

The archive grows from imported tagged posts and qualifying local cached posts;
it does not reconstruct past Instagram history. Each scheduled fetch reads at
most the newest 100 Instagram posts. Edits outside that window do not automatically
reach WordPress. Removing an event hashtag from an encountered post disqualifies
it while retaining its stored data. Disconnection/API errors do not erase saved
events. Existing Hide controls apply to other Instagram feeds, not this archive.

## Recovery

- For a migrated saved page, reinstall the temporary helper if needed and use
  **Tools → LFAR Events Page Update → Reverse saved migration**. Recovery refuses
  to overwrite later owner edits. Keep the database backup for manual recovery if
  the page has subsequently changed.
- To roll back the release, **deactivate LFAR Instagram first**, then reinstall
  the retained prior theme ZIP. Reversing that order can cause duplicate function
  declarations with a legacy theme. Existing archive records/settings/images are
  retained when the permanent plugin is deactivated. An old theme may resume its
  legacy hourly importer after rollback; check it is scheduled once.
- Never delete the archive post type or `uploads/lfar-events` as a rollback step.
  Restore backups only when necessary, with care for content added since backup.
- Local pre-install database/state and prior theme are retained privately under
  `wordpress-exports/events-local-backup/`; they are excluded from release ZIPs.

## Remaining release acceptance

Owner visual review, visual-editor field interaction/save in a normal browser,
and actual target baseline/cache/scheduled-sync verification remain required.
WordPress code-editor save/reopen, pattern validation and automated integration
checks passed. The in-app browser showed a blank WordPress visual-editor iframe;
this is recorded as an unresolved verification limit, not a passing visual-editor check.
