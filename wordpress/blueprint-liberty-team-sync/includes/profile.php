<?php
/**
 * 0.26.0 member profile layout (James, 2026-12-27; claude/Profile-Page-Brainstorm.md):
 * - one full-width column (no sidebar) on member, group, register and activate pages;
 * - a thin national debt clock under the profile image box, labeled as an estimate;
 * - an icon bar on the member's own profile: Train, Help, Alerts, Next step;
 * - the finish line at the bottom: five steps, on one team = finish, two more teams = stretch goals.
 * The debt figure is fetched by the server (hourly check, refreshed twice a day); the visitor's browser calls no one.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_DEBT_OPTION = 'blts_debt';
const BLTS_DEBT_SOURCE = 'https://fiscaldata.treasury.gov/datasets/debt-to-the-penny/debt-to-the-penny';
const BLTS_DEBT_API    = 'https://api.fiscaldata.treasury.gov/services/api/fiscal_service/v2/accounting/od/debt_to_penny?fields=record_date,tot_pub_debt_out_amt&sort=-record_date&page%5Bsize%5D=60';

/** Member, group, register and activate pages, plus the Groups and Members directories (0.40.2). */
function blts_is_bp_page() {
	if ( ! function_exists( 'bp_is_user' ) ) {
		return false;
	}
	return bp_is_user() || ( function_exists( 'bp_is_group' ) && bp_is_group() )
		|| ( function_exists( 'bp_is_register_page' ) && bp_is_register_page() )
		|| ( function_exists( 'bp_is_activation_page' ) && bp_is_activation_page() )
		|| ( function_exists( 'bp_is_directory' ) && bp_is_directory() ) // 0.40.2: Groups and Members directories
		|| ( function_exists( 'bp_is_group_create' ) && bp_is_group_create() );
}

// One column on those pages: the GeneratePress "no sidebar" layout (no Table of Contents, no newsletter box).
add_filter( 'generate_sidebar_layout', function ( $layout ) {
	return blts_is_bp_page() ? 'no-sidebar' : $layout;
} );

// 0.27.0 tool pages (James, 2026-12-27): pages that are tools, not reading, get one column like member pages.
// Their slugs can be changed with the blts_tool_pages filter.
function blts_is_tool_page() {
	$slugs = (array) apply_filters( 'blts_tool_pages', array( 'how-to-train-your-ai', 'team-registry', 'map' ) );
	return is_page( $slugs );
}

// 0.27.0 TOC rule (James, 2026-12-27): a post shows its Table of Contents only with at least 800 words and 4 section headings.
function blts_post_needs_toc( $post ) {
	$html = (string) ( $post->post_content ?? '' );
	return blts_toc_rule( str_word_count( wp_strip_all_tags( $html ) ), preg_match_all( '/<h[2-4][\s>]/i', $html ) );
}

// One column: the site's Elementor page template has its own right-hand column (Table of Contents, newsletter box),
// so the theme setting alone left it showing (0.26.1). Member, group, sign-up, activation and tool pages hide every
// column beside the one holding the page's content and let it fill the row. Posts that fail the TOC rule hide the TOC only.
add_action( 'wp_head', function () {
	$main = '';
	if ( blts_is_bp_page() ) {
		$main = '#buddypress';
	} elseif ( blts_is_tool_page() ) {
		$main = '.elementor-widget-theme-post-content';
	}
	if ( '' !== $main ) {
		$has = ':has(' . $main . ')';
		$not = ':not(' . $has . ')';
		echo '<style id="blts-onecol">'
			. '.e-con-inner' . $has . '>.e-con' . $not . ',.e-con:has(>.e-con ' . $main . ')>.e-con' . $not . ',.elementor-section' . $has . ' .elementor-column' . $not . '{display:none!important}'
			. '.e-con-inner' . $has . '>.e-con' . $has . ',.e-con:has(>.e-con ' . $main . ')>.e-con' . $has . '{--width:100%!important;width:100%!important;max-width:100%!important;flex-basis:100%!important}'
			. '.elementor-section' . $has . ' .elementor-column' . $has . '{width:100%!important}'
			// 0.31.0: no post cards on member and group pages (they pushed the finish line off the page).
			. ( blts_is_bp_page() ? '.elementor-widget-posts,.elementor-widget-loop-grid,.elementor-widget-archive-posts,.elementor-widget-portfolio{display:none!important}' : '' )
			. '</style>';
		return;
	}
	if ( is_singular( 'post' ) && ! blts_post_needs_toc( get_queried_object() ) ) {
		echo '<style id="blts-no-toc">.elementor-widget-table-of-contents{display:none!important}</style>';
	}
} );

