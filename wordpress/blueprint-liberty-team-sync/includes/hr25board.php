<?php
/**
 * 0.84.0 H.R. 25 board and new-cosponsor alerts (James, 2027-01-01; claude/Congress-API-Uses-Brainstorm.md, choice a).
 * Data: Team-America data/congress/hr-25.json, written every morning from the official Congress.gov API.
 * Shows on /registry/hr25/ (open or closed), on each Office Holder page's Letters tab, and in /feed/situation.json.
 * Colorblind-safe: words and shapes, never color alone.
 *
 * @package BlueprintLibertyTeamSync
 */

defined( 'ABSPATH' ) || exit;

function blts_hb_data() {
	$d = function_exists( 'blts_lp_json' ) ? blts_lp_json( 'data/congress/hr-25.json', 'hr25feed' ) : null;
	return is_array( $d ) && ( 'H.R. 25' === ( $d['bill'] ?? '' ) ) ? $d : null;
}

function blts_hb_today() {
	return function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );
}

/** A cosponsor's office page when we have one, else their congress.gov member page. */
function blts_hb_member_url( $bioguide ) {
	if ( function_exists( 'blts_op_offices' ) ) {
		foreach ( blts_op_offices() as $oid => $o ) {
			if ( strtoupper( (string) ( $o['bioguide'] ?? '' ) ) === strtoupper( (string) $bioguide ) ) {
				return blts_op_url( $oid );
			}
		}
	}
	return 'https://www.congress.gov/member/' . rawurlencode( (string) $bioguide );
}

function blts_hb_board() {
	$d = blts_hb_data();
	if ( ! $d ) {
		return '';
	}
	$h = '<div class="fpc"><h2>H.R. 25 in Congress today</h2>';
	if ( empty( $d['latest_action_date'] ) ) {
		$h .= '<p>' . esc_html( (string) ( $d['note'] ?? 'Not filed in this Congress yet.' ) ) . '</p>';
	} else {
		$h .= '<table class="op-t">'
			. '<tr><th>Congress</th><td>' . esc_html( (string) (int) ( $d['congress'] ?? 0 ) ) . 'th</td></tr>'
			. '<tr><th>Sponsor</th><td>' . esc_html( (string) ( $d['sponsor'] ?? '' ) ) . '</td></tr>'
			. '<tr><th>Cosponsors</th><td><b>' . (int) ( $d['cosponsors'] ?? 0 ) . '</b></td></tr>'
			. '<tr><th>Latest action</th><td>' . esc_html( (string) $d['latest_action_date'] . ': ' . (string) ( $d['latest_action'] ?? '' ) ) . '</td></tr>'
			. '</table>';
	}
	$new = blts_hb_new( $d['cosponsor_list'] ?? array(), blts_hb_today(), 14 );
	if ( $new ) {
		$h .= '<h3>&#9733; New cosponsors (last 14 days)</h3><ul>';
		foreach ( $new as $c ) {
			$h .= '<li>&#9733; <a href="' . esc_url( blts_hb_member_url( $c['bioguide'] ?? '' ) ) . '">' . esc_html( (string) ( $c['name'] ?? '' ) ) . '</a> signed on ' . esc_html( (string) ( $c['date'] ?? '' ) ) . '. Thank them.</li>';
		}
		$h .= '</ul>';
	} else {
		$h .= '<p class="fpm">No new cosponsors in the last 14 days.</p>';
	}
	$h .= '<p class="fpm">From the official Congress.gov API, checked every morning' . ( ! empty( $d['checked'] ) ? ' (last change saved ' . esc_html( substr( (string) $d['checked'], 0, 10 ) ) . ')' : '' ) . '. ';
	if ( ! empty( $d['link'] ) ) {
		$h .= '<a href="' . esc_url( (string) $d['link'] ) . '" target="_blank" rel="noopener">Check it on congress.gov</a>.';
	}
	return $h . '</p></div>';
}

/** One office's line: where this member stands on H.R. 25. */
function blts_hb_office_line( $o ) {
	$d = blts_hb_data();
	if ( ! $d || empty( $o['bioguide'] ) || empty( $d['latest_action_date'] ) || ! isset( $d['cosponsor_list'] ) ) { // no list yet: say nothing rather than guess
		return '';
	}
	list( $s, $date ) = blts_hb_stand( $d, $o['bioguide'] );
	$say = array(
		'sponsor'   => '&#10004; <b>Sponsor</b> of H.R. 25 (the FairTax).',
		'cosponsor' => '&#10004; <b>Cosponsor</b> of H.R. 25 (the FairTax) since ' . esc_html( $date ) . '.',
		'withdrawn' => '&#10006; <b>Withdrew</b> as a cosponsor of H.R. 25 on ' . esc_html( $date ) . '.',
		'no'        => '&#9675; <b>Not a cosponsor</b> of H.R. 25 (the FairTax) yet. Ask them to sign on.',
	);
	return isset( $say[ $s ] ) ? '<p class="op-reg">' . $say[ $s ] . ' <a href="' . esc_url( blts_reg_url( 'hr25' ) ) . '">H.R. 25 board</a></p>' : '';
}

add_filter( 'blts_op_letters_top', function ( $h, $o ) {
	return blts_hb_office_line( $o ) . $h;
}, 5, 2 );

/** Short form for /feed/situation.json. */
function blts_hb_feed() {
	$d = blts_hb_data();
	if ( ! $d ) {
		return null;
	}
	$new = array();
	foreach ( blts_hb_new( $d['cosponsor_list'] ?? array(), blts_hb_today(), 14 ) as $c ) {
		$new[] = array( 'name' => (string) ( $c['name'] ?? '' ), 'date' => (string) ( $c['date'] ?? '' ), 'url' => blts_hb_member_url( $c['bioguide'] ?? '' ) );
	}
	return array( 'bill' => 'H.R. 25', 'congress' => (int) ( $d['congress'] ?? 0 ), 'cosponsors' => (int) ( $d['cosponsors'] ?? 0 ), 'latest_action_date' => (string) ( $d['latest_action_date'] ?? '' ), 'latest_action' => (string) ( $d['latest_action'] ?? '' ), 'new_cosponsors' => $new, 'url' => blts_reg_url( 'hr25' ) );
}
