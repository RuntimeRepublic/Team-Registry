<?php
/**
 * Icon header for BlueprintLiberty.com: Plan · Learn · Map · Teams · Bill Watch · Act · About Us · Me.
 * Items come from the WordPress menu named "Icon Menu" (Appearance > Menus); Me is built here.
 * Tools > Team Sync sets it Off, Preview (site admins only) or On. When shown, it replaces the Elementor header.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_HEADER_OPTION = 'blts_header_mode';
const BLTS_HEADER_MENU   = 'Icon Menu';

function blts_header_active() {
	$mode = get_option( BLTS_HEADER_OPTION, 'off' );
	return 'on' === $mode || ( 'preview' === $mode && current_user_can( 'manage_options' ) );
}

/** Small line icons (24x24), drawn with the current text color. */
function blts_icon( $name ) {
	$p = array(
		'plan'   => '<path d="M3 21h18M5 21V10m4 11V10m6 11V10m4 11V10M2 10l10-6 10 6z"/>',
		'learn'  => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2zM4 19V5m4 2h7m-7 4h7"/>',
		'map'    => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
		'teams'  => '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M14.5 14.3c.8-.2 1.6-.3 2.5-.3 2.5 0 4 1.8 4 4.5"/>',
		'act'    => '<path d="M5 21V4m0 0h11l-2 4 2 4H5"/>',
		'watch'  => '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		'about'  => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
		'me'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"/>',
		'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
	);
	return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $name ] ?? '' ) . '</svg>';
}

/** Top-level items with their children, from the Icon Menu. */
function blts_header_items() {
	$menu = wp_get_nav_menu_object( BLTS_HEADER_MENU );
	if ( ! $menu ) {
		return array();
	}
	$items = wp_get_nav_menu_items( $menu->term_id );
	$tops  = array();
	$kids  = array();
	foreach ( (array) $items as $it ) {
		if ( ! $it->menu_item_parent ) {
			$icon = 'plan';
			foreach ( (array) $it->classes as $c ) {
				if ( 0 === strpos( $c, 'rr-ico-' ) ) {
					$icon = substr( $c, 7 );
				}
			}
			$tops[ $it->ID ] = array( 'title' => $it->title, 'url' => $it->url, 'icon' => $icon, 'kids' => array() );
		} else {
			$kids[] = $it;
		}
	}
	foreach ( $kids as $k ) {
		if ( isset( $tops[ $k->menu_item_parent ] ) ) {
			$tops[ $k->menu_item_parent ]['kids'][] = array( 'title' => $k->title, 'url' => apply_filters( 'blts_header_kid_url', $k->url ) ); // 0.71.0: GitHub links open as site panels
		}
	}
	return array_values( $tops );
}

/**
 * Where Join goes: Create an Account when WordPress sign-up is turned on
 * (Settings > General > Membership: "Anyone can register"), otherwise the email-list page.
 */
function blts_join_url() {
	if ( get_option( 'users_can_register' ) ) {
		return function_exists( 'bp_get_signup_page' ) ? bp_get_signup_page() : wp_registration_url();
	}
	return home_url( '/first-job/' );
}

