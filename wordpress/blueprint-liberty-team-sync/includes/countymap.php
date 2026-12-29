<?php
/**
 * 0.37.0 (James, 2026-12-29): Map another county.
 * - The map status of every Kansas county comes from the Kansas-Property-Tax hub (data/counties.csv,
 *   map_status column), so the site stays read-only. Read hourly; the last good copy is kept.
 * - If the member's own county is mapped, the big services box is replaced by a thin box: their orders and
 *   "Sponsor another county".
 * - "Sponsor another county" opens the members' Kansas map (own profile, ?blts_map=ks). Each county shows its
 *   status by pattern and icon, never color alone. Tap a county for the free do-it-yourself AI prompt, or the
 *   $4.97 County Map Check (with up to 3 backup counties).
 * County level only: no parcels, owners or addresses.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_HUB_REPO       = 'RuntimeRepublic/Kansas-Property-Tax';
const BLTS_HUB_COUNTY_KEY = 'blts_ks_counties';

/** fips => array( name, slug, status, checked ). Empty array if the hub was never reachable. */
function blts_ks_counties() {
	$c = get_transient( BLTS_HUB_COUNTY_KEY );
	if ( is_array( $c ) ) {
		return blts_apply_working( $c, blts_working_fips() );
	}
	$r    = wp_remote_get( blts_raw_url( BLTS_HUB_REPO, 'data/counties.csv' ), array( 'timeout' => 10 ) );
	$list = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? blts_parse_county_status( wp_remote_retrieve_body( $r ) ) : array();
	if ( count( $list ) >= 100 ) {
		update_option( BLTS_HUB_COUNTY_KEY . '_last', $list, false );
	} else {
		$list = (array) get_option( BLTS_HUB_COUNTY_KEY . '_last', array() );
	}
	set_transient( BLTS_HUB_COUNTY_KEY, $list, $list ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return blts_apply_working( $list, blts_working_fips() );
}

/** 0.40.1: FIPS of Kansas counties with a paid County Map Check that isn't delivered yet (from the open orders). */
function blts_working_fips() {
	static $out = null;
	if ( null !== $out ) {
		return $out;
	}
	$out  = array();
	$hub  = get_transient( BLTS_HUB_COUNTY_KEY );
	$hub  = is_array( $hub ) ? $hub : (array) get_option( BLTS_HUB_COUNTY_KEY . '_last', array() );
	$open = defined( 'BLTS_ORDERS_OPTION' ) ? (array) get_option( BLTS_ORDERS_OPTION, array() ) : array();
	foreach ( $open as $sid => $pair ) {
		$o = ( (array) get_user_meta( (int) $pair[0], 'blts_orders', true ) )[ $sid ] ?? null;
		if ( is_array( $o ) && 'survey' === ( $o['product'] ?? '' ) && 'KS' === ( $o['state'] ?? '' ) && 'delivered' !== ( $o['status'] ?? '' ) ) {
			$f = blts_county_fips( $hub, (string) $o['county'] );
			if ( $f ) {
				$out[] = $f;
			}
		}
	}
	return $out;
}

function blts_map_status_words( $status ) {
	$w = array( 'mapped' => 'mapped', 'review' => 'waiting for a member to verify it', 'working' => 'being mapped', 'none' => 'checked: it can\'t be mapped yet', 'open' => 'not started' );
	return $w[ $status ] ?? 'not started';
}

/** The member's own county from My Districts, with its map status: array( county, state, fips, status ). */
function blts_member_county( $uid ) {
	list( $county, $state ) = blts_split_county_state( blts_profile_field( BLTS_COUNTY_FIELD, $uid ) );
	$fips   = '';
	$status = '';
	if ( 'KS' === $state ) {
		$list   = blts_ks_counties();
		$fips   = blts_county_fips( $list, $county );
		$status = $fips ? $list[ $fips ]['status'] : '';
	}
	return array( $county, $state, $fips, $status );
}

function blts_my_county_mapped( $uid ) {
	return 'mapped' === blts_member_county( $uid )[3];
}

/** True on the map view or a county registry view (own profile). */
function blts_county_map_wanted() {
	return 'ks' === sanitize_key( $_GET['blts_map'] ?? '' ) || '' !== blts_registry_fips(); // phpcs:ignore WordPress.Security.NonceVerification -- display only.
}

/** 0.38.0: the county asked for in ?blts_county=20173, or ''. */
function blts_registry_fips() {
	$f = preg_replace( '/\D/', '', (string) ( $_GET['blts_county'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- display only.
	return 5 === strlen( $f ) ? $f : '';
}

function blts_registry_url( $uid, $fips ) {
	return add_query_arg( 'blts_county', $fips, blts_user_url( $uid ) ) . '#blts-registry';
}

const BLTS_STANDARD_REPO = 'RuntimeRepublic/County-Map-Standard';

/** 0.41.0: Kansas counties that have a County Map Standard report: fips => file name. Read hourly. */
function blts_ks_reports() {
	$r = get_transient( 'blts_ks_reports' );
	if ( is_array( $r ) ) {
		return $r;
	}
	$r   = array();
	$res = wp_remote_get( 'https://api.github.com/repos/' . BLTS_STANDARD_REPO . '/contents/reports/KS?ref=main', array(
		'timeout' => 10,
		'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ),
	) );
	$ok = ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res );
	foreach ( $ok ? (array) json_decode( wp_remote_retrieve_body( $res ), true ) : array() as $f ) {
		if ( preg_match( '/^KS-(\d{5})-[a-z0-9-]+\.json$/', (string) ( $f['name'] ?? '' ), $m ) ) {
			$r[ $m[1] ] = $f['name'];
		}
	}
	if ( ! $ok ) {
		$r = (array) get_option( 'blts_ks_reports_last', array() );
	} else {
		update_option( 'blts_ks_reports_last', $r, false );
	}
	set_transient( 'blts_ks_reports', $r, $ok ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $r;
}

/** 0.41.0: one county's report (county-map-report/1), or null. Cached an hour. */
function blts_ks_report( $fips ) {
	$name = blts_ks_reports()[ $fips ] ?? '';
	if ( ! $name ) {
		return null;
	}
	$key = 'blts_rep_' . $fips;
	$d   = get_transient( $key );
	if ( false === $d ) {
		$d = blts_gh_json( blts_raw_url( BLTS_STANDARD_REPO, 'reports/KS/' . $name ) );
		$d = ( is_array( $d ) && 'county-map-report/1' === ( $d['format'] ?? '' ) ) ? $d : array();
		set_transient( $key, $d, $d ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $d ? $d : null;
}

/** 0.41.0: the report section of a county registry: level, levies by kind, what's missing, the review thread. */
function blts_report_html( $r ) {
	$lvl   = (int) ( $r['review']['level'] ?? 1 );
	$names = array( 1 => 'Level 1: research, not yet verified', 2 => 'Level 2: verified', 3 => 'Level 3: boundaries mapped', 4 => 'Level 4: machine-ready' );
	$kinds = array( 'city' => 'Cities', 'unsd' => 'School districts', 'township' => 'Townships', 'fire' => 'Fire districts', 'library' => 'Library districts', 'recreation' => 'Recreation commissions', 'cemetery' => 'Cemetery districts', 'drainage' => 'Drainage districts', 'watershed' => 'Watershed districts', 'hospital' => 'Hospital districts', 'improvement' => 'Improvement districts', 'industrial' => 'Industrial districts', 'other' => 'Other' );
	$mills = function ( $m ) {
		return null === $m ? 'no levy' : esc_html( number_format( (float) $m, 3 ) ) . ' mills';
	};
	$h  = '<h4>County map report (' . esc_html( (string) $r['levy_year'] ) . ' levies)</h4>';
	$h .= '<p><b>' . esc_html( $names[ $lvl ] ?? $names[1] ) . '.</b> Researched by ' . esc_html( (string) $r['by'] ) . ', checked ' . esc_html( (string) $r['checked'] ) . '. Verdict: <b>' . ( 'can-be-mapped' === $r['verdict'] ? 'can be mapped' : 'can&#8217;t be mapped yet' ) . '</b>.</p><ul>';
	foreach ( (array) $r['countywide'] as $c ) {
		$h .= '<li>' . esc_html( (string) $c['name'] ) . ': ' . $mills( $c['mills'] ) . ' (everywhere in the county)' . ( ! empty( $c['unverified'] ) ? ' UNVERIFIED' : '' ) . '</li>';
	}
	$h .= '</ul>';
	$by = array();
	foreach ( (array) $r['districts'] as $d ) {
		$by[ (string) ( $d['kind'] ?? 'other' ) ][] = $d;
	}
	foreach ( $kinds as $k => $label ) {
		if ( empty( $by[ $k ] ) ) {
			continue;
		}
		$h .= '<details><summary>' . esc_html( $label ) . ' (' . count( $by[ $k ] ) . ')</summary><ul>';
		foreach ( $by[ $k ] as $d ) {
			$h .= '<li>' . esc_html( (string) $d['name'] ) . ': ' . $mills( $d['mills'] ) . ( ! empty( $d['unverified'] ) ? ' UNVERIFIED' : '' ) . '</li>';
		}
		$h .= '</ul></details>';
	}
	if ( '' !== trim( (string) $r['missing'] ) ) {
		$h .= '<p><b>Still missing:</b> ' . esc_html( (string) $r['missing'] ) . '</p>';
	}
	foreach ( (array) ( $r['review']['notes'] ?? array() ) as $n ) {
		$h .= '<p class="muted">Note: ' . esc_html( (string) $n ) . '</p>';
	}
	$src  = (string) $r['budget_source'];
	$h   .= '<p class="muted">Source: <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">levy sheet</a>';
	$h   .= ! empty( $r['review']['issue'] ) ? ' &middot; <a href="' . esc_url( (string) $r['review']['issue'] ) . '" target="_blank" rel="noopener">review thread</a>' : '';
	$file = blts_ks_reports()[ $r['fips'] ] ?? '';
	$h   .= $file ? ' &middot; <a href="https://github.com/' . BLTS_STANDARD_REPO . '/blob/main/reports/KS/' . rawurlencode( $file ) . '" target="_blank" rel="noopener">report file</a>' : '';
	return $h . '. One mill is $1 of tax per $1,000 of assessed value. County Map Standard (CC0).</p>';
}

/** 0.38.0: a mapped county's registry: its groups (county, state, national) and every local government that taxes there. */
function blts_county_registry_html( $uid, $fips ) {
	$list = blts_ks_counties();
	$c    = $list[ $fips ] ?? null;
	$h    = '<section id="blts-registry" class="blts-finish">';
	$nav  = '<p><a href="' . esc_url( blts_county_map_url( $uid ) ) . '">&larr; Kansas county map</a> &middot; <a href="' . esc_url( blts_user_url( $uid ) ) . '">My profile</a></p>';
	if ( ! $c ) {
		return $h . '<h3>County registry</h3>' . $nav . '<p>That county was not found.</p></section>';
	}
	$h .= '<h3>' . esc_html( $c['name'] ) . ' County, Kansas: registry</h3>' . $nav
		. '<p>Map status: <b>' . esc_html( blts_map_status_words( $c['status'] ) ) . '</b>' . ( $c['checked'] ? ' (checked ' . esc_html( $c['checked'] ) . ')' : '' ) . '.</p>';

	// Groups that cover this county.
	$teams = blts_teams_for_county( blts_teams(), $c['name'], 'Kansas' );
	$lvl   = array( 'county' => 'County', 'state' => 'State', 'federal' => 'National' );
	$h    .= '<h4>Groups</h4><ul>';
	foreach ( $teams as $slug => $t ) {
		$h .= '<li><a href="' . esc_url( home_url( '/groups/' . $slug . '/' ) ) . '">' . esc_html( (string) ( $t['name'] ?? $slug ) ) . '</a> &middot; ' . esc_html( $lvl[ strtolower( (string) ( $t['level'] ?? '' ) ) ] ?? '' ) . '</li>';
	}
	$find = function_exists( 'blts_find_url' ) ? blts_find_url( $uid ) : home_url( '/groups/' );
	$h   .= '</ul>' . ( $teams ? '' : '<p class="muted">No groups yet.</p>' )
		. '<p><a href="' . esc_url( $find ) . '">Find or start a group &rarr;</a></p>';

	// Local governments that tax here (from the county's mapping data).
	$tx = blts_taxing( 'KS-' . $c['slug'] );
	if ( ! $tx ) {
		$rep = blts_ks_report( $fips ); // 0.41.0: no map files yet, but a County Map Standard report.
		return $h . ( $rep ? blts_report_html( $rep ) : '<h4>Local governments</h4><p class="muted">The list of local governments for this county is not in the registry yet.</p>' ) . '</section>';
	}
	$lev = (array) ( $tx['levies']['layers'] ?? array() );
	$yr  = (string) ( $tx['levies']['year'] ?? '' );
	$h  .= '<h4>Local governments that tax here (' . esc_html( $yr ) . ' levies)</h4><ul>';
	foreach ( (array) ( $tx['levies']['countywide'] ?? array() ) as $cw ) {
		$h .= '<li>' . esc_html( (string) $cw['name'] ) . ': ' . esc_html( number_format( (float) $cw['mills'], 3 ) ) . ' mills (everywhere in the county)</li>';
	}
	$h .= '</ul>';
	foreach ( (array) ( $tx['shapes']['layers'] ?? array() ) as $lk => $layer ) {
		$feat = (array) ( $layer['features'] ?? array() );
		if ( ! $feat ) {
			continue;
		}
		usort( $feat, function ( $a, $b ) { return strcmp( (string) $a['name'], (string) $b['name'] ); } );
		$h .= '<details><summary>' . esc_html( (string) ( $layer['label'] ?? $lk ) ) . ' (' . count( $feat ) . ')</summary><ul>';
		foreach ( $feat as $f ) {
			$m  = $lev[ $lk ][ (string) $f['id'] ]['mills'] ?? null;
			$h .= '<li>' . esc_html( (string) $f['name'] ) . ': ' . ( null === $m ? 'levy not listed' : esc_html( number_format( (float) $m, 3 ) ) . ' mills' ) . '</li>';
		}
		$h .= '</ul></details>';
	}
	$src = (string) ( $tx['levies']['source'] ?? '' );
	return $h . '<p class="muted">One mill is $1 of tax per $1,000 of assessed value. ' . ( $src ? 'Source: <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">County Clerk levy sheet</a>. ' : '' )
		. 'Groups for single local governments are next: until then, use Find or start a group. County level only: no owners, addresses or parcels.</p></section>';
}

function blts_county_map_url( $uid ) {
	return add_query_arg( 'blts_map', 'ks', blts_user_url( $uid ) ) . '#blts-map';
}

/** Thin box under the profile when the member's county is already mapped. */
function blts_thin_box_html( $uid ) {
	list( $county ) = blts_member_county( $uid );
	$notes          = function_exists( 'blts_shop_notes_html' ) ? blts_shop_notes_html( $uid ) : '';
	$orders         = ( empty( $_GET['blts_paid'] ) && function_exists( 'blts_orders_list_html' ) ) ? blts_orders_list_html( $uid ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- display only.
	return '<section id="blts-shop" class="blts-finish blts-thin">' . $notes
		. ( '' !== $orders ? '<h3>Your orders</h3>' . $orders : '' )
		. '<p>&#10003; <b>' . esc_html( $county ) . ' County is mapped.</b> <a href="' . esc_url( blts_county_map_url( $uid ) ) . '">Sponsor another county &rarr;</a></p></section>'
		// 0.37.1: move the thin box under the profile card (just above the debt clock and icon bar).
		. '<script>(function(){function go(){setTimeout(function(){var b=document.querySelector(".blts-thin");var r=document.getElementById("blts-ptop")||document.querySelector("#buddypress .bp-wrap");if(b){if(r){r.parentNode.insertBefore(b,r);}}},0);}'
		. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",go);}else{go();}})();</script>';
}

/** The free do-it-yourself prompt. {COUNTY} is filled in by the map. */
function blts_county_map_prompt() {
	return "I am checking whether {COUNTY} County, Kansas can have its property taxes mapped: every taxing district (county, cities, townships, school districts, fire, library, drainage and others), its mill levy, and where its boundaries are. Use official sources only and give a link for every fact.\n"
		. "1. Does the county publish its 2026 budget and mill levies? Also check the Kansas Department of Administration budget files: https://admin.ks.gov/\n"
		. "2. Does the county have a GIS site, map service or API with taxing district boundaries? Give the link and say whether it is open to the public.\n"
		. "3. List the taxing districts you found with their 2026 mill levies, marking anything you could not confirm as UNVERIFIED.\n"
		. "4. Verdict: CAN BE MAPPED (with the sources) or CAN'T BE MAPPED YET (say exactly what is missing).\n"
		. "5. Finally, give everything above as ONE JSON code block in exactly this format (county-map-report/1), so it can be uploaded without retyping. Use numbers for mills, true or false for unverified, and null for a missing link:\n"
		. '{"format":"county-map-report/1","state":"KS","county":"{COUNTY}","fips":"{FIPS}","checked":"YYYY-MM-DD","levy_year":"2026","verdict":"can-be-mapped or cant-be-mapped-yet","budget_source":"https://...","gis":"https://... or null","countywide":[{"name":"{COUNTY} County","mills":0.000,"source":"https://...","unverified":false}],"districts":[{"name":"...","kind":"city, unsd (school district), township, fire, library, recreation, cemetery, drainage, watershed, hospital, improvement, industrial or other","mills":0.000,"source":"https://...","unverified":false}],"missing":"what is missing, if anything","by":"my call sign"}' . "\n"
		. "Do not include any owner names, addresses or parcel numbers.";
}

function blts_county_map_html( $uid ) {
	if ( ! blts_can_buy( $uid ) ) { // 0.38.0: the map and registries are for members at large and up.
		return '<section id="blts-map" class="blts-finish"><h3>Kansas county map</h3><p><a href="' . esc_url( blts_user_url( $uid ) ) . '">&larr; Back to my profile</a></p>'
			. '<p>The county map opens for members at large: verify your GitHub name and finish joining first.</p></section>';
	}
	if ( '' !== blts_registry_fips() ) {
		return blts_county_registry_html( $uid, blts_registry_fips() );
	}
	$list   = blts_ks_counties();
	$shapes = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/ks-counties.json' ), true );
	$back   = blts_user_url( $uid );
	$h      = '<section id="blts-map" class="blts-finish"><h3>Kansas county map: sponsor a county</h3>'
		. ( function_exists( 'blts_shop_notes_html' ) ? blts_shop_notes_html( $uid ) : '' )
		. '<p><a href="' . esc_url( $back ) . '">&larr; Back to my profile</a></p>';
	if ( ! $list || ! is_array( $shapes ) ) {
		return $h . '<p>The county list could not be loaded just now. Please try again in a few minutes.</p></section>';
	}
	$mark = array( 'mapped' => '&#10003;', 'review' => '&#9680;', 'working' => '&#8987;', 'none' => '&#10005;', 'open' => '&#9675;' );
	$fill = array( 'mapped' => '#D4A017', 'review' => 'url(#blts-stripes)', 'working' => 'url(#blts-dots)', 'none' => 'url(#blts-hatch)', 'open' => '#22365e' ); // 0.37.1: same navy as My Map.
	$count = array_count_values( array_column( $list, 'status' ) );
	$h .= '<p>Tap a county. Mapped counties open their registry. Mapped: <b>' . (int) ( $count['mapped'] ?? 0 ) . '</b> of ' . count( $list ) . '.</p><ul class="blts-legend" style="list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:4px 16px">';
	foreach ( array( 'mapped' => 'Mapped (solid)', 'review' => 'Waiting for a member to verify (stripes)', 'working' => 'Being mapped (dots)', 'none' => 'Can\'t be mapped yet (cross-hatch)', 'open' => 'Not started (empty)' ) as $k => $label ) {
		$h .= '<li>' . $mark[ $k ] . ' ' . esc_html( $label ) . '</li>';
	}
	$h .= '</ul><svg viewBox="0 0 ' . (int) $shapes['w'] . ' ' . (int) $shapes['h'] . '" role="img" aria-label="Map of the 105 Kansas counties and their mapping status" style="width:100%;height:auto">'
		. '<defs><pattern id="blts-stripes" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="6" height="6" fill="#22365e"/><rect width="3" height="6" fill="#D4A017"/></pattern>'
		. '<pattern id="blts-dots" width="6" height="6" patternUnits="userSpaceOnUse"><rect width="6" height="6" fill="#22365e"/><circle cx="3" cy="3" r="1.4" fill="#9FB0CC"/></pattern>'
		. '<pattern id="blts-hatch" width="6" height="6" patternUnits="userSpaceOnUse"><rect width="6" height="6" fill="#22365e"/><path d="M0 0L6 6M6 0L0 6" stroke="#9FB0CC" stroke-width="0.8"/></pattern></defs>';
	foreach ( $shapes['c'] as $fips => $s ) {
		$st = $list[ $fips ]['status'] ?? 'open';
		$nm = $list[ $fips ]['name'] ?? $fips;
		$h .= '<path class="blts-cty" data-fips="' . esc_attr( $fips ) . '" d="' . esc_attr( $s['d'] ) . '" fill="' . esc_attr( $fill[ $st ] ) . '" stroke="#6f86b8" stroke-width="0.7" style="cursor:pointer"><title>' . esc_html( $nm . ': ' . blts_map_status_words( $st ) ) . '</title></path>';
		$tx = (int) $s['x'];
		$ty = (int) $s['y'];
		if ( 'open' !== $st ) { // status icon above the code
			$h .= '<circle cx="' . $tx . '" cy="' . ( $ty - 8 ) . '" r="6" fill="#fff" stroke="#0f1a30" stroke-width="0.6" pointer-events="none"/>'
				. '<text x="' . $tx . '" y="' . ( $ty - 5 ) . '" text-anchor="middle" font-size="9" fill="#0f1a30" pointer-events="none">' . $mark[ $st ] . '</text>';
		}
		if ( ! empty( $s['a'] ) ) { // 0.39.2: two-letter county code (Kansas license plate code)
			$h .= '<text x="' . $tx . '" y="' . ( 'open' !== $st ? $ty + 9 : $ty + 3 ) . '" text-anchor="middle" font-size="9" font-weight="700" font-family="sans-serif" fill="' . ( 'mapped' === $st ? '#0f1a30" ' : '#dfe6f3" stroke="#0f1a30" stroke-width="2" paint-order="stroke" ' ) . 'pointer-events="none">' . esc_html( $s['a'] ) . '</text>';
		}
	}
	$h .= '</svg><div id="blts-cty-card" class="blts-finish" style="display:none;margin-top:10px"><h4 id="blts-cty-name"></h4><p id="blts-cty-status"></p>'
		. '<details><summary>Do it yourself (free): copy this prompt into your own AI</summary><textarea id="blts-cty-prompt" readonly rows="12" style="width:100%"></textarea>'
		. '<p>Then post what your AI found, including its JSON block: <a href="https://github.com/RuntimeRepublic/Kansas-Property-Tax/issues/new?template=county-map-report.yml" target="_blank" rel="noopener">open a County map report &rarr;</a></p>'
		. '<p class="muted">A second member checks it against the verifier checklist, or Lean Office Pro checks it for $4.97. Lean Office Pro then builds the map files and the county turns &#10003;. <a href="https://github.com/RuntimeRepublic/Kansas-Property-Tax/blob/main/MAP-STATUS.md" target="_blank" rel="noopener">How a county gets mapped</a></p></details>';
	if ( blts_shop_ready() && blts_can_buy( $uid ) ) {
		$h .= '<form id="blts-cty-buy" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="blts_buy"><input type="hidden" name="item" value="survey"><input type="hidden" name="fips" id="blts-cty-fips" value="">'
			. wp_nonce_field( 'blts_buy_' . $uid, '_wpnonce', true, false )
			. '<p><b>' . esc_html( BLTS_SHOP['survey']['name'] ) . ' (' . esc_html( BLTS_SHOP['survey']['amount'] ) . ', tax included)</b>: ' . esc_html( BLTS_SHOP['survey']['what'] ) . '</p>'
			. '<button class="button button-primary" type="submit" id="blts-cty-btn">Buy ' . esc_html( BLTS_SHOP['survey']['amount'] ) . '</button> ' . blts_about_link() . '</form>';
	} else {
		$h .= '<p class="muted">Buying opens once your GitHub name is verified and you are a member at large or on a team.</p>';
	}
	$data    = array();
	$reports = blts_ks_reports();
	foreach ( $list as $fips => $c ) {
		$data[ $fips ] = array( 'n' => $c['name'], 's' => $c['status'], 'w' => blts_map_status_words( $c['status'] ), 'r' => isset( $reports[ $fips ] ) ? 1 : 0 );
	}
	$h .= '<p class="muted">Sold by Lean Office Pro LLC. Research and education only, not legal, tax or financial advice. County level only: no owners, addresses or parcels.</p></div>';
	$h .= '<script>(function(){var D=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ',P=' . wp_json_encode( blts_county_map_prompt(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ',R=' . wp_json_encode( blts_user_url( $uid ) . '?blts_county=', JSON_HEX_TAG | JSON_HEX_AMP ) . ';'
		. 'var card=document.getElementById("blts-cty-card");'
		. 'document.querySelectorAll("#blts-map .blts-cty").forEach(function(el){el.addEventListener("click",function(){'
		. 'var f=el.getAttribute("data-fips"),c=D[f];if(!c){return;}if(c.s==="mapped"){window.location.href=R+f+"#blts-registry";return;}'
		. 'document.getElementById("blts-cty-name").textContent=c.n+" County, KS";'
		. 'document.getElementById("blts-cty-status").innerHTML="Status: "+c.w+"."+(c.r?" <a href=\\""+R+f+"#blts-registry\\">Open the "+c.n+" County registry and report &rarr;</a>":"");'
		. 'document.getElementById("blts-cty-prompt").value=P.split("{COUNTY}").join(c.n).split("{FIPS}").join(f);'
		. 'var form=document.getElementById("blts-cty-buy");if(form){var can=(c.s==="open"||c.s==="review");form.style.display=can?"block":"none";'
		. 'document.getElementById("blts-cty-fips").value=f;document.getElementById("blts-cty-btn").textContent=(c.s==="review"?"Have Lean Office Pro verify it: $4.97":"Map "+c.n+" County: $4.97");}'
		. 'card.style.display="block";card.scrollIntoView({behavior:"smooth",block:"nearest"});});});})();</script>';
	return $h . '</section>';
}

/** 0.41.1: the Kansas counties block at the top of the Team Registry page: counts and a link to each county registry. */
function blts_registry_counties_html() {
	$list = blts_ks_counties();
	if ( ! $list ) {
		return '';
	}
	$uid     = get_current_user_id();
	$member  = $uid && blts_can_buy( $uid );
	$reports = blts_ks_reports();
	$count   = array_count_values( array_column( $list, 'status' ) );
	$rows    = array();
	foreach ( $list as $fips => $c ) {
		if ( 'mapped' === $c['status'] || 'working' === $c['status'] || isset( $reports[ $fips ] ) ) {
			$what   = 'mapped' === $c['status'] ? '&#10003; mapped' : ( 'working' === $c['status'] ? '&#8987; being mapped' : '&#9680; report, not yet verified' );
			$what  .= ( 'mapped' !== $c['status'] && isset( $reports[ $fips ] ) && 'working' === $c['status'] ) ? ', report posted' : '';
			$name   = esc_html( $c['name'] ) . ' County';
			$rows[] = '<li>' . ( $member ? '<a href="' . esc_url( blts_registry_url( $uid, $fips ) ) . '">' . $name . '</a>' : $name ) . ': ' . $what . '</li>';
		}
	}
	$h  = '<div class="card"><h3>Kansas counties</h3>';
	$h .= '<p>Property taxes mapped: <b>' . (int) ( $count['mapped'] ?? 0 ) . '</b> of ' . count( $list ) . ' &middot; Being mapped: <b>' . (int) ( $count['working'] ?? 0 ) . '</b> &middot; County reports posted: <b>' . count( $reports ) . '</b></p>';
	$h .= $rows ? '<ul>' . implode( '', $rows ) . '</ul>' : '';
	$h .= $member
		? '<p><a href="' . esc_url( blts_county_map_url( $uid ) ) . '">Open the Kansas county map &rarr;</a> Tap a county for its registry, the free do-it-yourself prompt or the County Map Check.</p>'
		: '<p>The county map and county registries are for members at large. <a href="' . esc_url( blts_join_url() ) . '">Join to use them &rarr;</a></p>';
	return $h . '<p class="muted">Each county report follows the open <a href="https://github.com/RuntimeRepublic/County-Map-Standard">County Map Standard</a>.</p></div>';
}

