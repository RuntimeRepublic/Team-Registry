<?php
/**
 * Icon header for BlueprintLiberty.com: Plan · Learn · Map · Teams · Act · Me.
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
			$tops[ $k->menu_item_parent ]['kids'][] = array( 'title' => $k->title, 'url' => $k->url );
		}
	}
	return array_values( $tops );
}

function blts_me_item() {
	if ( ! is_user_logged_in() ) {
		return array( 'title' => 'Me', 'url' => wp_login_url(), 'icon' => 'me', 'kids' => array(
			array( 'title' => 'Log in', 'url' => wp_login_url( home_url( add_query_arg( array() ) ) ) ),
			array( 'title' => 'Join', 'url' => home_url( '/first-job/' ) ),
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
		array( 'title' => 'Invite someone', 'url' => $base . 'invitations/send-invites/' ),
		array( 'title' => 'Log out', 'url' => wp_logout_url( home_url( '/' ) ) ),
	) ) );
}

add_action( 'wp_body_open', function () {
	if ( ! blts_header_active() ) {
		return;
	}
	$items   = blts_header_items();
	$items[] = blts_me_item();
	$here    = ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . strtok( $_SERVER['REQUEST_URI'] ?? '/', '?' );
	$logo    = function_exists( 'get_custom_logo' ) ? get_custom_logo() : '';
	$h  = '<header class="rrhead" role="banner"><div class="rrin">';
	$h .= '<div class="rrlogo">' . ( $logo ? $logo : '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>' ) . '</div>';
	$h .= '<nav class="rrnav" aria-label="Main"><ul>';
	foreach ( $items as $i => $it ) {
		$on   = untrailingslashit( $it['url'] ) === untrailingslashit( $here ) ? ' on' : '';
		$grid = 'plan' === $it['icon'] ? ' grid' : '';
		$h   .= '<li class="rri' . $on . ( $it['kids'] ? ' has' : '' ) . '"><a href="' . esc_url( $it['url'] ) . '" class="rrtop"' . ( $it['kids'] ? ' aria-haspopup="true" aria-expanded="false"' : '' ) . '>' . blts_icon( $it['icon'] ) . '<span>' . esc_html( $it['title'] ) . '</span></a>';
		if ( $it['kids'] ) {
			$h .= '<div class="rrpanel' . $grid . '"><a class="rrall" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['title'] ) . ': overview</a><ul>';
			foreach ( $it['kids'] as $k ) {
				$h .= '<li><a href="' . esc_url( $k['url'] ) . '">' . esc_html( $k['title'] ) . '</a></li>';
			}
			$h .= '</ul></div>';
		}
		$h .= '</li>';
	}
	$h .= '</ul></nav>';
	$h .= '<form class="rrsearch" role="search" action="' . esc_url( home_url( '/' ) ) . '"><label><span class="screen-reader-text">Search</span><input type="search" name="s" placeholder="Search"></label><button type="submit" aria-label="Search">' . blts_icon( 'search' ) . '</button></form>';
	if ( ! is_user_logged_in() ) {
		$h .= '<a class="rrjoin" href="' . esc_url( home_url( '/first-job/' ) ) . '">Join</a>';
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
		document.addEventListener('click',function(e){if(!nav.contains(e.target))nav.querySelectorAll('.rri.open').forEach(function(x){x.classList.remove('open')})});
	})();
	</script>
	<?php
}, 5 );
