<?php
/**
 * Plugin Name: Blueprint Liberty Team Sync
 * Description: National team registry. Reads the Team-Registry feed from GitHub (data/registry.json), creates each team's private BuddyPress group, and copies its members from GitHub. Shows onboarding, a GitHub work log and a county map by call sign to signed-in members; the public sees counts only. The site is read-only: the work happens in GitHub and AI.
 * Version: 0.85.1
 * Author: Lean Office Pro LLC for Runtime Republic
 * Requires Plugins: buddypress
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/logic.php';
require_once __DIR__ . '/includes/callsigns.php';
require_once __DIR__ . '/includes/dots.php';
require_once __DIR__ . '/includes/header.php';

const BLTS_FIELD_NAME    = 'GitHub username';
// 0.47.0: "Why You Need GitHub" (YouTube hfzpgUZ1qys), shown above the GitHub username box while it is empty.
const BLTS_GH_VIDEO_EMBED = 'https://www.youtube.com/embed/GQk_HQxgqcQ?rel=0'; // 0.47.2: standard player (the no-cookie one showed YouTube's bot check)
const BLTS_GH_VIDEO_WATCH = 'https://youtu.be/GQk_HQxgqcQ'; // 0.83.11: "GitHub: Your Force Multiplier" (54 s) replaces hfzpgUZ1qys, which said GitHub was required
const BLTS_COUNTY_FIELD  = 'County, State';
const BLTS_ZIP_FIELD     = 'ZIP code'; // 0.14.0: required 5-digit ZIP in the sign-up (Base) group, Only Me
// 0.13.0 (James, 2026-12-25): lots (parcel lines) and the street-address Find box are turned off. Set true to bring one back.
const BLTS_SHOW_LOTS     = true; // 0.15.0: back as a checkbox, off until ticked
const BLTS_ADDRESS_FIND  = true; // back on in 0.14.0 (James, 2026-12-25): Find uses the ZIP code from the profile
const BLTS_DISTRICTS     = 'My Districts';
const BLTS_SEAT_CAP      = 13;
const BLTS_CRON_HOOK     = 'blts_nightly_sync';
const BLTS_HOURLY_HOOK   = 'blts_hourly_activity';
const BLTS_LOG_OPTION    = 'blts_last_run';
const BLTS_TEAMS_OPTION  = 'blts_teams';
// 0.16.0: call signs (login => call sign, from Team-Registry members/) and every team roster login.
const BLTS_CALLSIGN_OPTION = 'blts_callsigns';
const BLTS_ROSTER_OPTION   = 'blts_roster_logins';
const BLTS_MAL_SLUG        = 'members-at-large';

const BLTS_REGISTRY_REPO = 'RuntimeRepublic/Team-Registry';
const BLTS_REGISTRY_PATH = 'data/registry.json';
// Census district layers and the My Districts box each one is matched to.
// Each layer lists the box's current name first, then older names it may still have.
const BLTS_DISTRICT_FIELDS = array(
	'cd'   => array( 'U.S. House district' ),
	'sldu' => array( 'State Senate district', 'Kansas Senate district' ),
	'sldl' => array( 'State House / Assembly district', 'Kansas House district' ),
	'unsd' => array( 'School district', 'School district (USD)' ),
);

/** A member's value from the first My Districts box that exists under any of $names. */
function blts_field_value( $names, $uid ) {
	foreach ( (array) $names as $n ) {
		if ( blts_field_id( $n ) ) {
			return (string) xprofile_get_field_data( $n, $uid );
		}
	}
	return '';
}

/** A county's taxing district shapes and levy table ("KS-sedgwick"). Cached 12 hours; a missing file is checked again in 10 minutes. */
function blts_taxing( $id ) {
	if ( ! preg_match( '/^[A-Z]{2}-[a-z0-9-]+$/', $id ) ) {
		return null;
	}
	$key = 'blts_tax_' . md5( $id );
	$t   = get_transient( $key );
	if ( false === $t ) {
		$shapes = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/taxing/' . $id . '.json' ) );
		$levies = null;
		if ( is_array( $shapes ) && 'taxing/1' === ( $shapes['format'] ?? '' ) ) {
			$levies = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/taxing/' . $id . '-levies-' . ( $shapes['levy']['year'] ?? '' ) . '.json' ) );
		}
		$t = ( is_array( $shapes ) && is_array( $levies ) && 'levies/1' === ( $levies['format'] ?? '' ) ) ? array( 'shapes' => $shapes, 'levies' => $levies ) : array();
		set_transient( $key, $t, $t ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $t ? $t : null;
}

/** One street file for a county ("index", "major" or a tile "t/3_4"), from Team-Registry. Cached 12 hours. */
function blts_streets( $id, $part ) {
	if ( ! preg_match( '/^[A-Z]{2}-[a-z0-9-]+$/', $id ) || ! preg_match( '~^(index|major|t/-?\d+_-?\d+)$~', $part ) ) {
		return null;
	}
	$key = 'blts_str_' . md5( $id . '|' . $part );
	$d   = get_transient( $key );
	if ( false === $d ) {
		$d = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/streets/' . $id . '/' . $part . '.json' ) );
		$d = is_array( $d ) ? $d : array();
		set_transient( $key, $d, $d ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $d ? $d : null;
}

/** One lot (parcel) file for a county ("index" or a tile "t/3_4"). Cached 12 hours. PIN and acres only. */
function blts_lots( $id, $part ) {
	if ( ! preg_match( '/^[A-Z]{2}-[a-z0-9-]+$/', $id ) || ! preg_match( '~^(index|t/-?\d+_-?\d+)$~', $part ) ) {
		return null;
	}
	$key = 'blts_lot_' . md5( $id . '|' . $part );
	$d   = get_transient( $key );
	if ( false === $d ) {
		$d = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/lots/' . $id . '/' . $part . '.json' ) );
		$d = is_array( $d ) ? $d : array();
		set_transient( $key, $d, $d ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $d ? $d : null;
}

/** Official district shapes for one state (built monthly from Census files by Team-Registry). Cached 12 hours. */
function blts_districts( $st ) {
	if ( ! preg_match( '/^[A-Z]{2}$/', $st ) ) {
		return null;
	}
	$key = 'blts_dist_' . $st;
	$d   = get_transient( $key );
	if ( false === $d ) {
		$d = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'data/districts/' . $st . '.json' ) );
		$d = ( is_array( $d ) && 'districts/1' === ( $d['format'] ?? '' ) ) ? $d : array();
		// A missing file is checked again in 10 minutes, not 12 hours.
		set_transient( $key, $d, $d ? 12 * HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return $d ? $d : null;
}

/** Built-in fallback so Team America keeps syncing if the teams/ folder can't be read. */
function blts_fallback_team() {
	return blts_valid_team( array(
		'slug' => 'team-america', 'name' => 'Team America', 'level' => 'federal', 'place' => 'United States',
		'topics' => array( 'fairtax', 'federal-taxes' ), 'repo' => 'RuntimeRepublic/Team-America',
		'goal' => 'Pass the FairTax (H.R. 25, and its new number in the 120th Congress) by April 15, 2028.',
	) );
}

register_activation_hook( __FILE__, function () {
	if ( ! wp_next_scheduled( BLTS_CRON_HOOK ) ) {
		// 3:17 AM site time tomorrow, then daily.
		$t = strtotime( 'tomorrow 03:17', current_time( 'timestamp' ) ) - ( (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		wp_schedule_event( $t, 'daily', BLTS_CRON_HOOK );
	}
	if ( ! wp_next_scheduled( BLTS_HOURLY_HOOK ) ) {
		wp_schedule_event( time() + 600, 'hourly', BLTS_HOURLY_HOOK );
	}
	blts_ensure_county_field();
	blts_ensure_zip_field();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( BLTS_CRON_HOOK );
	wp_clear_scheduled_hook( BLTS_HOURLY_HOOK );
} );

add_action( BLTS_CRON_HOOK, 'blts_run_sync' );
add_action( BLTS_HOURLY_HOOK, 'blts_refresh_activity' );

/** Drops cached maps, tax and lot data so fresh copies load (Run now, and after an update). */
function blts_clear_caches() {
	foreach ( explode( ' ', 'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH NJ NM NY NC ND OH OK OR PA PR RI SC SD TN TX UT VT VA WA WV WI WY' ) as $st ) {
		delete_transient( 'blts_dist_' . $st );
	}
	delete_transient( 'blts_sessions' );   // 0.49.3: session dates (capital stars) reload on Run now and after an update
	delete_transient( 'blts_map_states' ); // 0.49.3: Map menu counts
	delete_transient( 'blts_map_counties' ); // 0.51.0
	delete_transient( 'blts_watch_wa_act' ); // 0.78.1: Want Ads under Act
	delete_transient( 'blts_watch_reg_hr25' ); // 0.80.0: registry counts
	delete_transient( 'blts_watch_cp_votes' ); // 0.81.0: campaign votes
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_blts\\_tax\\_%' OR option_name LIKE '\\_transient\\_timeout\\_blts\\_tax\\_%' OR option_name LIKE '\\_transient\\_blts\\_str\\_%index%' OR option_name LIKE '\\_transient\\_blts\\_lot\\_%'  OR option_name LIKE '\\_transient\\_timeout\\_blts\\_lot\\_%' OR option_name LIKE '\\_transient\\_blts\\_watch\\_%' OR option_name LIKE '\\_transient\\_timeout\\_blts\\_watch\\_%'" );
	if ( function_exists( 'wp_cache_flush_group' ) ) {
		wp_cache_flush_group( 'transient' );
	}
}

/* ---------- One-click updates from GitHub Releases ----------
 * GitHub Actions builds the zip and attaches it to a release whenever the plugin's
 * version changes on main. WordPress then shows "Update available" on the Plugins page.
 * Public release data only; no key stored. */
const BLTS_RELEASE_REPO  = 'RuntimeRepublic/Team-Registry';
const BLTS_RELEASE_ASSET = 'blueprint-liberty-team-sync.zip';

function blts_plugin_version() {
	$d = get_file_data( __FILE__, array( 'v' => 'Version' ) );
	return (string) $d['v'];
}

function blts_latest_release( $fresh = false ) {
	$rel = $fresh ? false : get_transient( 'blts_release' );
	if ( false !== $rel ) {
		return $rel ?: null;
	}
	$j   = blts_gh_json( 'https://api.github.com/repos/' . BLTS_RELEASE_REPO . '/releases/latest' );
	$rel = array();
	if ( is_array( $j ) && ! empty( $j['tag_name'] ) && preg_match( '/^team-sync-v(\d+\.\d+\.\d+)$/', $j['tag_name'], $m ) ) {
		foreach ( (array) ( $j['assets'] ?? array() ) as $a ) {
			if ( BLTS_RELEASE_ASSET === ( $a['name'] ?? '' ) && ! empty( $a['browser_download_url'] ) ) {
				$rel = array( 'version' => $m[1], 'package' => $a['browser_download_url'], 'url' => (string) ( $j['html_url'] ?? '' ), 'notes' => (string) ( $j['body'] ?? '' ) );
			}
		}
	}
	set_transient( 'blts_release', $rel, 6 * HOUR_IN_SECONDS );
	return $rel ?: null;
}

add_filter( 'pre_set_site_transient_update_plugins', function ( $t ) {
	if ( ! is_object( $t ) ) {
		return $t;
	}
	$fresh = is_admin() && isset( $_GET['force-check'] );
	$rel   = blts_latest_release( $fresh );
	$base  = plugin_basename( __FILE__ );
	if ( $rel && version_compare( $rel['version'], blts_plugin_version(), '>' ) ) {
		$t->response[ $base ] = (object) array(
			'slug' => 'blueprint-liberty-team-sync', 'plugin' => $base, 'new_version' => $rel['version'],
			'package' => $rel['package'], 'url' => $rel['url'],
		);
	} elseif ( isset( $t->response[ $base ] ) ) {
		unset( $t->response[ $base ] );
	}
	return $t;
} );

add_filter( 'plugins_api', function ( $res, $action, $args ) {
	if ( 'plugin_information' !== $action || 'blueprint-liberty-team-sync' !== ( $args->slug ?? '' ) ) {
		return $res;
	}
	$rel = blts_latest_release();
	return (object) array(
		'name' => 'Blueprint Liberty Team Sync', 'slug' => 'blueprint-liberty-team-sync',
		'version' => $rel ? $rel['version'] : blts_plugin_version(), 'download_link' => $rel ? $rel['package'] : '',
		'sections' => array( 'changelog' => $rel ? nl2br( esc_html( $rel['notes'] ) ) : 'No release found.' ),
	);
}, 10, 3 );

// After this plugin updates, clear caches and sync once the new code is loaded.
add_action( 'upgrader_process_complete', function ( $up, $opts ) {
	if ( 'update' === ( $opts['action'] ?? '' ) && 'plugin' === ( $opts['type'] ?? '' )
		&& in_array( plugin_basename( __FILE__ ), (array) ( $opts['plugins'] ?? array() ), true ) ) {
		delete_transient( 'blts_release' );
		wp_schedule_single_event( time() + 30, 'blts_after_update' );
	}
}, 10, 2 );
add_action( 'blts_after_update', function () {
	blts_clear_caches();
	blts_ensure_county_field();
	blts_ensure_zip_field();
	blts_run_sync();
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache();
	}
} );

/* ---------- GitHub reads (public data only; no key stored) ---------- */

function blts_gh_json( $url ) {
	$headers = array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' );
	$res     = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => $headers ) );
	$code    = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	// 0.41.2: a private team repo answers 404 without a key. Try once more with the read-only BLTS_TEAMS_TOKEN
	// (wp-config.php only; never in the database, a page or GitHub), and only for GitHub's own hosts.
	$key = '';
	if ( in_array( $code, array( 401, 403, 404 ), true ) && in_array( (string) wp_parse_url( $url, PHP_URL_HOST ), array( 'api.github.com', 'raw.githubusercontent.com' ), true ) ) {
		$key = function_exists( 'blts_ghapp_token' ) ? blts_ghapp_token() : ''; // 0.58.0: the GitHub App first
		if ( '' === $key && defined( 'BLTS_TEAMS_TOKEN' ) ) {
			$key = (string) BLTS_TEAMS_TOKEN;
		}
	}
	if ( '' !== $key ) {
		$headers['Authorization'] = 'Bearer ' . $key;
		$res                      = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => $headers ) );
		$code                     = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	}
	if ( 200 !== $code ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $data ) ? $data : null;
}

function blts_raw_url( $repo, $path ) {
	return 'https://raw.githubusercontent.com/' . $repo . '/main/' . $path;
}

/**
 * Read the registry feed. $fresh uses the GitHub API (no CDN cache, counts toward the hourly limit);
 * otherwise the raw file. Returns slug => array( team, extras, activity ), or null on a failed read.
 */
function blts_load_registry( $fresh = false ) {
	if ( $fresh ) {
		$res  = wp_remote_get( 'https://api.github.com/repos/' . BLTS_REGISTRY_REPO . '/contents/' . BLTS_REGISTRY_PATH . '?ref=main', array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/vnd.github.raw+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ),
		) );
		$data = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
	} else {
		$data = blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, BLTS_REGISTRY_PATH ) );
	}
	if ( ! is_array( $data ) || 'registry/1' !== ( $data['format'] ?? '' ) || ! is_array( $data['teams'] ?? null ) ) {
		return null;
	}
	if ( isset( $data['members'] ) && is_array( $data['members'] ) ) { // older feeds have no members list: keep the saved call signs
		$GLOBALS['blts_reg_members'] = blts_clean_callsigns( $data['members'] );
	}
	$weeks = blts_clean_weeks( $data['active_weeks'] ?? null );
	if ( null !== $weeks ) {
		update_option( BLTS_WEEKS_OPTION, $weeks, false );
	}
	$out = array();
	foreach ( $data['teams'] as $entry ) {
		$team = blts_valid_team( $entry );
		if ( $team && ! isset( $out[ $team['slug'] ] ) ) {
			$a = $entry['activity'] ?? null;
			$out[ $team['slug'] ] = array(
				'team'     => $team,
				'extras'   => blts_extras( $entry ),
				'activity' => is_array( $a ) ? array_merge( array( 'format' => 'activity/1' ), $a ) : null,
			);
		}
	}
	ksort( $out );
	return $out;
}

/** Save the registry: team list in an option; story, calendar, state, ideas and activity on each group. */
function blts_store_registry( $reg ) {
	$teams = array();
	foreach ( $reg as $slug => $r ) {
		$teams[ $slug ] = $r['team'];
		$gid = (int) groups_get_id( $slug );
		if ( $gid ) {
			groups_update_groupmeta( $gid, 'blts_extras', wp_json_encode( $r['extras'] ) );
			if ( $r['activity'] ) {
				groups_update_groupmeta( $gid, 'blts_activity', wp_json_encode( $r['activity'] ) );
			}
		}
	}
	if ( $teams ) {
		update_option( BLTS_TEAMS_OPTION, $teams, false );
	}
	return $teams;
}

function blts_extras_for( $slug ) {
	$gid = (int) groups_get_id( $slug );
	$e   = $gid ? json_decode( (string) groups_get_groupmeta( $gid, 'blts_extras' ), true ) : null;
	return is_array( $e ) ? $e : blts_extras( array() );
}

/** Saved teams (from the last good read), keyed by slug. */
function blts_teams() {
	$t = get_option( BLTS_TEAMS_OPTION, array() );
	return is_array( $t ) && $t ? $t : array( 'team-america' => blts_fallback_team() );
}

/* ---------- Members ---------- */

function blts_field_id( $name ) {
	global $wpdb;
	$bp = buddypress();
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bp->profile->table_name_fields} WHERE name = %s AND parent_id = 0 LIMIT 1", $name ) );
}

/** Map of user_id => lower-case GitHub login, from the private "GitHub username" profile field. */
function blts_linked_users() {
	global $wpdb;
	$bp       = buddypress();
	$field_id = blts_field_id( BLTS_FIELD_NAME );
	if ( ! $field_id ) {
		return array();
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, value FROM {$bp->profile->table_name_data} WHERE field_id = %d AND value <> ''", $field_id ) );
	$out  = array();
	foreach ( $rows as $r ) {
		$login = strtolower( trim( wp_strip_all_tags( (string) $r->value ) ) );
		if ( preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,38})$/', $login ) ) {
			$out[ (int) $r->user_id ] = $login;
		}
	}
	return $out;
}

/** Private "County, State" box in My Districts, for the county-level map. Created once. */
function blts_ensure_county_field() {
	if ( ! function_exists( 'xprofile_insert_field' ) ) {
		return;
	}
	$have = blts_field_id( BLTS_COUNTY_FIELD );
	if ( $have ) {
		blts_zip_on_signup( $have, 3 ); // 0.25.0: optional county box on the sign-up form, for the white-dot counts
		return;
	}
	global $wpdb;
	$bp  = buddypress();
	$gid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bp->profile->table_name_groups} WHERE name = %s LIMIT 1", BLTS_DISTRICTS ) );
	if ( ! $gid ) {
		return;
	}
	$fid = xprofile_insert_field( array(
		'field_group_id' => $gid,
		'name'           => BLTS_COUNTY_FIELD,
		'description'    => 'Your county and state, for example: Sedgwick County, KS. Signed-in members see your call sign on a map at the county level only, never closer. Your profile never shows it.',
		'type'           => 'textbox',
		'can_delete'     => true,
		'is_required'    => false,
	) );
	if ( $fid ) {
		bp_xprofile_update_field_meta( $fid, 'default_visibility', 'adminsonly' );
		blts_zip_on_signup( $fid, 3 );
		bp_xprofile_update_field_meta( $fid, 'allow_custom_visibility', 'disabled' );
	}
}

/**
 * 0.28.2 (James 2026-12-27): the GitHub username box lives in Base, right under ZIP code, not buried at
 * the end of My Districts. Moves the existing field once; fields are found by name, so nothing else changes.
 */
