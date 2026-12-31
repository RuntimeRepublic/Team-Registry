<?php
/**
 * Office replies with no account (0.67.0, James 2026-12-31; page reworked 14:28: reply to the sender first, where we look
 * for a press release on the office's official site, then a simple, formal Office Holder reply form). Decisions: claude/Listener-Letter-PDF-and-Video-Brainstorm.md.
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

/** The reply page. $office: an Office Holder entry (0.68.0) to fill in that office's press page and the form. */
function blts_rp_page( $office = null ) {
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
		return '<div class="card"><h3>&#10004; Thank you. Your email is confirmed.</h3><p>' . ( ! empty( $r['press_ok'][0] ) ? 'Your press release link checks out; the reply will be published after a final review.' : 'A volunteer will confirm with your office by its public phone number before the reply is published. Nothing appears until then.' ) . '</p></div>';
	}
	if ( isset( $_GET['sent'] ) ) {
		return '<div class="card"><h3>&#10004; Almost done</h3><p>We sent a confirmation link to the email you gave. Click it to confirm. Then a volunteer will call your office\'s public number before anything is published.</p></div>';
	}
	$ltr  = sanitize_text_field( wp_unslash( $_GET['ltr'] ?? '' ) );
	if ( '' === $ltr && $office && function_exists( 'blts_lp_back' ) ) {
		$ltr = (string) ( blts_lp_back()['ltr'] ?? '' ); // the office page defaults to the current campaign
	}
	$err  = sanitize_text_field( wp_unslash( $_GET['err'] ?? '' ) );
	// phpcs:enable
	$back = blts_rp_campaign( $ltr );
	if ( ! $back ) {
		return '<div class="card"><h3>Reply to a letter</h3><p>Scan the QR code on the back of the letter you received, or use the link printed on it.</p></div>';
	}
	$pos = '';
	foreach ( blts_reply_positions() as $k => $label ) {
		$pos .= '<label class="rp-opt"><input type="radio" name="position" value="' . esc_attr( $k ) . '" required> ' . esc_html( $label ) . '</label>';
	}
	$ts   = time();
	$offs = '';
	foreach ( $office ? array( $office ) : ( function_exists( 'blts_lp_officials' ) ? blts_lp_officials() : array() ) as $o ) {
		if ( ! empty( $o['website'] ) ) {
			$offs .= '<li>' . esc_html( ( $o['title'] ?? '' ) . ' ' . ( $o['name'] ?? '' ) ) . ': <a href="' . esc_url( $o['press'] ?? $o['website'] ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '~^https?://~', '', (string) ( $o['press'] ?? $o['website'] ) ) ) . '</a></li>';
		}
	}
	$css = '<style>.rp{border:1px solid #c9c9c9;border-radius:4px;background:#fff;color:#111;font-family:Georgia,"Times New Roman",serif}.rp-hd{background:#1B2A4A;color:#fff;padding:18px 24px;border-bottom:4px solid #D4A017}.rp-hd .k{font:600 11px/1.2 Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase;color:#D4A017}.rp-hd h2{color:#fff;margin:6px 0 2px;font-size:24px}.rp-hd p{margin:0;font:14px/1.4 Arial,sans-serif;color:#e8ecf3}'
		. '.rp-b{padding:18px 24px}.rp-s{border-top:1px solid #e2e2e2;padding:14px 0}.rp-s:first-child{border-top:0}.rp-s h3{margin:0 0 6px;font-size:17px;color:#1B2A4A}.rp-n{display:inline-block;width:22px;height:22px;line-height:22px;text-align:center;border:1.5px solid #1B2A4A;border-radius:50%;font:600 12px Arial,sans-serif;margin-right:6px}'
		. '.rp label{font:14px/1.5 Arial,sans-serif}.rp .rp-opt{display:block}.rp input[type=text],.rp input[type=email],.rp input[type=url],.rp textarea{width:100%;box-sizing:border-box;border:1px solid #9a9a9a;border-radius:3px;padding:7px;font:15px Arial,sans-serif;background:#fff;color:#111}.rp .rp-f{margin:10px 0}.rp .rp-m{font:12.5px/1.45 Arial,sans-serif;color:#444}.rp button{background:#1B2A4A;color:#fff;border:0;border-radius:3px;padding:10px 18px;font:600 15px Arial,sans-serif;cursor:pointer}.rp-ask{border-left:4px solid #D4A017;padding:6px 12px;background:#faf7ee;font-size:16px}</style>';
	return $css . '<div class="rp"><div class="rp-hd"><div class="k">Reply from the Office Holder</div><h2>' . esc_html( $back['ltr'] ) . ': ' . esc_html( $back['title'] ?? '' ) . '</h2><p>For congressional offices that received a constituent letter on this issue.</p></div><div class="rp-b">'
		. '<div class="rp-s"><div class="rp-ask"><b>The request:</b> ' . esc_html( $back['ask'] ) . '</div></div>'
		. '<div class="rp-s"><h3><span class="rp-n">1</span>Reply to the constituent</h3><p class="rp-m">The best reply goes straight to the person who wrote you: their name and return address are on the front of the letter. Nothing here replaces that.</p></div>'
		. '<div class="rp-s"><h3><span class="rp-n">2</span>Where we look for your press release</h3><p class="rp-m">If your office takes action (for example, cosponsoring), we look for a press release or statement on your <b>official website</b>' . ( $offs ? ':' : ' (yourname.house.gov or yourname.senate.gov), on its press or news page.' ) . '</p>' . ( $offs ? '<ul class="rp-m">' . $offs . '</ul>' : '' ) . '<p class="rp-m">Official links are listed with the reply and on the letter record. We link to your words; we never copy or edit them.</p></div>'
		. '<div class="rp-s"><h3><span class="rp-n">3</span>Submit a reply from the Office Holder</h3>'
		. '<p class="rp-m">No account needed. Before anything is published: (a) we email a confirm link to your official house.gov or senate.gov address, and (b) a volunteer confirms with your office by its public phone number, unless you include a press release link on your official website.</p>'
		. ( '' !== $err ? '<p style="font:600 14px Arial,sans-serif">&#9888; ' . esc_html( $err ) . '</p>' : '' )
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="blts_reply_send"><input type="hidden" name="ltr" value="' . esc_attr( $back['ltr'] ) . '">' . ( $office ? '<input type="hidden" name="oid" value="' . esc_attr( $office['id'] ) . '">' : '' ) . ''
		. '<input type="hidden" name="ts" value="' . (int) $ts . '"><input type="hidden" name="sig" value="' . esc_attr( wp_hash( 'blts-rp|' . $ts ) ) . '">'
		. '<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>'
		. '<div class="rp-f"><label><input type="radio" name="chamber" value="house"' . ( $office && 'senate' === ( $office['chamber'] ?? '' ) ? '' : ' checked' ) . '> U.S. House of Representatives</label> &nbsp; <label><input type="radio" name="chamber" value="senate"' . ( $office && 'senate' === ( $office['chamber'] ?? '' ) ? ' checked' : '' ) . '> U.S. Senate</label></div>'
		. '<div class="rp-f"><label>Office Holder (name and district or state)<input type="text" name="office" maxlength="80" required placeholder="Rep. Jane Doe (KS-4)"' . ( $office ? ' value="' . esc_attr( blts_op_label( $office ) ) . '"' : '' ) . '></label></div>'
		. '<div class="rp-f"><b style="font:600 14px Arial,sans-serif">Position</b>' . $pos . '</div>'
		. '<div class="rp-f"><label>Press release or statement on your official website (optional)<input type="url" name="press_url" maxlength="300" placeholder="https://yourname.house.gov/media/press-releases/..."></label></div>'
		. '<div class="rp-f"><label>Reply (optional, up to 1,500 characters)<textarea name="text" rows="5" maxlength="1500"></textarea></label></div>'
		. '<div class="rp-f"><label>Staff name and title (optional)<input type="text" name="staff" maxlength="80"></label></div>'
		. '<div class="rp-f"><label><input type="checkbox" name="publish" value="1"> The Office Holder agrees that this reply\'s text may be published. (If unchecked, only the position is counted.)</label></div>'
		. '<div class="rp-f"><label>Official email (house.gov or senate.gov), for the confirm link only<input type="email" name="email" required></label></div>'
		. '<p class="rp-m">Your email is deleted once the reply is confirmed or declined, and is never shown.</p>'
		. '<div class="rp-f"><button>Submit the Office Holder\'s reply</button></div></form></div>'
		. '<p class="rp-m" style="border-top:1px solid #e2e2e2;padding-top:10px;margin:0">BlueprintLiberty.com, a citizens\' site; not a government website. Letter record: <a href="https://github.com/RuntimeRepublic/Team-America/issues/' . (int) ( $back['issue'] ?? 0 ) . '" target="_blank" rel="noopener">' . esc_html( $back['ltr'] ) . '</a>.</p></div></div>';
}

