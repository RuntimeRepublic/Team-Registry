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
		return $c;
	}
	$r    = wp_remote_get( blts_raw_url( BLTS_HUB_REPO, 'data/counties.csv' ), array( 'timeout' => 10 ) );
	$list = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? blts_parse_county_status( wp_remote_retrieve_body( $r ) ) : array();
	if ( count( $list ) >= 100 ) {
		update_option( BLTS_HUB_COUNTY_KEY . '_last', $list, false );
	} else {
		$list = (array) get_option( BLTS_HUB_COUNTY_KEY . '_last', array() );
	}
	set_transient( BLTS_HUB_COUNTY_KEY, $list, $list ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	return $list;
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

function blts_county_map_wanted() {
	return 'ks' === sanitize_key( $_GET['blts_map'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification -- display only.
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
		. "Do not include any owner names, addresses or parcel numbers.";
}

function blts_county_map_html( $uid ) {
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
	$h .= '<p>Tap a county. Mapped: <b>' . (int) ( $count['mapped'] ?? 0 ) . '</b> of ' . count( $list ) . '.</p><ul class="blts-legend" style="list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:4px 16px">';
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
		if ( 'open' !== $st ) {
			$h .= '<circle cx="' . (int) $s['x'] . '" cy="' . (int) $s['y'] . '" r="7" fill="#fff" stroke="#0f1a30" stroke-width="0.6" pointer-events="none"/>'
				. '<text x="' . (int) $s['x'] . '" y="' . ( (int) $s['y'] + 4 ) . '" text-anchor="middle" font-size="11" fill="#0f1a30" pointer-events="none">' . $mark[ $st ] . '</text>';
		}
	}
	$h .= '</svg><div id="blts-cty-card" class="blts-finish" style="display:none;margin-top:10px"><h4 id="blts-cty-name"></h4><p id="blts-cty-status"></p>'
		. '<details><summary>Do it yourself (free): copy this prompt into your own AI</summary><textarea id="blts-cty-prompt" readonly rows="9" style="width:100%"></textarea>'
		. '<p class="muted">Post what you find as an issue in the Kansas-Property-Tax hub. A second member verifies it, or Lean Office Pro verifies it for $4.97.</p></details>';
	if ( blts_shop_ready() && blts_can_buy( $uid ) ) {
		$h .= '<form id="blts-cty-buy" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="blts_buy"><input type="hidden" name="item" value="survey"><input type="hidden" name="fips" id="blts-cty-fips" value="">'
			. wp_nonce_field( 'blts_buy_' . $uid, '_wpnonce', true, false )
			. '<p><b>' . esc_html( BLTS_SHOP['survey']['name'] ) . ' (' . esc_html( BLTS_SHOP['survey']['amount'] ) . ', tax included)</b>: ' . esc_html( BLTS_SHOP['survey']['what'] ) . '</p>'
			. '<p><label>Backup counties, if this one can\'t be mapped (up to 3): <input type="text" name="backups" maxlength="120" placeholder="e.g. Graham, Thomas, Rawlins" style="width:100%"></label></p>'
			. '<button class="button button-primary" type="submit" id="blts-cty-btn">Buy ' . esc_html( BLTS_SHOP['survey']['amount'] ) . '</button></form>';
	} else {
		$h .= '<p class="muted">Buying opens once your GitHub name is verified and you are a member at large or on a team.</p>';
	}
	$data = array();
	foreach ( $list as $fips => $c ) {
		$data[ $fips ] = array( 'n' => $c['name'], 's' => $c['status'], 'w' => blts_map_status_words( $c['status'] ) );
	}
	$h .= '<p class="muted">Sold by Lean Office Pro LLC. Research and education only, not legal, tax or financial advice. County level only: no owners, addresses or parcels.</p></div>';
	$h .= '<script>(function(){var D=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ',P=' . wp_json_encode( blts_county_map_prompt(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';'
		. 'var card=document.getElementById("blts-cty-card");'
		. 'document.querySelectorAll("#blts-map .blts-cty").forEach(function(el){el.addEventListener("click",function(){'
		. 'var f=el.getAttribute("data-fips"),c=D[f];if(!c){return;}'
		. 'document.getElementById("blts-cty-name").textContent=c.n+" County, KS";'
		. 'document.getElementById("blts-cty-status").textContent="Status: "+c.w+".";'
		. 'document.getElementById("blts-cty-prompt").value=P.split("{COUNTY}").join(c.n);'
		. 'var form=document.getElementById("blts-cty-buy");if(form){var can=(c.s==="open"||c.s==="review");form.style.display=can?"block":"none";'
		. 'document.getElementById("blts-cty-fips").value=f;document.getElementById("blts-cty-btn").textContent=(c.s==="review"?"Have Lean Office Pro verify it: $4.97":"Map "+c.n+" County: $4.97");}'
		. 'card.style.display="block";card.scrollIntoView({behavior:"smooth",block:"nearest"});});});})();</script>';
	return $h . '</section>';
}
