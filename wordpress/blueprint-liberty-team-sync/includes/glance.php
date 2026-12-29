<?php
/**
 * 0.39.0 (James, 2026-12-29): Liberty at a Glance landing block, shortcode [blts_glance].
 * Put it at the top of the home page (Elementor: Shortcode widget); the essays stay below.
 * - Top: the Nation card (debt clock and the Six Citizen Taxpayer Safety Bars, linking to the full Federal card).
 * - Optional ZIP box. The ZIP is looked up in the browser and never sent or saved. A ZIP can cross county
 *   lines, so the visitor confirms the county.
 * - Mapped Kansas county: every level, the County Registry (members) and the property tax map.
 *   Not mapped: free first (map it with your AI, join to start), then the $4.97 County Map Check (members at large).
 *   Another state: free path now; paid checks open in Kansas first.
 * - Then: start my week, and teams near you (counts only).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'blts_glance', function () {
	$GLOBALS['blts_glance_done'] = true;
	return blts_glance_html();
} );

// 0.39.1: the home page is drawn by an Elementor theme template that has no Post Content widget, so a shortcode
// in the page can't show. Put the block on the front page automatically, right under the icon header.
add_action( 'wp_body_open', function () {
	if ( is_front_page() && empty( $GLOBALS['blts_glance_done'] ) && apply_filters( 'blts_glance_on_home', true ) ) {
		$GLOBALS['blts_glance_done'] = true;
		echo '<div class="blts-glance-auto" style="padding:16px 12px 0">' . blts_glance_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 20 );

function blts_glance_html() {
	$uid    = get_current_user_id();
	$member = $uid && function_exists( 'blts_can_buy' ) && blts_can_buy( $uid );
	$zips   = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/zip-lookup.json' ), true );
	$list   = function_exists( 'blts_ks_counties' ) ? blts_ks_counties() : array();
	$cty    = array();
	foreach ( $list as $fips => $c ) {
		$cty[ substr( $fips, 2 ) ] = array( 'n' => $c['name'], 's' => $c['status'] );
	}
	// Teams near you: counts by place only.
	$teams = array( 'fed' => 0, 'st' => array(), 'cty' => array() );
	foreach ( blts_teams() as $t ) {
		$lvl   = strtolower( (string) ( $t['level'] ?? '' ) );
		$place = (string) ( $t['place'] ?? '' );
		if ( 'federal' === $lvl ) {
			$teams['fed']++;
		} elseif ( 'state' === $lvl ) {
			$teams['st'][ $place ] = ( $teams['st'][ $place ] ?? 0 ) + 1;
		} elseif ( 'county' === $lvl ) {
			$teams['cty'][ $place ] = ( $teams['cty'][ $place ] ?? 0 ) + 1;
		}
	}
	$links = array(
		'join'     => blts_join_url(),
		'fed'      => home_url( '/how-to-train-your-ai/' ),
		'taxmap'   => home_url( '/team-registry/' ),
		'map'      => $uid ? blts_county_map_url( $uid ) : '',
		'registry' => $uid ? blts_user_url( $uid ) . '?blts_county=' : '',
		'week'     => $uid ? blts_user_url( $uid ) . '#blts-plan' : blts_join_url(),
		'about'    => defined( 'BLTS_ABOUT_URL' ) ? BLTS_ABOUT_URL : 'https://leanofficepro.com/about/',
	);
	$debt = function_exists( 'blts_debt_clock_html' ) ? blts_debt_clock_html() : '';

	$h  = '<section id="blts-glance" class="blts-glance" style="max-width:960px;margin:0 auto 24px;color:#fff">';
	$h .= '<div class="blts-finish" style="background:#0f1a30;border:1px solid #D4A017;border-radius:10px;padding:16px">'
		. '<h2 style="color:#D4A017;margin:0 0 6px">Liberty at a Glance: the Nation</h2>'
		. $debt
		. '<p style="margin:10px 0 4px"><b>Six Citizen Taxpayer Safety Bars</b>: Property Security · Spending Power · Safety · Simplicity · Taxpayer Supremacy · Taxpayer Telemetry.</p>'
		. '<p style="margin:0"><a href="' . esc_url( $links['fed'] ) . '">Open the full Federal card &rarr;</a></p></div>';
	$h .= '<div class="blts-finish" style="background:#0f1a30;border-radius:10px;padding:16px;margin-top:12px">'
		. '<label for="blts-zip"><b>Enter your ZIP to see your state and county.</b></label> '
		. '<input id="blts-zip" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="postal-code" placeholder="67212" style="width:7em"> '
		. '<span class="muted" style="font-size:13px">Looked up in your browser only. Never sent or saved.</span>'
		. '<div id="blts-zip-out" aria-live="polite" style="margin-top:10px"></div></div>';
	$h .= '<div class="blts-finish" style="background:#0f1a30;border-radius:10px;padding:16px;margin-top:12px">'
		. '<p style="margin:0 0 6px"><b>Start my week:</b> plan five things you will do this week to defend liberty and increase your spending power. '
		. '<a href="' . esc_url( $links['week'] ) . '">' . ( $uid ? 'Open my week &rarr;' : 'Join to start &rarr;' ) . '</a></p>'
		. '<p id="blts-teams-near" style="margin:0">Teams: <b>' . (int) $teams['fed'] . '</b> national. Enter your ZIP to see teams near you.</p></div>';
	$h .= '</section>';

	$data = array( 'zip' => $zips, 'cty' => $cty, 'teams' => $teams, 'links' => $links, 'member' => (bool) $member, 'in' => (bool) $uid );
	$h   .= '<script>(function(){var G=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';'
		. 'var box=document.getElementById("blts-zip"),out=document.getElementById("blts-zip-out"),tn=document.getElementById("blts-teams-near");'
		. 'function esc(s){var d=document.createElement("div");d.textContent=s;return d.innerHTML;}'
		. 'function a(href,txt,btn){return "<a href=\""+esc(href)+"\""+(btn?" class=\"blts-btn\"":"")+">"+txt+"</a>";}'
		. 'function teams(st,county){var n=G.teams.fed,s=0,c=0;if(st){s=G.teams.st[st]||0;}if(county){c=G.teams.cty[county+" County, "+st]||0;}'
		. 'tn.innerHTML="Teams near you: <b>"+c+"</b> county, <b>"+s+"</b> state, <b>"+n+"</b> national.";}'
		. 'function county(code){var c=G.cty[code];if(!c){return;}var h="";var name=c.n+" County, Kansas";teams("Kansas",c.n);'
		. 'if(c.s==="mapped"){h="<p>&#10003; <b>"+esc(name)+" is mapped.</b> See every level of government, from your school district up to the nation.</p>";'
		. 'h+="<p>"+(G.member?a(G.links.registry+"20"+code+"#blts-registry","Open the "+esc(c.n)+" County Registry",true):a(G.links.join,"Join to open the County Registry",true))+" "+a(G.links.taxmap,"Review your property tax map")+"</p>";}'
		. 'else{h="<p>&#9675; <b>"+esc(name)+" is not mapped yet.</b></p><ol style=\"margin:0 0 0 1.2em\">";'
		. 'h+="<li><b>Map it with your AI (free).</b> "+(G.in?a(G.links.map,"Open the county map for the free prompt"):a(G.links.join,"Join to start"))+"</li>";'
		. 'h+="<li><b>County Map Check, $4.97</b> by Lean Office Pro LLC (members at large). "+(G.member?a(G.links.map,"Pick "+esc(c.n)+" on the map"):a(G.links.join,"Join first"))+" &middot; "+a(G.links.about,"See About Us before buying")+"</li></ol>";}'
		. 'document.getElementById("blts-cty-out").innerHTML=h;}'
		. 'function show(){var z=(box.value||"").replace(/[^0-9]/g,"");if(z.length!==5){out.innerHTML="";return;}'
		. 'var st=G.zip.z3[z.slice(0,3)];if(!st){out.innerHTML="<p>That ZIP was not found.</p>";return;}'
		. 'if(st!=="KS"){teams(null,null);out.innerHTML="<p>Your state: <b>"+esc(st)+"</b>. Counties in "+esc(st)+" are not mapped yet.</p><ol style=\"margin:0 0 0 1.2em\"><li><b>Map your county with your AI (free).</b> "+(G.in?a(G.links.map,"See how on the county map"):a(G.links.join,"Join to start"))+"</li><li><b>Paid County Map Checks open in Kansas first.</b> Join to be told when your state opens. "+a(G.links.about,"See About Us")+"</li></ol>";return;}'
		. 'var guess=G.zip.ks[z]||"",opts="";Object.keys(G.cty).sort(function(x,y){return G.cty[x].n<G.cty[y].n?-1:1;}).forEach(function(k){opts+="<option value=\""+k+"\""+(k===guess?" selected":"")+">"+esc(G.cty[k].n)+"</option>";});'
		. 'out.innerHTML="<p>Your state: <b>Kansas</b>. <label>Your county: <select id=\"blts-cty-pick\">"+(guess?"":"<option value=\"\">Pick your county</option>")+opts+"</select></label> <span class=\"muted\" style=\"font-size:13px\">A ZIP can cross county lines: check it is right.</span></p><div id=\"blts-cty-out\"></div>";'
		. 'var pick=document.getElementById("blts-cty-pick");pick.addEventListener("change",function(){county(pick.value);});if(guess){county(guess);}}'
		. 'box.addEventListener("input",show);})();</script>';
	return $h;
}
