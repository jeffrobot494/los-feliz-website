<?php
/**
 * LFAR Instagram feed.
 *
 * Reads LFAR's own Instagram posts through the Instagram API with Facebook login (Graph API),
 * once an hour, and shows them on four pages:
 *   Home          three columns: next #event (until that event is over), newest #update, newest urgent need
 *   Events        upcoming #event posts and a past-events archive
 *   Home          featured Happy Tail (newest Adopt story)
 *   About         "In the News & Around the Rescue"  (the #feed-grid cards)
 *   Get Involved  "Volunteers in Action"              (the #feed-grid cards)
 *   Adopt         "Happy Endings and Counting"        (the Happy Tails list)
 *
 * Which post goes where: each section has "site tags" (Melody adds one of these on purpose) and
 * "fallback" matches (tags she already uses, plus adoption phrases for Happy Tails). Site-tagged
 * posts come first, newest first; fallback matches fill the remaining slots. All lists are edited
 * at Settings → LFAR Instagram, where posts can also be hidden one by one.
 *
 * The access token is a Facebook Page token (does not expire). It is stored in the lfar_ig_token
 * option, or, on production, can be set in wp-config.php as define( 'LFAR_IG_TOKEN', '...' ).
 * Never commit it to git.
 *
 * The theme's page patterns keep the mockup sample posts; the live posts are swapped in
 * while the blocks render.
 *
 * @package lfar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LFAR_IG_API      = 'https://graph.facebook.com/v26.0/';
const LFAR_IG_DEFAULT  = '17841452720898897'; // LFAR's Instagram business account (linked to Page 102854905728087).
const LFAR_IG_KEEP     = 200;                 // Posts kept in the local store.
const LFAR_IG_PAGES    = 2;                   // API pages of 50 read per update (newest 100 posts).
const LFAR_IG_DL_LIMIT = 25;                  // Images downloaded per update (the rest come next hour).

/* -------------------------------------------------------------------------
 * Settings
 * ---------------------------------------------------------------------- */

/** Default sections. Tags are written without '#', any capitalization. */
function lfar_ig_default_settings() {
	return array(
		'account_id'  => LFAR_IG_DEFAULT,
		// Homepage columns. Written without '#'. The event column is not "the latest post":
		// it keeps the next event until the date in the caption has passed (or, if the caption
		// has no date, until a newer #event post replaces it).
		'event_tags'  => 'event events',
		'update_tags' => 'update news',
		'urgent_tags' => 'urgentneed urgent fosterneeded fostersneeded fosterneededasap volunteersneeded volunteerneeded',
		'urgent_days' => 7,
		'sections'    => array(
			'about'        => array(
				'site'     => 'inthenews allstar mission volunteer',
				'fallback' => '*',
				'phrases'  => 0,
				'max'      => 9,
			),
			'get-involved' => array(
				'site'     => 'allstar volunteersneeded volunteer fosterneeded',
				'fallback' => 'fosterneeded fostersneeded fosterssavelives fosteringsaveslives volunteers volunteering volunteerlife',
				'phrases'  => 0,
				'max'      => 6,
			),
			'adopt'        => array(
				'site'     => 'happytails',
				'fallback' => 'adopted gotadopted fureverhome foreverhome',
				'phrases'  => 1,
				'max'      => 12,
			),
		),
	);
}

/** Section labels for the settings screen. */
function lfar_ig_section_labels() {
	return array(
		'about'        => 'About page: In the News &amp; Around the Rescue',
		'get-involved' => 'Get Involved page: Volunteers in Action',
		'adopt'        => 'Adopt page: Happy Tails',
	);
}

/**
 * One-time merge for installs that saved Settings → LFAR Instagram before the
 * column tags existed. Saved urgent_tags replace the defaults, so #urgentneed
 * would never match until someone re-saved. Missing event/update lists get the
 * new defaults. A later save can still remove a tag; this does not put it back.
 */
