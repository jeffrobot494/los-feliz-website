<?php
/** Internal records. There is deliberately no editor, REST record API or delete hook. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function lfar_events_register() {
	register_post_type( 'lfar_ig_event', array(
		'label' => 'Imported Instagram events', 'public' => false, 'show_ui' => false,
		'show_in_rest' => false, 'rewrite' => false, 'query_var' => false,
		'supports' => array(), 'can_export' => false,
	) );
}

/** Atomic option insertion; expired owners are removed only with a compare-and-delete. */
function lfar_events_lock() {
	global $wpdb;
	$name = 'lfar_events_writer';
	$old = get_option( $name );
	if ( is_array( $old ) && ( $old['expires'] ?? 0 ) < time() ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $name, maybe_serialize( $old ) ) );
		wp_cache_delete( $name, 'options' );
	}
	$lock = array( 'token' => wp_generate_uuid4(), 'expires' => time() + 600 );
	return add_option( $name, $lock, '', false ) ? $lock : false;
}
function lfar_events_unlock( $lock ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", 'lfar_events_writer', maybe_serialize( $lock ) ) );
	wp_cache_delete( 'lfar_events_writer', 'options' );
}

function lfar_events_identity( $account, $media ) {
	return 'ig-' . hash( 'sha256', (string) $account . ':' . (string) $media );
}
function lfar_events_find( $account, $media ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event' AND post_name=%s LIMIT 1", lfar_events_identity( $account, $media ) ) );
}
function lfar_events_dir() {
	$u = wp_upload_dir( null, false );
	return array( 'path' => $u['basedir'] . '/lfar-events', 'url' => $u['baseurl'] . '/lfar-events' );
}

/** Public internal entry point; calls from an existing writer explicitly reuse its lock. */
function lfar_events_upsert( $p, $account, $locked = false ) {
	$lock = $locked ? true : lfar_events_lock();
	if ( ! $lock ) { return new WP_Error( 'busy', 'An Instagram sync is already running.' ); }
	try { return lfar_events_upsert_locked( $p, (string) $account ); }
	finally { if ( ! $locked ) { lfar_events_unlock( $lock ); } }
}
function lfar_events_upsert_locked( $p, $account ) {
	if ( empty( $p['id'] ) || ! preg_match( '/^\d+$/D', (string) $p['id'] ) || ! preg_match( '/^\d+$/D', $account ) || empty( $p['ts'] ) ) {
		return new WP_Error( 'record', 'Instagram returned an invalid post identity or timestamp.' );
	}
	$id = lfar_events_find( $account, $p['id'] );
	$settings = lfar_ig_settings();
	$caption = (string) ( $p['caption'] ?? '' );
	$tags = lfar_ig_hashtags( $caption );
	$eligible = (bool) array_intersect( lfar_ig_tag_list( $settings['event_tags'] ), array_keys( $tags ) );
	if ( ! $id && ! $eligible ) { return 0; }
	$old = $id ? (array) get_post_meta( $id, '_lfar_data', true ) : array();
	$window = lfar_ig_event_window( $caption, (int) $p['ts'] );
	$data = array(
		'id' => (string) $p['id'], 'account_id' => $account, 'caption' => $caption,
		'ts' => (int) $p['ts'], 'type' => (string) ( $p['type'] ?? 'IMAGE' ),
		'permalink' => esc_url_raw( $p['permalink'] ?? '' ), 'tags' => $tags,
		'parsed' => lfar_ig_parse_caption( $caption ),
		'event_start' => $window ? $window['start'] : null,
		'event_end' => $window ? $window['end'] : null,
		'event_has_time' => $window ? $window['has_time'] : false,
		'image' => $old['image'] ?? '', 'image_checked' => $old['image_checked'] ?? 0,
		'image_retry' => $old['image_retry'] ?? 0, 'image_error' => $old['image_error'] ?? '',
		// Signed source URLs stay private and are replaced when encountered in the bounded feed.
		'src' => $p['src'] ?? ( $old['src'] ?? '' ), 'seen' => time(),
	);
	// Preserve already-local qualifying cache images before the legacy cleanup can prune them.
	if ( ! $data['image'] && ! empty( $p['image'] ) && basename( $p['image'] ) === $p['image'] ) {
		$source = lfar_ig_upload_dir()['path'] . '/' . $p['image'];
		$dir = lfar_events_dir();
		if ( is_file( $source ) && wp_mkdir_p( $dir['path'] ) ) {
			$name = hash_file( 'sha256', $source ) . '.jpg';
			if ( is_file( $dir['path'] . '/' . $name ) || copy( $source, $dir['path'] . '/' . $name ) ) {
				$data['image'] = $name;
				$data['image_checked'] = time();
			}
		}
	}
	$post = array( 'post_type' => 'lfar_ig_event', 'post_status' => 'private',
		'post_name' => lfar_events_identity( $account, $p['id'] ),
		'post_title' => $data['parsed']['title'], 'post_content' => $caption,
		'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $data['ts'] ),
		'meta_input' => array( '_lfar_data' => $data, '_lfar_caption' => $caption, '_lfar_eligible' => (int) $eligible,
			'_lfar_end' => $window ? $window['end'] : 0, '_lfar_published' => $data['ts'],
			'_lfar_sort' => $window ? $window['end'] : $data['ts'] ),
	);
	if ( $id ) { $post['ID'] = $id; }
	$result = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $result ) ) { return new WP_Error( 'storage', 'The event could not be saved. The next scheduled sync will retry.' ); }
	return $result;
}

