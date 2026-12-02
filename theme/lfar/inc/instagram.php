<?php
/** Theme presentation for the optional LFAR Instagram plugin. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
// LFAR_EVENTS_PLUGIN_COMPAT: install this theme before activating the plugin.
if ( ! defined( 'LFAR_INSTAGRAM_VERSION' ) ) { require_once __DIR__ . '/instagram-fallback.php'; }

function lfar_ig_ig_icon() {
	return '<svg viewbox="0 0 24 24"><rect height="18" rx="5" width="18" x="3" y="3"></rect><circle cx="12" cy="12" r="4"></circle></svg>';
}

function lfar_ig_img_url( $p ) {
	if ( array_key_exists( 'archive_image', $p ) ) { return $p['archive_image'] ?: get_theme_file_uri( 'assets/images/a-volunteer-holding-a-small-tan-dog.jpg' ); }
	$dir = lfar_ig_upload_dir();
	return $dir['url'] . '/' . $p['image'] . '?v=' . (int) $p['ts'];
}

/** One card in the About / Get Involved grid (same markup as the mockup cards). */
function lfar_ig_news_card( $p, $more ) {
	$tag = '';
	if ( $p['label'] ) {
		$tag = '<span class="tag' . ( $p['urgent'] ? ' urgent' : '' ) . '">' . esc_html( $p['label'] ) . '</span>';
	}
	$video = 'VIDEO' === $p['type'] ? ' (video)' : '';
	return '<article class="news-card' . ( $more ? ' more-post" hidden=""' : '" data-anim="fade-up"' ) . ">\n"
		. '<a class="thumb" href="' . esc_url( $p['permalink'] ) . '" target="_blank" rel="noopener">'
		. '<img alt="' . esc_attr( $p['parsed']['title'] . $video ) . '" loading="lazy" src="' . esc_url( lfar_ig_img_url( $p ) ) . '"/>'
		. $tag . '<span class="overlay-mask">View post</span></a>' . "\n"
		. '<div class="news-body">' . "\n"
		. '<div class="meta"><span>' . lfar_ig_ig_icon() . 'Instagram · ' . esc_html( wp_date( 'M j, Y', $p['ts'] ) ) . '</span></div>' . "\n"
		. '<h4>' . esc_html( $p['parsed']['title'] ) . '</h4>' . "\n"
		. ( $p['parsed']['text'] ? '<p>' . esc_html( $p['parsed']['text'] ) . '</p>' . "\n" : '' )
		. "</div>\n</article>\n";
}

/**
 * Visitor-facing date line. A range shows the start and the end, not the end alone.
 *
 * @param array $p Post with event_start, event_end, event_has_time.
 */
function lfar_ig_event_when_text( $p ) {
	$end   = (int) $p['event_end'];
	$start = ! empty( $p['event_start'] ) ? (int) $p['event_start'] : $end;
	$same  = wp_date( 'Ymd', $start ) === wp_date( 'Ymd', $end );
	$timed = ! empty( $p['event_has_time'] );
	if ( $timed && $same ) {
		$from = wp_date( 'g:i a', $start );
		$to   = wp_date( 'g:i a', $end );
		// A single clock time is the start. End-of-day is only how we know the event is over.
		$clock = ( 235959 === (int) wp_date( 'His', $end ) || $from === $to ) ? $from : $from . ' – ' . $to;
		return wp_date( 'l, F j, Y', $start ) . ' · ' . $clock;
	}
	if ( $timed ) {
		return wp_date( 'l, F j, Y · g:i a', $start ) . ' – ' . wp_date( 'l, F j, Y · g:i a', $end );
	}
	if ( ! $same ) {
		return wp_date( 'F j, Y', $start ) . ' – ' . wp_date( 'F j, Y', $end );
	}
	return wp_date( 'l, F j, Y', $start );
}

/**
 * One homepage column card, or one card on the Events page.
 *
 * @param array  $p      Post, or empty array for a column with nothing in it.
 * @param string $column event | update | urgent.
 * @param bool   $past    Past-events archive (date line, no "next" label).
 * @param bool   $is_next True only for the single next event. Later upcoming cards say "Event".
 */
