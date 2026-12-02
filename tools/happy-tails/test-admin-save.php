<?php
/** Reproduce a save in an admin installation that filters HTML, using only the disposable DB. */
define( 'WP_ADMIN', true );
define( 'DISALLOW_UNFILTERED_HTML', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1:33818';
$_SERVER['REQUEST_URI'] = '/wp-admin/admin-post.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$base = dirname( __DIR__, 2 ) . '/wordpress-exports/happy-tails-build';
require $base . '/test-site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require $base . '/plugin/lfar-happy-tails-update/lfar-happy-tails-update.php';
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( $admins[0] );
$plan = LFAR_Happy_Tails_Update::plan();
if ( is_wp_error( $plan ) ) {
	throw new RuntimeException( $plan->get_error_message() );
}
$adopt = get_page_by_path( 'adopt' );
$before = $adopt->post_content;
$observed = array();
$observer = function ( $data, $postarr ) use ( $adopt, &$observed ) {
	if ( isset( $postarr['ID'] ) && (int) $postarr['ID'] === (int) $adopt->ID ) {
		$observed = array( 'content_bytes' => strlen( wp_unslash( $data['post_content'] ) ), 'svg_count' => substr_count( wp_unslash( $data['post_content'] ), '<svg' ) );
	}
	return $data;
};
add_filter( 'wp_insert_post_data', $observer, PHP_INT_MAX, 2 );
$destructive_filter = function ( $data ) {
	$data['post_content'] = 'This editor-save filter must not run during a content migration.';
	return $data;
};
add_filter( 'wp_insert_post_data', $destructive_filter, 100 );
$result = LFAR_Happy_Tails_Update::execute( $plan );
remove_filter( 'wp_insert_post_data', $observer, PHP_INT_MAX );
remove_filter( 'wp_insert_post_data', $destructive_filter, 100 );
if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}
clean_post_cache( $adopt->ID );
$after = get_post( $adopt->ID )->post_content;
if ( LFAR_Happy_Tails_Update::text( $before ) !== $after || substr_count( $before, '<svg' ) !== substr_count( $after, '<svg' ) || $observed ) {
	throw new RuntimeException( 'The migration changed unrelated markup or invoked an editor-save filter.' );
}
$recovery = LFAR_Happy_Tails_Update::execute( $result['plan'], true );
if ( is_wp_error( $recovery ) ) {
	throw new RuntimeException( $recovery->get_error_message() );
}
clean_post_cache( $adopt->ID );
echo wp_json_encode( array(
	'unfiltered_html' => current_user_can( 'unfiltered_html' ),
	'content_filter_active' => false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' ),
	'before_bytes' => strlen( $before ), 'before_svg_count' => substr_count( $before, '<svg' ),
	'observed_save' => $observed,
	'result' => $result['status'],
	'after_svg_count' => substr_count( $after, '<svg' ),
	'exact_recovery' => $before === get_post( $adopt->ID )->post_content,
) ) . PHP_EOL;
echo "PASS: admin migration/recovery preserve existing SVGs and all other markup with KSES and a destructive editor-save filter enabled.\n";