/** Is a press release link on an official House or Senate site, and does it mention the bill or the card? Returns array( ok, note ). */
function blts_rp_check_press( $url, $back ) {
	$url  = esc_url_raw( (string) $url );
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( '' === $url ) {
		return array( false, '' );
	}
	if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\.)(house|senate)\.gov$/', $host ) ) {
		return array( false, 'Press link is not on an official house.gov or senate.gov site.' );
	}
	$r = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 3, 'limit_response_size' => 600000 ) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return array( false, 'Press link did not load (' . $host . ').' );
	}
	$body = strtolower( wp_strip_all_tags( (string) wp_remote_retrieve_body( $r ) ) );
	foreach ( array( 'h.r. 25', 'h.r.25', 'fairtax', 'fair tax', strtolower( (string) ( $back['ltr'] ?? '' ) ) ) as $w ) {
		if ( '' !== $w && false !== strpos( $body, $w ) ) {
			return array( true, 'Press release on ' . $host . ' mentions the bill.' );
		}
	}
	return array( false, 'Press link loads (' . $host . ') but does not mention H.R. 25 or the FairTax.' );
}

add_action( 'admin_post_nopriv_blts_reply_send', 'blts_rp_send' );
add_action( 'admin_post_blts_reply_send', 'blts_rp_send' );