function lfar_ig_column_card( $p, $column, $past = false, $is_next = true ) {
	$labels = array(
		'event'  => array( 'Next event', '' ),
		'update' => array( 'Update', 'update' ),
		'urgent' => array( 'Urgent need', 'urgent' ),
	);
	if ( $past ) {
		$labels['event'] = array( 'Past event', '' );
	} elseif ( 'event' === $column && ! $is_next ) {
		$labels['event'] = array( 'Event', '' );
	}
	$label = $labels[ $column ];
	$tag   = '<span class="tag' . ( $label[1] ? ' ' . $label[1] : '' ) . '">' . esc_html( $label[0] ) . '</span>';
	$clock = '<svg viewbox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>';
	$cal   = '<svg viewbox="0 0 24 24"><rect height="16" rx="2" width="18" x="3" y="5"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg>';
	if ( ! $p ) {
		$empty = array(
			'event'  => array( 'No upcoming event', 'The next event stays in this column until it is over.' ),
			'update' => array( 'No update right now', 'A post tagged #update or #news shows here.' ),
			'urgent' => array( 'No urgent need right now', 'A post tagged #urgentneed shows here.' ),
		);
		return '<article class="news-card news-card-empty col-' . esc_attr( $column ) . '">' . "\n"
			. '<div class="thumb thumb-empty">' . $tag . '</div>' . "\n"
			. '<div class="news-body"><h4>' . esc_html( $empty[ $column ][0] ) . '</h4>'
			. '<p>' . esc_html( $empty[ $column ][1] ) . '</p></div></article>' . "\n";
	}
	$link = esc_url( $p['permalink'] );
	$when = '';
	if ( 'event' === $column && ! empty( $p['event_end'] ) ) {
		$when = '<span>' . $cal . esc_html( lfar_ig_event_when_text( $p ) ) . '</span>';
	}
	$posted = '<span>' . $clock . 'Posted ' . esc_html( wp_date( 'F j, Y', $p['ts'] ) ) . '</span>';
	$class  = 'news-card col-' . $column . ( ( 'event' === $column && ! $past && $is_next ) ? ' is-next' : '' );
	return '<article class="' . esc_attr( $class ) . '" data-anim="fade-up">' . "\n"
		. '<a class="thumb" href="' . $link . '" target="_blank" rel="noopener">' . $tag
		. '<img alt="' . esc_attr( $p['parsed']['title'] ) . '" loading="lazy" src="' . esc_url( lfar_ig_img_url( $p ) ) . '"/>'
		. '<span class="overlay-mask">View post</span></a>' . "\n"
		. '<div class="news-body">' . "\n"
		. '<div class="meta">' . $when . $posted . '</div>' . "\n"
		. '<h4>' . esc_html( $p['parsed']['title'] ) . '</h4>' . "\n"
		. ( $p['parsed']['text'] ? '<p>' . esc_html( $p['parsed']['text'] ) . '</p>' . "\n" : '' )
		. '<p class="lfar-a"><a class="more" href="' . $link . '" target="_blank" rel="noopener">View on Instagram <i>→</i></a></p>' . "\n"
		. "</div>\n</article>\n";
}

/** The three homepage columns, in order: event, update, urgent need. */
function lfar_ig_home_columns_html() {
	$cols = lfar_ig_home_columns();
	return lfar_ig_column_card( $cols['event'], 'event' )
		. lfar_ig_column_card( $cols['urgent'], 'urgent' )
		. lfar_ig_column_card( $cols['update'], 'update' );
}

