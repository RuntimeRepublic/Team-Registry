<?php
/**
 * 0.83.0: invite someone by email to the website and a team (James, 2027-01-01).
 *
 * A team member types an email address on the team's Home tab. The site emails a sign-up link carrying a random
 * code (never the email). When that person signs up and activates, they get a request to join the team tagged
 * "Invited by <call sign>", and a team admin still approves (decision 2027-01-01 (a); the Dec 27 rule that an
 * inviter's vouch isn't approval). The invitee's email is used only to send the invitation and isn't stored.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_EINV_OPTION = 'blts_email_invites';
const BLTS_EINV_DAYS   = 14;

/** Open invitations: code => array( team, by (uid), t ). Expired ones are dropped on read. */
function blts_einv_all() {
	$a = get_option( BLTS_EINV_OPTION, array() );
	$a = is_array( $a ) ? $a : array();
	foreach ( $a as $k => $v ) {
		if ( (int) ( $v['t'] ?? 0 ) < time() - BLTS_EINV_DAYS * DAY_IN_SECONDS ) {
			unset( $a[ $k ] );
		}
	}
	return $a;
}

function blts_einv_code_ok( $c ) {
	return (bool) preg_match( '/^[A-Za-z0-9]{24}$/', (string) $c );
}

function blts_einv_signup_url( $code ) {
	$base = function_exists( 'bp_get_signup_page' ) ? bp_get_signup_page() : wp_registration_url();
	return add_query_arg( 'einv', $code, $base );
}

/** The box on a team's Home tab, for members of that team. */
function blts_einv_box( $slug, $team, $gid, $uid ) {
	if ( ! $uid || ! $gid || ! ( groups_is_user_member( $uid, $gid ) || user_can( $uid, 'manage_options' ) ) ) {
		return '';
	}
	$msg = array( 'ok' => '&#10004; Invitation sent. When they sign up, their request to join shows here tagged "Invited by" you.', 'bad' => 'That doesn\'t look like an email address.', 'max' => 'You\'ve sent 10 invitations today. Try again tomorrow.' )[ sanitize_key( $_GET['einv_msg'] ?? '' ) ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
	return '<div class="card" id="blts-einv"><h3>Invite someone by email</h3>'
		. ( '' !== $msg ? '<p><b>' . $msg . '</b></p>' : '' )
		. '<p class="muted">They get an email with a sign-up link for BlueprintLiberty.com. After they sign up, they\'re asked to join ' . esc_html( $team['name'] ?? $slug ) . ', tagged "Invited by" you, and a team admin approves. Their email is used only to send this.</p>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_einv_' . $slug, '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="blts_einv"><input type="hidden" name="team" value="' . esc_attr( $slug ) . '">'
		. '<input type="email" name="email" required placeholder="name@example.com" style="max-width:320px"> <button type="submit" class="button">Send invitation</button></form></div>';
}

add_action( 'bp_before_group_home_content', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'bp_get_current_group_slug' ) ) {
		return;
	}
	$teams = blts_teams();
	$slug  = bp_get_current_group_slug();
	if ( ! isset( $teams[ $slug ] ) ) {
		return;
	}
	$h = blts_einv_box( $slug, $teams[ $slug ], (int) bp_get_current_group_id(), get_current_user_id() );
	if ( '' !== $h ) {
		echo blts_css() . blts_page_css() . '<div class="blts">' . $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 6 );

