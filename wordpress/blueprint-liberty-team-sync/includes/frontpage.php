<?php
/**
 * Newspaper front page (0.75.0, James 2026-12-31: "Go - make it so"). Decisions: claude/Front-Page-Cleanup-Brainstorm.md.
 *
 * Off until an admin ticks it in Tools › Front Page; then the home page is drawn here instead of the Elementor template
 * (untick to bring the old page back). Sections, in the About Us style (navy header, gold line, white boxes):
 *   National (the same for everyone, so the page can stay cached): masthead and date, the debt clock and the 2076 goal,
 *   the lead story, today's stories, Want Ads, a small tile map of where members are, The Watch, Series, The Plan.
 *   State and local (filled in a moment later in the browser): for a signed-in member from My Districts; for a visitor
 *   from a ZIP typed once and remembered only in their own browser. Only the state and county code are sent to the
 *   site (in a POST body, never in the address), and nothing is saved.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_FP_OPT = 'blts_front_on';

function blts_fp_on() {
	return (bool) get_option( BLTS_FP_OPT, false );
}

/* ---------- Switch: Tools › Front Page ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Front Page', 'Front Page', 'manage_options', 'blts-front', function () {
		if ( isset( $_POST['blts_fp_save'] ) && check_admin_referer( 'blts_fp' ) ) {
			update_option( BLTS_FP_OPT, ! empty( $_POST['blts_fp_on'] ), false );
			echo '<div class="notice notice-success"><p>Saved. Purge SG Cache so visitors see the change.</p></div>';
		}
		echo '<div class="wrap"><h1>Front Page</h1><form method="post">' . wp_nonce_field( 'blts_fp', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
			. '<p><label><input type="checkbox" name="blts_fp_on" value="1"' . checked( blts_fp_on(), true, false ) . '> Use the newspaper front page (national, state and local sections)</label></p>'
			. '<p class="description">Untick to bring back the Elementor home page. <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank">View the home page</a></p>'
			. '<p><button class="button button-primary" name="blts_fp_save" value="1">Save</button></p></form></div>';
	} );
} );

add_filter( 'blts_glance_on_home', function ( $on ) {
	return blts_fp_on() ? false : $on;
} );

add_action( 'template_redirect', function () {
	if ( ! blts_fp_on() || ! is_front_page() || is_admin() || isset( $_GET['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return;
	}
	get_header();
	echo blts_fp_page(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
}, 20 );

/* ---------- National sections ---------- */

function blts_fp_label( $pid ) {
	foreach ( (array) get_the_category( $pid ) as $c ) {
		if ( 'uncategorized' !== $c->slug ) {
			return $c->name;
		}
	}
	return 'Story';
}

function blts_fp_box( $pid ) {
	return '<a class="fpb" href="' . esc_url( get_permalink( $pid ) ) . '"><span class="fpt">' . esc_html( blts_fp_label( $pid ) ) . '</span><b>' . esc_html( get_the_title( $pid ) ) . '</b>'
		. esc_html( blts_fp_teaser( get_the_excerpt( $pid ), 110 ) ) . '<span class="fpd">' . esc_html( get_the_date( 'M j', $pid ) ) . '</span></a>';
}

function blts_fp_head( $title, $url = '', $more = '' ) {
	return '<h2>' . esc_html( $title ) . ( $url ? ' <a href="' . esc_url( $url ) . '">' . esc_html( $more ) . ' &rsaquo;</a>' : '' ) . '</h2>';
}

