<?php
/**
 * Team newsletter (0.61.0, James 2026-12-30/31).
 *
 * One combined email per member ("Your teams this week") holding a section for each team they're on.
 * - Each team's section is drafted from team data (open votes, drafts in review, the next 14 days of the
 *   calendar, news from the last 7 days). The team's newsletter editor (group admin or moderator; site admins
 *   too) edits it on the Newsletter tab and clicks Approve. Only approved sections go out.
 * - Send days: Monday, Wednesday and Friday while "in session" is on; Friday only otherwise. A member can turn
 *   it down to once a week (Friday) or off.
 * - Nothing is sent until a site admin turns the master switch on AND fills in the mailing address. Every email
 *   has a one-click unsubscribe link. Sent with wp_mail (FluentSMTP). Call signs only, never districts or emails.
 * - After an issue goes out, each sent section is archived on its tab and reset to a fresh draft.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_NL_OPT     = 'blts_nl';
const BLTS_NL_SECT    = 'blts_nl_sections';
const BLTS_NL_STATE   = 'blts_nl_state';
const BLTS_NL_ARCHIVE = 'blts_nl_archive';
const BLTS_NL_META    = 'blts_nl_freq';
const BLTS_NL_BATCH   = 100; // emails per hourly run

function blts_nl_settings() {
	$s = get_option( BLTS_NL_OPT, array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), array( 'on' => 0, 'session' => 1, 'hour' => 7, 'address' => '' ) );
}

function blts_nl_secret() {
	return wp_salt( 'auth' ) . '|blts-nl';
}

function blts_nl_freq( $uid ) {
	$f = (string) get_user_meta( (int) $uid, BLTS_NL_META, true );
	return isset( blts_nl_freqs()[ $f ] ) ? $f : 'mwf';
}

function blts_nl_sections() {
	$s = get_option( BLTS_NL_SECT, array() );
	return is_array( $s ) ? $s : array();
}

function blts_nl_section( $slug ) {
	$s = blts_nl_sections();
	return wp_parse_args( (array) ( $s[ $slug ] ?? array() ), array( 'text' => '', 'st' => 'draft', 'by' => 0, 'at' => 0 ) );
}

function blts_nl_put_section( $slug, $sec ) {
	$s          = blts_nl_sections();
	$s[ $slug ] = $sec;
	update_option( BLTS_NL_SECT, $s, false );
}

function blts_nl_can_edit( $uid, $gid ) {
	if ( user_can( $uid, 'manage_options' ) ) {
		return true;
	}
	return $gid && function_exists( 'groups_is_user_admin' ) && ( groups_is_user_admin( $uid, $gid ) || groups_is_user_mod( $uid, $gid ) );
}

function blts_nl_team_url( $slug ) {
	return home_url( '/groups/' . $slug . '/' );
}

/** The next send day on or after today, as "Friday, Jan 2". */
function blts_nl_next_day() {
	$set = blts_nl_settings();
	$t   = current_time( 'timestamp' );
	for ( $i = 0; $i < 8; $i++ ) {
		$d = $t + $i * DAY_IN_SECONDS;
		if ( blts_nl_send_day( (int) gmdate( 'N', $d ), (bool) $set['session'] ) ) {
			return gmdate( 'l, M j', $d );
		}
	}
	return '';
}