function lfar_ig_migrate_saved_tags( $saved, $defaults ) {
	if ( (int) get_option( 'lfar_ig_tag_rev' ) >= 2 ) {
		return $saved;
	}
	if ( is_array( $saved ) && $saved ) {
		foreach ( array( 'event_tags', 'update_tags' ) as $key ) {
			if ( ! isset( $saved[ $key ] ) || '' === trim( (string) $saved[ $key ] ) ) {
				$saved[ $key ] = $defaults[ $key ];
			}
		}
		$urgent = lfar_ig_tag_list( isset( $saved['urgent_tags'] ) ? $saved['urgent_tags'] : '' );
		if ( ! in_array( 'urgentneed', $urgent, true ) ) {
			$saved['urgent_tags'] = trim( ( isset( $saved['urgent_tags'] ) ? $saved['urgent_tags'] : '' ) . ' urgentneed' );
		}
		update_option( 'lfar_ig_settings', $saved, false );
	}
	update_option( 'lfar_ig_tag_rev', 2, false );
	return is_array( $saved ) ? $saved : array();
}

function lfar_ig_settings() {
	$d = lfar_ig_default_settings();
	$s = get_option( 'lfar_ig_settings', array() );
	$s = lfar_ig_migrate_saved_tags( is_array( $s ) ? $s : array(), $d );
	$out = array_merge( $d, array_intersect_key( $s, $d ) );
	foreach ( $d['sections'] as $k => $sec ) {
		$saved                 = isset( $s['sections'][ $k ] ) && is_array( $s['sections'][ $k ] ) ? $s['sections'][ $k ] : array();
		$out['sections'][ $k ] = array_merge( $sec, array_intersect_key( $saved, $sec ) );
	}
	return $out;
}

function lfar_ig_token() {
	if ( defined( 'LFAR_IG_TOKEN' ) && LFAR_IG_TOKEN ) {
		return (string) LFAR_IG_TOKEN;
	}
	return (string) get_option( 'lfar_ig_token', '' );
}

/** Turn "#InTheNews, allstar  Mission" into array( 'inthenews', 'allstar', 'mission' ). '*' means any post. */
function lfar_ig_tag_list( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/u', strtolower( (string) $text ) ) as $t ) {
		$t = ltrim( trim( $t ), '#' );
		if ( '*' === $t || preg_match( '/^[\p{L}\p{N}_]+$/u', $t ) ) {
			$out[ $t ] = true;
		}
	}
	return array_keys( $out );
}

/* -------------------------------------------------------------------------
 * Caption parsing
 * ---------------------------------------------------------------------- */

/**
 * Hashtags in a caption: lowercase => as written. Emoji after a tag (#adoptdontshop❤️) are ignored.
 */
function lfar_ig_hashtags( $caption ) {
	$tags = array();
	if ( preg_match_all( '/#([\p{L}\p{N}_]+)/u', (string) $caption, $m ) ) {
		foreach ( $m[1] as $t ) {
			$k = mb_strtolower( $t );
			if ( ! isset( $tags[ $k ] ) ) {
				$tags[ $k ] = $t;
			}
		}
	}
	return $tags;
}

/** preg_replace that keeps the original text if the pattern fails (instead of returning null). */
function lfar_ig_re( $pattern, $replacement, $text ) {
	$out = preg_replace( $pattern, $replacement, (string) $text );
	return null === $out ? (string) $text : $out;
}

/** Shorten at a word boundary. */
function lfar_ig_shorten( $text, $max ) {
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max );
	$sp  = mb_strrpos( $cut, ' ' );
	if ( false !== $sp && $sp > $max * 0.6 ) {
		$cut = mb_substr( $cut, 0, $sp );
	}
	return rtrim( $cut, " ,;:-–—" ) . '…';
}

/**
 * Card title and excerpt from a caption.
 *
 * Melody's captions are a paragraph, then a "." "." "." separator, a line of @mentions and the hashtags.
 * Everything from the separator on is dropped, as are lines that are only @mentions or #tags.
 * Title = first sentence (a very short opener like "HELP!" takes the next sentence too; a long
 * "Good news: Statler has found his home!" uses the part after the colon). Excerpt = what follows.
 *
 * @return array{title:string,text:string}
 */
