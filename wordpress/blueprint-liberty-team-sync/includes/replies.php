<?php
/**
 * Office replies with no account (0.67.0, James 2026-12-31). Decisions: claude/Listener-Letter-PDF-and-Video-Brainstorm.md.
 *
 * The letter's "This issue: reply here" QR opens /reply/?ltr=0007. A staffer fills a short form (office, chamber,
 * position, reply, may-we-publish, official email). Nothing is shown until:
 *   1. the staffer clicks the one-time confirm link sent to a house.gov or senate.gov address (proves they control
 *      that mailbox; a faked From line can't receive the link), and
 *   2. a site admin calls the office's public phone number (house.gov / senate.gov) and marks the reply confirmed
 *      under Tools > Office Replies (House addresses don't say which office; the call closes that gap).
 * Then the bot posts it on the LTR card and the listener page shows it. Until then: "received, not yet confirmed".
 * The staffer's email is kept only until the reply is confirmed or rejected, never shown.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_RP_OPT = 'blts_replies';

function blts_rp_all() {
	$r = get_option( BLTS_RP_OPT, array() );
	return is_array( $r ) ? $r : array();
}

function blts_rp_put( $id, $r ) {
	$all        = blts_rp_all();
	$all[ $id ] = $r;
	update_option( BLTS_RP_OPT, $all, false );
}

/** The campaign for an LTR number (from its back file), or null. */
function blts_rp_campaign( $ltr ) {
	$ltr  = 'LTR-' . str_pad( preg_replace( '/\D/', '', (string) $ltr ), 4, '0', STR_PAD_LEFT );
	$back = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	return ( $back && ( $back['ltr'] ?? '' ) === $ltr ) ? $back : null;
}

function blts_rp_url( $args = array() ) {
	return add_query_arg( $args, home_url( '/reply/' ) );
}

/* ---------- The public page ---------- */

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( ( '' === $base ? 'reply' : $base . '/reply' ) !== $path ) {
		return;
	}
	status_header( 200 );
	nocache_headers();
	add_filter( 'pre_get_document_title', function () {
		return 'Reply to a letter – BluePrintLiberty.com';
	} );
	get_header();
	echo blts_css() . blts_page_css() . '<div class="blts" style="max-width:760px;margin:24px auto;padding:0 16px">' . blts_rp_page() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );

