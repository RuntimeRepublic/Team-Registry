<?php
/**
 * Call signs for website users (0.24.0).
 *
 * - New people type a call sign at sign-up. It is the only name the site shows.
 * - WordPress usernames can't be changed, so the username is a hidden ID (member-483920); people sign in by email.
 * - The label (display name), profile name and profile address always follow the call sign.
 * - Team members: GitHub (Team-Registry/members) holds the call sign and wins over the site's copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_SITE_CS_META = 'blts_callsign';

/** The call sign for a site user: GitHub's first, then the one held on the site. '' when there is none. */
function blts_label_callsign( $uid ) {
	$cs = blts_user_callsign( $uid );
	return '' !== $cs ? $cs : (string) get_user_meta( (int) $uid, BLTS_SITE_CS_META, true );
}

function blts_name_field_id() {
	return function_exists( 'bp_xprofile_fullname_field_id' ) ? (int) bp_xprofile_fullname_field_id() : 1;
}

/**
 * Is this call sign in use? Checks GitHub, the site's users (call sign, label, username, address)
 * and sign-ups waiting for their activation email. Capitals don't count. $uid: the user it is for, who is skipped.
 */
function blts_callsign_taken( $cs, $uid = 0 ) {
	global $wpdb;
	$uid = (int) $uid;
	$k   = strtolower( $cs );
	$own = $uid ? strtolower( blts_user_callsign( $uid ) ) : '';
	if ( $k !== $own && in_array( $k, array_map( 'strtolower', blts_callsign_map() ), true ) ) {
		return true;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID <> %d AND ( LOWER(display_name) = %s OR LOWER(user_login) = %s OR LOWER(user_nicename) = %s ) LIMIT 1", $uid, $k, $k, $k ) ) ) {
		return true;
	}
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id <> %d AND LOWER(meta_value) = %s LIMIT 1", BLTS_SITE_CS_META, $uid, $k ) ) ) {
		return true;
	}
	if ( function_exists( 'buddypress' ) && ! empty( buddypress()->members->table_name_signups ) ) {
		$t    = buddypress()->members->table_name_signups;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT meta FROM {$t} WHERE active = 0 AND registered > %s AND LOWER(meta) LIKE %s", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), '%' . $wpdb->esc_like( '"' . $k . '"' ) . '%' ) );
		foreach ( (array) $rows as $m ) {
			$m = maybe_unserialize( $m );
			if ( is_array( $m ) && strtolower( (string) ( $m[ 'field_' . blts_name_field_id() ] ?? '' ) ) === $k ) {
				return true;
			}
		}
	}
	// phpcs:enable
	return false;
}

/** '' when the call sign can be used, otherwise a plain-English reason. */
function blts_callsign_error( $cs, $uid = 0 ) {
	$p = blts_callsign_problem( $cs );
	if ( '' !== $p ) {
		return $p;
	}
	return blts_callsign_taken( $cs, $uid ) ? 'That call sign is taken. Please pick another.' : '';
}

/** A free hidden ID, such as member-483920. */
function blts_new_member_id() {
	do {
		$id = 'member-' . random_int( 100000, 999999 );
	} while ( username_exists( $id ) || ( class_exists( 'BP_Signup' ) && BP_Signup::get( array( 'user_login' => $id, 'fields' => 'ids' ) )['total'] ) );
	return $id;
}

/** Hold a call sign on the site for this user and make the label, profile name and address match. */
function blts_set_site_callsign( $uid, $cs ) {
	update_user_meta( (int) $uid, BLTS_SITE_CS_META, $cs );
	return blts_match_label( $uid );
}