function lfar_ig_parse_caption( $caption, $text_max = 160 ) {
	$keep = array();
	foreach ( preg_split( '/\R/u', (string) $caption ) as $line ) {
		$t = trim( $line );
		if ( '' === $t ) {
			continue;
		}
		if ( preg_match( '/^[.\-•·_~*…]+$/u', $t ) ) {
			break; // Separator: the rest is mentions and tags.
		}
		$rest = lfar_ig_re( '/[@#][\p{L}\p{N}_.]++/u', '', $t );
		if ( ! preg_match( '/[\p{L}\p{N}]/u', $rest ) ) {
			continue; // Only @mentions / #tags / emoji.
		}
		$keep[] = $t;
	}
	$text = implode( ' ', $keep );
	// Possessive quantifiers (++ *+) so long runs of tags can't send the pattern into endless backtracking.
	$text = lfar_ig_re( '/(?:\s*+#[\p{L}\p{N}_]++\S*+)++\s*+$/u', '', $text ); // Trailing tag cluster.
	$text = lfar_ig_re( '/\s++([!?.,;:])/u', '$1', $text );                         // "foster @name !" → "@name!"
	$text = trim( lfar_ig_re( '/\s++/u', ' ', $text ) );

	if ( '' === $text ) {
		return array( 'title' => 'From our Instagram', 'text' => '' );
	}

	$sentences = preg_split( '/(?<=[.!?])\s++(?=\S)/u', $text ) ?: array( $text );
	$title     = array_shift( $sentences );
	if ( mb_strlen( $title ) < 25 && $sentences ) {
		$title .= ' ' . array_shift( $sentences );
	}
	if ( mb_strlen( $title ) > 60 && preg_match( '/^[^:]{8,}:\s+(.{15,})$/u', $title, $m ) ) {
		$title = mb_strtoupper( mb_substr( $m[1], 0, 1 ) ) . mb_substr( $m[1], 1 );
	}
	return array(
		'title' => lfar_ig_shorten( $title, 90 ),
		'text'  => lfar_ig_shorten( implode( ' ', $sentences ), $text_max ),
	);
}

/** Does the caption read like an adoption announcement? (Happy Tails fallback.) */
function lfar_ig_is_adoption_story( $caption ) {
	$c = mb_strtolower( (string) $caption );
	if ( preg_match( '/\b(?:has|have|finally)?\s*found\s+(?:his|her|their|a|its)?\s*(?:furever|forever|new|perfect)?\s*(?:home|family)\b/u', $c, $m ) && false === strpos( $m[0], 'foster' ) ) {
		return true;
	}
	if ( preg_match( '/\b(?:got|been|was|were|is|are|officially|just)\s+adopted\b/u', $c ) ) {
		return true;
	}
	return (bool) preg_match( '/\b(?:adoption day|gotcha day|went home with|going home with)\b/u', $c );
}

/* -------------------------------------------------------------------------
 * Which posts go where
 * ---------------------------------------------------------------------- */

/**
 * Posts for one section, in display order.
 *
 * Each item: the stored post plus 'label' (tag shown on the card), 'urgent' (bool), 'parsed' (title/text).
 *
 * @param string $key about | get-involved | adopt.
 */
function lfar_ig_section_posts( $key ) {
	$settings = lfar_ig_settings();
	if ( empty( $settings['sections'][ $key ] ) ) {
		return array();
	}
	$sec      = $settings['sections'][ $key ];
	$site     = lfar_ig_tag_list( $sec['site'] );
	$fallback = lfar_ig_tag_list( $sec['fallback'] );
	$any      = in_array( '*', $fallback, true );
	$urgent   = lfar_ig_tag_list( $settings['urgent_tags'] );
	$cutoff   = time() - max( 1, (int) $settings['urgent_days'] ) * DAY_IN_SECONDS;
	$hidden   = array_flip( (array) get_option( 'lfar_ig_hidden', array() ) );
	$posts    = (array) get_option( 'lfar_ig_posts', array() );

	$primary = array();
	$second  = array();
	foreach ( $posts as $p ) {
		if ( isset( $hidden[ $p['id'] ] ) || empty( $p['image'] ) ) {
			continue; // Hidden by hand, or its image isn't saved yet.
		}
		$tags      = lfar_ig_hashtags( $p['caption'] );
		$is_urgent = (bool) array_intersect( $urgent, array_keys( $tags ) );
		if ( $is_urgent && $p['ts'] < $cutoff ) {
			continue; // Calls for help go stale.
		}
		$p['urgent'] = $is_urgent;
		$p['parsed'] = lfar_ig_parse_caption( $p['caption'] );

		$hit = array_values( array_intersect( $site, array_keys( $tags ) ) );
		if ( $hit ) {
			$p['label'] = '#' . $tags[ $hit[0] ];
			$primary[]  = $p;
			continue;
		}
		$hit = array_values( array_intersect( $fallback, array_keys( $tags ) ) );
		if ( $hit ) {
			$p['label'] = '#' . $tags[ $hit[0] ];
			$second[]   = $p;
		} elseif ( ! empty( $sec['phrases'] ) && lfar_ig_is_adoption_story( $p['caption'] ) ) {
			$p['label'] = '';
			$second[]   = $p;
		} elseif ( $any ) {
			$p['label'] = '';
			$second[]   = $p;
		}
	}
	$by_date = function ( $a, $b ) {
		return $b['ts'] <=> $a['ts'];
	};
	usort( $primary, $by_date );
	usort( $second, $by_date );
	return array_slice( array_merge( $primary, $second ), 0, max( 1, (int) $sec['max'] ) );
}

