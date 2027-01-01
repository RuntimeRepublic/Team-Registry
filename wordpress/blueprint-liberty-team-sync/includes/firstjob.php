<?php
/**
 * First job page (0.70.0, James 2026-12-31 16:00): "The first job should be identifying who is watching your
 * government. Setting up your AI Bot, sponsoring and/or joining a team, or becoming a member at large: $2.97 a year."
 * 0.79.0 (James, 2026-12-31 product audit): Member at Large is free, $2.97 suggested; no automatic charges.
 *
 * Replaces the body of the WordPress page with the slug first-job (the old "find your county's budget" text).
 * The MailPoet sign-up form (id 2) stays, in the right column. Decisions: claude/Robot-Member-Claude-Brainstorm.md,
 * claude/Membership-Club-Model-Brainstorm.md.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_FJ_MAILPOET_FORM = 2;

add_filter( 'the_content', function ( $content ) {
	if ( is_admin() || ! is_page( 'first-job' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	return blts_fj_html();
}, 20 );

function blts_fj_html() {
	$uid     = get_current_user_id();
	$signup  = get_option( 'users_can_register' ) ? wp_registration_url() : '#fj-signup';
	$team    = $uid && function_exists( 'blts_find_url' ) ? blts_find_url( $uid ) : $signup;
	$offices = home_url( '/office/' );
	$btn     = function ( $url, $label, $ghost = false ) {
		return '<a class="fj-btn' . ( $ghost ? ' fj-ghost' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	};
	$step = function ( $n, $title, $body, $buttons ) {
		return '<li class="fj-step"><span class="fj-n">' . (int) $n . '</span><div><h3>' . esc_html( $title ) . '</h3><p>' . $body . '</p><p class="fj-btns">' . $buttons . '</p></div></li>';
	};
	$form = shortcode_exists( 'mailpoet_form' ) ? do_shortcode( '[mailpoet_form id="' . (int) BLTS_FJ_MAILPOET_FORM . '"]' ) : '';
	$css  = '<style>.fj{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:36px;max-width:1120px;margin:24px auto;padding:0 16px;color:#111;font:17px/1.55 Arial,Helvetica,sans-serif}'
		. '.fj h1{font:700 44px/1.12 Georgia,"Times New Roman",serif;color:#1B2A4A;margin:0 0 14px}.fj .fj-lead{font-size:20px;margin:0 0 18px}'
		. '.fj ol{list-style:none;margin:0;padding:0}.fj-step{display:flex;gap:14px;border:1px solid #dcdfe5;border-radius:8px;padding:14px 16px;margin:0 0 12px;background:#fff}'
		. '.fj-n{flex:none;width:36px;height:36px;border-radius:50%;background:#1B2A4A;color:#fff;font:700 17px/36px Arial;text-align:center}'
		. '.fj-step h3{font:700 20px Georgia,serif;color:#1B2A4A;margin:4px 0 4px}.fj-step p{margin:0 0 8px}'
		. '.fj-btns{display:flex;gap:8px;flex-wrap:wrap}.fj-btn{display:inline-block;background:#1B2A4A;color:#fff!important;text-decoration:none;border-radius:4px;padding:8px 14px;font:700 15px Arial}'
		. '.fj-ghost{background:#DCE7F5;color:#1B2A4A!important;border:1px solid #1B2A4A}.fj-ghost:hover,.fj-ghost:focus{background:#C3D5EE}.fj-soon{font-size:14px;color:#555}'
		. '.fj-side{align-self:start;border-top:5px solid #D4A017;background:#f5f6f8;border-radius:6px;padding:22px}.fj-side h2{font:700 28px Georgia,serif;color:#1B2A4A;margin:0 0 6px}'
		. '.fj-note{font-size:14px;color:#555}@media (max-width:820px){.fj{grid-template-columns:1fr}.fj h1{font-size:34px}}</style>';
	return $css . '<div class="fj"><div>'
		. '<h1>Who is watching your government?</h1>'
		. '<p class="fj-lead">Most offices have nobody watching them between elections. Your first job is to find out who is watching yours, and then help cover it.</p>'
		. '<ol>'
		. $step( 1, 'Find who is watching your government',
			'Start with your U.S. Representative, your two U.S. Senators and the White House. A member of Congress is <b>covered</b> at 5 active watchers; the White House at 10. When an office is covered, we stop recruiting for it.',
			$btn( $offices, 'See the Office Holder pages' ) )
		. $step( 2, 'Set up your AI bot',
			'Your own Claude, ChatGPT or Grok checks your offices every day and files a short report with links. A second member checks it before anything goes public. About 15 minutes to set up.',
			$btn( function_exists( 'blts_wk_url_or_gh' ) ? blts_wk_url_or_gh( 'watch/kit/README.md' ) : blts_about_url( 'how-it-works' ), 'Open the Watcher Kit' ) . $btn( blts_about_url( 'how-it-works' ), 'How it works', true ) )
		. $step( 3, 'Sponsor and/or join a team',
			'Teams of up to 9 work one issue at a time. Sponsors keep the site running: no ads, and no data sold.',
			$btn( $team, 'Find a team' ) . $btn( home_url( '/sponsors/' ), 'Become a sponsor', true ) )
		. $step( 4, 'Become a Member at Large: free ($2.97 suggested)',
			'Full sign-in access, comments, My Map and My Districts, and you are counted on the maps (counts only, never by name). Joining is free. A $2.97 gift is suggested, never required, and never charged automatically.',
			$btn( $signup, 'Join free' ) . $btn( home_url( '/sponsors/' ), 'Chip in $2.97', true ) )
		. '</ol>'
		. '<p class="fj-note">Outside Kansas? Same first job: your own offices. Your ZIP and districts stay private (Only Me). Call signs only in public.</p>'
		. '<p class="fj-note"><a href="' . esc_url( blts_about_url( 'concept' ) ) . '">What is a Runtime Republic?</a></p>'
		. '</div><aside class="fj-side" id="fj-signup"><h2>Get your first steps by email</h2><p class="fj-note">We send the steps and updates. We never sell your email.</p>' . $form . '</aside></div>';
}