/* ---------- Debt clock ---------- */

/** Fetch Treasury's Debt to the Penny records and keep the estimate. Runs from cron, never on a page view. */
function blts_refresh_debt( $force = false ) {
	$saved = get_option( BLTS_DEBT_OPTION, array() );
	if ( ! $force && is_array( $saved ) && ( time() - (int) ( $saved['fetched'] ?? 0 ) ) < 12 * HOUR_IN_SECONDS ) {
		return $saved;
	}
	$res = wp_remote_get( BLTS_DEBT_API, array( 'timeout' => 10 ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return $saved; // keep the last good figure
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$est  = blts_debt_estimate( $body['data'] ?? null );
	if ( ! $est ) {
		return $saved;
	}
	$est['fetched'] = time();
	update_option( BLTS_DEBT_OPTION, $est, false );
	return $est;
}
add_action( BLTS_HOURLY_HOOK, 'blts_refresh_debt' );
// 0.26.1: no figure yet (new install, or cron hasn't run): try from an admin page, at most once an hour.
add_action( 'admin_init', function () {
	$saved = get_option( BLTS_DEBT_OPTION, array() );
	if ( ( ! is_array( $saved ) || empty( $saved['amount'] ) ) && ! get_transient( 'blts_debt_try' ) ) {
		set_transient( 'blts_debt_try', 1, HOUR_IN_SECONDS );
		blts_refresh_debt( true );
	}
} );
add_action( 'blts_after_update', function () {
	blts_refresh_debt( true );
} );

function blts_debt_clock_html() {
	$est = get_option( BLTS_DEBT_OPTION, array() );
	if ( ! is_array( $est ) || empty( $est['amount'] ) ) {
		return '';
	}
	$now  = blts_debt_at( $est, time() );
	$date = gmdate( 'M j', strtotime( $est['date'] . ' 00:00:00 UTC' ) );
	return '<div id="blts-debt" class="blts-debt" data-a="' . esc_attr( sprintf( '%.2f', $est['amount'] ) ) . '" data-r="' . esc_attr( sprintf( '%.4f', $est['rate'] ) ) . '" data-t="' . esc_attr( (int) $est['anchor'] ) . '">'
		. '<span class="blts-debt-l">U.S. national debt</span> '
		. '<span class="blts-debt-n" aria-live="off">$' . esc_html( number_format( $now, 0 ) ) . '</span> '
		. '<a class="blts-debt-s" href="' . esc_url( BLTS_DEBT_SOURCE ) . '" target="_blank" rel="noopener">estimate · Treasury, ' . esc_html( $date ) . '</a></div>';
}

/* ---------- Icon bar and finish line ---------- */

function blts_user_url( $uid ) {
	if ( function_exists( 'bp_members_get_user_url' ) ) {
		return trailingslashit( bp_members_get_user_url( $uid ) );
	}
	return trailingslashit( bp_core_get_user_domain( $uid ) );
}

function blts_profile_field( $name, $uid ) {
	return function_exists( 'xprofile_get_field_data' ) ? trim( wp_strip_all_tags( (string) xprofile_get_field_data( $name, $uid ) ) ) : '';
}

/** How many Runtime Republic team groups the member is in. */
function blts_team_count( $uid ) {
	$n = 0;
	foreach ( array_keys( blts_teams() ) as $slug ) {
		$gid = (int) groups_get_id( $slug );
		if ( $gid && groups_is_user_member( $uid, $gid ) ) {
			$n++;
		}
	}
	return $n;
}

function blts_finish_for( $uid ) {
	$place = '' !== blts_profile_field( BLTS_ZIP_FIELD, $uid ) && '' !== blts_profile_field( BLTS_COUNTY_FIELD, $uid );
	return blts_finish_steps(
		$place,
		'' !== blts_label_callsign( $uid ),
		function_exists( 'blts_gh_ok' ) ? blts_gh_ok( $uid ) : '' !== blts_profile_field( BLTS_FIELD_NAME, $uid ),
		blts_team_count( $uid ),
		blts_is_team_member( $uid )
	);
}

function blts_icon_bar_html( $uid ) {
	$more  = array(
		'github' => '<path d="M9 19c-4 1.3-4-2-6-2.5M15 21v-3.4a3 3 0 0 0-.8-2.3c2.7-.3 5.5-1.3 5.5-6a4.7 4.7 0 0 0-1.3-3.2 4.4 4.4 0 0 0-.1-3.2s-1-.3-3.4 1.3a11.6 11.6 0 0 0-6 0C6.5 2.6 5.5 2.9 5.5 2.9a4.4 4.4 0 0 0-.1 3.2 4.7 4.7 0 0 0-1.3 3.2c0 4.6 2.8 5.7 5.5 6a3 3 0 0 0-.8 2.3V21"/>',
		'train' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5M22 9v6"/>',
		'help'  => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
		'bell'  => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0"/>',
		'next'  => '<path d="M5 21V4m0 0h11l-2 4 2 4H5"/><path d="M15 17l3 3 3-3"/>',
	);
	$svg   = function ( $k ) use ( $more ) {
		return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $more[ $k ] . '</svg>';
	};
	$count = function_exists( 'bp_notifications_get_unread_notification_count' ) ? (int) bp_notifications_get_unread_notification_count( $uid ) : 0;
	$items = array(
		array( 'train', 'Train', home_url( '/how-to-train-your-ai/' ), '' ),
		array( 'help', 'Help', home_url( '/groups/' . BLTS_MAL_SLUG . '/' ), '' ),
		( function_exists( 'bp_is_active' ) && bp_is_active( 'notifications' ) )
			? array( 'bell', 'Alerts', blts_user_url( $uid ) . 'notifications/', $count ? '<span class="blts-badge" aria-label="' . esc_attr( $count . ' new' ) . '">' . (int) $count . '</span>' : '' )
			: array( 'bell', 'Alerts off', '', '' ),
		blts_needs_github( $uid )
			? array( 'github', 'Add GitHub', blts_github_edit_url( $uid ), '<span class="blts-badge" aria-label="1 step">1</span>' )
			: ( function_exists( 'blts_needs_verify' ) && blts_needs_verify( $uid )
				? array( 'github', 'Verify GitHub', blts_verify_url( $uid ), '<span class="blts-badge" aria-label="1 step">1</span>' )
				: blts_next_step_item( $uid ) ),
	);
	$h = '<nav class="blts-ibar" aria-label="Member tools">';
	foreach ( $items as $it ) {
		$h .= '' === $it[2]
			? '<span class="blts-off" aria-disabled="true">' . $svg( $it[0] ) . '<span>' . esc_html( $it[1] ) . '</span></span>'
			: '<a href="' . esc_url( $it[2] ) . '">' . $svg( $it[0] ) . $it[3] . '<span>' . esc_html( $it[1] ) . '</span></a>';
	}
	return $h . '</nav>';
}

/** A drawn mark: a gold check in a circle when done, a hollow circle when not. Never a color emoji. */
function blts_mark( $done ) {
	return $done
		? '<svg class="blts-mk" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><circle cx="8" cy="8" r="7" fill="#D4A017"/><path d="M4.5 8.3l2.3 2.3 4.7-4.9" fill="none" stroke="#1B2A4A" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'
		: '<svg class="blts-mk" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><circle cx="8" cy="8" r="6.5" fill="none" stroke="#e8edf7" stroke-width="1.5"/></svg>';
}

/** 0.47.1: the GitHub video (0.83.11: "GitHub: Your Force Multiplier", 54 s) (YouTube, privacy-enhanced), lazy-loaded, 16:9. */
function blts_gh_video_html() {
	return '<div class="blts-gh-video" style="max-width:560px;margin:4px 0 10px">'
		. '<p style="margin:0 0 6px;font-weight:700">GitHub is optional, but it multiplies your work. Watch why (54 seconds).</p>'
		. '<div style="position:relative;padding-top:56.25%;border:2px solid #D4A017;border-radius:6px;overflow:hidden">'
		. '<iframe src="' . esc_url( BLTS_GH_VIDEO_EMBED ) . '" title="GitHub: Your Force Multiplier" loading="lazy"'
		. ' allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen'
		. ' referrerpolicy="strict-origin-when-cross-origin" style="position:absolute;top:0;left:0;width:100%;height:100%;border:0"></iframe>'
		. '</div>'
		. '<p style="margin:6px 0 0;font-size:14px">Video won\'t play? <a href="' . esc_url( BLTS_GH_VIDEO_WATCH ) . '" target="_blank" rel="noopener" style="color:#D4A017!important;font-weight:700">Watch it on YouTube &#8599;</a></p>'
		. '</div>';
}

function blts_finish_html( $uid ) {
	$f    = blts_finish_for( $uid );
	$edit = blts_user_url( $uid ) . 'profile/edit/';
	$help = array(
		'place'    => array( 'Add them now', $edit, 'Profile > Edit: ZIP code (Base) and County, State (My Districts).' ),
		'callsign' => array( 'Ask an admin', home_url( '/groups/' . BLTS_MAL_SLUG . '/' ), 'Your call sign is the only name the site shows.' ),
		'github'   => array( 'Create a free GitHub account', 'https://github.com/signup', 'Use the same email you use here. Then put your GitHub username in Profile > Edit, right under your ZIP code.' ),
		'team'     => blts_team_step_help( $uid ),
	);
	$h  = '<section id="blts-finish" class="blts-finish"><h3>' . ( $f['finished'] ? blts_mark( true ) . ' You crossed the finish line' : 'Your finish line: join a team' ) . '</h3>';
	$h .= '<p class="blts-finish-n">' . (int) $f['done'] . ' of ' . (int) $f['total'] . ' steps done</p><ol>';
	foreach ( $f['steps'] as $s ) {
		$h .= '<li class="' . ( $s[2] ? 'is-done' : 'is-open' ) . '"><span class="blts-mark" aria-hidden="true">' . ( $s[2] ? blts_mark( true ) : blts_mark( false ) ) . '</span> ' . esc_html( $s[1] ) . ( $s[2] ? ' <span class="screen-reader-text">(done)</span>' : '' );
		if ( $s[0] === $f['next'] && isset( $help[ $s[0] ] ) ) {
			$x  = $help[ $s[0] ];
			$h .= '<div class="blts-next">' . ( 'github' === $s[0] && ! blts_on_github_edit_page() ? blts_gh_video_html() : '' )
				. '<p>' . esc_html( $x[2] ) . '</p><a class="blts-btn" href="' . esc_url( $x[1] ) . '"'
				. ( 'github' === $s[0] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $x[0] ) . ( 'github' === $s[0] ? ' &#8599;' : '' ) . '</a></div>';
		}
		$h .= '</li>';
	}
	$h .= '</ol><p class="blts-stretch"><b>Stretch goals:</b> '
		. '<span>' . blts_mark( $f['stretch'][0] ) . ' a second team</span> · '
		. '<span>' . blts_mark( $f['stretch'][1] ) . ' a third team</span></p></section>';
	return $h;
}

function blts_profile_css() {
	// .blts-off: a tool that is switched off shows dimmed, not as a link to a missing page.
	return '<style id="blts-profile-css">'
		. '.blts-debt{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:center;gap:.5em;background:#0f1a30;border:1px solid #33497a;border-radius:8px;padding:4px 10px;margin:10px 0;line-height:1.3;font-size:13px;color:#e8edf7}'
		. '.blts-debt-n{color:#D4A017;font-weight:700;font-variant-numeric:tabular-nums;letter-spacing:.02em}'
		. '.blts-debt-s{color:#b8c4dc!important;font-size:11px;text-decoration:underline}'
		. '.blts-ibar{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;background:#1B2A4A;border-radius:10px;padding:6px;margin:0 0 10px}'
		. '.blts-ibar a{position:relative;display:flex;flex-direction:column;align-items:center;gap:2px;padding:6px 2px;border-radius:8px;color:#fff!important;text-decoration:none!important;font-size:12px}'
		. '.blts-ibar a:hover,.blts-ibar a:focus{background:#D4A017;color:#1B2A4A!important}'
		. '.blts-ibar .blts-off{display:flex;flex-direction:column;align-items:center;gap:2px;padding:6px 2px;color:#fff;opacity:.45;font-size:12px;text-decoration:line-through}'
		. '.blts-badge{position:absolute;top:2px;right:calc(50% - 22px);min-width:18px;padding:0 4px;border-radius:9px;background:#fff;color:#1B2A4A;font-size:11px;font-weight:700;line-height:18px;text-align:center;border:1px solid #1B2A4A}'
		. '.blts-finish{background:#0f1a30;border:2px solid #D4A017;border-radius:12px;padding:14px 16px;margin:14px 0;color:#e8edf7}'
		. '.blts-finish h3{color:#D4A017;margin:0 0 4px}.blts-finish-n{margin:0 0 8px;font-weight:600}'
		. '.blts-finish ol{list-style:none;margin:0;padding:0}.blts-finish li{padding:6px 0;border-top:1px solid #23355e}'
		. '.blts-mark{display:inline-block;width:1.4em;text-align:center}.blts-mk{vertical-align:-3px;width:16px!important;height:16px!important;background:none!important;border-radius:0}'
		. '.blts-next{margin:6px 0 4px 1.6em}.blts-next p{margin:0 0 6px;font-size:14px}'
		. '.blts-btn{display:inline-block;background:#D4A017;color:#1B2A4A!important;font-weight:700;padding:6px 12px;border-radius:8px;text-decoration:none!important}'
		. '.blts-stretch{margin:10px 0 0;font-size:14px}'
		. '</style>';
}

// Top of the profile: debt clock (everyone), then the icon bar (own profile only). Moved under the image box.
add_action( 'bp_before_member_home_content', function () {
	$own = function_exists( 'bp_is_my_profile' ) && bp_is_my_profile();
	$h   = blts_debt_clock_html() . ( $own ? blts_icon_bar_html( get_current_user_id() ) : '' );
	if ( '' === $h ) {
		return;
	}
	echo blts_profile_css() . '<div id="blts-ptop">' . $h . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	?>
	<script>
	(function () {
		function place() {
			var top = document.getElementById('blts-ptop'), wrap = document.querySelector('#buddypress .bp-wrap');
			if (top && wrap) { wrap.parentNode.insertBefore(top, wrap); }
		}
		if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', place); } else { place(); }
		var el = document.getElementById('blts-debt');
		if (!el) { return; }
		var a = parseFloat(el.dataset.a), r = parseFloat(el.dataset.r), t = parseInt(el.dataset.t, 10), n = el.querySelector('.blts-debt-n');
		var slow = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		function draw() { n.textContent = '$' + Math.round(a + r * (Date.now() / 1000 - t)).toLocaleString('en-US'); }
		draw();
		setInterval(draw, slow ? 60000 : 1000);
	})();
	</script>
	<?php
} );

// Bottom of the member's own profile: the finish line.
add_action( 'bp_after_member_home_content', function () {
	if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() ) {
		return;
	}
	echo blts_finish_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
} );

/* ---------- Members' home (0.28.0, James 2026-12-27) ---------- */

// Everyone, admins included, lands on their profile after signing in, unless they were on their way to a page.
add_filter( 'login_redirect', function ( $redirect_to, $requested, $user ) {
	if ( ! ( $user instanceof WP_User ) || ! function_exists( 'bp_core_get_user_domain' ) ) {
		return $redirect_to;
	}
	return blts_login_target( $requested, admin_url(), blts_user_url( $user->ID ) );
}, 20, 3 );

// Members never see the WordPress back office: anyone who can't write posts goes to their profile.
// Password and email changes use the profile's Settings tab. Background requests are left alone.
add_action( 'admin_init', function () {
	if ( current_user_can( 'edit_posts' ) || wp_doing_ajax() || wp_doing_cron() || ! is_user_logged_in() ) {
		return;
	}
	$page = basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) );
	if ( in_array( $page, array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php' ), true ) ) {
		return;
	}
	wp_safe_redirect( blts_user_url( get_current_user_id() ) );
	exit;
} );

