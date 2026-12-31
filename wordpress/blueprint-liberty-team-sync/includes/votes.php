<?php
/**
 * 0.55.0 (James, 2026-12-30; claude/Team-Votes-Brainstorm.md): the Vote tab on each team page.
 *
 * A vote is a GitHub issue in Team-Registry titled "[team-slug] Vote: question" with the "vote" label,
 * opened by someone on that team's roster. Members vote either way, their choice:
 * - on this site: Yes / No buttons. The site posts a comment on the issue ("Longbow voted Yes") through
 *   BLTS_VOTE_TOKEN (wp-config.php only; Team-Registry issues read and write; never in a page or GitHub);
 * - on GitHub: a thumbs-up or thumbs-down reaction from their own account.
 * The latest vote per member counts. Rule and counting: blts_vote_tally() in logic.php.
 * Call signs only on this site. Cached 5 minutes (30 without the token); voting clears the cache.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_VOTE_LABEL  = 'vote';
const BLTS_ROSTERS_OPT = 'blts_team_rosters'; // slug => lower-case GitHub logins, saved by each sync

function blts_vote_token() {
	if ( function_exists( 'blts_ghapp_token' ) && blts_ghapp_token() ) {
		return blts_ghapp_token(); // 0.58.0: the GitHub App
	}
	return defined( 'BLTS_VOTE_TOKEN' ) && '' !== (string) BLTS_VOTE_TOKEN && 'PASTE_TOKEN_HERE' !== (string) BLTS_VOTE_TOKEN ? (string) BLTS_VOTE_TOKEN : '';
}

/** GitHub API call for votes. Uses the vote token when there is one (more reads per hour, and needed to write). */
function blts_vote_api( $method, $path, $body = null ) {
	$headers = array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' );
	if ( blts_vote_token() ) {
		$headers['Authorization'] = 'Bearer ' . blts_vote_token();
	}
	$args = array( 'method' => $method, 'timeout' => 15, 'headers' => $headers );
	if ( null !== $body ) {
		$args['body']                     = wp_json_encode( $body );
		$args['headers']['Content-Type'] = 'application/json';
	}
	$res  = wp_remote_request( 'https://api.github.com' . $path, $args );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$data = $code ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
	return array( 'code' => $code, 'data' => is_array( $data ) ? $data : null );
}