function blts_github_to_base() {
	if ( ! function_exists( 'buddypress' ) || ! bp_is_active( 'xprofile' ) || get_option( 'blts_github_base' ) ) {
		return;
	}
	$fid = blts_field_id( BLTS_FIELD_NAME );
	if ( ! $fid ) {
		return;
	}
	global $wpdb;
	$bp   = buddypress();
	$base = function_exists( 'bp_xprofile_base_group_id' ) ? (int) bp_xprofile_base_group_id() : 1;
	$zip  = blts_field_id( BLTS_ZIP_FIELD );
	$ord  = $zip ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT field_order FROM {$bp->profile->table_name_fields} WHERE id = %d", $zip ) ) + 1 : 99;
	$wpdb->update( $bp->profile->table_name_fields, array( 'group_id' => $base, 'field_order' => $ord ), array( 'id' => $fid ), array( '%d', '%d' ), array( '%d' ) );
	wp_cache_flush_group( 'bp_xprofile' );
	update_option( 'blts_github_base', 1, false );
}
add_action( 'admin_init', 'blts_github_to_base' );
add_action( 'blts_after_update', 'blts_github_to_base' );

/**
 * Put the ZIP box on the sign-up form (0.24.0). BuddyPress only shows fields that have a sign-up position;
 * without one the box was missing while the form still required a ZIP, so nobody could sign up.
 */
function blts_zip_on_signup( $fid, $pos = 2 ) {
	if ( function_exists( 'bp_xprofile_get_meta' ) && ! bp_xprofile_get_meta( $fid, 'field', 'signup_position' ) ) {
		bp_xprofile_update_field_meta( $fid, 'signup_position', $pos );
		wp_cache_delete( 'signup_fields', 'bp_xprofile' );
	}
}

/** Required 5-digit "ZIP code" box in the Base profile group, so it is on the sign-up form. Only Me. Created once. */
function blts_ensure_zip_field() {
	if ( ! function_exists( 'xprofile_insert_field' ) ) {
		return;
	}
	$have = blts_field_id( BLTS_ZIP_FIELD );
	if ( $have ) {
		blts_zip_on_signup( $have );
		return;
	}
	$gid = function_exists( 'bp_xprofile_base_group_id' ) ? (int) bp_xprofile_base_group_id() : 1;
	$fid = xprofile_insert_field( array(
		'field_group_id' => $gid ? $gid : 1,
		'name'           => BLTS_ZIP_FIELD,
		'description'    => 'Your 5-digit ZIP code. Required for members. Only you (and site admins) can see it. My Map uses it with your street to find your home; your street is never saved.',
		'type'           => 'textbox',
		'can_delete'     => true,
		'is_required'    => true,
	) );
	if ( $fid ) {
		bp_xprofile_update_field_meta( $fid, 'default_visibility', 'adminsonly' );
		blts_zip_on_signup( $fid );
		bp_xprofile_update_field_meta( $fid, 'allow_custom_visibility', 'disabled' );
	}
}

/** The member's saved ZIP (5 digits) or ''. */
function blts_member_zip( $uid ) {
	return blts_field_id( BLTS_ZIP_FIELD ) ? blts_zip5( (string) xprofile_get_field_data( BLTS_ZIP_FIELD, $uid ) ) : '';
}

// Sign-up form: the ZIP must be exactly 5 digits.
add_action( 'bp_signup_validate', function () {
	$fid = blts_field_id( BLTS_ZIP_FIELD );
	if ( ! $fid ) {
		return;
	}
	$v = isset( $_POST[ 'field_' . $fid ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'field_' . $fid ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- BuddyPress checks the sign-up nonce
	if ( '' === blts_zip5( $v ) ) {
		buddypress()->signup->errors[ 'field_' . $fid ] = 'Enter your 5-digit ZIP code.';
	}
} );

// BuddyPress emails (account activation, invitations) go through wp_mail, so the site's
// SMTP plugin (FluentSMTP) sends and logs them. Without this, BuddyPress uses its own mailer,
// which skipped FluentSMTP: the activation email never arrived and never showed in the log.
add_filter( 'bp_email_use_wp_mail', '__return_true' );

// Sign-up spam guard (0.25.1): a hidden box people never see and a timer. Bots fill every box
// and submit in under a few seconds; people don't. No CAPTCHA, no outside service, nothing stored.
add_action( 'bp_before_registration_submit_buttons', function () {
	$t = (string) time();
	echo '<div class="blts-hp" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden">'
		. '<label for="blts_hp_site">Leave this box empty</label><input type="text" id="blts_hp_site" name="blts_hp_site" value="" tabindex="-1" autocomplete="off"></div>'
		. '<input type="hidden" name="blts_hp_t" value="' . esc_attr( $t ) . '"><input type="hidden" name="blts_hp_s" value="' . esc_attr( wp_hash( 'blts_hp|' . $t ) ) . '">';
} );
add_action( 'bp_signup_validate', function () {
	// phpcs:disable WordPress.Security.NonceVerification -- BuddyPress checks the sign-up nonce
	$filled = isset( $_POST['blts_hp_site'] ) ? (string) wp_unslash( $_POST['blts_hp_site'] ) : '';
	$t      = isset( $_POST['blts_hp_t'] ) ? (string) wp_unslash( $_POST['blts_hp_t'] ) : '';
	$sig    = isset( $_POST['blts_hp_s'] ) ? (string) wp_unslash( $_POST['blts_hp_s'] ) : '';
	// phpcs:enable
	$good = '' !== $t && hash_equals( wp_hash( 'blts_hp|' . $t ), $sig );
	if ( ! blts_hp_ok( $filled, $t, $good, time() ) ) {
		buddypress()->signup->errors['signup_email'] = 'Sign-up was stopped as possible spam. Please wait a few seconds, then press the button again.';
	}
} );

// Profile edit: keep only a valid 5-digit ZIP; anything else keeps the old value and shows a note.
add_filter( 'xprofile_data_value_before_save', function ( $value, $data_id = 0, $reserialize = true, $obj = null ) {
	$fid = blts_field_id( BLTS_ZIP_FIELD );
	if ( ! $fid || ! $obj || (int) $obj->field_id !== (int) $fid ) {
		return $value;
	}
	$z = blts_zip5( (string) $value );
	if ( '' !== $z ) {
		return $z;
	}
	if ( function_exists( 'bp_core_add_message' ) ) {
		bp_core_add_message( 'ZIP code must be 5 digits, for example 67205.', 'error' );
	}
	return (string) xprofile_get_field_data( $fid, (int) $obj->user_id );
}, 10, 4 );

/** Link to the member's own Base profile edit page, where the ZIP box is. */
function blts_zip_edit_url( $uid ) {
	$base = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : ( function_exists( 'bp_core_get_user_domain' ) ? bp_core_get_user_domain( $uid ) : '' );
	$gid  = function_exists( 'bp_xprofile_base_group_id' ) ? (int) bp_xprofile_base_group_id() : 1;
	return $base ? trailingslashit( $base ) . 'profile/edit/group/' . ( $gid ? $gid : 1 ) . '/' : admin_url( 'profile.php' );
}

// 0.14.1: BuddyPress Nouveau paints profile-edit boxes near-white (#fafafa) while the theme's labels are white,
// so labels and help text vanished. Navy boxes with readable text on the member's own profile edit page.
add_action( 'wp_head', function () {
	if ( ! function_exists( 'bp_is_user_profile_edit' ) || ! bp_is_user_profile_edit() ) {
		return;
	}
	echo '<style id="blts-edit-css">body.buddypress #profile-edit-form .editfield{background:#0f1a30!important;border:1px solid #33497a!important;border-radius:10px}'
		. 'body.buddypress #profile-edit-form .editfield legend,body.buddypress #profile-edit-form .editfield label{color:#D4A017!important;font-weight:600}'
		. 'body.buddypress #profile-edit-form .editfield .description,body.buddypress #profile-edit-form .editfield .field-visibility-settings-notoggle,body.buddypress #profile-edit-form .editfield .field-visibility-settings-toggle{color:#e8edf7!important;background:transparent!important}</style>';
} );

/* ---------- Sync ---------- */

/** Find or create the team's private group; keep its name and description matching GitHub. */
function blts_ensure_group( $team ) {
	$gid = (int) groups_get_id( $team['slug'] );
	$desc = $team['goal'] ? $team['goal'] : $team['name'];
	if ( ! $gid ) {
		$owner = (int) apply_filters( 'blts_group_owner', 1 );
		$gid   = (int) groups_create_group( array(
			'creator_id'   => $owner,
			'name'         => $team['name'],
			'slug'         => $team['slug'],
			'description'  => $desc,
			'status'       => 'private',
			'enable_forum' => 0,
		) );
		if ( $gid ) {
			groups_update_groupmeta( $gid, 'invite_status', 'admins' );
			groups_update_groupmeta( $gid, 'blts_created', current_time( 'mysql' ) );
		}
	} else {
		$g = groups_get_group( $gid );
		if ( $g && ( $g->name !== $team['name'] ) ) {
			groups_edit_base_group_details( array( 'group_id' => $gid, 'name' => $team['name'], 'slug' => $team['slug'], 'description' => $g->description, 'notify_members' => false ) );
		}
	}
	if ( $gid ) {
		groups_update_groupmeta( $gid, 'blts_team', wp_json_encode( $team ) );
	}
	return $gid;
}

/** Copy one team's GitHub roster into its group. Returns counts only. */
function blts_sync_team( $gid, $team, $linked ) {
	$list = blts_gh_json( 'https://api.github.com/repos/' . $team['repo'] . '/contents/' . $team['members_path'] . '?ref=main' );
	$roster = blts_roster_logins( blts_logins_from_listing( $list ), $team['roster'] ?? 'login', blts_callsign_map() );
	$GLOBALS['blts_all_roster'] = array_merge( $GLOBALS['blts_all_roster'] ?? array(), array_map( 'strtolower', (array) $roster ) );
	$GLOBALS['blts_team_rosters'][ $team['slug'] ] = array_values( array_map( 'strtolower', (array) $roster ) ); // 0.55.0: who may vote
	if ( empty( $roster ) ) {
		return array( 'team' => $team['slug'], 'ok' => false, 'note' => 'Roster empty or unreadable; nothing changed.' );
	}
	$members = groups_get_group_members( array( 'group_id' => $gid, 'per_page' => 200, 'exclude_admins_mods' => false, 'group_role' => array( 'admin', 'mod', 'member' ) ) );
	$current = array_map( 'intval', wp_list_pluck( (array) ( $members['members'] ?? array() ), 'ID' ) );
	$admins  = array_map( 'intval', wp_list_pluck( (array) groups_get_group_admins( $gid ), 'user_id' ) );
	$plan    = blts_plan( $roster, $linked, $current, $admins, BLTS_SEAT_CAP );
	$added   = 0;
	if ( ! $plan['over_cap'] ) {
		foreach ( $plan['add'] as $uid ) {
			if ( groups_join_group( $gid, $uid ) ) {
				$added++;
			}
		}
	}
	// 0.83.6 (James, 2027-01-01 (a)): the sync only adds. Members who joined on the website but aren't on the
	// GitHub roster stay ("you don't have to go to GitHub"); a team admin can still remove someone by hand.
	$removed = 0;
	return array(
		'team' => $team['slug'], 'ok' => true, 'roster' => count( $roster ), 'added' => $added, 'removed' => $removed,
		'seats' => $plan['after'], 'over_cap' => $plan['over_cap'], 'not_on_site' => $plan['unmatched'],
	);
}

/** Hourly: re-read the registry, then each team's own activity file (it can be newer). */
function blts_refresh_activity() {
	$reg = blts_load_registry( false );
	if ( $reg ) {
		blts_store_registry( $reg );
	}
	foreach ( blts_teams() as $team ) {
		$gid = (int) groups_get_id( $team['slug'] );
		$a   = blts_gh_json( blts_raw_url( $team['repo'], $team['activity_path'] ) );
		if ( $gid && $a && 'activity/1' === ( $a['format'] ?? '' ) ) {
			groups_update_groupmeta( $gid, 'blts_activity', wp_json_encode( $a ) );
		}
	}
	blts_update_dots();
}

/** Refresh one team's activity straight from the GitHub API (fresh, not the cached raw file). */
function blts_refresh_one( $team ) {
	$gid = (int) groups_get_id( $team['slug'] );
	if ( ! $gid ) {
		return false;
	}
	$reg = blts_load_registry( true );
	if ( $reg ) {
		blts_store_registry( $reg );
	}
	$res = wp_remote_get( 'https://api.github.com/repos/' . $team['repo'] . '/contents/' . $team['activity_path'] . '?ref=main', array(
		'timeout' => 20,
		'headers' => array( 'Accept' => 'application/vnd.github.raw+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ),
	) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return false;
	}
	$a = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $a ) || 'activity/1' !== ( $a['format'] ?? '' ) ) {
		return (bool) $reg;
	}
	groups_update_groupmeta( $gid, 'blts_activity', wp_json_encode( $a ) );
	return true;
}

/*
 * "Refresh from GitHub" button: any signed-in member, once a minute per team.
 * It only re-reads public GitHub data; it can't post or change anything.
 */
add_action( 'template_redirect', function () {
	if ( empty( $_POST['blts_refresh'] ) || ! is_user_logged_in() ) {
		return;
	}
	$slug  = sanitize_key( wp_unslash( $_POST['blts_refresh'] ) );
	// The button posts to the page it is on. wp_get_referer() is empty in that case, which used to send people to the home page.
	$back  = home_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) ) );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_blts'] ?? '' ) ), 'blts_refresh' ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$teams = blts_teams();
	$done  = 'wait';
	if ( isset( $teams[ $slug ] ) && ! get_transient( 'blts_refresh_' . $slug ) ) {
		set_transient( 'blts_refresh_' . $slug, 1, MINUTE_IN_SECONDS );
		$done = blts_refresh_one( $teams[ $slug ] ) ? 'ok' : 'fail';
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
		sg_cachepress_purge_cache( $back );
	}
	wp_safe_redirect( add_query_arg( 'blts_refreshed', $done, remove_query_arg( 'blts_refreshed', $back ) ) );
	exit;
} );

function blts_refresh_button( $slug ) {
	$msg = '';
	if ( isset( $_GET['blts_refreshed'] ) ) {
		$r   = sanitize_key( wp_unslash( $_GET['blts_refreshed'] ) );
		$msg = 'ok' === $r ? 'Updated from GitHub just now.' : ( 'wait' === $r ? 'Updated less than a minute ago; try again in a minute.' : 'GitHub could not be reached; try again later.' );
	}
	return '<form method="post" style="margin:8px 0"><input type="hidden" name="blts_refresh" value="' . esc_attr( $slug ) . '">'
		. '<input type="hidden" name="_blts" value="' . esc_attr( wp_create_nonce( 'blts_refresh' ) ) . '">'
		. '<button type="submit" style="background:#D4A017;color:#0f1a30;border:0;border-radius:8px;padding:6px 12px;font-weight:bold;cursor:pointer">Refresh from GitHub</button>'
		. ( $msg ? ' <span class="muted">' . esc_html( $msg ) . '</span>' : '' ) . '</form>';
}

/** Run one full sync. Returns the log entry. */
function blts_run_sync() {
	$log = array( 'time' => current_time( 'mysql' ), 'ok' => false );
	if ( ! function_exists( 'groups_get_id' ) ) {
		$log['error'] = 'BuddyPress Groups is not active.';
		update_option( BLTS_LOG_OPTION, $log, false );
		return $log;
	}
	blts_ensure_county_field();
	blts_ensure_zip_field();
	$reg   = blts_load_registry( false );
	$teams = $reg ? array_map( function ( $r ) { return $r['team']; }, $reg ) : null;
	if ( empty( $teams ) ) {
		$log['note'] = 'Could not read the Team-Registry feed; used the saved team list. No new groups made.';
		$teams = blts_teams();
	}
	$linked = blts_linked_users();
	$rows   = array();
	$made   = 0;
	foreach ( $teams as $team ) {
		$had = (int) groups_get_id( $team['slug'] );
		$gid = blts_ensure_group( $team );
		if ( ! $gid ) {
			$rows[] = array( 'team' => $team['slug'], 'ok' => false, 'note' => 'Could not create the group.' );
			continue;
		}
		if ( ! $had ) {
			$made++;
		}
		$rows[] = blts_sync_team( $gid, $team, $linked );
	}
	if ( $reg ) {
		blts_store_registry( $reg );
		if ( isset( $GLOBALS['blts_reg_members'] ) ) {
			update_option( BLTS_CALLSIGN_OPTION, $GLOBALS['blts_reg_members'], false );
		}
	}
	if ( ! empty( $GLOBALS['blts_team_rosters'] ) ) {
		update_option( 'blts_team_rosters', $GLOBALS['blts_team_rosters'], false );
	}
	if ( ! empty( $GLOBALS['blts_all_roster'] ) ) {
		update_option( BLTS_ROSTER_OPTION, array_values( array_unique( $GLOBALS['blts_all_roster'] ) ), false );
	}
	$log['members'] = blts_apply_member_levels();
	blts_refresh_activity();
	$log['ok']           = true;
	$log['teams']        = count( $teams );
	$log['groups_made']  = $made;
	$log['detail']       = $rows;
	update_option( BLTS_LOG_OPTION, $log, false );
	return $log;
}

/* ---------- Member levels and call signs (0.16.0) ---------- */

/** login (lower case) => call sign, from the last registry read. */
function blts_callsign_map() {
	$m = get_option( BLTS_CALLSIGN_OPTION, array() );
	return is_array( $m ) ? $m : array();
}

/** A site user's approved call sign, or ''. */
function blts_user_callsign( $uid ) {
	$login = blts_linked_users()[ (int) $uid ] ?? '';
	return $login ? (string) ( blts_callsign_map()[ $login ] ?? '' ) : '';
}

/** Counties where members at large can test My Map (free, no payments yet). James, 2026-12-25: Sedgwick County only. */
const BLTS_MY_MAP_TEST_COUNTIES = array( 'KS|sedgwick' );

/** My Map: Team members anywhere, plus members at large whose County, State box is a test county. */
function blts_can_my_map( $uid ) {
	$uid = (int) $uid;
	if ( ! $uid ) {
		return false;
	}
	if ( blts_is_team_member( $uid ) ) {
		return true;
	}
	$key = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
	return $key && in_array( $key, BLTS_MY_MAP_TEST_COUNTIES, true );
}

/** Team member = an approved call sign AND a place on at least one team roster. */
function blts_is_team_member( $uid ) {
	$uid   = (int) $uid;
	$login = $uid ? ( blts_linked_users()[ $uid ] ?? '' ) : '';
	if ( ! $login ) {
		return false;
	}
	$roster = (array) get_option( BLTS_ROSTER_OPTION, array() );
	return blts_member_level( $login, blts_callsign_map(), $roster ) === 'team-member';
}

add_action( 'bp_register_member_types', function () {
	bp_register_member_type( 'team-member', array( 'labels' => array( 'name' => 'Team members', 'singular_name' => 'Team member' ), 'has_directory' => false ) );
	bp_register_member_type( 'member-at-large', array( 'labels' => array( 'name' => 'Members at large', 'singular_name' => 'Member at large' ), 'has_directory' => false ) );
} );

/** The Members at Large group: public, created once. */
function blts_ensure_mal_group() {
	if ( ! function_exists( 'groups_get_id' ) ) {
		return 0;
	}
	$gid = (int) groups_get_id( BLTS_MAL_SLUG );
	if ( ! $gid ) {
		$gid = (int) groups_create_group( array(
			'creator_id'   => 1,
			'name'         => 'Members at Large',
			'slug'         => BLTS_MAL_SLUG,
			'description'  => 'Everyone on BlueprintLiberty.com starts here. To get My Map, call signs on the map and a team group, join a Runtime Republic team: the guide on this page shows how.',
			'status'       => 'public',
			'enable_forum' => false,
		) );
		if ( $gid ) {
			groups_update_groupmeta( $gid, 'invite_status', 'admins' );
		}
	}
	return $gid;
}

