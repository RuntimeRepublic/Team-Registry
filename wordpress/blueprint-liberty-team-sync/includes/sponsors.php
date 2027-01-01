<?php
/**
 * Sponsors page (0.72.0, James 2026-12-31 20:52: "/sponsors/ ... Why is this blank? Can add a form or text?").
 * The footer and the About Us pages link to /sponsors/, but no page existed, so WordPress showed "Page not found".
 *
 * /sponsors/ : why sponsor, the public sponsor list, and a sponsor form. There is no Stripe sponsor price yet, so the
 * form records a pledge and emails the admin, who sends a secure payment link. No card numbers are ever taken here.
 * Rules (LOP-LLC-Goal-and-Sponsorships, Member-at-Large-Policy section 13): listed by call sign or business name only
 * with the sponsor's yes; showing the amount is optional; until outside sponsors sign up, Lean Office Pro LLC is listed.
 * Tools › Sponsors: the pledges, with "Paid: list now" (if they said yes) or Remove. Emails stay private.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_SP_AMOUNTS = array( 'm3' => '$3 each month (reminder)', 'm10' => '$10 each month (reminder)', 'm25' => '$25 each month (reminder)', 'once' => 'One time, any amount' ); // 0.79.0: no automatic charges; monthly = a reminder and a new one-time payment

function blts_sp_all() {
	$a = get_option( 'blts_sponsor_pledges', array() );
	return is_array( $a ) ? $a : array();
}

function blts_sp_url( $args = array() ) {
	return add_query_arg( $args, home_url( '/sponsors/' ) );
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( 'sponsors' !== $path || get_page_by_path( 'sponsors' ) ) {
		return; // a real WordPress page named "sponsors" wins
	}
	blts_virtual_page( 'Sponsors – BluePrintLiberty.com' );
	get_header();
	echo blts_sp_page(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );

function blts_sp_page() {
	// phpcs:disable WordPress.Security.NonceVerification -- display only
	$sent = ! empty( $_GET['sent'] );
	$err  = sanitize_text_field( wp_unslash( $_GET['err'] ?? '' ) );
	// phpcs:enable
	$list = '';
	foreach ( blts_sp_all() as $p ) {
		if ( 'listed' === ( $p['st'] ?? '' ) ) {
			$list .= '<li>' . esc_html( $p['name'] ) . ( ! empty( $p['show_amt'] ) ? ' <span class="sp-m">(' . esc_html( BLTS_SP_AMOUNTS[ $p['amt'] ] ?? '' ) . ')</span>' : '' ) . '</li>';
		}
	}
	if ( '' === $list ) {
		$list = '<li>Lean Office Pro LLC <span class="sp-m">(founding sponsor)</span></li>';
	}
	$u    = wp_get_current_user();
	$call = $u && $u->ID ? $u->display_name : '';
	$ts   = time();
	$opts = '';
	foreach ( BLTS_SP_AMOUNTS as $k => $l ) {
		$opts .= '<label class="sp-opt"><input type="radio" name="amt" value="' . esc_attr( $k ) . '"' . ( 'm10' === $k ? ' checked' : '' ) . '> ' . esc_html( $l ) . '</label>';
	}
	$css = '<style>.sp{max-width:1000px;margin:20px auto;padding:0 14px;display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:28px;color:#111;font:16px/1.55 Arial,Helvetica,sans-serif}'
		. '.sp h1{font:700 38px/1.15 Georgia,serif;color:#1B2A4A;margin:0 0 10px}.sp h2{font:700 22px Georgia,serif;color:#1B2A4A;margin:18px 0 6px}.sp-m{color:#555;font-size:14px}'
		. '.sp-card{border:1px solid #dcdfe5;border-radius:8px;padding:14px 16px;background:#fff;margin:0 0 12px}.sp-list{margin:6px 0;padding-left:20px}'
		. '.sp-side{align-self:start;border-top:5px solid #D4A017;background:#f5f6f8;border-radius:6px;padding:20px}.sp-side h2{margin-top:0}'
		. '.sp label{display:block;margin:8px 0 2px;font-size:14px}.sp .sp-opt{margin:4px 0}.sp input[type=text],.sp input[type=email]{width:100%;box-sizing:border-box;border:1px solid #9a9a9a;border-radius:3px;padding:8px;font:15px Arial}'
		. '.sp button{background:#1B2A4A;color:#fff;border:0;border-radius:4px;padding:10px 18px;font:700 15px Arial;cursor:pointer;margin-top:10px}.sp-ok{border:2px solid #1B2A4A;border-radius:6px;padding:12px;background:#fff}'
		. '@media (max-width:820px){.sp{grid-template-columns:1fr}.sp h1{font-size:30px}}</style>';
	$form = $sent
		? '<div class="sp-ok"><b>&#10004; Thank you.</b> We got your pledge and will email you a secure payment link. Nothing is charged until you pay through that link.</div>'
		: ( '' !== $err ? '<p><b>&#9888; ' . esc_html( $err ) . '</b></p>' : '' )
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. '<input type="hidden" name="action" value="blts_sponsor"><input type="hidden" name="ts" value="' . (int) $ts . '"><input type="hidden" name="sig" value="' . esc_attr( wp_hash( 'blts-sp|' . $ts ) ) . '">'
		. '<p style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>'
		. '<b style="font-size:14px">How much</b>' . $opts
		. '<label>Name to show: your call sign or business name<input type="text" name="name" maxlength="60" required value="' . esc_attr( $call ) . '"></label>'
		. '<label><input type="checkbox" name="list" value="1" checked> List me as a sponsor on this page</label>'
		. '<label><input type="checkbox" name="show_amt" value="1"> Show the amount next to my name</label>'
		. '<label>Email, for the payment link only<input type="email" name="email" required value="' . esc_attr( $u && $u->ID ? $u->user_email : '' ) . '"></label>'
		. '<button>Send my pledge</button>'
		. '<p class="sp-m">Online checkout opens soon. Until then we email a secure Stripe payment link. Monthly sponsors get a reminder each month and pay again; nothing is charged automatically. We never ask for card numbers here, and we never sell your email.</p></form>';
	return $css . '<div class="sp"><div>'
		. '<h1>Sponsor BlueprintLiberty.com</h1>'
		. '<p>This site runs on paid hosting, domains, AI tools and narration. It carries <b>no ads</b> and <b>sells no data</b>. Members and friends keep it running and improving.</p>'
		. '<div class="sp-card"><h2>What your sponsorship pays for</h2><ul class="sp-list"><li>Hosting and the two domains</li><li>The tools behind Office Holder pages, maps and letters</li><li>AI narration for videos and the podcast</li><li>New features members vote for</li></ul></div>'
		. '<div class="sp-card"><h2>Our sponsors</h2><ul class="sp-list">' . $list . '</ul><p class="sp-m">Listed by call sign or business name, only with the sponsor\'s yes.</p></div>'
		. '<p class="sp-m">Lean Office Pro LLC runs this site. It is not a non-profit, so sponsorships are not tax-deductible donations.</p>'
		. '</div><aside class="sp-side"><h2>Become a sponsor</h2>' . $form . '</aside></div>';
}

add_action( 'admin_post_blts_sponsor', 'blts_sp_send' );
add_action( 'admin_post_nopriv_blts_sponsor', 'blts_sp_send' );

function blts_sp_send() {
	// phpcs:disable WordPress.Security.NonceVerification -- public form; signed timestamp, honeypot and rate limit instead
	$ts   = (int) ( $_POST['ts'] ?? 0 );
	$fail = function ( $m ) {
		wp_safe_redirect( blts_sp_url( array( 'err' => $m ) ) );
		exit;
	};
	if ( '' !== (string) ( $_POST['website'] ?? '' ) || ! hash_equals( wp_hash( 'blts-sp|' . $ts ), (string) ( $_POST['sig'] ?? '' ) ) || time() - $ts < 3 || time() - $ts > DAY_IN_SECONDS ) {
		$fail( 'Please try again.' );
	}
	$ipk = 'blts_sp_ip_' . substr( hash( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() ), 0, 20 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$n   = (int) get_transient( $ipk );
	if ( $n >= 5 ) {
		$fail( 'Too many tries. Please wait an hour.' );
	}
	set_transient( $ipk, $n + 1, HOUR_IN_SECONDS );
	$amt   = sanitize_key( wp_unslash( $_POST['amt'] ?? '' ) );
	$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$list  = ! empty( $_POST['list'] );
	$show  = ! empty( $_POST['show_amt'] );
	// phpcs:enable
	if ( ! isset( BLTS_SP_AMOUNTS[ $amt ] ) || '' === $name || strlen( $name ) > 60 || ! is_email( $email ) ) {
		$fail( 'Please pick an amount and fill in a name and a good email.' );
	}
	$all   = blts_sp_all();
	$all[] = array( 'amt' => $amt, 'name' => $name, 'email' => $email, 'list' => $list, 'show_amt' => $show, 'uid' => get_current_user_id(), 'st' => 'pledged', 't' => time() );
	update_option( 'blts_sponsor_pledges', array_slice( $all, -500 ), false );
	wp_mail( get_option( 'admin_email' ), 'New sponsor pledge: ' . $name . ' (' . BLTS_SP_AMOUNTS[ $amt ] . ')',
		"A new sponsor pledge on BlueprintLiberty.com.\n\nName to show: " . $name . "\nAmount: " . BLTS_SP_AMOUNTS[ $amt ] . "\nList as sponsor: " . ( $list ? 'yes' : 'no' ) . "\nShow amount: " . ( $show ? 'yes' : 'no' )
		. "\nEmail: " . $email . "\n\nSend them a Stripe payment link, then mark it paid in Tools > Sponsors:\n" . admin_url( 'tools.php?page=blts-sponsors' ) . "\n" );
	wp_safe_redirect( blts_sp_url( array( 'sent' => 1 ) ) );
	exit;
}

/* ---------- Tools › Sponsors ---------- */