/** Home's featured Happy Tail (replaces the "Success Story: Pepper" row). */
function lfar_ig_home_story( $p ) {
	$parsed = lfar_ig_parse_caption( $p['caption'], 420 );
	return '<div class="wp-block-group row lfar-featured-story"><div class="wp-block-group sec-image order-img" data-anim="fade-down">'
		. '<figure class="wp-block-image border-irregular">'
		. '<img src="' . esc_url( lfar_ig_img_url( $p ) ) . '" alt="' . esc_attr( $parsed['title'] ) . '" style="aspect-ratio:4/3;object-fit:cover"/></figure></div>' . "\n"
		. '<div class="wp-block-group custom" data-anim="slide-right">' . "\n"
		. '<h3 class="wp-block-heading">' . esc_html( $parsed['title'] ) . '</h3>' . "\n"
		. ( $parsed['text'] ? '<p>' . esc_html( $parsed['text'] ) . '</p>' . "\n" : '' )
		. '<p class="lfar-a"><a class="btn" href="/adopt/#stories">Read more Happy Tails</a></p>' . "\n"
		. "</div></div>\n";
}

/** One Happy Tails story on the Adopt page (same markup as the mockup). */
function lfar_ig_story( $p, $more ) {
	$label = $p['label'] ? $p['label'] : 'Happy Tail';
	$icon  = '<svg aria-hidden="true" class="ig" viewbox="0 0 24 24"><rect height="18" rx="5" width="18" x="3" y="3"></rect><circle cx="12" cy="12" r="4.2"></circle><circle class="dot" cx="17.3" cy="6.7" r="1.1"></circle></svg>';
	return '<li class="story"' . ( $more ? ' hidden=""' : ' data-anim="fade-up"' ) . ">\n"
		. '<a class="thumb" href="' . esc_url( $p['permalink'] ) . '" target="_blank" rel="noopener"><span class="tag update">' . $icon . esc_html( $label ) . '</span>'
		. '<img alt="' . esc_attr( $p['parsed']['title'] ) . '" loading="lazy" src="' . esc_url( lfar_ig_img_url( $p ) ) . '"/><span class="overlay-mask">View on Instagram</span></a>' . "\n"
		. '<div class="story-body">' . "\n"
		. '<h4>' . esc_html( $p['parsed']['title'] ) . '</h4>' . "\n"
		. '<p class="story-meta">' . esc_html( wp_date( 'M j, Y', $p['ts'] ) ) . '</p>' . "\n"
		. ( $p['parsed']['text'] ? '<p>' . esc_html( $p['parsed']['text'] ) . '</p>' . "\n" : '' )
		. "</div>\n</li>\n";
}

function lfar_ig_empty_note() {
	return '<p class="feed-note lfar-ig-empty">New posts are on our <a href="' . esc_url( lfar_ig_profile_url() ) . '" target="_blank" rel="noopener">Instagram</a>.</p>';
}

