<?php
/**
 * Plugin Name: LFAR Happy Tails Update
 * Description: One-time, previewable update of saved LFAR pages and Instagram tags. Includes guarded recovery and a downloadable report.
 * Version: 1.0.1
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: BT Productions
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LFAR_Happy_Tails_Update {
	const VERSION    = '1.0.1';
	const RUN_OPTION = 'lfar_happy_tails_run_v1';
	const SETTINGS   = 'lfar_ig_settings';
	const PAGE       = 'lfar-happy-tails-update';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_management_page( 'Happy Tails Update', 'Happy Tails Update', 'manage_options', self::PAGE, array( __CLASS__, 'screen' ) );
		} );
		add_action( 'admin_post_lfar_ht_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_lfar_ht_apply', array( __CLASS__, 'apply_request' ) );
		add_action( 'admin_post_lfar_ht_restore', array( __CLASS__, 'restore_request' ) );
		add_action( 'admin_post_lfar_ht_report', array( __CLASS__, 'download_report' ) );
	}

	/** Match complete branding phrases/tokens, preserving the original capitalization. */
	public static function text( $value ) {
		$value = preg_replace_callback( '/\bhappy[ _-]?tales?\b/i', function ( $m ) {
			preg_match( '/tales?$/i', $m[0], $suffix );
			$old = $suffix[0];
			$new = 5 === strlen( $old ) ? 'tails' : 'tail';
			if ( strtoupper( $old ) === $old ) {
				$new = strtoupper( $new );
			} elseif ( ctype_upper( $old[0] ) ) {
				$new = ucfirst( $new );
			}
			return substr( $m[0], 0, -strlen( $old ) ) . $new;
		}, (string) $value );
		return preg_replace( array( '/\btales-btn\b/', '/\btales-note\b/' ), array( 'tails-btn', 'tails-note' ), $value );
	}

	/** Preserve owner content; add the class only to the identifiable story row. */
	public static function home_content( $content ) {
		$blocks = parse_blocks( $content );
		$paths  = array();
		$marked = 0;
		$walk   = function ( $items, $path = array() ) use ( &$walk, &$paths, &$marked ) {
			foreach ( $items as $i => $block ) {
				$here  = array_merge( $path, array( $i ) );
				$class = ' ' . ( isset( $block['attrs']['className'] ) ? $block['attrs']['className'] : '' ) . ' ';
				if ( 'core/group' === $block['blockName'] && false !== strpos( $class, ' lfar-featured-story ' ) ) {
					++$marked;
				} elseif ( 'core/group' === $block['blockName'] && false !== strpos( $class, ' row ' )
					&& preg_match( '~href=["\'][^"\']*/adopt/\#stories["\']~', serialize_block( $block ) ) ) {
					$paths[] = $here;
				}
				$walk( $block['innerBlocks'], $here );
			}
		};
		$walk( $blocks );
		if ( 1 === $marked ) {
			return $content;
		}
		if ( 0 === $marked && ! $paths && preg_match( '/<!--\s*wp:pattern\s+\{[^}]*"slug"\s*:\s*"lfar\/page-home"/', $content ) ) {
			return $content; // Theme pattern supplies the class; do not expand it into saved content.
		}
		if ( 0 !== $marked || 1 !== count( $paths ) ) {
			return new WP_Error( 'ambiguous_home', 'The saved Home page does not have exactly one identifiable story row. No changes were made. Review its layout before continuing.' );
		}
		$ref =& $blocks;
		foreach ( $paths[0] as $depth => $i ) {
			if ( $depth === count( $paths[0] ) - 1 ) {
				$ref =& $ref[ $i ];
			} else {
				$ref =& $ref[ $i ]['innerBlocks'];
			}
		}
		$ref['attrs']['className'] = trim( $ref['attrs']['className'] . ' lfar-featured-story' );
		$add = function ( $html ) {
			return preg_replace( '/^(\s*<div\b[^>]*\bclass=")([^"]*)"/', '$1$2 lfar-featured-story"', $html, 1 );
		};
		$ref['innerHTML'] = $add( $ref['innerHTML'] );
		foreach ( $ref['innerContent'] as &$part ) {
			if ( null !== $part && '' !== trim( $part ) ) {
				$part = $add( $part );
				break;
			}
		}
		unset( $part, $ref );
		return serialize_blocks( $blocks );
	}

	/** Only snapshot the two affected fields, never the token or other settings. */
	public static function tag_state( $settings, $key ) {
		$exists = is_array( $settings ) && isset( $settings['sections']['adopt'] )
			&& is_array( $settings['sections']['adopt'] ) && array_key_exists( $key, $settings['sections']['adopt'] );
		return array( 'exists' => $exists, 'value' => $exists ? $settings['sections']['adopt'][ $key ] : null );
	}

	public static function plan() {
		$types = array_values( array_unique( array_merge( array_values( get_post_types( array( 'public' => true ) ) ), array( 'page', 'post', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part' ) ) ) );
		$posts = get_posts( array( 'post_type' => $types, 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true ) );
		$plan  = array( 'pages' => array(), 'tags' => array(), 'warnings' => array() );
		foreach ( $posts as $post ) {
			$before = array( 'post_title' => $post->post_title, 'post_content' => $post->post_content, 'post_excerpt' => $post->post_excerpt );
			$after  = array_map( array( __CLASS__, 'text' ), $before );
			if ( 'page' === $post->post_type && ( (int) get_option( 'page_on_front' ) === (int) $post->ID || 'home' === $post->post_name ) ) {
				$after['post_content'] = self::home_content( $after['post_content'] );
				if ( is_wp_error( $after['post_content'] ) ) {
					return $after['post_content'];
				}
			}
			if ( $before !== $after ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					return new WP_Error( 'cannot_edit', 'Your account cannot edit affected content ' . $post->ID . '. No changes were made.' );
				}
				$plan['pages'][] = array( 'id' => (int) $post->ID, 'type' => $post->post_type, 'title' => $post->post_title, 'before' => $before, 'after' => $after );
			}
		}
		$settings = get_option( self::SETTINGS, null );
		if ( null !== $settings && ! is_array( $settings ) ) {
			return new WP_Error( 'invalid_settings', 'The saved Instagram settings have an unexpected format. No changes were made.' );
		}
		if ( isset( $settings['sections'] ) && ! is_array( $settings['sections'] ) ) {
			return new WP_Error( 'invalid_settings', 'The saved Instagram sections have an unexpected format. No changes were made.' );
		}
		if ( isset( $settings['sections']['adopt'] ) && ! is_array( $settings['sections']['adopt'] ) ) {
			return new WP_Error( 'invalid_settings', 'The Adopt Instagram settings have an unexpected format. No changes were made.' );
		}
		foreach ( array( 'site', 'fallback' ) as $key ) {
			$before = self::tag_state( $settings, $key );
			if ( ! $before['exists'] ) {
				continue; // Missing saved tags use the new theme defaults.
			}
			if ( ! is_string( $before['value'] ) ) {
				return new WP_Error( 'invalid_tags', 'A saved Instagram tag list is not text. No changes were made.' );
			}
			if ( 'fallback' === $key && self::text( $before['value'] ) === $before['value'] ) {
				continue;
			}
			$tags = preg_split( '/[\s,]+/u', strtolower( trim( self::text( $before['value'] ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			$tags = array_values( array_unique( array_map( function ( $t ) { return ltrim( $t, '#' ); }, $tags ) ) );
			if ( 'site' === $key && ! in_array( 'happytails', $tags, true ) ) {
				$tags[] = 'happytails';
			}
			$after = array( 'exists' => true, 'value' => implode( ' ', $tags ) );
			if ( $before !== $after ) {
				$plan['tags'][ $key ] = array( 'before' => $before, 'after' => $after );
			}
		}
		return $plan;
	}

	public static function fingerprint( $plan ) {
		return hash( 'sha256', wp_json_encode( $plan ) );
	}

	public static function preflight() {
		if ( 'lfar' !== get_stylesheet() ) {
			return new WP_Error( 'wrong_theme', 'Activate the updated LFAR theme before previewing the update.' );
		}
		$manifest = json_decode( file_get_contents( __DIR__ . '/theme-manifest.json' ), true );
		if ( ! is_array( $manifest ) || empty( $manifest['files'] ) ) {
			return new WP_Error( 'manifest_missing', 'The plugin theme manifest is missing. Reinstall the supplied plugin ZIP.' );
		}
		foreach ( $manifest['files'] as $file => $hash ) {
			$path = get_stylesheet_directory() . '/' . $file;
			if ( ! is_file( $path ) || ! hash_equals( $hash, hash_file( 'sha256', $path ) ) ) {
				return new WP_Error( 'theme_mismatch', 'Upload the complete supplied LFAR 0.2.6 theme first. This file does not match the package: ' . $file );
			}
		}
		return self::transaction_support();
	}

	private static function transaction_support() {
		global $wpdb;
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->options ) as $table ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( ! $row || 'innodb' !== strtolower( $row->Engine ) ) {
				return new WP_Error( 'non_transactional', 'This updater requires InnoDB database tables for atomic updates. No content was changed.' );
			}
		}
		return true;
	}

	/** One transaction; lock and compare actual DB values, rather than cached previews. */
	public static function execute( $plan, $restore = false ) {
		global $wpdb;
		$supported = self::transaction_support();
		if ( is_wp_error( $supported ) ) {
			return $supported;
		}
		if ( empty( $plan['pages'] ) && empty( $plan['tags'] ) ) {
			return array( 'status' => 'no_changes', 'at' => gmdate( 'c' ), 'plan' => $plan );
		}
		$from = $restore ? 'after' : 'before';
		$to   = $restore ? 'before' : 'after';
		$ids  = array_column( $plan['pages'], 'id' );
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				throw new RuntimeException( 'Could not start the database transaction.' );
			}
			// Serialize updater runs; create a stable option row even before the first update.
			if ( null === get_option( self::RUN_OPTION, null ) ) {
				if ( ! add_option( self::RUN_OPTION, array( 'status' => 'ready' ), '', false ) ) {
					throw new RuntimeException( 'Another updater request started. Refresh the preview.' );
				}
			}
			$run_raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", self::RUN_OPTION ) );
			$run     = maybe_unserialize( $run_raw );
			if ( ! $restore && isset( $run['status'] ) && 'applied' === $run['status'] ) {
				throw new RuntimeException( 'This one-time update has already been applied. Review its report instead of applying another batch.' );
			}
			if ( $restore && ( ! isset( $run['status'], $run['plan'] ) || 'applied' !== $run['status'] || self::fingerprint( $plan ) !== self::fingerprint( $run['plan'] ) ) ) {
				throw new RuntimeException( 'There is no matching applied update to restore.' );
			}
			foreach ( $plan['pages'] as $change ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $change['id'] ), ARRAY_A );
				if ( $row !== $change[ $from ] ) {
					throw new RuntimeException( 'Page ' . $change['id'] . ' changed after the preview or update. Nothing was overwritten. Generate a fresh preview, or review newer edits before recovery.' );
				}
				$lock = wp_check_post_lock( $change['id'] );
				if ( $lock ) {
					throw new RuntimeException( 'Page ' . $change['id'] . ' is being edited. Ask the editor to close it, then generate a fresh preview.' );
				}
			}
			$settings_raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", self::SETTINGS ) );
			$settings     = null === $settings_raw ? array() : maybe_unserialize( $settings_raw );
			foreach ( $plan['tags'] as $key => $change ) {
				if ( self::tag_state( $settings, $key ) !== $change[ $from ] ) {
					throw new RuntimeException( 'The Instagram tag settings changed. Nothing was overwritten. Generate a fresh preview or review the newer settings.' );
				}
				if ( $change[ $to ]['exists'] ) {
					$settings['sections']['adopt'][ $key ] = $change[ $to ]['value'];
				} else {
					unset( $settings['sections']['adopt'][ $key ] );
				}
			}
			foreach ( $plan['pages'] as $change ) {
				clean_post_cache( $change['id'] );
				// This is a migration of existing stored markup, not a new editor submission.
				// An ordinary wp_update_post() save can remove existing SVG/custom HTML via
				// KSES or plugin save filters. Write only the deterministic, previewed changes
				// after the locked before-value checks above. Keep the exact read-back check.
				// The on-site run record provides recovery even when revisions are disabled.
				$fields = array();
				foreach ( array( 'post_title', 'post_content', 'post_excerpt' ) as $field ) {
					$value = $change[ $to ][ $field ];
					if ( $value !== $change[ $from ][ $field ] ) {
						$fields[ $field ] = $value;
					}
				}
				$fields['post_modified']     = current_time( 'mysql' );
				$fields['post_modified_gmt'] = current_time( 'mysql', true );
				$result = $wpdb->update( $wpdb->posts, $fields, array( 'ID' => $change['id'] ), null, array( '%d' ) );
				if ( false === $result || 1 !== $result ) {
					throw new RuntimeException( 'Could not update page ' . $change['id'] . '.' );
				}
				$actual = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d", $change['id'] ), ARRAY_A );
				if ( $actual !== $change[ $to ] ) {
					$changed = array();
					foreach ( $change[ $to ] as $field => $value ) {
						if ( ! isset( $actual[ $field ] ) || $actual[ $field ] !== $value ) {
							$changed[] = $field;
						}
					}
					throw new RuntimeException( 'The database did not preserve the planned values for page ' . $change['id'] . ' (' . implode( ', ', $changed ) . '). The batch was rolled back.' );
				}
			}
			if ( $plan['tags'] ) {
				wp_cache_delete( self::SETTINGS, 'options' );
				update_option( self::SETTINGS, $settings, false );
				$actual_settings = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::SETTINGS ) ) );
				if ( $actual_settings !== $settings ) {
					throw new RuntimeException( 'The Instagram settings could not be saved exactly. The batch was rolled back.' );
				}
			}
			$record = array( 'version' => self::VERSION, 'status' => $restore ? 'restored' : 'applied', 'at' => gmdate( 'c' ), 'user_id' => get_current_user_id(), 'plan' => $plan );
			wp_cache_delete( self::RUN_OPTION, 'options' );
			if ( ! update_option( self::RUN_OPTION, $record, false ) ) {
				throw new RuntimeException( 'Could not store the recovery record. The batch was rolled back.' );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'The database did not confirm the commit. Check the report before retrying.' );
			}
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			self::clear_caches( $ids );
			return new WP_Error( 'update_stopped', $error->getMessage() );
		}
		self::clear_caches( $ids );
		return $record;
	}

	private static function clear_caches( $ids ) {
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
		}
		wp_cache_delete( self::SETTINGS, 'options' );
		wp_cache_delete( self::RUN_OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	private static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Administrator access is required.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'tools.php' ) );
	}

	private static function fail( $error ) {
		wp_die( esc_html( $error->get_error_message() ) . '<p><a href="' . esc_url( self::url() ) . '">Return to Happy Tails Update</a></p>', 'Happy Tails Update stopped', array( 'response' => 409, 'back_link' => true ) );
	}

	public static function preview() {
		self::authorize( 'lfar_ht_preview' );
		$ready = self::preflight();
		if ( is_wp_error( $ready ) ) {
			self::fail( $ready );
		}
		$plan = self::plan();
		if ( is_wp_error( $plan ) ) {
			self::fail( $plan );
		}
		$token = wp_generate_password( 24, false );
		set_transient( 'lfar_ht_preview_' . get_current_user_id(), array( 'token' => $token, 'plan' => $plan ), 30 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'preview' => '1' ) ) );
		exit;
	}

	public static function apply_request() {
		self::authorize( 'lfar_ht_apply' );
		$ready = self::preflight();
		if ( is_wp_error( $ready ) ) {
			self::fail( $ready );
		}
		$preview = get_transient( 'lfar_ht_preview_' . get_current_user_id() );
		$token   = isset( $_POST['preview_token'] ) ? sanitize_text_field( wp_unslash( $_POST['preview_token'] ) ) : '';
		if ( ! $preview || ! hash_equals( $preview['token'], $token ) ) {
			self::fail( new WP_Error( 'expired', 'The preview expired. Generate a fresh preview.' ) );
		}
		$fresh = self::plan();
		if ( is_wp_error( $fresh ) ) {
			self::fail( $fresh );
		}
		if ( self::fingerprint( $fresh ) !== self::fingerprint( $preview['plan'] ) ) {
			self::fail( new WP_Error( 'stale', 'Content changed after the preview. Generate a fresh preview; nothing was overwritten.' ) );
		}
		$result = self::execute( $preview['plan'] );
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		delete_transient( 'lfar_ht_preview_' . get_current_user_id() );
		wp_safe_redirect( self::url( array( 'done' => $result['status'] ) ) );
		exit;
	}

	public static function restore_request() {
		self::authorize( 'lfar_ht_restore' );
		$record = get_option( self::RUN_OPTION );
		if ( ! is_array( $record ) || 'applied' !== $record['status'] ) {
			self::fail( new WP_Error( 'no_backup', 'No applied update is available for recovery.' ) );
		}
		$result = self::execute( $record['plan'], true );
		if ( is_wp_error( $result ) ) {
			self::fail( $result );
		}
		delete_transient( 'lfar_ht_preview_' . get_current_user_id() );
		wp_safe_redirect( self::url( array( 'done' => 'restored' ) ) );
		exit;
	}

	public static function report( $record ) {
		$pages = array();
		foreach ( $record['plan']['pages'] as $change ) {
			$fields = array();
			foreach ( $change['before'] as $field => $value ) {
				if ( $value !== $change['after'][ $field ] ) {
					$fields[] = $field;
				}
			}
			$pages[] = array( 'id' => $change['id'], 'type' => $change['type'], 'title' => $change['title'], 'changed_fields' => $fields );
		}
		return array( 'update' => 'LFAR Happy Tails ' . ( isset( $record['version'] ) ? $record['version'] : '1.0.0' ), 'status' => $record['status'], 'at_utc' => $record['at'], 'pages' => $pages, 'instagram_tag_changes' => $record['plan']['tags'], 'warnings' => $record['plan']['warnings'] );
	}

	public static function download_report() {
		self::authorize( 'lfar_ht_report' );
		$record = get_option( self::RUN_OPTION );
		if ( ! is_array( $record ) || empty( $record['plan'] ) ) {
			self::fail( new WP_Error( 'no_report', 'There is no update report yet.' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="lfar-happy-tails-report.json"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( self::report( $record ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	private static function form( $action, $label, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:16px 0">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		echo $extra; // Only internally generated, escaped hidden inputs.
		submit_button( $label, 'primary', 'submit', false );
		echo '</form>';
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Administrator access is required.' );
		}
		$ready   = self::preflight();
		$record  = get_option( self::RUN_OPTION );
		$preview = get_transient( 'lfar_ht_preview_' . get_current_user_id() );
		echo '<div class="wrap"><h1>Happy Tails Update</h1><p>Update saved page wording, section identifiers, and Adopt Instagram tags. Preview first, then apply once. Other content and settings are preserved.</p>';
		echo '<p>Take a hosting backup and ask editors to close their page editors while applying the update. Installing or activating this plugin does not change pages.</p>';
		if ( is_wp_error( $ready ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( $ready->get_error_message() ) . '</p></div>';
		} else {
			self::form( 'lfar_ht_preview', 'Preview changes' );
		}
		if ( $preview && ! is_wp_error( $ready ) ) {
			$plan = $preview['plan'];
			echo '<h2>Preview</h2><p>' . count( $plan['pages'] ) . ' saved page/content item(s) and ' . count( $plan['tags'] ) . ' Instagram tag field(s) will change. Preview expires after 30 minutes.</p>';
			foreach ( $plan['pages'] as $change ) {
				echo '<h3>' . esc_html( $change['title'] ) . ' — ID ' . (int) $change['id'] . '</h3>';
				foreach ( $change['before'] as $field => $value ) {
					if ( $value !== $change['after'][ $field ] ) {
						echo '<details><summary>' . esc_html( $field ) . '</summary>' . wp_text_diff( $value, $change['after'][ $field ], array( 'title_left' => 'Current', 'title_right' => 'After update' ) ) . '</details>';
					}
				}
			}
			foreach ( $plan['tags'] as $key => $change ) {
				echo '<p>Instagram Adopt ' . esc_html( $key ) . ': <code>' . esc_html( (string) $change['before']['value'] ) . '</code> → <code>' . esc_html( (string) $change['after']['value'] ) . '</code></p>';
			}
			if ( $plan['pages'] || $plan['tags'] ) {
				self::form( 'lfar_ht_apply', 'Apply these changes', '<input type="hidden" name="preview_token" value="' . esc_attr( $preview['token'] ) . '">' );
			} else {
				echo '<p><strong>No saved content changes are needed.</strong> Pattern-backed pages use the uploaded theme automatically.</p>';
			}
		}
		if ( is_array( $record ) && ! empty( $record['plan'] ) ) {
			echo '<h2>Last update</h2><p>Status: <strong>' . esc_html( $record['status'] ) . '</strong>. Recorded ' . esc_html( $record['at'] ) . '.</p>';
			self::form( 'lfar_ht_report', 'Download report' );
			if ( 'applied' === $record['status'] ) {
				echo '<details><summary>Recovery</summary><p>Restore saved content and tag fields to their previous values. Recovery stops if those fields have newer edits. To complete a rollback, also upload the original theme ZIP and clear caches.</p>';
				self::form( 'lfar_ht_restore', 'Restore previous saved content and tags' );
				echo '</details>';
			}
		}
		echo '<p>After verification, download the report and deactivate/delete this temporary plugin. The recovery record stays in this site’s database; reinstalling this plugin restores access to it.</p></div>';
	}
}

LFAR_Happy_Tails_Update::init();