function blts_fp_page() {
	$ids = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 9, 'fields' => 'ids', 'ignore_sticky_posts' => true, 'suppress_filters' => false ) );
	$h   = blts_fp_css() . '<div class="fp"><div class="fpw">';

	// Masthead.
	$h .= '<div class="fphd"><div class="fpk">An online newspaper &middot; Published by Lean Office Pro LLC</div><h1>BlueprintLiberty.com</h1>'
		. '<div class="fpsub"><span id="fp-date">' . esc_html( wp_date( 'l, F j, Y' ) ) . '</span><span>Citizens watching their governments, one small step at a time</span></div></div>';

	// Debt clock and goal.
	$h .= '<div class="fpc rrpg" style="background:#fff">' . ( function_exists( 'blts_about_debt_clock' ) ? blts_about_debt_clock() : '' ) . '</div>';

	// Your place (filled in by the browser).
	$h .= '<div class="fpc" id="fp-where"><div class="fpwhere"><span id="fp-showing">National news. Enter your ZIP for your state and local news.</span> '
		. '<span id="fp-zipwrap"><label for="fp-zip" class="fpm">ZIP (stays in your browser):</label> <input id="fp-zip" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" placeholder="67212" autocomplete="postal-code"> '
		. '<button type="button" id="fp-zipgo" class="fpbtn">Show</button></span> <button type="button" id="fp-change" class="fpbtn fpbtn2" hidden>Change</button></div></div>';

	// Lead story.
	if ( $ids ) {
		$lead = array_shift( $ids );
		$img  = get_the_post_thumbnail_url( $lead, 'medium_large' );
		$h   .= '<div class="fpc"><div class="fplead">' . ( $img ? '<a href="' . esc_url( get_permalink( $lead ) ) . '"><img src="' . esc_url( $img ) . '" alt="" loading="lazy"></a>' : '' )
			. '<div><span class="fpt">Lead story &middot; ' . esc_html( blts_fp_label( $lead ) ) . '</span><h3><a href="' . esc_url( get_permalink( $lead ) ) . '">' . esc_html( get_the_title( $lead ) ) . '</a></h3>'
			. '<p>' . esc_html( blts_fp_teaser( get_the_excerpt( $lead ), 260 ) ) . '</p><p class="fpm">' . esc_html( get_the_date( 'F j, Y', $lead ) ) . '</p>'
			. '<a class="fpbtn" href="' . esc_url( get_permalink( $lead ) ) . '">Read the story</a></div></div></div>';
	}

	// Today's stories.
	if ( $ids ) {
		$h .= '<div class="fpc">' . blts_fp_head( 'Today\'s stories', (int) get_option( 'page_for_posts' ) ? (string) get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/category/post-type/essay/' ), 'All stories' ) . '<div class="fpg">';
		foreach ( $ids as $id ) {
			$h .= blts_fp_box( $id );
		}
		$h .= '</div></div>';
	}

	// State and local sections land here, after the national stories (filled in by the browser).
	$h .= '<div id="fp-local"></div>';

	// Want Ads and the small map.
	$wa = '';
	$n  = 0;
	foreach ( function_exists( 'blts_wa_ads' ) ? blts_wa_ads( '' ) : array() as $a ) {
		if ( 'US' === $a['place'] && empty( $a['filled'] ) && $n < 2 ) { // 0.76.0: automatic Want Ads
			$wa .= blts_wa_box( $a );
			$n++;
		}
	}
	$h .= '<div class="fpc">' . blts_fp_head( 'Want Ads', home_url( '/want-ads/' ), 'All want ads' ) . '<div class="fpwa"><div class="fpwastack">' . $wa . '</div>'
		. blts_fp_tile_map() . '</div></div>';

	// The Watch (national).
	$h .= blts_fp_watch( '' );

	// Series.
	$h .= blts_fp_series();

	// The Plan, then the budget rules (0.76.0).
	$h .= blts_fp_plan();
	$h .= blts_fp_nbbf();

	$h .= '<div class="fpfoot"><a href="' . esc_url( home_url( '/about/' ) ) . '">About Us</a> &middot; <a href="' . esc_url( home_url( '/about/publisher/' ) ) . '">Publisher\'s Statement</a> &middot; <a href="' . esc_url( home_url( '/sponsors/' ) ) . '">Become a sponsor</a><br>Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div>';
	return $h . '</div></div>' . blts_fp_js();
}

