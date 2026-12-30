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
function blts_map_page_url( $st = '' ) {
	$page = get_page_by_path( BLTS_MAP_SLUG );
	$url  = $page && 'publish' === $page->post_status ? get_permalink( $page ) : home_url( '/team-registry/' );
	return preg_match( '/^[A-Z]{2}$/', (string) $st ) ? add_query_arg( 'st', $st, $url ) : $url;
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
		foreach ( $sts as $code => $row ) {
			$h .= '<li><a href="' . esc_url( blts_map_page_url( $code ) ) . '">' . esc_html( $row['name'] ) . ' <span class="rrcount">' . esc_html( blts_map_counts_text( $row ) ) . '</span></a></li>';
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
	$full = is_user_logged_in() && function_exists( 'blts_is_team_member' ) && blts_is_team_member( get_current_user_id() );
	$sts  = blts_map_state_list();
	$h    = blts_css() . blts_page_css() . '<div class="blts blts-mappage">';
	// 0.48.1: the heading sits in the dark map card (it was white on the light page), and the map's own
	// Country / State pickers do the choosing, so there is no second picker here.
	$h   .= '<div class="blts-mapbar"><h2>' . esc_html( '' !== $name ? $name : 'United States' ) . '</h2>';
	if ( '' !== $st && isset( $sts[ $st ] ) ) {
		$h .= '<span>' . esc_html( blts_map_counts_text( $sts[ $st ] ) ) . '</span> <a href="' . esc_url( blts_map_page_url() ) . '">Whole country</a>';
	}
	$h .= '</div>';
	$opts = array( 'uids' => function_exists( 'blts_team_member_uids' ) ? blts_team_member_uids() : array(), 'white' => true );
	if ( '' !== $st ) {
		$opts['team'] = array( 'level' => 'state', 'place' => $name, 'slug' => '' );
	}
	// 0.48.2: the legend and the county list sit in the dark card with the map (they were light gray on the light page).
	$h .= '<div class="blts-mapcard">' . blts_map_html( array(), $full, $opts ) . '<p class="blts-mapnote">Counts only; no one is named.</p></div>';
	$h .= '<p class="muted">Every team and its details: <a href="' . esc_url( home_url( '/team-registry/' ) ) . '">Team Registry</a>.</p>';
	return $h . '<style>.blts-mapbar{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:baseline;background:#0f1a30;color:#e8edf7;border:1px solid #33497a;border-radius:10px;padding:8px 14px;margin:0 0 10px}.blts-mapbar h2{margin:0;color:#D4A017!important;font-size:22px}.blts-mapbar a{color:#D4A017!important}.blts-mapcard{background:#0f1a30;color:#e8edf7;border:1px solid #33497a;border-radius:10px;padding:10px 12px 6px}.blts-mapcard,.blts-mapcard p,.blts-mapcard li,.blts-mapcard span,.blts-mapcard small,.blts-mapcard .muted{color:#e8edf7!important;opacity:1!important}.blts-mapcard a{color:#D4A017!important}.blts-mapnote{margin:6px 0 4px;font-size:13px}</style></div>';
} );