/** A fresh draft from team data. Plain text; "- " lines become bullets. */
function blts_nl_auto( $team ) {
	$slug  = $team['slug'];
	$lines = array();
	if ( function_exists( 'blts_team_votes' ) ) {
		foreach ( (array) ( blts_team_votes( $slug )['votes'] ?? array() ) as $v ) {
			$t = (array) ( $v['tally'] ?? array() );
			if ( ! empty( $t['open'] ) ) {
				$lines['Votes open'][] = '- ' . $v['title'] . ' (' . (int) ( $t['yes'] ?? 0 ) . ' Yes of ' . (int) ( $t['needed'] ?? 0 ) . ' needed, ' . (int) ( $t['days_left'] ?? 0 ) . ' days left). Vote on the team page.';
			}
		}
	}
	if ( function_exists( 'blts_team_drafts' ) ) {
		foreach ( array_slice( (array) ( blts_team_drafts( $team )['rows'] ?? array() ), 0, 10 ) as $d ) {
			if ( empty( $d['merged'] ) ) {
				$lines['Drafts in review'][] = '- ' . $d['title'] . ' (comment on the Drafts tab)';
			}
		}
	}
	$today = blts_today();
	$until = gmdate( 'Y-m-d', strtotime( $today . ' +14 days' ) );
	$x     = function_exists( 'blts_extras_for' ) ? blts_extras_for( $slug ) : array();
	foreach ( (array) ( $x['calendar'] ?? array() ) as $e ) {
		if ( ( $e['date'] ?? '' ) >= $today && ( $e['date'] ?? '' ) <= $until ) {
			$lines['Coming up'][] = '- ' . gmdate( 'D, M j', strtotime( $e['date'] ) ) . ( ! empty( $e['time'] ) ? ' ' . $e['time'] : '' ) . ': ' . $e['title'] . ( ! empty( $e['link'] ) ? ' ' . $e['link'] : '' );
		}
	}
	$since = gmdate( 'Y-m-d', strtotime( $today . ' -7 days' ) );
	$a     = function_exists( 'blts_activity' ) ? blts_activity( $slug ) : array();
	foreach ( (array) ( $a['events'] ?? array() ) as $e ) {
		if ( 'news' === ( $e['type'] ?? '' ) && ( $e['date'] ?? '' ) >= $since ) {
			$u                 = function_exists( 'blts_safe_link' ) ? blts_safe_link( $e['url'] ?? '' ) : '';
			$lines['News'][] = '- ' . trim( ( $e['title'] ?? '' ) ? $e['title'] : ( $e['text'] ?? '' ) ) . ( $u ? ' ' . $u : '' );
		}
	}
	$out = '';
	foreach ( $lines as $head => $items ) {
		$out .= $head . "\n" . implode( "\n", array_slice( $items, 0, 6 ) ) . "\n\n";
	}
	if ( '' === $out ) {
		$out = "A quiet week. No open votes, drafts or dates in the next 14 days.\n\n";
	}
	return $out . 'Your one job this week: open the team page and do the top card. ' . blts_nl_team_url( $slug );
}

/* ---------- The Newsletter tab ---------- */

function blts_nl_form( $do, $label, $team, $extra = '', $style = '' ) {
	return '<button type="submit" name="do" value="' . esc_attr( $do ) . '" class="button' . ( $style ? ' ' . esc_attr( $style ) : '' ) . '" style="margin:4px 6px 4px 0">' . esc_html( $label ) . '</button>' . $extra;
}