/** Make one user's label, profile name and address match their call sign. True when something changed. */
function blts_match_label( $uid ) {
	$uid = (int) $uid;
	$cs  = blts_label_callsign( $uid );
	$u   = get_userdata( $uid );
	if ( '' === $cs || ! $u ) {
		return false;
	}
	$changed = false;
	if ( $u->display_name !== $cs || $u->nickname !== $cs || ( $u->user_nicename !== strtolower( $cs ) && blts_address_free( $cs, $uid ) ) ) {
		wp_update_user( array( 'ID' => $uid, 'display_name' => $cs, 'nickname' => $cs ) ); // the filter below sets the address
		$changed = true;
	}
	if ( function_exists( 'xprofile_set_field_data' ) && (string) xprofile_get_field_data( blts_name_field_id(), $uid ) !== $cs ) {
		$GLOBALS['blts_setting_name'] = true;
		xprofile_set_field_data( blts_name_field_id(), $uid, $cs );
		unset( $GLOBALS['blts_setting_name'] );
		$changed = true;
	}
	return $changed;
}

function blts_address_free( $cs, $uid ) {
	$o = get_user_by( 'slug', strtolower( $cs ) );
	return ! $o || (int) $o->ID === (int) $uid;
}

// Whoever saves a user (dashboard profile page, BuddyPress, another plugin), the label and address stay on the call sign.
add_filter( 'wp_pre_insert_user_data', function ( $data, $update, $uid ) {
	$cs = $update && $uid ? blts_label_callsign( $uid ) : '';
	if ( '' !== $cs ) {
		$data['display_name'] = $cs;
		if ( blts_address_free( $cs, $uid ) ) {
			$data['user_nicename'] = strtolower( $cs );
		}
	}
	return $data;
}, 20, 3 );

/** Site users whose call sign belongs to someone else on GitHub, or who have none. For Tools > Team Sync. */
function blts_callsign_report() {
	$out    = array();
	$github = array_change_key_case( array_flip( array_map( 'strtolower', blts_callsign_map() ) ) );
	$linked = blts_linked_users();
	$names  = array();
	foreach ( get_users( array( 'fields' => array( 'ID', 'user_login', 'display_name' ), 'number' => 2000 ) ) as $u ) {
		$cs = blts_label_callsign( $u->ID );
		$k  = strtolower( $cs );
		if ( '' === $cs ) {
			$out[] = array( $u->user_login, 'No call sign yet. They are asked to pick one when signed in.' );
		} elseif ( isset( $names[ $k ] ) ) {
			$out[] = array( $u->user_login, 'Same call sign as ' . $names[ $k ] . ' (' . $cs . ').' );
		} elseif ( isset( $github[ $k ] ) && ( $linked[ (int) $u->ID ] ?? '' ) !== $github[ $k ] ) {
			$out[] = array( $u->user_login, 'Uses ' . $cs . ', which GitHub gives to another member. Change it on their Edit User page.' );
		} elseif ( $u->display_name !== $cs ) {
			$out[] = array( $u->user_login, 'Label is ' . $u->display_name . ' but the call sign is ' . $cs . '. Run now fixes it.' );
		}
		if ( '' !== $cs ) {
			$names[ $k ] = $u->user_login;
		}
	}
	return $out;
}

/* ---------- Sign-up form ---------- */

add_filter( 'bp_nouveau_get_signup_fields', function ( $f ) {
	if ( isset( $f['account_details']['signup_username'] ) ) {
		$f['account_details']['signup_username']['label'] = 'Call sign';
	}
	return $f;
} );

// The hidden Name box must not be "required", or the browser silently refuses to send the form.
add_filter( 'bp_xprofile_field_edit_html_elements', function ( $r ) {
	if ( function_exists( 'bp_is_register_page' ) && bp_is_register_page() && (int) bp_get_the_profile_field_id() === blts_name_field_id() ) {
		unset( $r['required'], $r['aria-required'] );
		$r = array_filter( $r, function ( $v ) { return 'required' !== $v; } );
	}
	if ( function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && (int) bp_get_the_profile_field_id() === blts_name_field_id() && '' !== blts_label_callsign( bp_displayed_user_id() ) ) {
		$r['readonly'] = 'readonly';
	}
	return $r;
}, 99 );

