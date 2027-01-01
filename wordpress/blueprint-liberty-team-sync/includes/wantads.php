<?php
/**
 * Automatic Want Ads (0.76.0, James 2026-12-31: build the automatic ones first). Decisions: claude/Want-Ads-Brainstorm.md.
 *
 * Every ad is one short ask made by the site from its own data, so nobody has to approve it and it stays current:
 *   Votes wanted       the registries (placeholders until the registry opens after the product audit)
 *   Watchers wanted    each Office Holder page below its coverage number (5 for Congress, 10 for the White House)
 *   Researchers wanted offices and committees in session or term groups marked "not researched"
 *   Mappers wanted     Kansas counties whose property tax map isn't started
 * Shown at /want-ads/ (national, or ?st= a state code for one state) and in the front page's Want Ads row.
 * Call signs and counts only.
 */

defined( 'ABSPATH' ) || exit;

/** One ad: array( kind, head, body, btn, url, need, filled, place ). $st = '' for every ad, or a state code. */
function blts_wa_ads( $st = '' ) {
	$ads   = array();
	$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );

	// Votes wanted.
	if ( function_exists( 'blts_reg_open' ) && blts_reg_open() ) { // 0.80.0: live registry counts
		$rc    = blts_reg_counts( 'hr25' );
		$ads[] = array( 'kind' => 'Votes wanted', 'head' => blts_reg_wanted( blts_reg_defs()['hr25'], $rc['reg'], $rc['ver'] ), 'body' => 'Registered in ' . count( $rc['districts'] ) . ' of 435 U.S. House districts. Members register free in one click.', 'btn' => 'Register', 'url' => blts_reg_url( 'hr25' ), 'need' => 218, 'place' => 'US' );
	} else {
		$ads[] = array( 'kind' => 'Votes wanted', 'head' => 'WANTED: a vote on H.R. 25 (FairTax)', 'body' => 'The national registry opens after our product audit. Registered and Verified counts will show here.', 'btn' => 'See the registry', 'url' => home_url( '/registry/hr25/' ), 'need' => 218, 'place' => 'US' );
	}
	if ( '' === $st || 'KS' === $st ) {
		$ads[] = array( 'kind' => 'Votes wanted', 'head' => 'WANTED: an end to Kansas property taxes', 'body' => 'The Kansas registry opens after our product audit. Counts go to legislative leaders weekly during the session.', 'btn' => 'Act', 'url' => home_url( '/first-job/' ), 'need' => 125, 'place' => 'KS' );
	}

	// Watchers wanted.
	if ( function_exists( 'blts_op_offices' ) && function_exists( 'blts_op_cover_data' ) ) {
		$d = blts_op_cover_data();
		foreach ( blts_op_offices() as $oid => $o ) {
			$ost = strtoupper( (string) ( $o['state'] ?? '' ) );
			if ( '' !== $st && $ost !== $st ) {
				continue;
			}
			$cv    = blts_op_coverage( $d['duties'], $d['reports'], $oid, $today );
			$left  = max( 0, $cv['need'] - $cv['n'] );
			$ads[] = array( 'kind' => 'Watchers wanted', 'head' => 'WANTED: ' . $left . ' ' . ( 1 === $left ? 'watcher' : 'watchers' ) . ' for ' . blts_op_label( $o ), 'body' => $cv['words'] . '. Your AI checks the office each day; a second member checks each report.', 'btn' => 'Become a watcher', 'url' => blts_op_url( $oid ) . '#watch', 'need' => $left, 'filled' => $cv['covered'], 'place' => $ost );
		}
		$wh = blts_op_coverage( $d['duties'], $d['reports'], 'us-president', $today );
		if ( '' === $st ) {
			$left  = max( 0, $wh['need'] - $wh['n'] );
			$ads[] = array( 'kind' => 'Watchers wanted', 'head' => 'WANTED: ' . $left . ' watchers for the White House', 'body' => $wh['words'] . '. Start with the Watcher Kit.', 'btn' => 'Become a watcher', 'url' => function_exists( 'blts_wk_url_or_gh' ) ? blts_wk_url_or_gh( 'watch/kit/README.md' ) : home_url( '/first-job/' ), 'need' => $left, 'filled' => $wh['covered'], 'place' => 'US' );
		}
	}

	// Researchers wanted (executive offices and committees not researched yet), a few per group.
	foreach ( function_exists( 'blts_ss_all' ) ? blts_ss_all() : array() as $id => $s ) {
		$place = strtoupper( (string) ( $s['place'] ?? '' ) );
		if ( ( '' !== $st && $place !== $st ) || 'history' === blts_ss_status( $s, $today ) ) {
			continue;
		}
		$open = array();
		foreach ( array_merge( $s['offices'], $s['committees'] ) as $x ) {
			if ( empty( $x['researched'] ) ) {
				$open[] = trim( ( isset( $x['chamber'] ) ? ucfirst( (string) $x['chamber'] ) . ' ' : '' ) . (string) ( $x['title'] ?? $x['name'] ?? '' ) );
			}
		}
		if ( $open ) {
			$ads[] = array( 'kind' => 'Researchers wanted', 'head' => 'WANTED: researchers for the ' . $s['name'], 'body' => count( $open ) . ' not researched yet: ' . implode( ', ', array_slice( $open, 0, 4 ) ) . ( count( $open ) > 4 ? ', and more.' : '.' ), 'btn' => 'Research one', 'url' => blts_ss_url( $id ) . ( 'executive' === $s['kind'] ? '#offices' : '#committees' ), 'need' => count( $open ), 'place' => $place );
		}
	}

	// Mappers wanted (Kansas counties not started).
	if ( ( '' === $st || 'KS' === $st ) && function_exists( 'blts_ks_counties' ) ) {
		$open = array();
		foreach ( blts_ks_counties() as $c ) {
			if ( 'open' === ( $c['status'] ?? '' ) || '' === ( $c['status'] ?? '' ) ) {
				$open[] = (string) $c['name'];
			}
		}
		if ( $open ) {
			$ads[] = array( 'kind' => 'Mappers wanted', 'head' => 'WANTED: mappers for ' . count( $open ) . ' Kansas counties', 'body' => 'Property tax maps not started, including ' . implode( ', ', array_slice( $open, 0, 4 ) ) . '. Map yours free with your own AI.', 'btn' => 'See the map', 'url' => home_url( '/map/' ), 'need' => count( $open ), 'place' => 'KS' );
		}
	}
	return blts_wa_sort( $ads );
}

