<?php
/** One classification/search service for HTML, enhancement and homepage selection. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function lfar_events_input( $q, $page ) {
	$q = is_scalar( $q ) ? mb_substr( trim( wp_check_invalid_utf8( (string) $q, true ) ), 0, 160 ) : '';
	$page = is_scalar( $page ) && preg_match( '/^[0-9]{1,9}$/D', (string) $page ) ? max( 1, (int) $page ) : 1;
	return array( $q, $page );
}
function lfar_events_sql( $now = null ) {
	global $wpdb;
	$now = null === $now ? time() : (int) $now;
	$from = " FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} e ON e.post_id=p.ID AND e.meta_key='_lfar_eligible'
	 JOIN {$wpdb->postmeta} c ON c.post_id=p.ID AND c.meta_key='_lfar_caption'
	 JOIN {$wpdb->postmeta} d ON d.post_id=p.ID AND d.meta_key='_lfar_end'
	 JOIN {$wpdb->postmeta} t ON t.post_id=p.ID AND t.meta_key='_lfar_published'
	 JOIN {$wpdb->postmeta} s ON s.post_id=p.ID AND s.meta_key='_lfar_sort'";
	$where = " WHERE p.post_type='lfar_ig_event' AND p.post_status='private' AND e.meta_value='1'";
	$newest = (int) $wpdb->get_var( "SELECT p.ID $from $where ORDER BY CAST(t.meta_value AS UNSIGNED) DESC,p.ID DESC LIMIT 1" );
	$up = $wpdb->prepare( '(CAST(d.meta_value AS UNSIGNED)>=%d OR (d.meta_value=\'0\' AND p.ID=%d))', $now, $newest );
	return array( $from, $where, $up );
}
function lfar_events_cards( $ids ) {
	$out = array();
	foreach ( $ids as $id ) {
		$p = get_post_meta( $id, '_lfar_data', true );
		if ( ! is_array( $p ) ) { continue; }
		// Return a compatible internal card shape, never expose this array over REST.
		$p['archive_image'] = $p['image'] ? lfar_events_dir()['url'] . '/' . rawurlencode( $p['image'] ) : '';
		$out[] = $p;
	}
	return $out;
}
function lfar_events_upcoming( $now = null ) {
	global $wpdb;
	list( $from, $where, $up ) = lfar_events_sql( $now );
	return lfar_events_cards( $wpdb->get_col( "SELECT p.ID $from $where AND $up ORDER BY (d.meta_value='0') ASC, CAST(d.meta_value AS UNSIGNED) ASC,p.ID ASC" ) );
}
function lfar_events_query( $q = '', $page = 1, $now = null ) {
	global $wpdb;
	list( $q, $page ) = lfar_events_input( $q, $page );
	list( $from, $where, $up ) = lfar_events_sql( $now );
	$where .= " AND NOT $up";
	foreach ( preg_split( '/\s+/u', mb_strtolower( $q ), -1, PREG_SPLIT_NO_EMPTY ) as $term ) {
		$term = ltrim( $term, '#' );
		if ( '' !== $term ) {
			// Binary comparison after lowercasing preserves literal accent/punctuation semantics.
			$where .= $wpdb->prepare( ' AND CAST(LOWER(c.meta_value) AS BINARY) LIKE %s', '%' . $wpdb->esc_like( $term ) . '%' );
		}
	}
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) $from $where" );
	$pages = max( 1, (int) ceil( $total / 20 ) );
	$page = min( $pages, $page );
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID $from $where ORDER BY CAST(s.meta_value AS UNSIGNED) DESC,p.ID DESC LIMIT %d OFFSET %d", 20, ( $page - 1 ) * 20 ) );
	return array( 'items' => lfar_events_cards( $ids ), 'total' => $total, 'pages' => $pages, 'page' => $page, 'query' => $q );
}
function lfar_events_split() {
	$past = lfar_events_query();
	return array( 'upcoming' => lfar_events_upcoming(), 'past' => $past['items'] );
}