add_action( 'admin_post_blts_einv', function () {
	$uid  = get_current_user_id();
	$slug = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	check_admin_referer( 'blts_einv_' . $slug );
	$teams = blts_teams();
	$gid   = isset( $teams[ $slug ] ) ? (int) groups_get_id( $slug ) : 0;
	$back  = home_url( '/groups/' . $slug . '/' );
	if ( ! $uid || ! $gid || ! ( groups_is_user_member( $uid, $gid ) || current_user_can( 'manage_options' ) ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'einv_msg', 'bad', $back ) . '#blts-einv' );
		exit;
	}
	$day  = wp_date( 'Y-m-d' );
	$sent = (array) get_user_meta( $uid, 'blts_einv_sent', true );
	$n    = ( $sent['d'] ?? '' ) === $day ? (int) ( $sent['n'] ?? 0 ) : 0;
	if ( $n >= 10 ) {
		wp_safe_redirect( add_query_arg( 'einv_msg', 'max', $back ) . '#blts-einv' );
		exit;
	}
	update_user_meta( $uid, 'blts_einv_sent', array( 'd' => $day, 'n' => $n + 1 ) );
	$code          = wp_generate_password( 24, false, false );
	$all           = blts_einv_all();
	$all[ $code ]  = array( 'team' => $slug, 'by' => $uid, 't' => time() );
	update_option( BLTS_EINV_OPTION, $all, false );
	$cs = blts_label_callsign( $uid );
	wp_mail(
		$email,
		$cs . ' invited you to ' . $teams[ $slug ]['name'] . ' on BlueprintLiberty.com',
		implode( "\n\n", array(
			$cs . ' invited you to join ' . $teams[ $slug ]['name'] . ' on BlueprintLiberty.com, where citizens and their own AI watch their government.',
			'Sign up here (the link works for ' . BLTS_EINV_DAYS . ' days): ' . blts_einv_signup_url( $code ),
			'After you sign up, you\'ll be asked to join ' . $teams[ $slug ]['name'] . ', and a team admin approves. If you didn\'t expect this, ignore it; nothing happens.',
			'BlueprintLiberty.com · RuntimeRepublic.com',
		) )
	);
	wp_safe_redirect( add_query_arg( 'einv_msg', 'ok', $back ) . '#blts-einv' );
	exit;
} );