function blts_rp_send() {
	// phpcs:disable WordPress.Security.NonceVerification -- public form; signed timestamp, honeypot and rate limit instead (pages may be cached)
	$ltr  = sanitize_text_field( wp_unslash( $_POST['ltr'] ?? '' ) );
	$back = blts_rp_campaign( $ltr );
	$num  = preg_replace( '/\D/', '', $ltr );
	$oid  = sanitize_key( wp_unslash( $_POST['oid'] ?? '' ) );
	$oid  = function_exists( 'blts_op_offices' ) && isset( blts_op_offices()[ $oid ] ) ? $oid : '';
	$to   = function ( $args ) use ( $oid ) { // back to the office page when the form came from one
		return $oid ? add_query_arg( $args, blts_op_url( $oid ) ) . '#reply' : blts_rp_url( $args );
	};
	$fail = function ( $msg ) use ( $num, $to ) {
		wp_safe_redirect( $to( array( 'ltr' => $num, 'err' => $msg ) ) );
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
		'oid'     => $oid,
		'office'  => $office,
		'position' => $posn,
		'text'    => substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ), 0, 1500 ), // phpcs:ignore WordPress.Security.NonceVerification
		'staff'   => substr( sanitize_text_field( wp_unslash( $_POST['staff'] ?? '' ) ), 0, 80 ), // phpcs:ignore WordPress.Security.NonceVerification
		'publish' => ! empty( $_POST['publish'] ), // phpcs:ignore WordPress.Security.NonceVerification
		'email'   => $email,
		'dom'     => substr( $email, strpos( $email, '@' ) + 1 ),
		'note'    => $check[1],
		'press'   => esc_url_raw( wp_unslash( $_POST['press_url'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification
		'press_ok' => blts_rp_check_press( wp_unslash( $_POST['press_url'] ?? '' ), $back ), // phpcs:ignore WordPress.Security.NonceVerification
		'tok'     => hash( 'sha256', $key ),
		'st'      => 'emailed',
		't'       => time(),
	) );
	wp_mail( $email, 'Confirm your office\'s reply on ' . $back['ltr'],
		"Someone used this address to send a reply for {$office} on {$back['ltr']} ({$back['title']}).\n\nIf that was you, confirm here:\n" . blts_rp_url( array( 'confirm' => $id, 'k' => $key ) )
		. "\n\nA Team America volunteer will then call your office's public phone number before anything is published. If this wasn't you, ignore this email; nothing will be published.\n\nBlueprintLiberty.com · RuntimeRepublic.com" );
	wp_safe_redirect( $to( array( 'sent' => 1 ) ) );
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
		. '- Confirmed: official email (@' . $r['dom'] . ') and ' . ( ! empty( $r['press_ok'][0] ) ? 'a press release on the official site: ' . $r['press'] : 'a call to the office\'s public number' ) . ', ' . gmdate( 'F j, Y', (int) $r['conf_t'] ) . "\n"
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
				. ( ! empty( $r['press_ok'][0] ) ? '<input type="hidden" name="call" value="Press release on official site">' : '<input type="text" name="call" placeholder="Called: number, who answered" required style="width:200px">' ) . ' <button class="button button-primary" name="do" value="confirm">Call confirmed: publish</button> <button class="button" name="do" value="reject" formnovalidate>Reject</button></form>';
		}
		$st = array( 'emailed' => 'Waiting for the email link', 'email_ok' => 'Email confirmed: call the office', 'confirmed' => '&#10004; Confirmed and published', 'rejected' => '&#10006; Rejected' )[ $r['st'] ] ?? esc_html( $r['st'] );
		echo '<tr><td>' . esc_html( wp_date( 'M j, g:i a', (int) $r['t'] ) ) . '</td><td>' . esc_html( $r['ltr'] ) . '</td><td>' . esc_html( $r['office'] ) . '</td><td>' . esc_html( blts_reply_positions()[ $r['position'] ] ?? '' ) . '</td><td>' . esc_html( wp_trim_words( $r['text'], 25 ) ) . ( $r['publish'] ? '' : ' <i>(position only)</i>' ) . '</td>'
			. '<td>@' . esc_html( $r['dom'] ) . ( $r['note'] ? '<br><small>' . esc_html( $r['note'] ) . '</small>' : '' ) . ( ! empty( $r['press'] ) ? '<br><a href="' . esc_url( $r['press'] ) . '" target="_blank" rel="noopener">press release</a> ' . ( ! empty( $r['press_ok'][0] ) ? '&#10004;' : '&#10006;' ) . ' <small>' . esc_html( $r['press_ok'][1] ?? '' ) . '</small>' : '' ) . '</td><td>' . $st . ( ! empty( $r['rec'] ) ? ' <a href="' . esc_url( $r['rec'] ) . '" target="_blank" rel="noopener">record</a>' : '' ) . $act . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- $st is fixed text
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
				. ( ! empty( $r['press_ok'][0] ) ? ' &middot; <a href="' . esc_url( $r['press'] ) . '" target="_blank" rel="noopener">official press release</a>' : '' )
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