/**
 * Saved posts that carry any of the given tags (space-separated, no '#').
 * Each item is the stored post plus 'parsed' (title/text).
 *
 * @param string $tag_text
 * @return array<int,array>
 */
function lfar_ig_posts_with_tags( $tag_text ) {
	$want   = lfar_ig_tag_list( $tag_text );
	$hidden = array_flip( (array) get_option( 'lfar_ig_hidden', array() ) );
	$out    = array();
	if ( ! $want ) {
		return $out;
	}
	foreach ( (array) get_option( 'lfar_ig_posts', array() ) as $p ) {
		if ( isset( $hidden[ $p['id'] ] ) || empty( $p['image'] ) ) {
			continue;
		}
		$tags = lfar_ig_hashtags( $p['caption'] );
		if ( ! array_intersect( $want, array_keys( $tags ) ) ) {
			continue;
		}
		$p['parsed'] = lfar_ig_parse_caption( $p['caption'] );
		$out[]       = $p;
	}
	return $out;
}

/** Minutes from midnight for "2 pm" / "11:30 a.m." */
function lfar_ig_clock_minutes( $hour, $min, $ap ) {
	$h = (int) $hour;
	$m = (int) $min;
	if ( 'pm' === $ap && $h < 12 ) {
		$h += 12;
	}
	if ( 'am' === $ap && 12 === $h ) {
		$h = 0;
	}
	if ( $h > 23 || $m > 59 ) {
		return null;
	}
	return $h * 60 + $m;
}

/**
 * Start and end of an event named in a caption.
 *
 * The post time is when it was published, not when the event happens.
 * Examples: "October 3, 2026", "Oct 3–5, 2026", "Saturday, November 14, 2026 · 11 am – 2 pm",
 * "2026-10-03", "10/3/2026". A month and day with no year uses the post's year, or the
 * next year if that date already passed. Returns null when the caption has no date.
 *
 * 'end' is when the event is over (later clock time, or end of the last day).
 * 'start' is the first date and the first clock time. 'has_time' is true when a caption
 * includes a clock time, so the card can show "11:00 am – 2:00 pm" instead of only the end.
 *
 * @param string $caption
 * @param int    $posted_ts
 * @return array{start:int,end:int,has_time:bool}|null
 */