/** Small tile map: members placed by state (counts only), the visitor's state outlined in gold by the browser. */
function blts_fp_tile_map() {
	$counts = array();
	foreach ( function_exists( 'blts_map_state_list' ) ? blts_map_state_list() : array() as $st => $row ) {
		$counts[ $st ] = (int) ( $row['members'] ?? 0 );
	}
	$t = '';
	foreach ( blts_fp_tiles() as $st => $rc ) {
		$n  = $counts[ $st ] ?? 0;
		$t .= '<span data-st="' . esc_attr( $st ) . '" class="l' . blts_fp_level( $n ) . '" style="grid-row:' . ( $rc[0] + 1 ) . ';grid-column:' . ( $rc[1] + 1 ) . '" title="' . esc_attr( blts_state_name( $st ) . ': ' . $n . ' ' . ( 1 === $n ? 'member' : 'members' ) ) . '">' . esc_html( $st ) . '</span>';
	}
	return '<a class="fpb" href="' . esc_url( home_url( '/map/' ) ) . '" aria-label="Map of where members are, by state"><b>Where our members are</b><div class="fptiles">' . $t . '</div>'
		. '<div class="fpkey"><span><i class="k0"></i>none yet</span><span><i class="k1"></i>1–24</span><span><i class="k2"></i>25–99</span><span><i class="k3"></i>100+</span><span><i class="kyou"></i>your state</span></div><span class="fpd">Counts only · tap for the full map</span></a>';
}

/** Session groups and office coverage; $st = '' for national, or a state code. */
function blts_fp_watch( $st ) {
	$boxes = '';
	$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );
	foreach ( function_exists( 'blts_ss_all' ) ? blts_ss_all() : array() as $id => $s ) {
		$place = strtoupper( (string) ( $s['place'] ?? '' ) );
		if ( ( '' === $st ? 'US' : $st ) !== $place || 'history' === blts_ss_status( $s, $today ) ) {
			continue;
		}
		$next = '';
		foreach ( $s['calendar'] as $e ) {
			if ( (string) ( $e['date'] ?? '' ) >= $today ) {
				$next = $e['date'] . ': ' . blts_fp_teaser( $e['what'] ?? '', 80 );
				break;
			}
		}
		$boxes .= '<a class="fpb" href="' . esc_url( blts_ss_url( $id ) ) . '"><span class="fpt">' . ( 'executive' === $s['kind'] ? 'Term' : 'Session' ) . '</span><b>' . esc_html( $s['name'] ) . '</b>' . esc_html( $next ) . '<span class="fpd">' . esc_html( blts_ss_words( blts_ss_status( $s, $today ) ) ) . '</span></a>';
	}
	if ( '' !== $st && function_exists( 'blts_op_offices' ) && function_exists( 'blts_op_cover_data' ) ) { // offices show under the visitor's own state
		$d = blts_op_cover_data();
		foreach ( blts_op_offices() as $oid => $o ) {
			if ( '' !== $st && strtoupper( (string) ( $o['state'] ?? '' ) ) !== $st ) {
				continue;
			}
			$cv     = blts_op_coverage( $d['duties'], $d['reports'], $oid, $today );
			$boxes .= '<a class="fpb" href="' . esc_url( blts_op_url( $oid ) ) . '"><span class="fpt">Office</span><b>' . esc_html( blts_op_label( $o ) ) . '</b>' . ( $cv['covered'] ? '&#10004; ' : '&#9675; ' ) . esc_html( $cv['words'] )
				. '<span class="fpd">' . esc_html( ! empty( $o['researched_by'] ) ? 'Researched by ' . $o['researched_by'] : 'Not researched yet' ) . '</span></a>';
		}
	}
	if ( '' === $boxes ) {
		return '';
	}
	return '<div class="fpc">' . blts_fp_head( '' === $st ? 'The Watch' : 'The Watch in ' . blts_state_name( $st ), home_url( '/office/' ), 'Office Holder pages' ) . '<div class="fpg">' . $boxes . '</div></div>';
}

/** Essay series that exist as categories or tags (filter blts_fp_series to change the list). */
function blts_fp_series() {
	$boxes = '';
	foreach ( (array) apply_filters( 'blts_fp_series', array( 'agentic-puritan-revival', 'the-one-hour-rule', 'one-hour-rule', 'reading-the-draft', 'calling-bravo-sierra' ) ) as $slug ) {
		foreach ( array( 'category', 'post_tag' ) as $tax ) {
			$t = get_term_by( 'slug', $slug, $tax );
			if ( $t && ! is_wp_error( $t ) && $t->count > 0 ) {
				$boxes .= '<a class="fpb" href="' . esc_url( get_term_link( $t ) ) . '"><span class="fpt">' . esc_html( $t->count . ( 1 === (int) $t->count ? ' essay' : ' essays' ) ) . '</span><b>' . esc_html( $t->name ) . '</b>' . esc_html( blts_fp_teaser( $t->description, 90 ) ) . '</a>';
				break;
			}
		}
	}
	return '' === $boxes ? '' : '<div class="fpc">' . blts_fp_head( 'Series', home_url( '/category/post-type/essay/' ), 'All essays' ) . '<div class="fpg">' . $boxes . '</div></div>';
}