add_filter( 'bp_get_the_profile_field_description', function ( $d ) {
	if ( function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && (int) bp_get_the_profile_field_id() === blts_name_field_id() && '' !== blts_label_callsign( bp_displayed_user_id() ) ) {
		return '' !== blts_user_callsign( bp_displayed_user_id() ) ? 'This is your call sign, held on GitHub. To change it, open a pull request on your file in Team-Registry/members.' : 'This is your call sign. To change it, ask an admin.';
	}
	return $d;
} );

// Before BuddyPress checks the form: take the call sign out of the username box and put a hidden ID there.
add_action( 'bp_signup_pre_validate', function () {
	// phpcs:disable WordPress.Security.NonceVerification -- BuddyPress checks the sign-up nonce just before this.
	$cs = isset( $_POST['signup_username'] ) && is_string( $_POST['signup_username'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['signup_username'] ) ) ) : '';
	$GLOBALS['blts_signup_cs']                 = $cs;
	$_POST['signup_username']                  = blts_new_member_id();
	$_POST[ 'field_' . blts_name_field_id() ] = $cs;
	// phpcs:enable
} );

// After every other check: report call sign problems, and if the form comes back, show what the person typed.
add_action( 'bp_signup_validate', function () {
	if ( ! isset( $GLOBALS['blts_signup_cs'] ) ) {
		return;
	}
	$e = &buddypress()->signup->errors;
	$p = blts_callsign_error( $GLOBALS['blts_signup_cs'] );
	unset( $e[ 'field_' . blts_name_field_id() ] ); // that box is hidden
	if ( '' !== $p ) {
		$e['signup_username'] = $p;
	}
	if ( ! empty( $e ) ) {
		$_POST['signup_username'] = $GLOBALS['blts_signup_cs'];
	}
}, 999 );

// Activation: the call sign becomes the label. If someone took it meanwhile, the person is asked to pick another.
add_action( 'bp_core_activated_user', function ( $uid, $key = '', $user = null ) {
	$uid = (int) $uid;
	$cs  = is_array( $user ) ? (string) ( $user['meta'][ 'field_' . blts_name_field_id() ] ?? '' ) : '';
	if ( '' === $cs || '' !== blts_callsign_error( $cs, $uid ) ) {
		$u = get_userdata( $uid );
		if ( $u && 0 === strpos( $u->user_login, 'member-' ) ) {
			wp_update_user( array( 'ID' => $uid, 'display_name' => $u->user_login, 'nickname' => $u->user_login ) );
			if ( function_exists( 'xprofile_set_field_data' ) ) {
				xprofile_set_field_data( blts_name_field_id(), $uid, $u->user_login );
			}
		}
		return;
	}
	blts_set_site_callsign( $uid, $cs );
}, 5, 3 );

add_filter( 'gettext_buddypress', function ( $t, $text ) {
	return 'Your account was activated successfully! You can now log in with the username and password you provided when you signed up.' === $text
		? 'Your account is active! Sign in with your email address and password. Your call sign is the name everyone sees.' : $t;
}, 10, 2 );

/** Shared by the form and the checker: "is this call sign free?" as the person types. */
function blts_callsign_live_js( $input_sel ) {
	return '(function(){var i=document.querySelector(' . wp_json_encode( $input_sel ) . ');if(!i)return;var n=document.createElement("p"),t,last="";n.setAttribute("aria-live","polite");n.style.cssText="margin:4px 0 8px;font-weight:bold";i.insertAdjacentElement("afterend",n);i.setAttribute("maxlength","20");i.setAttribute("autocomplete","off");'
		. 'i.addEventListener("input",function(){clearTimeout(t);n.textContent="";var v=i.value.trim();last=v;if(v.length<3)return;t=setTimeout(function(){fetch(' . wp_json_encode( esc_url_raw( rest_url( 'blts/v1/callsign' ) ) ) . ',{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({name:v})}).then(function(r){return r.ok?r.json():null}).then(function(j){if(j&&v===last)n.textContent=(j.free?"✓ ":"✗ ")+j.message}).catch(function(){})},400)})})();';
}

add_action( 'bp_before_account_details_fields', function () {
	echo '<p>Your <b>call sign</b> is the only name shown on this site. Use 3 to 20 letters and numbers, no spaces. <b>Don\'t use your real name.</b> You will sign in with your email address.</p>';
} );

