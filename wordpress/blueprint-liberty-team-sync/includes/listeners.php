<?php
/**
 * Listener groups (0.62.0, James 2026-12-31): a podcaster's members at large working toward one count.
 *
 * Pilot: "Exit Point Listeners", captain Longbow. Goal: 100 confirmed FairTax letters to Congress by
 * April 15, 2027. Decisions in claude/Podcaster-Group-Brainstorm.md:
 * - Free, public group on the site. No GitHub needed.
 * - A listener writes one letter with their own AI, sends it as an individual, and logs a letter card here
 *   (office, date, how sent; never an address). Another group member confirms it. Only confirmed cards move
 *   the meter.
 * - Each confirmed card is filed on GitHub by the bot as a closed issue in the record repo (label
 *   listener-letter), so GitHub keeps the record.
 * - The captain (group admins and moderators) sets "This week's job," named in each episode.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_LG_OPT    = 'blts_lg';
const BLTS_LG_CARDS  = 'blts_lg_cards';
const BLTS_LG_SLUG   = 'exit-point-listeners';
const BLTS_LG_REPO   = 'RuntimeRepublic/Team-America'; // where confirmed cards are filed (closed issues)
const BLTS_LG_LABEL  = 'listener-letter';
const BLTS_LG_PERDAY = 3; // cards a member may log per day

function blts_lg_settings() {
	$s = get_option( BLTS_LG_OPT, array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), array(
		'name'     => 'Exit Point Listeners',
		'goal'     => 'FairTax letters to Congress',
		'bill'     => 'H.R. 25 (the FairTax)',
		'target'   => 100,
		'deadline' => '2027-04-15',
		'job'      => 'Write one letter to one of your members of Congress asking them to cosponsor the FairTax (H.R. 25). Use your own AI, keep it to one issue, sign it as yourself, send it, then log it here.',
		'job_by'   => 0,
		'job_at'   => 0,
	) );
}

function blts_lg_gid() {
	return function_exists( 'groups_get_id' ) ? (int) groups_get_id( BLTS_LG_SLUG ) : 0;
}

function blts_lg_cards() {
	$c = get_option( BLTS_LG_CARDS, array() );
	return is_array( $c ) ? $c : array();
}

function blts_lg_put_card( $id, $card ) {
	$c        = blts_lg_cards();
	$c[ $id ] = $card;
	update_option( BLTS_LG_CARDS, $c, false );
}

function blts_lg_confirmed_count() {
	return count( array_filter( blts_lg_cards(), function ( $c ) {
		return 'confirmed' === ( $c['st'] ?? '' );
	} ) );
}

function blts_lg_is_captain( $uid, $gid ) {
	return user_can( $uid, 'manage_options' ) || ( $gid && function_exists( 'groups_is_user_admin' ) && ( groups_is_user_admin( $uid, $gid ) || groups_is_user_mod( $uid, $gid ) ) );
}

function blts_lg_url() {
	return home_url( '/groups/' . BLTS_LG_SLUG . '/' );
}

function blts_lg_name( $uid ) {
	return function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( (int) $uid ) : 'Member';
}

/* ---------- Group page ---------- */

function blts_lg_meter_html( $m ) {
	$bar = '<div role="img" aria-label="' . esc_attr( $m['done'] . ' of ' . $m['target'] . ' confirmed' ) . '" style="height:22px;border:2px solid #D4A017;border-radius:4px;overflow:hidden;background:#0f1a30">'
		. '<div style="height:100%;width:' . (int) $m['pct'] . '%;background:repeating-linear-gradient(45deg,#D4A017 0 10px,#e8c24a 10px 20px)"></div></div>';
	$pace = $m['met'] ? '&#10004; Goal met.' : ( $m['days'] > 0 ? esc_html( $m['left'] . ' to go · ' . $m['days'] . ' days left · about ' . $m['per_week'] . ' a week' ) : esc_html( 'Deadline passed · ' . $m['left'] . ' short' ) );
	return '<p style="font-size:1.6em;margin:.2em 0"><b>' . (int) $m['done'] . '</b> of ' . (int) $m['target'] . ' confirmed (' . (int) $m['pct'] . '%)</p>' . $bar . '<p class="muted">' . $pace . '</p>';
}