/** The 17 NBBF control boxes, each opening its own page (0.76.0). */
function blts_fp_nbbf() {
	$all = function_exists( 'blts_nb_list' ) ? blts_nb_list() : array();
	if ( ! $all ) {
		return '';
	}
	return '<div class="fpc">' . blts_fp_head( 'The Budget Rules: Node-Based Budget Framework (NBBF)', blts_nb_url(), 'Read the controls' )
		. '<p class="fpm" style="margin:0 0 10px">How every dollar of government spending is scoped, reviewed, renewed or ended. ' . esc_html( count( $all ) ) . ' control documents; each box opens its own page.</p>'
		. blts_nb_boxes( $all ) . '</div>';
}

function blts_fp_plan() {
	$base = home_url( '/category/structural-governance-framework/frameworks/the-gold-contract-for-american-liberty/' );
	$pts  = array(
		'point-01-end-the-tax-trap'                        => 'End the Tax Trap',
		'point-02-fairtax-state-revenue-sharing'           => 'FairTax + State Revenue Sharing',
		'point-03-restore-the-dollar-to-the-gold-standard' => 'Restore the Dollar to Gold',
		'point-04-social-security-gold-lockbox'            => 'Social Security Gold Lockbox',
		'point-05-hamilton-power-of-72-sinking-fund'       => 'Power of 72 Sinking Liberty Fund',
		'point-06-end-work-visas-that-undercut-u-s-workers' => 'End Work Visas That Undercut Workers',
		'point-07-no-cbdc-blockchain-transparency'         => 'No CBDC + Blockchain Transparency',
		'point-08-national-jury-reform-amendment'          => 'National Jury Reform',
		'point-09-ending-the-national-debt-wealth-plan'    => 'End the National Debt',
		'point-10-the-american-health-freedom-plan'        => 'American Health Freedom',
	);
	$h = '';
	$i = 0;
	foreach ( $pts as $slug => $name ) {
		$h .= '<a href="' . esc_url( $base . $slug . '/' ) . '"><i>' . ( ++$i ) . '</i>' . esc_html( $name ) . '</a>';
	}
	return '<div class="fpc">' . blts_fp_head( 'The Plan: American Gold Contract for Liberty', $base, 'Read the plan' ) . '<div class="fpten">' . $h . '</div></div>';
}

