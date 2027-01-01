<?php
/**
 * Ask to join a team (0.29.0, James 2026-12-27).
 *
 * The member asks on the team's page; a team admin (or a site admin) approves or denies on the same page.
 * Approval gives the admin the two GitHub links that finish the job (call sign file in Team-Registry, roster
 * file in the team repo) plus the RuntimeRepublic org invitation. The roster on GitHub stays the source of
 * truth: the nightly sync adds the member to the group once the roster file is merged.
 * Requests waiting more than 7 days move up to site admins (Longbow). Nothing here sends anything to GitHub.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_JOIN_OPTION = 'blts_join_requests';

/** All requests: "team|uid" => array( uid, team, t, st, by, at ). */
function blts_join_all() {
	$r = get_option( BLTS_JOIN_OPTION, array() );
	return is_array( $r ) ? $r : array();
}

function blts_join_get( $team, $uid ) {
	$all = blts_join_all();
	return $all[ $team . '|' . (int) $uid ] ?? null;
}

function blts_join_put( $team, $uid, $req ) {
	$all = blts_join_all();
	if ( null === $req ) {
		unset( $all[ $team . '|' . (int) $uid ] );
	} else {
		$all[ $team . '|' . (int) $uid ] = $req;
	}
	update_option( BLTS_JOIN_OPTION, $all, false );
}

/** The member's open (waiting) request, if any: array( team slug, request ). One at a time keeps it simple. */
function blts_join_open_for( $uid ) {
	foreach ( blts_join_all() as $req ) {
		if ( (int) $req['uid'] === (int) $uid && 'wait' === $req['st'] ) {
			return $req;
		}
	}
	return null;
}

function blts_join_can_answer( $uid, $gid ) {
	return user_can( $uid, 'manage_options' ) || ( function_exists( 'groups_is_user_admin' ) && groups_is_user_admin( $uid, $gid ) );
}

function blts_join_admin_emails( $gid ) {
	$out = array();
	foreach ( (array) groups_get_group_admins( $gid ) as $a ) {
		$u = get_userdata( (int) $a->user_id );
		if ( $u ) {
			$out[] = $u->user_email;
		}
	}
	return $out ? $out : array( get_option( 'admin_email' ) );
}

function blts_join_mail( $to, $subject, $lines ) {
	wp_mail( $to, $subject, implode( "\n\n", $lines ) . "\n\nBlueprintLiberty.com" );
}

function blts_join_date( $t ) {
	return wp_date( 'M j', (int) $t );
}

/* ---------- Actions (form posts) ---------- */

add_action( 'admin_post_blts_join', function () {
	$uid  = get_current_user_id();
	$team = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	check_admin_referer( 'blts_join_' . $team );
	$teams = blts_teams();
	$gid   = isset( $teams[ $team ] ) ? (int) groups_get_id( $team ) : 0;
	$back  = wp_get_referer() ? wp_get_referer() : home_url( '/' );
	if ( ! $uid || ! $gid ) {
		wp_safe_redirect( $back );
		exit;
	}
	if ( 'ask' === $do && blts_gh_ok( $uid ) && ! blts_join_open_for( $uid ) ) {
		blts_join_put( $team, $uid, array( 'uid' => $uid, 'team' => $team, 't' => time(), 'st' => 'wait' ) );
		$cs = blts_label_callsign( $uid );
		blts_join_mail(
			blts_join_admin_emails( $gid ),
			'Request to join ' . $teams[ $team ]['name'] . ': ' . $cs,
			array(
				$cs . ' asked to join ' . $teams[ $team ]['name'] . '.',
				'Approve or deny it on the team page (sign in first): ' . home_url( '/groups/' . $team . '/' ),
				'Please answer within 7 days. After that the request moves up to Longbow.',
			)
		);
	} elseif ( 'cancel' === $do ) {
		blts_join_put( $team, $uid, null );
	}
	wp_safe_redirect( $back );
	exit;
} );

