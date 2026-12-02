<?php
/**
 * Plugin Name: LFAR Events Page Update (temporary)
 * Description: Preview, narrowly migrate, or reverse independently saved Events list blocks. Remove after use.
 * Version: 1.0.0
 * Requires PHP: 7.4
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class LFAR_Events_Page_Update {
	public static function transform( $content ) {
		if ( false !== strpos( $content, '<!-- wp:pattern {"slug":"lfar/page-events"}' ) ) {
			return $content;
		}
		foreach ( array( 'events-upcoming' => 'lfar/events-upcoming', 'events-past' => 'lfar/events-archive' ) as $class => $name ) {
			$existing = substr_count( $content, '<!-- wp:' . $name . ' ' );
			preg_match_all( '/<!-- wp:group (\{[^\r\n]*"className":"[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^\r\n]*\}) -->/', $content, $matches, PREG_OFFSET_CAPTURE );
			if ( 1 === $existing && ! $matches[0] ) { continue; }
			if ( $existing || 1 !== count( $matches[0] ) ) { return new WP_Error( 'ambiguous', 'Events layout is ambiguous. No content was changed; review the list groups before migration.' ); }
			$start = $matches[0][0][1]; $end = null; $depth = 0;
			preg_match_all( '/<!-- (\/?wp:group)\b[^>]*-->/', substr( $content, $start ), $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			foreach ( $tokens as $token ) {
				$depth += '/' === $token[1][0][0] ? -1 : 1;
				if ( 0 === $depth ) { $end = $start + $token[0][1] + strlen( $token[0][0] ); break; }
			}
			if ( null === $end ) { return new WP_Error( 'structure', 'The Events list has an unmatched block boundary.' ); }
			$source = substr( $content, $start, $end - $start );
			$blocks = parse_blocks( $source );
			if ( 1 !== count( $blocks ) || empty( $blocks[0]['innerBlocks'] ) ) { return new WP_Error( 'structure', 'The Events list does not match the supported structure.' ); }
			foreach ( $blocks[0]['innerBlocks'] as $child ) {
				if ( 'core/group' !== $child['blockName'] || 'article' !== ( $child['attrs']['tagName'] ?? '' ) || ! in_array( 'news-card', explode( ' ', $child['attrs']['className'] ?? '' ), true ) ) {
					return new WP_Error( 'custom', 'Custom content was found inside an Events list. No content was changed; preserve it before migrating.' );
				}
			}
			$content = substr_replace( $content, '<!-- wp:' . $name . ' /-->', $start, $end - $start );
		}
		return $content;
	}
	public static function plan() {
		$page = get_page_by_path( 'events' );
		if ( ! $page ) { return new WP_Error( 'missing', 'Events page was not found.' ); }
		$after = self::transform( $page->post_content );
		if ( is_wp_error( $after ) ) { return $after; }
		return array( 'id' => (int) $page->ID, 'before' => $page->post_content, 'after' => $after,
			'changed' => $after !== $page->post_content, 'hash' => hash( 'sha256', $page->post_content ) );
	}
	public static function apply( $plan, $reverse = false ) {
		if ( ! current_user_can( 'edit_post', $plan['id'] ) ) { return new WP_Error( 'permission', 'You cannot edit this page.' ); }
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'lfar/events-archive' ) ) { return new WP_Error( 'theme', 'Install the updated LFAR theme first.' ); }
		$lock = get_post_meta( $plan['id'], '_edit_lock', true );
		if ( $lock && (int) explode( ':', $lock )[0] > time() - 150 ) { return new WP_Error( 'locked', 'The Events page is open for editing. Close the editor before applying the migration.' ); }
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		try {
			$current = $wpdb->get_row( $wpdb->prepare( "SELECT post_content,post_name,post_type FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $plan['id'] ) );
			$expected = $reverse ? $plan['after'] : $plan['before'];
			if ( ! $current || 'events' !== $current->post_name || 'page' !== $current->post_type || $current->post_content !== $expected ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'stale', 'Events changed since this preview. No content was changed. Create a fresh preview; recovery will never overwrite later edits.' );
			}
			if ( ! $reverse ) { update_option( 'lfar_events_page_recovery', $plan, false ); }
			$result = wp_update_post( wp_slash( array( 'ID' => $plan['id'], 'post_content' => $reverse ? $plan['before'] : $plan['after'] ) ), true );
			if ( is_wp_error( $result ) ) { $wpdb->query( 'ROLLBACK' ); return $result; }
			$wpdb->query( 'COMMIT' );
			return $plan;
		} catch ( Throwable $e ) { $wpdb->query( 'ROLLBACK' ); throw $e; }
	}
	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$message = '';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			check_admin_referer( 'lfar_events_update' );
			if ( isset( $_POST['apply'] ) ) {
				$plan = get_transient( 'lfar_events_preview_' . get_current_user_id() );
				$result = $plan ? self::apply( $plan ) : new WP_Error( 'expired', 'Preview expired. Review a fresh preview.' );
			} elseif ( isset( $_POST['reverse'] ) ) {
				$plan = get_option( 'lfar_events_page_recovery' );
				$result = $plan ? self::apply( $plan, true ) : new WP_Error( 'missing', 'No recovery record exists.' );
			} else { $result = true; }
			$message = is_wp_error( $result ) ? $result->get_error_message() : 'Completed. Verify Events, then remove this temporary plugin.';
		}
		$plan = self::plan();
		echo '<div class="wrap"><h1>LFAR Events Page Update</h1><p>' . esc_html( $message ) . '</p>';
		if ( is_wp_error( $plan ) ) { echo '<p>' . esc_html( $plan->get_error_message() ) . '</p></div>'; return; }
		set_transient( 'lfar_events_preview_' . get_current_user_id(), $plan, 30 * MINUTE_IN_SECONDS );
		echo '<p>' . ( $plan['changed'] ? 'Only the old Upcoming and Past event-list groups will be replaced. Hero, headings, introduction, other blocks, page ID and URL are preserved.' : 'No saved-content migration is needed. The page already uses the updated blocks or the theme pattern.' ) . '</p>';
		if ( $plan['changed'] ) {
			echo '<h2>Before</h2><pre style="max-height:250px;overflow:auto">' . esc_html( $plan['before'] ) . '</pre><h2>After</h2><pre style="max-height:250px;overflow:auto">' . esc_html( $plan['after'] ) . '</pre>';
		}
		echo '<form method="post">'; wp_nonce_field( 'lfar_events_update' );
		if ( $plan['changed'] ) { submit_button( 'Apply these changes', 'primary', 'apply', false ); }
		if ( get_option( 'lfar_events_page_recovery' ) ) { submit_button( 'Reverse saved migration', 'secondary', 'reverse', false ); }
		echo '</form><p>The private recovery record remains in the database after this helper is removed. Reverse refuses to overwrite any newer page edits.</p></div>';
	}
}
add_action( 'admin_menu', function () { add_management_page( 'LFAR Events Page Update', 'LFAR Events Page Update', 'manage_options', 'lfar-events-update', array( 'LFAR_Events_Page_Update', 'screen' ) ); } );