function lfar_ig_event_window( $caption, $posted_ts ) {
	$caption = str_replace( array( "–", "—" ), '-', (string) $caption );
	$months  = array(
		'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
		'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
		'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8,
		'sept' => 9, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
	);
	$found = array();
	if ( preg_match_all( '/\b(january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sept|sep|oct|nov|dec)\.?\s+(\d{1,2})(?:st|nd|rd|th)?(?:\s*-\s*(\d{1,2})(?:st|nd|rd|th)?)?(?:,?\s+(\d{4}))?/iu', $caption, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m ) {
			$day  = (int) $m[2];
			$day2 = ( isset( $m[3] ) && '' !== $m[3] ) ? (int) $m[3] : $day;
			$year = ( isset( $m[4] ) && '' !== $m[4] ) ? (int) $m[4] : 0;
			$mon  = $months[ strtolower( $m[1] ) ];
			$found[] = array( $year, $mon, min( $day, $day2 ) );
			if ( $day2 !== $day ) {
				$found[] = array( $year, $mon, max( $day, $day2 ) );
			}
		}
	}
	if ( preg_match_all( '/\b(\d{4})-(\d{2})-(\d{2})\b/', $caption, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m ) {
			$found[] = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		}
	}
	if ( preg_match_all( '/\b(\d{1,2})\/(\d{1,2})\/(\d{2,4})\b/', $caption, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m ) {
			$year = (int) $m[3];
			if ( $year < 100 ) {
				$year += 2000;
			}
			$found[] = array( $year, (int) $m[1], (int) $m[2] ); // US month/day/year.
		}
	}
	if ( ! $found ) {
		return null;
	}

	$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'America/Los_Angeles' );
	$posted = ( new DateTimeImmutable( '@' . (int) $posted_ts ) )->setTimezone( $tz );
	$dates  = array();
	foreach ( $found as $f ) {
		$year = $f[0];
		if ( ! $year ) {
			$year = (int) $posted->format( 'Y' );
			$try  = DateTimeImmutable::createFromFormat( '!Y-n-j', $year . '-' . $f[1] . '-' . $f[2], $tz );
			if ( $try && $try->getTimestamp() < ( (int) $posted_ts - 2 * DAY_IN_SECONDS ) ) {
				$year++;
			}
		}
		$dt = DateTimeImmutable::createFromFormat( '!Y-n-j', $year . '-' . $f[1] . '-' . $f[2], $tz );
		if ( ! $dt || (int) $dt->format( 'n' ) !== (int) $f[1] || (int) $dt->format( 'j' ) !== (int) $f[2] ) {
			continue;
		}
		$dates[] = $dt;
	}
	if ( ! $dates ) {
		return null;
	}
	usort(
		$dates,
		function ( $a, $b ) {
			return $a->getTimestamp() <=> $b->getTimestamp();
		}
	);
	$start_day = $dates[0];
	$end_day   = $dates[ count( $dates ) - 1 ];

	$minutes = array();
	if ( preg_match_all( '/\b(\d{1,2})(?::(\d{2}))?\s*(a\.?m\.?|p\.?m\.?)\b/iu', $caption, $tm, PREG_SET_ORDER ) ) {
		foreach ( $tm as $t ) {
			$min = lfar_ig_clock_minutes( $t[1], ( isset( $t[2] ) && '' !== $t[2] ) ? $t[2] : 0, 'p' === strtolower( $t[3][0] ) ? 'pm' : 'am' );
			if ( null !== $min ) {
				$minutes[] = $min;
			}
		}
	}
	$has_time = (bool) $minutes;
	if ( count( $minutes ) >= 2 ) {
		$first = $minutes[0];
		$last  = $minutes[ count( $minutes ) - 1 ];
		$start = $start_day->setTime( intdiv( $first, 60 ), $first % 60, 0 );
		$end   = $end_day->setTime( intdiv( $last, 60 ), $last % 60, 0 );
		if ( $end < $start ) {
			$end = $end_day->setTime( 23, 59, 59 );
		}
	} elseif ( 1 === count( $minutes ) ) {
		$only  = $minutes[0];
		$start = $start_day->setTime( intdiv( $only, 60 ), $only % 60, 0 );
		$end   = $end_day->setTime( 23, 59, 59 );
	} else {
		$start = $start_day->setTime( 0, 0, 0 );
		$end   = $end_day->setTime( 23, 59, 59 );
	}
	return array(
		'start'    => $start->getTimestamp(),
		'end'      => $end->getTimestamp(),
		'has_time' => $has_time,
	);
}

/** @deprecated Use lfar_ig_event_window(). */
function lfar_ig_event_end_ts( $caption, $posted_ts ) {
	$window = lfar_ig_event_window( $caption, $posted_ts );
	return $window ? $window['end'] : null;
}

/**
 * #event posts split into upcoming and past.
 *
 * A caption with a date is upcoming until that moment has passed.
 * A caption with no date stays upcoming only while it is the newest event post
 * ("until our next event post"). Older undated posts, and dated posts whose
 * date has passed, are the archive.
 *
 * @param array<int,array>|null $posts
 * @return array{upcoming:array,past:array}
 */
