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
const BLTS_LG_META   = 'blts_lg_walk'; // user meta: steps marked done by hand (find, sent)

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
		. '<p class="muted">Bill: ' . esc_html( $s['bill'] ) . '. Only letters confirmed by another member count.</p><div id="blts-lg-meter">' . blts_lg_meter_html( $m ) . '</div><p><a href="#" class="button blts-lp-example" hidden>See an example letter: what we\'re sending</a></p></div>';
	$walk   = blts_lg_walk_steps( blts_lg_walk_state( $uid ) );
	if ( ! $walk['finished'] ) { // the walkthrough sits on top until the member's first letter is confirmed
		$h .= blts_lg_walk_html( $uid ) . blts_lg_walk_js();
	} else {
		$h .= '<details class="story"><summary>&#10004; Get started: done. Show the steps (step 7 is how to join a team)</summary>' . blts_lg_walk_html( $uid ) . blts_lg_walk_js() . '</details>';
	}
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

	// Log a letter (after the walkthrough; before that, step 5 of the walkthrough does it).
	if ( $walk['finished'] ) {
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
	}

	// Cards.
	$h .= blts_lg_cards_html( $uid, $member, $cap );
	$lpb = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	if ( $lpb && ! empty( $lpb['ltr'] ) && function_exists( 'blts_rp_listener_html' ) ) {
		$h .= blts_rp_listener_html( $lpb['ltr'] ); // 0.67.0
	}
	return $h . '<p class="muted">Want to do more? The next step is a seat on <a href="' . esc_url( home_url( '/groups/team-america/' ) ) . '">Team America</a>.</p>';
}