function blts_me_item() {
	if ( ! is_user_logged_in() ) {
		return array( 'title' => 'Me', 'url' => wp_login_url(), 'icon' => 'me', 'kids' => array(
			array( 'title' => 'Log in', 'url' => wp_login_url( home_url( add_query_arg( array() ) ) ) ),
			array( 'title' => 'Join', 'url' => blts_join_url() ),
		) );
	}
	$u    = wp_get_current_user();
	$base = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $u->ID ) : ( function_exists( 'bp_core_get_user_domain' ) ? bp_core_get_user_domain( $u->ID ) : admin_url( 'profile.php' ) );
	$base = trailingslashit( $base );
	$zip_kid = ( function_exists( 'blts_member_zip' ) && blts_field_id( BLTS_ZIP_FIELD ) && '' === blts_member_zip( $u->ID ) )
		? array( array( 'title' => 'Add your ZIP code (required)', 'url' => blts_zip_edit_url( $u->ID ) ) ) : array();
	return array( 'title' => 'Me', 'url' => $base, 'icon' => 'me', 'kids' => array_merge( $zip_kid, array(
		array( 'title' => 'My profile (' . $u->display_name . ')', 'url' => $base ),
		array( 'title' => 'My Map', 'url' => $base . 'my-map/' ),
		array( 'title' => 'My Districts', 'url' => $base . 'profile/edit/group/2/' ),
		array( 'title' => 'Find a team', 'url' => $base . 'find-a-team/' ),
		array( 'title' => 'Invite someone', 'url' => $base . 'invitations/send-invites/' ),
		array( 'title' => 'Settings: password and email', 'url' => $base . 'settings/' ), // 0.31.3 (James): straight to the Settings tab
		array( 'title' => 'Log out', 'url' => wp_logout_url( home_url( '/' ) ) ),
	) ) );
}

/**
 * The Teams panel, built from the registry: teams nested by place (country, state, county),
 * each with its member count and status (shape plus word). "My teams" first for signed-in
 * members; Members at Large links for everyone else. The Icon Menu's Teams links become the
 * footer row. Counts only, never names.
 */