add_action( 'admin_menu', function () {
	add_management_page( 'Sponsors', 'Sponsors', 'manage_options', 'blts-sponsors', 'blts_sp_admin' );
} );

add_action( 'admin_post_blts_sponsor_mark', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'blts_sponsor_mark' );
	$i   = (int) ( $_POST['i'] ?? -1 );
	$do  = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$all = blts_sp_all();
	if ( isset( $all[ $i ] ) ) {
		if ( 'paid' === $do ) {
			$all[ $i ]['st'] = ! empty( $all[ $i ]['list'] ) ? 'listed' : 'paid';
		} elseif ( 'remove' === $do ) {
			unset( $all[ $i ] );
			$all = array_values( $all );
		}
		update_option( 'blts_sponsor_pledges', $all, false );
	}
	wp_safe_redirect( admin_url( 'tools.php?page=blts-sponsors' ) );
	exit;
} );

function blts_sp_admin() {
	echo '<div class="wrap"><h1>Sponsors</h1><p>Pledges from <a href="' . esc_url( home_url( '/sponsors/' ) ) . '" target="_blank">/sponsors/</a>. Send each a Stripe payment link, then click Paid. Paid sponsors who said yes are listed on the page. Emails are never shown in public.</p>'
		. '<table class="widefat striped"><thead><tr><th>When</th><th>Name to show</th><th>Amount</th><th>List?</th><th>Email</th><th>Status</th><th></th></tr></thead><tbody>';
	$all = blts_sp_all();
	if ( ! $all ) {
		echo '<tr><td colspan="7">No pledges yet.</td></tr>';
	}
	foreach ( array_reverse( $all, true ) as $i => $p ) {
		$btn = function ( $do, $label ) use ( $i ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( 'blts_sponsor_mark', '_wpnonce', true, false )
				. '<input type="hidden" name="action" value="blts_sponsor_mark"><input type="hidden" name="i" value="' . (int) $i . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><button class="button">' . esc_html( $label ) . '</button></form> ';
		};
		echo '<tr><td>' . esc_html( gmdate( 'M j, Y', (int) $p['t'] ) ) . '</td><td>' . esc_html( $p['name'] ) . '</td><td>' . esc_html( BLTS_SP_AMOUNTS[ $p['amt'] ] ?? '' ) . ( ! empty( $p['show_amt'] ) ? ' (show)' : '' ) . '</td><td>' . ( ! empty( $p['list'] ) ? 'yes' : 'no' ) . '</td><td>' . esc_html( $p['email'] ) . '</td><td>' . esc_html( $p['st'] ) . '</td><td>'
			. ( 'pledged' === $p['st'] ? $btn( 'paid', 'Paid' ) : '' ) . $btn( 'remove', 'Remove' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	echo '</tbody></table></div>';
}
