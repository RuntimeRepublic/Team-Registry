<?php
/**
 * 0.54.0 (James, 2026-12-30): My Districts panel and reminder.
 * - Settings > Profile Visibility shows each My Districts value (to the member only), an Edit button,
 *   and the best district lookup page for the member's state (assets/district-lookups.json).
 * - A gold bar on every page reminds a signed-in member how many district boxes are still empty, until
 *   all are filled. "None" or "At-large" counts as filled. The GitHub bar comes first; only one bar shows.
 * Values are never shown to anyone else and never put in a link.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The My Districts group id and its fields (id => name), in form order. */
function blts_district_group() {
	static $memo = null;
	if ( null !== $memo ) {
		return $memo;
	}
	$memo = array( 'gid' => 0, 'fields' => array() );
	if ( ! function_exists( 'buddypress' ) || ! bp_is_active( 'xprofile' ) ) {
		return $memo;
	}
	global $wpdb;
	$bp  = buddypress();
	$gid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$bp->profile->table_name_groups} WHERE name = %s LIMIT 1", BLTS_DISTRICTS ) );
	if ( ! $gid ) {
		return $memo;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM {$bp->profile->table_name_fields} WHERE group_id = %d AND parent_id = 0 ORDER BY field_order, id", $gid ) );
	$memo['gid'] = $gid;
	foreach ( (array) $rows as $r ) {
		$memo['fields'][ (int) $r->id ] = (string) $r->name;
	}
	return $memo;
}

/** name => value for one member's My Districts boxes. */
function blts_district_values( $uid ) {
	$out = array();
	foreach ( blts_district_group()['fields'] as $name ) {
		$out[ $name ] = blts_profile_field( $name, $uid );
	}
	return $out;
}

function blts_district_lookups() {
	static $l = null;
	if ( null === $l ) {
		$l = json_decode( (string) @file_get_contents( dirname( __DIR__ ) . '/assets/district-lookups.json' ), true );
		$l = is_array( $l ) ? $l : array();
	}
	return $l;
}

function blts_district_edit_url( $uid, $fid = 0 ) {
	return blts_user_url( $uid ) . 'profile/edit/group/' . (int) blts_district_group()['gid'] . '/' . ( $fid ? '#field_' . (int) $fid : '' );
}

function blts_on_district_edit_page() {
	return function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && bp_is_my_profile()
		&& (int) bp_get_current_profile_group_id() === (int) blts_district_group()['gid'];
}

// Gold bar on every page until every My Districts box is filled (after the GitHub bar is done).
add_action( 'wp_body_open', function () {
	$uid = get_current_user_id();
	if ( ! $uid || ! blts_district_group()['gid'] || ( function_exists( 'blts_needs_github' ) && blts_needs_github( $uid ) ) || blts_on_district_edit_page() ) {
		return;
	}
	$miss = blts_missing_districts( blts_district_values( $uid ) );
	if ( ! $miss ) {
		return;
	}
	$n = count( $miss );
	echo '<div id="blts-distbar" role="region" aria-label="Your districts" style="background:#D4A017;color:#1B2A4A;padding:10px 16px;text-align:center;font-weight:600;font-size:15px;line-height:1.5">'
		. '&#9888; ' . esc_html( sprintf( _n( '%d of your districts is missing.', '%d of your districts are missing.', $n, 'blts' ), $n ) ) . ' '
		. '<a href="' . esc_url( blts_user_url( $uid ) . 'settings/profile/#blts-districts' ) . '" style="display:inline-block;margin:4px 6px;padding:4px 12px;background:#1B2A4A;color:#fff!important;border-radius:6px;text-decoration:none!important">Finish my districts</a>'
		. '</div>';
} );

// The panel on Settings > Profile Visibility, above the visibility table.
add_action( 'bp_before_member_settings_template', function () {
	if ( ! function_exists( 'bp_is_settings_component' ) || ! bp_is_settings_component() || ! bp_is_current_action( 'profile' ) || ! bp_is_my_profile() ) {
		return;
	}
	$g = blts_district_group();
	if ( ! $g['gid'] ) {
		return;
	}
	$uid  = get_current_user_id();
	$vals = blts_district_values( $uid );
	$miss = blts_missing_districts( $vals );
	$lk   = blts_district_lookup( $vals[ BLTS_COUNTY_FIELD ] ?? '', blts_district_lookups() );
	$th   = 'style="text-align:left;padding:8px;border-bottom:1px solid rgba(255,255,255,.2);color:#D4A017"';
	$td   = 'style="padding:8px;border-bottom:1px solid rgba(255,255,255,.12)"';
	echo '<div id="blts-districts" style="margin:0 0 24px">';
	echo '<h2 style="color:#D4A017;font-size:22px;margin:8px 0">My Districts</h2>';
	echo '<p>Only you see these. Teams see counts, never your districts.</p>';
	if ( $miss ) {
		echo '<p style="background:#D4A017;color:#1B2A4A;padding:8px 12px;border-radius:6px;font-weight:600">&#9888; ' . esc_html( count( $miss ) . ' missing: ' . implode( ', ', $miss ) ) . '. If one doesn\'t apply to you, type None (or At-large).</p>';
	} else {
		echo '<p style="font-weight:600">&#10004; All districts filled. Thank you.</p>';
	}
	if ( ! empty( $lk['url'] ) ) {
		echo '<p><b>Find your districts' . ( $lk['st'] ? ' (' . esc_html( $lk['st'] ) . ')' : '' ) . ':</b> <a href="' . esc_url( $lk['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $lk['name'] ?? $lk['url'] ) . '</a>'
			. ( ! empty( $lk['covers'] ) ? '<br><span style="opacity:.8">' . esc_html( $lk['covers'] ) . '</span>' : '' )
			. ( '' === $lk['st'] ? '<br><span style="opacity:.8">Fill in County, State first to get your state\'s lookup page.</span>' : '' ) . '</p>';
	}
	echo '<table style="width:100%;border-collapse:collapse"><thead><tr><th ' . $th . '>District</th><th ' . $th . '>Yours</th><th ' . $th . '></th></tr></thead><tbody>';
	foreach ( $g['fields'] as $fid => $name ) {
		$v = $vals[ $name ];
		echo '<tr><td ' . $td . '>' . esc_html( $name ) . '</td><td ' . $td . '>'
			. ( '' === $v ? '<b style="color:#D4A017">&#9888; Missing</b>' : esc_html( $v ) )
			. '</td><td style="padding:8px;border-bottom:1px solid rgba(255,255,255,.12);text-align:right"><a href="' . esc_url( blts_district_edit_url( $uid, $fid ) ) . '" style="padding:3px 10px;border:1px solid #D4A017;border-radius:6px;text-decoration:none">' . ( '' === $v ? 'Add' : 'Edit' ) . '</a></td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><a href="' . esc_url( blts_district_edit_url( $uid ) ) . '" style="display:inline-block;margin-top:10px;padding:6px 14px;background:#D4A017;color:#1B2A4A;border-radius:6px;font-weight:600;text-decoration:none">Edit all my districts</a></p>';
	echo '</div>';
} );