/** Each sync: copy call signs to profile names, set member types, keep everyone in Members at Large. */
function blts_apply_member_levels() {
	$map    = blts_callsign_map();
	$roster = (array) get_option( BLTS_ROSTER_OPTION, array() );
	$linked = blts_linked_users();
	$mal    = blts_ensure_mal_group();
	$n      = array( 'team' => 0, 'at_large' => 0, 'renamed' => 0 );
	foreach ( get_users( array( 'fields' => 'ID', 'number' => 2000 ) ) as $uid ) {
		$uid   = (int) $uid;
		$login = $linked[ $uid ] ?? '';
		$level = $login ? blts_member_level( $login, $map, $roster ) : 'member-at-large';
		if ( function_exists( 'bp_get_member_type' ) && bp_get_member_type( $uid ) !== $level ) {
			bp_set_member_type( $uid, $level );
		}
		$n[ 'team-member' === $level ? 'team' : 'at_large' ]++;
		$cs = $login ? (string) ( $map[ $login ] ?? '' ) : '';
		if ( '' !== $cs && (string) get_user_meta( $uid, BLTS_SITE_CS_META, true ) !== $cs ) {
			update_user_meta( $uid, BLTS_SITE_CS_META, $cs ); // the site keeps GitHub's copy
		}
		if ( blts_match_label( $uid ) ) {
			$n['renamed']++;
		}
		if ( $mal && ! groups_is_user_member( $uid, $mal ) ) {
			groups_join_group( $mal, $uid );
		}
	}
	return $n;
}

// New sign-ups join Members at Large right away and start as a Member at large.
add_action( 'bp_core_activated_user', function ( $uid ) {
	$mal = blts_ensure_mal_group();
	if ( $mal ) {
		groups_join_group( $mal, (int) $uid );
	}
	if ( function_exists( 'bp_set_member_type' ) ) {
		bp_set_member_type( (int) $uid, 'member-at-large' );
	}
} );

// The profile Name box is locked to the call sign for members who have one.
add_filter( 'xprofile_data_value_before_save', function ( $value, $data_id = 0, $reserialize = true, $obj = null ) {
	$name_f = function_exists( 'bp_xprofile_fullname_field_id' ) ? (int) bp_xprofile_fullname_field_id() : 1;
	if ( ! $obj || (int) $obj->field_id !== $name_f || ! empty( $GLOBALS['blts_setting_name'] ) ) {
		return $value;
	}
	$gh = blts_user_callsign( (int) $obj->user_id );
	$cs = blts_label_callsign( (int) $obj->user_id );
	if ( '' === $cs || $cs === $value ) {
		return $value;
	}
	if ( function_exists( 'bp_core_add_message' ) ) {
		bp_core_add_message( 'Your name on this site is your call sign (' . $cs . '). ' . ( '' !== $gh ? 'To change it, open a pull request on your file in Team-Registry/members.' : 'To change it, ask an admin.' ), 'error' );
	}
	return $cs;
}, 9, 4 );

// Team groups are joined only through the team roster on GitHub: no join or membership requests on the site.
add_filter( 'bp_user_can', function ( $retval, $user_id, $capability, $site_id = 0, $args = array() ) {
	if ( ! in_array( $capability, array( 'groups_join_group', 'groups_request_membership' ), true ) ) {
		return $retval;
	}
	$gid = (int) ( $args['group_id'] ?? 0 );
	if ( ! $gid || ! function_exists( 'groups_get_group' ) ) {
		return $retval;
	}
	if ( ! empty( $GLOBALS['blts_allow_join'] ) || ( is_admin() && current_user_can( 'bp_moderate' ) ) ) { // 0.83.8: a team admin adding or approving
		return $retval; // 0.83.7: a site admin adding a member in wp-admin › Groups is allowed (James, 2027-01-01)
	}
	$g = groups_get_group( $gid );
	return ( $g && isset( blts_teams()[ $g->slug ] ) ) ? false : $retval;
}, 20, 5 );

// The "Join a team" guide on the Members at Large group page.
add_action( 'bp_before_group_home_content', function () {
	if ( ! function_exists( 'bp_get_current_group_slug' ) || BLTS_MAL_SLUG !== bp_get_current_group_slug() ) {
		return;
	}
	$team = is_user_logged_in() && blts_is_team_member( get_current_user_id() );
	echo blts_css() . blts_page_css() . '<div class="blts"><div class="card" id="blts-howjoin"><h3>How to join a team</h3>' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		. ( $team ? '<p class="muted">You are a Team member. Thank you! This guide is for new members.</p>' : '' )
		. '<p>Everyone starts here as a <b>member at large</b>. You have <b>14 days</b> to join a team. Your profile\'s finish line shows each step:</p>'
		. '<ol><li><b>Make your account</b> and pick your <b>call sign</b> at sign-up (the only name the site shows).</li>'
		. '<li><b>Add your ZIP code and County, State</b> (Profile &gt; Edit).</li>'
		. '<li><b>Make a free GitHub account</b> at <a href="https://github.com/signup">github.com/signup</a> with the same email you use here, and put your <b>GitHub username</b> in Profile &gt; Edit, under your ZIP code.</li>'
		. '<li><b>Pick a team</b> on your profile\'s <b>' . ( is_user_logged_in() ? '<a href="' . esc_url( blts_find_url( get_current_user_id() ) ) . '">Find a team</a>' : 'Find a team' ) . '</b> tab and click <b>Ask to join</b>. Asking pauses your 14 days.</li>'
		. '<li><b>A team admin approves</b>, usually within 7 days. GitHub then emails you an invitation to the <b>RuntimeRepublic</b> organization: click <b>Join</b>.</li>'
		. '<li>The team adds you to its roster, and within the hour the team\'s group opens for you. That\'s the finish line.</li></ol>'
		. '<p><b>Sedgwick County, KS property owners:</b> My Map is open to you now as a free test. With Sedgwick County, KS in your County, State box, the <b>My Map</b> tab on your profile finds your home, shows who taxes your lot, and compares lots.</p>'
		. '<p class="muted">Want your AI to walk you through it? Paste the line below into Claude, ChatGPT or Grok.</p>'
		. blts_prompt_box( 'join-a-team.md', 'Join a team, step by step' )
		. '</div></div>';
} );

/* ---------- Admin page: Tools > Team Sync ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Team Sync', 'Team Sync', 'manage_options', 'blts', 'blts_admin_page' );
} );

function blts_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['blts_header'] ) && check_admin_referer( 'blts_header' ) ) {
		$m = sanitize_key( wp_unslash( $_POST['blts_header'] ) );
		update_option( BLTS_HEADER_OPTION, in_array( $m, array( 'off', 'preview', 'on' ), true ) ? $m : 'off' );
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		echo '<div class="notice notice-success"><p>Header setting saved.</p></div>';
	}
	if ( isset( $_POST['blts_run'] ) && check_admin_referer( 'blts_run' ) ) {
		delete_transient( 'blts_ghapp_fail' ); // 0.58.0: re-check the GitHub App now
		delete_option( 'blts_lp_cache' ); // 0.65.2: read the letter back files from GitHub again
		blts_clear_caches();
		blts_run_sync();
		echo '<div class="notice notice-success"><p>Sync ran.</p></div>';
	}
	$log  = get_option( BLTS_LOG_OPTION, array() );
	$next = wp_next_scheduled( BLTS_CRON_HOOK );
	echo '<div class="wrap"><h1>Team Sync</h1>';
	echo '<p>Reads the Team-Registry feed from GitHub (<code>data/registry.json</code>), creates each team\'s private group, and copies members from GitHub each night. GitHub is the source of truth. Group admins are never removed. Members are matched by the private "GitHub username" profile field.</p>';
	echo '<p>Put <code>[blts_registry]</code> on a page to show the national team registry.</p>';
	if ( function_exists( 'bp_is_active' ) && ( bp_is_active( 'activity' ) || bp_is_active( 'messages' ) ) ) {
		echo '<div class="notice notice-warning inline"><p>Activity Streams or Private Messaging is turned on, so members could post. Turn them off in Settings &gt; BuddyPress &gt; Components to keep the site read-only.</p></div>';
	}
	if ( function_exists( 'blts_ghapp_status_html' ) ) {
		echo blts_ghapp_status_html(); // 0.58.0
	}
	echo '<p>Next run: ' . ( $next ? esc_html( wp_date( 'Y-m-d H:i', $next ) ) : 'not scheduled (deactivate and reactivate the plugin)' ) . '</p>';
	$rel = blts_latest_release();
	echo '<p>Plugin version: ' . esc_html( blts_plugin_version() ) . ( $rel ? ' &middot; Latest on GitHub: ' . esc_html( $rel['version'] ) : '' ) . '. Updates show on the Plugins page; after one installs, the sync runs by itself.</p>';
	echo '<h2>Last run</h2><table class="widefat" style="max-width:720px"><tbody>';
	foreach ( (array) $log as $k => $v ) {
		if ( 'detail' === $k ) {
			foreach ( (array) $v as $row ) {
				$parts = array();
				foreach ( (array) $row as $rk => $rv ) {
					$parts[] = $rk . ': ' . ( is_bool( $rv ) ? ( $rv ? 'yes' : 'no' ) : $rv );
				}
				echo '<tr><th>team</th><td>' . esc_html( implode( ' · ', $parts ) ) . '</td></tr>';
			}
			continue;
		}
		echo '<tr><th>' . esc_html( $k ) . '</th><td>' . esc_html( is_bool( $v ) ? ( $v ? 'yes' : 'no' ) : ( is_array( $v ) ? wp_json_encode( $v ) : (string) $v ) ) . '</td></tr>';
	}
	if ( empty( $log ) ) {
		echo '<tr><td>No run yet.</td></tr>';
	}
	echo '</tbody></table><form method="post" style="margin-top:12px">';
	wp_nonce_field( 'blts_run' );
	echo '<button class="button button-primary" name="blts_run" value="1">Run now</button></form>';
	echo '<h2>Call signs to check</h2>';
	$bad = blts_callsign_report();
	if ( $bad ) {
		echo '<table class="widefat" style="max-width:720px"><tbody>';
		foreach ( $bad as $b ) {
			echo '<tr><th>' . esc_html( $b[0] ) . '</th><td>' . esc_html( $b[1] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>All call signs match.</p>';
	}
	$mode = get_option( BLTS_HEADER_OPTION, 'off' );
	echo '<h2>Icon header (Plan · Learn · Map · Teams · Act · Me)</h2><p>Items come from the menu named <b>Icon Menu</b> (Appearance &gt; Menus); Me is added automatically. When shown, it replaces the Elementor header. Preview shows it to site admins only.</p><form method="post">';
	wp_nonce_field( 'blts_header' );
	foreach ( array( 'off' => 'Off (old header)', 'preview' => 'Preview: admins only', 'on' => 'On for everyone' ) as $k => $label ) {
		echo '<label style="margin-right:16px"><input type="radio" name="blts_header" value="' . esc_attr( $k ) . '"' . checked( $mode, $k, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	echo ' <button class="button">Save</button></form></div>';
}

/* ---------- Read-only lock: membership comes from GitHub, not from buttons ---------- */

add_filter( 'bp_groups_user_can_send_invites', function ( $can ) {
	return current_user_can( 'manage_options' ) ? $can : false;
}, 99 );

add_filter( 'bp_get_group_join_button', function ( $button ) {
	return current_user_can( 'manage_options' ) ? $button : '';
}, 99 );

/* ---------- Display ---------- */

/** login (lower case) => call sign (site display name). */
function blts_callsigns() {
	static $map = null;
	if ( null === $map ) {
		$map = array();
		$reg = blts_callsign_map();
		foreach ( blts_linked_users() as $uid => $login ) {
			$u = get_userdata( $uid );
			if ( isset( $reg[ $login ] ) ) {
				$map[ $login ] = $reg[ $login ];
			} elseif ( $u ) {
				$map[ $login ] = $u->display_name;
			}
		}
	}
	return $map;
}

function blts_who( $login ) {
	if ( ! $login ) {
		return 'Team';
	}
	if ( '[bot]' === substr( (string) $login, -5 ) ) {
		return 'Team bot';
	}
	$map = blts_callsigns();
	return $map[ strtolower( $login ) ] ?? 'Not on the site yet';
}

function blts_activity( $slug ) {
	$gid = (int) groups_get_id( $slug );
	$a   = $gid ? json_decode( (string) groups_get_groupmeta( $gid, 'blts_activity' ), true ) : null;
	return is_array( $a ) ? $a : array( 'onboarding' => array(), 'events' => array(), 'counts' => array() );
}

function blts_css() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<style>.blts{color:#fff;font-size:14px}.blts h3{color:#D4A017;margin:16px 0 6px;font-size:18px}.blts h4{color:#D4A017;margin:12px 0 4px;font-size:15px}.blts .card{background:#1b2a4a;border:1px solid #33497a;border-radius:12px;padding:12px;margin:0 0 12px}.blts .muted{color:#a9b8d6;font-size:12px}.blts table{width:100%;border-collapse:collapse;margin:4px 0;table-layout:auto}.blts td,.blts th{border:1px solid #33497a;padding:6px;text-align:left;vertical-align:top;background:#0f1a30;color:#fff;word-break:normal}.blts th{background:#22365e;color:#D4A017}.blts a{color:#D4A017}.blts svg{width:100%;height:auto;background:#0f1a30;border-radius:10px}.blts .tag{display:inline-block;background:#33497a;border-radius:6px;padding:1px 6px;margin:0 4px 0 0;font-size:12px}</style>';
}

function blts_events_html( $events, $limit ) {
	$events = array_slice( (array) $events, 0, $limit );
	if ( ! $events ) {
		return '<p class="muted">No activity in the last 90 days.</p>';
	}
	$h = '<table><tr><th>Date</th><th>Who</th><th>What</th></tr>';
	foreach ( $events as $e ) {
		$url   = blts_safe_link( $e['url'] ?? '' );
		$title = (string) ( $e['title'] ?? '' );
		$what  = esc_html( (string) ( $e['text'] ?? '' ) ) . ( $title ? ': ' . ( $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) : '' );
		$h    .= '<tr><td>' . esc_html( (string) ( $e['date'] ?? '' ) ) . '</td><td>' . esc_html( blts_who( $e['login'] ?? null ) ) . '</td><td>' . $what . '</td></tr>';
	}
	return $h . '</table>';
}

function blts_onboarding_html( $rows ) {
	if ( ! $rows ) {
		return '<p class="muted">No members yet.</p>';
	}
	$h = '<table><tr><th>Call sign</th><th>Onboarding</th><th>Next step</th></tr>';
	foreach ( $rows as $r ) {
		$total = (int) ( $r['total'] ?? 0 );
		$done  = (int) ( $r['done'] ?? 0 );
		$state = $total ? $done . ' of ' . $total . ' steps' : ( 'admin' === ( $r['role'] ?? '' ) ? 'Team admin' : 'No checklist' );
		$next  = $total && $done < $total ? (string) ( $r['next'] ?? '' ) : 'Done';
		$h    .= '<tr><td>' . esc_html( blts_who( $r['login'] ?? '' ) ) . '</td><td>' . esc_html( $state ) . '</td><td>' . esc_html( $next ) . '</td></tr>';
	}
	return $h . '</table>';
}

/**
 * The place a team's map opens on (0.23.0): state, county, city or school district.
 * Without a boundary for the city or district, it opens on the county, then the state.
 */
function blts_team_focus( $team, $map ) {
	$p = blts_place_parts( $team );
	if ( ! $p || empty( $map['states'][ $p['st'] ] ) ) {
		return null;
	}
	$st    = $p['st'];
	$cs    = $p['county'] ? ( $map['county_shapes'][ $st ][ $p['county'] ] ?? null ) : null;
	$shape = $cs ? $cs : $map['states'][ $st ];
	if ( $p['name'] ) {
		$features = array();
		if ( 'school' === $team['level'] ) {
			$features = blts_districts( $st )['layers']['unsd']['features'] ?? array();
		} elseif ( $cs ) {
			$features = blts_taxing( $st . '-' . preg_replace( '/[^a-z0-9]+/', '-', $p['county'] ) )['shapes']['layers']['city']['features'] ?? array();
		}
		$f    = blts_match_place( $p['name'], $features );
		$bbox = $f && preg_match( '/^[MLZ0-9.,\-]+$/', (string) ( $f['d'] ?? '' ) ) ? blts_path_bbox( $f['d'] ) : null;
		if ( $bbox ) {
			$shape = array( 'd' => $f['d'], 'bbox' => $bbox );
		}
	}
	return array( 'st' => $st, 'county' => $cs ? $p['county'] : '', 'd' => $shape['d'], 'box' => $shape['bbox'] );
}

