# LFAR Happy Tails update

These packages were built from your Hostinger export dated November 19, 2026.
The original .wpress archive is unchanged. The theme ZIP contains the hosted
theme plus the Happy Tails edits and version 0.2.6. It does not include the
earlier, unrelated local adoption-form lookup edit.

## Retry after the 1.0.0 save-filter error

1. Leave the LFAR 0.2.6 theme installed. You do not need to upload the theme again.
2. In Plugins > Add New > Upload Plugin, upload
   `lfar-happy-tails-update-1.0.1.zip` and choose **Replace current with uploaded**.
   Activate it if WordPress asks. The plugin listing should show version 1.0.1.
3. Return to Tools > Happy Tails Update and generate a fresh preview, then apply.

Version 1.0.1 preserves existing page markup through controlled database field
updates instead of sending it through editorial HTML filters. Exact read-back
verification, conflict checks, transaction rollback, and recovery remain enabled.
No WordPress permission or filtering settings are changed.

## Apply the update from scratch

1. Keep the .wpress export and take a fresh Hostinger backup if the owner has
   made changes since that export. Ask the owner to pause editing and close
   their page editors until this update is verified.
2. In WordPress, open Appearance > Themes > Add New > Upload Theme. Choose
   `lfar-happy-tails-0.2.6.zip`. Install it and choose **Replace current with
   uploaded** when WordPress recognizes the existing LFAR theme. Keep LFAR
   active. This replaces theme files; it does not import a database.
3. Open Plugins > Add New > Upload Plugin. Choose
   `lfar-happy-tails-update-1.0.1.zip`, install it, and activate it. Activation alone
   does not change saved content.
4. Open **Tools > Happy Tails Update**, then click **Preview changes**.
   Expand the displayed diffs to review changes to saved content and tag fields.
   The supplied snapshot should need Adopt content and its saved site tags;
   Home remains a theme-pattern reference. A newer, independently saved Home
   page is handled if its featured story row can be identified unambiguously.
5. Click **Apply these changes**. If the preview expired, content changed, a
   page is being edited, or a file upload is incomplete, the tool stops and
   explains the issue. Correct it and generate a new preview. Do not restore
   a full database just to bypass a stopped migration.
6. Download the JSON report. Generate another preview: it should report no
   saved-content changes. Keep the report so Codex can inspect it.
7. Purge the site's page cache (including LiteSpeed/Hostinger caches), then
   hard-refresh your browser. PHP and WordPress object caches are handled by
   the update; external page caches still need this step.
8. Check Home's Happy Tails heading, story button, and newest featured story.
   Check Adopt's badges and See more button. Test the homepage section anchor
   `/#happy-tails`. The Adopt section anchor stays `/adopt/#stories`.
9. In Settings > LFAR Instagram, check the **Adopt page: Happy Tails** row and
   its Site tags. They should include `happytails`; other custom tags and
   settings are preserved. You may use **Save and update from Instagram now**
   to fetch new posts. Use #happytails on new successful-adoption posts.
10. After verification, deactivate and delete the temporary update plugin.
    Resume the owner's editing. The recovery record remains in the database;
    reinstalling this same plugin restores access to it.

## What changes

- Theme wording and default hashtags use Happy Tails / Happy Tail / #happytails.
- Home uses a `lfar-featured-story` class for live story replacement, independent
  of heading/button text. The class exists in both block metadata and HTML.
- IDs/classes become happy-tails, tails-btn, and tails-note throughout the theme
  and affected saved content; JavaScript variable names are updated too.
- Saved content is scanned for complete old branding phrases and those exact
  identifiers. The migration updates only changed title/content/excerpt fields.
- Saved Instagram Adopt site/fallback tag fields are handled individually.
  Other settings, connection tokens, hidden-post choices, cached captions,
  Fluent Forms records, submissions, and unrelated content are not rewritten.
- Historical mockups remain unchanged. They do not generate the WordPress theme.

## Recovery, if needed

While the plugin is installed, open Tools > Happy Tails Update > Recovery.
**Restore previous saved content and tags** restores the exact previous values
for the affected page fields and tag fields, provided they have no newer edits.
The tool stops rather than overwriting newer values. Then replace the theme
with `lfar-original-before-happy-tails.zip` using the same theme-upload process,
and purge caches again. Both steps are needed for a complete rollback.

If newer edits prevent recovery, keep the report and recovery record and ask
Codex to reconcile those edits. A Hostinger full backup remains a separate
fallback; restoring it would also replace changes made since that backup.

## Package contents

- `lfar-happy-tails-0.2.6.zip`: updated theme, no database or user records.
- `lfar-happy-tails-update.zip`: temporary admin-only migration plugin.
- `lfar-original-before-happy-tails.zip`: original hosted theme for rollback.
- `SHA256SUMS.json`: SHA-256 hashes of the three ZIP files.

The plugin requires the exact updated theme files and InnoDB database tables.
Preview/apply/recovery/report requests require an administrator and a WordPress
nonce. The preview lasts 30 minutes. The update uses database transactions,
row locks, exact-value comparisons, and an on-site recovery record. Downloaded
reports list affected fields without including complete page backups or tokens.
