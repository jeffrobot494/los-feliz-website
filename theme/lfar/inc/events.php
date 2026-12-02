<?php
/** Events presentation and read-only progressive enhancement. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function lfar_events_base_url() {
	$page = get_page_by_path( 'events' );
	return $page ? get_permalink( $page ) : home_url( '/events/' );
}
function lfar_events_link( $q = '', $page = 1 ) {
	$args = array();
	if ( '' !== $q ) { $args['events_q'] = rawurlencode( $q ); }
	if ( $page > 1 ) { $args['events_page'] = $page; }
	return add_query_arg( $args, lfar_events_base_url() ) . '#past';
}
function lfar_events_card_html( $p, $past, $next = false ) {
	$date = $p['event_end'] ? lfar_ig_event_when_text( $p ) : 'Posted ' . wp_date( 'F j, Y', $p['ts'] );
	$html = '<article class="news-card col-event events-clickable-card"><a class="thumb" href="' . esc_url( $p['permalink'] ) . '" target="_blank" rel="noopener">'
		. '<span class="tag">' . ( $past ? 'Past event' : ( $next ? 'Next event' : 'Event' ) ) . '</span>'
		. '<img src="' . esc_url( lfar_ig_img_url( $p ) ) . '" alt="' . esc_attr( $p['parsed']['title'] ) . '" loading="lazy"/>'
		. '<span class="overlay-mask">View post</span></a><div class="news-body">'
		. '<p class="event-date">' . esc_html( $date ) . '</p><h3>' . esc_html( $p['parsed']['title'] ) . '</h3>'
		. ( $p['parsed']['text'] ? '<p>' . esc_html( $p['parsed']['text'] ) . '</p>' : '' );
	$html .= '<div class="event-tags" aria-label="Search by hashtag">';
	foreach ( array_slice( $p['tags'], 0, 6 ) as $tag ) {
		$html .= '<a class="event-tag" data-event-query="' . esc_attr( '#' . $tag ) . '" href="' . esc_url( lfar_events_link( '#' . $tag ) ) . '">#' . esc_html( $tag ) . '</a>';
	}
	return $html . '</div><a class="more event-post-link" href="' . esc_url( $p['permalink'] ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( 'View ' . $p['parsed']['title'] . ' on Instagram (opens in a new tab)' ) . '">View on Instagram</a></div></article>';
}
function lfar_events_pager_html( $result, $position ) {
	if ( $result['pages'] < 2 ) { return ''; }
	$html = '<nav class="events-pager" aria-label="Past events pages, ' . esc_attr( $position ) . '">';
	$links = array( array( 'Previous', $result['page'] - 1 ) );
	// Numbered links near the current page plus both ends; bounded for a growing archive.
	for ( $i = 1; $i <= $result['pages']; $i++ ) {
		if ( $result['pages'] <= 9 || 1 === $i || $result['pages'] === $i || abs( $i - $result['page'] ) <= 2 ) { $links[] = array( (string) $i, $i ); }
		elseif ( abs( $i - $result['page'] ) === 3 ) { $links[] = array( '…', 0 ); }
	}
	$links[] = array( 'Next', $result['page'] + 1 );
	foreach ( $links as $link ) {
		list( $label, $page ) = $link;
		if ( $page < 1 || $page > $result['pages'] ) { $html .= '<span aria-disabled="true">' . esc_html( $label ) . '</span>'; continue; }
		$html .= '<a data-event-page="' . (int) $page . '" href="' . esc_url( lfar_events_link( $result['query'], $page ) ) . '"'
			. ( $page === $result['page'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	return $html . '</nav>';
}
function lfar_events_results_html( $result ) {
	$total = $result['total'];
	$start = $total ? ( $result['page'] - 1 ) * 20 + 1 : 0;
	$end = min( $total, $result['page'] * 20 );
	$html = '<div class="events-results-toolbar"><p class="events-count" tabindex="-1">'
		. esc_html( sprintf( '%d–%d of %d past events', $start, $end, $total ) ) . '</p><span>Newest event first</span>'
		. lfar_events_pager_html( $result, 'top' ) . '</div><div class="news-grid events-past">';
	foreach ( $result['items'] as $p ) { $html .= lfar_events_card_html( $p, true ); }
	$html .= '</div>';
	if ( ! $total ) {
		$html .= '<div class="events-empty"><h3>' . ( $result['query'] ? 'No matching past events' : 'Past events will collect here' ) . '</h3>'
			. '<p>' . ( $result['query'] ? 'Try another word or hashtag, or clear your search.' : 'Check back after our next event.' ) . '</p>'
			. ( $result['query'] ? '<a data-event-query="" href="' . esc_url( lfar_events_link() ) . '">Clear search</a>' : '' ) . '</div>';
	}
	return $html . '<div class="events-bottom-pagination">' . lfar_events_pager_html( $result, 'bottom' )
		. '<p>Page ' . (int) $result['page'] . ' of ' . (int) $result['pages'] . '</p><a href="#past">Back to search</a></div>';
}
function lfar_events_upcoming_block() {
	$posts = function_exists( 'lfar_events_upcoming' ) ? lfar_events_upcoming() : array();
	$html = '<div class="news-grid events-upcoming">';
	foreach ( $posts as $i => $p ) { $html .= lfar_events_card_html( $p, false, 0 === $i ); }
	return $html . '</div>' . ( $posts ? '' : '<p class="feed-note">No upcoming events right now. Check back soon.</p>' );
}
function lfar_events_archive_block( $attributes = array() ) {
	if ( ! function_exists( 'lfar_events_query' ) ) {
		return '<p class="feed-note">The events archive is temporarily unavailable. Please check back soon.</p>';
	}
	$result = lfar_events_query( wp_unslash( $_GET['events_q'] ?? '' ), $_GET['events_page'] ?? 1 );
	$attributes = wp_parse_args( $attributes, array( 'label' => 'Find a past event', 'placeholder' => 'Search captions or #hashtags', 'help' => 'Use any word or hashtag; multiple words narrow your search.' ) );
	$html = '<div class="lfar-events-archive" data-endpoint="' . esc_url( rest_url( 'lfar/v1/events' ) ) . '" data-base="' . esc_url( lfar_events_base_url() ) . '">'
		. '<form class="events-search" method="get" action="' . esc_url( lfar_events_base_url() ) . '#past" role="search" aria-label="Search past events">'
		. '<label for="events-search-input">' . esc_html( $attributes['label'] ) . '</label><div class="events-search-field">'
		. '<input id="events-search-input" type="search" name="events_q" value="' . esc_attr( $result['query'] ) . '" maxlength="160" placeholder="' . esc_attr( $attributes['placeholder'] ) . '" aria-describedby="events-search-help" aria-controls="events-results" autocomplete="off"/>'
		. '<button type="submit">Search</button><a class="events-clear" data-event-query="" href="' . esc_url( lfar_events_link() ) . '">Clear</a></div>'
		. '<p id="events-search-help">' . esc_html( $attributes['help'] ) . '</p><div class="event-tags"><span>Try a tag:</span>';
	foreach ( array( 'adoption', 'fundraiser', 'volunteer', 'petco' ) as $tag ) {
		$html .= '<a class="event-tag" data-event-query="#' . $tag . '" href="' . esc_url( lfar_events_link( '#' . $tag ) ) . '">#' . $tag . '</a>';
	}
	return $html . '</div></form><p class="events-status screen-reader-text" role="status" aria-live="polite"></p>'
		. '<p class="events-error" hidden>Results could not load. <button type="button" class="events-retry">Try again</button> or <a class="events-server-link" href="' . esc_url( lfar_events_link( $result['query'], $result['page'] ) ) . '">load the page</a>.</p>'
		. '<div id="events-results">' . lfar_events_results_html( $result ) . '</div></div>';
}
add_action( 'init', function () {
	wp_register_script( 'lfar-events-editor', get_theme_file_uri( 'assets/js/events-editor.js' ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ), lfar_ver( 'assets/js/events-editor.js' ), true );
	register_block_type( get_theme_file_path( 'blocks/events-upcoming' ), array( 'render_callback' => 'lfar_events_upcoming_block' ) );
	register_block_type( get_theme_file_path( 'blocks/events-archive' ), array( 'render_callback' => 'lfar_events_archive_block' ) );
} );
add_action( 'rest_api_init', function () {
	register_rest_route( 'lfar/v1', '/events', array( 'methods' => 'GET', 'permission_callback' => '__return_true',
		'callback' => function ( $request ) {
			if ( ! function_exists( 'lfar_events_query' ) ) { return new WP_Error( 'unavailable', 'Archive temporarily unavailable.', array( 'status' => 503 ) ); }
			$r = lfar_events_query( $request->get_param( 'q' ), $request->get_param( 'page' ) );
			$response = new WP_REST_Response( array( 'html' => lfar_events_results_html( $r ), 'total' => $r['total'], 'pages' => $r['pages'], 'page' => $r['page'], 'query' => $r['query'] ) );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		},
	) );
} );
add_action( 'wp_enqueue_scripts', function () {
	if ( 'events' !== lfar_page_key() ) { return; }
	wp_enqueue_style( 'lfar-events', get_theme_file_uri( 'assets/css/events.css' ), array( 'lfar-adjust' ), lfar_ver( 'assets/css/events.css' ) );
	wp_enqueue_script( 'lfar-events', get_theme_file_uri( 'assets/js/events.js' ), array(), lfar_ver( 'assets/js/events.js' ), true );
}, 25 );

// Prevent normal application-level caching of time-sensitive event transitions.
// A reverse proxy/page-cache drop-in must also exclude Events and limit Home TTL.
add_action( 'template_redirect', function () {
	if ( function_exists( 'lfar_events_query' ) && in_array( lfar_page_key(), array( 'events', 'home' ), true ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		nocache_headers();
	}
} );