function blts_teams_panel( $it ) {
	$teams = function_exists( 'blts_teams' ) ? blts_teams() : array();
	$teams = array_filter( $teams, function ( $t ) {
		return ! blts_is_legislative( $t ); // 0.73.0: legislative groups live under Bill Watch
	} );
	$uid   = get_current_user_id();
	$url   = function ( $gid ) {
		$g = function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
		if ( ! $g || empty( $g->id ) ) {
			return '';
		}
		return function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $g ) : ( function_exists( 'bp_get_group_permalink' ) ? bp_get_group_permalink( $g ) : '' );
	};
	$row = function ( $t, $depth ) use ( $url ) {
		$dst = ' data-st="' . esc_attr( blts_team_state( $t ) ) . '"';
		$gid = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $t['slug'] ) : 0;
		$u   = $gid ? $url( $gid ) : '';
		if ( ! $u ) {
			$u = 'https://github.com/' . $t['repo'];
		}
		$n    = $gid && function_exists( 'groups_get_total_member_count' ) ? (int) groups_get_total_member_count( $gid ) : 0;
		$meta = $n . ' ' . ( 1 === $n ? 'member' : 'members' );
		$st   = function_exists( 'blts_status_label' ) ? blts_status_label( $t['status'] ?? '' ) : '';
		if ( $st ) {
			$meta .= ' · ' . $st;
		}
		return '<li class="rrteam d' . (int) $depth . '"' . $dst . '><a href="' . esc_url( $u ) . '"><span class="rrtn">' . esc_html( $t['name'] ) . '</span><span class="rrtm">' . esc_html( $meta ) . '</span></a></li>';
	};
	$h = '<div class="rrpanel rrteams"><a class="rrall" href="' . esc_url( $it['url'] ) . '">Teams: overview</a>';
	// 0.43.0: "Working on" state picker. National teams always show; other teams only for the picked state.
	$sts = array();
	foreach ( $teams as $t ) {
		$s = blts_team_state( $t );
		if ( '' !== $s ) {
			$sts[ $s ] = true;
		}
	}
	// 0.51.1 (James): an admin sees every state with a team, a member or a member at large, and an "All states" choice.
	$admin = current_user_can( 'manage_options' );
	if ( $admin && function_exists( 'blts_map_state_list' ) ) {
		foreach ( blts_map_state_list() as $st_row ) { // 0.51.2: not $row, which is the team-row closure used below
			$sts[ $st_row['name'] ] = $sts[ $st_row['name'] ] ?? false;
		}
	}
	ksort( $sts, SORT_STRING | SORT_FLAG_CASE );
	$def = '';
	if ( $uid && function_exists( 'blts_member_county' ) ) {
		$def = blts_state_name( blts_member_county( $uid )[1] );
	}
	if ( empty( $sts[ $def ] ) ) {
		$def = $sts ? (string) array_key_first( array_filter( $sts ) ) : '';
	}
	if ( $sts ) {
		$h .= '<label class="rrpick">Working on: <select class="rrstate" data-def="' . esc_attr( $def ) . '">';
		if ( $admin ) {
			$h .= '<option value="*">All states</option>';
		}
		foreach ( $sts as $s => $has ) {
			$h .= '<option value="' . esc_attr( $s ) . '"' . selected( $s, $def, false ) . '>' . esc_html( $s . ( $has ? '' : ' (members, no team yet)' ) ) . '</option>';
		}
		$h .= '</select></label>';
	}
	// My teams, or the way in for members at large and visitors.
	$mine = array();
	if ( $uid && function_exists( 'groups_is_user_member' ) ) {
		foreach ( $teams as $t ) {
			$gid = (int) groups_get_id( $t['slug'] );
			if ( $gid && groups_is_user_member( $uid, $gid ) ) {
				$mine[] = $t;
			}
		}
	}
	if ( $mine ) {
		$h .= '<div class="rrsec">My teams</div><ul>';
		foreach ( $mine as $t ) {
			$h .= $row( $t, 0 );
		}
		$h .= '</ul>';
	} else {
		$mal = function_exists( 'groups_get_id' ) && defined( 'BLTS_MAL_SLUG' ) ? (int) groups_get_id( BLTS_MAL_SLUG ) : 0;
		$mu  = $mal ? $url( $mal ) : '';
		if ( $mu ) {
			$h .= '<div class="rrsec">Start here</div><ul><li><a href="' . esc_url( $mu ) . '">Members at Large</a></li><li><a href="' . esc_url( $mu ) . '">Join a team: how it works</a></li></ul>';
		}
	}
	// Every team, nested by place.
	if ( $teams && function_exists( 'blts_teams_tree' ) ) {
		$h .= '<div class="rrsec">All teams</div><ul>';
		foreach ( blts_teams_tree( $teams ) as $node ) {
			if ( ! $node['teams'] && 2 === $node['depth'] ) {
				continue;
			}
			$label = 2 === $node['depth'] && false !== strrpos( $node['place'], ',' ) ? trim( substr( $node['place'], 0, strrpos( $node['place'], ',' ) ) ) : $node['place'];
			$nst   = 0 === $node['depth'] ? '' : ( 1 === $node['depth'] ? $node['place'] : blts_team_state( array( 'level' => 'county', 'place' => $node['place'] ) ) );
			$h    .= '<li class="rrplace d' . (int) $node['depth'] . '" data-st="' . esc_attr( $nst ) . '">' . esc_html( $label ) . '</li>';
			foreach ( $node['teams'] as $t ) {
				$h .= $row( $t, $node['depth'] + 1 );
			}
			if ( ! $node['teams'] ) {
				$h .= '<li class="rrteam rrnone d' . ( (int) $node['depth'] + 1 ) . '" data-st="' . esc_attr( $nst ) . '">No team yet</li>';
			}
		}
		$h .= '</ul>';
	}
	// Footer row: the fixed links from the Icon Menu, plus how to start a team.
	$foot = array();
	foreach ( (array) $it['kids'] as $k ) {
		if ( ( ! function_exists( 'blts_teams_tree' ) || ! preg_match( '/^Team (?!Registry)/i', $k['title'] ) ) && ! preg_match( '/\bWatch\b/', $k['title'] ) ) {
			$foot[] = $k;
		}
	}
	$foot[] = array( 'title' => 'Start a county team', 'url' => 'https://github.com/RuntimeRepublic/Team-Registry/blob/main/prompts/join-a-team.md' );
	if ( function_exists( 'blts_county_map_url' ) ) { // 0.41.1: the Kansas county map and county registries.
		$foot[] = array( 'title' => 'Kansas county map', 'url' => is_user_logged_in() ? blts_county_map_url( get_current_user_id() ) : blts_join_url() );
	}
	$h     .= '<div class="rrfoot">';
	foreach ( $foot as $k ) {
		$h .= '<a href="' . esc_url( apply_filters( 'blts_header_kid_url', $k['url'] ) ) . '">' . esc_html( $k['title'] ) . '</a>';
	}
	return $h . '</div></div>';
}