/** County map. $logins: GitHub logins to place. $names: show call signs (signed-in members); otherwise counts only. */
function blts_map_html( $logins, $names = true, $opts = array() ) {
	$home_mode = ! empty( $opts['home'] );
	static $map = null;
	static $n_map = 0;
	if ( null === $map ) {
		$map = json_decode( (string) file_get_contents( __DIR__ . '/assets/us-map.json' ), true );
	}
	if ( ! is_array( $map ) ) {
		return '';
	}
	$n_map++;
	$id       = 'bltsmap' . $n_map;
	$by_login = array_flip( blts_linked_users() );
	$people   = array();
	$uids     = array();
	$dots     = array(); // call sign => dot, for signed-in team members
	$ids      = isset( $opts['uids'] ) ? array_map( 'intval', $opts['uids'] ) : array_values( array_intersect_key( $by_login, array_flip( array_map( 'strtolower', $logins ) ) ) );
	foreach ( array_unique( $ids ) as $uid ) {
		$dot = blts_user_dot( $uid );
		if ( 'hidden' === $dot['kind'] ) {
			continue; // 90 days away: off the map, still on the member list
		}
		$cs        = blts_label_callsign( $uid );
		$cs        = '' !== $cs ? $cs : (string) get_userdata( $uid )->display_name;
		$people[]  = array( $cs, blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) ) );
		$dots[ $cs ] = $dot;
	}
	$r     = blts_pins( $people, $map['counties'] );
	$focus = ! empty( $opts['team'] ) ? blts_team_focus( $opts['team'], $map ) : null;
	// White dots: website users not on a team, as a count per county. A team's map counts only its own place.
	$white = array();
	if ( ! empty( $opts['white'] ) ) {
		$pinned = array_column( $r['pins'], 'key' );
		foreach ( blts_white_counts() as $k => $n ) {
			$here = ! $focus || ( 0 === strpos( $k, $focus['st'] . '|' ) && ( '' === $focus['county'] || $k === $focus['st'] . '|' . $focus['county'] ) );
			if ( $here && isset( $map['counties'][ $k ] ) ) {
				$white[ $k ] = $n;
				if ( ! in_array( $k, $pinned, true ) ) {
					$r['pins'][] = array( 'key' => $k, 'x' => $map['counties'][ $k ][0], 'y' => $map['counties'][ $k ][1], 'names' => array() );
				}
			}
		}
	}

	// States and counties that have members, for the State and County views.
	$views = array();
	foreach ( $r['pins'] as $pin ) {
		list( $st, $county ) = explode( '|', $pin['key'] );
		if ( ! isset( $views[ $st ] ) ) {
			$views[ $st ] = array( 'name' => $map['states'][ $st ]['name'] ?? $st, 'bbox' => $map['states'][ $st ]['bbox'] ?? array( 0, 0, 975, 610 ), 'counties' => array(), 'n' => 0 );
		}
		$views[ $st ]['n'] += count( $pin['names'] );
		$views[ $st ]['counties'][ $county ] = array( 'name' => ucwords( $county ), 'bbox' => $map['county_shapes'][ $st ][ $county ]['bbox'] ?? array( $pin['x'] - 6, $pin['y'] - 6, $pin['x'] + 6, $pin['y'] + 6 ) );
	}
	// A team's map opens on the team's own place, even before anyone there is on the map.
	if ( $focus ) {
		$fs = $focus['st'];
		$fc = $focus['county'];
		if ( ! isset( $views[ $fs ] ) ) {
			$views[ $fs ] = array( 'name' => $map['states'][ $fs ]['name'], 'bbox' => $map['states'][ $fs ]['bbox'], 'counties' => array(), 'n' => 0 );
		}
		if ( $fc && ! isset( $views[ $fs ]['counties'][ $fc ] ) ) {
			$views[ $fs ]['counties'][ $fc ] = array( 'name' => ucwords( $fc ), 'bbox' => $map['county_shapes'][ $fs ][ $fc ]['bbox'] );
		}
	}
	uasort( $views, function ( $a, $b ) {
		return $b['n'] - $a['n'];
	} );

	$svg = '<svg id="' . esc_attr( $id ) . '" viewBox="0 0 975 610" role="img" aria-label="Team members on a map"><path d="' . esc_attr( $map['nation'] ) . '" fill="#22365e"/>';
	// 0.41.0 (James, 2026-12-29): the team map also shows which Kansas counties are mapped (gold stripes) or being mapped (dots).
	$svg .= '<defs><pattern id="' . esc_attr( $id ) . '-mapped" width="4" height="4" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="1.6" height="4" fill="#D4A017"/></pattern>'
		. '<pattern id="' . esc_attr( $id ) . '-working" width="4" height="4" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="0.7" fill="#D4A017"/></pattern></defs>';
	$ks_status = array();
	if ( function_exists( 'blts_ks_counties' ) ) {
		foreach ( blts_ks_counties() as $kc ) {
			$ks_status[ strtolower( $kc['name'] ) ] = $kc['status'];
		}
	}
	foreach ( $map['states'] as $st => $sd ) {
		$svg .= '<path d="' . esc_attr( $sd['d'] ) . '" fill="none" stroke="#4a6396" stroke-width="1" vector-effect="non-scaling-stroke"/>';
	}
	foreach ( $views as $st => $v ) {
		$svg .= '<g class="cty" data-st="' . esc_attr( $st ) . '" style="display:none">';
		foreach ( (array) ( $map['county_shapes'][ $st ] ?? array() ) as $cname => $cd ) {
			$has  = isset( $v['counties'][ $cname ] );
			$ms   = 'KS' === $st ? ( $ks_status[ $cname ] ?? '' ) : '';
			$mw   = array( 'mapped' => ' (property taxes mapped)', 'working' => ' (being mapped)' );
			$svg .= '<path d="' . esc_attr( $cd['d'] ) . '" fill="' . ( $has ? '#33497a' : 'none' ) . '" stroke="#6f86b8" stroke-width="0.6" vector-effect="non-scaling-stroke"><title>' . esc_html( ucwords( $cname ) . ', ' . $st . ( $mw[ $ms ] ?? '' ) ) . '</title></path>';
			if ( isset( $mw[ $ms ] ) ) {
				$svg .= '<path class="msh" d="' . esc_attr( $cd['d'] ) . '" fill="url(#' . esc_attr( $id . '-' . $ms ) . ')" stroke="#D4A017" stroke-width="' . ( 'mapped' === $ms ? '1.6' : '0.9' ) . '" vector-effect="non-scaling-stroke" pointer-events="none"/>';
			}
		}
		$svg .= '</g>';
	}
	// Layer lists only; the shapes load from this site's REST route when someone picks a layer.
	$has_layers   = array();
	$tax_meta     = array();
	$streets_meta = array();
	$lots_meta    = array();
	foreach ( $views as $st => $v ) {
		$dist = blts_districts( $st );
		if ( $dist ) {
			foreach ( (array) $dist['layers'] as $lk => $layer ) {
				if ( array_key_exists( $lk, BLTS_DISTRICT_FIELDS ) && ! empty( $layer['features'] ) ) {
					$has_layers[ $st ][ $lk ] = $layer['label'];
				}
			}
		}
		foreach ( array_keys( $v['counties'] ) as $cname ) {
			$cid = $st . '-' . preg_replace( '/[^a-z0-9]+/', '-', $cname );
			$tx  = blts_taxing( $cid );
			if ( $tx ) {
				$tax_meta[ $st ][ $cname ] = blts_tax_meta( $tx );
			}
			$li = BLTS_SHOW_LOTS ? blts_lots( $cid, 'index' ) : null;
			if ( $li && 'lots-index/1' === ( $li['format'] ?? '' ) ) {
				$lots_meta[ $st . '|' . $cname ] = array( 'g' => (float) $li['grid'], 'bbox' => array_map( 'floatval', (array) $li['bbox'] ), 'tiles' => array_values( (array) $li['tiles'] ), 'lookup' => esc_url_raw( (string) ( $li['lookup'] ?? '' ) ), 'year' => (int) ( $li['year'] ?? 0 ) );
			}
			$si = blts_streets( $cid, 'index' );
			if ( $si && 'streets-index/1' === ( $si['format'] ?? '' ) ) {
				$streets_meta[ $st . '|' . $cname ] = array( 'g' => (float) $si['grid'], 'bbox' => array_map( 'floatval', (array) $si['bbox'] ), 'tiles' => array_values( (array) $si['tiles'] ) );
			}
		}
	}
	$svg .= '<g class="layers"></g><g class="lots"></g><g class="streets"></g>';
	if ( $focus ) {
		$svg .= '<path class="place" d="' . esc_attr( $focus['d'] ) . '" fill="none" stroke="#D4A017" stroke-width="2.5" pointer-events="none" vector-effect="non-scaling-stroke"/>';
	}
	// 0.49.0: state capital stars, under the member dots (James, 2026-12-30).
	$stars_on = ! empty( $opts['capitals'] ) && function_exists( 'blts_capital_stars_svg' );
	if ( $stars_on ) {
		$svg .= blts_capital_stars_svg();
	}
	// 0.51.0 (James): on a county view, the county seat, city halls and school district offices.
	$local_key = $focus && '' !== $focus['county'] && function_exists( 'blts_local_stars_svg' ) ? $focus['st'] . '|' . $focus['county'] : '';
	if ( $local_key ) {
		$svg .= blts_local_stars_svg( $local_key );
	}
	$list = '';
	foreach ( $r['pins'] as $pin ) {
		list( $st, $county ) = explode( '|', $pin['key'] );
		$label = ucwords( $county ) . ', ' . $st;
		$n     = count( $pin['names'] );
		$say   = array(); // the list under the map says the same thing in words
		$show  = array();
		if ( $names ) {
			foreach ( $pin['names'] as $cs ) {
				$show[] = array( $dots[ $cs ], $cs . ': ' . $dots[ $cs ]['text'] );
				$say[]  = $cs . ' (' . $dots[ $cs ]['text'] . ')';
			}
		} elseif ( $n ) {
			$say[]  = $n . ( 1 === $n ? ' team member' : ' team members' );
			$show[] = array( array( 'kind' => 'count', 'n' => $n ), end( $say ) );
		}
		$wn = $white[ $pin['key'] ] ?? 0;
		if ( $wn ) {
			$say[]  = $wn . ( 1 === $wn ? ' website user' : ' website users' ) . ' not on a team yet';
			$show[] = array( array( 'kind' => 'white', 'n' => $wn ), end( $say ) );
		}
		foreach ( $show as &$sh ) {
			$sh[1] = $label . '. ' . $sh[1];
		}
		unset( $sh );
		$svg  .= blts_dot_cluster( $pin['x'], $pin['y'], $show );
		$list .= '<li>' . esc_html( $label . ': ' . implode( ', ', $say ) ) . '</li>';
	}
	$svg .= '</svg>';

	// Pickers: Country -> State / province -> County / parish. Only places that have members are listed.
	$bar  = '<div class="maptools" data-map="' . esc_attr( $id ) . '">';
	$bar .= '<label>Country <select class="pick-nat"><option value="US">United States</option></select></label>';
	$bar .= '<label>State / province <select class="pick-st"><option value="">All</option>';
	foreach ( $views as $st => $v ) {
		$bar .= '<option value="' . esc_attr( $st ) . '">' . esc_html( $v['name'] . ( $v['n'] ? ' (' . $v['n'] . ')' : '' ) ) . '</option>';
	}
	$bar .= '</select></label><label>County / parish <select class="pick-cty" disabled><option value="">All</option></select></label>';
	$bar .= '<label>Districts <select class="pick-dl" disabled><option value="">None</option></select></label>';
	$bar .= '<span class="layers"><b>Key</b> Filled blue: members there &middot; Gold stripes: property taxes mapped &middot; Gold dots: being mapped</span>';
	// 0.52.1 (James): street and lot boxes show only where that data exists (Riverside has stars but no streets or lots yet).
	$bar .= '<span class="layers"><b>Layers</b> <span class="lay-str"><label class="chk"><input type="checkbox" class="show-streets" checked> Streets</label>';
	$bar .= '<label class="chk"><input type="checkbox" class="show-names" checked> Street names</label></span>';
	$bar .= $lots_meta ? '<span class="lay-lot"><label class="chk"><input type="checkbox" class="show-lots"> Lots</label><label class="chk"><input type="checkbox" class="cmp-lots"> Compare lots</label></span>' : '';
	$bar .= ( $home_mode && $tax_meta ) ? '<label class="chk"><input type="checkbox" class="show-tax"> Property taxes</label>' : '';
	$bar .= '</span>';
	if ( $home_mode ) {
		$bar .= BLTS_ADDRESS_FIND ? '<span class="homebar"><input type="text" class="h-addr" placeholder="Street address, like 123 Main St" autocomplete="off" aria-label="Street address"><button type="button" class="tab h-find">Find</button><button type="button" class="tab h-save" disabled>Save</button><span class="h-list"></span></span>' : '';
		$bar .= '<span class="homebar"><button type="button" class="tab h-set">Set my home</button><button type="button" class="tab h-go">My home</button><button type="button" class="tab h-tax">Who taxes my home</button><button type="button" class="tab h-forget">Forget</button>'
			. '<label class="chk"><input type="checkbox" class="h-cell"' . ( ! empty( $opts['cell'] ) ? ' checked' : '' ) . '> Open on my neighborhood on my other devices</label></span>';
	}
	$bar .= '<span class="zoom"><button type="button" class="tab z-in" aria-label="Zoom in">+</button><button type="button" class="tab z-out" aria-label="Zoom out">−</button><button type="button" class="tab z-reset">Reset</button></span></div>';
	$data = wp_json_encode( $views );
	$dl   = wp_json_encode( (object) $has_layers );
	$js   = '<script>(function(){var V=' . $data . ',F=' . wp_json_encode( $focus ? array( 'st' => $focus['st'], 'c' => $focus['county'], 'box' => $focus['box'] ) : null ) . ',svg=document.getElementById("' . $id . '"),bar=document.querySelector("[data-map=' . $id . ']");if(!svg||!bar)return;'
		. 'var LOTS=' . wp_json_encode( (object) $lots_meta ) . ',STR=' . wp_json_encode( (object) $streets_meta ) . ',API=' . wp_json_encode( esc_url_raw( rest_url( 'blts/v1/layer' ) ) ) . ',NONCE=' . wp_json_encode( is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '' ) . ',TX=' . wp_json_encode( (object) $tax_meta ) . ',D=' . $dl . ',sS=bar.querySelector(".pick-st"),sC=bar.querySelector(".pick-cty"),sN=bar.querySelector(".pick-nat"),sD=bar.querySelector(".pick-dl");'
		. 'function fillD(){var keep=sD.value;sD.innerHTML="<option value=\\"\\">None</option>";var L=sS.value?(D[sS.value]||{}):null,T=sS.value?(TX[sS.value]||{}):{};if(!L||(!Object.keys(L).length&&!Object.keys(T).length)){sD.disabled=true;return}sD.disabled=false;Object.keys(L).forEach(function(k){var o=document.createElement("option");o.value=k;o.textContent=L[k];sD.appendChild(o)});'
		. 'Object.keys(T).forEach(function(c){if(sC.value&&sC.value!==c)return;Object.keys(T[c].layers).forEach(function(k){var o=document.createElement("option");o.value="tx|"+c+"|"+k;o.textContent="Taxing: "+T[c].layers[k]+" ("+c.replace(/\\b\\w/g,function(m){return m.toUpperCase()})+")";sD.appendChild(o)})});'
		. 'if([].some.call(sD.options,function(o){return o.value===keep}))sD.value=keep}'
		. 'function fillC(){sC.innerHTML="<option value=\"\">All</option>";if(!sS.value){sC.disabled=true;return}sC.disabled=false;var c=V[sS.value].counties;Object.keys(c).sort().forEach(function(k){var o=document.createElement("option");o.value=k;o.textContent=c[k].name;sC.appendChild(o)})}'
		. 'function box(b,pad){var w=b[2]-b[0],h=b[3]-b[1],p=Math.max(w,h)*pad;return [b[0]-p,b[1]-p,w+2*p,h+2*p]}'
		. 'var cur=[0,0,975,610],base=cur,onTap=null,hm=null;'
		. 'function dots(){var px=cur[2]/(svg.getBoundingClientRect().width||975),z=sD.value?0.7:1,off=cur[2]<10,P=[].map.call(svg.querySelectorAll(".mdot"),function(g){var f=function(a){return parseFloat(g.getAttribute("data-"+a))};return {g:g,x:f("x")/px+f("dx")*z,y:f("y")/px+f("dy")*z}}),need=20*z;'
		// Nudge touching dots apart, so neighbors in different counties do not cover each other.
		. 'if(!off&&P.length<250)for(var t=0,mv=true;t<40&&mv;t++){mv=false;for(var i=0;i<P.length;i++)for(var j=i+1;j<P.length;j++){var dx=P[j].x-P[i].x,dy=P[j].y-P[i].y,d=Math.sqrt(dx*dx+dy*dy);if(d>=need-0.2)continue;if(d<0.01){dx=1;dy=0;d=1}var m=(need-Math.min(d,need))/2;P[i].x-=dx/d*m;P[i].y-=dy/d*m;P[j].x+=dx/d*m;P[j].y+=dy/d*m;mv=true}}'
		. 'P.forEach(function(p){p.g.setAttribute("transform","translate("+p.x*px+" "+p.y*px+") scale("+z*px+")");p.g.style.display=off?"none":""})}'
		. 'if(window.ResizeObserver)new ResizeObserver(function(){dots()}).observe(svg);'
		. 'function setVB(v){cur=v;svg.setAttribute("viewBox",v.join(" "));svg.querySelectorAll(".msh").forEach(function(p){p.style.display=v[2]<3.5?"none":""});var k=v[2]/975,dim=!!sD.value;dots();svg.querySelectorAll(".dlab").forEach(function(t){t.setAttribute("font-size",11*k)});if(typeof streets==="function")streets();if(typeof lots==="function")lots();if(hm){hm.setAttribute("r",6*k);hm.setAttribute("stroke-width",2.5*k)}if(typeof selDraw==="function")selDraw();layVis()}'
		. 'function layVis(){var x1=cur[0]+cur[2],y1=cur[1]+cur[3],hit=function(M){return Object.keys(M).some(function(k){var b=M[k].bbox;return !(b[2]<cur[0]||b[0]>x1||b[3]<cur[1]||b[1]>y1)})};[[".lay-str",STR],[".lay-lot",LOTS]].forEach(function(a){var e=bar.querySelector(a[0]);if(e)e.style.display=hit(a[1])?"":"none"})}'
		. 'function pt(cx,cy){var r=svg.getBoundingClientRect();return [cur[0]+(cx-r.left)/r.width*cur[2],cur[1]+(cy-r.top)/r.height*cur[3]]}'
		. 'function zoomAt(f,p){var w=Math.min(975*1.5,Math.max(0.02,cur[2]*f)),h=w*cur[3]/cur[2];p=p||[cur[0]+cur[2]/2,cur[1]+cur[3]/2];setVB([p[0]-(p[0]-cur[0])*w/cur[2],p[1]-(p[1]-cur[1])*h/cur[3],w,h])}'
		. 'bar.querySelector(".z-in").onclick=function(){zoomAt(0.6)};bar.querySelector(".z-out").onclick=function(){zoomAt(1/0.6)};bar.querySelector(".z-reset").onclick=function(){setVB(base)};'
		. 'svg.addEventListener("wheel",function(e){e.preventDefault();zoomAt(e.deltaY<0?0.8:1.25,pt(e.clientX,e.clientY))},{passive:false});'
		. 'var drag=null;svg.addEventListener("pointerdown",function(e){if(e.pointerType==="touch")return;drag={x:e.clientX,y:e.clientY,v:cur.slice()};svg.setPointerCapture(e.pointerId);svg.style.cursor="grabbing"});'
		. 'svg.addEventListener("pointermove",function(e){if(!drag)return;var r=svg.getBoundingClientRect();setVB([drag.v[0]-(e.clientX-drag.x)/r.width*drag.v[2],drag.v[1]-(e.clientY-drag.y)/r.height*drag.v[3],drag.v[2],drag.v[3]])});'
		. 'svg.addEventListener("pointerup",function(e){var moved=drag&&Math.abs(e.clientX-drag.x)+Math.abs(e.clientY-drag.y)>4;drag=null;svg.style.cursor="grab";if(!moved){if(onTap&&!(typeof cmpBox!=="undefined"&&cmpBox&&cmpBox.checked)&&onTap(e.clientX,e.clientY))return;spot(e.clientX,e.clientY)}});'
		. 'var out=document.getElementById("' . $id . '-spot");'
		. 'function esc(t){return String(t).replace(/[<>"]/g,function(c){return {"<":"&lt;",">":"&gt;","\\"":"&quot;"}[c]})}'
		. 'function spot(cx,cy){var p=pt(cx,cy);if(cmpBox&&cmpBox.checked)cmpClick(p);else spotAt(p)}'
		. 'function spotAt(p0){if(!out)return;var L0=lotAt(new DOMPoint(p0[0],p0[1]));if(L0&&L0.getAttribute("data-t")){caLot(L0,p0);return}if(!Object.keys(TX).length)return;var pend=[];Object.keys(TX).forEach(function(st){Object.keys(TX[st]).forEach(function(c){var q="kind=tax&st="+st+"&county="+encodeURIComponent(c);if(LOADED[q]!==true)pend.push(q)})});if(pend.length){out.innerHTML="<p class=\\"muted\\">Loading taxing districts…</p>";var left=pend.length;pend.forEach(function(q){load(q,function(){if(--left===0)spotAt(p0)})});return}var p=p0,P=new DOMPoint(p[0],p[1]),hit=null;'
		. 'svg.querySelectorAll(".tx").forEach(function(g){var rows=[],inCity=false;g.querySelectorAll("path[data-layer]").forEach(function(el){if(el.isPointInFill(P)){rows.push(el);if(el.getAttribute("data-layer")==="city")inCity=true}});if(rows.length)hit={g:g,rows:rows,inCity:inCity}});'
		. 'if(!hit){out.innerHTML="<p class=\\"muted\\">Click inside a county with taxing district data (Sedgwick County, KS) to see every government taxing that spot.</p>";return}'
		. 'var k=hit.g.getAttribute("data-key").split("|"),M=TX[k[0]][k[1]],tot=0,lot=lotAt(P),isHome=!!(lot&&typeof home!=="undefined"&&home&&lot.isPointInFill(new DOMPoint(home[0],home[1]))),AS=lot?parseFloat(lot.getAttribute("data-s")||"0"):0,usd=function(n){return "$"+Math.round(n).toLocaleString("en-US")},dol=function(m){return AS>0?"<td>"+usd(m*AS/1000)+"</td>":""},h="";'
		. 'if(lot){var CL={R:"Residential",C:"Commercial",V:"Vacant",E:"Exempt",A:"Agricultural",I:"Industrial"},cl=lot.getAttribute("data-c")||"",ap=parseFloat(lot.getAttribute("data-v")||"0");SEL=lot;SELP=p0;selDraw();h+="<div class=\\"lotcard\\"><b>"+(isHome?"Your lot":"Selected lot")+" · parcel "+esc(lot.getAttribute("data-pin")||"")+"</b><div>"+(lot.getAttribute("data-a")?esc(lot.getAttribute("data-a"))+" acres · ":"")+esc(CL[cl]||cl)+(ap?" · Appraised "+usd(ap):"")+(AS?" · Assessed "+usd(AS):"")+"</div>"+(ap&&!AS?"<div class=\\"muted\\">No assessed value: exempt or not taxed.</div>":"")+"</div>"}'
		. 'h+="<h4>Who taxes this spot ("+esc(M.year)+" levies"+(AS>0?", estimated tax for this lot":", in mills")+")</h4><table><tr><th>Government</th><th>Mills</th>"+(AS>0?"<th>Est. tax</th>":"")+"</tr>";'
		. 'M.countywide.forEach(function(c){tot+=c.mills;h+="<tr><td>"+esc(c.name)+"</td><td>"+c.mills.toFixed(3)+"</td>"+dol(c.mills)+"</tr>"});'
		. 'hit.rows.forEach(function(el){var L=el.getAttribute("data-layer"),m=el.getAttribute("data-mills"),cm=el.getAttribute("data-cm"),lab=M.layers[L]||L,txt;if((L==="township"||L==="recreation")&&hit.inCity&&cm!==""){m=cm;lab+=L==="township"?" (city share)":" (not levied inside cities)"}'
		. 'if(m===""){txt=L==="recreation"?"in school total":"no levy";h+="<tr><td>"+esc(el.getAttribute("data-name"))+" <span class=\\"muted\\">"+esc(lab)+"</span></td><td>"+txt+"</td>"+(AS>0?"<td></td>":"")+"</tr>"}else{m=parseFloat(m);tot+=m;h+="<tr><td>"+esc(el.getAttribute("data-name"))+" <span class=\\"muted\\">"+esc(lab)+"</span></td><td>"+m.toFixed(3)+"</td>"+dol(m)+"</tr>"}});'
		. 'var sp=lot?parseFloat(lot.getAttribute("data-sp")||"0"):0,sw=lot?parseFloat(lot.getAttribute("data-sw")||"0"):0,extra=0,exm=0;if(AS>0&&lot&&lot.getAttribute("data-c")==="R"){hit.rows.forEach(function(el){var g=parseFloat(el.getAttribute("data-g20")||"0");if(el.getAttribute("data-layer")==="unsd"&&g>0){var apv=parseFloat(lot.getAttribute("data-v")||"0");exm=Math.min(apv,75000)*0.115*g/1000}});if(exm>0){extra-=exm;h+="<tr><td>Residential school exemption <span class=\"muted\">first $75,000 of value, 20-mill school levy (K.S.A. 79-201x)</span></td><td></td><td>−"+usd(exm)+"</td></tr>"}}if(AS>0){if(sp){extra+=sp;h+="<tr><td>Special assessments</td><td></td><td>"+usd(sp)+"</td></tr>"}if(sw){extra+=sw;h+="<tr><td>Solid waste fee</td><td></td><td>"+usd(sw)+"</td></tr>"}}'
		. 'h+="<tr><th>Total</th><th>"+tot.toFixed(3)+"</th>"+(AS>0?"<th>"+usd(tot*AS/1000+extra)+"</th>":"")+"</tr></table><p class=\\"muted\\">One mill is $1 of tax per $1,000 of assessed value."+(AS>0?" Estimate: the County assessed value × "+esc(M.year)+" mills, plus specials and fees"+(exm>0?", less the $75,000 residential exemption from the 20-mill school levy":"")+". Other credits and refunds are not applied. If the County value is from an earlier year than the levies, the estimate can be off.":" Tick Lots and click a lot to see its estimated tax.")+" This data was pulled from the best available online sources and may not match county records. Your tax statement is the final word. Sources: <a href=\\""+esc(M.source)+"\\" target=\\"_blank\\" rel=\\"noopener\\">County Clerk levy sheet</a>"+(lot?"; County appraisal values (My Local Taxes)":"")+".</p>";out.innerHTML=h}'
		// 0.53.0 (James): California lots (Riverside pilot). Assessed value x the 1% general levy (Cal. Const. Art. XIII A, Sec. 1); voter-approved rates by tax rate area come later.
		. 'function caLot(lot,p0){SEL=lot;SELP=p0;selDraw();var usd=function(n){return "$"+Math.round(n).toLocaleString("en-US")},AS=parseFloat(lot.getAttribute("data-s")||"0"),t=lot.getAttribute("data-t")||"",a=lot.getAttribute("data-a"),h="<div class=\\"lotcard\\"><b>Selected lot · parcel "+esc(lot.getAttribute("data-pin")||"")+"</b><div>"+(a?esc(a)+" acres · ":"")+(AS?"Assessed "+usd(AS)+" (land + structures)":"No assessed value: exempt or not taxed")+(t?" · Tax rate area "+esc(t):"")+"</div></div>";'
		. 'h+="<h4>Estimated property tax for this lot (California)</h4><table><tr><th>Levy</th><th>Rate</th><th>Est. tax</th></tr><tr><td>General levy (Prop 13, Cal. Const. Art. XIII A)</td><td>1%</td><td>"+(AS?usd(AS*0.01):"")+"</td></tr><tr><td>Voter-approved rates for tax rate area "+esc(t)+" <span class=\\"muted\\">bonds and other debt</span></td><td colspan=\\"2\\">not added yet</td></tr></table>";'
		. 'h+="<p class=\\"muted\\">Estimate: the County assessed value × the 1% general levy only. Not yet included: voter-approved rates for this tax rate area, special assessments and fixed charges, and the $7,000 homeowners\' exemption. Data from the Riverside County Assessor parcel layer; it may not match county records. Your tax bill is the final word.</p>";out.innerHTML=h}'
		. 'function lotAt(P){if(!ltRoot||ltRoot.style.display==="none")return null;var f=null;ltRoot.querySelectorAll(".ltt path").forEach(function(el){if(!f&&el.isPointInFill(P))f=el});return f}'
		. 'var SVGNS="http://www.w3.org/2000/svg",selG=document.createElementNS(SVGNS,"g"),SEL=null,SELP=null,CMP=[],cmpBox=bar.querySelector(".cmp-lots");selG.setAttribute("class","selg");selG.setAttribute("pointer-events","none");svg.appendChild(selG);'
		. 'function lotCtr(el){var b=el.getBBox();return [b.x+b.width/2,b.y+b.height/2]}'
		. 'function selDraw(){if(!selG)return;selG.innerHTML="";if(selG.nextSibling)svg.appendChild(selG);if(!ltRoot||ltRoot.style.display==="none")return;var k=cur[2]/(svg.getBoundingClientRect().width||975),on=cmpBox&&cmpBox.checked,list=on?CMP.map(function(c){return c.lot}):(SEL?[SEL]:[]);list.forEach(function(el,i){var c=el.cloneNode(false);c.removeAttribute("class");c.setAttribute("fill","rgba(255,255,255,0.10)");c.setAttribute("stroke","#ffffff");c.setAttribute("stroke-width","3");c.setAttribute("stroke-dasharray","8 5");c.setAttribute("vector-effect","non-scaling-stroke");selG.appendChild(c);var ct=lotCtr(el),pin=document.createElementNS(SVGNS,"circle");pin.setAttribute("cx",ct[0]);pin.setAttribute("cy",ct[1]);pin.setAttribute("r",(on?10:6)*k);pin.setAttribute("fill","#ffffff");pin.setAttribute("stroke","#0f1a30");pin.setAttribute("stroke-width","2");pin.setAttribute("vector-effect","non-scaling-stroke");selG.appendChild(pin);if(on){var t=document.createElementNS(SVGNS,"text");t.setAttribute("x",ct[0]);t.setAttribute("y",ct[1]);t.setAttribute("dy",4.5*k);t.setAttribute("text-anchor","middle");t.setAttribute("font-size",13*k);t.setAttribute("font-weight","bold");t.setAttribute("fill","#0f1a30");t.textContent=String(i+1);selG.appendChild(t)}})}'
		. 'function ensureTax(cb){var pend=[];Object.keys(TX).forEach(function(st){Object.keys(TX[st]).forEach(function(c){var q="kind=tax&st="+st+"&county="+encodeURIComponent(c);if(LOADED[q]!==true)pend.push(q)})});if(!pend.length){cb();return}if(out)out.innerHTML="<p class=\"muted\">Loading taxing districts…</p>";var left=pend.length;pend.forEach(function(q){load(q,function(){if(--left===0)cb()})})}'
		. 'function calcAt(p,lot){var P=new DOMPoint(p[0],p[1]),hit=null;svg.querySelectorAll(".tx").forEach(function(g){var rows=[],inCity=false;g.querySelectorAll("path[data-layer]").forEach(function(el){if(el.isPointInFill(P)){rows.push(el);if(el.getAttribute("data-layer")==="city")inCity=true}});if(rows.length)hit={g:g,rows:rows,inCity:inCity}});if(!hit)return null;var k=hit.g.getAttribute("data-key").split("|"),M=TX[k[0]][k[1]],R=[];M.countywide.forEach(function(c){R.push({key:"cw|"+c.name,name:c.name,lab:"",mills:c.mills})});hit.rows.forEach(function(el){var L=el.getAttribute("data-layer"),m=el.getAttribute("data-mills"),cm=el.getAttribute("data-cm"),lab=M.layers[L]||L;if((L==="township"||L==="recreation")&&hit.inCity&&cm!==""){m=cm;lab+=L==="township"?" (city share)":" (not inside cities)"}if(m==="")return;R.push({key:L+"|"+el.getAttribute("data-name"),name:el.getAttribute("data-name"),lab:lab,mills:parseFloat(m),g20:parseFloat(el.getAttribute("data-g20")||"0"),L:L})});var AS=parseFloat(lot.getAttribute("data-s")||"0"),ap=parseFloat(lot.getAttribute("data-v")||"0"),cl=lot.getAttribute("data-c")||"",exm=0;if(cl==="R"&&AS>0){R.forEach(function(r){if(r.L==="unsd"&&r.g20>0)exm=Math.min(ap,75000)*0.115*r.g20/1000})}var mills=0;R.forEach(function(r){mills+=r.mills});var sp=parseFloat(lot.getAttribute("data-sp")||"0"),sw=parseFloat(lot.getAttribute("data-sw")||"0");return {M:M,R:R,AS:AS,ap:ap,cl:cl,exm:exm,sp:sp,sw:sw,mills:mills,total:AS>0?mills*AS/1000-exm+sp+sw:0,pin:lot.getAttribute("data-pin")||"",acres:lot.getAttribute("data-a")||""}}'
		. 'function cmpClick(p){if(!ltRoot||ltRoot.style.display==="none"){if(out)out.innerHTML="<p class=\"muted\">Tick Lots and zoom in to your neighborhood, then click lots to compare.</p>";return}ensureTax(function(){var lot=lotAt(new DOMPoint(p[0],p[1]));if(!lot){cmpRender();return}var i=-1;CMP.forEach(function(c,j){if(c.lot===lot)i=j});if(i>=0)CMP.splice(i,1);else if(CMP.length<6)CMP.push({lot:lot,p:p});selDraw();cmpRender()})}'
		. 'function cmpRender(){if(!out)return;if(!CMP.length){out.innerHTML="<p class=\"muted\">Compare lots is on: click up to 6 lots to compare them side by side. Click a numbered lot again to remove it.</p>";return}var usd=function(n){return "$"+Math.round(n).toLocaleString("en-US")},CL={R:"Residential",C:"Commercial",V:"Vacant",E:"Exempt",A:"Agricultural",I:"Industrial"},C=CMP.map(function(c){return calcAt(c.p,c.lot)}),keys=[],names={},yr="";C.forEach(function(c){if(!c)return;yr=c.M.year;c.R.forEach(function(r){if(keys.indexOf(r.key)<0){keys.push(r.key);names[r.key]=r}})});'
		. 'var row=function(lab,f,cls){return "<tr"+(cls?" class=\""+cls+"\"":"")+"><td>"+lab+"</td>"+C.map(function(c){return "<td>"+(c?f(c):"")+"</td>"}).join("")+"</tr>"};'
		. 'var h="<h4>Compare lots ("+esc(yr)+" levies, estimated tax)</h4><div class=\"cmpwrap\"><table><tr><th></th>"+C.map(function(c,i){return "<th>"+(i+1)+"<br><span class=\"muted\">"+esc(c?c.pin:"")+"</span></th>"}).join("")+"</tr>";'
		. 'h+=row("Class",function(c){return esc(CL[c.cl]||c.cl)})+row("Acres",function(c){return esc(c.acres)})+row("Appraised",function(c){return c.ap?usd(c.ap):""})+row("Assessed",function(c){return c.AS?usd(c.AS):"exempt"});'
		. 'keys.forEach(function(k){h+=row(esc(names[k].name)+" <span class=\"muted\">"+esc(names[k].lab)+"</span>",function(c){var r=null;c.R.forEach(function(x){if(x.key===k)r=x});return r?(c.AS>0?usd(r.mills*c.AS/1000):"0"):"—"})});'
		. 'h+=row("Residential school exemption",function(c){return c.exm>0?"−"+usd(c.exm):""})+row("Specials",function(c){return c.sp?usd(c.sp):""})+row("Solid waste fee",function(c){return c.sw?usd(c.sw):""});'
		. 'h+=row("<b>Total</b>",function(c){return "<b>"+(c.AS>0?usd(c.total):"$0")+"</b>"},"tot")+row("Total mills",function(c){return c.mills.toFixed(3)})+row("Tax per $1,000 of appraised value",function(c){return c.ap&&c.AS>0?"$"+(c.total/c.ap*1000).toFixed(2):""});'
		. 'h+="</table></div><p class=\"muted\">— means that government does not tax that lot. Estimates: County assessed value × mills, less the $75,000 residential school exemption, plus specials and fees. This data was pulled from the best available online sources and may not match county records. Your tax statement is the final word.</p>";out.innerHTML=h}'
		. 'if(cmpBox)cmpBox.onchange=function(){if(cmpBox.checked){CMP=SEL&&SELP?[{lot:SEL,p:SELP}]:[];if(CMP.length)ensureTax(cmpRender);else cmpRender()}else{CMP=[];if(out)out.innerHTML="";if(SEL&&SELP)spotAt(SELP)}selDraw()};'
		. 'var pinch=null;function mid(t){return [(t[0].clientX+t[1].clientX)/2,(t[0].clientY+t[1].clientY)/2]}function dist(t){return Math.hypot(t[0].clientX-t[1].clientX,t[0].clientY-t[1].clientY)}'
		. 'svg.addEventListener("touchstart",function(e){if(e.touches.length===2){e.preventDefault();pinch={d:dist(e.touches),m:mid(e.touches)}}},{passive:false});'
		. 'svg.addEventListener("touchmove",function(e){if(pinch&&e.touches.length===2){e.preventDefault();var d=dist(e.touches),m=mid(e.touches),r=svg.getBoundingClientRect();setVB([cur[0]-(m[0]-pinch.m[0])/r.width*cur[2],cur[1]-(m[1]-pinch.m[1])/r.height*cur[3],cur[2],cur[3]]);zoomAt(pinch.d/d,pt(m[0],m[1]));pinch={d:d,m:m}}},{passive:false});'
		. 'svg.addEventListener("touchend",function(e){if(e.touches.length<2)pinch=null});svg.style.cursor="grab";'
		. 'var LOADED={},layerRoot=svg.querySelector(".layers");'
		. 'function load(q,done){if(LOADED[q]===true){done();return}if(LOADED[q]){LOADED[q].push(done);return}LOADED[q]=[done];var h={};if(NONCE)h["X-WP-Nonce"]=NONCE;fetch(API+(API.indexOf("?")<0?"?":"&")+q,{headers:h,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){var g=document.createElementNS("http://www.w3.org/2000/svg","g");g.innerHTML=j.svg||"";var root=q.indexOf("kind=streets")===0?stRoot:(q.indexOf("kind=lots")===0?ltRoot:layerRoot);while(g.firstChild)root.appendChild(g.firstChild);var cbs=LOADED[q];LOADED[q]=true;cbs.forEach(function(f){f()})}).catch(function(){LOADED[q]=null})}'
		. 'var stRoot=svg.querySelector(".streets"),stBox=bar.querySelector(".show-streets"),stT=null;'
		. 'var nmBox=bar.querySelector(".show-names"),stLab=document.createElementNS("http://www.w3.org/2000/svg","g"),stN=0;stLab.setAttribute("class","stl");stLab.setAttribute("pointer-events","none");svg.appendChild(stLab);'
		. 'function stVis(){var w=cur[2],close=w<0.3;stRoot.querySelectorAll(".stt").forEach(function(g){g.style.display=w<3.5?"":"none";g.setAttribute("stroke-width",close?"3":"0.7");g.setAttribute("opacity",close?"1":"0.75");g.setAttribute("stroke",close?"#cfdaf2":"#9fb0d3")});stRoot.querySelectorAll(".stm").forEach(function(g){g.style.display=w<30?"":"none";g.setAttribute("stroke-width",close?"4":"1.6")});names()}'
		. 'function names(){stLab.innerHTML="";var w=cur[2];if(!(nmBox&&nmBox.checked&&stBox&&stBox.checked&&w<0.3))return;var k=w/(svg.getBoundingClientRect().width||975),fs=12*k,seen={},n=0,x0=cur[0],y0=cur[1],x1=x0+cur[2],y1=y0+cur[3];'
		. 'stRoot.querySelectorAll("path").forEach(function(pth){if(n>=120)return;var t=pth.querySelector("title"),nm=t?t.textContent:"";if(!nm||seen[nm])return;var b;try{b=pth.getBBox()}catch(e){return}if(b.x>x1||b.x+b.width<x0||b.y>y1||b.y+b.height<y0)return;var L=pth.getTotalLength();if(L<fs*nm.length*0.6)return;seen[nm]=1;n++;'
		. 'if(!pth.id)pth.id="blts-st-"+(++stN);var tx=document.createElementNS("http://www.w3.org/2000/svg","text");tx.setAttribute("font-size",fs);tx.setAttribute("fill","#ffffff");tx.setAttribute("stroke","#0f1a30");tx.setAttribute("stroke-width",fs*0.25);tx.setAttribute("paint-order","stroke");tx.setAttribute("font-weight","600");tx.setAttribute("dy",fs*0.35);'
		. 'var tp=document.createElementNS("http://www.w3.org/2000/svg","textPath");tp.setAttribute("href","#"+pth.id);tp.setAttribute("startOffset","50%");tp.setAttribute("text-anchor","middle");tp.textContent=nm;tx.appendChild(tp);stLab.appendChild(tx)})}'
		. 'if(nmBox)nmBox.onchange=function(){names();if(typeof saveLayers==="function")saveLayers()};'
		. 'function stGet(q){if(LOADED[q]!==true)load(q,stVis)}'
		. 'function streets(){clearTimeout(stT);stT=setTimeout(function(){var on=stBox&&stBox.checked;stRoot.style.display=on?"":"none";if(!on)return;var w=cur[2],x0=cur[0],y0=cur[1],x1=x0+cur[2],y1=y0+cur[3];stVis();'
		. 'Object.keys(STR).forEach(function(key){var S=STR[key],b=S.bbox;if(b[2]<x0||b[0]>x1||b[3]<y0||b[1]>y1)return;var k=key.split("|"),base="kind=streets&st="+k[0]+"&county="+encodeURIComponent(k[1])+"&part=";'
		. 'if(w<30)stGet(base+"major");if(w<3.5){var g=S.g;for(var i=Math.floor(x0/g);i<=Math.floor(x1/g);i++)for(var j=Math.floor(y0/g);j<=Math.floor(y1/g);j++){var t=i+"_"+j;if(S.tiles.indexOf(t)>=0)stGet(base+"t/"+t)}}})},120)}'
		. 'if(stBox)stBox.onchange=function(){streets();names();if(typeof saveLayers==="function")saveLayers()};'
		. 'var ltRoot=svg.querySelector(".lots"),ltBox=bar.querySelector(".show-lots"),ltNote=document.getElementById("' . $id . '-lots");'
		. 'function lots(){var on=ltBox&&ltBox.checked,w=cur[2],x0=cur[0],y0=cur[1],x1=x0+cur[2],y1=y0+cur[3],show=on&&w<1;ltRoot.style.display=show?"":"none";if(ltNote)ltNote.style.display=show?"":"none";if(!show)return;'
		. 'Object.keys(LOTS).forEach(function(key){var S=LOTS[key],b=S.bbox;if(b[2]<x0||b[0]>x1||b[3]<y0||b[1]>y1)return;var k=key.split("|"),base="kind=lots&st="+k[0]+"&county="+encodeURIComponent(k[1])+"&part=",g=S.g;'
		. 'for(var i=Math.floor(x0/g)-1;i<=Math.floor(x1/g);i++)for(var j=Math.floor(y0/g)-1;j<=Math.floor(y1/g);j++){var t=i+"_"+j,q=base+"t/"+t;if(S.tiles.indexOf(t)>=0&&LOADED[q]!==true)load(q,function(){if(typeof myLot==="function")myLot()})}});if(typeof myLot==="function")myLot()}'
		. 'if(ltBox)ltBox.onchange=function(){lots();if(typeof saveLayers==="function")saveLayers()};'
		. 'function need(){if(!sS.value||!sD.value)return null;if(sD.value.indexOf("tx|")===0)return "kind=tax&st="+sS.value+"&county="+encodeURIComponent(sD.value.split("|")[1]);return "kind=dist&st="+sS.value+"&layer="+sD.value}'
		. 'function show(){var q=need();if(q&&LOADED[q]!==true){load(q,show)}var vb=[0,0,975,610];svg.querySelectorAll(".cty,.dl").forEach(function(g){g.style.display="none"});'
		. 'if(sS.value){var s=V[sS.value],g=svg.querySelector(".cty[data-st="+sS.value+"]");if(g)g.style.display="";vb=sC.value?box(s.counties[sC.value].bbox,0.6):box(s.bbox,0.08);if(F&&F.st===sS.value&&F.c===sC.value)vb=box(F.box,0.08)}'
		. 'svg.querySelectorAll(".txl").forEach(function(g){g.style.visibility="hidden"});'
		. 'if(sS.value&&sD.value){if(sD.value.indexOf("tx|")===0){var q=sD.value.split("|"),gt=svg.querySelector(".tx[data-key=\\""+sS.value+"|"+q[1]+"\\"] .txl[data-layer="+q[2]+"]");if(gt)gt.style.visibility="visible";if(!sC.value&&V[sS.value].counties[q[1]]){vb=box(V[sS.value].counties[q[1]].bbox,0.15)}}else{var gd=svg.querySelector(".dl[data-st="+sS.value+"][data-layer="+sD.value+"]");if(gd)gd.style.display=""}}'
		. 'base=vb;setVB(vb);if(typeof txApply==="function")txApply()}'
		. 'sN.onchange=function(){sS.value="";fillC();fillD();show()};sS.onchange=function(){fillC();fillD();show()};sC.onchange=function(){fillD();show()};sD.onchange=show;if(F)sS.value=F.st;fillC();if(F&&F.c)sC.value=F.c;fillD();show()})();</script>';
	if ( $home_mode ) {
		$js = substr( $js, 0, -strlen( '})();</script>' ) );
		$js .= ';var HK="blts_home_v1",home=null,CELL=' . wp_json_encode( $opts['cell'] ?? null ) . ',HAPI=' . wp_json_encode( esc_url_raw( rest_url( 'blts/v1/home-cell' ) ) ) . ',HN=' . wp_json_encode( wp_create_nonce( 'wp_rest' ) ) . ';'
			. 'try{home=JSON.parse(localStorage.getItem(HK))}catch(e){}'
			. 'var hmsg=document.getElementById("' . $id . '-home");function say(t){if(hmsg)hmsg.textContent=t}'
			. 'function mark(){if(typeof myLot==="function")setTimeout(myLot,0);if(!home){if(hm){hm.remove();hm=null}return}if(!hm){hm=document.createElementNS("http://www.w3.org/2000/svg","circle");hm.setAttribute("fill","#ffffff");hm.setAttribute("stroke","#D4A017");hm.innerHTML="<title>My home (saved only on this device)</title>";svg.appendChild(hm)}hm.setAttribute("cx",home[0]);hm.setAttribute("cy",home[1]);setVB(cur)}'
			. 'function goHome(p,keep){if(!keep)quiet();var s=0.0287,r=cur[3]/cur[2],w=r>=1?s:s/r,h=w*r;setVB([p[0]-w/2,p[1]-h/2,w,h])}'
			. 'var LK="blts_layers_v1",txBox=bar.querySelector(".show-tax"),lotCard=document.getElementById("' . $id . '-lotcard"),txOn=false;'
			. 'function here(){return (typeof pend!=="undefined"&&pend)?pend:home}'
			. 'function saveLayers(){try{localStorage.setItem(LK,JSON.stringify({s:stBox?stBox.checked:1,n:nmBox?nmBox.checked:1,l:ltBox?ltBox.checked:0,t:txBox?txBox.checked:0}))}catch(e){}}'
			. 'function quiet(){if(ltBox&&ltBox.checked){ltBox.checked=false;lots()}if(txBox&&txBox.checked){txBox.checked=false;taxSet(false)}if(sD.value){sD.value="";show()}if(stBox&&!stBox.checked){stBox.checked=true;streets()}if(lotCard)lotCard.innerHTML=""}'
			. 'function myLot(){var old=ltRoot.querySelector(".mylot");if(old)old.remove();if(lotCard)lotCard.innerHTML="";var p=here();if(!p||!ltBox||!ltBox.checked)return;var P=new DOMPoint(p[0],p[1]),hit=null;ltRoot.querySelectorAll(".ltt path").forEach(function(el){if(!hit&&el.isPointInFill(P))hit=el});if(!hit)return;'
			. 'var c=hit.cloneNode(true);c.setAttribute("class","mylot");c.setAttribute("fill","rgba(212,160,23,0.18)");c.setAttribute("stroke","#D4A017");c.setAttribute("stroke-width","4");ltRoot.appendChild(c);'
			. 'if(lotCard){var t=hit.querySelector("title"),txt=t?t.textContent:"",lk="";Object.keys(LOTS).forEach(function(key){if(LOTS[key].lookup)lk=LOTS[key].lookup});lotCard.innerHTML="";var b=document.createElement("div");b.className="lotcard";var h=document.createElement("b");h.textContent="Your lot";b.appendChild(h);var s1=document.createElement("div");s1.textContent=txt;b.appendChild(s1);if(lk){var a=document.createElement("a");a.href=lk;a.target="_blank";a.rel="noopener";a.textContent="Look up this lot on the County property tax site";b.appendChild(a)}lotCard.appendChild(b)}}'
			. 'function txApply(){if(!txOn)return;svg.querySelectorAll(".tx .txl[data-layer=city],.tx .txl[data-layer=unsd]").forEach(function(g){g.style.visibility="visible"})}'
			. 'function taxSet(on){txOn=on;if(!on){svg.querySelectorAll(".txl").forEach(function(g){g.style.visibility="hidden"});if(out)out.innerHTML="";if(sD.value)show();return}var p=here();var pend2=[];Object.keys(TX).forEach(function(st){Object.keys(TX[st]).forEach(function(c){var q="kind=tax&st="+st+"&county="+encodeURIComponent(c);if(LOADED[q]!==true)pend2.push(q)})});'
			. 'var go=function(){txApply();if(p)spotAt(p);else say("Set your home first to see who taxes it.")};if(!pend2.length){go();return}var left=pend2.length;pend2.forEach(function(q){load(q,function(){if(--left===0)go()})})}'
			. 'if(txBox)txBox.onchange=function(){taxSet(txBox.checked);saveLayers()};'
			. 'try{var LS=JSON.parse(localStorage.getItem(LK)||"null");if(LS){if(stBox)stBox.checked=!!LS.s;if(nmBox)nmBox.checked=!!LS.n;if(ltBox)ltBox.checked=!!LS.l;if(txBox&&LS.t){txBox.checked=true;setTimeout(function(){taxSet(true)},0)}streets();lots()}}catch(e){}'
			. 'function saveCell(on){var b={};if(on&&home){b.x=home[0];b.y=home[1]}else{b.clear=1}fetch(HAPI,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":HN},credentials:"same-origin",body:JSON.stringify(b)}).then(function(r){return r.json()}).then(function(j){CELL=j.cell||null})}'
			. 'var GAPI=' . wp_json_encode( esc_url_raw( rest_url( 'blts/v1/geocode' ) ) ) . ',pend=null,pm=null,addr=bar.querySelector(".h-addr"),hlist=bar.querySelector(".h-list"),hsave=bar.querySelector(".h-save");'
			. 'function pmark(){if(!pend){if(pm){pm.remove();pm=null}return}if(!pm){pm=document.createElementNS("http://www.w3.org/2000/svg","circle");pm.setAttribute("fill","none");pm.setAttribute("stroke","#D4A017");pm.setAttribute("vector-effect","non-scaling-stroke");pm.setAttribute("stroke-width","3");svg.appendChild(pm)}pm.setAttribute("cx",pend[0]);pm.setAttribute("cy",pend[1]);pm.setAttribute("r",9*cur[2]/975)}'
			. 'function choose(p){pend=p;hsave.disabled=false;goHome(p);pmark();say("Is the gold ring on your house? Tap the map to move it, then press Save. The address is not kept anywhere.");onTap=function(cx,cy){pend=pt(cx,cy);pmark();myLot();return true}}'
			. 'if(addr)bar.querySelector(".h-find").onclick=function(){var a=(addr.value||"").trim();if(a.length<6){say("Type your street address, city and state.");return}say("Looking up…");hlist.innerHTML="";'
			. 'fetch(GAPI,{method:"POST",headers:{"Content-Type":"application/json","X-WP-Nonce":HN},credentials:"same-origin",body:JSON.stringify({address:a})}).then(function(r){return r.json()}).then(function(j){var m=(j&&j.matches)||[];if(!m.length){say((j&&j.message)||"No match. Check the spelling, or use Set my home and tap your house.");if(j&&j.needzip&&hmsg){var a=document.createElement("a");a.href=j.needzip;a.textContent=" Add my ZIP code";hmsg.appendChild(a)}return}'
			. 'if(m.length===1){choose(m[0].p);return}say("Pick your address:");m.forEach(function(x){var b=document.createElement("button");b.type="button";b.className="tab";b.textContent=x.label;b.onclick=function(){hlist.innerHTML="";choose(x.p)};hlist.appendChild(b)})}).catch(function(){say("The address lookup is not answering. Use Set my home and tap your house.")})};'
			. 'if(hsave)hsave.onclick=function(){if(!pend)return;home=[Math.round(pend[0]*1e4)/1e4,Math.round(pend[1]*1e4)/1e4];try{localStorage.setItem(HK,JSON.stringify(home))}catch(e){}pend=null;pmark();onTap=null;addr.value="";hlist.innerHTML="";hsave.disabled=true;mark();say("Home saved on this device only. The address was not kept.");if(cellBox&&cellBox.checked)saveCell(true)};'
			. 'var cellBox=bar.querySelector(".h-cell");if(cellBox)cellBox.onchange=function(){saveCell(cellBox.checked);say(cellBox.checked?"Saved a rough 1 km square on the site for your other devices. Your exact home stays on this device.":"Removed the rough square from the site.")};'
			. 'bar.querySelector(".h-set").onclick=function(){say("Tap your home on the map. It is saved only on this device.");onTap=function(cx,cy){var p=pt(cx,cy);home=[Math.round(p[0]*1e4)/1e4,Math.round(p[1]*1e4)/1e4];try{localStorage.setItem(HK,JSON.stringify(home))}catch(e){}onTap=null;mark();say("Home saved on this device only. The website does not receive it.");if(cellBox&&cellBox.checked)saveCell(true);return true}};'
			. 'bar.querySelector(".h-go").onclick=function(){if(home)goHome(home);else if(CELL)goHome(CELL);else say("Set your home first.")};'
			. 'bar.querySelector(".h-tax").onclick=function(){if(home){spotAt(home)}else say("Set your home first; the tax table is worked out here on your device.")};'
			. 'bar.querySelector(".h-forget").onclick=function(){try{localStorage.removeItem(HK)}catch(e){}home=null;mark();if(cellBox){cellBox.checked=false}saveCell(false);say("Home removed from this device and from the site.")};'
			. 'mark();if(home)goHome(home,1);else if(CELL)goHome(CELL,1);else say("Tip: use Set my home, then tap your house. It stays on this device only.");'
			. '})();</script>';
	}
	$note = $r['unplaced'] ? '<p class="muted">' . (int) $r['unplaced'] . ' member(s) not on the map yet' . ( $names ? ' (no "County, State" in My Districts)' : '' ) . '.</p>' : '';
	if ( ! $names ) {
		$note .= '<p class="muted">Pins sit at county centers and show counts only. Members sign in to see call signs.</p>';
	}
	$lots_note = '';
	foreach ( $lots_meta as $lm ) {
		$lots_note = '<p class="muted" id="' . esc_attr( $id ) . '-lots" style="display:none">Lots come from the County\'s public tax roll: parcel number, acres, class, appraised and assessed value. No owner names or addresses. Click a lot for its estimated tax; for the official record, search its PIN on the <a href="' . esc_url( $lm['lookup'] ) . '" target="_blank" rel="noopener">County property tax site</a>.</p>';
		break;
	}
	$spot = $tax_meta ? '<div class="spot" id="' . esc_attr( $id ) . '-spot"><p class="muted">Tip: click any spot in a county with taxing data (Sedgwick County, KS) to see every government taxing it and the total mills.</p></div>' : '';
	$hmsg = $home_mode ? '<p class="muted" id="' . esc_attr( $id ) . '-home"></p><div id="' . esc_attr( $id ) . '-lotcard"></div>' : '';
	return $bar . $hmsg . $svg . blts_dot_legend( $names, (bool) $white ) . ( $stars_on ? blts_star_legend() : '' ) . ( $local_key ? blts_local_list_html( $local_key ) : '' ) . $lots_note . $spot . $js . ( $list ? '<ul>' . $list . '</ul>' : '' ) . $note;
}