/* ---------- State and local sections (REST, POST only, cached 10 minutes per place) ---------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'blts/v1', '/front', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$st   = (string) $req->get_param( 'st' );
			$fips = (string) $req->get_param( 'fips' );
			$uid  = get_current_user_id();
			if ( '' === $st && $uid && function_exists( 'blts_member_county' ) ) {
				$mc   = blts_member_county( $uid ); // array( county, state, fips, status )
				$st   = (string) $mc[1];
				$fips = (string) $mc[2];
			}
			$p = blts_fp_place( $st, $fips );
			if ( ! $p ) {
				return array( 'ok' => false, 'html' => '' );
			}
			$key = 'blts_watch_fp_' . $p[0] . $p[1];
			$c   = get_transient( $key );
			if ( ! is_array( $c ) ) {
				$c = array( 'ok' => true, 'st' => $p[0], 'name' => blts_state_name( $p[0] ), 'county' => blts_fp_county_name( $p[1] ), 'html' => blts_fp_local( $p[0], $p[1] ) );
				set_transient( $key, $c, 10 * MINUTE_IN_SECONDS );
			}
			return $c;
		},
	) );
} );

function blts_fp_county_name( $fips ) {
	if ( '' === $fips || '20' !== substr( $fips, 0, 2 ) || ! function_exists( 'blts_ks_counties' ) ) {
		return '';
	}
	$l = blts_ks_counties();
	return isset( $l[ $fips ] ) ? (string) $l[ $fips ]['name'] : '';
}

function blts_fp_tag_posts( $slug, $n = 4 ) {
	$t = get_term_by( 'slug', $slug, 'post_tag' );
	if ( ! $t || is_wp_error( $t ) ) {
		return array();
	}
	return get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => $n, 'fields' => 'ids', 'tag_id' => (int) $t->term_id ) );
}

function blts_fp_local( $st, $fips ) {
	$name = blts_state_name( $st );
	$h    = '';

	// State.
	$boxes = '';
	$n = 0;
	foreach ( function_exists( 'blts_wa_ads' ) ? blts_wa_ads( $st ) : array() as $a ) { // 0.76.0: this state's automatic Want Ads
		if ( $st === $a['place'] && empty( $a['filled'] ) && $n < 3 ) {
			$boxes .= blts_wa_box( $a );
			$n++;
		}
	}
	foreach ( function_exists( 'blts_teams' ) ? blts_teams() : array() as $t ) {
		if ( 'state' === ( $t['level'] ?? '' ) && 0 === strcasecmp( trim( (string) ( $t['place'] ?? '' ) ), $name ) ) {
			$url    = function_exists( 'blts_wk_url' ) && ! empty( $t['repo'] ) ? blts_wk_url( array( 'read', basename( (string) $t['repo'] ), '' ) ) : home_url( '/groups/' );
			$boxes .= '<a class="fpb" href="' . esc_url( $url ) . '"><span class="fpt">' . ( function_exists( 'blts_is_legislative' ) && blts_is_legislative( $t ) ? 'Bill Watch' : 'Team' ) . '</span><b>' . esc_html( (string) $t['name'] ) . '</b>' . esc_html( blts_fp_teaser( (string) ( $t['goal'] ?? $t['description'] ?? '' ), 90 ) ) . '</a>';
		}
	}
	foreach ( blts_fp_tag_posts( sanitize_title( $name ) ) as $pid ) {
		$boxes .= blts_fp_box( $pid );
	}
	if ( '' !== $boxes ) {
		$h .= '<div class="fpc">' . blts_fp_head( $name ) . '<div class="fpg">' . $boxes . '</div></div>';
	}
	$h .= blts_fp_watch( $st );

	// Local (Kansas counties for now).
	$county = blts_fp_county_name( $fips );
	if ( '' !== $county ) {
		$lb     = '';
		$status = function_exists( 'blts_ks_counties' ) ? (string) ( blts_ks_counties()[ $fips ]['status'] ?? '' ) : '';
		$lb    .= '<a class="fpb" href="' . esc_url( function_exists( 'blts_map_page_url' ) ? blts_map_page_url( 'KS', $county ) : home_url( '/map/' ) ) . '"><span class="fpt">Property tax map</span><b>' . esc_html( $county . ' County' ) . '</b>'
			. esc_html( 'Map: ' . ( function_exists( 'blts_map_status_words' ) ? blts_map_status_words( $status ) : $status ) ) . '<span class="fpd">Tap for the county map</span></a>';
		foreach ( function_exists( 'blts_teams' ) ? blts_teams() : array() as $t ) {
			if ( 'county' === ( $t['level'] ?? '' ) && false !== stripos( (string) ( $t['place'] ?? '' ), $county ) && false !== stripos( (string) ( $t['place'] ?? '' ), $name ) ) {
				$url = function_exists( 'blts_wk_url' ) && ! empty( $t['repo'] ) ? blts_wk_url( array( 'read', basename( (string) $t['repo'] ), '' ) ) : home_url( '/groups/' );
				$lb .= '<a class="fpb" href="' . esc_url( $url ) . '"><span class="fpt">Team</span><b>' . esc_html( (string) $t['name'] ) . '</b>' . esc_html( blts_fp_teaser( (string) ( $t['goal'] ?? '' ), 90 ) ) . '</a>';
			}
		}
		foreach ( blts_fp_tag_posts( sanitize_title( $county . ' County' ) ) as $pid ) {
			$lb .= blts_fp_box( $pid );
		}
		$h .= '<div class="fpc">' . blts_fp_head( $county . ' County' ) . '<div class="fpg">' . $lb . '</div></div>';
	}
	if ( '' === $h ) {
		$h = '<div class="fpc"><p>Nothing for ' . esc_html( $name ) . ' yet. <a href="' . esc_url( home_url( '/first-job/' ) ) . '">Start by watching your own offices</a>, or start a team for your state.</p></div>';
	}
	return $h;
}

/* ---------- Look and behaviour ---------- */

