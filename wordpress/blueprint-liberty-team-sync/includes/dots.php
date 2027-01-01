<?php
/**
 * Member dots on the map (0.25.0). The rules are in logic.php (blts_dot_*).
 *
 * White = website users not on a team, as a count per county. Blue = team member. Gold = weeks in a row with team work
 * on GitHub, brighter up to 3, with the number inside. A ring = one missed week. A hollow gray ring = 4 or more
 * missed weeks. After 90 days without team work the dot leaves the map. Only signed-in team members see status.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_WEEKS_OPTION = 'blts_active_weeks'; // login => Mondays of the weeks with team work, last 90 days
const BLTS_DOT_META     = 'blts_dot';          // a member's settled level

/** User IDs of everyone who is a team member right now (call sign on GitHub and a place on a roster). */
function blts_team_member_uids() {
	$map    = blts_callsign_map();
	$roster = (array) get_option( BLTS_ROSTER_OPTION, array() );
	$out    = array();
	foreach ( blts_linked_users() as $uid => $login ) {
		if ( blts_member_level( $login, $map, $roster ) === 'team-member' ) {
			$out[] = (int) $uid;
		}
	}
	return $out;
}

/** Team members in one team's website group. */
function blts_group_team_uids( $slug ) {
	$gid = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $slug ) : 0;
	return $gid ? array_values( array_filter( blts_team_member_uids(), function ( $uid ) use ( $gid ) {
		return (bool) groups_is_user_member( $uid, $gid );
	} ) ) : array();
}

function blts_today() {
	return current_time( 'Y-m-d' );
}

/** login => Mondays, or null when GitHub has not published any weeks yet (then nobody's level moves). */
function blts_weeks_map() {
	$w = get_option( BLTS_WEEKS_OPTION, null );
	return is_array( $w ) ? $w : null;
}

/** One member's dot today. */
function blts_user_dot( $uid ) {
	$saved = get_user_meta( (int) $uid, BLTS_DOT_META, true );
	$weeks = blts_weeks_map();
	$login = blts_linked_users()[ (int) $uid ] ?? '';
	$mine  = null === $weeks ? null : (array) ( $weeks[ $login ] ?? array() );
	$state = is_array( $saved ) ? $saved : blts_dot_start_from( blts_today(), (array) $mine );
	return blts_dot_now( $state, $mine, blts_today() )['dot'];
}

/** After each GitHub read: save settled levels. Someone who leaves every team starts over if they come back. */
function blts_update_dots() {
	$weeks = blts_weeks_map();
	if ( null === $weeks ) {
		return;
	}
	// 0.31.1: once, recount everyone from the 90-day feed (the first count started fresh on Dec 26).
	if ( ! get_option( 'blts_dots_backfill_1' ) ) {
		delete_metadata( 'user', 0, BLTS_DOT_META, '', true );
		update_option( 'blts_dots_backfill_1', 1, false );
	}
	$linked = blts_linked_users();
	$team   = blts_team_member_uids();
	foreach ( $team as $uid ) {
		$saved = get_user_meta( $uid, BLTS_DOT_META, true );
		$mine  = (array) ( $weeks[ $linked[ $uid ] ?? '' ] ?? array() );
		$state = is_array( $saved ) ? $saved : blts_dot_start_from( blts_today(), $mine );
		$next  = blts_dot_now( $state, $mine, blts_today() )['settled'];
		if ( $next !== $saved ) {
			update_user_meta( $uid, BLTS_DOT_META, $next );
		}
	}
	foreach ( get_users( array( 'meta_key' => BLTS_DOT_META, 'fields' => 'ID', 'number' => 2000 ) ) as $uid ) { // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( ! in_array( (int) $uid, $team, true ) ) {
			delete_user_meta( (int) $uid, BLTS_DOT_META );
		}
	}
}