/** The GitHub account the vote token belongs to; only its comments count as website votes. */
function blts_vote_bot() {
	if ( ! blts_vote_token() ) {
		return '';
	}
	if ( function_exists( 'blts_ghapp_token' ) && blts_ghapp_token() ) {
		return blts_ghapp_login(); // 0.58.0: votes are posted by the app's bot account
	}
	$k   = 'blts_vote_bot_' . substr( md5( blts_vote_token() ), 0, 8 );
	$bot = get_transient( $k );
	if ( false === $bot ) {
		$r   = blts_vote_api( 'GET', '/user' );
		$bot = 200 === $r['code'] ? strtolower( (string) ( $r['data']['login'] ?? '' ) ) : '';
		set_transient( $k, $bot, $bot ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
	}
	return (string) $bot;
}

function blts_team_roster( $slug ) {
	$all = (array) get_option( BLTS_ROSTERS_OPT, array() );
	return array_values( array_map( 'strtolower', (array) ( $all[ $slug ] ?? array() ) ) );
}

/** A team's votes, newest first (up to 10), each with its tally. Cached 5 minutes. */
function blts_team_votes( $slug, $fresh = false ) {
	$key = 'blts_votes_' . $slug;
	$c   = $fresh ? false : get_transient( $key );
	if ( is_array( $c ) ) {
		return $c;
	}
	$roster = blts_team_roster( $slug );
	$list   = blts_vote_api( 'GET', '/repos/' . BLTS_REGISTRY_REPO . '/issues?labels=' . BLTS_VOTE_LABEL . '&state=all&per_page=100' );
	if ( 200 !== $list['code'] || ! is_array( $list['data'] ) ) {
		return array( 'error' => true, 'votes' => array() );
	}
	$set   = array_flip( $roster );
	$today  = function_exists( 'blts_today' ) ? blts_today() : gmdate( 'Y-m-d' );
	$active = blts_active_member_count( $roster, function_exists( 'blts_weeks_map' ) ? (array) blts_weeks_map() : array(), $today );
	$bot   = blts_vote_bot();
	$votes = array();
	foreach ( $list['data'] as $is ) {
		if ( isset( $is['pull_request'] ) ) {
			continue;
		}
		$t = blts_vote_title( $is['title'] ?? '' );
		if ( ! $t || $t[0] !== $slug || ! isset( $set[ strtolower( (string) ( $is['user']['login'] ?? '' ) ) ] ) ) {
			continue; // another team's vote, or not opened by a member of this team
		}
		$n       = (int) $is['number'];
		$ballots = array();
		$re      = blts_vote_api( 'GET', '/repos/' . BLTS_REGISTRY_REPO . '/issues/' . $n . '/reactions?per_page=100' );
		foreach ( (array) ( $re['data'] ?? array() ) as $r ) {
			$c2 = (string) ( $r['content'] ?? '' );
			if ( '+1' === $c2 || '-1' === $c2 ) {
				$ballots[] = array( 'login' => (string) ( $r['user']['login'] ?? '' ), 'choice' => '+1' === $c2 ? 'yes' : 'no', 'at' => strtotime( (string) ( $r['created_at'] ?? '' ) ) );
			}
		}
		if ( $bot ) {
			$co = blts_vote_api( 'GET', '/repos/' . BLTS_REGISTRY_REPO . '/issues/' . $n . '/comments?per_page=100' );
			foreach ( (array) ( $co['data'] ?? array() ) as $cm ) {
				$mk = strtolower( (string) ( $cm['user']['login'] ?? '' ) ) === $bot ? blts_vote_marker( $cm['body'] ?? '' ) : null;
				if ( $mk ) {
					$ballots[] = $mk + array( 'at' => strtotime( (string) ( $cm['created_at'] ?? '' ) ) );
				}
			}
		}
		$closed  = 'closed' === ( $is['state'] ?? '' ) ? (int) strtotime( (string) ( $is['closed_at'] ?? '' ) ) : 0;
		$votes[] = array(
			'number' => $n,
			'title'  => $t[1],
			'url'    => 'https://github.com/' . BLTS_REGISTRY_REPO . '/issues/' . $n,
			'by'     => strtolower( (string) $is['user']['login'] ),
			'tally'  => blts_vote_tally( $ballots, $roster, strtotime( (string) $is['created_at'] ), time(), $closed, $active ),
		);
		if ( count( $votes ) >= 10 ) {
			break;
		}
	}
	$out = array( 'error' => false, 'votes' => $votes );
	set_transient( $key, $out, blts_vote_token() ? 5 * MINUTE_IN_SECONDS : 30 * MINUTE_IN_SECONDS ); // no token = 60 GitHub reads an hour, so check less often
	return $out;
}

/** The signed-in member's GitHub login if they are on this team's roster, else ''. */
function blts_vote_login_for( $uid, $slug ) {
	$login = strtolower( (string) ( blts_linked_users()[ $uid ] ?? '' ) );
	return $login && in_array( $login, blts_team_roster( $slug ), true ) ? $login : '';
}

function blts_vote_tab_html( $team ) {
	$slug  = (string) $team['slug'];
	$data  = blts_team_votes( $slug );
	$uid   = get_current_user_id();
	$mine  = blts_vote_login_for( $uid, $slug );
	$new   = 'https://github.com/' . BLTS_REGISTRY_REPO . '/issues/new?template=team-vote.md&title=' . rawurlencode( '[' . $slug . '] Vote: ' );
	$h     = '<p class="muted">Rule: a vote stays open 7 days. It passes when Yes votes are more than half of the team\'s active members (team work in the last 4 weeks), with at least 2 Yes votes. Vote here or with a thumbs-up or thumbs-down on GitHub; your latest vote counts.</p>';
	$flash = get_user_meta( $uid, 'blts_vote_msg', true );
	if ( $flash ) {
		delete_user_meta( $uid, 'blts_vote_msg' );
		$h .= '<p style="background:#D4A017;color:#0f1a30;padding:6px 10px;border-radius:8px;font-weight:bold">' . esc_html( (string) $flash ) . '</p>';
	}
	if ( ! empty( $data['error'] ) ) {
		$h .= '<p class="muted">GitHub is not answering right now. Try again in a few minutes.</p>';
	} elseif ( empty( $data['votes'] ) ) {
		$h .= '<p class="muted">No votes yet.</p>';
	}
	foreach ( (array) ( $data['votes'] ?? array() ) as $v ) {
		$t   = $v['tally'];
		$st  = $t['open'] ? '&#9711; Open &middot; ' . (int) $t['days_left'] . ' day' . ( 1 === $t['days_left'] ? '' : 's' ) . ' left'
			: ( 'passed' === $t['result'] ? '&#10004; Passed' : '&#10006; Did not pass (' . esc_html( $t['reason'] ) . ')' );
		$h  .= '<div class="story" style="background:#0f1a30;border:1px solid #33497a;border-radius:10px;padding:10px 12px;margin:8px 0">';
		$h  .= '<b><a href="' . esc_url( $v['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $v['title'] ) . '</a></b>';
		$h  .= '<br><span>' . $st . '</span> &middot; <span class="muted">started by ' . esc_html( blts_who( $v['by'] ) ) . '</span>';
		$h  .= '<br>Yes ' . (int) $t['yes'] . ' &middot; No ' . (int) $t['no'] . ' &middot; needs ' . (int) $t['needed'] . ' Yes (' . (int) $t['active'] . ' active of ' . (int) $t['members'] . ' members)';
		if ( $mine && isset( $t['choices'][ $mine ] ) ) {
			$h .= '<br><b>Your vote: ' . ( 'yes' === $t['choices'][ $mine ] ? 'Yes' : 'No' ) . '</b>';
		}
		if ( $t['open'] && $mine && blts_vote_token() ) {
			$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">'
				. '<input type="hidden" name="action" value="blts_vote"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">'
				. '<input type="hidden" name="issue" value="' . (int) $v['number'] . '">' . wp_nonce_field( 'blts_vote_' . $slug, '_blts_vote', true, false )
				. '<button type="submit" name="choice" value="yes">&#128077; Yes</button> <button type="submit" name="choice" value="no">&#128078; No</button></form>';
		} elseif ( $t['open'] && $mine ) {
			$h .= '<br><span class="muted">Website voting is not switched on yet. Vote on GitHub: open the vote and react with a thumbs-up (Yes) or thumbs-down (No).</span>';
		} elseif ( $t['open'] ) {
			$h .= '<br><span class="muted">Only members on this team\'s GitHub roster can vote. Check that your GitHub username is in your profile.</span>';
		}
		$h .= '</div>';
	}
	if ( $mine ) {
		$h .= '<p><a href="' . esc_url( $new ) . '" target="_blank" rel="noopener">Start a vote on GitHub</a> <span class="muted">(title: [' . esc_html( $slug ) . '] Vote: your question)</span></p>';
	}
	return $h;
}

// The Yes / No buttons post here.
add_action( 'admin_post_blts_vote', function () {
	$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	$issue  = isset( $_POST['issue'] ) ? absint( $_POST['issue'] ) : 0;
	$choice = isset( $_POST['choice'] ) && in_array( $_POST['choice'], array( 'yes', 'no' ), true ) ? (string) $_POST['choice'] : '';
	$back   = home_url( '/groups/' . $slug . '/#vote' );
	if ( ! $slug || ! $issue || ! $choice || ! check_admin_referer( 'blts_vote_' . $slug, '_blts_vote' ) ) {
		wp_safe_redirect( $back );
		exit;
	}
	$uid   = get_current_user_id();
	$say   = function ( $m ) use ( $uid, $back ) {
		update_user_meta( $uid, 'blts_vote_msg', $m );
		wp_safe_redirect( $back );
		exit;
	};
	$login = blts_vote_login_for( $uid, $slug );
	if ( ! $login ) {
		$say( 'Only members on this team\'s GitHub roster can vote.' );
	}
	if ( ! blts_vote_token() ) {
		$say( 'Website voting is not switched on yet. Vote on GitHub with a thumbs-up or thumbs-down.' );
	}
	if ( get_transient( 'blts_vote_wait_' . $uid ) ) {
		$say( 'One moment: wait a few seconds between votes.' );
	}
	set_transient( 'blts_vote_wait_' . $uid, 1, 10 );
	$v = null;
	foreach ( blts_team_votes( $slug, true )['votes'] as $x ) {
		if ( (int) $x['number'] === $issue ) {
			$v = $x;
		}
	}
	if ( ! $v || ! $v['tally']['open'] ) {
		$say( 'That vote is closed.' );
	}
	$who = function_exists( 'blts_label_callsign' ) ? blts_label_callsign( $uid ) : blts_who( $login );
	$r   = blts_vote_api( 'POST', '/repos/' . BLTS_REGISTRY_REPO . '/issues/' . $issue . '/comments', array(
		'body' => '**' . $who . '** voted **' . ( 'yes' === $choice ? 'Yes' : 'No' ) . '** on BlueprintLiberty.com.' . "\n\n" . '<!-- blts-vote login=' . $login . ' choice=' . $choice . ' -->',
	) );
	delete_transient( 'blts_votes_' . $slug );
	$say( 201 === $r['code'] ? 'Your vote is in: ' . ( 'yes' === $choice ? 'Yes' : 'No' ) . '. You can change it until the vote closes.' : 'GitHub did not take the vote. Try again, or vote on GitHub.' );
} );
