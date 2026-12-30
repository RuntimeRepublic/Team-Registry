<?php
/**
 * 0.45.0: after a new member clicks Activate (the link in the activation email), they are
 * signed in and taken straight to their own profile edit page to keep going, instead of the
 * "your account is active, now sign in" page. If they left County, State empty, it is filled
 * in from the ZIP they gave at sign-up (same table the sign-up form uses), and they confirm it.
 */

defined( 'ABSPATH' ) || exit;

/** County, State for a 5-digit ZIP from the plugin's ZIP file, or ''. */
function blts_county_for_zip( $zip ) {
	$zip = function_exists( 'blts_zip5' ) ? blts_zip5( (string) $zip ) : '';
	$d   = '' !== $zip && function_exists( 'blts_zip_table_raw' ) ? json_decode( blts_zip_table_raw(), true ) : null;
	if ( ! is_array( $d ) || empty( $d['g'] ) ) {
		return '';
	}
	foreach ( $d['g'] as $i => $run ) {
		for ( $k = 0, $n = strlen( $run ); $k < $n; $k += 5 ) {
			if ( substr( $run, $k, 5 ) === $zip ) {
				return (string) ( $d['c'][ $i ] ?? '' );
			}
		}
	}
	return '';
}

// Runs last, after the call sign, Members at Large and profile data are saved.
add_action( 'bp_core_activated_user', function ( $uid ) {
	$uid = (int) $uid;
	if ( ! $uid || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return; // An admin activating someone from wp-admin stays signed in as themselves.
	}
	if ( function_exists( 'xprofile_get_field_data' ) && function_exists( 'blts_field_id' ) && blts_field_id( BLTS_COUNTY_FIELD ) ) {
		$county = trim( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
		if ( '' === $county ) {
			$guess = blts_county_for_zip( (string) xprofile_get_field_data( BLTS_ZIP_FIELD, $uid ) );
			if ( '' !== $guess ) {
				xprofile_set_field_data( BLTS_COUNTY_FIELD, $uid, $guess );
			}
		}
	}
	if ( is_user_logged_in() && get_current_user_id() !== $uid ) {
		return; // Someone else is signed in on this browser: don't switch accounts.
	}
	wp_set_current_user( $uid );
	wp_set_auth_cookie( $uid, false, is_ssl() );
	$to = function_exists( 'blts_zip_edit_url' ) ? blts_zip_edit_url( $uid ) : home_url( '/' );
	wp_safe_redirect( add_query_arg( 'blts_welcome', '1', $to ) );
	exit;
}, 999 );

// The welcome note on that first profile page.
add_action( 'bp_before_profile_edit_content', function () {
	if ( empty( $_GET['blts_welcome'] ) || ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only.
		return;
	}
	echo '<div class="blts-welcome" style="background:#0f1a30;border:2px solid #D4A017;border-radius:10px;padding:14px 16px;margin:0 0 16px;color:#fff">'
		. '<strong style="color:#D4A017">Welcome! Your account is active and you are signed in.</strong><br>'
		. 'Step 2: check your ZIP code and your County, State below (we filled in the county from your ZIP; change it if it is wrong), then click <strong>Save Changes</strong>. Only you can see them.'
		. '</div>';
} );

// 0.46.1: the activation page said "Please provide a valid activation key." even when the key from the
// email was already filled in, which read like an error. Say what to do instead.
add_filter( 'gettext_buddypress', function ( $t, $text ) {
	return 'Please provide a valid activation key.' === $text
		? 'Almost done! Click Activate to turn on your account. (If the box below is empty, paste the key from your email.)' : $t;
}, 10, 2 );