function blts_lg_page_html( $gid, $uid ) {
	$s      = blts_lg_settings();
	$member = $uid && groups_is_user_member( $uid, $gid );
	$cap    = $uid && blts_lg_is_captain( $uid, $gid );
	$m      = blts_lg_meter( blts_lg_confirmed_count(), (int) $s['target'], current_time( 'Y-m-d' ), $s['deadline'] );
	$h      = '<div class="card"><h3>Goal: ' . esc_html( (int) $s['target'] . ' ' . $s['goal'] . ' by ' . gmdate( 'F j, Y', strtotime( $s['deadline'] ) ) ) . '</h3>'
		. '<p class="muted">Bill: ' . esc_html( $s['bill'] ) . '. Only letters confirmed by another member count.</p>' . blts_lg_meter_html( $m ) . '</div>';
	if ( isset( $_GET['blts_lg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only
		$h .= '<p>&#10004; ' . esc_html( sanitize_text_field( wp_unslash( $_GET['blts_lg'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
	}

	// This week's job.
	$h .= '<div class="card"><h3>This week\'s job</h3><p>' . esc_html( $s['job'] ) . '</p>';
	if ( $cap ) {
		$h .= '<details><summary>Change this week\'s job (captains)</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="blts_lg_job">' . wp_nonce_field( 'blts_lg_job', '_wpnonce', true, false )
			. '<textarea name="job" rows="3" style="width:100%">' . esc_textarea( $s['job'] ) . '</textarea><button class="button">Save the job</button></form></details>';
	}
	$h .= '</div>';

	// Log a letter.
	$h .= '<div class="card"><h3>Log my letter</h3>';
	if ( ! $uid ) {
		$h .= '<p><a class="button" href="' . esc_url( home_url( '/register/' ) ) . '">Join free</a> <a href="' . esc_url( wp_login_url( blts_lg_url() ) ) . '">or sign in</a> to log your letter.</p>';
	} elseif ( ! $member ) {
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="blts_lg_join">' . wp_nonce_field( 'blts_lg_join', '_wpnonce', true, false )
			. '<button class="button button-primary">Join ' . esc_html( $s['name'] ) . ' (free)</button></form><p class="muted">No GitHub needed. Then log your letter here.</p>';
	} else {
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="blts_lg_log">' . wp_nonce_field( 'blts_lg_log', '_wpnonce', true, false )
			. '<p><label>Who you wrote (title, name and district or state)<br><input type="text" name="office" maxlength="80" required placeholder="Rep. Jane Doe (KS-4)" style="width:100%"></label></p>'
			. '<p><label>Date sent<br><input type="date" name="date" required max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '"></label></p><p>How you sent it<br>';
		foreach ( blts_lg_hows() as $k => $label ) {
			$h .= '<label style="margin-right:12px"><input type="radio" name="how" value="' . esc_attr( $k ) . '"' . ( 'mail' === $k ? ' checked' : '' ) . '> ' . esc_html( $label ) . '</label>';
		}
		$h .= '</p><p><label><input type="checkbox" name="mine" value="1" required> I wrote it about one issue, signed it as myself, and sent it.</label></p>'
			. '<p class="muted">Don\'t type your address, phone or the letter itself. Your call sign shows; another member confirms the card.</p>'
			. '<button class="button button-primary">Log my letter</button></form>';
	}
	$h .= '</div>';

	// Cards.
	$cards = blts_lg_cards();
	uasort( $cards, function ( $a, $b ) {
		return (int) $b['t'] <=> (int) $a['t'];
	} );
	$h .= '<div class="card"><h3>Letter cards</h3>';
	if ( ! $cards ) {
		$h .= '<p class="muted">No letters logged yet. Be the first.</p>';
	} else {
		$h .= '<div style="overflow-x:auto"><table class="mtable"><tr><th>Call sign</th><th>Wrote</th><th>Sent</th><th>How</th><th>Status</th></tr>';
		foreach ( array_slice( $cards, 0, 50, true ) as $id => $c ) {
			if ( 'withdrawn' === $c['st'] ) {
				continue;
			}
			if ( 'confirmed' === $c['st'] ) {
				$st = '&#10004; Confirmed by ' . esc_html( blts_lg_name( $c['by'] ) ) . ( ! empty( $c['issue'] ) ? ' &middot; <a href="' . esc_url( 'https://github.com/' . BLTS_LG_REPO . '/issues/' . (int) $c['issue'] ) . '" target="_blank" rel="noopener">record</a>' : '' );
			} else {
				$st = '&#9203; Waiting for a second check';
				if ( blts_lg_can_confirm( $c, $uid, $member ) ) {
					$st .= ' ' . blts_lg_button( 'confirm', $id, 'Confirm' );
				}
				if ( (int) $c['uid'] === (int) $uid || $cap ) {
					$st .= ' ' . blts_lg_button( 'withdraw', $id, 'Withdraw' );
				}
			}
			$h .= '<tr><td>' . esc_html( blts_lg_name( $c['uid'] ) ) . '</td><td>' . esc_html( $c['office'] ) . '</td><td>' . esc_html( $c['date'] ) . '</td><td>' . esc_html( blts_lg_hows()[ $c['how'] ] ?? '' ) . '</td><td>' . $st . '</td></tr>';
		}
		$h .= '</table></div><p class="muted">Confirm a card when you trust it was sent (you asked them, or saw the sent letter with personal details covered). Don\'t confirm your own.</p>';
	}
	$h .= '</div>';
	$h .= '<p class="muted">Want to do more? The next step is a seat on <a href="' . esc_url( home_url( '/groups/team-america/' ) ) . '">Team America</a>.</p>';
	return $h;
}

function blts_lg_button( $do, $id, $label ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="blts_lg_card">'
		. '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">'
		. wp_nonce_field( 'blts_lg_card_' . $id, '_wpnonce', true, false ) . '<button class="button button-small">' . esc_html( $label ) . '</button></form>';
}

add_action( 'bp_before_group_home_content', function () {
	if ( ! function_exists( 'bp_get_current_group_slug' ) || BLTS_LG_SLUG !== bp_get_current_group_slug() ) {
		return;
	}
	$gid = (int) bp_get_current_group_id();
	echo blts_css() . blts_page_css() . '<div class="blts">' . blts_lg_page_html( $gid, get_current_user_id() ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
}, 5 );

/* ---------- Handlers ---------- */

function blts_lg_back( $msg ) {
	wp_safe_redirect( add_query_arg( 'blts_lg', rawurlencode( $msg ), blts_lg_url() ) );
	exit;
}

add_action( 'admin_post_blts_lg_join', function () {
	check_admin_referer( 'blts_lg_join' );
	$uid = get_current_user_id();
	$gid = blts_lg_gid();
	if ( $uid && $gid && ! groups_is_user_member( $uid, $gid ) ) {
		groups_join_group( $gid, $uid ); // the site's join button is turned off for team groups, so the listener group has its own
	}
	blts_lg_back( 'Welcome! You\'re in. Log your letter below.' );
} );

/** True on the listener group's pages (the GitHub reminder bar stays off there: listeners don't need GitHub). */
function blts_on_listener_page() {
	return function_exists( 'bp_get_current_group_slug' ) && BLTS_LG_SLUG === bp_get_current_group_slug();
}

add_action( 'admin_post_blts_lg_job', function () {
	check_admin_referer( 'blts_lg_job' );
	$uid = get_current_user_id();
	if ( ! blts_lg_is_captain( $uid, blts_lg_gid() ) ) {
		blts_lg_back( 'Only captains can change the job.' );
	}
	$s           = blts_lg_settings();
	$s['job']    = substr( sanitize_textarea_field( wp_unslash( $_POST['job'] ?? '' ) ), 0, 600 );
	$s['job_by'] = $uid;
	$s['job_at'] = time();
	update_option( BLTS_LG_OPT, $s, false );
	blts_lg_back( 'This week\'s job is saved.' );
} );

add_action( 'admin_post_blts_lg_log', function () {
	check_admin_referer( 'blts_lg_log' );
	$uid = get_current_user_id();
	$gid = blts_lg_gid();
	if ( ! $uid || ! $gid || ! groups_is_user_member( $uid, $gid ) ) {
		blts_lg_back( 'Join the group first.' );
	}
	$office = blts_lg_office( wp_unslash( $_POST['office'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned by blts_lg_office
	$date   = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
	$how    = sanitize_key( wp_unslash( $_POST['how'] ?? '' ) );
	$today  = current_time( 'Y-m-d' );
	if ( '' === $office || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > $today || $date < '2026-12-01' || ! isset( blts_lg_hows()[ $how ] ) || empty( $_POST['mine'] ) ) {
		blts_lg_back( 'Fill in who you wrote, the date (not in the future) and how you sent it, and check the box.' );
	}
	$mine = array_filter( blts_lg_cards(), function ( $c ) use ( $uid, $today ) {
		return (int) $c['uid'] === (int) $uid && gmdate( 'Y-m-d', (int) $c['t'] + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) === $today;
	} );
	if ( count( $mine ) >= BLTS_LG_PERDAY ) {
		blts_lg_back( 'That\'s ' . BLTS_LG_PERDAY . ' letters today. Log the rest tomorrow.' );
	}
	foreach ( blts_lg_cards() as $c ) {
		if ( (int) $c['uid'] === (int) $uid && strtolower( $c['office'] ) === strtolower( $office ) && $c['date'] === $date && 'withdrawn' !== $c['st'] ) {
			blts_lg_back( 'You already logged that letter.' );
		}
	}
	$id = 'c' . time() . wp_rand( 100, 999 );
	blts_lg_put_card( $id, array( 'uid' => $uid, 'office' => $office, 'date' => $date, 'how' => $how, 't' => time(), 'st' => 'pending', 'by' => 0, 'at' => 0, 'issue' => 0 ) );
	blts_lg_back( 'Logged. Ask another member to confirm it.' );
} );

add_action( 'admin_post_blts_lg_card', function () {
	$id = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
	check_admin_referer( 'blts_lg_card_' . $id );
	$uid   = get_current_user_id();
	$gid   = blts_lg_gid();
	$cards = blts_lg_cards();
	$c     = $cards[ $id ] ?? null;
	$do    = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	if ( ! $c || ! $gid ) {
		blts_lg_back( 'That card is gone.' );
	}
	if ( 'withdraw' === $do && 'pending' === $c['st'] && ( (int) $c['uid'] === $uid || blts_lg_is_captain( $uid, $gid ) ) ) {
		$c['st'] = 'withdrawn';
		blts_lg_put_card( $id, $c );
		blts_lg_back( 'Withdrawn.' );
	}
	if ( 'confirm' === $do && blts_lg_can_confirm( $c, $uid, groups_is_user_member( $uid, $gid ) ) ) {
		$c['st']    = 'confirmed';
		$c['by']    = $uid;
		$c['at']    = time();
		$c['issue'] = blts_lg_file( $c );
		blts_lg_put_card( $id, $c );
		blts_lg_back( 'Confirmed. The meter moved.' );
	}
	blts_lg_back( 'Nothing changed.' );
} );

/** File a confirmed card on GitHub as a closed issue. Returns the issue number, or 0 (the card still counts). */
function blts_lg_file( $c ) {
	if ( ! function_exists( 'blts_vote_api' ) ) {
		return 0;
	}
	$s    = blts_lg_settings();
	$body = "Listener letter card (logged on BlueprintLiberty.com).\n\n"
		. '- Group: ' . $s['name'] . "\n- Bill: " . $s['bill'] . "\n- Call sign: " . blts_lg_name( $c['uid'] ) . "\n- Wrote: " . $c['office']
		. "\n- Sent: " . $c['date'] . ' (' . ( blts_lg_hows()[ $c['how'] ] ?? '' ) . ")\n- Confirmed by: " . blts_lg_name( $c['by'] ) . "\n\nCall signs only. No addresses or letter text are stored.";
	$r    = blts_vote_api( 'POST', '/repos/' . BLTS_LG_REPO . '/issues', array(
		'title'  => '[Listener letter] ' . blts_lg_name( $c['uid'] ) . ' → ' . $c['office'] . ', ' . $c['date'],
		'body'   => $body,
		'labels' => array( BLTS_LG_LABEL ),
	) );
	$n    = 201 === $r['code'] ? (int) ( $r['data']['number'] ?? 0 ) : 0;
	if ( $n ) {
		blts_vote_api( 'PATCH', '/repos/' . BLTS_LG_REPO . '/issues/' . $n, array( 'state' => 'closed', 'state_reason' => 'completed' ) );
	}
	return $n;
}

/* ---------- Admin: Tools > Listener Group ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Listener Group', 'Listener Group', 'manage_options', 'blts-listeners', 'blts_lg_admin_page' );
} );

add_action( 'admin_post_blts_lg_admin', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'blts_lg_admin' );
	$s = blts_lg_settings();
	if ( isset( $_POST['create'] ) && ! blts_lg_gid() && function_exists( 'groups_create_group' ) ) {
		$gid = (int) groups_create_group( array(
			'creator_id'   => get_current_user_id(),
			'name'         => $s['name'],
			'slug'         => BLTS_LG_SLUG,
			'description'  => 'Exit Point listeners working toward one goal: ' . (int) $s['target'] . ' ' . $s['goal'] . ' by ' . gmdate( 'F j, Y', strtotime( $s['deadline'] ) ) . '. Free to join. Each episode names the week\'s job; log your letter here and another member confirms it.',
			'status'       => 'public',
			'enable_forum' => false,
		) );
		if ( $gid ) {
			groups_update_groupmeta( $gid, 'invite_status', 'members' );
		}
	} else {
		$s['target']   = max( 1, min( 100000, (int) ( $_POST['target'] ?? 100 ) ) );
		$d             = sanitize_text_field( wp_unslash( $_POST['deadline'] ?? '' ) );
		$s['deadline'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : $s['deadline'];
		update_option( BLTS_LG_OPT, $s, false );
	}
	wp_safe_redirect( admin_url( 'tools.php?page=blts-listeners&saved=1' ) );
	exit;
} );

function blts_lg_admin_page() {
	$s   = blts_lg_settings();
	$gid = blts_lg_gid();
	$m   = blts_lg_meter( blts_lg_confirmed_count(), (int) $s['target'], current_time( 'Y-m-d' ), $s['deadline'] );
	echo '<div class="wrap"><h1>Listener Group</h1><p>A podcaster\'s members at large working toward one count. Pilot: <b>' . esc_html( $s['name'] ) . '</b>.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="blts_lg_admin">';
	wp_nonce_field( 'blts_lg_admin' );
	if ( ! $gid ) {
		echo '<p>The group doesn\'t exist yet. Creating it makes a free, public BuddyPress group at /groups/' . esc_html( BLTS_LG_SLUG ) . '/ with you as captain (group admin).</p><p><button class="button button-primary" name="create" value="1">Create ' . esc_html( $s['name'] ) . '</button></p>';
	} else {
		echo '<p>Group: <a href="' . esc_url( blts_lg_url() ) . '">' . esc_html( $s['name'] ) . '</a> · ' . (int) groups_get_total_member_count( $gid ) . ' members · ' . (int) $m['done'] . ' of ' . (int) $m['target'] . ' confirmed.</p>';
		echo '<table class="form-table"><tr><th>Target</th><td><input type="number" name="target" min="1" value="' . (int) $s['target'] . '"> ' . esc_html( $s['goal'] ) . '</td></tr>'
			. '<tr><th>Deadline</th><td><input type="date" name="deadline" value="' . esc_attr( $s['deadline'] ) . '"></td></tr></table><p><button class="button button-primary">Save</button></p>';
		echo '<p class="description">Co-captain: promote a member to group moderator in the group\'s Manage › Members screen. Moderators can change the job and withdraw cards.</p>';
	}
	echo '</form><p class="description">Confirmed cards are filed on GitHub as closed issues in ' . esc_html( BLTS_LG_REPO ) . ' (label ' . esc_html( BLTS_LG_LABEL ) . ').</p></div>';
}