/**
 * Seats filled: the members synced into the team's group (the roster on the site).
 * Falls back to the onboarding list in the team's activity feed when the group isn't there.
 */
function blts_team_seats( $slug, $a ) {
	$gid = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $slug ) : 0;
	if ( $gid && function_exists( 'groups_get_total_member_count' ) ) {
		return (int) groups_get_total_member_count( $gid );
	}
	return count( (array) ( $a['onboarding'] ?? array() ) );
}

/** One team block. $full: signed-in view. */
function blts_team_html( $team, $full, $events_limit = 10 ) {
	$a     = blts_activity( $team['slug'] );
	$seats = blts_team_seats( $team['slug'], $a );
	$h     = '<div class="card"><h3>' . esc_html( $team['name'] ) . '</h3>';
	$h    .= '<p class="muted">' . esc_html( ucfirst( $team['level'] ) . ( $team['place'] ? ' · ' . $team['place'] : '' ) ) . ' · ' . (int) $seats . ' of ' . BLTS_SEAT_CAP . ' seats filled</p>';
	if ( $team['goal'] ) {
		$h .= '<p>' . esc_html( $team['goal'] ) . '</p>';
	}
	foreach ( $team['topics'] as $tp ) {
		$h .= '<span class="tag">' . esc_html( $tp ) . '</span>';
	}
	if ( ! $full ) {
		$counts = (array) ( $a['counts'] ?? array() );
		$total  = array_sum( array_map( 'intval', $counts ) );
		$h     .= '<p>' . (int) $total . ' team actions in the last 90 days. <a href="' . esc_url( 'https://github.com/' . $team['repo'] ) . '" target="_blank" rel="noopener">See the work on GitHub</a>.</p>';
		return $h . '</div>';
	}
	$h .= '<h4>Onboarding</h4>' . blts_onboarding_html( (array) ( $a['onboarding'] ?? array() ) );
	$h .= '<h4>Activity</h4>' . blts_events_html( $a['events'] ?? array(), $events_limit );
	$h .= '<p class="muted">Updated ' . esc_html( (string) ( $a['updated'] ?? '' ) ) . ' from <a href="' . esc_url( 'https://github.com/' . $team['repo'] ) . '" target="_blank" rel="noopener">GitHub</a>. Work happens there; this page is read-only.</p>';
	$h .= blts_refresh_button( $team['slug'] );
	return $h . '</div>';
}