function lfar_ig_events_split( $posts = null ) {
	if ( null === $posts ) {
		$settings = lfar_ig_settings();
		$posts    = lfar_ig_posts_with_tags( $settings['event_tags'] );
	}
	$now      = time();
	$dated_up = array();
	$past     = array();
	$undated  = array();
	$newest   = null;
	foreach ( $posts as $p ) {
		$window             = lfar_ig_event_window( $p['caption'], $p['ts'] );
		$p['event_start']   = $window ? $window['start'] : null;
		$p['event_end']     = $window ? $window['end'] : null;
		$p['event_has_time'] = $window ? $window['has_time'] : false;
		if ( null === $p['event_end'] ) {
			$undated[] = $p;
		} elseif ( $p['event_end'] >= $now ) {
			$dated_up[] = $p;
		} else {
			$past[] = $p;
		}
		if ( ! $newest || $p['ts'] > $newest['ts'] ) {
			$newest = $p;
		}
	}
	usort(
		$dated_up,
		function ( $a, $b ) {
			return $a['event_end'] <=> $b['event_end'];
		}
	);
	usort(
		$past,
		function ( $a, $b ) {
			return $b['event_end'] <=> $a['event_end'];
		}
	);
	usort(
		$undated,
		function ( $a, $b ) {
			return $b['ts'] <=> $a['ts'];
		}
	);
	$upcoming = $dated_up;
	if ( $undated && $newest && null === $newest['event_end'] && $undated[0]['id'] === $newest['id'] ) {
		$upcoming[] = array_shift( $undated );
	}
	foreach ( $undated as $p ) {
		$past[] = $p;
	}
	return array(
		'upcoming' => $upcoming,
		'past'     => array_slice( $past, 0, 24 ),
	);
}

/**
 * The three homepage columns. Each value is one post or null.
 * Event wins over the other columns when a post has more than one of these tags.
 *
 * @return array{event:?array,update:?array,urgent:?array}
 */
function lfar_ig_home_columns() {
	$settings = lfar_ig_settings();
	$events   = lfar_ig_events_split();
	$event    = $events['upcoming'] ? $events['upcoming'][0] : null;
	$skip     = $event ? array( $event['id'] => true ) : array();

	$urgent = null;
	$cutoff = time() - max( 1, (int) $settings['urgent_days'] ) * DAY_IN_SECONDS;
	$cands  = lfar_ig_posts_with_tags( $settings['urgent_tags'] );
	usort(
		$cands,
		function ( $a, $b ) {
			return $b['ts'] <=> $a['ts'];
		}
	);
	foreach ( $cands as $p ) {
		if ( isset( $skip[ $p['id'] ] ) || $p['ts'] < $cutoff ) {
			continue;
		}
		$urgent            = $p;
		$skip[ $p['id'] ]  = true;
		break;
	}

	$update = null;
	$cands  = lfar_ig_posts_with_tags( $settings['update_tags'] );
	usort(
		$cands,
		function ( $a, $b ) {
			return $b['ts'] <=> $a['ts'];
		}
	);
	foreach ( $cands as $p ) {
		if ( isset( $skip[ $p['id'] ] ) ) {
			continue;
		}
		$update = $p;
		break;
	}

	return array(
		'event'  => $event,
		'update' => $update,
		'urgent' => $urgent,
	);
}

/** Live mode: a token is set and at least one update has succeeded. Until then the mockup samples stay. */
function lfar_ig_live() {
	return '' !== lfar_ig_token() && (bool) get_option( 'lfar_ig_posts' );
}

function lfar_ig_profile_url() {
	$u = get_option( 'lfar_ig_username', '' );
	return $u ? 'https://www.instagram.com/' . rawurlencode( $u ) . '/' : 'https://www.instagram.com/';
}

/** Resolve existing cached images while the importing plugin is inactive. */
function lfar_ig_upload_dir() {
	$u = wp_upload_dir( null, false );
	return array(
		'path' => trailingslashit( $u['basedir'] ) . 'lfar-instagram',
		'url' => trailingslashit( $u['baseurl'] ) . 'lfar-instagram',
	);
}