function blts_rp_page() {
	// phpcs:disable WordPress.Security.NonceVerification -- public page; confirm uses a one-time token
	if ( isset( $_GET['confirm'], $_GET['k'] ) ) {
		$id = sanitize_key( wp_unslash( $_GET['confirm'] ) );
		$k  = sanitize_text_field( wp_unslash( $_GET['k'] ) );
		$r  = blts_rp_all()[ $id ] ?? null;
		if ( ! $r || 'emailed' !== $r['st'] || ! hash_equals( (string) $r['tok'], hash( 'sha256', $k ) ) ) {
			return '<div class="card"><h3>That link has already been used or isn\'t valid.</h3></div>';
		}
		$r['st']  = 'email_ok';
		$r['tok'] = '';
		$r['ok_t'] = time();
		blts_rp_put( $id, $r );
		wp_mail( get_option( 'admin_email' ), 'Office reply needs a call-back: ' . $r['office'] . ' (' . $r['ltr'] . ')',
			"A reply on {$r['ltr']} from {$r['office']} was confirmed by email (@{$r['dom']}).\n\nCall the office's public phone number (house.gov / senate.gov) to confirm it's theirs, then mark it under Tools > Office Replies:\n" . admin_url( 'tools.php?page=blts-replies' ) );
		return '<div class="card"><h3>&#10004; Thank you. Your email is confirmed.</h3><p>A Team America volunteer will call your office\'s public number to confirm the reply before it is published. Nothing appears until then.</p></div>';
	}
	if ( isset( $_GET['sent'] ) ) {
		return '<div class="card"><h3>&#10004; Almost done</h3><p>We sent a confirmation link to the email you gave. Click it to confirm. Then a volunteer will call your office\'s public number before anything is published.</p></div>';
	}
	$ltr  = sanitize_text_field( wp_unslash( $_GET['ltr'] ?? '' ) );
	$err  = sanitize_text_field( wp_unslash( $_GET['err'] ?? '' ) );
	// phpcs:enable
	$back = blts_rp_campaign( $ltr );
	if ( ! $back ) {
		return '<div class="card"><h3>Reply to a letter</h3><p>Scan the QR code on the back of the letter you received, or use the link printed on it.</p></div>';
	}
	$pos = '';
	foreach ( blts_reply_positions() as $k => $label ) {
		$pos .= '<label style="display:block"><input type="radio" name="position" value="' . esc_attr( $k ) . '" required> ' . esc_html( $label ) . '</label>';
	}
	$ts = time();
	return '<div class="card"><h3>Reply to ' . esc_html( $back['ltr'] ) . ': ' . esc_html( $back['title'] ?? '' ) . '</h3>'
		. '<p><b>The ask:</b> ' . esc_html( $back['ask'] ) . '</p>'
		. '<p class="muted">For congressional office staff. No account needed. How we make sure a reply really comes from your office: (1) we email a confirm link to your official house.gov or senate.gov address; (2) a volunteer calls your office\'s public phone number to confirm. Nothing is published before both.</p>'
		. ( '' !== $err ? '<p style="font-weight:bold">&#9888; ' . esc_html( $err ) . '</p>' : '' )
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="blts_reply_send"><input type="hidden" name="ltr" value="' . esc_attr( $back['ltr'] ) . '">'
		. '<input type="hidden" name="ts" value="' . (int) $ts . '"><input type="hidden" name="sig" value="' . esc_attr( wp_hash( 'blts-rp|' . $ts ) ) . '">'
		. '<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>'
		. '<p>Office: <label><input type="radio" name="chamber" value="house" checked> U.S. House</label> <label><input type="radio" name="chamber" value="senate"> U.S. Senate</label></p>'
		. '<p><label>Member\'s name and district or state<br><input type="text" name="office" maxlength="80" required style="width:100%" placeholder="Rep. Jane Doe (KS-4)"></label></p>'
		. '<p><b>Position</b>' . $pos . '</p>'
		. '<p><label>Reply (optional, up to 1,500 characters)<br><textarea name="text" rows="6" maxlength="1500" style="width:100%"></textarea></label></p>'
		. '<p><label>Your name and title (optional)<br><input type="text" name="staff" maxlength="80" style="width:100%"></label></p>'
		. '<p><label><input type="checkbox" name="publish" value="1"> We may publish this reply\'s text. (If unchecked, only the office\'s position is counted.)</label></p>'
		. '<p><label>Official email (house.gov or senate.gov) for the confirm link<br><input type="email" name="email" required style="width:100%"></label></p>'
		. '<p class="muted">Your email is used only for the confirm link and deleted once the reply is confirmed or rejected. It is never shown.</p>'
		. '<p><button class="button button-primary">Send reply</button></p></form></div>';
}

add_action( 'admin_post_nopriv_blts_reply_send', 'blts_rp_send' );
add_action( 'admin_post_blts_reply_send', 'blts_rp_send' );