function blts_nl_tab_html( $team ) {
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return '<p class="muted">Sign in to see the team newsletter.</p>';
	}
	$slug = $team['slug'];
	$gid  = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $slug ) : 0;
	$set  = blts_nl_settings();
	$sec  = blts_nl_section( $slug );
	$h    = '<p><b>Your teams this week</b> is one email that holds a section from each team you\'re on. Next send day: <b>' . esc_html( blts_nl_next_day() ) . '</b>'
		. ( $set['session'] ? ' (Monday, Wednesday and Friday during the legislative session).' : ' (Fridays).' ) . '</p>';
	if ( ! $set['on'] || '' === trim( $set['address'] ) ) {
		$h .= '<p class="muted">&#9888; Sending is off. A site admin turns it on under Tools &rsaquo; Team Newsletter. Sections can still be written and approved.</p>';
	}
	if ( isset( $_GET['blts_nl'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only
		$h .= '<p>&#10004; ' . esc_html( sanitize_text_field( wp_unslash( $_GET['blts_nl'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
	}

	if ( blts_nl_can_edit( $uid, $gid ) ) {
		$text = '' !== $sec['text'] ? $sec['text'] : blts_nl_auto( $team );
		$who  = $sec['by'] && function_exists( 'blts_label_callsign' ) ? blts_label_callsign( (int) $sec['by'] ) : '';
		$st   = 'approved' === $sec['st'] ? '&#10004; Approved' . ( $who ? ' by ' . esc_html( $who ) : '' ) . ' &middot; goes out on the next send day' : '&#9998; Draft &middot; not approved, so it won\'t go out';
		$h   .= '<h4>This team\'s section</h4><p>' . $st . '</p>';
		$h   .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="blts_nl_save"><input type="hidden" name="team" value="' . esc_attr( $slug ) . '">'
			. wp_nonce_field( 'blts_nl_save_' . $slug, '_wpnonce', true, false )
			. '<textarea name="text" rows="14" style="width:100%;font-family:inherit">' . esc_textarea( $text ) . '</textarea>'
			. '<p class="muted">Plain text. Lines starting with "- " become bullets; https links become links. Call signs only: no districts, addresses or dollar figures about members. Under about 400 words.</p>'
			. blts_nl_form( 'approve', 'Save and approve', $team, '', 'button-primary' )
			. blts_nl_form( 'save', 'Save as draft', $team )
			. blts_nl_form( 'rebuild', 'Start over from team data', $team )
			. '</form>';
	} elseif ( 'approved' === $sec['st'] ) {
		$h .= '<h4>This team\'s section (approved)</h4><div class="story">' . blts_nl_text_html( $sec['text'] ) . '</div>';
	} else {
		$h .= '<p class="muted">The team\'s newsletter editor hasn\'t approved this week\'s section yet.</p>';
	}

	// Delivery choice, for everyone.
	$f  = blts_nl_freq( $uid );
	$h .= '<h4>How often you get it</h4><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="blts_nl_freq"><input type="hidden" name="team" value="' . esc_attr( $slug ) . '">'
		. wp_nonce_field( 'blts_nl_freq', '_wpnonce', true, false );
	foreach ( blts_nl_freqs() as $k => $label ) {
		$h .= '<label style="display:block;margin:2px 0"><input type="radio" name="freq" value="' . esc_attr( $k ) . '"' . checked( $f, $k, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	$h .= '<button type="submit" class="button" style="margin-top:6px">Save my choice</button></form>';

	$arch = (array) ( get_option( BLTS_NL_ARCHIVE, array() )[ $slug ] ?? array() );
	if ( $arch ) {
		$h .= '<details class="story"><summary>Past issues (' . count( $arch ) . ')</summary>';
		foreach ( $arch as $a ) {
			$h .= '<h5>' . esc_html( gmdate( 'l, M j, Y', strtotime( $a['date'] ) ) ) . '</h5>' . blts_nl_text_html( $a['text'] );
		}
		$h .= '</details>';
	}
	return $h;
}

function blts_nl_back( $slug, $msg ) {
	$url = add_query_arg( 'blts_nl', rawurlencode( $msg ), blts_nl_team_url( $slug ) ) . '#newsletter';
	wp_safe_redirect( $url );
	exit;
}

add_action( 'admin_post_blts_nl_save', function () {
	$uid   = get_current_user_id();
	$slug  = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	check_admin_referer( 'blts_nl_save_' . $slug );
	$teams = blts_teams();
	$gid   = isset( $teams[ $slug ] ) && function_exists( 'groups_get_id' ) ? (int) groups_get_id( $slug ) : 0;
	if ( ! $gid || ! blts_nl_can_edit( $uid, $gid ) ) {
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
	$do = sanitize_key( wp_unslash( $_POST['do'] ?? 'save' ) );
	if ( 'rebuild' === $do ) {
		blts_nl_put_section( $slug, array( 'text' => '', 'st' => 'draft', 'by' => $uid, 'at' => time() ) );
		blts_nl_back( $slug, 'Started over from team data. Edit it, then approve.' );
	}
	$text = blts_nl_clean( wp_unslash( $_POST['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by blts_nl_clean, escaped on output
	blts_nl_put_section( $slug, array( 'text' => $text, 'st' => 'approve' === $do && '' !== $text ? 'approved' : 'draft', 'by' => $uid, 'at' => time() ) );
	blts_nl_back( $slug, 'approve' === $do ? 'Saved and approved. It goes out on the next send day.' : 'Saved as a draft.' );
} );

add_action( 'admin_post_blts_nl_freq', function () {
	$uid  = get_current_user_id();
	$slug = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	check_admin_referer( 'blts_nl_freq' );
	$f = sanitize_key( wp_unslash( $_POST['freq'] ?? '' ) );
	if ( $uid && isset( blts_nl_freqs()[ $f ] ) ) {
		update_user_meta( $uid, BLTS_NL_META, $f );
	}
	blts_nl_back( $slug, 'Saved: ' . blts_nl_freqs()[ blts_nl_freq( $uid ) ] . '.' );
} );

/* ---------- One-click unsubscribe (no sign-in) ---------- */

function blts_nl_unsub_url( $uid ) {
	return add_query_arg( array( 'action' => 'blts_nl_unsub', 'u' => (int) $uid, 's' => blts_nl_sig( $uid, blts_nl_secret() ) ), admin_url( 'admin-post.php' ) );
}

function blts_nl_unsub() {
	$uid = (int) ( $_REQUEST['u'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- signed link
	$sig = sanitize_text_field( wp_unslash( $_REQUEST['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! blts_nl_sig_ok( $uid, $sig, blts_nl_secret() ) || ! get_userdata( $uid ) ) {
		wp_die( 'That unsubscribe link is not valid. Sign in and change it on any team page, on the Newsletter tab.', 'Unsubscribe', array( 'response' => 400 ) );
	}
	update_user_meta( $uid, BLTS_NL_META, 'off' );
	wp_die( 'Done. You won\'t get "Your teams this week" anymore. You can turn it back on from any team page, on the Newsletter tab.', 'Unsubscribed', array( 'response' => 200 ) );
}
add_action( 'admin_post_nopriv_blts_nl_unsub', 'blts_nl_unsub' );
add_action( 'admin_post_blts_nl_unsub', 'blts_nl_unsub' );

/* ---------- Building and sending ---------- */

/** uid => team slugs with an approved section that the member is in. */
function blts_nl_recipients() {
	$out = array();
	foreach ( blts_teams() as $slug => $t ) {
		if ( 'approved' !== blts_nl_section( $slug )['st'] ) {
			continue;
		}
		$gid = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $slug ) : 0;
		if ( ! $gid ) {
			continue;
		}
		$gm = groups_get_group_members( array( 'group_id' => $gid, 'exclude_admins_mods' => false, 'per_page' => 999 ) );
		foreach ( (array) ( $gm['members'] ?? array() ) as $m ) {
			$out[ (int) $m->ID ][] = $slug;
		}
	}
	return $out;
}

/** The email for one member: array( subject, html ). $preview shows unapproved sections too, marked DRAFT. */
function blts_nl_email( $uid, $slugs, $preview = false ) {
	$set   = blts_nl_settings();
	$teams = blts_teams();
	$name  = function_exists( 'blts_label_callsign' ) ? blts_label_callsign( $uid ) : '';
	$body  = '';
	foreach ( $slugs as $slug ) {
		$sec = blts_nl_section( $slug );
		if ( ! isset( $teams[ $slug ] ) || ( 'approved' !== $sec['st'] && ! $preview ) ) {
			continue;
		}
		$text  = '' !== $sec['text'] ? $sec['text'] : blts_nl_auto( $teams[ $slug ] );
		$body .= '<h2 style="font-family:Georgia,serif;color:#1B2A4A;border-bottom:1px solid #D4A017;padding-bottom:4px">'
			. esc_html( $teams[ $slug ]['name'] ) . ( 'approved' !== $sec['st'] ? ' (DRAFT, not approved)' : '' ) . '</h2>' . blts_nl_text_html( $text )
			. '<p><a href="' . esc_url( blts_nl_team_url( $slug ) ) . '">Open the ' . esc_html( $teams[ $slug ]['name'] ) . ' page</a></p>';
	}
	$day  = wp_date( 'D, M j' );
	$subj = 'Your teams this week · ' . $day;
	$html = '<div style="max-width:640px;margin:0 auto;font-family:Arial,sans-serif;font-size:15px;line-height:1.5;color:#1b1b1b">'
		. '<p style="color:#555">BlueprintLiberty.com · ' . esc_html( $day ) . '</p>'
		. '<p>Hi ' . esc_html( $name ? $name : 'team member' ) . ', here\'s what your teams are doing.</p>' . $body
		. '<hr><p style="font-size:12px;color:#555">You get this because you\'re on a team at BlueprintLiberty.com. Change how often (Monday/Wednesday/Friday, weekly, or off) on any team page, on the Newsletter tab. '
		. '<a href="' . esc_url( blts_nl_unsub_url( $uid ) ) . '">Unsubscribe with one click</a>.<br>' . nl2br( esc_html( $set['address'] ) ) . '<br>BlueprintLiberty.com · RuntimeRepublic.com</p></div>';
	return array( $subj, $html, '' !== $body );
}

function blts_nl_send_one( $uid, $slugs, $preview = false ) {
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return false;
	}
	list( $subj, $html, $has ) = blts_nl_email( $uid, $slugs, $preview );
	if ( ! $has ) {
		return false;
	}
	$headers = array( 'Content-Type: text/html; charset=UTF-8', 'List-Unsubscribe: <' . blts_nl_unsub_url( $uid ) . '>' );
	return wp_mail( $u->user_email, ( $preview ? '[TEST] ' : '' ) . $subj, $html, $headers );
}

/** Hourly: send today's issue in batches when it's a send day, past the send hour, and switched on. */
function blts_nl_run() {
	$set = blts_nl_settings();
	if ( ! $set['on'] || '' === trim( $set['address'] ) ) {
		return;
	}
	$today = current_time( 'Y-m-d' );
	$dow   = (int) current_time( 'N' );
	if ( ! blts_nl_send_day( $dow, (bool) $set['session'] ) || (int) current_time( 'G' ) < (int) $set['hour'] ) {
		return;
	}
	$state = get_option( BLTS_NL_STATE, array() );
	if ( ( $state['issue'] ?? '' ) !== $today ) {
		$state = array( 'issue' => $today, 'done' => array(), 'sent' => 0, 'finished' => false, 'slugs' => array() );
	}
	if ( ! empty( $state['finished'] ) ) {
		return;
	}
	$rec = blts_nl_recipients();
	if ( ! $state['slugs'] ) { // freeze which sections are in this issue
		foreach ( blts_teams() as $slug => $t ) {
			if ( 'approved' === blts_nl_section( $slug )['st'] ) {
				$state['slugs'][] = $slug;
			}
		}
	}
	$n = 0;
	foreach ( $rec as $uid => $slugs ) {
		if ( isset( $state['done'][ $uid ] ) ) {
			continue;
		}
		if ( $n >= BLTS_NL_BATCH ) {
			update_option( BLTS_NL_STATE, $state, false );
			return; // the next hourly run carries on
		}
		$state['done'][ $uid ] = 1;
		$slugs                 = array_values( array_intersect( $slugs, $state['slugs'] ) );
		if ( $slugs && blts_nl_due( $dow, (bool) $set['session'], blts_nl_freq( $uid ) ) && blts_nl_send_one( $uid, $slugs ) ) {
			$state['sent']++;
			$n++;
		}
	}
	// Finished: archive the sent sections and start fresh drafts.
	$arch = get_option( BLTS_NL_ARCHIVE, array() );
	$arch = is_array( $arch ) ? $arch : array();
	foreach ( $state['slugs'] as $slug ) {
		$sec           = blts_nl_section( $slug );
		$arch[ $slug ] = (array) ( $arch[ $slug ] ?? array() );
		array_unshift( $arch[ $slug ], array( 'date' => $today, 'text' => $sec['text'] ) );
		$arch[ $slug ] = array_slice( (array) $arch[ $slug ], 0, 12 );
		blts_nl_put_section( $slug, array( 'text' => '', 'st' => 'draft', 'by' => 0, 'at' => time() ) );
	}
	update_option( BLTS_NL_ARCHIVE, $arch, false );
	$state['finished'] = true;
	update_option( BLTS_NL_STATE, $state, false );
}
add_action( BLTS_HOURLY_HOOK, 'blts_nl_run', 20 );

/* ---------- Admin: Tools > Team Newsletter ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Team Newsletter', 'Team Newsletter', 'manage_options', 'blts-newsletter', 'blts_nl_admin_page' );
} );

add_action( 'admin_post_blts_nl_settings', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'blts_nl_settings' );
	$back = admin_url( 'tools.php?page=blts-newsletter' );
	if ( isset( $_POST['test'] ) ) {
		$uid   = get_current_user_id();
		$slugs = array_keys( blts_teams() );
		$ok    = blts_nl_send_one( $uid, $slugs, true );
		wp_safe_redirect( add_query_arg( 'msg', $ok ? 'test-sent' : 'test-failed', $back ) );
		exit;
	}
	$hour = max( 0, min( 23, (int) ( $_POST['hour'] ?? 7 ) ) );
	update_option( BLTS_NL_OPT, array(
		'on'      => empty( $_POST['on'] ) ? 0 : 1,
		'session' => empty( $_POST['session'] ) ? 0 : 1,
		'hour'    => $hour,
		'address' => substr( sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ), 0, 300 ),
	), false );
	wp_safe_redirect( add_query_arg( 'msg', 'saved', $back ) );
	exit;
} );

function blts_nl_admin_page() {
	$set   = blts_nl_settings();
	$msg   = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- display only
	$notes = array( 'saved' => 'Saved.', 'test-sent' => 'Test email sent to you (all teams, drafts marked DRAFT). Check FluentSMTP\'s log if it doesn\'t arrive.', 'test-failed' => 'The test email did not send. Check FluentSMTP\'s log.' );
	echo '<div class="wrap"><h1>Team Newsletter</h1>';
	if ( isset( $notes[ $msg ] ) ) {
		echo '<div class="notice notice-info"><p>' . esc_html( $notes[ $msg ] ) . '</p></div>';
	}
	echo '<p>One combined email per member, "Your teams this week," with an approved section from each team they\'re on. Each team\'s editor (group admin or moderator) approves on the team\'s Newsletter tab. Sent with wp_mail (FluentSMTP).</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="blts_nl_settings">';
	wp_nonce_field( 'blts_nl_settings' );
	echo '<table class="form-table">'
		. '<tr><th>Sending</th><td><label><input type="checkbox" name="on" value="1"' . checked( $set['on'], 1, false ) . '> On (nothing sends until this is on and the mailing address is filled in)</label></td></tr>'
		. '<tr><th>Legislative session</th><td><label><input type="checkbox" name="session" value="1"' . checked( $set['session'], 1, false ) . '> In session: send Monday, Wednesday and Friday (off: Fridays only)</label></td></tr>'
		. '<tr><th>Send hour</th><td><input type="number" name="hour" min="0" max="23" value="' . (int) $set['hour'] . '"> (site time; the hourly job sends from this hour, ' . BLTS_NL_BATCH . ' emails an hour)</td></tr>'
		. '<tr><th>Mailing address</th><td><textarea name="address" rows="3" cols="50" placeholder="PO Box ...">' . esc_textarea( $set['address'] ) . '</textarea><p class="description">Required by CAN-SPAM in every commercial email. Use the PO Box, never a home address.</p></td></tr>'
		. '</table><p><button class="button button-primary">Save</button> <button class="button" name="test" value="1">Send me a test now</button></p></form>';
	echo '<h2>This week\'s sections</h2><table class="widefat striped"><thead><tr><th>Team</th><th>Section</th><th>Approved by</th></tr></thead><tbody>';
	foreach ( blts_teams() as $slug => $t ) {
		$sec = blts_nl_section( $slug );
		$who = $sec['by'] && function_exists( 'blts_label_callsign' ) ? blts_label_callsign( (int) $sec['by'] ) : '';
		echo '<tr><td><a href="' . esc_url( blts_nl_team_url( $slug ) . '#newsletter' ) . '">' . esc_html( $t['name'] ) . '</a></td><td>' . ( 'approved' === $sec['st'] ? '&#10004; Approved' : '&#9998; Draft' ) . '</td><td>' . esc_html( 'approved' === $sec['st'] ? $who : '' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	$state = get_option( BLTS_NL_STATE, array() );
	if ( ! empty( $state['issue'] ) ) {
		echo '<p>Last issue: ' . esc_html( $state['issue'] ) . ' · sent ' . (int) ( $state['sent'] ?? 0 ) . ' · ' . ( ! empty( $state['finished'] ) ? 'finished' : 'still sending' ) . '</p>';
	}
	echo '<p>Next send day: ' . esc_html( blts_nl_next_day() ) . '.</p></div>';
}