// The black WordPress toolbar is for admins and editors; members use the site header's Me menu.
add_filter( 'show_admin_bar', function ( $show ) {
	return current_user_can( 'edit_posts' ) ? $show : false;
} );

/* ---------- GitHub username stays in focus until it's added (0.28.2, James 2026-12-27) ---------- */

/** True when a signed-in member still has no GitHub username (admins and editors are never nagged). */
function blts_needs_github( $uid ) {
	return $uid && ! user_can( $uid, 'edit_posts' ) && function_exists( 'blts_field_id' ) && blts_field_id( BLTS_FIELD_NAME )
		&& '' === blts_profile_field( BLTS_FIELD_NAME, $uid );
}

function blts_github_edit_url( $uid ) {
	$base = function_exists( 'bp_xprofile_base_group_id' ) ? (int) bp_xprofile_base_group_id() : 1;
	return blts_user_url( $uid ) . 'profile/edit/group/' . $base . '/#blts-gh';
}

function blts_on_github_edit_page() {
	return function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && function_exists( 'bp_is_my_profile' ) && bp_is_my_profile();
}

// The gold banner: on every page for a signed-in member until the GitHub username is filled. It can't be closed.
add_action( 'wp_body_open', function () {
	$uid = get_current_user_id();
	if ( ! blts_needs_github( $uid ) || blts_on_github_edit_page() || ( function_exists( 'blts_on_listener_page' ) && blts_on_listener_page() ) ) {
		return;
	}
	echo '<div id="blts-ghbar" role="region" aria-label="Your next step" style="background:#D4A017;color:#1B2A4A;padding:10px 16px;text-align:center;font-weight:600;font-size:15px;line-height:1.5">'
		. 'One step left before you can join a team: add your GitHub username. '
		. '<a href="' . esc_url( blts_github_edit_url( $uid ) ) . '" style="display:inline-block;margin:4px 6px;padding:4px 12px;background:#1B2A4A;color:#fff!important;border-radius:6px;text-decoration:none!important">Add it now</a>'
		. '<a href="https://github.com/signup" target="_blank" rel="noopener" style="display:inline-block;margin:4px 6px;padding:4px 12px;border:2px solid #1B2A4A;color:#1B2A4A!important;border-radius:6px;text-decoration:none!important">I need a GitHub account</a>'
		. '</div>';
} );