add_action( 'admin_post_blts_join_answer', function () {
	$me   = get_current_user_id();
	$team = sanitize_key( wp_unslash( $_POST['team'] ?? '' ) );
	$who  = (int) ( $_POST['uid'] ?? 0 );
	$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	check_admin_referer( 'blts_answer_' . $team . '_' . $who );
	$teams = blts_teams();
	$gid   = isset( $teams[ $team ] ) ? (int) groups_get_id( $team ) : 0;
	$req   = blts_join_get( $team, $who );
	$back  = wp_get_referer() ? wp_get_referer() : home_url( '/' );
	if ( ! $gid || ! $req || ! blts_join_can_answer( $me, $gid ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$u = get_userdata( $who );
	if ( 'yes' === $do || 'no' === $do ) {
		$req['st'] = $do;
		$req['by'] = $me;
		$req['at'] = time();
		blts_join_put( $team, $who, $req );
		if ( 'yes' === $do ) {
			blts_team_add( $gid, $who ); // 0.83.8: approval puts them in the team group on the website right away
		}
		if ( $u ) {
			blts_join_mail(
				$u->user_email,
				'yes' === $do ? 'You were approved for ' . $teams[ $team ]['name'] : 'About your request to join ' . $teams[ $team ]['name'],
				'yes' === $do
					? array(
						'Good news: a team admin approved your request to join ' . $teams[ $team ]['name'] . '.',
						'Next, watch your email for an invitation from GitHub to join the RuntimeRepublic organization, and click Join. It goes to the email on your GitHub account. If it doesn\'t come, check your spam folder.',
						'You can also open your invitation directly (sign in to GitHub first, as yourself): ' . BLTS_ORG_INVITE,
						'When the team adds you to its roster, the site opens the team group for you within the hour. Your profile shows each step: ' . blts_user_url( $who ),
					)
					: array(
						'A team admin couldn\'t take you onto ' . $teams[ $team ]['name'] . ' right now.',
						'You can ask to join another team from the Teams menu: ' . home_url( '/groups/' ),
					)
			);
		}
	} elseif ( 'clear' === $do ) {
		blts_join_put( $team, $who, null );
	}
	wp_safe_redirect( $back );
	exit;
} );

// Once the roster sync has put the member in the group, the request has done its job.
add_action( BLTS_HOURLY_HOOK, function () {
	foreach ( blts_join_all() as $req ) {
		$gid = (int) groups_get_id( $req['team'] );
		if ( $gid && groups_is_user_member( (int) $req['uid'], $gid ) ) {
			blts_join_put( $req['team'], (int) $req['uid'], null );
		}
	}
} );

/* ---------- What the member and the admins see ---------- */

function blts_join_form( $team, $action, $fields, $label, $style = 'go' ) {
	$h = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:4px 6px 4px 0">'
		. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="team" value="' . esc_attr( $team ) . '">';
	foreach ( $fields as $k => $v ) {
		$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	$h .= wp_nonce_field( 'blts_join_answer' === $action ? 'blts_answer_' . $team . '_' . (int) $fields['uid'] : 'blts_join_' . $team, '_wpnonce', true, false );
	$css = 'go' === $style ? 'background:#D4A017;color:#1B2A4A;border:0' : 'background:transparent;color:#fff;border:2px solid #D4A017';
	return $h . '<button type="submit" style="' . $css . ';padding:6px 14px;border-radius:6px;font-weight:700;cursor:pointer">' . esc_html( $label ) . '</button></form>';
}

/** The member's card on a team page. */
function blts_join_member_html( $team, $t, $gid, $uid ) {
	$req  = blts_join_get( $team, $uid );
	$view = blts_join_view( groups_is_user_member( $uid, $gid ), blts_gh_ok( $uid ), $req, time() );
	if ( 'member' === $view ) {
		return '';
	}
	$h = '<div class="card" id="blts-join"><h3>Join ' . esc_html( $t['name'] ) . '</h3>';
	switch ( $view ) {
		case 'locked':
			$h .= blts_needs_github( $uid )
				? '<p>' . blts_mark( false ) . ' First add your GitHub username. Every team works on GitHub, and your invitation goes there.</p>'
					. '<p><a class="button" href="' . esc_url( blts_github_edit_url( $uid ) ) . '">Add your GitHub username</a></p>'
				: '<p>' . blts_mark( false ) . ' First prove your GitHub name is yours (about a minute).</p>'
					. '<p><a class="button" href="' . esc_url( blts_verify_url( $uid ) ) . '">Verify your GitHub name</a></p>';
			break;
		case 'ask':
			$open = blts_join_open_for( $uid );
			if ( $open ) {
				$h .= '<p>You already have a request waiting with another team. One request at a time; you can cancel it on that team\'s page.</p>';
			} else {
				$h .= '<p><b>Goal:</b> ' . esc_html( (string) ( $t['goal'] ?? '' ) ) . '</p>'
					. '<p>A team admin reviews your request, usually within 7 days. Asking pauses your 14 days as a member at large.</p>'
					. blts_join_form( $team, 'blts_join', array( 'do' => 'ask' ), 'Ask to join' );
			}
			break;
		case 'waiting':
		case 'late':
			$h .= '<p>' . blts_mark( false ) . ' <b>Request sent ' . esc_html( blts_join_date( $req['t'] ) ) . '.</b> '
				. ( 'late' === $view ? 'The team admin hasn\'t answered in 7 days, so it has moved up to Longbow.' : 'A team admin answers within 7 days. Your 14-day clock is paused while you wait.' ) . '</p>'
				. blts_join_form( $team, 'blts_join', array( 'do' => 'cancel' ), 'Cancel my request', 'plain' );
			break;
		case 'approved':
			$h .= '<p>' . blts_mark( true ) . ' <b>Approved ' . esc_html( blts_join_date( $req['at'] ?? time() ) ) . '.</b> Next:</p><ol>'
				. '<li>Watch your email for an invitation from <b>GitHub</b> to join the <b>RuntimeRepublic</b> organization, and click <b>Join</b>. It goes to the email on your GitHub account.</li>'
				. '<li>The team adds you to its roster. Within the hour after that, this page opens up and your finish line turns gold.</li></ol>'
				. blts_org_invite_html();
			break;
		case 'denied':
			$h .= '<p>A team admin couldn\'t take you onto this team right now. You can ask another team from the <a href="' . esc_url( home_url( '/groups/' ) ) . '">Teams</a> menu.</p>';
			break;
	}
	return $h . '</div>';
}

/**
 * Requests waiting on this team, for its admins and site admins.
 * The GitHub new-file links use esc_attr, not esc_url: esc_url strips encoded line breaks (%0A), which ran
 * the roster file's three lines into one (0.30.3).
 */
function blts_join_admin_html( $team, $t, $gid, $me ) {
	if ( ! blts_join_can_answer( $me, $gid ) ) {
		return '';
	}
	$rows = '';
	$n    = 0;
	foreach ( blts_join_all() as $req ) {
		if ( $req['team'] !== $team || 'no' === $req['st'] ) {
			continue;
		}
		$uid   = (int) $req['uid'];
		$cs    = blts_label_callsign( $uid );
		$login = blts_profile_field( BLTS_FIELD_NAME, $uid );
		$days  = (int) floor( ( time() - (int) $req['t'] ) / 86400 );
		$rows .= '<li style="margin:8px 0"><b>' . esc_html( '' !== $cs ? $cs : 'Member ' . $uid ) . '</b> · GitHub <a href="' . esc_url( 'https://github.com/' . rawurlencode( $login ) ) . '" target="_blank" rel="noopener">' . esc_html( $login ) . '</a> · asked ' . esc_html( blts_join_date( $req['t'] ) ) . ( ! empty( $req['inv'] ) ? ' · <b>Invited by ' . esc_html( blts_label_callsign( (int) $req['inv'] ) ) . '</b>' : '' )
			. ( 'wait' === $req['st'] && $days > 7 ? ' · <b>waiting ' . $days . ' days</b>' : '' ) . '<br>';
		if ( 'wait' === $req['st'] ) {
			$n++;
			$rows .= blts_join_form( $team, 'blts_join_answer', array( 'uid' => $uid, 'do' => 'yes' ), 'Approve' )
				. blts_join_form( $team, 'blts_join_answer', array( 'uid' => $uid, 'do' => 'no' ), 'Deny', 'plain' );
		} else {
			$date = wp_date( 'Y-m-d' );
			list( $rf, $rt ) = blts_roster_file( (string) ( $t['roster'] ?? 'login' ), $cs, $login, $date );
			$has_cs = isset( blts_callsign_map()[ strtolower( $login ) ] );
			$cs_url  = blts_gh_new_file_url( 'RuntimeRepublic/Team-Registry', 'members', strtolower( $login ) . '.json', wp_json_encode( array( 'format' => 'member/1', 'login' => strtolower( $login ), 'callsign' => $cs, 'approved' => $date ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
			$ros_url = blts_gh_new_file_url( (string) $t['repo'], (string) $t['members_path'], $rf, $rt );
			$on_team = groups_is_user_member( $uid, $gid );
			$link    = function ( $url, $text ) {
				return '<a href="' . esc_attr( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
			};
			$status  = function ( $done, $word ) {
				return $done ? blts_mark( true ) . ' Done' : blts_mark( false ) . ' ' . esc_html( $word );
			};
			// 0.30.4 (James): a table with the steps in order, what to click and whether each is done.
			$steps = array(
				array( '1', $link( $cs_url, 'Add the call sign file' ) . '<br><span class="muted">Team-Registry/members/' . esc_html( strtolower( $login ) ) . '.json</span>', 'Check the file shows login <b>' . esc_html( strtolower( $login ) ) . '</b> and call sign <b>' . esc_html( $cs ) . '</b>. Click <b>Commit changes…</b>, choose <b>Create a new branch… and start a pull request</b>, then <b>Propose changes</b>. Merge once the check passes.', $status( $has_cs, 'To do' ) ),
				array( '2', $link( 'https://github.com/orgs/RuntimeRepublic/people', 'Invite to the organization' ) . '<br><span class="muted">RuntimeRepublic › People</span>', 'Click <b>Invite member</b>, type <b>' . esc_html( $login ) . '</b>, pick the role <b>Member</b>, and send. GitHub emails the invitation; it expires in 7 days.', $status( false, 'Check on GitHub' ) ),
				array( '3', $link( $ros_url, 'Add to the team roster' ) . '<br><span class="muted">' . esc_html( $t['repo'] . '/' . trim( (string) $t['members_path'], '/' ) . '/' . $rf ) . '</span>', 'Check the file has three lines: # ' . esc_html( $cs ) . ', Role: member, Joined: ' . esc_html( $date ) . '. Click <b>Commit changes…</b> and commit.', $status( $on_team, 'To do' ) ),
				array( '4', '<b>Wait for the sync</b>', 'Within the hour after steps 1 and 3 are merged (or click <b>Refresh from GitHub</b> in Tools › Team Sync), the member joins this group and their finish line turns gold.', $status( $on_team, 'Waiting' ) ),
			);
			$rows .= '<p class="muted" style="margin:6px 0">Approved. Do these <b>in order</b>, signed in to GitHub as yourself (a team admin), not as the new member:</p>'
				. '<div style="overflow-x:auto"><table class="blts-steps" style="width:100%;border-collapse:collapse;font-size:13px"><tr><th style="text-align:left;padding:6px;border-bottom:1px solid #D4A017">Step</th><th style="text-align:left;padding:6px;border-bottom:1px solid #D4A017">Open</th><th style="text-align:left;padding:6px;border-bottom:1px solid #D4A017">What to do there</th><th style="text-align:left;padding:6px;border-bottom:1px solid #D4A017">Status</th></tr>';
			foreach ( $steps as $st ) {
				$rows .= '<tr><td style="padding:6px;vertical-align:top;border-bottom:1px solid rgba(255,255,255,.15)"><b>' . $st[0] . '</b></td><td style="padding:6px;vertical-align:top;border-bottom:1px solid rgba(255,255,255,.15)">' . $st[1] . '</td><td style="padding:6px;vertical-align:top;border-bottom:1px solid rgba(255,255,255,.15)">' . $st[2] . '</td><td style="padding:6px;vertical-align:top;white-space:nowrap;border-bottom:1px solid rgba(255,255,255,.15)">' . $st[3] . '</td></tr>';
			}
			$rows .= '</table></div><p class="muted">Status for steps 1, 3 and 4 updates by itself after the hourly sync. Step 2 can\'t be seen from here yet: check the organization\'s People page.</p>'
				. blts_join_form( $team, 'blts_join_answer', array( 'uid' => $uid, 'do' => 'clear' ), 'Done, remove from this list', 'plain' );
		}
		$rows .= '</li>';
	}
	if ( '' === $rows ) {
		return '';
	}
	return '<div class="card" id="blts-requests"><h3>Requests to join (' . (int) $n . ' waiting)</h3><ul style="list-style:none;padding:0">' . $rows . '</ul></div>';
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
	$gid = (int) bp_get_current_group_id();
	$uid = get_current_user_id();
	$h   = blts_join_admin_html( $slug, $teams[ $slug ], $gid, $uid ) . blts_join_member_html( $slug, $teams[ $slug ], $gid, $uid );
	if ( '' !== $h ) {
		echo blts_css() . blts_page_css() . '<div class="blts">' . $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 5 );

/** Site admins: every request that has waited more than 7 days, for Tools > Team Sync and the profile. */
function blts_join_late() {
	$out = array();
	foreach ( blts_join_all() as $req ) {
		if ( 'late' === blts_join_view( false, true, $req, time() ) ) {
			$out[] = $req;
		}
	}
	return $out;
}