function blts_rp_send() {
	// phpcs:disable WordPress.Security.NonceVerification -- public form; signed timestamp, honeypot and rate limit instead (pages may be cached)
	$ltr  = sanitize_text_field( wp_unslash( $_POST['ltr'] ?? '' ) );
	$back = blts_rp_campaign( $ltr );
	$num  = preg_replace( '/\D/', '', $ltr );
	$fail = function ( $msg ) use ( $num ) {
		wp_safe_redirect( blts_rp_url( array( 'ltr' => $num, 'err' => $msg ) ) );
		exit;
	};
	$ts = (int) ( $_POST['ts'] ?? 0 );
	if ( ! $back || '' !== (string) ( $_POST['website'] ?? '' ) || ! hash_equals( wp_hash( 'blts-rp|' . $ts ), (string) ( $_POST['sig'] ?? '' ) ) || time() - $ts < 4 || time() - $ts > DAY_IN_SECONDS ) {
		$fail( 'Please try again.' );
	}
	$ipk = 'blts_rp_ip_' . substr( hash( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() ), 0, 20 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$n   = (int) get_transient( $ipk );
	if ( $n >= 5 ) {
		$fail( 'Too many replies from here in the last hour. Please try later.' );
	}
	$chamber = 'senate' === ( $_POST['chamber'] ?? '' ) ? 'senate' : 'house';
	$office  = function_exists( 'blts_lg_office' ) ? blts_lg_office( wp_unslash( $_POST['office'] ?? '' ) ) : '';
	$posn    = sanitize_key( wp_unslash( $_POST['position'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$check   = blts_reply_email_check( $email, $chamber, $office );
	if ( '' === $office || ! isset( blts_reply_positions()[ $posn ] ) ) {
		$fail( 'Fill in the office and the position.' );
	}
	if ( ! $check[0] ) {
		$fail( $check[1] );
	}
	// phpcs:enable
	set_transient( $ipk, $n + 1, HOUR_IN_SECONDS );
	$id  = 'r' . time() . wp_rand( 100, 999 );
	$key = wp_generate_password( 32, false );
	blts_rp_put( $id, array(
		'ltr'     => $back['ltr'],
		'chamber' => $chamber,
		'office'  => $office,
		'position' => $posn,
		'text'    => substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 1500 ), // phpcs:ignore WordPress.Security.NonceVerification
		'staff'   => substr( sanitize_text_field( wp_unslash( $_POST['staff'] ?? '' ) ), 0, 80 ), // phpcs:ignore WordPress.Security.NonceVerification
		'publish' => ! empty( $_POST['publish'] ), // phpcs:ignore WordPress.Security.NonceVerification
		'email'   => $email,
		'dom'     => substr( $email, strpos( $email, '@' ) + 1 ),
		'note'    => $check[1],
		'tok'     => hash( 'sha256', $key ),
		'st'      => 'emailed',
		't'       => time(),
	) );
	wp_mail( $email, 'Confirm your office\'s reply on ' . $back['ltr'],
		"Someone used this address to send a reply for {$office} on {$back['ltr']} ({$back['title']}).\n\nIf that was you, confirm here:\n" . blts_rp_url( array( 'confirm' => $id, 'k' => $key ) )
		. "\n\nA Team America volunteer will then call your office's public phone number before anything is published. If this wasn't you, ignore this email; nothing will be published.\n\nBlueprintLiberty.com · RuntimeRepublic.com" );
	wp_safe_redirect( blts_rp_url( array( 'sent' => 1 ) ) );
	exit;
}

/* ---------- Admin: call-back and publish ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Office Replies', 'Office Replies', 'manage_options', 'blts-replies', 'blts_rp_admin_page' );
} );

add_action( 'admin_post_blts_reply_review', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	$id = sanitize_key( wp_unslash( $_POST['id'] ?? '' ) );
	check_admin_referer( 'blts_rp_' . $id );
	$r = blts_rp_all()[ $id ] ?? null;
	if ( $r && 'email_ok' === $r['st'] ) {
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( 'confirm' === $do ) {
			$r['st']     = 'confirmed';
			$r['call']   = substr( sanitize_text_field( wp_unslash( $_POST['call'] ?? '' ) ), 0, 120 );
			$r['by']     = get_current_user_id();
			$r['conf_t'] = time();
			$r['rec']    = blts_rp_file( $r );
		} elseif ( 'reject' === $do ) {
			$r['st'] = 'rejected';
		}
		if ( in_array( $r['st'], array( 'confirmed', 'rejected' ), true ) ) {
			$r['email'] = ''; // keep only the domain
		}
		blts_rp_put( $id, $r );
	}
	wp_safe_redirect( admin_url( 'tools.php?page=blts-replies' ) );
	exit;
} );

/** Post a confirmed reply on the LTR card. Returns the comment's link, or ''. */
function blts_rp_file( $r ) {
	$back = blts_rp_campaign( $r['ltr'] );
	if ( ! $back || empty( $back['issue'] ) || ! function_exists( 'blts_vote_api' ) ) {
		return '';
	}
	$body = '**Office reply: ' . $r['office'] . ' (' . ( 'senate' === $r['chamber'] ? 'U.S. Senate' : 'U.S. House' ) . ")**\n\n"
		. '- Position: ' . blts_reply_positions()[ $r['position'] ] . "\n"
		. '- Confirmed: official email (@' . $r['dom'] . ') and a call to the office\'s public number, ' . gmdate( 'F j, Y', (int) $r['conf_t'] ) . "\n"
		. ( $r['publish'] && '' !== $r['text'] ? "\n> " . str_replace( "\n", "\n> ", $r['text'] ) . "\n" . ( '' !== $r['staff'] ? "\n— " . $r['staff'] . "\n" : '' ) : "\n(The office asked that only its position be counted.)\n" )
		. "\nPosted by the site after both checks. Offices may correct or withdraw a reply at any time.";
	$c = blts_vote_api( 'POST', '/repos/RuntimeRepublic/Team-America/issues/' . (int) $back['issue'] . '/comments', array( 'body' => $body ) );
	return 201 === (int) $c['code'] ? (string) ( $c['data']['html_url'] ?? '' ) : '';
}

function blts_rp_admin_page() {
	echo '<div class="wrap"><h1>Office Replies</h1><p>Replies from the no-account page (/reply/). Publish only after <b>both</b>: the staffer clicked the email link, and you called the office\'s <b>public</b> phone number (house.gov / senate.gov) and they confirmed the reply is theirs.</p>';
	echo '<table class="widefat striped"><thead><tr><th>When</th><th>Card</th><th>Office</th><th>Position</th><th>Reply</th><th>Email</th><th>Status / action</th></tr></thead><tbody>';
	$all = blts_rp_all();
	uasort( $all, function ( $a, $b ) {
		return (int) $b['t'] <=> (int) $a['t'];
	} );
	foreach ( $all as $id => $r ) {
		$act = '';
		if ( 'email_ok' === $r['st'] ) {
			$act = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="blts_reply_review"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'blts_rp_' . $id, '_wpnonce', true, false )
				. '<input type="text" name="call" placeholder="Called: number, who answered" required style="width:200px"> <button class="button button-primary" name="do" value="confirm">Call confirmed: publish</button> <button class="button" name="do" value="reject" formnovalidate>Reject</button></form>';
		}
		$st = array( 'emailed' => 'Waiting for the email link', 'email_ok' => 'Email confirmed: call the office', 'confirmed' => '&#10004; Confirmed and published', 'rejected' => '&#10006; Rejected' )[ $r['st'] ] ?? esc_html( $r['st'] );
		echo '<tr><td>' . esc_html( wp_date( 'M j, g:i a', (int) $r['t'] ) ) . '</td><td>' . esc_html( $r['ltr'] ) . '</td><td>' . esc_html( $r['office'] ) . '</td><td>' . esc_html( blts_reply_positions()[ $r['position'] ] ?? '' ) . '</td><td>' . esc_html( wp_trim_words( $r['text'], 25 ) ) . ( $r['publish'] ? '' : ' <i>(position only)</i>' ) . '</td>'
			. '<td>@' . esc_html( $r['dom'] ) . ( $r['note'] ? '<br><small>' . esc_html( $r['note'] ) . '</small>' : '' ) . '</td><td>' . $st . ( ! empty( $r['rec'] ) ? ' <a href="' . esc_url( $r['rec'] ) . '" target="_blank" rel="noopener">record</a>' : '' ) . $act . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $st is fixed text
	}
	if ( ! $all ) {
		echo '<tr><td colspan="7">No replies yet.</td></tr>';
	}
	echo '</tbody></table></div>';
}

/** For the listener page: confirmed replies and how many are waiting. */
function blts_rp_listener_html( $ltr ) {
	$ok   = '';
	$wait = 0;
	foreach ( blts_rp_all() as $r ) {
		if ( ( $r['ltr'] ?? '' ) !== $ltr ) {
			continue;
		}
		if ( 'confirmed' === $r['st'] ) {
			$ok .= '<li><b>' . esc_html( $r['office'] ) . ':</b> ' . esc_html( blts_reply_positions()[ $r['position'] ] ?? '' ) . ' <span class="muted">(' . esc_html( gmdate( 'M j', (int) $r['conf_t'] ) ) . ')</span>'
				. ( $r['publish'] && '' !== $r['text'] ? '<br><i>' . esc_html( wp_trim_words( $r['text'], 60 ) ) . '</i>' : '' ) . '</li>';
		} elseif ( in_array( $r['st'], array( 'emailed', 'email_ok' ), true ) ) {
			$wait++;
		}
	}
	if ( '' === $ok && ! $wait ) {
		return '';
	}
	return '<div class="card"><h3>Office replies</h3>' . ( '' !== $ok ? '<ul>' . $ok . '</ul>' : '' ) . ( $wait ? '<p class="muted">' . (int) $wait . ' received, not yet confirmed with the office.</p>' : '' )
		. '<p class="muted">Published only after the office confirmed by official email and by phone.</p></div>';
}