/** Remember the code while they sign up (cookie), and on the new account once it exists. */
add_action( 'init', function () {
	$c = sanitize_text_field( wp_unslash( $_GET['einv'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( blts_einv_code_ok( $c ) && isset( blts_einv_all()[ $c ] ) && ! headers_sent() ) {
		setcookie( 'blts_einv', $c, time() + BLTS_EINV_DAYS * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
	}
} );

add_action( 'bp_core_signup_user', function ( $user_id ) {
	$c = sanitize_text_field( wp_unslash( $_COOKIE['blts_einv'] ?? '' ) );
	if ( $user_id && blts_einv_code_ok( $c ) ) {
		update_user_meta( (int) $user_id, 'blts_einv_code', $c );
	}
}, 10, 1 );

/** On activation (before the welcome redirect): a join request tagged with who invited them. */
add_action( 'bp_core_activated_user', function ( $uid ) {
	$uid = (int) $uid;
	$c   = (string) get_user_meta( $uid, 'blts_einv_code', true );
	if ( ! blts_einv_code_ok( $c ) ) {
		$c = sanitize_text_field( wp_unslash( $_COOKIE['blts_einv'] ?? '' ) );
	}
	$all = blts_einv_all();
	if ( ! $uid || ! blts_einv_code_ok( $c ) || ! isset( $all[ $c ] ) ) {
		return;
	}
	$inv = $all[ $c ];
	unset( $all[ $c ] );
	update_option( BLTS_EINV_OPTION, $all, false );
	delete_user_meta( $uid, 'blts_einv_code' );
	$teams = blts_teams();
	$slug  = (string) $inv['team'];
	$gid   = isset( $teams[ $slug ] ) ? (int) groups_get_id( $slug ) : 0;
	if ( ! $gid || blts_join_get( $slug, $uid ) ) {
		return;
	}
	blts_join_put( $slug, $uid, array( 'uid' => $uid, 'team' => $slug, 't' => time(), 'st' => 'wait', 'inv' => (int) $inv['by'] ) );
	$cs = blts_label_callsign( $uid );
	blts_join_mail(
		blts_join_admin_emails( $gid ),
		'Request to join ' . $teams[ $slug ]['name'] . ': ' . $cs . ' (invited by ' . blts_label_callsign( (int) $inv['by'] ) . ')',
		array(
			$cs . ' signed up from an email invitation sent by ' . blts_label_callsign( (int) $inv['by'] ) . ' and asked to join ' . $teams[ $slug ]['name'] . '.',
			'Approve or deny it on the team page (sign in first): ' . home_url( '/groups/' . $slug . '/' ),
			'An invitation is not approval: please check it within 7 days.',
		)
	);
}, 1 );

/* ---------- 0.83.8: team admins add members themselves (James, 2027-01-01: "This will not scale.") ---------- */

/** Add a site member to a team group (the self-join block stays on for everyone else). */
function blts_team_add( $gid, $uid ) {
	if ( groups_is_user_member( (int) $uid, (int) $gid ) ) {
		return true;
	}
	$GLOBALS['blts_allow_join'] = true;
	$ok                         = groups_join_group( (int) $gid, (int) $uid );
	$GLOBALS['blts_allow_join'] = false;
	return (bool) $ok;
}

/** The site user with this call sign (or username), or 0. */
function blts_uid_by_callsign( $cs ) {
	$cs = trim( (string) $cs );
	if ( ! preg_match( '/^[A-Za-z0-9_-]{2,60}$/', $cs ) ) {
		return 0;
	}
	$u = get_user_by( 'login', $cs );
	if ( $u ) {
		return (int) $u->ID;
	}
	foreach ( get_users( array( 'search' => $cs, 'search_columns' => array( 'display_name', 'user_nicename' ), 'number' => 5, 'fields' => 'ID' ) ) as $id ) {
		if ( 0 === strcasecmp( blts_label_callsign( (int) $id ), $cs ) ) {
			return (int) $id;
		}
	}
	foreach ( get_users( array( 'meta_key' => BLTS_SITE_CS_META, 'meta_value' => $cs, 'number' => 1, 'fields' => 'ID' ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		return (int) $id;
	}
	return 0;
}

/** On the team Home tab, for that team's admins (and site admins): add a member by call sign. */
function blts_gadd_box( $slug, $gid, $uid ) {
	if ( ! $uid || ! $gid || ! blts_join_can_answer( $uid, $gid ) ) {
		return '';
	}
	$msg = array( 'ok' => '&#10004; Added to the team.', 'none' => 'No member has that call sign. Check the spelling, or invite them by email below.', 'already' => 'They are already on the team.', 'fail' => 'They couldn\'t be added just now.' )[ sanitize_key( $_GET['gadd'] ?? '' ) ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
	return '<div class="card" id="blts-gadd"><h3>Add a member (team admins)</h3>' . ( '' !== $msg ? '<p><b>' . $msg . '</b></p>' : '' )
		. '<p class="muted">For someone who already has a BlueprintLiberty.com account. Type their call sign. They stay on the team; the GitHub roster is optional.</p>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_gadd_' . $slug, '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="blts_gadd"><input type="hidden" name="team" value="' . esc_attr( $slug ) . '">'
		. '<input type="text" name="cs" required placeholder="Call sign" style="max-width:240px"> <button type="submit" class="button">Add to team</button></form></div>';
}

add_action( 'bp_before_group_home_content', function () {
	if ( ! is_user_logged_in() || ! function_exists( 'bp_get_current_group_slug' ) ) {
		return;
	}
	$slug = bp_get_current_group_slug();
	if ( ! isset( blts_teams()[ $slug ] ) ) {
		return;
	}
	$h = blts_gadd_box( $slug, (int) bp_get_current_group_id(), get_current_user_id() );
	if ( '' !== $h ) {
		echo blts_css() . blts_page_css() . '<div class="blts">' . $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 5 );

add_action( 'admin_post_blts_gadd', function () {
	$me   = get_current_user_id();
	$slug = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	check_admin_referer( 'blts_gadd_' . $slug );
	$gid  = isset( blts_teams()[ $slug ] ) ? (int) groups_get_id( $slug ) : 0;
	$back = home_url( '/groups/' . $slug . '/' );
	if ( ! $me || ! $gid || ! blts_join_can_answer( $me, $gid ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$who = blts_uid_by_callsign( sanitize_text_field( wp_unslash( $_POST['cs'] ?? '' ) ) );
	$res = ! $who ? 'none' : ( groups_is_user_member( $who, $gid ) ? 'already' : ( blts_team_add( $gid, $who ) ? 'ok' : 'fail' ) );
	if ( 'ok' === $res ) {
		$u = get_userdata( $who );
		if ( $u ) {
			blts_join_mail( $u->user_email, 'You were added to ' . blts_teams()[ $slug ]['name'], array( blts_label_callsign( $me ) . ', a team admin, added you to ' . blts_teams()[ $slug ]['name'] . ' on BlueprintLiberty.com.', 'Your team page: ' . $back ) );
		}
	}
	wp_safe_redirect( add_query_arg( 'gadd', $res, $back ) . '#blts-gadd' );
	exit;
} );
