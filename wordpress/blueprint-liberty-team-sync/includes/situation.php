<?php
/**
 * 0.82.0: public situation feed for the /Dashboard_BPL skill in a member's Claude Member Desk.
 *
 * /feed/situation.json          site news, open Want Ads, campaign votes, registry counts, office coverage
 * /feed/member/<call sign>.json that member's public groups, robots (watch duties) and badges
 *
 * Counts and call signs only. Nothing marked Only Me (districts, party, ZIP) and no personal data. Cached 10 minutes
 * (Run now clears blts_watch_*). James, 2027-01-01 (a).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function blts_sf_links() {
	return array( 'site' => home_url( '/' ), 'first_job' => home_url( '/first-job/' ), 'want_ads' => home_url( '/want-ads/' ), 'offices' => home_url( '/office/' ), 'runtime_republic' => 'https://runtimerepublic.com/' );
}

function blts_sf_situation() {
	$c = get_transient( 'blts_watch_sf' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$news = array();
	foreach ( get_posts( array( 'numberposts' => 6, 'post_status' => 'publish' ) ) as $p ) {
		$url    = get_permalink( $p );
		$title  = wp_strip_all_tags( get_the_title( $p ) );
		$news[] = array( 'title' => $title, 'date' => get_the_date( 'Y-m-d', $p ), 'share' => blts_sf_share( $url, $title ) );
	}
	$ads = array();
	if ( function_exists( 'blts_wa_ads' ) ) {
		foreach ( array_slice( blts_wa_act_rows( blts_wa_ads() ), 0, 8 ) as $r ) {
			$ads[] = array( 'what' => $r[0], 'url' => $r[1] );
		}
	}
	$camp = null;
	if ( function_exists( 'blts_cp_on' ) && blts_cp_on() ) {
		$t    = blts_cp_totals();
		$camp = array( 'url' => blts_cp_url(), 'votes' => array() );
		foreach ( blts_cp_defs() as $id => $d ) {
			$camp['votes'][] = array( 'campaign' => $d['title'], 'votes' => (int) ( $t[ $id ] ?? 0 ), 'url' => blts_cp_url( $id ) );
		}
	}
	$reg = null;
	if ( function_exists( 'blts_reg_open' ) && blts_reg_open() ) {
		$rc  = blts_reg_counts( 'hr25' );
		$reg = array( 'bill' => 'H.R. 25 (FairTax)', 'registered' => (int) $rc['reg'], 'verified' => (int) $rc['ver'], 'districts' => count( $rc['districts'] ), 'url' => blts_reg_url( 'hr25' ) );
	}
	$offices = array();
	if ( function_exists( 'blts_op_offices' ) && function_exists( 'blts_op_cover_data' ) ) {
		$d     = blts_op_cover_data();
		$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );
		foreach ( blts_op_offices() as $oid => $o ) {
			$cv        = blts_op_coverage( $d['duties'], $d['reports'], $oid, $today );
			$offices[] = array( 'office' => $oid, 'watchers' => $cv['words'], 'covered' => $cv['covered'], 'url' => blts_op_url( $oid ) );
		}
	}
	$c = array( 'format' => 'situation/1', 'as_of' => gmdate( 'c' ), 'news' => $news, 'want_ads' => $ads, 'campaigns' => $camp, 'registry' => $reg, 'hr25' => function_exists( 'blts_hb_feed' ) ? blts_hb_feed() : null, 'offices' => $offices, 'links' => blts_sf_links(), 'footer' => 'BlueprintLiberty.com · RuntimeRepublic.com' );
	set_transient( 'blts_watch_sf', $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/** One member's public feed by call sign, or null when no member has it. */
function blts_sf_member( $cs ) {
	if ( ! blts_sf_cs_ok( $cs ) ) {
		return null;
	}
	$key = 'blts_watch_sfm_' . md5( strtolower( $cs ) );
	$c   = get_transient( $key );
	if ( is_array( $c ) ) {
		return $c;
	}
	$uid = 0;
	foreach ( get_users( array( 'meta_key' => BLTS_SITE_CS_META, 'fields' => 'ID', 'number' => 50000 ) ) as $id ) {
		if ( 0 === strcasecmp( blts_label_callsign( $id ), $cs ) ) {
			$uid = (int) $id;
			break;
		}
	}
	if ( ! $uid ) {
		$u = get_users( array( 'search' => $cs, 'search_columns' => array( 'display_name' ), 'number' => 1, 'fields' => 'ID' ) );
		$uid = $u ? (int) $u[0] : 0;
		if ( $uid && 0 !== strcasecmp( blts_label_callsign( $uid ), $cs ) ) {
			$uid = 0;
		}
	}
	if ( ! $uid ) {
		return null;
	}
	$groups = array();
	if ( function_exists( 'groups_get_user_groups' ) && function_exists( 'groups_get_group' ) ) {
		$g = groups_get_user_groups( $uid );
		foreach ( array_slice( (array) ( $g['groups'] ?? array() ), 0, 20 ) as $gid ) {
			$grp = groups_get_group( (int) $gid );
			if ( $grp && 'public' === $grp->status ) { // private and hidden groups stay out
				$groups[] = array( 'group' => wp_strip_all_tags( $grp->name ), 'url' => function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $grp ) : home_url( '/groups/' . $grp->slug . '/' ) );
			}
		}
	}
	$robots = array();
	if ( function_exists( 'blts_op_cover_data' ) ) {
		$d     = blts_op_cover_data();
		$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );
		foreach ( blts_sf_robots( $d['duties'], $d['reports'], blts_label_callsign( $uid ), $today ) as $r ) {
			$r['url'] = blts_op_url( $r['office'] );
			$robots[] = $r;
		}
	}
	$c = array( 'format' => 'member-situation/1', 'as_of' => gmdate( 'c' ), 'call_sign' => blts_label_callsign( $uid ), 'profile' => blts_user_url( $uid ), 'groups' => $groups, 'robots' => $robots, 'badges' => array(), 'note' => 'Badges are coming; only checked work earns them.', 'links' => blts_sf_links() );
	set_transient( $key, $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( 'feed/situation.json' === $path ) {
		$out = blts_sf_situation();
	} elseif ( preg_match( '~^feed/member/([A-Za-z0-9_-]{2,30})\.json$~', $path, $m ) ) {
		$out = blts_sf_member( $m[1] );
		if ( null === $out ) {
			status_header( 404 );
			$out = array( 'error' => 'No member has that call sign.' );
		}
	} else {
		return;
	}
	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Access-Control-Allow-Origin: *' );
	echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}, 1 );
