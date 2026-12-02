<?php
/**
 * Plugin Name: LFAR Instagram
 * Description: Scheduled Instagram importing and a permanent Events archive for LFAR.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'LFAR_INSTAGRAM_VERSION', '1.0.0' );
require_once __DIR__ . '/includes/storage.php';
// During activation the inactive-plugin theme fallback has already loaded.
if ( ! function_exists( 'lfar_ig_settings' ) ) { require_once __DIR__ . '/includes/integration.php'; }
require_once __DIR__ . '/includes/query.php';

function lfar_ig_ensure_schedule() {
	if ( '' !== lfar_ig_token() && ! wp_next_scheduled( 'lfar_ig_cron' ) ) {
		wp_schedule_event( time() + 60, 'hourly', 'lfar_ig_cron' );
	}
}

function lfar_ig_safe_error( $message ) {
	$token = lfar_ig_token();
	if ( $token ) { $message = str_replace( array( $token, rawurlencode( $token ) ), '[redacted]', $message ); }
	$message = preg_replace( '~https?://\S+~i', '[remote URL]', $message );
	$message = preg_replace( '/EA[A-Za-z0-9]{20,}/', '[redacted]', $message );
	return mb_substr( sanitize_text_field( $message ), 0, 300 );
}

function lfar_instagram_upgrade() {
	lfar_events_register();
	if ( get_option( 'lfar_events_schema' ) === LFAR_INSTAGRAM_VERSION ) { return; }
	$lock = lfar_events_lock();
	if ( ! $lock ) { return; }
	try {
		$settings = lfar_ig_settings();
		foreach ( (array) get_option( 'lfar_ig_posts', array() ) as $p ) {
			$result = lfar_events_upsert( $p, $settings['account_id'], true );
			if ( is_wp_error( $result ) ) { lfar_ig_fail( $result ); return; }
		}
		update_option( 'lfar_events_schema', LFAR_INSTAGRAM_VERSION, false );
	} finally { lfar_events_unlock( $lock ); }
}
add_action( 'init', 'lfar_instagram_upgrade', 5 );

register_activation_hook( __FILE__, function () {
	$theme = wp_get_theme();
	$file = $theme->get_template_directory() . '/inc/instagram.php';
	if ( file_exists( $file ) && false === strpos( file_get_contents( $file ), 'LFAR_EVENTS_PLUGIN_COMPAT' ) ) {
		wp_die( 'Install the updated LFAR theme before activating LFAR Instagram. Your settings and posts have not been changed.' );
	}
	// The first normal request migrates after plugin services load before the theme.
	lfar_ig_ensure_schedule();
} );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'lfar_ig_cron' );
	wp_clear_scheduled_hook( 'lfar_ig_cron_more' );
} );

add_action( 'updated_option', function ( $option, $old, $new ) {
	if ( 'lfar_ig_settings' === $option && ( $old['event_tags'] ?? '' ) !== ( $new['event_tags'] ?? '' ) ) {
		lfar_events_reindex();
	}
}, 10, 3 );
