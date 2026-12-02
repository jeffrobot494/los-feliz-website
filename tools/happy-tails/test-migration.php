<?php
/** Integration tests against a disposable WordPress DB imported from the private snapshot. */
$base = dirname( __DIR__, 2 ) . '/wordpress-exports/happy-tails-build';
define( 'WP_ADMIN', false ); // Admin helpers are needed, but render-hook tests use a front-end context.
$_SERVER['HTTP_HOST']      = '127.0.0.1:33818';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
require $base . '/test-site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require $base . '/plugin/lfar-happy-tails-update/lfar-happy-tails-update.php';

function ht_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	$GLOBALS['ht_assertions'] = isset( $GLOBALS['ht_assertions'] ) ? $GLOBALS['ht_assertions'] + 1 : 1;
}
function ht_ok( $result, $message ) {
	ht_assert( ! is_wp_error( $result ), $message . ( is_wp_error( $result ) ? ': ' . $result->get_error_message() : '' ) );
	return $result;
}
function ht_plan() {
	return ht_ok( LFAR_Happy_Tails_Update::plan(), 'Could not build migration plan' );
}
function ht_content( $id ) {
	clean_post_cache( $id );
	return get_post( $id )->post_content;
}

$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
ht_assert( ! empty( $admin ), 'Snapshot has no administrator for the isolated test' );
wp_set_current_user( $admin[0] );
ht_ok( LFAR_Happy_Tails_Update::preflight(), 'Updated-theme preflight failed' );
$adopt = get_page_by_path( 'adopt' );
$home  = get_page_by_path( 'home' );
ht_assert( $adopt && $home, 'Expected pages are missing' );
$original_home = $home->post_content;
$original_adopt = $adopt->post_content;
ht_assert( false !== strpos( $original_home, 'lfar/page-home' ), 'Hosted Home is no longer pattern-backed' );
ht_assert( 7 === substr_count( $original_adopt, '#happytales' ), 'Unexpected Adopt baseline hashtag count' );

// Owners' text, escaping, and unrelated form settings survive the migration.
$owner_text = '<!-- wp:paragraph --><p>Owner note: C:\\dogs\\new — café “Milo” &amp; friends.</p><!-- /wp:paragraph -->';
wp_update_post( wp_slash( array( 'ID' => $adopt->ID, 'post_content' => $original_adopt . "\n" . $owner_text ) ) );
$before_adopt = ht_content( $adopt->ID );
$settings = get_option( 'lfar_ig_settings' );
$settings['owner_custom_setting'] = array( 'preserve' => 'yes' );
$settings['sections']['adopt']['site'] = 'happytales happytails ownercustom';
$settings['sections']['adopt']['fallback'] = 'adopted gotadopted';
update_option( 'lfar_ig_settings', $settings, false );
update_option( 'lfar_ig_token', 'test-only-sentinel', false );
$before_settings = get_option( 'lfar_ig_settings' );
$plan = ht_plan();
ht_assert( 1 === count( $plan['pages'] ) && (int) $adopt->ID === $plan['pages'][0]['id'], 'Expected only saved Adopt to change' );
ht_assert( 1 === count( $plan['tags'] ) && isset( $plan['tags']['site'] ), 'Expected only site tags to change' );
ht_assert( $before_adopt === ht_content( $adopt->ID ), 'Preview changed saved content' );
ht_assert( $before_settings === get_option( 'lfar_ig_settings' ), 'Preview changed settings' );
set_transient( 'lfar_ht_preview_' . get_current_user_id(), array( 'token' => 'isolated-test-preview', 'plan' => $plan ), 30 * MINUTE_IN_SECONDS );
ob_start();
LFAR_Happy_Tails_Update::screen();
$preview_html = ob_get_clean();
ht_assert( false !== strpos( $preview_html, 'Apply these changes' ) && false !== strpos( $preview_html, 'After update' ), 'Admin preview did not render the actual diffs and Apply form' );
delete_transient( 'lfar_ht_preview_' . get_current_user_id() );
ht_assert( 'HAPPY TAILS Happy Tails Happy tail #happytails happy-tails tails-btn tails-note' === LFAR_Happy_Tails_Update::text( 'HAPPY TALES Happy Tales Happy tale #happytales happy-tales tales-btn tales-note' ), 'Case-preserving transforms failed' );

// A stale preview fails without overwriting the owner's newer content.
wp_update_post( wp_slash( array( 'ID' => $adopt->ID, 'post_content' => $before_adopt . "\n<!-- owner concurrent edit -->" ) ) );
$stale = LFAR_Happy_Tails_Update::execute( $plan );
ht_assert( is_wp_error( $stale ), 'Stale content was accepted' );
ht_assert( false !== strpos( ht_content( $adopt->ID ), 'owner concurrent edit' ), 'Concurrent edit was lost' );
wp_update_post( wp_slash( array( 'ID' => $adopt->ID, 'post_content' => $before_adopt ) ) );
$tag_plan = ht_plan();
$changed_tags = get_option( 'lfar_ig_settings' );
$changed_tags['sections']['adopt']['site'] = 'owner-new-tag-list';
update_option( 'lfar_ig_settings', $changed_tags, false );
ht_assert( is_wp_error( LFAR_Happy_Tails_Update::execute( $tag_plan ) ), 'Stale tag preview was accepted' );
ht_assert( $before_adopt === ht_content( $adopt->ID ), 'Stale tag failure changed page content' );
update_option( 'lfar_ig_settings', $before_settings, false );