function blts_logins( $team ) {
	return wp_list_pluck( (array) ( blts_activity( $team['slug'] )['onboarding'] ?? array() ), 'login' );
}

/** [blts_registry]: the national team registry. */
/* ---------- Team page: Our Story, icon bar, status chart ---------- */

const BLTS_PROMPT_BASE = 'https://raw.githubusercontent.com/RuntimeRepublic/Team-Registry/main/prompts/';

/** A copy box with a one-line breadcrumb prompt for the member's own AI. */
function blts_prompt_box( $file, $label ) {
	$line = 'Read ' . BLTS_PROMPT_BASE . $file . ' and follow the AI Guide in it. Lead me one step at a time.';
	return '<div class="prompt"><div class="muted">' . esc_html( $label ) . ': paste this into your AI (Claude, ChatGPT or Grok), do the work, then come back and click Refresh from GitHub.</div>'
		. '<textarea readonly rows="3" onclick="this.select()">' . esc_textarea( $line ) . '</textarea>'
		. '<button type="button" class="copy" onclick="var t=this.previousElementSibling;t.select();navigator.clipboard&&navigator.clipboard.writeText(t.value);this.textContent=\'Copied\'">Copy</button></div>';
}

function blts_story_html( $x ) {
	if ( empty( $x['story'] ) ) {
		return '<details class="story"><summary>Our Story</summary><p class="muted">This team has not written its story yet.</p></details>';
	}
	$h = '<details class="story"><summary>Our Story</summary>';
	foreach ( $x['story'] as $para ) {
		$h .= '<p>' . esc_html( $para ) . '</p>';
	}
	return $h . '</details>';
}

/** Now-vs-target bars (navy = now, gold = target) and the current/future flow strip. No red or green. */
function blts_state_html( $x ) {
	$st = $x['state'] ?? null;
	if ( ! $st || empty( $st['measures'] ) ) {
		return '<p class="muted">No current and future state yet.</p>';
	}
	$h = '<div class="chart">';
	foreach ( $st['measures'] as $m ) {
		$pct = blts_pct( $m['now'], $m['target'] );
		$now = null === $m['now'] ? 'not checked yet' : ( $m['now'] + 0 );
		$h  .= '<div class="row"><div class="lbl">' . esc_html( $m['name'] ) . '</div>'
			. '<div class="track"><div class="fill" style="width:' . (int) $pct . '%"></div></div>'
			. '<div class="nums">Now <b>' . esc_html( (string) $now ) . '</b> → Target <b>' . esc_html( (string) ( $m['target'] + 0 ) ) . '</b>' . ( $m['by'] ? ' by ' . esc_html( $m['by'] ) : '' ) . ' (' . (int) $pct . '%)</div></div>';
	}
	$h .= '</div>';
	$flow = $st['flow'] ?? array();
	foreach ( array( 'current' => 'Current state', 'future' => 'Future state' ) as $k => $label ) {
		if ( ! empty( $flow[ $k ] ) ) {
			$h .= '<div class="flow"><span class="flab">' . esc_html( $label ) . '</span>';
			foreach ( $flow[ $k ] as $i => $step ) {
				$h .= ( $i ? '<span class="arr">→</span>' : '' ) . '<span class="step ' . esc_attr( $k ) . '">' . esc_html( $step ) . '</span>';
			}
			$h .= '</div>';
		}
	}
	return $h . ( $st['as_of'] ? '<p class="muted">As of ' . esc_html( $st['as_of'] ) . '</p>' : '' );
}

function blts_calendar_html( $x ) {
	if ( empty( $x['calendar'] ) ) {
		return '<p class="muted">No upcoming dates.</p>';
	}
	$h = '<table><tr><th>Date</th><th>What</th></tr>';
	foreach ( $x['calendar'] as $e ) {
		$t  = esc_html( $e['title'] );
		$h .= '<tr><td>' . esc_html( $e['date'] . ( $e['time'] ? ' ' . $e['time'] : '' ) ) . '</td><td>' . ( $e['link'] ? '<a href="' . esc_url( $e['link'] ) . '" target="_blank" rel="noopener">' . $t . '</a>' : $t ) . '</td></tr>';
	}
	return $h . '</table>';
}

function blts_ideas_html( $x ) {
	if ( empty( $x['ideas'] ) ) {
		return '<p class="muted">No ideas yet. Start one below.</p>';
	}
	$h = '<table><tr><th>Idea</th><th>By</th><th>Votes</th><th>Replies</th></tr>';
	foreach ( $x['ideas'] as $i ) {
		$t  = esc_html( $i['title'] );
		$h .= '<tr><td>' . ( $i['url'] ? '<a href="' . esc_url( $i['url'] ) . '" target="_blank" rel="noopener">' . $t . '</a>' : $t ) . '</td><td>' . esc_html( blts_who( $i['login'] ) ) . '</td><td>' . (int) $i['votes'] . '</td><td>' . (int) $i['replies'] . '</td></tr>';
	}
	return $h . '</table>';
}

function blts_filter_events( $events, $types ) {
	return array_values( array_filter( (array) $events, function ( $e ) use ( $types ) {
		return in_array( $e['type'] ?? '', $types, true );
	} ) );
}

