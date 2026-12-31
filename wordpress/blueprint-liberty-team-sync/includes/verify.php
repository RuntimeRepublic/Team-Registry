<?php
/**
 * 0.34.0 (James, 2026-12-29): members prove a GitHub username is theirs by putting a short code in their GitHub bio.
 * The site reads their public GitHub profile; a match marks the name verified. Asking to join a team waits for it.
 * Members already on a team roster count as verified (they were onboarded by a team admin).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function blts_gh_code( $uid ) {
	$c = (string) get_user_meta( $uid, 'blts_gh_code', true );
	if ( '' === $c ) {
		$c = blts_gh_code_make( $uid . '|' . wp_generate_password( 20, false ) . '|' . microtime() );
		update_user_meta( $uid, 'blts_gh_code', $c );
	}
	return $c;
}

/** The GitHub username is filled in and proven: by the bio code, or by already being on a team. */
function blts_gh_ok( $uid ) {
	if ( ! $uid || blts_needs_github( $uid ) ) {
		return false;
	}
	if ( function_exists( 'blts_is_team_member' ) && blts_is_team_member( $uid ) ) {
		return true;
	}
	return blts_gh_is_verified( (string) get_user_meta( $uid, 'blts_gh_verified', true ), blts_profile_field( BLTS_FIELD_NAME, $uid ) );
}

/** A username is filled in but not yet proven. */
function blts_needs_verify( $uid ) {
	return $uid && function_exists( 'blts_field_id' ) && blts_field_id( BLTS_FIELD_NAME ) && ! blts_needs_github( $uid )
		&& '' !== blts_profile_field( BLTS_FIELD_NAME, $uid ) && ! blts_gh_ok( $uid );
}

function blts_verify_url( $uid ) {
	return blts_user_url( $uid ) . '#blts-verify';
}

add_action( 'admin_post_blts_gh_verify', function () {
	$uid = get_current_user_id();
	check_admin_referer( 'blts_gh_verify_' . $uid );
	$back  = wp_get_referer() ? wp_get_referer() : blts_user_url( $uid );
	$login = blts_profile_field( BLTS_FIELD_NAME, $uid );
	$code  = blts_gh_code( $uid );
	$say   = function ( $m, $ok ) use ( $uid ) {
		update_user_meta( $uid, 'blts_gh_vmsg', array( 'm' => $m, 'ok' => $ok ? 1 : 0 ) );
	};
	if ( '' === $login ) {
		$say( 'Add your GitHub username first.', false );
	} else {
		$r    = wp_remote_get( 'https://api.github.com/users/' . rawurlencode( $login ), array( 'timeout' => 8, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ) ) );
		$http = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$j    = 200 === $http ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		if ( 404 === $http ) {
			$say( 'GitHub has no account named ' . $login . '. Fix the username on your profile, then check again.', false );
		} elseif ( ! is_array( $j ) ) {
			$say( 'GitHub didn\'t answer just now. Wait a minute and press Check again.', false );
		} elseif ( blts_bio_has_code( (string) ( $j['bio'] ?? '' ), $code ) ) {
			update_user_meta( $uid, 'blts_gh_verified', (string) ( $j['login'] ?? $login ) );
			update_user_meta( $uid, 'blts_gh_verified_at', time() );
			$say( 'Verified: ' . ( $j['login'] ?? $login ) . ' is yours. You can delete the code from your GitHub bio now.', true );
		} else {
			$say( 'Your GitHub bio doesn\'t show ' . $code . ' yet. Paste it into Bio, click Update profile on GitHub, wait a few seconds, then press Check again.', false );
		}
	}
	wp_safe_redirect( $back . '#blts-verify' );
	exit;
} );

/** The verify box on the member's own profile. */
function blts_verify_box_html( $uid ) {
	$msg = get_user_meta( $uid, 'blts_gh_vmsg', true );
	delete_user_meta( $uid, 'blts_gh_vmsg' );
	$note = is_array( $msg ) ? '<p role="status" class="blts-vnote">' . ( $msg['ok'] ? '&#10003; ' : '&#10005; ' ) . esc_html( (string) $msg['m'] ) . '</p>' : '';
	if ( ! blts_needs_verify( $uid ) ) {
		return $note ? '<section id="blts-verify" class="blts-finish">' . $note . '</section>' : '';
	}
	$login = blts_profile_field( BLTS_FIELD_NAME, $uid );
	$code  = blts_gh_code( $uid );
	return '<section id="blts-verify" class="blts-finish" style="border:2px solid #D4A017">'
		. '<h3>Prove the GitHub name is yours</h3>'
		. $note
		. '<p>This keeps anyone from using someone else\'s GitHub name. It takes about a minute, and you can delete the code afterward.</p>'
		. '<p style="font-size:26px;font-weight:700;letter-spacing:2px;margin:6px 0"><code id="blts-vcode">' . esc_html( $code ) . '</code> '
		. '<button type="button" class="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(\'' . esc_js( $code ) . '\');this.textContent=\'Copied\'">Copy</button></p>'
		. '<ol>'
		. '<li>Open <a href="https://github.com/settings/profile" target="_blank" rel="noopener">your GitHub profile settings</a>, signed in as <b>' . esc_html( $login ) . '</b>.</li>'
		. '<li>Paste the code into <b>Bio</b> and click <b>Update profile</b>.</li>'
		. '<li>Come back here and press <b>Check</b>.</li>'
		. '</ol>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="blts_gh_verify">' . wp_nonce_field( 'blts_gh_verify_' . $uid, '_wpnonce', true, false )
		. '<button class="button button-primary" type="submit">Check</button></form>'
		. '<p class="muted">Wrong username? <a href="' . esc_url( blts_github_edit_url( $uid ) ) . '">Change it on your profile</a>.</p>'
		. '</section>';
}

add_action( 'bp_before_member_home_content', function () {
	if ( function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() ) {
		echo blts_verify_box_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 4 );

// Gold bar on every page until the name is verified (same look as the "add your GitHub username" bar).
add_action( 'wp_body_open', function () {
	$uid = get_current_user_id();
	if ( ! blts_needs_verify( $uid ) || user_can( $uid, 'edit_posts' ) || ( function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() ) || ( function_exists( 'blts_on_listener_page' ) && blts_on_listener_page() ) ) {
		return;
	}
	echo '<div role="region" aria-label="Your next step" style="background:#D4A017;color:#1B2A4A;padding:10px 16px;text-align:center;font-weight:600;font-size:15px;line-height:1.5">'
		. 'One step left before you can join a team: prove your GitHub name is yours. '
		. '<a href="' . esc_url( blts_verify_url( $uid ) ) . '" style="display:inline-block;margin:4px 6px;padding:4px 12px;background:#1B2A4A;color:#fff!important;border-radius:6px;text-decoration:none!important">Verify it now</a>'
		. '</div>';
} );