// An open editor prevents the batch from saving over that editor.
$other = wp_insert_user( array( 'user_login' => 'ht_isolated_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
ht_ok( $other, 'Could not create isolated editor' );
update_post_meta( $adopt->ID, '_edit_lock', time() . ':' . $other );
ht_assert( is_wp_error( LFAR_Happy_Tails_Update::execute( ht_plan() ) ), 'Open editor lock was ignored' );
delete_post_meta( $adopt->ID, '_edit_lock' );

// Public admin-post handlers reject editors and requests missing the nonce.
$die_handler = function () {
	return function () { throw new RuntimeException( 'isolated-request-blocked' ); };
};
add_filter( 'wp_die_handler', $die_handler );
wp_set_current_user( $other );
$blocked = false;
try { LFAR_Happy_Tails_Update::download_report(); } catch ( RuntimeException $e ) { $blocked = 'isolated-request-blocked' === $e->getMessage(); }
ht_assert( $blocked, 'A non-administrator reached the report handler' );
wp_set_current_user( $admin[0] );
$_REQUEST = array();
$blocked = false;
try { LFAR_Happy_Tails_Update::apply_request(); } catch ( RuntimeException $e ) { $blocked = 'isolated-request-blocked' === $e->getMessage(); }
ht_assert( $blocked, 'An Apply request without a nonce was accepted' );
remove_filter( 'wp_die_handler', $die_handler );

// A database/query mutation must roll the whole batch back, including recovery metadata.
$alter = function ( $query ) use ( $adopt, $wpdb ) {
	if ( 0 === strpos( $query, 'UPDATE `' . $wpdb->posts . '` SET ' ) && false !== strpos( $query, 'WHERE `ID` = ' . (int) $adopt->ID ) ) {
		$query = str_replace( 'Happy Tails', 'Unexpected database mutation', $query );
	}
	return $query;
};
add_filter( 'query', $alter, 100 );
$failed = LFAR_Happy_Tails_Update::execute( ht_plan() );
remove_filter( 'query', $alter, 100 );
ht_assert( is_wp_error( $failed ), 'Unexpected database mutation was not detected' );
ht_assert( $before_adopt === ht_content( $adopt->ID ), 'Failed transaction did not roll back page content' );
ht_assert( $before_settings === get_option( 'lfar_ig_settings' ), 'Failed transaction changed tag settings' );
ht_assert( null === get_option( LFAR_Happy_Tails_Update::RUN_OPTION, null ), 'Failed transaction left a recovery record' );

// An unrelated setting edited since preview is preserved by field-level updates.
$plan = ht_plan();
$new_settings = get_option( 'lfar_ig_settings' );
$new_settings['owner_custom_setting']['newer'] = 'also preserved';
update_option( 'lfar_ig_settings', $new_settings, false );
$applied = ht_ok( LFAR_Happy_Tails_Update::execute( $plan ), 'Apply failed' );
$after_adopt = ht_content( $adopt->ID );
ht_assert( false === strpos( $after_adopt, 'Happy Tales' ) && false === strpos( $after_adopt, 'happytales' ), 'Old Adopt branding remains' );
ht_assert( 7 === substr_count( $after_adopt, '#happytails' ), 'New Adopt hashtag count is wrong' );
ht_assert( false !== strpos( $after_adopt, $owner_text ), 'Owner text or backslash escaping was changed' );
ht_assert( false !== strpos( $after_adopt, 'id="tails-btn"' ) && false !== strpos( $after_adopt, '"className":"tails-note"' ), 'Saved block metadata/HTML identifiers not updated' );
ht_assert( $original_home === ht_content( $home->ID ), 'Pattern-backed Home was unnecessarily expanded or changed' );
$after_settings = get_option( 'lfar_ig_settings' );
ht_assert( 'happytails ownercustom' === $after_settings['sections']['adopt']['site'], 'Custom tags were not preserved/deduplicated' );
ht_assert( $new_settings['owner_custom_setting'] === $after_settings['owner_custom_setting'], 'Unrelated newer settings were overwritten' );
ht_assert( 'test-only-sentinel' === get_option( 'lfar_ig_token' ), 'Instagram connection token was touched' );
ht_assert( ! ht_plan()['pages'] && ! ht_plan()['tags'], 'Migration is not idempotent' );
$noop = ht_ok( LFAR_Happy_Tails_Update::execute( ht_plan() ), 'Repeated migration failed' );
ht_assert( 'no_changes' === $noop['status'], 'Repeated migration was not a no-op' );
$report = wp_json_encode( LFAR_Happy_Tails_Update::report( $applied ) );
ht_assert( false === strpos( $report, 'test-only-sentinel' ) && false === strpos( $report, $owner_text ), 'Report exposed complete content or token' );
file_put_contents( $base . '/integration-report.json', $report );
file_put_contents( $base . '/adopt-after.html', $after_adopt );

// Recovery refuses to overwrite newer content, then restores exact original values.
wp_update_post( wp_slash( array( 'ID' => $adopt->ID, 'post_content' => $after_adopt . "\n<!-- owner after update -->" ) ) );
ht_assert( is_wp_error( LFAR_Happy_Tails_Update::execute( $applied['plan'], true ) ), 'Recovery overwrote newer content' );
wp_update_post( wp_slash( array( 'ID' => $adopt->ID, 'post_content' => $after_adopt ) ) );
$restored = ht_ok( LFAR_Happy_Tails_Update::execute( $applied['plan'], true ), 'Recovery failed' );
ht_assert( 'restored' === $restored['status'], 'Recovery status not saved' );
ht_assert( $before_adopt === ht_content( $adopt->ID ), 'Recovery did not restore exact content' );
$restored_settings = get_option( 'lfar_ig_settings' );
ht_assert( $before_settings['sections']['adopt']['site'] === $restored_settings['sections']['adopt']['site'], 'Recovery did not restore old tags' );
ht_assert( $new_settings['owner_custom_setting'] === $restored_settings['owner_custom_setting'], 'Recovery clobbered unrelated settings' );

// A saved Home gets the same stable class without resetting its blocks to the pattern.
$home_php = file_get_contents( $base . '/original/lfar/patterns/page-home.php' );
$expanded = preg_replace( '/^<\?php[\s\S]*?\?>\s*/', '', $home_php );
$expanded = preg_replace( '/<\?php[\s\S]*?\?>/', 'https://example.test/photo.jpg', $expanded );
$expanded = str_replace( 'Read more Happy Tales', 'Explore adoption stories', $expanded );
$marked = ht_ok( LFAR_Happy_Tails_Update::home_content( LFAR_Happy_Tails_Update::text( $expanded ) ), 'Saved Home marker update failed' );
ht_assert( false !== strpos( $marked, '"className":"row lfar-featured-story"' ), 'Home block metadata is missing marker' );
ht_assert( false !== strpos( $marked, 'class="wp-block-group row lfar-featured-story"' ), 'Home wrapper is missing marker' );
ht_assert( false !== strpos( $marked, 'Explore adoption stories' ), 'Owner-edited button text was lost' );
ht_assert( $marked === LFAR_Happy_Tails_Update::home_content( $marked ), 'Home marker migration is not idempotent' );
file_put_contents( $base . '/home-saved-after.html', $marked );
ht_assert( is_wp_error( LFAR_Happy_Tails_Update::home_content( '<!-- wp:paragraph --><p>Unrecognized homepage</p><!-- /wp:paragraph -->' ) ), 'Ambiguous Home was silently accepted' );
ht_assert( is_wp_error( LFAR_Happy_Tails_Update::home_content( $expanded . $expanded ) ), 'Multiple story rows were silently accepted' );

// Test the real render hook using an arbitrary button label and a unique story fixture.
update_option( 'lfar_ig_token', 'test-only-sentinel', false );
update_option( 'lfar_ig_hidden', array(), false );
update_option( 'lfar_ig_settings', lfar_ig_default_settings(), false );
update_option( 'lfar_ig_posts', array( array( 'id' => 'isolated-story', 'caption' => 'Milo has found his forever home! A joyful new beginning. #happytails', 'image' => 'test.jpg', 'ts' => time(), 'permalink' => 'https://www.instagram.com/p/isolated-story/', 'type' => 'IMAGE' ) ), false );
wp();
$block = array( 'blockName' => 'core/group', 'attrs' => array( 'className' => 'row lfar-featured-story' ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
$rendered = apply_filters( 'render_block', '<div class="wp-block-group row lfar-featured-story"><a href="/adopt/#stories">Owner can choose any label</a></div>', $block, new WP_Block( $block ) );
ht_assert( false !== strpos( $rendered, 'Milo has found his forever home!' ) && false !== strpos( $rendered, 'Read more Happy Tails' ), 'Live Home render hook still depends on button wording' );
$ordinary = $block;
$ordinary['attrs']['className'] = 'row';
$html = '<div class="wp-block-group row">Read more Happy Tails</div>';
$unmarked = apply_filters( 'render_block', $html, $ordinary, new WP_Block( $ordinary ) );
ht_assert( false !== strpos( $unmarked, 'Read more Happy Tails' ) && false === strpos( $unmarked, 'Milo has found' ), 'An unmarked row was wrongly replaced' );

// Incomplete theme uploads must block application.
$theme_file = get_stylesheet_directory() . '/assets/js/instagram.js';
$theme_before = file_get_contents( $theme_file );
file_put_contents( $theme_file, $theme_before . "\n// test mismatch\n" );
try {
	ht_assert( is_wp_error( LFAR_Happy_Tails_Update::preflight() ), 'Incomplete theme upload was not rejected' );
} finally {
	file_put_contents( $theme_file, $theme_before );
}
echo 'PASS: ' . $GLOBALS['ht_assertions'] . " integration assertions against isolated WordPress and the hosted database snapshot.\n";