// The edit page opens on the box: gold outline, scrolled to, cursor in it, with a hint.
add_action( 'wp_footer', function () {
	if ( ! blts_on_github_edit_page() || ! function_exists( 'blts_field_id' ) ) {
		return;
	}
	$fid = blts_field_id( BLTS_FIELD_NAME );
	if ( ! $fid ) {
		return;
	}
	$uid   = get_current_user_id();
	$empty = blts_needs_github( $uid ) ? 1 : 0;
	$msg   = get_user_meta( $uid, 'blts_gh_msg', true );
	delete_user_meta( $uid, 'blts_gh_msg' );
	$note  = is_array( $msg ) ? (string) $msg['m'] : '';
	$bad   = is_array( $msg ) && 'error' === $msg['t'];
	?>
	<script>
	(function () {
		var i = document.getElementById('field_<?php echo (int) $fid; ?>');
		if (!i) { return; }
		var box = i.closest('.editfield') || i.parentNode;
		box.id = 'blts-gh';
		var h = document.createElement('p');
		h.className = 'description';
		h.textContent = 'Your GitHub username, for example NewGuy-RR. Not your email. No account yet? Make a free one at github.com/signup with the same email you use here.';
		i.insertAdjacentElement('afterend', h);
		// 0.46.2: a button straight to GitHub's sign-up page, in a new tab, so they don't have to type the address.
		if (<?php echo (int) $empty; ?>) {
			var g = document.createElement('p');
			g.innerHTML = '<a href="https://github.com/signup" target="_blank" rel="noopener" style="display:inline-block;margin:6px 8px 6px 0;padding:8px 16px;background:#D4A017;color:#1B2A4A!important;border-radius:6px;font-weight:700;text-decoration:none!important">Create my free GitHub account \u2197</a>'
				+ '<span style="font-size:14px">Opens in a new tab. Use the same email as here, then come back and type your new GitHub username in the box above.</span>';
			h.insertAdjacentElement('afterend', g);
			// 0.47.0: the GitHub video (0.83.11: "GitHub: Your Force Multiplier", 54 s), above the box, while the box is empty.
			var v = document.createElement('div');
			v.className = 'blts-gh-video';
			v.style.cssText = 'max-width:560px;margin:0 0 12px';
			var t = document.createElement('p');
			t.style.cssText = 'margin:0 0 6px;font-weight:700';
			t.textContent = 'GitHub is optional, but it multiplies your work. Watch why (54 seconds).';
			var w = document.createElement('div');
			w.style.cssText = 'position:relative;padding-top:56.25%;border:2px solid #1B2A4A;border-radius:6px;overflow:hidden';
			var f = document.createElement('iframe');
			f.src = <?php echo wp_json_encode( BLTS_GH_VIDEO_EMBED ); ?>;
			f.title = 'GitHub: Your Force Multiplier';
			f.loading = 'lazy';
			f.allow = 'accelerometer; encrypted-media; gyroscope; picture-in-picture; web-share';
			f.setAttribute('allowfullscreen', '');
			f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
			f.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;border:0';
			w.appendChild(f);
			v.appendChild(t);
			v.appendChild(w);
			// 0.47.2: a plain link under the player, for when YouTube blocks the embed (bot check, ad blockers).
			var y = document.createElement('p');
			y.style.cssText = 'margin:6px 0 0;font-size:14px';
			y.appendChild(document.createTextNode('Video won\u2019t play? '));
			var ya = document.createElement('a');
			ya.href = <?php echo wp_json_encode( BLTS_GH_VIDEO_WATCH ); ?>;
			ya.target = '_blank';
			ya.rel = 'noopener';
			ya.style.cssText = 'color:#D4A017;font-weight:700';
			ya.textContent = 'Watch it on YouTube \u2197';
			y.appendChild(ya);
			v.appendChild(y);
			box.insertBefore(v, box.firstChild);
		}
		var note = <?php echo wp_json_encode( $note ); ?>;
		if (note) {
			var n = document.createElement('p');
			n.setAttribute('role', 'status');
			n.style.cssText = 'margin:6px 0;padding:6px 10px;border:2px solid #D4A017;border-radius:6px;font-weight:600';
			n.textContent = (<?php echo $bad ? 1 : 0; ?> ? '\u2715 ' : '\u2713 ') + note;
			h.insertAdjacentElement('afterend', n);
		}
		if (<?php echo (int) $empty; ?> || note || location.hash === '#blts-gh') {
			box.style.outline = '3px solid #D4A017';
			box.style.outlineOffset = '4px';
			box.scrollIntoView({ block: 'center' });
			i.focus();
		}
	})();
	</script>
	<?php
} );