/** Tags change eligibility locally, without accessing Instagram or deleting stored data. */
function lfar_events_reindex() {
	$lock = lfar_events_lock();
	if ( ! $lock ) { update_option( 'lfar_events_reindex_pending', 1, false ); return; }
	try {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event' ORDER BY ID" );
		foreach ( $ids as $id ) {
			$p = get_post_meta( $id, '_lfar_data', true );
			if ( $p ) { lfar_events_upsert( $p, $p['account_id'], true ); }
		}
		delete_option( 'lfar_events_reindex_pending' );
	} finally { lfar_events_unlock( $lock ); }
}
add_action( 'init', function () { if ( get_option( 'lfar_events_reindex_pending' ) ) { lfar_events_reindex(); } }, 9 );

/** Recheck actual bytes daily, rather than treating a signed URL change as an image change. */
function lfar_events_images( $limit, $deadline = null ) {
	$deadline = $deadline ?? microtime( true ) + 60;
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event' ORDER BY ID DESC" );
	$attempts = 0;
	foreach ( $ids as $id ) {
		$p = get_post_meta( $id, '_lfar_data', true );
		if ( empty( $p['src'] ) || ( $p['image_retry'] ?? 0 ) > time() || ( $p['image_checked'] ?? 0 ) > time() - DAY_IN_SECONDS ) { continue; }
		if ( microtime( true ) >= $deadline || $attempts++ >= max( 0, min( 25, (int) $limit ) ) ) { break; }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$tmp = download_url( $p['src'], 15 );
		$ok = false;
		$dir = lfar_events_dir();
		if ( ! is_wp_error( $tmp ) ) {
			if ( wp_getimagesize( $tmp ) && wp_mkdir_p( $dir['path'] ) ) {
				$editor = wp_get_image_editor( $tmp );
				if ( ! is_wp_error( $editor ) ) {
					$editor->resize( 900, 900, false ); $editor->set_quality( 82 );
					$staged = $dir['path'] . '/pending-' . wp_generate_uuid4() . '.jpg';
					$r = $editor->save( $staged, 'image/jpeg' );
					if ( ! is_wp_error( $r ) ) {
						$name = hash_file( 'sha256', $staged ) . '.jpg';
						$dest = $dir['path'] . '/' . $name;
						$ok = is_file( $dest ) || rename( $staged, $dest );
						if ( is_file( $staged ) ) { unlink( $staged ); }
						if ( $ok ) { $p['image'] = $name; }
					}
				}
			}
			unlink( $tmp );
		}
		if ( $ok ) { $p['image_checked'] = time(); $p['image_retry'] = 0; $p['image_error'] = ''; }
		else { $p['image_retry'] = time() + HOUR_IN_SECONDS; $p['image_error'] = 'Image download failed; the saved image remains and a scheduled sync will retry.'; }
		update_post_meta( $id, '_lfar_data', wp_slash( $p ) );
	}
}