add_action( 'wp_footer', function () {
	if ( ! function_exists( 'bp_is_register_page' ) || ! bp_is_register_page() ) {
		return;
	}
	$f = '.field_' . blts_name_field_id();
	echo '<style>#signup-form ' . esc_html( $f ) . '{display:none!important}</style><script>document.querySelectorAll("#signup-form ' . esc_html( $f ) . ' [required]").forEach(function(e){e.removeAttribute("required")});' . blts_callsign_live_js( '#signup_username' ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed script with JSON-encoded values.
} );

add_action( 'rest_api_init', function () {
	register_rest_route( 'blts/v1', '/callsign', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // needed before anyone has an account; answers yes or no only
		'args'                => array( 'name' => array( 'required' => true, 'type' => 'string', 'maxLength' => 60 ) ),
		'callback'            => function ( $r ) {
			$k = 'blts_cs_' . md5( wp_salt() . ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
			$n = (int) get_transient( $k );
			if ( $n >= 60 ) {
				return new WP_Error( 'blts_wait', 'Too many checks. Try again in a few minutes.', array( 'status' => 429 ) );
			}
			set_transient( $k, $n + 1, 10 * MINUTE_IN_SECONDS );
			$e = blts_callsign_error( trim( (string) $r['name'] ), get_current_user_id() );
			$x = new WP_REST_Response( array( 'free' => '' === $e, 'message' => '' === $e ? 'That call sign is free.' : $e ) );
			$x->header( 'Cache-Control', 'no-store' );
			return $x;
		},
	) );
} );

/* ---------- Members who have no call sign yet ---------- */

add_action( 'template_redirect', function () {
	if ( ! isset( $_POST['blts_pick_cs'] ) || ! is_user_logged_in() ) {
		return;
	}
	$uid = get_current_user_id();
	if ( '' !== blts_label_callsign( $uid ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_bltscs'] ?? '' ) ), 'blts_pick_cs' ) ) {
		return;
	}
	$cs = is_string( $_POST['blts_pick_cs'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['blts_pick_cs'] ) ) ) : '';
	$e  = blts_callsign_error( $cs, $uid );
	if ( '' !== $e ) {
		$GLOBALS['blts_pick_error'] = $e;
		return;
	}
	blts_set_site_callsign( $uid, $cs );
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
	exit;
} );

add_action( 'wp_footer', function () {
	if ( ! is_user_logged_in() || '' !== blts_label_callsign( get_current_user_id() ) ) {
		return;
	}
	$e = $GLOBALS['blts_pick_error'] ?? '';
	echo '<form method="post" id="blts-pick" style="position:fixed;left:12px;right:12px;bottom:76px;z-index:99990;max-width:560px;margin:auto;background:#1b2a4a;border:2px solid #D4A017;border-radius:12px;padding:14px;color:#fff;font-size:15px">'
		. '<label for="blts_pick_cs"><b style="color:#D4A017">Pick your call sign</b><br>It is the only name shown on this site: 3 to 20 letters and numbers, not your real name.</label>'
		. ( $e ? '<p style="margin:6px 0;font-weight:bold">✗ ' . esc_html( $e ) . '</p>' : '' )
		. '<input type="text" name="blts_pick_cs" id="blts_pick_cs" required style="width:100%;margin:8px 0;background:#fff;color:#0f1a30">'
		. '<input type="hidden" name="_bltscs" value="' . esc_attr( wp_create_nonce( 'blts_pick_cs' ) ) . '">'
		. '<button type="submit" style="background:#D4A017;color:#0f1a30;border:0;border-radius:8px;padding:8px 16px;font-weight:bold">Save call sign</button></form><script>' . blts_callsign_live_js( '#blts_pick_cs' ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed script with JSON-encoded values.
} );

/* ---------- Admin: change a website user's call sign (Users > Edit) ---------- */

function blts_callsign_admin_box( $user ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$gh = blts_user_callsign( $user->ID );
	echo '<h2>Call sign</h2><table class="form-table"><tr><th><label for="blts_admin_cs">Call sign</label></th><td>';
	if ( '' !== $gh ) {
		echo '<b>' . esc_html( $gh ) . '</b><p class="description">Held on GitHub. Change it by pull request in Team-Registry/members.</p>';
	} else {
		echo '<input type="text" name="blts_admin_cs" id="blts_admin_cs" class="regular-text" value="' . esc_attr( get_user_meta( $user->ID, BLTS_SITE_CS_META, true ) ) . '"><p class="description">The name everyone sees. Changing it also changes their profile address. The username stays the same.</p>';
	}
	echo '</td></tr></table>';
}
add_action( 'show_user_profile', 'blts_callsign_admin_box' );
add_action( 'edit_user_profile', 'blts_callsign_admin_box' );

add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	// phpcs:disable WordPress.Security.NonceVerification -- WordPress checks the profile nonce before this.
	if ( ! $update || empty( $user->ID ) || ! isset( $_POST['blts_admin_cs'] ) || ! is_string( $_POST['blts_admin_cs'] ) || ! current_user_can( 'manage_options' ) || '' !== blts_user_callsign( $user->ID ) ) {
		return;
	}
	$cs = trim( sanitize_text_field( wp_unslash( $_POST['blts_admin_cs'] ) ) );
	// phpcs:enable
	if ( '' === $cs || (string) get_user_meta( $user->ID, BLTS_SITE_CS_META, true ) === $cs ) {
		return;
	}
	$e = blts_callsign_error( $cs, $user->ID );
	if ( '' !== $e ) {
		$errors->add( 'blts_admin_cs', esc_html( $e ) );
	} elseif ( ! $errors->has_errors() ) {
		update_user_meta( $user->ID, BLTS_SITE_CS_META, $cs ); // the save that follows sets the label and address
		$GLOBALS['blts_after_save'] = (int) $user->ID;
	}
}, 99, 3 );
add_action( 'profile_update', function ( $uid ) {
	if ( (int) $uid === (int) ( $GLOBALS['blts_after_save'] ?? 0 ) ) {
		unset( $GLOBALS['blts_after_save'] );
		blts_match_label( $uid );
	}
}, 99 );