function blts_fp_css() {
	return '<style>.fp{--n:#1B2A4A;--g:#D4A017;--l:#dcdfe5;--lb:#DCE7F5;background:#f5f6f8;color:#111;font:16px/1.5 Arial,Helvetica,sans-serif}.fp *{box-sizing:border-box}.fpw{max-width:1040px;margin:0 auto;padding:14px}'
		. '.fphd{background:var(--n);color:#fff;border-bottom:4px solid var(--g);padding:20px;border-radius:6px 6px 0 0}.fpk{color:var(--g);font:700 12px Arial;letter-spacing:.12em;text-transform:uppercase}'
		. '.fphd h1{color:#fff;margin:4px 0;font:700 clamp(28px,5vw,44px) Georgia,"Times New Roman",serif}.fpsub{color:#dfe5ef;font-size:14px;display:flex;gap:10px;flex-wrap:wrap;justify-content:space-between}'
		. '.fpc{background:#fff;border:1px solid var(--l);border-top:0;padding:16px 20px}.fp h2{font:700 22px Georgia,serif;color:var(--n);margin:0 0 10px;display:flex;justify-content:space-between;align-items:baseline;gap:10px}.fp h2 a{font:600 13px Arial;white-space:nowrap;color:var(--n)}'
		. '.fpm{color:#555;font-size:14px}.fpwhere{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.fpwhere input{width:6.5em;padding:6px;border:1px solid #b9c0cc;border-radius:3px;font:15px Arial}'
		. '.fpbtn{display:inline-block;background:var(--n);color:#fff!important;text-decoration:none;border-radius:4px;padding:7px 13px;font:700 14px Arial;border:0;cursor:pointer}.fpbtn2{background:var(--lb);color:var(--n)!important;border:1px solid var(--n)}'
		. '.fplead{display:grid;grid-template-columns:1.1fr 1fr;gap:18px;align-items:center}.fplead img{width:100%;border-radius:6px;display:block}.fplead h3{font:700 28px Georgia,serif;margin:4px 0 8px}.fplead h3 a{color:var(--n);text-decoration:none}'
		. '.fpt{display:inline-block;font:700 11px Arial;letter-spacing:.08em;text-transform:uppercase;color:var(--n);background:var(--lb);border:1px solid var(--n);border-radius:10px;padding:1px 8px}'
		. '.fpg{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px}.fpb{border:1px solid var(--l);border-radius:6px;padding:12px;text-decoration:none!important;color:#111!important;display:block;background:#fff}'
		. 'a.fpb:hover,a.fpb:focus{border-color:var(--n);box-shadow:0 0 0 2px var(--lb)}.fpb b{display:block;color:var(--n);font:700 16px Georgia,serif;margin:6px 0 4px}.fpd{display:block;font-size:12px;color:#555;margin-top:6px}'
		. '.fpwant{background:#faf7ee;border:2px solid var(--g)}.fpwastack{display:grid;gap:10px;align-content:start}.fpnb i{width:auto!important;min-width:30px;padding:0 6px;border-radius:13px!important}.fpnb a.on{border-color:var(--g);box-shadow:0 0 0 2px var(--g);font-weight:700}.fpwant b{font-family:Arial;letter-spacing:.03em}.fpwa{display:grid;grid-template-columns:1fr 1.2fr;gap:10px}'
		. '.fptiles{display:grid;grid-template-columns:repeat(12,1fr);gap:3px;margin:8px 0}.fptiles span{aspect-ratio:1;display:flex;align-items:center;justify-content:center;font:700 10px Arial;border-radius:3px;color:var(--n);background:#eef1f6;border:1px solid var(--l)}'
		. '.fptiles .l1{background:#c9d6ec}.fptiles .l2{background:#7f98c4;color:#fff}.fptiles .l3{background:var(--n);color:#fff}.fptiles .you{outline:3px solid var(--g);outline-offset:1px}'
		. '.fpkey{display:flex;gap:10px;flex-wrap:wrap;font-size:12px;color:#555}.fpkey i{display:inline-block;width:12px;height:12px;border-radius:2px;vertical-align:-2px;margin-right:3px;border:1px solid var(--l)}.fpkey .k0{background:#eef1f6}.fpkey .k1{background:#c9d6ec}.fpkey .k2{background:#7f98c4}.fpkey .k3{background:var(--n)}.fpkey .kyou{background:#fff;outline:2px solid var(--g)}'
		. '.fpten{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px}.fpten a{display:flex;gap:8px;align-items:center;border:1px solid var(--l);border-radius:6px;padding:8px 10px;text-decoration:none;color:#111;font-size:14px}.fpten i{font-style:normal;flex:none;width:26px;height:26px;border-radius:50%;background:var(--n);color:#fff;font:700 13px/26px Arial;text-align:center}'
		. '.fpfoot{font-size:13px;color:#555;text-align:center;padding:16px;background:#fff;border:1px solid var(--l);border-top:0;border-radius:0 0 6px 6px}.fpfoot a{color:var(--n)}'
		. '@media (max-width:720px){.fplead,.fpwa{grid-template-columns:1fr}}</style>';
}