/** The full team page: header, Our Story, icon bar and panels. Signed-in members only. */
function blts_team_page_html( $team, $teams ) {
	$a      = blts_activity( $team['slug'] );
	$x      = blts_extras_for( $team['slug'] );
	$ev     = (array) ( $a['events'] ?? array() );
	$seats  = blts_team_seats( $team['slug'], $a );
	$id     = 'blts-' . $team['slug'];
	$days   = null !== $x['days_left'] ? ( $x['days_left'] >= 0 ? $x['days_left'] . ' days left' : 'Deadline passed' ) : '';
	$h  = '<div class="card"><h3>' . esc_html( $team['name'] ) . '</h3>';
	$h .= '<p class="muted">' . esc_html( ucfirst( $team['level'] ) . ( $team['place'] ? ' · ' . $team['place'] : '' ) ) . ' · ' . (int) $seats . ' of ' . BLTS_SEAT_CAP . ' seats' . ( $days ? ' · ' . esc_html( $days ) : '' ) . '</p>';
	if ( $team['goal'] ) {
		$h .= '<p><b>Goal:</b> ' . esc_html( $team['goal'] ) . '</p>';
	}
	$h .= blts_story_html( $x ) . blts_prompt_box( 'our-story.md', 'Write or update Our Story' ) . '</div>';

	$tabs = array(
		'status'   => array( 'Status', blts_state_html( $x ) . blts_prompt_box( 'state.md', 'Update current and future state' ) ),
		'members'  => array( 'Members', blts_members_html( $team, (array) ( $a['onboarding'] ?? array() ) ) . '<h4>Team map</h4>' . blts_map_html( array(), blts_is_team_member( get_current_user_id() ) || current_user_can( 'manage_options' ), array( 'team' => $team, 'uids' => blts_group_team_uids( $team['slug'] ), 'white' => true ) ) ),
		'action'   => array( 'Action', blts_events_html( blts_filter_events( $ev, array( 'action-card', 'letter-card', 'action-vote' ) ), 15 ) ),
		'ideas'    => array( 'Ideas', blts_ideas_html( $x ) . blts_prompt_box( 'brainstorm.md', 'Start a brainstorm' ) ),
		'drafts'   => array( 'Drafts', function_exists( 'blts_drafts_tab_html' ) ? blts_drafts_tab_html( $team ) : '' ), // 0.57.0
		'vote'     => array( 'Vote', function_exists( 'blts_vote_tab_html' ) ? blts_vote_tab_html( $team ) : '' ), // 0.55.0
		'news'     => array( 'News', blts_events_html( blts_filter_events( $ev, array( 'news' ) ), 15 ) . blts_prompt_box( 'news-item.md', 'Post a newspaper item' ) ),
		'newsletter' => array( 'Newsletter', function_exists( 'blts_nl_tab_html' ) ? blts_nl_tab_html( $team ) : '' ), // 0.61.0
		'calendar' => array( 'Calendar', blts_calendar_html( $x ) . blts_prompt_box( 'calendar-date.md', 'Add a calendar date' ) ),
		'log'      => array( 'Log', blts_events_html( blts_log_events( $ev, $x['work'] ?? array() ), 40 ) . blts_prompt_box( 'first-job.md', 'New here? Do your first job (15 minutes)' ) . blts_prompt_box( 'my-week.md', 'See what counts this week and log it' ) ),
	);
	$h .= '<div class="card teamtabs" style="scroll-margin-top:120px"><div class="iconbar" role="tablist">';
	$first = true;
	foreach ( $tabs as $k => $t ) {
		$h    .= '<button type="button" role="tab" class="tab' . ( $first ? ' on' : '' ) . '" data-panel="' . esc_attr( $id . '-' . $k ) . '" onclick="var b=this.parentNode;b.querySelectorAll(\'.tab\').forEach(function(x){x.classList.remove(\'on\')});this.classList.add(\'on\');b.parentNode.querySelectorAll(\'.panel\').forEach(function(p){p.hidden=true});document.getElementById(this.dataset.panel).hidden=false">' . esc_html( $t[0] ) . '</button>';
		$first = false;
	}
	$h    .= '</div>';
	$first = true;
	foreach ( $tabs as $k => $t ) {
		$h    .= '<div class="panel" id="' . esc_attr( $id . '-' . $k ) . '"' . ( $first ? '' : ' hidden' ) . '>' . $t[1] . '</div>';
		$first = false;
	}
	$h .= '<p class="muted">Updated ' . esc_html( (string) ( $a['updated'] ?? '' ) ) . ' from <a href="' . esc_url( 'https://github.com/' . $team['repo'] ) . '" target="_blank" rel="noopener">GitHub</a>. Vote, comment on drafts and approve the newsletter right here; the rest of the work happens on GitHub and in your AI.</p>';
	$h .= blts_refresh_button( $team['slug'] ) . '</div>';
	// Each tab has its own address, such as .../#log, so an AI or a teammate can link straight to it (0.42.0, from PR #43).
	$h .= '<script>(function(){var c=document.querySelector(".teamtabs");if(!c)return;var id=' . wp_json_encode( $id . '-' ) . ',T=[].slice.call(c.querySelectorAll(".iconbar .tab")),F=c.querySelectorAll("form"),f=F[F.length-1];'
		. 'function name(b){return b.getAttribute("data-panel").slice(id.length)}function mark(n){if(f)f.setAttribute("action",location.pathname+location.search+"#"+n)}'
		. 'function open(jump){var n=location.hash.slice(1),b=T.filter(function(x){return name(x)===n})[0];if(!b)return;b.click();if(jump)c.scrollIntoView()}'
		. 'T.forEach(function(b){b.addEventListener("click",function(){mark(name(b));if(location.hash!=="#"+name(b))history.replaceState(null,"","#"+name(b))})});'
		. 'var moved=false;["wheel","touchmove","keydown","mousedown"].forEach(function(e){window.addEventListener(e,function(){moved=true},{once:true,passive:true})});'
		. 'open(true);window.addEventListener("load",function(){if(!moved)open(true)});window.addEventListener("hashchange",function(){open(true)})})();</script>';

	$similar = blts_similar_slugs( $team, array_values( $teams ) );
	if ( $similar ) {
		$h .= '<details class="story similar"><summary>Similar teams (' . count( $similar ) . ')</summary><p class="muted">Teams that share a topic or a place with this one. Check their work before starting something new, so two teams don\'t do the same job.</p><ul>';
		foreach ( $similar as $s ) {
			$o  = $teams[ $s ];
			$h .= '<li><a href="' . esc_url( home_url( '/groups/' . $o['slug'] . '/' ) ) . '">' . esc_html( $o['name'] ) . '</a>' . ( $o['place'] ? ' · ' . esc_html( $o['place'] ) : '' )
				. ' · <a href="' . esc_url( 'https://github.com/' . $o['repo'] ) . '" target="_blank" rel="noopener">See its work on GitHub</a></li>';
		}
		$h .= '</ul></details>';
	}
	return $h;
}

function blts_page_css() {
	return '<style>.blts svg.doti{width:22px;height:22px;background:none;border-radius:0;vertical-align:middle;display:inline-block}.blts .dotkey{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:12px;color:#e8edf7;margin:8px 0}.blts .dotkey span{white-space:nowrap}.blts .maptools .layers{display:flex;flex-wrap:wrap;gap:4px 12px;align-items:center;width:100%;color:#e8edf7}.blts .maptools .layers b{color:#D4A017}.blts .cmpwrap{overflow-x:auto}.blts .cmpwrap table td,.blts .cmpwrap table th{white-space:nowrap}.blts .cmpwrap tr.tot td{border-top:2px solid #D4A017}.blts .lotcard{background:#0f1a30;border:1px solid #D4A017;border-radius:10px;padding:8px 12px;margin:6px 0;color:#e8edf7;font-size:14px}.blts .lotcard b{color:#D4A017;display:block}.blts .lotcard a{color:#D4A017;text-decoration:underline}.blts details.story{background:#0f1a30;border:1px solid #33497a;border-radius:10px;padding:8px 12px;margin:8px 0}.blts details.similar a{color:#D4A017;text-decoration:underline}.blts details.story summary{cursor:pointer;color:#D4A017;font-weight:bold}.blts .iconbar{display:flex;flex-wrap:wrap;gap:6px;background:#0f1a30;border:1px solid #33497a;border-radius:10px;padding:6px;margin-bottom:10px}.blts button.tab{background:transparent!important;color:#fff!important;border:0!important;box-shadow:none!important;border-radius:8px!important;padding:6px 12px!important;cursor:pointer;font-weight:bold!important}.blts button.tab.on{background:#D4A017!important;color:#0f1a30!important}.blts button.copy,.blts form button{background:#D4A017!important;color:#0f1a30!important;border:0!important;border-radius:8px!important;padding:5px 12px!important;font-weight:bold!important}.blts .prompt{background:#0f1a30;border:1px dashed #4a6396;border-radius:10px;padding:8px;margin:10px 0}.blts .prompt textarea{width:100%;background:#1b2a4a;color:#fff;border:1px solid #33497a;border-radius:6px;font-size:12px;padding:6px;margin:4px 0}.blts .copy{background:#D4A017;color:#0f1a30;border:0;border-radius:6px;padding:4px 10px;font-weight:bold;cursor:pointer}.blts .chart .row{margin:8px 0}.blts .chart .lbl{font-weight:bold}.blts .chart .track{background:#D4A017;border-radius:6px;height:16px;overflow:hidden;opacity:.9}.blts .chart .fill{background:#22365e;height:100%;border-right:2px solid #fff}.blts .chart .nums{font-size:12px;color:#cfd8ea}.blts .flow{display:flex;flex-wrap:wrap;align-items:center;gap:4px;margin:8px 0}.blts .flab{font-weight:bold;color:#D4A017;min-width:110px}.blts .step{border-radius:6px;padding:3px 8px;font-size:12px}.blts .step.current{background:#22365e;border:1px solid #4a6396}.blts .step.future{background:#D4A017;color:#0f1a30}.blts .arr{color:#a9b8d6}.blts .maptools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;background:#0f1a30;border:1px solid #33497a;border-radius:10px;padding:6px;margin-bottom:8px}.blts .maptools label{font-size:12px;color:#a9b8d6;display:flex;flex-direction:column;gap:2px}.blts .maptools select{background:#1b2a4a!important;color:#fff!important;border:1px solid #33497a!important;border-radius:6px!important;padding:4px!important;min-width:140px}.blts .maptools select[disabled]{opacity:.5}.blts .maptools .zoom{display:flex;gap:4px;margin-left:auto;align-self:flex-end}.blts .maptools .zoom button{background:#22365e!important;color:#fff!important;border:1px solid #4a6396!important;min-width:34px}.blts svg[id^=bltsmap]{touch-action:pan-y;user-select:none}.blts .maptools .homebar{display:flex;flex-wrap:wrap;gap:4px;align-items:center;width:100%}.blts .maptools .homebar .h-addr{flex:1;min-width:200px;background:#1b2a4a!important;color:#fff!important;border:1px solid #33497a!important;border-radius:6px!important;padding:6px!important}.blts .maptools .homebar .h-list{display:flex;flex-direction:column;gap:4px;width:100%}.blts .maptools .homebar button[disabled]{opacity:.5}.blts .maptools .homebar button{background:#22365e!important;color:#fff!important;border:1px solid #4a6396!important}.blts .maptools .chk{flex-direction:row;align-items:center;gap:4px;align-self:flex-end;color:#fff;font-size:13px}</style>';
}

/** [blts_registry]: the national team registry. */
add_shortcode( 'blts_registry', function () {
	$teams = blts_teams();
	$full  = is_user_logged_in() && blts_is_team_member( get_current_user_id() );
	$h     = blts_css() . blts_page_css() . '<div class="blts">';
	$h    .= function_exists( 'blts_registry_counties_html' ) ? blts_registry_counties_html() : ''; // 0.41.1
	if ( ! $full ) {
		$h .= '<p class="muted">Team members see call signs, onboarding and activity. Everyone else sees counts only. <a href="' . esc_url( home_url( '/groups/' . BLTS_MAL_SLUG . '/' ) ) . '">How to join a team</a>.</p>';
	}
	foreach ( $teams as $team ) {
		$x  = blts_extras_for( $team['slug'] );
		$h .= '<div class="card">' . substr( blts_team_html( $team, false ), strlen( '<div class="card">' ) );
		$h  = substr( $h, 0, -6 ) . blts_story_html( $x ) . '<h4>Current and future state</h4>' . blts_state_html( $x );
		if ( $full ) {
			$h .= '<p><a href="' . esc_url( home_url( '/groups/' . $team['slug'] . '/' ) ) . '">Open the team page</a> (team members)</p>';
		}
		$h         .= '</div>';
	}
	$h .= '<div class="card"><h3>Members by county</h3>' . blts_map_html( array(), $full, array( 'uids' => blts_team_member_uids(), 'white' => true ) ) . '</div>';
	return $h . '</div>';
} );

/* On a team's own group page (members only, since groups are private). */
add_action( 'bp_before_group_home_content', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'bp_get_current_group_slug' ) ) {
		return;
	}
	$teams = blts_teams();
	$slug  = bp_get_current_group_slug();
	if ( ! isset( $teams[ $slug ] ) ) {
		return;
	}
	echo blts_css() . blts_page_css() . '<div class="blts">' . blts_team_page_html( $teams[ $slug ], $teams ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
} );


/* ---------- Map layers served on demand (keeps the page small) ---------- */

/** Every placed member: array( user id, call sign or '', county key ). */
function blts_map_members() {
	$out = array();
	$map = blts_callsigns();
	foreach ( blts_linked_users() as $uid => $login ) {
		$key = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
		if ( $key ) {
			$out[] = array( $uid, $map[ $login ] ?? '', $key );
		}
	}
	return $out;
}

function blts_tax_meta( $tx ) {
	$m = array( 'year' => (string) ( $tx['levies']['year'] ?? '' ), 'source' => (string) ( $tx['levies']['source'] ?? '' ), 'countywide' => array(), 'layers' => array() );
	foreach ( (array) ( $tx['levies']['countywide'] ?? array() ) as $cw ) {
		$m['countywide'][] = array( 'name' => (string) $cw['name'], 'mills' => (float) $cw['mills'] );
	}
	foreach ( (array) ( $tx['shapes']['layers'] ?? array() ) as $lk => $layer ) {
		if ( ! empty( $layer['features'] ) ) {
			$m['layers'][ $lk ] = (string) $layer['label'];
		}
	}
	return $m;
}

/** SVG for one Census district layer in one state, with member counts (call signs when $names). */
function blts_dist_svg( $st, $lk, $names ) {
	$dist  = blts_districts( $st );
	$layer = $dist['layers'][ $lk ] ?? null;
	if ( ! $layer || ! array_key_exists( $lk, BLTS_DISTRICT_FIELDS ) ) {
		return '';
	}
	$who = array();
	foreach ( blts_map_members() as $u ) {
		if ( 0 !== strpos( $u[2], $st . '|' ) ) {
			continue;
		}
		$code = blts_district_code( $lk, blts_field_value( BLTS_DISTRICT_FIELDS[ $lk ], $u[0] ) );
		if ( null !== $code ) {
			$who[ $code ][] = $u[1];
		}
	}
	$svg = '<g class="dl" data-st="' . esc_attr( $st ) . '" data-layer="' . esc_attr( $lk ) . '">';
	foreach ( $layer['features'] as $f ) {
		$code  = 'unsd' === $lk ? (string) ( $f['num'] ?? '' ) : (string) $f['id'];
		$list2 = $who[ $code ] ?? array();
		$n     = count( $list2 );
		$tip   = $layer['label'] . ' ' . $f['name'] . ': ' . ( $n ? ( $names ? implode( ', ', $list2 ) : $n . ( 1 === $n ? ' member' : ' members' ) ) : 'no members yet' );
		$short = 'unsd' === $lk ? ( $f['num'] ?? '' ) : (string) (int) $f['id'];
		$svg  .= '<path d="' . esc_attr( $f['d'] ) . '" fill="' . ( $n ? 'rgba(212,160,23,0.35)' : 'rgba(0,0,0,0)' ) . '" stroke="#D4A017" stroke-width="1" vector-effect="non-scaling-stroke"><title>' . esc_html( $tip ) . '</title></path>';
		$svg  .= '<text class="dlab" x="' . esc_attr( $f['c'][0] ) . '" y="' . esc_attr( $f['c'][1] ) . '" text-anchor="middle" fill="#ffffff" font-size="1" font-weight="bold" pointer-events="none">' . esc_html( $short . ( $n ? ' · ' . $n : '' ) ) . '</text>';
	}
	return $svg . '</g>';
}

/** SVG for all taxing layers of one county (hidden; the dropdown shows one, a click sums them all). */
function blts_tax_svg( $st, $cname ) {
	$tx = blts_taxing( $st . '-' . preg_replace( '/[^a-z0-9]+/', '-', $cname ) );
	if ( ! $tx ) {
		return '';
	}
	$meta = blts_tax_meta( $tx );
	$lv   = (array) ( $tx['levies']['layers'] ?? array() );
	$svg  = '<g class="tx" data-key="' . esc_attr( $st . '|' . $cname ) . '">';
	foreach ( (array) ( $tx['shapes']['layers'] ?? array() ) as $lk => $layer ) {
		if ( empty( $layer['features'] ) ) {
			continue;
		}
		$svg .= '<g class="txl" data-layer="' . esc_attr( $lk ) . '" style="visibility:hidden">';
		foreach ( $layer['features'] as $f ) {
			$row   = $lv[ $lk ][ $f['id'] ] ?? null;
			$mills = ( is_array( $row ) && isset( $row['mills'] ) && is_numeric( $row['mills'] ) ) ? (float) $row['mills'] : null;
			$cm    = ( is_array( $row ) && isset( $row['city_mills'] ) ) ? (float) $row['city_mills'] : '';
			$tip   = $f['name'] . ' (' . $layer['label'] . '): ' . ( null === $mills ? ( 'recreation' === $lk ? 'levy included in the school district total' : 'no ' . $meta['year'] . ' levy on the County Clerk sheet' ) : number_format( $mills, 3 ) . ' mills' );
			$svg  .= '<path d="' . esc_attr( $f['d'] ) . '" data-layer="' . esc_attr( $lk ) . '" data-name="' . esc_attr( $f['name'] ) . '" data-mills="' . esc_attr( null === $mills ? '' : (string) $mills ) . '" data-cm="' . esc_attr( (string) $cm ) . '"' . ( is_array( $row ) && isset( $row['general_20'] ) && is_numeric( $row['general_20'] ) ? ' data-g20="' . esc_attr( (string) (float) $row['general_20'] ) . '"' : '' ) . ' fill="rgba(212,160,23,0.18)" stroke="#D4A017" stroke-width="1" vector-effect="non-scaling-stroke"><title>' . esc_html( $tip ) . '</title></path>';
			if ( null !== $mills ) {
				$svg .= '<text class="dlab" x="' . esc_attr( $f['c'][0] ) . '" y="' . esc_attr( $f['c'][1] ) . '" text-anchor="middle" fill="#ffffff" font-size="1" font-weight="bold" pointer-events="none">' . esc_html( number_format( $mills, 3 ) ) . '</text>';
			}
		}
		$svg .= '</g>';
	}
	return $svg . '</g>';
}

/** SVG for one street file: main roads brighter and thicker, local streets thin. Names show on hover. */
function blts_streets_svg( $id, $part ) {
	$d = blts_streets( $id, $part );
	if ( ! $d || 'streets/1' !== ( $d['format'] ?? '' ) ) {
		return '';
	}
	$major = 'major' === $part;
	$svg   = '<g class="' . ( $major ? 'stm' : 'stt' ) . '" fill="none" stroke="' . ( $major ? '#e8eefc' : '#9fb0d3' ) . '" stroke-width="' . ( $major ? '1.6' : '0.7' ) . '" stroke-linecap="round" opacity="' . ( $major ? '0.9' : '0.75' ) . '">';
	foreach ( (array) ( $d['roads'] ?? array() ) as $r ) {
		$dd = (string) ( $r['d'] ?? '' );
		if ( ! preg_match( '/^[ML0-9.,\-]+$/', $dd ) ) {
			continue;
		}
		$svg .= '<path d="' . esc_attr( $dd ) . '" vector-effect="non-scaling-stroke"><title>' . esc_html( (string) ( $r['n'] ?? '' ) ) . '</title></path>';
	}
	return $svg . '</g>';
}