/* ---------- Sign in with a call sign, email or username (0.25.3) ---------- */

/** The site user ID for a call sign, or 0. Site call signs first, then GitHub call signs, then the label. Capitals don't count. */
function blts_user_id_by_callsign( $cs ) {
	global $wpdb;
	$k = strtolower( trim( (string) $cs ) );
	if ( '' === $k ) {
		return 0;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$uid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND LOWER(meta_value) = %s LIMIT 1", BLTS_SITE_CS_META, $k ) );
	if ( $uid ) {
		return $uid;
	}
	$login = array_search( $k, array_map( 'strtolower', blts_callsign_map() ), true );
	if ( false !== $login && function_exists( 'blts_linked_users' ) ) {
		$uid = (int) array_search( strtolower( (string) $login ), array_map( 'strtolower', blts_linked_users() ), true );
		if ( $uid ) {
			return $uid;
		}
	}
	$uid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE LOWER(display_name) = %s LIMIT 2", $k ) );
	// phpcs:enable
	return $uid;
}

// WordPress already accepts the username and the email. When neither matches, try the call sign.
add_filter( 'authenticate', function ( $user, $username, $password ) {
	if ( $user instanceof WP_User || '' === (string) $username || '' === (string) $password || is_email( $username ) ) {
		return $user;
	}
	$uid = blts_user_id_by_callsign( $username );
	$u   = $uid ? get_userdata( $uid ) : false;
	return $u ? wp_authenticate_username_password( null, $u->user_login, $password ) : $user;
}, 30, 3 );

// Say so on the sign-in box.
add_filter( 'gettext', function ( $t, $text, $domain ) {
	return ( 'default' === $domain && 'Username or Email Address' === $text ) ? 'Call sign, email or username' : $t;
}, 10, 3 );