/** The Letter cards box (refreshed in place after a walkthrough action). */
function blts_lg_cards_html( $uid, $member, $cap ) {
	$cards = blts_lg_cards();
	uasort( $cards, function ( $a, $b ) {
		return (int) $b['t'] <=> (int) $a['t'];
	} );
	$h = '<div class="card" id="blts-lg-cards"><h3>Letter cards</h3>';
	if ( ! $cards ) {
		$h .= '<p class="muted">No letters logged yet. Be the first.</p>';
	} else {
		$h .= '<div style="overflow-x:auto"><table class="mtable"><tr><th>Call sign</th><th>Wrote</th><th>Sent</th><th>How</th><th>Status</th></tr>';
		foreach ( array_slice( $cards, 0, 50, true ) as $id => $c ) {
			if ( 'withdrawn' === $c['st'] ) {
				continue;
			}
			if ( 'confirmed' === $c['st'] ) {
				$st = '&#10004; Confirmed by ' . esc_html( blts_lg_name( $c['by'] ) ) . ( ! empty( $c['issue'] ) ? ' &middot; <a href="' . esc_url( is_numeric( $c['issue'] ) ? 'https://github.com/' . BLTS_LG_REPO . '/issues/' . (int) $c['issue'] : (string) $c['issue'] ) . '" target="_blank" rel="noopener">record</a>' : '' );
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
	return $h . '</div>';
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

/* ---------- The walkthrough panel (0.63.0, James 2026-12-31) ---------- */

/** The member's U.S. House district from My Districts ("KS-4"), or "". */
function blts_lg_house( $uid ) {
	if ( ! $uid || ! function_exists( 'blts_district_values' ) ) {
		return '';
	}
	foreach ( blts_district_values( $uid ) as $name => $v ) {
		if ( '' !== trim( (string) $v ) && preg_match( '/(u\.?s\.?|congress)/i', $name ) && preg_match( '/house|congress/i', $name ) ) {
			return trim( (string) $v );
		}
	}
	return '';
}

/** The member's state for blts_lg_walk_steps(). */
function blts_lg_walk_state( $uid ) {
	$gid  = blts_lg_gid();
	$mark = $uid ? (array) get_user_meta( $uid, BLTS_LG_META, true ) : array();
	$st   = array( 'in' => $uid > 0, 'member' => $uid && $gid && groups_is_user_member( $uid, $gid ), 'house' => '' !== blts_lg_house( $uid ), 'find' => ! empty( $mark['find'] ), 'sent' => ! empty( $mark['sent'] ), 'logged' => false, 'confirmed' => false );
	foreach ( blts_lg_cards() as $c ) {
		if ( $uid && (int) $c['uid'] === (int) $uid && 'withdrawn' !== $c['st'] ) {
			$st['logged']     = true;
			$st['confirmed'] = $st['confirmed'] || 'confirmed' === $c['st'];
		}
	}
	$st['gh']       = $uid && function_exists( 'blts_needs_github' ) && ! blts_needs_github( $uid );
	$st['verified'] = $uid && function_exists( 'blts_gh_ok' ) && blts_gh_ok( $uid );
	$req            = $uid && function_exists( 'blts_join_get' ) ? blts_join_get( 'team-america', $uid ) : null;
	$st['asked']    = ( $req && in_array( $req['st'] ?? '', array( 'wait', 'yes' ), true ) ) || ( $uid && function_exists( 'blts_is_team_member' ) && blts_is_team_member( $uid ) );
	return $st;
}

function blts_lg_walk_titles() {
	return array( 1 => 'Make your free account', 2 => 'Join the group', 3 => 'Find your members of Congress', 4 => 'Write and send your letter', 5 => 'Log it', 6 => 'Get it confirmed', 7 => 'Ready for a team? (optional)' );
}

/** A button that runs one step in the background (JavaScript) or posts normally (no JavaScript). */
function blts_lg_walk_btn( $do, $label, $fields = array(), $primary = true ) {
	$h = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="blts-walk-act" data-do="' . esc_attr( $do ) . '" style="display:inline-block;margin:6px 8px 6px 0">';
	$h .= '<input type="hidden" name="action" value="' . esc_attr( 'mark' === $do ? 'blts_lg_mark' : 'blts_lg_' . $do ) . '">' . wp_nonce_field( 'join' === $do ? 'blts_lg_join' : 'blts_lg_walk', '_wpnonce', true, false );
	foreach ( $fields as $k => $v ) {
		$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	return $h . '<button class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
}

function blts_lg_ai_prompt( $s ) {
	return "Help me write a one-page letter to one of my members of Congress (I'll tell you who) asking them to cosponsor " . $s['bill'] . ", or its new number in the 120th Congress.\n\n"
		. "Use these sources and check facts against them:\n- The bill on congress.gov (search \"H.R. 25 FairTax\")\n- https://github.com/RuntimeRepublic/Team-America (our team's goal and notes)\n- https://github.com/RuntimeRepublic/AGCL-Control-Documents (Point 1)\n\n"
		. "Rules:\n- One issue only: ask them to cosponsor the FairTax.\n- I'm writing as an individual, not for a group.\n- Plain language, under 300 words, polite, one clear ask, with the bill number.\n- No made-up facts or numbers; mark anything you can't check.\n- Never include account numbers or anything private.\n\n"
		. 'Before you write, ask me my name, my city and state, who I am writing to, and one sentence on why this matters to me.';
}

function blts_lg_walk_html( $uid, $msg = '' ) {
	$s     = blts_lg_settings();
	$st    = blts_lg_walk_state( $uid );
	$w     = blts_lg_walk_steps( $st );
	$t     = blts_lg_walk_titles();
	$h     = '<div class="card" id="blts-walk" data-current="' . (int) $w['current'] . '"><h3>Get started: ' . ( $w['finished'] ? '&#10004; you\'re in' : 'step ' . (int) $w['current'] . ' of 6' ) . '</h3>';
	$h    .= '<ol class="blts-walk-bar" style="display:flex;flex-wrap:wrap;gap:6px;list-style:none;padding:0;margin:0 0 10px">';
	foreach ( $t as $i => $title ) {
		$mark = $w['done'][ $i ] ? '&#10004;' : (string) $i;
		$h   .= '<li><button type="button" class="blts-walk-go" data-step="' . (int) $i . '" aria-label="' . esc_attr( 'Step ' . $i . ': ' . $title . ( $w['done'][ $i ] ? ' (done)' : '' ) ) . '" style="min-width:34px;border:2px solid #D4A017;border-radius:16px;padding:2px 10px;background:' . ( $i === $w['current'] ? '#D4A017;color:#1B2A4A' : 'transparent;color:inherit' ) . ';font-weight:700' . ( 7 === $i ? ';border-style:dashed' : '' ) . '">' . $mark . '</button></li>';
	}
	$h .= '</ol>';
	if ( '' !== $msg ) {
		$h .= '<p role="status">' . esc_html( $msg ) . '</p>';
	}
	$panes = array();

	// 1. Account.
	$panes[1] = $st['in']
		? '<p>&#10004; You\'re signed in as <b>' . esc_html( blts_lg_name( $uid ) ) . '</b>.</p>'
		: '<p>Help send <b>' . (int) $s['target'] . ' ' . esc_html( $s['goal'] ) . '</b> by ' . esc_html( gmdate( 'F j, Y', strtotime( $s['deadline'] ) ) ) . '. It\'s free, and you don\'t need GitHub.</p>'
			. '<p>Pick a <b>call sign</b> (the only name the site shows), add your email and ZIP code, then click the link in the email we send. It brings you back here.</p>'
			. '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'redirect_to', rawurlencode( blts_lg_url() ), home_url( '/register/' ) ) ) . '">Make my free account</a> <a href="' . esc_url( wp_login_url( blts_lg_url() ) ) . '">I already have one: sign in</a></p>';

	// 2. Join.
	$panes[2] = $st['member'] ? '<p>&#10004; You\'re in ' . esc_html( $s['name'] ) . '.</p>' : '<p>One click. No GitHub needed.</p>' . blts_lg_walk_btn( 'join', 'Join ' . $s['name'] . ' (free)' );

	// 3. Find your members of Congress.
	$county = $uid && function_exists( 'blts_profile_field' ) ? (string) blts_profile_field( BLTS_COUNTY_FIELD, $uid ) : '';
	$code   = blts_state_code( $county );
	$house  = blts_lg_house( $uid );
	$panes[3] = ( '' !== $house ? '<p>&#10004; Already in your profile: U.S. House district <b>' . esc_html( $house ) . '</b>' . ( '' !== $code ? ', state <b>' . esc_html( $code ) . '</b>' : '' ) . '. Nothing to do here.</p>' : '' ) . '<p>You have <b>one U.S. Representative and two U.S. Senators</b>. Write any one of them (or all three, one letter each).</p><ul>'
		. ( '' !== $house ? '<li>Your U.S. House district (from My Districts): <b>' . esc_html( $house ) . '</b></li>' : '' )
		. '<li><a href="https://www.house.gov/representatives/find-your-representative" target="_blank" rel="noopener">Find your Representative (house.gov)</a></li>'
		. '<li><a href="' . esc_url( '' !== $code ? 'https://www.senate.gov/states/' . $code . '/intro.htm' : 'https://www.senate.gov/senators/senators-contact.htm' ) . '" target="_blank" rel="noopener">Your Senators' . ( '' !== $code ? ' (' . esc_html( $code ) . ')' : '' ) . ' (senate.gov)</a></li></ul>'
		. ( $uid && '' === $house && function_exists( 'blts_user_url' ) ? '<p class="muted">Tip: fill in <a href="' . esc_url( blts_user_url( $uid ) . 'settings/profile/#blts-districts' ) . '">My Districts</a> and your district shows here next time. Only you see it.</p>' : '' )
		. ( $st['member'] && '' === $house ? blts_lg_walk_btn( 'mark', 'Got it: next', array( 'step' => 'find' ) ) : '' );

	// 4. Write and send: the letter PDF (0.64.0) when the back file loads, otherwise the plain prompt.
	$lp       = function_exists( 'blts_lp_step_html' ) ? blts_lp_step_html( $st['member'] ) : '';
	$panes[4] = ( '' !== $lp ? $lp : '<p>Copy this into your own AI (Claude, ChatGPT or Grok). It asks you a few questions, then writes the letter. Read it, make it yours, sign it, and send it.</p>'
		. '<textarea readonly rows="9" style="width:100%" id="blts-walk-prompt">' . esc_textarea( blts_lg_ai_prompt( $s ) ) . '</textarea>'
		. '<p><button type="button" class="button" onclick="var t=document.getElementById(\'blts-walk-prompt\');t.select();try{navigator.clipboard.writeText(t.value)}catch(e){document.execCommand(\'copy\')}this.textContent=\'Copied\'">Copy for my AI</button></p>'
		. '<p class="muted">Mail is strongest; an office web form is fastest. Sign it as yourself. Don\'t paste the letter here.</p>' )
		. ( $st['member'] ? blts_lg_walk_btn( 'mark', 'I sent it: next', array( 'step' => 'sent' ) ) : '' );

	// 5. Log it.
	if ( $st['logged'] ) {
		$panes[5] = '<p>&#10004; Your letter card is logged.</p>';
	} elseif ( $st['member'] ) {
		$panes[5] = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="blts-walk-act" data-do="log"><input type="hidden" name="action" value="blts_lg_log">' . wp_nonce_field( 'blts_lg_log', '_wpnonce', true, false )
			. '<p><label>Who you wrote (title, name and district or state)<br><input type="text" name="office" maxlength="80" required placeholder="Rep. Jane Doe (KS-4)" style="width:100%"></label></p>'
			. '<p><label>Date sent<br><input type="date" name="date" required max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '"></label></p><p>How you sent it<br>';
		foreach ( blts_lg_hows() as $k => $label ) {
			$panes[5] .= '<label style="margin-right:12px"><input type="radio" name="how" value="' . esc_attr( $k ) . '"' . ( 'mail' === $k ? ' checked' : '' ) . '> ' . esc_html( $label ) . '</label>';
		}
		$panes[5] .= '</p>' . ( function_exists( 'blts_lp_card_fields_html' ) ? blts_lp_card_fields_html() : '' ) . '<p><label><input type="checkbox" name="mine" value="1" required> I wrote it about one issue, signed it as myself, and sent it.</label></p>'
			. '<p class="muted">No address, phone or letter text. Your call sign shows.</p><button class="button button-primary">Log my letter</button></form>';
	} else {
		$panes[5] = '<p class="muted">Join the group first (step 2).</p>';
	}

	// 6. Confirmed.
	$waiting = array();
	foreach ( blts_lg_cards() as $id => $c ) {
		if ( blts_lg_can_confirm( $c, $uid, $st['member'] ) ) {
			$waiting[ $id ] = $c;
		}
	}
	$panes[6] = $st['confirmed']
		? '<p>&#10004; Your letter is confirmed and counts on the meter. Thank you! Share this page with one friend: <b>' . esc_html( blts_lg_url() ) . '</b></p>'
		: '<p>Ask another listener to confirm your card (they click Confirm when they trust it was sent). While you wait, confirm someone else\'s.</p>';
	if ( $waiting ) {
		$panes[6] .= '<ul>';
		foreach ( array_slice( $waiting, 0, 5, true ) as $id => $c ) {
			$panes[6] .= '<li>' . esc_html( blts_lg_name( $c['uid'] ) . ' wrote ' . $c['office'] . ' on ' . $c['date'] ) . ' ' . blts_lg_walk_btn( 'confirm', 'Confirm', array( 'id' => $id ), false ) . '</li>';
		}
		$panes[6] .= '</ul>';
	}

	// 7. Optional: a team.
	$row      = function ( $ok, $text ) {
		return '<li>' . ( $ok ? '&#10004; ' : '&#9744; ' ) . $text . '</li>';
	};
	$panes[7] = '<p>Want to do more than one letter? Team members work on GitHub with their own AI. Here\'s what a seat on <b>Team America</b> takes:</p><ol style="list-style:none;padding-left:0">'
		. $row( $st['gh'], 'Make a free GitHub account (<a href="https://github.com/signup" target="_blank" rel="noopener">github.com/signup</a>) and add your GitHub username to your profile' . ( $uid && function_exists( 'blts_github_edit_url' ) ? ' (<a href="' . esc_url( blts_github_edit_url( $uid ) ) . '">add it</a>)' : '' ) )
		. $row( $st['verified'], 'Prove the GitHub name is yours (your profile shows how)' )
		. $row( $st['asked'], 'Click <b>Ask to join</b> on the <a href="' . esc_url( home_url( '/groups/team-america/' ) ) . '">Team America</a> page' )
		. '<li>&#9744; After a team admin approves: accept GitHub\'s invitation email. The team adds your call sign and roster file, and the team group opens for you.</li></ol>'
		. '<p class="muted">Optional. Listeners who stop at step 6 are done.</p>';

	foreach ( $panes as $i => $body ) {
		$h .= '<section class="blts-walk-step" data-step="' . (int) $i . '"' . ( $i === $w['current'] ? '' : ' data-off="1"' ) . '><h4 tabindex="-1">Step ' . (int) $i . ': ' . esc_html( $t[ $i ] ) . ( $w['done'][ $i ] ? ' &#10004;' : '' ) . '</h4>' . $body . '</section>';
	}
	$h .= '<p class="blts-walk-nav" hidden><button type="button" class="button blts-walk-prev">&larr; Back</button> <button type="button" class="button blts-walk-next">Next &rarr;</button></p></div>';
	return $h;
}

/** The script: one step at a time, Back/Next, and step actions sent in the background. Without JavaScript every step shows. */
function blts_lg_walk_js() {
	$cfg = array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'blts_lg_walk' ) );
	return '<style>.blts-walk-js .blts-walk-step[data-off]{display:none}</style><script>(function(){var cfg=' . wp_json_encode( $cfg ) . ';'
		. 'function box(){return document.getElementById("blts-walk")}'
		. 'function show(n,focus){var b=box();if(!b)return;b.classList.add("blts-walk-js");var S=b.querySelectorAll(".blts-walk-step"),max=S.length;n=Math.max(1,Math.min(max,n));b.dataset.shown=n;'
		. 'S.forEach(function(s){if(+s.dataset.step===n){s.removeAttribute("data-off")}else{s.setAttribute("data-off","1")}});'
		. 'b.querySelectorAll(".blts-walk-go").forEach(function(g){g.setAttribute("aria-current",+g.dataset.step===n?"step":"false")});'
		. 'var nav=b.querySelector(".blts-walk-nav");nav.hidden=false;nav.querySelector(".blts-walk-prev").disabled=n<=1;nav.querySelector(".blts-walk-next").disabled=n>=max;'
		. 'if(focus){var h=b.querySelector(".blts-walk-step[data-step=\""+n+"\"] h4");if(h)h.focus()}}'
		. 'function wire(){var b=box();if(!b)return;show(+b.dataset.current,false);'
		. 'b.addEventListener("click",function(e){var g=e.target.closest(".blts-walk-go");if(g){show(+g.dataset.step,true)}'
		. 'if(e.target.closest(".blts-walk-prev"))show(+b.dataset.shown-1,true);if(e.target.closest(".blts-walk-next"))show(+b.dataset.shown+1,true)});'
		. 'b.addEventListener("submit",function(e){var f=e.target.closest(".blts-walk-act");if(!f||!window.fetch)return;e.preventDefault();var d=new FormData(f);d.set("action","blts_lg");d.set("do",f.dataset.do);d.set("nonce",cfg.nonce);'
		. 'var btn=f.querySelector("button");if(btn){btn.disabled=true;btn.textContent="Working..."}'
		. 'fetch(cfg.url,{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json()}).then(function(j){var tmp=document.createElement("div");tmp.innerHTML=j.panel;b.replaceWith(tmp.firstElementChild);'
		. 'var m=document.getElementById("blts-lg-meter");if(m&&j.meter)m.innerHTML=j.meter;var c=document.getElementById("blts-lg-cards");if(c&&j.cards){var t2=document.createElement("div");t2.innerHTML=j.cards;c.replaceWith(t2.firstElementChild)}wire();if(window.bltsLpAfter)window.bltsLpAfter();var nb=box();show(+nb.dataset.current,true)}).catch(function(){f.submit()})})}'
		. 'if(document.readyState!=="loading")wire();else document.addEventListener("DOMContentLoaded",wire)})();</script>';
}

/* ---------- Actions (shared by the plain forms and the walkthrough's background calls) ---------- */

function blts_lg_back( $msg ) {
	wp_safe_redirect( add_query_arg( 'blts_lg', rawurlencode( $msg ), blts_lg_url() ) );
	exit;
}

/** True on the listener group's pages (the GitHub reminder bars stay off there: listeners don't need GitHub). */
function blts_on_listener_page() {
	return function_exists( 'bp_get_current_group_slug' ) && BLTS_LG_SLUG === bp_get_current_group_slug();
}

function blts_lg_do_join( $uid ) {
	$gid = blts_lg_gid();
	if ( ! $uid || ! $gid ) {
		return array( false, 'Sign in first.' );
	}
	if ( ! groups_is_user_member( $uid, $gid ) ) {
		groups_join_group( $gid, $uid ); // the site's join button is turned off for team groups, so the listener group has its own
	}
	return array( true, 'Welcome! You\'re in.' );
}

function blts_lg_do_log( $uid, $post ) {
	$gid = blts_lg_gid();
	if ( ! $uid || ! $gid || ! groups_is_user_member( $uid, $gid ) ) {
		return array( false, 'Join the group first.' );
	}
	$office = blts_lg_office( wp_unslash( $post['office'] ?? '' ) );
	$date   = sanitize_text_field( wp_unslash( $post['date'] ?? '' ) );
	$how    = sanitize_key( wp_unslash( $post['how'] ?? '' ) );
	$today  = current_time( 'Y-m-d' );
	if ( '' === $office || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > $today || $date < '2026-12-01' || ! isset( blts_lg_hows()[ $how ] ) || empty( $post['mine'] ) ) {
		return array( false, 'Fill in who you wrote, the date (not in the future) and how you sent it, and check the box.' );
	}
	$off  = (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	$mine = 0;
	foreach ( blts_lg_cards() as $c ) {
		if ( (int) $c['uid'] !== (int) $uid || 'withdrawn' === $c['st'] ) {
			continue;
		}
		if ( strtolower( $c['office'] ) === strtolower( $office ) && $c['date'] === $date ) {
			return array( false, 'You already logged that letter.' );
		}
		$mine += gmdate( 'Y-m-d', (int) $c['t'] + $off ) === $today ? 1 : 0;
	}
	if ( $mine >= BLTS_LG_PERDAY ) {
		return array( false, 'That\'s ' . BLTS_LG_PERDAY . ' letters today. Log the rest tomorrow.' );
	}
	$id = 'c' . time() . wp_rand( 100, 999 );
	$extra = blts_lg_card_extra( $post );
	blts_lg_put_card( $id, array( 'uid' => $uid, 'office' => $office, 'date' => $date, 'how' => $how, 't' => time(), 'st' => 'pending', 'by' => 0, 'at' => 0, 'issue' => 0 ) + $extra );
	return array( true, 'Logged. Now ask another listener to confirm it.' );
}

function blts_lg_do_card( $uid, $id, $do ) {
	$gid = blts_lg_gid();
	$c   = blts_lg_cards()[ $id ] ?? null;
	if ( ! $c || ! $gid ) {
		return array( false, 'That card is gone.' );
	}
	if ( 'withdraw' === $do && 'pending' === $c['st'] && ( (int) $c['uid'] === (int) $uid || blts_lg_is_captain( $uid, $gid ) ) ) {
		$c['st'] = 'withdrawn';
		blts_lg_put_card( $id, $c );
		return array( true, 'Withdrawn.' );
	}
	if ( 'confirm' === $do && blts_lg_can_confirm( $c, $uid, groups_is_user_member( $uid, $gid ) ) ) {
		$c['st']    = 'confirmed';
		$c['by']    = $uid;
		$c['at']    = time();
		$c['issue'] = blts_lg_file( $c );
		blts_lg_put_card( $id, $c );
		return array( true, 'Confirmed. The meter moved.' );
	}
	return array( false, 'Nothing changed.' );
}

/** Steps 3 and 4 have no form: the member says "Got it" / "I sent it". */
function blts_lg_do_mark( $uid, $step ) {
	if ( ! $uid || ! in_array( $step, array( 'find', 'sent' ), true ) ) {
		return array( false, 'Nothing changed.' );
	}
	$m          = (array) get_user_meta( $uid, BLTS_LG_META, true );
	$m[ $step ] = time();
	update_user_meta( $uid, BLTS_LG_META, $m );
	return array( true, 'find' === $step ? 'Got it.' : 'Sent. Now log it.' );
}

/** What the letter maker adds to a card (0.64.0): AI service, House/Senate, the sender's bar numbers. Nothing personal. */
function blts_lg_card_extra( $post ) {
	$out = array();
	$svc = strtolower( substr( sanitize_text_field( wp_unslash( $post['svc'] ?? '' ) ), 0, 40 ) );
	if ( 'other' === $svc && '' !== trim( (string) ( $post['svc_other'] ?? '' ) ) ) {
		$svc = 'other:' . strtolower( sanitize_text_field( wp_unslash( $post['svc_other'] ) ) );
	}
	if ( 0 === strpos( $svc, 'other:' ) ) {
		$out['svc'] = 'other:' . preg_replace( '/[^a-z0-9 .-]/', '', substr( $svc, 6, 30 ) );
	} elseif ( function_exists( 'blts_lp_services' ) && isset( blts_lp_services()[ $svc ] ) ) {
		$out['svc'] = $svc;
	}
	$ch = sanitize_key( wp_unslash( $post['chamber'] ?? '' ) );
	if ( in_array( $ch, array( 'house', 'senate' ), true ) ) {
		$out['chamber'] = $ch;
	}
	$bars = is_array( $post['bars'] ?? null ) ? wp_unslash( $post['bars'] ) : json_decode( wp_unslash( (string) ( $post['bars'] ?? '' ) ), true );
	$back = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	if ( is_array( $bars ) && $bars && $back ) {
		$out['bars'] = blts_lp_clean_bars( $bars, $back['bars'] );
		$out['back'] = (string) ( $back['id'] ?? '' );
	}
	return $out;
}

/* ---------- Plain form handlers (no JavaScript) ---------- */

add_action( 'admin_post_blts_lg_join', function () {
	check_admin_referer( 'blts_lg_join' );
	blts_lg_back( blts_lg_do_join( get_current_user_id() )[1] );
} );

add_action( 'admin_post_blts_lg_log', function () {
	check_admin_referer( 'blts_lg_log' );
	blts_lg_back( blts_lg_do_log( get_current_user_id(), $_POST )[1] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field cleaned in blts_lg_do_log
} );

add_action( 'admin_post_blts_lg_card', function () {
	$id = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
	check_admin_referer( 'blts_lg_card_' . $id );
	blts_lg_back( blts_lg_do_card( get_current_user_id(), $id, sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) )[1] );
} );

add_action( 'admin_post_blts_lg_confirm', function () { // the walkthrough's Confirm button without JavaScript
	check_admin_referer( 'blts_lg_walk' );
	blts_lg_back( blts_lg_do_card( get_current_user_id(), sanitize_key( wp_unslash( $_POST['id'] ?? '' ) ), 'confirm' )[1] );
} );

add_action( 'admin_post_blts_lg_mark', function () {
	check_admin_referer( 'blts_lg_walk' );
	blts_lg_back( blts_lg_do_mark( get_current_user_id(), sanitize_key( wp_unslash( $_POST['step'] ?? '' ) ) )[1] );
} );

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

/* ---------- Background calls for the walkthrough (no page reload) ---------- */

add_action( 'wp_ajax_blts_lg', function () {
	check_ajax_referer( 'blts_lg_walk', 'nonce' );
	$uid = get_current_user_id();
	$do  = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	if ( 'join' === $do ) {
		$r = blts_lg_do_join( $uid );
	} elseif ( 'log' === $do ) {
		$r = blts_lg_do_log( $uid, $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned in blts_lg_do_log
	} elseif ( 'confirm' === $do || 'withdraw' === $do ) {
		$r = blts_lg_do_card( $uid, sanitize_key( wp_unslash( $_POST['id'] ?? '' ) ), $do );
	} elseif ( 'mark' === $do ) {
		$r = blts_lg_do_mark( $uid, sanitize_key( wp_unslash( $_POST['step'] ?? '' ) ) );
	} else {
		$r = array( false, 'Unknown step.' );
	}
	wp_send_json( array( 'ok' => $r[0], 'msg' => $r[1], 'panel' => blts_lg_walk_html( $uid, $r[1] ), 'cards' => blts_lg_cards_html( $uid, groups_is_user_member( $uid, blts_lg_gid() ), blts_lg_is_captain( $uid, blts_lg_gid() ) ), 'meter' => blts_lg_meter_html( blts_lg_meter( blts_lg_confirmed_count(), (int) blts_lg_settings()['target'], current_time( 'Y-m-d' ), blts_lg_settings()['deadline'] ) ) ) );
} );

/** File a confirmed card on GitHub as a closed issue. Returns the issue number, or 0 (the card still counts). */
function blts_lg_file( $c ) {
	if ( ! function_exists( 'blts_vote_api' ) ) {
		return 0;
	}
	$s    = blts_lg_settings();
	$body = "Listener letter card (logged on BlueprintLiberty.com).\n\n"
		. '- Group: ' . $s['name'] . "\n- Bill: " . $s['bill'] . "\n- Call sign: " . blts_lg_name( $c['uid'] ) . "\n- Wrote: " . $c['office']
		. "\n- Sent: " . $c['date'] . ' (' . ( blts_lg_hows()[ $c['how'] ] ?? '' ) . ")\n- Confirmed by: " . blts_lg_name( $c['by'] ) . ( ! empty( $c['chamber'] ) ? "\n- Chamber: " . ( 'senate' === $c['chamber'] ? 'U.S. Senate' : 'U.S. House' ) : '' )
		. ( ! empty( $c['svc'] ) ? "\n- AI service: " . $c['svc'] : '' )
		. ( ! empty( $c['bars'] ) ? "\n- Sender's bars (if passed; team number in brackets): " . implode( ', ', array_map( function ( $k, $b ) {
			return $k . ' ' . $b['v'] . ( abs( $b['v'] - $b['team'] ) > 0.0001 ? ' [' . $b['team'] . ']' : '' );
		}, array_keys( $c['bars'] ), $c['bars'] ) ) : '' )
		. "\n\nCall signs only. No addresses or letter text are stored.";
	$back = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	if ( $back && ! empty( $back['issue'] ) ) { // 0.67.0: one record per campaign, on its LTR card
		$cm = blts_vote_api( 'POST', '/repos/' . BLTS_LG_REPO . '/issues/' . (int) $back['issue'] . '/comments', array( 'body' => '**[Listener letter] ' . blts_lg_name( $c['uid'] ) . ' → ' . $c['office'] . ', ' . $c['date'] . "**\n\n" . $body ) );
		if ( 201 === (int) $cm['code'] ) {
			return (string) ( $cm['data']['html_url'] ?? '' );
		}
	}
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