/** County key => number of website users with a call sign who are not on a team. Counts only. Cached 10 minutes. */
function blts_white_counts() {
	$c = get_transient( 'blts_white' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$c    = array();
	$team = blts_team_member_uids();
	foreach ( get_users( array( 'fields' => 'ID', 'number' => 5000 ) ) as $uid ) {
		$uid = (int) $uid;
		if ( in_array( $uid, $team, true ) || '' === blts_label_callsign( $uid ) ) {
			continue;
		}
		$k = blts_county_key( (string) xprofile_get_field_data( BLTS_COUNTY_FIELD, $uid ) );
		if ( $k ) {
			$c[ $k ] = ( $c[ $k ] ?? 0 ) + 1;
		}
	}
	set_transient( 'blts_white', $c, 10 * MINUTE_IN_SECONDS );
	return $c;
}

/** The shape of one dot, centered on 0,0, in screen pixels. */
function blts_dot_shape( $dot ) {
	$gold = array( 1 => '#A8740C', 2 => '#DDA91E', 3 => '#FFE88A' );
	$text = function ( $t, $fill ) {
		$t = (string) $t;
		return '' === $t ? '' : '<text y="' . ( strlen( $t ) > 2 ? '3' : '4' ) . '" text-anchor="middle" font-size="' . ( strlen( $t ) > 2 ? 8 : 11 ) . '" font-weight="700" font-family="sans-serif" fill="' . $fill . '">' . esc_html( $t ) . '</text>';
	};
	switch ( $dot['kind'] ) {
		case 'white':
			return '<circle r="9" fill="#FFFFFF" stroke="#0f1a30" stroke-width="1.5"/>' . $text( $dot['n'] > 1 ? '×' . $dot['n'] : '', '#0f1a30' );
		case 'count': // the public's view of team members
			return '<circle r="9" fill="#D4A017" stroke="#0f1a30" stroke-width="1.5"/>' . $text( $dot['n'] > 1 ? '×' . $dot['n'] : '', '#0f1a30' );
		case 'more':
			return '<circle r="9" fill="#33497a" stroke="#0f1a30" stroke-width="1.5"/>' . $text( '+' . $dot['n'], '#ffffff' );
		case 'gray':
			return '<circle r="7.5" fill="#0f1a30" stroke="#9FB0CC" stroke-width="3"/>';
		case 'blue':
			return '<circle r="9" fill="#4DA3FF" stroke="#0f1a30" stroke-width="1.5"/>';
	}
	$c = $gold[ min( 3, max( 1, (int) $dot['level'] ) ) ];
	if ( 'ring' === $dot['kind'] ) {
		return '<circle r="8" fill="#0f1a30" stroke="' . $c . '" stroke-width="3"/>' . $text( blts_dot_number( $dot['level'] ), '#ffffff' );
	}
	return '<circle r="9" fill="' . $c . '" stroke="#0f1a30" stroke-width="1.5"/>' . $text( blts_dot_number( $dot['level'] ), 1 === (int) $dot['level'] ? '#ffffff' : '#0f1a30' );
}

/** Dots for one county, fanned out around its center. $dots: list of array( dot, tooltip ). */
function blts_dot_cluster( $x, $y, $dots ) {
	$max = 30;
	if ( count( $dots ) > $max ) {
		$over = count( $dots ) - $max + 1;
		$dots = array_merge( array_slice( $dots, 0, $max - 1 ), array( array( array( 'kind' => 'more', 'n' => $over ), $over . ' more here' ) ) );
	}
	$h = '';
	foreach ( array_values( $dots ) as $i => $d ) {
		$a  = $i * 2.39996;
		$r  = $i ? 13 * sqrt( $i ) + 6 : 0;
		$h .= '<g class="mdot" data-x="' . (float) $x . '" data-y="' . (float) $y . '" data-dx="' . round( $r * cos( $a ), 1 ) . '" data-dy="' . round( $r * sin( $a ), 1 ) . '" transform="translate(' . (float) $x . ' ' . (float) $y . ')"><title>' . esc_html( $d[1] ) . '</title>' . blts_dot_shape( $d[0] ) . '</g>';
	}
	return $h;
}

function blts_dot_icon( $dot ) {
	return '<svg class="doti" viewBox="-11 -11 22 22" aria-hidden="true">' . blts_dot_shape( $dot ) . '</svg>';
}

function blts_dot_legend( $status, $white ) {
	$k = array();
	if ( $white ) {
		$k[] = array( array( 'kind' => 'white', 'n' => 1 ), 'Website users not on a team yet (count)' );
	}
	if ( $status ) {
		$k[] = array( array( 'kind' => 'blue' ), 'Team member' );
		$k[] = array( array( 'kind' => 'gold', 'level' => 1 ), '1 week in a row' );
		$k[] = array( array( 'kind' => 'gold', 'level' => 2 ), '2 weeks' );
		$k[] = array( array( 'kind' => 'gold', 'level' => 3 ), '3 or more' );
		$k[] = array( array( 'kind' => 'ring', 'level' => 2 ), 'Missed a week' );
		$k[] = array( array( 'kind' => 'gray' ), 'Quiet 4 weeks or more' );
	} else {
		$k[] = array( array( 'kind' => 'count', 'n' => 1 ), 'Team members (count)' );
	}
	$h = '<p class="dotkey">';
	foreach ( $k as $r ) {
		$h .= '<span>' . blts_dot_icon( $r[0] ) . ' ' . esc_html( $r[1] ) . '</span>';
	}
	return $h . '</p>';
}

/** Members tab: everyone in the website group, with their status and any onboarding steps from GitHub. */
function blts_members_html( $team, $rows ) {
	// 0.59.0 (James, 2026-12-31): built live from the real sources at page time (roster saved at each sync,
	// call sign files, site accounts, the group), one row per person with a setup checklist, what's missing
	// named, and a status line counting each step. Shapes and words, never color alone; values never shown.
	$linked = blts_linked_users();
	$by_l   = array();
	foreach ( $linked as $uid => $l ) {
		$by_l[ strtolower( (string) $l ) ] = (int) $uid;
	}
	$map    = array_change_key_case( blts_callsign_map(), CASE_LOWER );
	$gid    = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $team['slug'] ) : 0;
	$roster = function_exists( 'blts_team_roster' ) ? blts_team_roster( $team['slug'] ) : array();
	$steps  = array();
	foreach ( (array) $rows as $r ) {
		$steps[ strtolower( (string) ( $r['login'] ?? '' ) ) ] = $r;
	}
	$people = array(); // login or "uid:N" => row
	foreach ( $roster as $l ) {
		$people[ $l ] = array( 'login' => $l, 'uid' => $by_l[ $l ] ?? 0, 'roster' => true );
	}
	if ( $gid ) { // group members who aren't on the roster (admins, invites)
		$gm = groups_get_group_members( array( 'group_id' => $gid, 'exclude_admins_mods' => false, 'per_page' => 50 ) );
		foreach ( (array) ( $gm['members'] ?? array() ) as $m ) {
			$uid = (int) $m->ID;
			$l   = strtolower( (string) ( $linked[ $uid ] ?? '' ) );
			if ( '' !== $l && isset( $people[ $l ] ) ) {
				continue;
			}
			$people[ '' !== $l ? $l : 'uid:' . $uid ] = array( 'login' => $l, 'uid' => $uid, 'roster' => '' !== $l && in_array( $l, $roster, true ) );
		}
	}
	if ( ! $people ) {
		return '<p class="muted">No members yet.</p>';
	}
	$yes  = function ( $ok, $label ) {
		return $ok ? '&#10004;' : '<span title="' . esc_attr( $label . ' missing' ) . '">&#10006;</span>';
	};
	$cnt  = array( 'roster' => 0, 'site' => 0, 'call' => 0, 'group' => 0, 'map' => 0 );
	$body = '';
	$rowsout = array();
	$seen = array();
	foreach ( $people as $p ) {
		$uid   = (int) $p['uid'];
		$seen[ $uid ] = true;
		$l     = (string) $p['login'];
		$call  = '' !== $l && isset( $map[ $l ] );
		$site  = $uid > 0;
		$ingrp = $site && $gid && groups_is_user_member( $uid, $gid );
		$cty   = $site && function_exists( 'blts_profile_field' ) && '' !== trim( (string) blts_profile_field( BLTS_COUNTY_FIELD, $uid ) );
		$dn    = 0;
		$dt    = 0;
		if ( $site && function_exists( 'blts_district_values' ) ) {
			$dv = blts_district_values( $uid );
			$dt = count( $dv );
			$dn = $dt - count( blts_missing_districts( $dv ) );
		}
		$cnt['roster'] += $p['roster'] ? 1 : 0;
		$cnt['site']   += $site ? 1 : 0;
		$cnt['call']   += $call ? 1 : 0;
		$cnt['group']  += $ingrp ? 1 : 0;
		$cnt['map']    += ( $cty && $call && $p['roster'] ) ? 1 : 0;
		$miss = array();
		$opt  = array(); // 0.83.9: GitHub records are optional now (James, 2027-01-01: members join on the website)
		if ( ! $site ) {
			$miss[] = 'no website account linked to this GitHub username (they add their GitHub username in their profile)';
		}
		if ( ! $call ) {
			$opt[] = 'their call sign isn\'t saved on GitHub yet (it is on the website)';
		}
		if ( ! $p['roster'] ) {
			$opt[] = 'they\'re not on the team\'s GitHub roster yet';
		}
		if ( $site && ! $ingrp ) {
			$miss[] = 'not in the group yet (Run now adds them)';
		}
		if ( $site && ! $cty ) {
			$miss[] = 'county not set (the reminder bar asks them)';
		}
		$name = $call ? (string) $map[ $l ] : ( $site && function_exists( 'blts_label_callsign' ) ? blts_label_callsign( $uid ) : ( '' !== $l ? $l : 'Member' ) );
		$full = ( $call && $p['roster'] && $site ) || $ingrp; // in the team group on the website counts as a member
		$stat = '';
		if ( $full ) {
			$dot  = blts_user_dot( $uid );
			$stat = ( 'hidden' === $dot['kind'] ? '' : blts_dot_icon( $dot ) . ' ' ) . esc_html( $dot['text'] );
		} else {
			$stat = esc_html( 'Not a team member yet' );
		}
		$r  = $steps[ $l ] ?? null;
		$ob = '';
		if ( $r && (int) ( $r['total'] ?? 0 ) ) {
			$ob = (int) $r['done'] < (int) $r['total'] ? (int) $r['done'] . ' of ' . (int) $r['total'] : 'Done';
		} elseif ( $site && function_exists( 'blts_finish_for' ) ) {
			$f  = blts_finish_for( $uid );
			$ob = 'Finish line ' . $f['done'] . ' of ' . $f['total'];
		}
		$rowsout[ strtolower( $name ) . '|' . $l ] = '<tr><td>' . esc_html( $name ) . '</td><td>' . $stat . '</td>'
			. '<td style="text-align:center">' . $yes( $site, 'Website account' ) . '</td><td style="text-align:center">' . $yes( $call, 'Call sign' ) . '</td><td style="text-align:center">' . $yes( $p['roster'], 'Roster' ) . '</td><td style="text-align:center">' . $yes( $ingrp, 'Group' ) . '</td><td style="text-align:center">' . $yes( $cty, 'County' ) . '</td>'
			. '<td style="text-align:center">' . ( $dt ? esc_html( $dn . ' of ' . $dt ) : '&ndash;' ) . '</td><td>' . esc_html( $ob ) . '</td>'
			. '<td>' . ( $miss ? '<span class="muted">' . esc_html( 'Needed: ' . implode( '; ', $miss ) . '.' ) . '</span>' : '&#10004; Set up' )
			. ( $opt ? '<br><span class="muted">' . esc_html( 'GitHub record: ' . implode( '; ', $opt ) . '. Not needed to take part, but vital to be a force multiplier: your work is credited to you, your AI can work in the team\'s files, and the record lasts.' ) . ' <a href="' . esc_url( BLTS_GH_VIDEO_WATCH ) . '" target="_blank" rel="noopener" class="button" style="display:inline-block;margin-top:4px">&#9654; Watch why (54 s)</a></span>' : '' ) . '</td></tr>';
	}
	ksort( $rowsout );
	$inv = blts_invited_rows( $team['slug'], $gid, $seen );
	$h  = '<p><b>' . esc_html( $cnt['roster'] . ' on the roster · ' . $cnt['site'] . ' on the website · ' . $cnt['call'] . ' with call signs · ' . $cnt['group'] . ' in the group · ' . $cnt['map'] . ' on the map · ' . count( $inv ) . ' invited or asked' ) . '</b></p>';
	$h .= '<div style="overflow-x:auto"><table class="mtable"><tr><th>Call sign</th><th>Status</th><th>Website</th><th>Call sign</th><th>Roster</th><th>Group</th><th>County</th><th>Districts</th><th>Onboarding</th><th>What\'s missing</th></tr>' . implode( '', $rowsout ) . '</table></div>';
	if ( $inv ) {
		ksort( $inv );
		$h .= '<h4 style="margin:14px 0 6px">Invited or asked to join</h4><div style="overflow-x:auto"><table class="mtable"><tr><th>Call sign</th><th>How</th><th>Since</th><th>Next step</th></tr>' . implode( '', $inv ) . '</table></div>';
	}
	$h .= '<p class="muted">&#10004; done &middot; &#10006; missing. Built live from GitHub and the website; roster as of the last sync. Only call signs show, never counties or districts.</p>';
	return $h;
}