add_filter(
	'render_block',
	function ( $html, $block ) {
		if ( is_admin() ) { return $html; }
		if ( function_exists( 'lfar_events_upcoming' ) && 'home' === lfar_page_key() && 'core/group' === ( $block['blockName'] ?? '' ) && in_array( 'news-grid', explode( ' ', $block['attrs']['className'] ?? '' ), true ) ) {
			return '<div class="wp-block-group news-grid">' . lfar_ig_home_columns_html() . '</div>';
		}
		if ( ! lfar_ig_live() ) {
			return $html;
		}
		$page = lfar_page_key();
		if ( ! in_array( $page, array( 'home', 'about', 'get-involved', 'adopt', 'events' ), true ) ) {
			return $html;
		}
		$name  = isset( $block['blockName'] ) ? $block['blockName'] : '';
		$class = isset( $block['attrs']['className'] ) ? ' ' . $block['attrs']['className'] . ' ' : '';
		static $cache = array();
		foreach ( 'home' === $page ? array( 'home', 'adopt' ) : array( $page ) as $sec ) {
			if ( ! isset( $cache[ $sec ] ) ) {
				$cache[ $sec ] = lfar_ig_section_posts( $sec );
			}
		}
		$posts = $cache[ $page ];

		if ( 'home' === $page ) {
			// Three columns: next event, update, urgent need. Not the latest three posts.
			if ( 'core/group' === $name && false !== strpos( $class, ' news-grid ' ) ) {
				return '<div class="wp-block-group news-grid">' . "\n" . lfar_ig_home_columns_html() . '</div>';
			}
			// Identify the featured story by its block class, independent of editable copy.
			if ( 'core/group' === $name && false !== strpos( $class, ' lfar-featured-story ' ) && $cache['adopt'] ) {
				return lfar_ig_home_story( $cache['adopt'][0] );
			}
			return $html;
		}

		if ( 'events' === $page ) {
			$split = lfar_ig_events_split();
			if ( 'core/group' === $name && false !== strpos( $class, ' events-upcoming ' ) ) {
				$cards = '';
				foreach ( $split['upcoming'] as $i => $p ) {
					$cards .= lfar_ig_column_card( $p, 'event', false, 0 === $i );
				}
				if ( ! $cards ) {
					$cards = lfar_ig_column_card( array(), 'event' );
				}
				return '<div class="wp-block-group news-grid events-upcoming">' . "\n" . $cards . '</div>';
			}
			if ( 'core/group' === $name && false !== strpos( $class, ' events-past ' ) ) {
				$cards = '';
				foreach ( $split['past'] as $p ) {
					$cards .= lfar_ig_column_card( $p, 'event', true );
				}
				if ( ! $cards ) {
					return '<div class="wp-block-group news-grid events-past"></div><p class="feed-note">Past events will collect here.</p>';
				}
				return '<div class="wp-block-group news-grid events-past">' . "\n" . $cards . '</div>';
			}
			return $html;
		}

		// About / Get Involved: the card grid.
		if ( 'core/group' === $name && false !== strpos( $class, ' news-grid ' ) && false !== strpos( $html, 'id="feed-grid"' ) ) {
			if ( ! $posts ) {
				return '<div class="wp-block-group news-grid" id="feed-grid"></div>' . lfar_ig_empty_note();
			}
			$cards = '';
			foreach ( $posts as $i => $p ) {
				$cards .= lfar_ig_news_card( $p, $i >= 3 );
			}
			return '<div class="wp-block-group news-grid" id="feed-grid">' . "\n" . $cards . '</div>';
		}
		// The mockup's "Shows posts tagged…" note.
		if ( 'core/paragraph' === $name && false !== strpos( $class, ' feed-note ' ) ) {
			return '';
		}
		// "See more": only when there is more to see.
		if ( 'core/html' === $name && false !== strpos( $html, 'id="see-more"' ) && count( $posts ) <= 3 ) {
			return '';
		}
		// "Follow us on Instagram" buttons.
		if ( false !== strpos( $html, '>Follow us on Instagram<' ) ) {
			return str_replace( 'href="#">Follow us on Instagram<', 'href="' . esc_url( lfar_ig_profile_url() ) . '" target="_blank" rel="noopener">Follow us on Instagram<', $html );
		}
		// Adopt: Happy Tails.
		if ( 'core/html' === $name && false !== strpos( $html, '<ul class="stories">' ) ) {
			if ( ! $posts ) {
				return lfar_ig_empty_note();
			}
			$items = '';
			foreach ( $posts as $i => $p ) {
				$items .= lfar_ig_story( $p, $i >= 3 );
			}
			return '<ul class="stories" data-ig="' . esc_url( lfar_ig_profile_url() ) . '">' . "\n" . $items . "</ul>\n";
		}
		if ( 'core/html' === $name && false !== strpos( $html, 'id="tails-btn"' ) && count( $posts ) <= 3 ) {
			return '<a class="btn btn-ghost" href="' . esc_url( lfar_ig_profile_url() ) . '" target="_blank" rel="noopener">See more on Instagram</a>';
		}
		if ( 'core/paragraph' === $name && false !== strpos( $class, ' tails-note ' ) ) {
			return '';
		}
		return $html;
	},
	10,
	2
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( lfar_ig_live() && in_array( lfar_page_key(), array( 'about', 'adopt' ), true ) ) {
			wp_enqueue_script( 'lfar-instagram', get_theme_file_uri( 'assets/js/instagram.js' ), array( 'lfar-page' ), lfar_ver( 'assets/js/instagram.js' ), array( 'in_footer' => true ) );
		}
	},
	20
);

/* -------------------------------------------------------------------------
 * Settings → LFAR Instagram
 * ---------------------------------------------------------------------- */
