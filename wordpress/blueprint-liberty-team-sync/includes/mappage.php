<?php
/**
 * The Map page and the Map menu by state (0.48.0, James 2026-12-30).
 *
 * - /map/ opens on the national map, first thing on the page, with a state picker. ?st=KS zooms to one state.
 * - The header's Map icon goes to /map/ and its panel lists United States, then every state that has a team
 *   or a placed member (member at large or team member), with counts. Counts only, never names.
 * - The page is made once by the plugin if it doesn't exist (title "Map", slug "map", shortcode [blts_map]).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_MAP_SLUG = 'map';

/** The Map page's address, or the Team Registry page until the Map page exists. */
function blts_map_page_url( $st = '', $county = '' ) {
	$page = get_page_by_path( BLTS_MAP_SLUG );
	$url  = $page && 'publish' === $page->post_status ? get_permalink( $page ) : home_url( '/team-registry/' );
	if ( ! preg_match( '/^[A-Z]{2}$/', (string) $st ) ) {
		return $url;
	}
	$url = add_query_arg( 'st', $st, $url );
	return preg_match( '/^[a-z0-9 .\'-]{1,60}$/', (string) $county ) ? add_query_arg( 'county', rawurlencode( $county ), $url ) : $url; // 0.51.0: county view
}

/** 0.51.0: Map menu counties: ST => county => array( name, teams, members ). Counts only. Cached 10 minutes. */
function blts_map_county_list() {
	$c = get_transient( 'blts_map_counties' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$keys = array();
	foreach ( ( function_exists( 'blts_teams' ) ? blts_teams() : array() ) as $t ) {
		$p = blts_place_parts( $t );
		if ( $p && '' !== $p['county'] ) {
			$keys[] = $p['st'] . '|' . $p['county'];
		}
	}
	$counts = function_exists( 'blts_white_counts' ) ? blts_white_counts() : array();
	foreach ( ( function_exists( 'blts_team_member_uids' ) ? blts_team_member_uids() : array() ) as $uid ) {
		$k = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
		if ( $k ) {
			$counts[ $k ] = ( $counts[ $k ] ?? 0 ) + 1;
		}
	}
	$c = blts_map_counties( $keys, $counts );
	set_transient( 'blts_map_counties', $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/** 0.51.0 (James): the county seat, every city hall and every school district office, from assets/local-seats.json. */
function blts_local_seats( $key ) {
	static $all = null;
	if ( null === $all ) {
		$d   = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/local-seats.json' ), true );
		$all = is_array( $d ) && 'local-seats/1' === ( $d['format'] ?? '' ) ? (array) ( $d['places'] ?? array() ) : array();
	}
	$out   = array();
	$watch = blts_watchers();
	$today = function_exists( 'blts_today' ) ? blts_today() : gmdate( 'Y-m-d' );
	foreach ( (array) ( $all[ $key ] ?? array() ) as $p ) {
		if ( ! is_array( $p ) || ! in_array( $p['kind'] ?? '', array( 'county', 'city', 'school' ), true ) ) {
			continue;
		}
		$n     = (int) ( $watch[ (string) ( $p['watch'] ?? '' ) ] ?? 0 );
		$out[] = array(
			'kind'   => $p['kind'],
			'name'   => (string) $p['name'],
			'body'   => (string) ( $p['body'] ?? '' ),
			'watch'  => (string) ( $p['watch'] ?? '' ),
			'x'      => (float) $p['x'],
			'y'      => (float) $p['y'],
			'dx'     => (float) ( $p['dx'] ?? 0 ),
			'dy'     => (float) ( $p['dy'] ?? 0 ),
			'approx' => ! empty( $p['approx'] ),
			'n'      => $n,
			// Local boards meet all year, like the departments: red until a team watches.
			'state'  => blts_star_state( array( 'start' => '1789-03-04', 'end' => null ), $today, $n, true ),
		);
	}
	return $out;
}

/** 0.51.0: the stars for one county view, at screen size, plus a list in words. */
function blts_local_stars_svg( $key ) {
	$h = '';
	foreach ( blts_local_seats( $key ) as $p ) {
		$w   = 'gold' === $p['state'] ? $p['n'] . ( 1 === $p['n'] ? ' team watching' : ' teams watching' ) : 'Meets all year: no team watching';
		$tip = $p['name'] . ' (' . $p['body'] . '): ' . $w . ( $p['approx'] ? ' · location approximate' : '' );
		$in  = blts_star_shape( $p['state'], $p['n'], 'county' === $p['kind'] );
		if ( 'school' === $p['kind'] ) {
			$in = '<rect x="-17" y="-17" width="34" height="34" rx="5" fill="#0f1a30" fill-opacity="0.85" stroke="#e8edf7" stroke-width="1.6"/>' . $in; // school = star in a square
		}
		$sc  = 'county' === $p['kind'] ? '1' : '0.72';
		$h  .= '<g class="mdot cap local" data-x="' . $p['x'] . '" data-y="' . $p['y'] . '" data-dx="' . $p['dx'] . '" data-dy="' . $p['dy'] . '" transform="translate(' . $p['x'] . ' ' . $p['y'] . ')"><title>' . esc_html( $tip ) . '</title><g transform="scale(' . $sc . ')">' . $in . '</g></g>';
	}
	return $h;
}

function blts_local_list_html( $key ) {
	$rows = blts_local_seats( $key );
	if ( ! $rows ) {
		return '';
	}
	$kinds = array( 'county' => 'County seat', 'city' => 'City halls', 'school' => 'School district offices' );
	$h     = '<details class="blts-local"><summary>Local governments here (' . count( $rows ) . '): county seat, city halls, school district offices</summary>';
	foreach ( $kinds as $k => $title ) {
		$h .= '<h4>' . esc_html( $title ) . '</h4><ul>';
		foreach ( $rows as $p ) {
			if ( $k === $p['kind'] ) {
				$w  = 'gold' === $p['state'] ? $p['n'] . ( 1 === $p['n'] ? ' team watching' : ' teams watching' ) : 'no team watching';
				$h .= '<li><b>' . esc_html( $p['name'] ) . '</b> (' . esc_html( $p['body'] ) . '): ' . esc_html( $w ) . ( $p['approx'] ? ' <small>(location approximate)</small>' : '' ) . '</li>';
			}
		}
		$h .= '</ul>';
	}
	$h .= '<p class="blts-mapnote">Shapes: county seat = star in a ring; city hall = star; school district office = star in a square. A team watches one with a "watches" line in its team file, for example "' . esc_html( $rows[0]['watch'] ) . '". Fix a location by pull request to assets/local-seats.json.</p>';
	return $h . '</details>';
}

/** Make the Map page once, if no page has the slug "map". */
add_action( 'admin_init', function () {
	if ( get_option( 'blts_map_page_made' ) || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	if ( ! get_page_by_path( BLTS_MAP_SLUG ) ) {
		wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Map',
			'post_name'    => BLTS_MAP_SLUG,
			'post_content' => '[blts_map]',
		) );
	}
	update_option( 'blts_map_page_made', 1 );
} );

/** States with a team or a placed member: code => array( name, teams, members ). Cached 10 minutes. */
function blts_map_state_list() {
	$c = get_transient( 'blts_map_states' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$team_states = array();
	foreach ( ( function_exists( 'blts_teams' ) ? blts_teams() : array() ) as $t ) {
		$team_states[] = blts_team_state( $t );
	}
	$counts = function_exists( 'blts_white_counts' ) ? blts_white_counts() : array(); // members at large, by county
	foreach ( ( function_exists( 'blts_team_member_uids' ) ? blts_team_member_uids() : array() ) as $uid ) {
		$k = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
		if ( $k ) {
			$counts[ $k ] = ( $counts[ $k ] ?? 0 ) + 1;
		}
	}
	$c = blts_map_states( $team_states, $counts );
	set_transient( 'blts_map_states', $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/** One line of counts, words and numbers: "2 teams · 3 members". */
function blts_map_counts_text( $row ) {
	$bits = array();
	if ( $row['teams'] ) {
		$bits[] = $row['teams'] . ( 1 === $row['teams'] ? ' team' : ' teams' );
	}
	if ( $row['members'] ) {
		$bits[] = $row['members'] . ( 1 === $row['members'] ? ' member' : ' members' );
	}
	return implode( ' · ', $bits );
}

/** The header's Map panel: United States first, then each state, then the Icon Menu's own Map links. */
function blts_map_panel( $it ) {
	$h  = '<div class="rrpanel rrmap"><a class="rrall" href="' . esc_url( blts_map_page_url() ) . '">United States: national map</a>';
	$sts = blts_map_state_list();
	if ( $sts ) {
		$h .= '<div class="rrsec">States with a team or a member</div><ul>';
		$cts = blts_map_county_list(); // 0.51.0 (James): counties with a team or member, under their state
		foreach ( $sts as $code => $row ) {
			$h .= '<li><a href="' . esc_url( blts_map_page_url( $code ) ) . '">' . esc_html( $row['name'] ) . ' <span class="rrcount">' . esc_html( blts_map_counts_text( $row ) ) . '</span></a>';
			if ( ! empty( $cts[ $code ] ) ) {
				$h .= '<ul style="margin:0 0 4px 14px;padding:0;list-style:none">';
				foreach ( $cts[ $code ] as $ck => $cr ) {
					$h .= '<li><a href="' . esc_url( blts_map_page_url( $code, $ck ) ) . '">' . esc_html( $cr['name'] ) . ' <span class="rrcount">' . esc_html( blts_map_counts_text( $cr ) ) . '</span></a></li>';
				}
				$h .= '</ul>';
			}
			$h .= '</li>';
		}
		$h .= '</ul>';
	}
	if ( $it['kids'] ) {
		$h .= '<div class="rrfoot">';
		foreach ( $it['kids'] as $k ) {
			$h .= '<a href="' . esc_url( $k['url'] ) . '">' . esc_html( $k['title'] ) . '</a>';
		}
		$h .= '</div>';
	}
	return $h . '</div>';
}

/** [blts_map]: the national map first, full width, with a state picker; ?st=KS zooms to that state. */
add_shortcode( 'blts_map', function () {
	$st   = isset( $_GET['st'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['st'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view choice.
	$name = preg_match( '/^[A-Z]{2}$/', $st ) ? blts_state_name( $st ) : '';
	$st   = '' !== $name ? $st : '';
	$cty  = isset( $_GET['county'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['county'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view choice.
	$cty  = '' !== $st && preg_match( '/^[a-z0-9 .\'-]{1,60}$/', $cty ) ? $cty : '';
	$full = is_user_logged_in() && function_exists( 'blts_is_team_member' ) && blts_is_team_member( get_current_user_id() );
	$sts  = blts_map_state_list();
	$h    = blts_css() . blts_page_css() . '<div class="blts blts-mappage">';
	// 0.48.1: the heading sits in the dark map card (it was white on the light page), and the map's own
	// Country / State pickers do the choosing, so there is no second picker here.
	// 0.49.2 (James): "United States - Teams and Robots"; a state view reads "Kansas - Teams and Robots".
	$h   .= '<div class="blts-mapbar"><h2>' . esc_html( ( '' !== $cty ? ucwords( $cty ) . ' County, ' : '' ) . ( '' !== $name ? $name : 'United States' ) . ' – Teams and Robots' ) . '</h2>';
	if ( '' !== $st && isset( $sts[ $st ] ) ) {
		$h .= '<span>' . esc_html( blts_map_counts_text( $sts[ $st ] ) ) . '</span>' . ( '' !== $cty ? ' <a href="' . esc_url( blts_map_page_url( $st ) ) . '">All of ' . esc_html( $name ) . '</a>' : '' ) . ' <a href="' . esc_url( blts_map_page_url() ) . '">Whole country</a>';
	}
	$h .= '</div>';
	$opts = array( 'uids' => function_exists( 'blts_team_member_uids' ) ? blts_team_member_uids() : array(), 'white' => true, 'capitals' => true );
	if ( '' !== $st ) {
		$opts['team'] = '' !== $cty
			? array( 'level' => 'county', 'place' => ucwords( $cty ) . ( 'LA' === $st ? ' Parish, ' : ' County, ' ) . $name, 'slug' => '' ) // 0.51.0: county view
			: array( 'level' => 'state', 'place' => $name, 'slug' => '' );
	}
	// 0.48.2: the legend and the county list sit in the dark card with the map (they were light gray on the light page).
	$h .= '<div class="blts-mapcard">' . blts_map_html( array(), $full, $opts ) . '<p class="blts-mapnote">Counts only; no one is named.</p></div>';
	if ( '' !== $st ) {
		$h .= blts_state_card_html( $st, $name ); // 0.50.1 (James): a state view puts that state above the national capital
	}
	$h .= blts_national_card_html(); // 0.49.2
	$h .= '<p class="muted">Every team and its details: <a href="' . esc_url( home_url( '/team-registry/' ) ) . '">Team Registry</a>.</p>';
	return $h . '<style>.blts-mapbar{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:baseline;background:#0f1a30;color:#e8edf7;border:1px solid #33497a;border-radius:10px;padding:8px 14px;margin:0 0 10px}.blts-mapbar h2{margin:0;color:#D4A017!important;font-size:22px}.blts-mapbar a{color:#D4A017!important}.blts-mapcard{background:#0f1a30;color:#e8edf7;border:1px solid #33497a;border-radius:10px;padding:10px 12px 6px}.blts-mapcard,.blts-mapcard p,.blts-mapcard li,.blts-mapcard span,.blts-mapcard small,.blts-mapcard .muted{color:#e8edf7!important;opacity:1!important}.blts-mapcard a{color:#D4A017!important}.blts-mapnote{margin:6px 0 4px;font-size:13px}.blts-nat{margin-top:12px}.blts-nat h3{color:#D4A017!important;margin:0 0 6px}.blts-nat h4{color:#e8edf7!important;margin:8px 0 4px}.blts-nat ul{list-style:none;margin:0;padding:0;columns:2 300px}.blts-nat li{padding:2px 0;break-inside:avoid}.blts-nat .doti{width:20px;height:20px;vertical-align:-5px}.blts-local summary{cursor:pointer;color:#D4A017;font-weight:700;margin:6px 0}.blts-local h4{color:#e8edf7;margin:8px 0 4px}.blts-local ul{columns:2 260px;margin:0;padding-left:18px}</style></div>';
} );

/* ---------- State capital stars (0.49.0, James 2026-12-30) ---------- */

/** Session dates from Team-Registry data/sessions.json: code => array( body, start, end, source ). Cached 6 hours. */
function blts_sessions() {
	$c = get_transient( 'blts_sessions' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$d   = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/sessions.json' ) );
	$out = array();
	if ( is_array( $d ) && 'sessions/1' === ( $d['format'] ?? '' ) ) {
		foreach ( (array) ( $d['states'] ?? array() ) as $st => $v ) {
			if ( preg_match( '/^[A-Z]{2}$/', (string) $st ) && is_array( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $v['start'] ?? '' ) ) ) {
				$out[ $st ] = array(
					'body'   => substr( (string) ( $v['body'] ?? '' ), 0, 80 ),
					'start'  => (string) $v['start'],
					'end'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $v['end'] ?? '' ) ) ? (string) $v['end'] : null,
					'source' => esc_url_raw( (string) ( $v['source'] ?? '' ) ),
				);
			}
		}
	}
	set_transient( 'blts_sessions', $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

/** Active teams watching each state's legislature: code => count. A team counts while any member did team work in the last 4 weeks. */
function blts_watchers() {
	$today  = function_exists( 'blts_today' ) ? blts_today() : gmdate( 'Y-m-d' );
	$weeks  = function_exists( 'blts_weeks_map' ) ? (array) blts_weeks_map() : array();
	$wk     = array_change_key_case( $weeks, CASE_LOWER );
	$logins = function_exists( 'blts_linked_users' ) ? blts_linked_users() : array();
	$out    = array();
	foreach ( ( function_exists( 'blts_teams' ) ? blts_teams() : array() ) as $t ) {
		// 0.49.2: one team counts once per place it watches (state, the DC star, a chamber or a department).
		$keys = array();
		foreach ( (array) ( $t['watches'] ?? array() ) as $w ) {
			$keys = array_merge( $keys, blts_watch_keys( $w ) );
		}
		$keys = array_unique( $keys );
		if ( ! $keys ) {
			continue;
		}
		$tw = array();
		foreach ( ( function_exists( 'blts_group_team_uids' ) ? blts_group_team_uids( $t['slug'] ) : array() ) as $uid ) {
			$l = strtolower( (string) ( $logins[ $uid ] ?? '' ) );
			if ( '' !== $l && isset( $wk[ $l ] ) ) {
				$tw[] = $wk[ $l ];
			}
		}
		$on = blts_team_is_active( $tw, $today ) ? 1 : 0;
		foreach ( $keys as $k ) {
			$out[ $k ] = ( $out[ $k ] ?? 0 ) + $on;
			if ( $on ) {
				$GLOBALS['blts_watch_names'][ $k ][] = (string) $t['name']; // 0.50.0: team names for the national capital card
			}
		}
	}
	return $out;
}

/** Every capital with its star state: code => array( city, x, y, state, n ). */
function blts_capital_stars() {
	static $caps = null;
	if ( null === $caps ) {
		$d    = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/capitals.json' ), true );
		$caps = is_array( $d ) ? (array) ( $d['capitals'] ?? array() ) + (array) ( $d['national'] ?? array() ) : array(); // 0.49.2: Washington, DC
	}
	$today = function_exists( 'blts_today' ) ? blts_today() : gmdate( 'Y-m-d' );
	$sess  = blts_sessions();
	$watch = blts_watchers();
	$have  = blts_map_state_list();
	$out   = array();
	foreach ( $caps as $st => $c ) {
		$n          = (int) ( $watch[ $st ] ?? 0 );
		$out[ $st ] = array(
			'city'  => (string) $c['city'],
			'x'     => (float) $c['x'],
			'y'     => (float) $c['y'],
			// Congress: "people" means anyone on the site placed in any state, or any national team.
			'state' => blts_star_state( $sess[ $st ] ?? null, $today, $n, 'US' === $st ? ( (bool) $have || (bool) array_filter( blts_teams(), function ( $t ) { return 'federal' === ( $t['level'] ?? '' ); } ) ) : isset( $have[ $st ] ) ),
			'nat'   => 'US' === $st,
			'n'     => $n,
		);
	}
	return $out;
}

/** One star, centered on 0,0, in screen pixels (shape plus mark, never color alone). */
function blts_star_shape( $state, $n = 0, $nat = false ) {
	$pts = array();
	for ( $i = 0; $i < 10; $i++ ) {
		$r     = $i % 2 ? 6.6 : 15; // 0.49.1: bigger, so the number inside can be read
		$a     = -M_PI / 2 + $i * M_PI / 5;
		$pts[] = round( $r * cos( $a ), 2 ) . ',' . round( $r * sin( $a ), 2 );
	}
	$p    = implode( ' ', $pts );
	$ring = $nat ? '<circle r="19" fill="#0f1a30" fill-opacity="0.85" stroke="#D4A017" stroke-width="2"/>' : ''; // 0.49.2: national capital = star in a gold ring
	$mark = function ( $t, $fill ) {
		return '<text y="4.6" text-anchor="middle" font-size="' . ( strlen( $t ) > 1 ? 10 : 13 ) . '" font-weight="800" font-family="sans-serif" fill="' . $fill . '">' . esc_html( $t ) . '</text>';
	};
	switch ( $state ) {
		case 'gold':
			return $ring . '<polygon points="' . $p . '" fill="#D4A017" stroke="#0f1a30" stroke-width="1.2"/>' . $mark( (string) $n, '#0f1a30' );
		case 'red':
			return $ring . '<polygon points="' . $p . '" fill="#C62828" stroke="#FFFFFF" stroke-width="1.2"/>' . $mark( '!', '#FFFFFF' );
		case 'warn':
			return $ring . '<polygon points="' . $p . '" fill="#0f1a30" stroke="#FFFFFF" stroke-width="1.6"/>' . $mark( '!', '#FFFFFF' );
		case 'hollow':
			return $ring . '<polygon points="' . $p . '" fill="none" stroke="#FFFFFF" stroke-width="1.6"/>';
	}
	return $ring . '<polygon points="' . $p . '" fill="none" stroke="#8fa3c8" stroke-width="1" stroke-opacity="0.5"/>'; // subdued
}

function blts_star_words( $s ) {
	$w = array(
		'subdued' => 'No team or member in this state yet',
		'hollow'  => 'Not in session',
		'warn'    => 'Session starts soon: no one watching yet',
		'gold'    => 'Teams watching the legislature',
		'red'     => 'In session: no one watching',
	);
	return $w[ $s ] ?? '';
}

/** The stars layer for the national map. */
function blts_capital_stars_svg() {
	$h = '';
	// 0.49.2: a gold leader line from the DC star to a label in the Atlantic, pointing to the National capital list.
	$h .= '<a href="#blts-national"><line x1="828" y1="268" x2="902" y2="420" stroke="#D4A017" stroke-width="1.4" vector-effect="non-scaling-stroke"/>'
		. '<text x="970" y="434" text-anchor="end" font-size="10" font-weight="700" font-family="sans-serif" fill="#D4A017">Washington, DC</text>'
		. '<text x="970" y="447" text-anchor="end" font-size="8" font-family="sans-serif" fill="#e8edf7">15 departments · Senate · House</text></a>';
	foreach ( blts_capital_stars() as $st => $c ) {
		$where = ! empty( $c['nat'] ) ? 'Washington, DC (Congress)' : $c['city'] . ', ' . blts_state_name( $st );
		$tip   = $where . ': ' . str_replace( 'the legislature', ! empty( $c['nat'] ) ? 'Congress' : 'the legislature', blts_star_words( $c['state'] ) ) . ( 'gold' === $c['state'] ? ' (' . $c['n'] . ( 1 === $c['n'] ? ' team)' : ' teams)' ) : '' );
		$h  .= '<g class="mdot cap" data-x="' . $c['x'] . '" data-y="' . $c['y'] . '" data-dx="0" data-dy="0" transform="translate(' . $c['x'] . ' ' . $c['y'] . ')"><title>' . esc_html( $tip ) . '</title>' . blts_star_shape( $c['state'], $c['n'], ! empty( $c['nat'] ) ) . '</g>';
	}
	return $h;
}

function blts_star_legend() {
	$h = '<p class="dotkey">';
	foreach ( array( array( 'gold', 2 ), array( 'red', 0 ), array( 'warn', 0 ), array( 'hollow', 0 ), array( 'subdued', 0 ) ) as $k ) {
		$h .= '<span><svg class="doti" viewBox="-16 -16 32 32" aria-hidden="true">' . blts_star_shape( $k[0], $k[1] ) . '</svg> ' . esc_html( 'gold' === $k[0] ? 'Teams watching (number of teams)' : blts_star_words( $k[0] ) ) . '</span>';
	}
	$h .= '<span><svg class="doti" viewBox="-21 -21 42 42" aria-hidden="true">' . blts_star_shape( 'hollow', 0, true ) . '</svg> National capital (Congress), same rules</span>';
	return $h . '</p>';
}

/** 0.49.2: each national row's star: departments are always in session; the Senate and House use Congress's dates. */
function blts_national_list() {
	$today = function_exists( 'blts_today' ) ? blts_today() : gmdate( 'Y-m-d' );
	$sess  = blts_sessions();
	$watch = blts_watchers();
	$out   = array();
	foreach ( blts_national_rows() as $k => $label ) {
		$n         = (int) ( $watch[ $k ] ?? 0 );
		$session   = 0 === strpos( $k, 'US-dept-' ) ? array( 'start' => '1789-03-04', 'end' => null ) : ( $sess['US'] ?? null );
		$out[ $k ] = array( 'label' => $label, 'n' => $n, 'state' => blts_star_state( $session, $today, $n, true ) );
	}
	return $out;
}

/** 0.50.1: the state capital card for ?st=XX: the legislature's star, who watches it, session dates, and the state's teams. */
function blts_state_card_html( $st, $name ) {
	$caps = blts_capital_stars();
	if ( ! isset( $caps[ $st ] ) ) {
		return '';
	}
	$c                           = $caps[ $st ];
	$GLOBALS['blts_watch_names'] = array();
	blts_watchers();
	$nm   = array_unique( (array) ( $GLOBALS['blts_watch_names'][ $st ] ?? array() ) );
	$sess = blts_sessions()[ $st ] ?? null;
	$w    = 'gold' === $c['state'] ? $c['n'] . ( 1 === $c['n'] ? ' team watching' : ' teams watching' ) . ( $nm ? ' (' . implode( ', ', $nm ) . ')' : '' ) : blts_star_words( $c['state'] );
	$h    = '<div id="blts-statecap" class="blts-mapcard blts-nat"><h3>' . esc_html( 'State capital: ' . $c['city'] . ', ' . $name ) . '</h3><ul style="columns:1">';
	$h   .= '<li><svg class="doti" viewBox="-16 -16 32 32" aria-hidden="true">' . blts_star_shape( $c['state'], $c['n'] ) . '</svg> <b>' . esc_html( $name . ' Legislature' ) . '</b>: ' . esc_html( $w ) . '</li>';
	if ( $sess ) {
		$when = gmdate( 'F j, Y', strtotime( $sess['start'] ) );
		$h   .= '<li><b>Session:</b> ' . esc_html( 'begins ' . $when . ( $sess['end'] ? ', ends ' . gmdate( 'F j, Y', strtotime( $sess['end'] ) ) : ', no set end date' ) ) . ( $sess['source'] ? ' (<a href="' . esc_url( $sess['source'] ) . '" target="_blank" rel="noopener">official source</a>)' : '' ) . '</li>';
	} else {
		$h .= '<li><b>Session:</b> dates not on file yet. Add them to data/sessions.json by pull request with an official link.</li>';
	}
	$h .= '</ul>';
	$mine = array();
	foreach ( ( function_exists( 'blts_teams' ) ? blts_teams() : array() ) as $t ) {
		$ts = blts_team_state( $t );
		if ( $ts === $st || $ts === $name ) {
			$gid    = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $t['slug'] ) : 0;
			$g      = $gid && function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
			$url    = $g && ! empty( $g->id ) ? ( function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $g ) : bp_get_group_permalink( $g ) ) : 'https://github.com/' . $t['repo'];
			$wl     = array_filter( array_map( 'blts_watch_label', (array) ( $t['watches'] ?? array() ) ) );
			$mine[] = '<li><a href="' . esc_url( $url ) . '">' . esc_html( (string) $t['name'] ) . '</a>' . ( $wl ? ': watches ' . esc_html( implode( ', ', $wl ) ) : '' ) . '</li>';
		}
	}
	$h .= '<h4>' . esc_html( $name ) . ' teams (' . count( $mine ) . ')</h4>' . ( $mine ? '<ul>' . implode( '', $mine ) . '</ul>' : '<p class="blts-mapnote">No team here yet. Start one from Teams.</p>' );
	$h .= '<p class="blts-mapnote">A team watches its legislature with a "watches" line in its team file, for example "' . esc_html( $st ) . '-legislature".</p>';
	return $h . '</div>';
}

/** The "National capital" card under the map: department heads, then Congress by chamber, each with its star in words. */
function blts_national_card_html() {
	$GLOBALS['blts_watch_names'] = array();
	$rows = blts_national_list();
	$h    = '<div id="blts-national" class="blts-mapcard blts-nat"><h3>National capital: Washington, DC</h3>';
	$sec  = function ( $title, $keys ) use ( $rows ) {
		$o = '<h4>' . esc_html( $title ) . '</h4><ul>';
		foreach ( $keys as $k ) {
			$r  = $rows[ $k ];
			$w  = 'gold' === $r['state'] ? $r['n'] . ( 1 === $r['n'] ? ' team watching' : ' teams watching' ) : str_replace( 'the legislature', 'it', blts_star_words( $r['state'] ) );
			$nm = array_unique( (array) ( $GLOBALS['blts_watch_names'][ $k ] ?? array() ) );
			$o .= '<li><svg class="doti" viewBox="-16 -16 32 32" aria-hidden="true">' . blts_star_shape( $r['state'], $r['n'] ) . '</svg> <b>' . esc_html( $r['label'] ) . '</b>: ' . esc_html( $w ) . ( $nm && 'gold' === $r['state'] ? ' (' . esc_html( implode( ', ', $nm ) ) . ')' : '' ) . '</li>';
		}
		return $o . '</ul>';
	};
	$dept = array_values( array_filter( array_keys( $rows ), function ( $k ) { return 0 === strpos( $k, 'US-dept-' ); } ) );
	$h   .= $sec( 'Executive departments (always at work)', $dept );
	$h   .= $sec( 'Congress, by chamber', array( 'US-senate', 'US-house' ) );
	$h   .= '<p class="blts-mapnote">Teams opt in with a "watches" line in their team file, for example "US-dept-war" or "US-house". A department with no active team watching shows red. "Secretary of War" is the Department of Defense\'s secondary title (Executive Order 14347, 2025).</p>';
	return $h . '</div>';
}