/**
 * 0.78.1 (James, 2027-01-01: "Under the Icon Act, we need to list the Want Ads"): the Want Ads part of the Act panel.
 * Up to 6 open ads, then "All Want Ads". Cached 10 minutes (cleared by Run now).
 */
function blts_wa_act_html() {
	$h = get_transient( 'blts_watch_wa_act' );
	if ( false !== $h ) {
		return $h;
	}
	$li = '';
	foreach ( array_slice( blts_wa_act_rows( blts_wa_ads() ), 0, 6 ) as $r ) {
		$li .= '<li><a href="' . esc_url( $r[1] ) . '">' . esc_html( $r[0] ) . '</a></li>';
	}
	$cp = function_exists( 'blts_cp_on' ) && blts_cp_on() ? '<ul><li><a class="rrmore" href="' . esc_url( blts_cp_url() ) . '">Campaigns: vote</a></li></ul>' : ''; // 0.81.0
	$h  = $cp . '<div class="rrsub">Want Ads</div><ul>' . $li . '<li><a class="rrmore" href="' . esc_url( home_url( '/want-ads/' ) ) . '">All Want Ads</a></li></ul>';
	set_transient( 'blts_watch_wa_act', $h, 10 * MINUTE_IN_SECONDS );
	return $h;
}

function blts_wa_box( $a ) {
	$filled = ! empty( $a['filled'] );
	return '<div class="fpb fpwant' . ( $filled ? ' wafilled' : '' ) . '"><span class="fpt">' . esc_html( $filled ? 'Filled' : $a['kind'] ) . '</span><b>' . esc_html( $a['head'] ) . '</b>' . esc_html( $a['body'] )
		. '<p style="margin:8px 0 0"><a class="fpbtn" href="' . esc_url( $a['url'] ) . '">' . esc_html( $a['btn'] ) . '</a></p></div>';
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( 'want-ads' !== $path ) {
		return;
	}
	$st = strtoupper( sanitize_key( wp_unslash( $_GET['st'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- a state code, display only
	$st = preg_match( '/^[A-Z]{2}$/', $st ) && '' !== blts_state_name( $st ) ? $st : '';
	blts_virtual_page( 'Want Ads – BluePrintLiberty.com' );
	get_header();
	$ads = blts_wa_ads( $st );
	$by  = array();
	foreach ( $ads as $a ) {
		$by[ $a['kind'] ][] = $a;
	}
	$h = '<div class="fphd"><div class="fpk">Classifieds &middot; BlueprintLiberty.com</div><h1>Want Ads' . ( '' !== $st ? ': ' . esc_html( blts_state_name( $st ) ) : '' ) . '</h1>'
		. '<div class="fpsub"><span>What citizens want done, and where you can help. Made from the site\'s own records, updated as work gets done.</span><span><a style="color:#D4A017" href="' . esc_url( home_url( '/want-ads/' ) ) . '">All</a> &middot; <a style="color:#D4A017" href="' . esc_url( add_query_arg( 'st', 'KS', home_url( '/want-ads/' ) ) ) . '">Kansas</a></span></div></div>';
	foreach ( array( 'Votes wanted', 'Watchers wanted', 'Researchers wanted', 'Mappers wanted' ) as $k ) {
		if ( empty( $by[ $k ] ) ) {
			continue;
		}
		$h .= '<div class="fpc">' . blts_fp_head( $k ) . '<div class="fpg">';
		foreach ( $by[ $k ] as $a ) {
			$h .= blts_wa_box( $a );
		}
		$h .= '</div></div>';
	}
	$h .= '<div class="fpfoot">Member ads (help wanted, testimony wanted, offered) come next, checked by the publisher before they run. Call signs only.<br>Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div>';
	echo blts_fp_css() . '<style>.wafilled{background:#f5f6f8;border-color:#dcdfe5;opacity:.8}</style><div class="fp"><div class="fpw">' . $h . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );
