<?php
/**
 * 0.80.0 National registry, H.R. 25 first (James, 2027-01-01; claude/National-Registry-Brainstorm.md).
 * /registry/ and /registry/hr25/. Registering is free: a signed-in member who has their U.S. House district in
 * My Districts (Only Me) clicks Register. Verified = a payment of at least $0.99 (Stripe comes after the product
 * audit; until then an admin can mark Verified in Users › Edit user). The public sees counts only: total, by state
 * and by district (members who entered their own district; no estimates). Office Holder pages show
 * "N Registered, M Verified constituents back H.R. 25" on the Letters tab.
 * CLOSED until Tools › Registry is switched on (after the product audit): the page explains, nobody can register.
 *
 * @package BlueprintLibertyTeamSync
 */

defined( 'ABSPATH' ) || exit;

const BLTS_REG_OPEN = 'blts_registry_open';

function blts_reg_open() {
	return (bool) get_option( BLTS_REG_OPEN, false );
}

function blts_reg_url( $id = '' ) {
	return home_url( '/registry/' . ( '' !== $id ? $id . '/' : '' ) );
}

/** The member's registration: array( t, cd ) or null. Verified: user meta blts_reg_<id>_ver = Y-m-d it lapses. */
function blts_reg_of( $uid, $id ) {
	$r = get_user_meta( (int) $uid, 'blts_reg_' . $id, true );
	return is_array( $r ) && ! empty( $r['t'] ) ? $r : null;
}

function blts_reg_verified( $uid, $id ) {
	$until = (string) get_user_meta( (int) $uid, 'blts_reg_' . $id . '_ver', true );
	return '' !== $until && $until >= gmdate( 'Y-m-d' );
}

/** Counts for one registry, cached 15 minutes (Run now clears it). */
function blts_reg_counts( $id ) {
	$key = 'blts_watch_reg_' . $id;
	$t   = get_transient( $key );
	if ( is_array( $t ) ) {
		return $t;
	}
	$rows = array();
	foreach ( get_users( array( 'meta_key' => 'blts_reg_' . $id, 'fields' => 'ID', 'number' => 50000 ) ) as $uid ) {
		$r = blts_reg_of( $uid, $id );
		if ( $r ) {
			$now    = function_exists( 'blts_lg_house' ) ? blts_lg_house( $uid ) : '';
			$rows[] = array( '' !== $now ? $now : ( $r['cd'] ?? '' ), blts_reg_verified( $uid, $id ) ); // current district wins
		}
	}
	$t = blts_reg_tally( $rows );
	set_transient( $key, $t, 15 * MINUTE_IN_SECONDS );
	return $t;
}

/* ---------- Register / withdraw ---------- */