/** The browser part: ZIP to state and Kansas county (never sent), then POST the state and county code. No ampersands or closing script tags. */
function blts_fp_js() {
	$zips = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/zip-lookup.json' ), true );
	$cfg  = array(
		'api'   => esc_url_raw( rest_url( 'blts/v1/front' ) ),
		'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'in'    => is_user_logged_in(),
		'z3'    => $zips['z3'] ?? array(),
		'ks'    => $zips['ks'] ?? array(),
	);
	return '<script>(function(){var C=' . wp_json_encode( $cfg ) . ';'
		. 'var $=function(i){return document.getElementById(i)},d=$("fp-date");'
		. 'try{d.textContent=new Date().toLocaleDateString("en-US",{weekday:"long",year:"numeric",month:"long",day:"numeric"})}catch(e){}'
		. 'function mark(st){[].forEach.call(document.querySelectorAll(".fptiles span"),function(s){s.classList.toggle("you",s.getAttribute("data-st")===st)})}'
		. 'function load(body,label){var h={"Content-Type":"application/json"};if(C.nonce)h["X-WP-Nonce"]=C.nonce;'
		. 'fetch(C.api,{method:"POST",headers:h,credentials:"same-origin",body:JSON.stringify(body)}).then(function(r){return r.json()}).then(function(j){if(!j||!j.ok)return;'
		. '$("fp-local").innerHTML=j.html;mark(j.st);$("fp-showing").textContent="Showing "+(j.county?j.county+" County, ":"")+j.name+(label||"");$("fp-zipwrap").hidden=true;$("fp-change").hidden=false}).catch(function(){})}'
		. 'function fromZip(z){var st=C.z3[z.slice(0,3)];if(!st)return null;var c=st==="KS"?C.ks[z]:"";return {st:st,fips:c?"20"+c:""}}'
		. 'function go(){var z=($("fp-zip").value||"").replace(/\\D/g,"");if(z.length!==5)return;var p=fromZip(z);if(!p){$("fp-showing").textContent="That ZIP was not found.";return}try{localStorage.setItem("blts_fp_zip",z)}catch(e){}load(p," (from your ZIP)")}'
		. '$("fp-zipgo").addEventListener("click",go);$("fp-zip").addEventListener("keydown",function(e){if(e.key==="Enter")go()});'
		. '$("fp-change").addEventListener("click",function(){$("fp-zipwrap").hidden=false;$("fp-change").hidden=true;$("fp-zip").focus()});'
		. 'var saved="";try{saved=localStorage.getItem("blts_fp_zip")||""}catch(e){}'
		. 'if(C.in){load({}," (from My Districts)")}else if(saved){var p=fromZip(saved);if(p){$("fp-zip").value=saved;load(p," (from your ZIP)")}}'
		. '})();</script>';
}