// Checked on save: tidy the value, refuse what can't be a GitHub username, and check the account exists.
add_filter( 'xprofile_data_value_before_save', function ( $value, $id, $reserialize = true, $data = null ) {
	if ( ! is_object( $data ) || ! function_exists( 'blts_field_id' ) || (int) $data->field_id !== blts_field_id( BLTS_FIELD_NAME ) || '' === trim( (string) $value ) ) {
		return $value;
	}
	$login = blts_github_login( $value );
	// BuddyPress replaces its own notice with "Changes saved", so the result is kept for the edit page to show by the box.
	$uid   = (int) $data->user_id;
	$say   = function ( $msg, $type ) use ( $uid ) {
		update_user_meta( $uid, 'blts_gh_msg', array( 'm' => $msg, 't' => $type ) );
	};
	if ( '' === $login ) {
		$say( 'That isn\'t a GitHub username. Use letters, numbers and hyphens only, for example NewGuy-RR (not your email). The box was left empty.', 'error' );
		return '';
	}
	$r = wp_remote_get( 'https://api.github.com/users/' . rawurlencode( $login ), array( 'timeout' => 6, 'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ) ) );
	$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
	if ( 404 === $code ) {
		$say( 'No GitHub account is named ' . $login . '. Check the spelling, or make a free account at github.com/signup first. The box was left empty.', 'error' );
		return '';
	}
	if ( 200 === $code ) {
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! empty( $j['login'] ) ) {
			$login = (string) $j['login'];
		}
		$say( 'Found your GitHub account: ' . $login . '. Saved.', 'success' );
	}
	return $login; // GitHub not answering: save the tidied name anyway.
}, 10, 4 );

/* ---------- Next step after GitHub: joining a team (0.29.0) ---------- */

/** Next step icon: "How to join" until a request is sent, then "Request sent", then the finish line. */
function blts_next_step_item( $uid ) {
	$f = blts_finish_for( $uid );
	if ( 'team' === $f['next'] && function_exists( 'blts_join_open_for' ) ) {
		$open = blts_join_open_for( $uid );
		if ( $open ) {
			return array( 'next', 'Request sent', home_url( '/groups/' . $open['team'] . '/#blts-join' ), '' );
		}
		return array( 'next', 'Join a team', blts_find_url( $uid ), '' );
	}
	return array( 'next', 'Next step', '#blts-finish', '' );
}

function blts_team_step_help( $uid ) {
	$ok = blts_join_approved_for( $uid );
	if ( $ok ) {
		return array( 'Join the RuntimeRepublic organization', BLTS_ORG_INVITE, 'Approved! Accept GitHub\'s invitation (check spam if the email didn\'t come). After the team adds you to its roster, this turns gold within the hour.' );
	}
	$open = function_exists( 'blts_join_open_for' ) ? blts_join_open_for( $uid ) : null;
	if ( $open ) {
		$t = blts_teams()[ $open['team'] ] ?? array( 'name' => $open['team'] );
		return array( 'See your request', home_url( '/groups/' . $open['team'] . '/#blts-join' ), 'Request sent to ' . $t['name'] . ' on ' . wp_date( 'M j', (int) $open['t'] ) . '. A team admin answers within 7 days; your 14 days are paused.' );
	}
	return array( 'Find a team', blts_find_url( $uid ), 'Pick a team on your Find a team tab and click Ask to join. A team admin approves, and GitHub emails your invitation to the RuntimeRepublic organization.' );
}

// Site admins (Longbow): requests that waited more than 7 days show on the admin's own profile.
add_action( 'bp_after_member_home_content', function () {
	if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() || ! current_user_can( 'manage_options' ) || ! function_exists( 'blts_join_late' ) ) {
		return;
	}
	$late = blts_join_late();
	if ( ! $late ) {
		return;
	}
	$h = '<section class="blts-finish"><h3>Requests waiting over 7 days (' . count( $late ) . ')</h3><ul>';
	foreach ( $late as $r ) {
		$t  = blts_teams()[ $r['team'] ] ?? array( 'name' => $r['team'] );
		$h .= '<li><a href="' . esc_url( home_url( '/groups/' . $r['team'] . '/#blts-requests' ) ) . '">' . esc_html( blts_label_callsign( (int) $r['uid'] ) . ' → ' . $t['name'] ) . '</a>, asked ' . esc_html( wp_date( 'M j', (int) $r['t'] ) ) . '</li>';
	}
	echo $h . '</ul></section>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
}, 20 );