/** SVG for one lot tile: thin outlines; PIN and acres on hover. */
function blts_lots_svg( $id, $part ) {
	if ( 'index' === $part ) {
		return '';
	}
	$d = blts_lots( $id, $part );
	if ( ! $d || 'lots/1' !== ( $d['format'] ?? '' ) ) {
		return '';
	}
	$svg = '<g class="ltt" fill="rgba(255,255,255,0.02)" stroke="#c9b37a" stroke-width="0.5" opacity="0.85">';
	foreach ( (array) ( $d['lots'] ?? array() ) as $l ) {
		$dd = (string) ( $l['d'] ?? '' );
		if ( ! preg_match( '/^[MLlz0-9.,\-]+$/', $dd ) ) {
			continue;
		}
		$pin  = preg_replace( '/[^A-Za-z0-9-]/', '', (string) ( $l['p'] ?? '' ) );
		$v    = isset( $l['v'] ) && is_numeric( $l['v'] ) ? (int) $l['v'] : null;
		$asd  = ! $v && isset( $l['s'] ) && is_numeric( $l['s'] ) ? (int) $l['s'] : null; // 0.53.0: California lots carry assessed value only
		$tip  = 'Parcel ' . $pin . ( isset( $l['a'] ) && is_numeric( $l['a'] ) ? ' · ' . number_format( (float) $l['a'], 2 ) . ' acres' : '' ) . ( $v ? ' · appraised $' . number_format( $v ) : '' ) . ( $asd ? ' · assessed $' . number_format( $asd ) : '' );
		$att  = ' data-pin="' . esc_attr( $pin ) . '"';
		foreach ( array( 'a', 'v', 's', 'sp', 'sw' ) as $k ) {
			if ( isset( $l[ $k ] ) && is_numeric( $l[ $k ] ) ) {
				$att .= ' data-' . $k . '="' . esc_attr( (string) ( 0 + $l[ $k ] ) ) . '"';
			}
		}
		if ( isset( $l['c'] ) && preg_match( '/^[A-Z]{1,3}$/', (string) $l['c'] ) ) {
			$att .= ' data-c="' . esc_attr( $l['c'] ) . '"';
		}
		if ( isset( $l['t'] ) && preg_match( '/^[0-9-]{3,8}$/', (string) $l['t'] ) ) {
			$att .= ' data-t="' . esc_attr( $l['t'] ) . '"'; // 0.53.0: California tax rate area
		}
		$svg .= '<path d="' . esc_attr( $dd ) . '"' . $att . ' vector-effect="non-scaling-stroke"><title>' . esc_html( $tip ) . '</title></path>';
	}
	return $svg . '</g>';
}

/* GET /wp-json/blts/v1/layer?kind=dist&st=KS&layer=sldl  or  ?kind=tax&st=KS&county=sedgwick
 * Public, read-only. Call signs only for signed-in members (send the page's X-WP-Nonce). */
add_action( 'rest_api_init', function () {
	register_rest_route( 'blts/v1', '/layer', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array(
			'kind'   => array( 'required' => true, 'enum' => array( 'dist', 'tax', 'streets', 'lots' ) ),
			'part'   => array( 'validate_callback' => function ( $v ) { return (bool) preg_match( '~^(major|t/-?\d+_-?\d+)$~', (string) $v ); } ),
			'st'     => array( 'required' => true, 'validate_callback' => function ( $v ) { return (bool) preg_match( '/^[A-Z]{2}$/', (string) $v ); } ),
			'layer'  => array( 'validate_callback' => function ( $v ) { return (bool) preg_match( '/^[a-z]{1,12}$/', (string) $v ); } ),
			'county' => array( 'validate_callback' => function ( $v ) { return (bool) preg_match( '/^[a-z0-9 .\'-]{1,60}$/', (string) $v ); } ),
		),
		'callback'            => function ( $req ) {
			$st  = (string) $req['st'];
			if ( 'lots' === $req['kind'] && ! BLTS_SHOW_LOTS ) {
				$svg = '';
			} elseif ( 'lots' === $req['kind'] ) {
				$svg = blts_lots_svg( $st . '-' . preg_replace( '/[^a-z0-9]+/', '-', (string) $req['county'] ), (string) $req['part'] );
			} elseif ( 'streets' === $req['kind'] ) {
				$svg = blts_streets_svg( $st . '-' . preg_replace( '/[^a-z0-9]+/', '-', (string) $req['county'] ), (string) $req['part'] );
			} else {
				$svg = 'dist' === $req['kind'] ? blts_dist_svg( $st, (string) $req['layer'], is_user_logged_in() && blts_is_team_member( get_current_user_id() ) ) : blts_tax_svg( $st, (string) $req['county'] );
			}
			$res = new WP_REST_Response( array( 'svg' => $svg ) );
			$res->header( 'Cache-Control', is_user_logged_in() ? 'private, max-age=300' : 'public, max-age=3600' );
			return $res;
		},
	) );
} );


/* ---------- My Map: a member's own map on their profile (only they see it) ---------- */

/** The rough neighborhood square (about 1 km) a member chose to keep on the site, or null. */
function blts_home_cell( $uid ) {
	$c = get_user_meta( $uid, 'blts_home_cell', true );
	return ( is_array( $c ) && 2 === count( $c ) ) ? array( (float) $c[0], (float) $c[1] ) : null;
}

add_action( 'rest_api_init', function () {
	// POST /wp-json/blts/v1/home-cell {x, y} or {clear: 1}. Signed-in members, their own account only.
	register_rest_route( 'blts/v1', '/home-cell', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return is_user_logged_in();
		},
		'callback'            => function ( $req ) {
			$uid = get_current_user_id();
			if ( $req['clear'] || ! is_numeric( $req['x'] ) || ! is_numeric( $req['y'] ) ) {
				delete_user_meta( $uid, 'blts_home_cell' );
				return array( 'cell' => null );
			}
			$g    = 0.25; // map units; about 1 km in Kansas. Only the center of the square is kept.
			$cell = array( ( floor( (float) $req['x'] / $g ) + 0.5 ) * $g, ( floor( (float) $req['y'] / $g ) + 0.5 ) * $g );
			if ( $cell[0] < -100 || $cell[0] > 1100 || $cell[1] < -100 || $cell[1] > 800 ) {
				return new WP_Error( 'blts_bad', 'Out of range', array( 'status' => 400 ) );
			}
			update_user_meta( $uid, 'blts_home_cell', $cell );
			return array( 'cell' => $cell );
		},
	) );
} );

add_action( 'rest_api_init', function () {
	// POST /wp-json/blts/v1/geocode {address}. Signed-in members only. The address is sent to the
	// U.S. Census Bureau Geocoder and the matches come back to the member's browser. Nothing is stored or logged here.
	if ( ! BLTS_ADDRESS_FIND ) {
		return;
	}
	register_rest_route( 'blts/v1', '/geocode', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return is_user_logged_in() && blts_can_my_map( get_current_user_id() );
		},
		'callback'            => function ( $req ) {
			$uid  = get_current_user_id();
			$key  = 'blts_geo_c_' . $uid; // renamed in 0.12.3, which resets every member's count
			$used = (int) get_transient( $key );
			if ( $used >= 60 ) {
				return array( 'matches' => array(), 'message' => 'That is a lot of lookups for one hour. Wait a bit, or press Set my home and tap your house.' );
			}
			set_transient( $key, $used + 1, HOUR_IN_SECONDS );
			$address = substr( trim( sanitize_text_field( (string) $req['address'] ) ), 0, 200 );
			if ( strlen( $address ) < 6 ) {
				return array( 'matches' => array() );
			}
			// The member's own county (private My Districts box) helps when only a street is typed.
			$ck     = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
			$my_st  = $ck ? strtok( $ck, '|' ) : '';
			$my_cty = $ck ? substr( $ck, strpos( $ck, '|' ) + 1 ) : '';
			$ask    = function ( $q ) {
				$url = add_query_arg( array( 'address' => $q, 'benchmark' => 'Public_AR_Current', 'vintage' => 'Current_Current', 'layers' => 'Counties', 'format' => 'json' ), 'https://geocoding.geo.census.gov/geocoder/geographies/onelineaddress' );
				$res = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => array( 'User-Agent' => 'BlueprintLiberty-MyMap' ) ) );
				if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
					return null;
				}
				$j = json_decode( wp_remote_retrieve_body( $res ), true );
				return (array) ( $j['result']['addressMatches'] ?? array() );
			};
			$zip = blts_member_zip( $uid );
			if ( ! preg_match( '/,|\s\d{5}(-\d{4})?\s*$/', $address ) ) {
				if ( '' === $zip ) {
					return array( 'matches' => array(), 'needzip' => esc_url_raw( blts_zip_edit_url( $uid ) ), 'message' => 'Add your 5-digit ZIP code to your profile first (it stays private), or type your street, city and state.' );
				}
				$address .= ' ' . $zip; // street + the member's own ZIP from their profile
			}
			$found = $ask( $address );
			if ( null === $found ) {
				return array( 'matches' => array(), 'message' => 'The address lookup is not answering. Tap your house on the map instead.' );
			}
			$has_place = (bool) preg_match( '/,|\s\d{5}(-\d{4})?\s*$/', $address );
			$used_st   = false;
			if ( ! $found && ! $has_place && $my_st ) {
				$found   = (array) $ask( $address . ', ' . $my_st );
				$used_st = true;
			}
			unset( $address );
			$in_cty = function ( $m ) use ( $my_cty ) {
				$b = strtolower( (string) ( $m['geographies']['Counties'][0]['BASENAME'] ?? '' ) );
				return '' !== $my_cty && $b === $my_cty;
			};
			$mine = array_values( array_filter( $found, $in_cty ) );
			if ( $used_st ) {
				$found = $mine; // a street name alone matches every town in the state; keep only the member's county
			} elseif ( $mine ) {
				$found = array_merge( $mine, array_values( array_filter( $found, function ( $m ) use ( $in_cty ) { return ! $in_cty( $m ); } ) ) );
			}
			$out = array();
			foreach ( array_slice( $found, 0, 5 ) as $m ) {
				$lon = $m['coordinates']['x'] ?? null;
				$lat = $m['coordinates']['y'] ?? null;
				if ( ! is_numeric( $lon ) || ! is_numeric( $lat ) ) {
					continue;
				}
				$p = blts_albers_usa( (float) $lon, (float) $lat );
				if ( $p ) {
					$out[] = array( 'label' => (string) ( $m['matchedAddress'] ?? '' ), 'p' => array( round( $p[0], 4 ), round( $p[1], 4 ) ) );
				}
			}
			if ( ! $out ) {
				return array( 'matches' => array(), 'message' => 'No match. Add your city and state, or your ZIP code, like this: 123 Main St, Wichita, KS. Or press Set my home and tap your house.' );
			}
			$r = new WP_REST_Response( array( 'matches' => $out ) );
			$r->header( 'Cache-Control', 'no-store' );
			return $r;
		},
	) );
} );

add_action( 'bp_setup_nav', function () {
	if ( ! function_exists( 'bp_core_new_nav_item' ) || ! is_user_logged_in() || ! blts_can_my_map( get_current_user_id() ) ) {
		return; // My Map: Team members, plus Sedgwick County members at large (free test).
	}
	bp_core_new_nav_item( array(
		'name'                    => 'My Map',
		'slug'                    => 'my-map',
		'position'                => 25,
		'show_for_displayed_user' => false,
		'screen_function'         => function () {
			if ( ! bp_is_my_profile() ) {
				bp_core_redirect( bp_displayed_user_domain() );
				return;
			}
			add_action( 'bp_template_content', 'blts_my_map_content' );
			bp_core_load_template( 'members/single/plugins' );
		},
	) );
}, 20 );

function blts_my_map_content() {
	$uid   = get_current_user_id();
	// Team members see their own teammates by call sign; members at large see counts only.
	$team = blts_is_team_member( $uid );
	$ids  = array();
	if ( $team ) {
		foreach ( blts_teams() as $t ) {
			$g = blts_group_team_uids( $t['slug'] );
			if ( in_array( (int) $uid, $g, true ) ) {
				$ids = array_merge( $ids, $g );
			}
		}
	}
	echo blts_css() . blts_page_css() . '<div class="blts"><div class="card"><h3>My Map</h3>' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		. '<p class="muted">Only you see this page.' . ( BLTS_ADDRESS_FIND ? ' Type your street address and press Find: with the ZIP code from your profile it is looked up with the U.S. Census Bureau Geocoder, the map moves there, and you can tap to fine-tune before pressing Save. The address itself is never stored.' : ' Press Set my home, zoom in, and tap your house.' ) . ' Your home point is saved in this browser only; the website never receives it. If you want the map to open on your neighborhood on your other devices, tick the box: the site then keeps only a rough 1 km square, never your house. Teammates show at county level only.</p>'
		. blts_map_html( array(), $team, array( 'home' => true, 'cell' => blts_home_cell( $uid ), 'uids' => $ids ? array_unique( $ids ) : blts_team_member_uids() ) ) // phpcs:ignore WordPress.Security.EscapeOutput
		. '</div></div>';
}

/*
 * Pre-fill the personal message on Profile > Invitations > Send Invites (0.1.1).
 * Only fills an empty box; the sender can still edit or clear it.
 */
function blts_default_invite_message() {
	$msg = "Here's your invitation to BlueprintLiberty.com, the home of our Runtime Republic teams.\n\n"
		. "When you sign up:\n"
		. "1. Pick a call sign. It is the only name the site shows, so don't use your real name. You sign in with your email address.\n"
		. "2. After you sign in, open Profile > Edit and put your GitHub username in the \"GitHub username\" box, right under your ZIP code. That's how the site adds you to your team's private group each night.\n"
		. "3. Then, under My Districts, add your county and state (for example: Sedgwick County, KS) and your district numbers from your state's voter lookup (in Kansas: myvoteinfo.voteks.org/VoterView, then Districts). Your profile never shows them; signed-in members see your call sign on a county map only.\n\n"
		. "Questions? Reply to the person who invited you.";
	return apply_filters( 'blts_default_invite_message', $msg );
}

add_action( 'wp_footer', function () {
	if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() || ! bp_is_current_action( 'send-invites' ) ) {
		return;
	}
	$sender = wp_get_current_user();
	$msg    = blts_default_invite_message() . "\n\n" . ( $sender && $sender->exists() ? $sender->display_name : '' );
	?>
	<script>
	(function () {
		var t = document.querySelector('#buddypress textarea[name="content"]');
		if (t && !t.value.trim()) { t.value = <?php echo wp_json_encode( $msg ); ?>; }
	})();
	</script>
	<?php
} );

/*
 * Group and profile menus stay in view (0.22.2). Each tab is its own page, so every
 * click used to land at the top. Menu links now carry #object-nav, and the page is
 * lined up again once images have loaded, unless the visitor has already scrolled.
 */
add_action( 'wp_footer', function () {
	$group = function_exists( 'bp_is_group' ) && bp_is_group();
	$user  = function_exists( 'bp_is_user' ) && bp_is_user();
	if ( ! $group && ! $user ) {
		return;
	}
	?>
	<style>#object-nav{scroll-margin-top:120px}</style>
	<script>
	(function () {
		var nav = document.getElementById('object-nav'), moved = false;
		if (!nav) { return; }
		document.querySelectorAll('#object-nav a[href], #subnav a[href]').forEach(function (a) {
			if (a.getAttribute('href').indexOf('#') === -1) { a.href = a.href + '#object-nav'; }
		});
		if (location.hash !== '#object-nav') { return; }
		['wheel', 'touchmove', 'keydown', 'mousedown'].forEach(function (e) {
			window.addEventListener(e, function () { moved = true; }, { once: true, passive: true });
		});
		window.addEventListener('load', function () { if (!moved) { nav.scrollIntoView(); } });
	})();
	</script>
	<?php
}, 20 );

// 0.26.0: profile layout (debt clock, icon bar, finish line, one column). Loaded last: it uses the constants above.
require_once __DIR__ . "/includes/profile.php";
require_once __DIR__ . "/includes/verify.php";
require_once __DIR__ . "/includes/shop.php";
require_once __DIR__ . "/includes/orders.php";
require_once __DIR__ . "/includes/countymap.php";
require_once __DIR__ . "/includes/glance.php";
require_once __DIR__ . "/includes/online.php"; // 0.83.2: members online (count only)
require_once __DIR__ . "/includes/hr25board.php"; // 0.84.0: H.R. 25 board from the Congress.gov API feed
require_once __DIR__ . "/includes/bills.php"; // 0.85.0: a page for every Kansas bill
require_once __DIR__ . "/includes/join.php";
require_once __DIR__ . "/includes/invite.php"; // 0.83.0: invite by email to the site and a team
require_once __DIR__ . "/includes/findteam.php";
require_once __DIR__ . "/includes/plan.php";
require_once __DIR__ . "/includes/zipfill.php";
require_once __DIR__ . "/includes/activate.php";
require_once __DIR__ . "/includes/mappage.php"; // 0.48.0: /map/ page and the Map menu by state
require_once __DIR__ . "/includes/watchtab.php"; // 0.50.0: Watch tab on team pages
require_once __DIR__ . "/includes/ghapp.php"; // 0.58.0: GitHub App sign-in (Blueprint Liberty Bot)
require_once __DIR__ . "/includes/drafts.php"; // 0.57.0: Drafts tab (team repo, one PR per draft)
require_once __DIR__ . "/includes/votes.php"; // 0.55.0: Vote tab (site buttons or GitHub reactions)
require_once __DIR__ . "/includes/offices.php"; // 0.68.0: Office Holder pages (/office/<seat>/)
require_once __DIR__ . "/includes/officewatch.php"; // 0.74.0: office watchers, File today's report, Research an office
require_once __DIR__ . "/includes/sessions.php"; // 0.74.0: session and term groups (/session/<id>/)
require_once __DIR__ . "/includes/frontpage.php"; // 0.75.0: newspaper front page (Tools > Front Page switch)
require_once __DIR__ . "/includes/nbbf.php"; // 0.76.0: NBBF control pages (/nbbf/<code>/)
require_once __DIR__ . "/includes/wantads.php"; // 0.76.0: automatic Want Ads (/want-ads/)
require_once __DIR__ . "/includes/agcl.php"; // 0.77.0: AGCL point pages in the front-page style, no sidebar on posts
require_once __DIR__ . "/includes/postaudit.php"; // 0.77.0: Tools > Post Audit
require_once __DIR__ . "/includes/footer.php"; // 0.78.0: site footer (Tools > Footer switch)
require_once __DIR__ . "/includes/campaign-qr.php"; // 0.81.1: QR codes for the card backs
require_once __DIR__ . "/includes/campaigns.php"; // 0.81.0: campaigns proof of concept (Tools > Campaigns, off by default)
require_once __DIR__ . "/includes/registry.php"; // 0.80.0: national registry, H.R. 25 first (Tools > Registry, closed until the audit)
require_once __DIR__ . "/includes/about.php"; // 0.69.0: About Us pages and menu icon
require_once __DIR__ . "/includes/firstjob.php"; // 0.70.0: first job = who is watching your government
require_once __DIR__ . "/includes/workpanels.php"; // 0.71.0: GitHub menu links open as site panels
require_once __DIR__ . "/includes/sponsors.php"; // 0.72.0: /sponsors/ page, pledge form, Tools > Sponsors
require_once __DIR__ . "/includes/situation.php"; // 0.82.0: public situation feed for /Dashboard_BPL
require_once __DIR__ . "/includes/replies.php"; // 0.67.0: office replies with no account (.gov email + call-back)
require_once __DIR__ . "/includes/letterpdf.php"; // 0.64.0: listener letter PDF (GitHub back page)
require_once __DIR__ . "/includes/listeners.php"; // 0.62.0: listener groups (Exit Point Listeners pilot)
require_once __DIR__ . "/includes/newsletter.php"; // 0.61.0: team newsletter (combined member email)
require_once __DIR__ . "/includes/districts.php"; // 0.54.0: My Districts panel and reminder bar