add_action( 'wp_body_open', function () {
	if ( ! blts_header_active() ) {
		return;
	}
	$items   = blts_header_items();
	if ( function_exists( 'blts_watch_item' ) && ( $w = blts_watch_item() ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		$pos = count( $items );
		foreach ( $items as $i => $x ) {
			if ( 'teams' === $x['icon'] ) {
				$pos = $i + 1; // 0.73.0: Bill Watch sits right after Teams
			}
		}
		array_splice( $items, $pos, 0, array( $w ) );
	}
	if ( function_exists( 'blts_about_item' ) ) {
		$items[] = blts_about_item(); // 0.69.0: About Us, just before Me
	}
	$items[] = blts_me_item();
	$here    = ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . strtok( $_SERVER['REQUEST_URI'] ?? '/', '?' );
	$logo    = function_exists( 'get_custom_logo' ) ? get_custom_logo() : '';
	$h  = '<header class="rrhead" role="banner"><div class="rrin">';
	$h .= '<div class="rrlogo">' . ( $logo ? $logo : '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>' ) . '</div>';
	$h .= '<nav class="rrnav" aria-label="Main"><ul>';
	foreach ( $items as $i => $it ) {
		$is_map = 'map' === $it['icon'] && function_exists( 'blts_map_panel' ); // 0.48.0: Map opens /map/ with a panel of states
		if ( $is_map ) {
			$it['url'] = blts_map_page_url();
		}
		$on   = untrailingslashit( $it['url'] ) === untrailingslashit( $here ) ? ' on' : '';
		$grid = 'plan' === $it['icon'] ? ' grid' : '';
		$is_act = 'act' === $it['icon'] && function_exists( 'blts_wa_act_html' ); // 0.78.1: Want Ads listed under Act
		$h   .= '<li class="rri' . $on . ( ( $it['kids'] || $is_act || 'teams' === $it['icon'] || 'watch' === $it['icon'] || $is_map ) ? ' has' : '' ) . '"><a href="' . esc_url( $it['url'] ) . '" class="rrtop"' . ( ( $it['kids'] || $is_act || 'teams' === $it['icon'] || 'watch' === $it['icon'] || $is_map ) ? ' aria-haspopup="true" aria-expanded="false"' : '' ) . '>' . blts_icon( $it['icon'] ) . '<span>' . esc_html( $it['title'] ) . '</span></a>';
		if ( 'teams' === $it['icon'] ) {
			$h .= blts_teams_panel( $it );
		} elseif ( 'watch' === $it['icon'] ) {
			$h .= blts_watch_panel( $it );
		} elseif ( $is_map ) {
			$h .= blts_map_panel( $it );
		} elseif ( $it['kids'] || $is_act ) {
			$h .= '<div class="rrpanel' . $grid . '"><a class="rrall" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['title'] ) . ': overview</a><ul>';
			foreach ( $it['kids'] as $k ) {
				$h .= '<li><a href="' . esc_url( $k['url'] ) . '">' . esc_html( $k['title'] ) . '</a></li>';
			}
			$h .= '</ul>' . ( $is_act ? blts_wa_act_html() : '' ) . '</div>';
		}
		$h .= '</li>';
	}
	$h .= '</ul></nav>';
	$h .= '<form class="rrsearch" role="search" action="' . esc_url( home_url( '/' ) ) . '"><label><span class="screen-reader-text">Search</span><input type="search" name="s" placeholder="Search"></label><button type="submit" aria-label="Search">' . blts_icon( 'search' ) . '</button></form>';
	$h .= function_exists( 'blts_online_html' ) ? blts_online_html() : ''; // 0.83.2: members online (count only)
	if ( ! is_user_logged_in() ) {
		$h .= '<a class="rrjoin" href="' . esc_url( blts_join_url() ) . '">Join</a>';
	}
	$h .= '</div></header>';
	echo $h; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	?>
	<style>
	.elementor-location-header{display:none!important}
	.rrhead{background:#0f1a30;border-bottom:3px solid #D4A017;position:sticky;top:0;z-index:9999}
	body.admin-bar .rrhead{top:32px}
	.rrhead .rrin{max-width:1200px;margin:0 auto;display:flex;align-items:center;gap:12px;padding:6px 14px}
	.rrhead .rrlogo img{max-height:44px;width:auto;background:#fff;border-radius:6px;padding:2px}
	.rrhead .rrlogo a{color:#fff;font-weight:bold;text-decoration:none}
	.rrnav{flex:1}
	.rrnav>ul{display:flex;justify-content:center;gap:4px;list-style:none;margin:0;padding:0}
	.rrnav .rri{position:relative}
	.rrnav .rrtop{display:flex;flex-direction:column;align-items:center;gap:2px;color:#fff;text-decoration:none;padding:6px 12px;border-radius:10px;font-size:12px;font-weight:bold;letter-spacing:.3px}
	.rrnav .rrtop:hover,.rrnav .rri.open>.rrtop,.rrnav .rri:focus-within>.rrtop{background:#1b2a4a;color:#D4A017}
	.rrnav .rri.on>.rrtop{color:#D4A017;box-shadow:inset 0 -3px 0 #D4A017}
	.rrpanel{display:none;position:absolute;top:100%;left:50%;transform:translateX(-50%);background:#1b2a4a;border:1px solid #33497a;border-radius:12px;padding:10px;min-width:260px;box-shadow:0 10px 30px rgba(0,0,0,.4)}
	.rrpanel.grid{min-width:560px}
	.rrpanel.grid ul{columns:2;column-gap:16px}
	.rri:hover>.rrpanel,.rri:focus-within>.rrpanel,.rri.open>.rrpanel{display:block}
	.rrpanel ul{list-style:none;margin:0;padding:0}
	.rrpanel li{break-inside:avoid}
	.rrpanel a{display:block;color:#fff;text-decoration:none;padding:6px 8px;border-radius:6px;font-size:14px}
	.rrpanel a:hover{background:#22365e;color:#D4A017}
	.rrpanel .rrall{color:#D4A017;font-weight:bold;border-bottom:1px solid #33497a;margin-bottom:4px}
	.rrpanel .rrsub{color:#D4A017;font-size:12px;font-weight:bold;letter-spacing:.06em;text-transform:uppercase;border-top:1px solid #33497a;margin:6px 0 2px;padding:8px 8px 2px}
	.rrpanel a.rrmore{color:#DCE7F5;font-weight:bold}
	.rrteams{min-width:340px}
	.rrteams .rrpick{display:block;color:#c9d3e8;font-size:13px;margin:6px 8px}
	.rrmap .rrcount{opacity:.8;font-size:12px;margin-left:4px}.rrteams .rrstate{margin-left:4px;background:#0f1a30;color:#fff;border:1px solid #D4A017;border-radius:4px;padding:2px 6px}
	.rrteams li.rrhide{display:none}
	.rrteams .rrsec{color:#D4A017;font-size:12px;font-weight:bold;margin:8px 8px 2px;text-transform:none}
	.rrteams .rrplace{color:#c9d3e8;font-size:12px;font-weight:bold;padding:6px 8px 2px}
	.rrteams .rrplace.d1{padding-left:22px}.rrteams .rrplace.d2{padding-left:36px}
	.rrteams .rrteam.d1 a{padding-left:22px}.rrteams .rrteam.d2 a{padding-left:36px}.rrteams .rrteam.d3 a{padding-left:50px}
	.rrteams .rrteam a{display:flex;justify-content:space-between;gap:10px}
	.rrteams .rrtm{color:#c9d3e8;font-size:12px;font-weight:normal;white-space:nowrap}
	.rrteams .rrnone{color:#8fa3c8;font-size:12px;padding:4px 8px 4px 36px;font-style:italic}
	.rrteams .rrfoot{display:flex;flex-wrap:wrap;gap:4px 12px;border-top:1px solid #33497a;margin-top:6px;padding-top:6px}
	.rrteams .rrfoot a{color:#D4A017;font-size:12px;padding:4px 8px}
	.rronline{color:#F3D98B;font-size:12px;font-weight:700;white-space:nowrap}
	@media (max-width:900px){.rronline{display:none}}
	.rrsearch{display:flex;align-items:center;background:#1b2a4a;border:1px solid #33497a;border-radius:8px}
	.rrsearch input{background:transparent!important;border:0!important;color:#fff!important;width:120px;padding:6px 8px!important}
	.rrsearch button{background:transparent!important;border:0!important;color:#fff!important;padding:4px 8px!important}
	.rrjoin{background:#D4A017;color:#0f1a30!important;font-weight:bold;text-decoration:none;padding:8px 16px;border-radius:8px}
	@media (max-width:820px){
		.rrhead .rrin{padding:6px 10px}
		.rrsearch input{width:90px}
		.rrnav{position:fixed;left:0;right:0;bottom:0;background:#0f1a30;border-top:3px solid #D4A017;z-index:9999}
		.rrnav>ul{justify-content:space-around;gap:0}
		.rrnav .rrtop{padding:6px 4px;font-size:11px}
		.rri:hover>.rrpanel,.rri:focus-within>.rrpanel{display:none}
		.rri.open>.rrpanel{display:block;position:fixed;left:8px;right:8px;bottom:64px;top:auto;transform:none;min-width:0;max-height:60vh;overflow:auto}
		.rrpanel.grid{min-width:0}.rrpanel.grid ul{columns:1}
		body{padding-bottom:64px}
		.rrjoin{padding:6px 10px}
	}
	</style>
	<script>
	(function(){
		var nav=document.querySelector('.rrnav');if(!nav)return;
		var touch=window.matchMedia('(max-width:820px)');
		nav.querySelectorAll('.rri.has>.rrtop').forEach(function(a){
			a.addEventListener('click',function(e){
				if(!touch.matches)return; // desktop: hover opens, click goes to the overview page
				e.preventDefault();var li=a.parentNode,open=li.classList.contains('open');
				nav.querySelectorAll('.rri.open').forEach(function(x){x.classList.remove('open');x.firstChild.setAttribute('aria-expanded','false')});
				if(!open){li.classList.add('open');a.setAttribute('aria-expanded','true')}
			});
		});
		// 0.43.0: Teams menu state picker; the pick is remembered in this browser.
		var pick=nav.querySelector('.rrstate');
		if(pick){
			var show=function(st){nav.querySelectorAll('.rrteams li[data-st]').forEach(function(li){var v=li.getAttribute('data-st');li.classList.toggle('rrhide',st!=='*'&&v!==''&&v!==st)})};
			var saved='';try{saved=localStorage.getItem('rrState')||''}catch(x){}
			if(saved&&pick.querySelector('option[value="'+saved.replace(/"/g,'')+'"]'))pick.value=saved;
			show(pick.value);
			pick.addEventListener('change',function(){show(pick.value);try{localStorage.setItem('rrState',pick.value)}catch(x){}});
		}
		document.addEventListener('click',function(e){if(!nav.contains(e.target))nav.querySelectorAll('.rri.open').forEach(function(x){x.classList.remove('open')})});
	})();
	</script>
	<?php
}, 5 );


/* ---------- 0.73.0 Bill Watch (James, 2026-12-31: "We need a menu to show the legislative group separately from teams.") ---------- */

/** Registry groups that watch a legislature, by place. */
function blts_watch_groups() {
	$out = array();
	foreach ( function_exists( 'blts_teams' ) ? blts_teams() : array() as $t ) {
		if ( blts_is_legislative( $t ) ) {
			$out[ (string) ( $t['place'] ?? '' ) ][] = $t;
		}
	}
	ksort( $out );
	return $out;
}

/** The Bill Watch top item, or null when no legislative group exists. */
function blts_watch_item() {
	$g = blts_watch_groups();
	if ( ! $g ) {
		return null;
	}
	$first = reset( $g )[0];
	$url   = function_exists( 'blts_wk_url' ) && ! empty( $first['repo'] ) ? blts_wk_url( array( 'read', basename( $first['repo'] ), '' ) ) : home_url( '/groups/' );
	return array( 'title' => 'Bill Watch', 'url' => $url, 'icon' => 'watch', 'kids' => array() );
}

function blts_watch_panel( $it ) {
	$uid = get_current_user_id();
	$h   = '<div class="rrpanel rrteams"><a class="rrall" href="' . esc_url( $it['url'] ) . '">Bill Watch: overview</a>';
	foreach ( blts_watch_groups() as $place => $groups ) {
		$h .= '<div class="rrsec">' . esc_html( ( '' !== $place ? $place : 'Legislature' ) . ' Legislature' ) . '</div><ul>';
		foreach ( $groups as $t ) {
			$gid = function_exists( 'groups_get_id' ) ? (int) groups_get_id( $t['slug'] ) : 0;
			$g   = $gid && function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
			$u   = $g && ! empty( $g->id ) ? ( function_exists( 'bp_get_group_url' ) ? bp_get_group_url( $g ) : bp_get_group_permalink( $g ) ) : ( function_exists( 'blts_wk_url' ) ? blts_wk_url( array( 'read', basename( (string) $t['repo'] ), '' ) ) : '' );
			$n   = $gid && function_exists( 'groups_get_total_member_count' ) ? (int) groups_get_total_member_count( $gid ) : 0;
			$me  = $uid && $gid && function_exists( 'groups_is_user_member' ) && groups_is_user_member( $uid, $gid ) ? ' · you' : '';
			$h  .= '<li class="rrteam d1"><a href="' . esc_url( $u ) . '"><span class="rrtn">' . esc_html( $t['name'] ) . '</span><span class="rrtm">' . esc_html( $n . ' ' . ( 1 === $n ? 'watcher' : 'watchers' ) . $me ) . '</span></a></li>';
		}
		$h .= '</ul>';
	}
	$ss = function_exists( 'blts_ss_all' ) ? blts_ss_all() : array();
	if ( $ss ) { // 0.74.0: session and term groups, in this panel (no icon of their own)
		$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : gmdate( 'Y-m-d' );
		foreach ( array( 'legislature' => 'Sessions', 'executive' => 'Executive terms' ) as $k => $label ) {
			$li = '';
			foreach ( $ss as $id => $s ) {
				if ( $k === $s['kind'] && 'history' !== blts_ss_status( $s, $today ) ) {
					$li .= '<li class="rrteam d1"><a href="' . esc_url( blts_ss_url( $id ) ) . '"><span class="rrtn">' . esc_html( $s['name'] ) . '</span><span class="rrtm">' . esc_html( blts_ss_words( blts_ss_status( $s, $today ) ) ) . '</span></a></li>';
				}
			}
			$h .= '' !== $li ? '<div class="rrsec">' . esc_html( $label ) . '</div><ul>' . $li . '</ul>' : '';
		}
	}
	$h .= '<div class="rrfoot"><a href="' . esc_url( home_url( '/session/' ) ) . '">All sessions and terms</a><a href="' . esc_url( home_url( '/office/' ) ) . '">Office Holder pages</a><a href="' . esc_url( home_url( '/first-job/' ) ) . '">Become a watcher</a></div>';
	return $h . '</div>';
}