/**
 * People invited to or asking for the team who aren't members yet (0.60.0, James 2026-12-31): Ask to join
 * requests (waiting or approved), group invitations sent from the site, and group membership requests.
 * Call signs only; never emails. GitHub org invitations aren't read (the bot has no Members permission).
 */
function blts_invited_rows( $slug, $gid, $seen ) {
	$out  = array();
	$name = function ( $uid ) {
		return function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : 'Member';
	};
	$day  = function ( $t ) {
		return $t ? wp_date( 'M j', (int) $t ) : '';
	};
	$add  = function ( $uid, $how, $t, $next ) use ( &$out, $seen, $name, $day ) {
		$uid = (int) $uid;
		if ( $uid <= 0 || isset( $seen[ $uid ] ) || isset( $out[ 'u' . $uid ] ) ) {
			return;
		}
		$n = $name( $uid );
		$out[ strtolower( $n ) . '|u' . $uid ] = '<tr><td>' . esc_html( $n ) . '</td><td>' . esc_html( $how ) . '</td><td>' . esc_html( $day( $t ) ) . '</td><td><span class="muted">' . esc_html( $next ) . '</span></td></tr>';
		$out[ 'u' . $uid ] = true;
	};
	if ( function_exists( 'blts_join_all' ) ) {
		foreach ( blts_join_all() as $req ) {
			if ( ( $req['team'] ?? '' ) !== $slug ) {
				continue;
			}
			if ( 'wait' === ( $req['st'] ?? '' ) ) {
				$add( $req['uid'], ! empty( $req['inv'] ) ? 'Invited by ' . $name( (int) $req['inv'] ) . ', asked to join' : 'Asked to join', $req['t'] ?? 0, 'A team admin answers on the team Home tab' );
			} elseif ( 'yes' === ( $req['st'] ?? '' ) ) {
				$add( $req['uid'], 'Approved', $req['at'] ?? 0, 'GitHub org invite, call sign file, roster file (links on the Home tab)' );
			}
		}
	}
	if ( $gid && function_exists( 'groups_get_invites' ) ) {
		foreach ( (array) groups_get_invites( array( 'item_id' => $gid, 'invite_sent' => 'sent' ) ) as $i ) {
			$add( $i->user_id ?? 0, 'Invited on the website', isset( $i->date_modified ) ? strtotime( $i->date_modified ) : 0, 'They accept under Groups > Invitations, then add their GitHub username' );
		}
	}
	if ( $gid && function_exists( 'groups_get_requests' ) ) {
		foreach ( (array) groups_get_requests( array( 'item_id' => $gid ) ) as $i ) {
			$add( $i->user_id ?? 0, 'Requested group membership', isset( $i->date_modified ) ? strtotime( $i->date_modified ) : 0, 'Use Ask to join, so the roster and call sign get set up' );
		}
	}
	return array_filter( $out, 'is_string' );
}

/* ---------- County box on the sign-up form (optional) ---------- */

add_filter( 'bp_get_the_profile_field_description', function ( $d ) {
	return bp_get_the_profile_field_name() === BLTS_COUNTY_FIELD
		? 'Optional. Your county and state, for example: Sedgwick County, KS. Team maps count website users by county, with no names. Once you join a team, signed-in team members see your call sign on the map, by county only. Your profile never shows it.' : $d;
}, 20 );

add_action( 'bp_signup_validate', function () {
	$fid = blts_field_id( BLTS_COUNTY_FIELD );
	$v   = $fid && isset( $_POST[ 'field_' . $fid ] ) && is_string( $_POST[ 'field_' . $fid ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ 'field_' . $fid ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- BuddyPress checks the sign-up nonce
	if ( '' === $v ) {
		return;
	}
	$k   = blts_county_key( $v );
	$map = $k ? json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/assets/us-map.json' ), true ) : null;
	if ( ! $k || ( is_array( $map ) && ! isset( $map['counties'][ $k ] ) ) ) {
		buddypress()->signup->errors[ 'field_' . $fid ] = 'We could not find that county. Write it like: Sedgwick County, KS. Or leave it blank.';
	}
} );