/* ---------- Onboarding polish (0.31.0, James 2026-12-27) ---------- */

const BLTS_ORG_INVITE = 'https://github.com/orgs/RuntimeRepublic/invitation';

/** The member's approved request that's still waiting on GitHub, if any. */
function blts_join_approved_for( $uid ) {
	if ( ! function_exists( 'blts_join_all' ) ) {
		return null;
	}
	foreach ( blts_join_all() as $req ) {
		if ( (int) $req['uid'] === (int) $uid && 'yes' === $req['st'] ) {
			return $req;
		}
	}
	return null;
}

/** "Join the RuntimeRepublic organization" button with the spam note, for approved members. */
function blts_org_invite_html() {
	return '<p><a class="button" href="' . esc_url( BLTS_ORG_INVITE ) . '" target="_blank" rel="noopener">Join the RuntimeRepublic organization on GitHub</a></p>'
		. '<p class="muted">Sign in to GitHub first, as yourself. The button opens your invitation once a team admin has sent it. No email from GitHub? Check your spam folder; invitations expire after 7 days.</p>';
}

// The call sign under the profile picture. BuddyPress Nouveau shows no name there while Activity is off.
add_action( 'bp_before_member_header_meta', function () {
	$uid = function_exists( 'bp_displayed_user_id' ) ? (int) bp_displayed_user_id() : 0;
	$cs  = $uid ? blts_label_callsign( $uid ) : '';
	if ( '' !== $cs ) {
		echo '<h2 class="blts-callsign" style="margin:0 0 4px;color:#D4A017;font-size:24px;line-height:1.2">' . esc_html( $cs ) . '</h2>';
	}
} );