add_action( 'admin_post_blts_reg', function () {
	$uid = get_current_user_id();
	$id  = sanitize_key( wp_unslash( $_POST['reg'] ?? '' ) );
	if ( ! $uid || ! isset( blts_reg_defs()[ $id ] ) || ! check_admin_referer( 'blts_reg_' . $id ) ) {
		wp_die( 'Please sign in.' );
	}
	$back = blts_reg_url( $id );
	if ( ! empty( $_POST['withdraw'] ) ) {
		delete_user_meta( $uid, 'blts_reg_' . $id );
		delete_transient( 'blts_watch_reg_' . $id );
		wp_safe_redirect( add_query_arg( 'r', 'out', $back ) );
		exit;
	}
	if ( ! blts_reg_open() && ! current_user_can( 'manage_options' ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$cd = blts_reg_norm_cd( function_exists( 'blts_lg_house' ) ? blts_lg_house( $uid ) : '' );
	if ( '' === $cd ) {
		wp_safe_redirect( add_query_arg( 'r', 'cd', $back ) );
		exit;
	}
	update_user_meta( $uid, 'blts_reg_' . $id, array( 't' => time(), 'cd' => $cd ) );
	delete_transient( 'blts_watch_reg_' . $id );
	wp_safe_redirect( add_query_arg( 'r', 'in', $back ) );
	exit;
} );

/* ---------- Pages ---------- */

function blts_reg_box( $id ) {
	$def = blts_reg_defs()[ $id ];
	$uid = get_current_user_id();
	$msg = sanitize_key( wp_unslash( $_GET['r'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- display only
	$say = array( 'in' => '&#10004; You are Registered. Thank you.', 'out' => 'You are no longer registered.', 'cd' => 'Add your U.S. House district in My Districts first (Only Me), then register.' );
	$h   = isset( $say[ $msg ] ) ? '<p role="status"><b>' . $say[ $msg ] . '</b></p>' : '';
	if ( ! blts_reg_open() && ! current_user_can( 'manage_options' ) ) {
		return $h . '<p><b>Opens soon.</b> The registry opens after our product audit. Join now, add your U.S. House district in My Districts, and you can register in one click on opening day.</p><p><a class="fpbtn" href="' . esc_url( home_url( '/first-job/' ) ) . '">Join free</a></p>';
	}
	if ( ! $uid ) {
		return $h . '<p>Members register in one click. Joining is free ($2.97 suggested).</p><p><a class="fpbtn" href="' . esc_url( wp_login_url( blts_reg_url( $id ) ) ) . '">Sign in</a> <a class="fpbtn" href="' . esc_url( home_url( '/first-job/' ) ) . '">Join free</a></p>';
	}
	$form = function ( $label, $withdraw ) use ( $id ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'blts_reg_' . $id, '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="blts_reg"><input type="hidden" name="reg" value="' . esc_attr( $id ) . '">' . ( $withdraw ? '<input type="hidden" name="withdraw" value="1">' : '' )
			. '<button class="fpbtn" type="submit">' . esc_html( $label ) . '</button></form>';
	};
	$r = blts_reg_of( $uid, $id );
	if ( $r ) {
		$ver = blts_reg_verified( $uid, $id );
		return $h . '<p>&#10004; <b>You are Registered</b>' . ( $ver ? ' and <b>Verified</b>' : '' ) . ' for ' . esc_html( $def['name'] ) . ', counted in your district (Only Me; the public sees counts only).</p>'
			. ( $ver ? '' : '<p class="fpm">Verified (a payment of at least $0.99, $2.97 suggested) opens after the product audit. It shows lawmakers you are a real person.</p>' )
			. '<p>' . $form( 'Withdraw my registration', true ) . '</p>';
	}
	$cd = blts_reg_norm_cd( function_exists( 'blts_lg_house' ) ? blts_lg_house( $uid ) : '' );
	if ( '' === $cd ) {
		return $h . '<p>To register, add your <b>U.S. House district</b> in My Districts (Only Me). It takes a minute.</p><p><a class="fpbtn" href="' . esc_url( trailingslashit( function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : admin_url( 'profile.php' ) ) . 'profile/edit/group/2/' ) . '">Open My Districts</a></p>';
	}
	return $h . '<p>You will be counted in <b>' . esc_html( $cd ) . '</b> (Only Me; the public sees counts only). Registering is free.</p><p>' . $form( 'Register for ' . $def['name'], false ) . '</p>';
}

function blts_reg_page( $id ) {
	$def = blts_reg_defs()[ $id ];
	$c   = blts_reg_counts( $id );
	$h   = '<div class="fphd"><div class="fpk">The Registry &middot; BlueprintLiberty.com</div><h1>' . esc_html( $def['name'] ) . '</h1><div class="fpsub"><span>' . esc_html( blts_reg_wanted( $def, $c['reg'], $c['ver'] ) ) . '</span></div></div>';
	$h  .= ( 'hr25' === $id && function_exists( 'blts_hb_board' ) ? blts_hb_board() : '' ); // 0.84.0
	$h  .= '<div class="fpc"><h2>Register</h2>' . blts_reg_box( $id ) . '</div>';
	$rows = '';
	foreach ( $c['states'] as $st => $n ) {
		$rows .= '<tr><td>' . esc_html( function_exists( 'blts_state_name' ) && '' !== blts_state_name( $st ) ? blts_state_name( $st ) : $st ) . '</td><td>' . (int) $n[0] . '</td><td>' . (int) $n[1] . '</td></tr>';
	}
	$h .= '<div class="fpc"><h2>Counts by state</h2>' . ( '' !== $rows ? '<table class="op-t"><tr><th>State</th><th>Registered</th><th>Verified</th></tr>' . $rows . '</table>' : '<p class="fpm">No one has registered yet.</p>' )
		. '<p class="fpm">Counts only, from members who entered their own U.S. House district. Names are never shown. District counts appear on each Office Holder page.</p></div>';
	$h .= '<div class="fpc"><h2>What this is</h2><p>A registry is a public count of constituents who want ' . esc_html( $def['want'] ) . ', by district. It is not a legal petition. Each month a member sends the count to the Speaker of the House and the Senate Majority Leader, and any reply is posted. <a href="' . esc_url( $def['bill'] ) . '">Read the bill on congress.gov</a>.</p></div>';
	return '<div class="fp"><div class="fpw">' . $h . '<div class="fpfoot">Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div></div></div>';
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^registry(?:/([a-z0-9]+))?$~', $path, $m ) ) {
		return;
	}
	$id = $m[1] ?? '';
	if ( '' !== $id && ! isset( blts_reg_defs()[ $id ] ) ) {
		return;
	}
	if ( '' === $id ) {
		$id = array_key_first( blts_reg_defs() ); // one registry for now: /registry/ shows it
	}
	blts_virtual_page( blts_reg_defs()[ $id ]['name'] . ' Registry – BluePrintLiberty.com' );
	get_header();
	echo ( function_exists( 'blts_fp_css' ) ? blts_fp_css() : '' ) . ( function_exists( 'blts_op_css' ) ? blts_op_css() : '' ) . blts_reg_page( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );

/* ---------- Office Holder pages and Want Ads ---------- */

add_filter( 'blts_op_letters_top', function ( $h, $o ) {
	foreach ( blts_reg_defs() as $id => $def ) {
		if ( ! blts_reg_open() ) {
			continue;
		}
		$c  = blts_reg_counts( $id );
		$st = strtoupper( (string) ( $o['state'] ?? '' ) );
		$n  = 'senate' === ( $o['chamber'] ?? '' ) ? ( $c['states'][ $st ] ?? array( 0, 0 ) ) : ( $c['districts'][ blts_reg_norm_cd( $st . '-' . ( $o['district'] ?? '' ) ) ] ?? array( 0, 0 ) );
		$h .= '<p class="op-reg"><b>' . (int) $n[0] . ' Registered, ' . (int) $n[1] . ' Verified</b> constituents back ' . esc_html( $def['name'] ) . '. <a href="' . esc_url( blts_reg_url( $id ) ) . '">The registry</a></p>';
	}
	return $h;
}, 10, 2 );

/* ---------- Admin: Tools › Registry and Verified by hand ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Registry', 'Registry', 'manage_options', 'blts-registry', function () {
		if ( isset( $_POST['blts_reg_save'] ) && check_admin_referer( 'blts_reg_admin' ) ) {
			update_option( BLTS_REG_OPEN, ! empty( $_POST['open'] ), false );
			echo '<div class="notice notice-success"><p>Saved. Purge SG Cache so visitors see the change.</p></div>';
		}
		echo '<div class="wrap"><h1>Registry</h1><form method="post">' . wp_nonce_field( 'blts_reg_admin', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
			. '<p><label><input type="checkbox" name="open" value="1"' . checked( blts_reg_open(), true, false ) . '> Open the registry to members (only after the product audit passes)</label></p>'
			. '<p><button class="button button-primary" name="blts_reg_save" value="1">Save</button></p></form>';
		foreach ( blts_reg_defs() as $id => $def ) {
			$c = blts_reg_counts( $id );
			echo '<h2>' . esc_html( $def['name'] ) . '</h2><p>' . esc_html( blts_reg_wanted( $def, $c['reg'], $c['ver'] ) ) . ' Districts with registrants: ' . (int) count( $c['districts'] ) . '. <a href="' . esc_url( blts_reg_url( $id ) ) . '" target="_blank">View the page</a></p>';
		}
		echo '<p class="description">Admins can register while it is closed, to test. Verified is set per member in Users › Edit user until Stripe checkout opens.</p></div>';
	} );
} );

$blts_reg_user_box = function ( $user ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<h2>Registry</h2><table class="form-table">';
	foreach ( blts_reg_defs() as $id => $def ) {
		$until = (string) get_user_meta( $user->ID, 'blts_reg_' . $id . '_ver', true );
		echo '<tr><th>' . esc_html( $def['name'] ) . '</th><td>' . ( blts_reg_of( $user->ID, $id ) ? 'Registered' : 'Not registered' ) . ' &middot; Verified until <input type="date" name="blts_reg_ver[' . esc_attr( $id ) . ']" value="' . esc_attr( $until ) . '"> <span class="description">(paid at least $0.99; Congress renews every 4 months)</span></td></tr>';
	}
	echo '</table>';
	wp_nonce_field( 'blts_reg_ver', 'blts_reg_ver_nonce' );
};
add_action( 'edit_user_profile', $blts_reg_user_box );
add_action( 'show_user_profile', $blts_reg_user_box );
$blts_reg_user_save = function ( $uid ) {
	if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['blts_reg_ver_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['blts_reg_ver_nonce'] ), 'blts_reg_ver' ) ) {
		return;
	}
	foreach ( (array) ( $_POST['blts_reg_ver'] ?? array() ) as $id => $d ) {
		$id = sanitize_key( $id );
		$d  = (string) wp_unslash( $d );
		if ( isset( blts_reg_defs()[ $id ] ) ) {
			preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? update_user_meta( $uid, 'blts_reg_' . $id . '_ver', $d ) : delete_user_meta( $uid, 'blts_reg_' . $id . '_ver' );
			delete_transient( 'blts_watch_reg_' . $id );
		}
	}
};
add_action( 'edit_user_profile_update', $blts_reg_user_save );
add_action( 'personal_options_update', $blts_reg_user_save );
