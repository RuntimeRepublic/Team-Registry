<?php
/**
 * 0.81.0 Campaigns proof of concept (James, 2027-01-01; claude/Buy-a-Campaign-Brainstorm.md,
 * claude/Campaign-POC-Launch-Steps.md). /campaigns/: the five campaign cards and a member vote for the one to mail
 * first. /campaigns/<id>/: each campaign's "more information" page: the card, what it asks, where its QR goes,
 * status, how a campaign works, the cost estimate and the steps to launch. "Campaigns: vote" shows under Act.
 * Voting: signed-in members only, one vote each, changeable, no close date; the public sees totals only.
 * OFF until Tools › Campaigns is ticked. No money is taken here.
 *
 * @package BlueprintLibertyTeamSync
 */

defined( 'ABSPATH' ) || exit;

const BLTS_CP_OPT = 'blts_campaigns_on';

function blts_cp_on() {
	return (bool) get_option( BLTS_CP_OPT, false );
}

function blts_cp_url( $id = '' ) {
	return home_url( '/campaigns/' . ( '' !== $id ? $id . '/' : '' ) );
}

function blts_cp_totals() {
	$t = get_transient( 'blts_watch_cp_votes' );
	if ( is_array( $t ) ) {
		return $t;
	}
	$votes = array();
	foreach ( get_users( array( 'meta_key' => 'blts_cp_vote', 'fields' => 'ID', 'number' => 50000 ) ) as $uid ) {
		$votes[] = (string) get_user_meta( $uid, 'blts_cp_vote', true );
	}
	$t = blts_cp_tally( $votes );
	set_transient( 'blts_watch_cp_votes', $t, 15 * MINUTE_IN_SECONDS );
	return $t;
}

add_action( 'admin_post_blts_cp_vote', function () {
	$uid = get_current_user_id();
	$id  = sanitize_key( wp_unslash( $_POST['cp'] ?? '' ) );
	if ( ! $uid || ! check_admin_referer( 'blts_cp_vote' ) || ! isset( blts_cp_defs()[ $id ] ) ) {
		wp_die( 'Please sign in to vote.' );
	}
	$back = wp_get_referer() ? wp_get_referer() : blts_cp_url();
	if ( (string) get_user_meta( $uid, 'blts_cp_vote', true ) === $id ) {
		delete_user_meta( $uid, 'blts_cp_vote' ); // tapping your vote again takes it back
	} else {
		update_user_meta( $uid, 'blts_cp_vote', $id );
	}
	delete_transient( 'blts_watch_cp_votes' );
	wp_safe_redirect( $back );
	exit;
} );

/* ---------- Drawing ---------- */

function blts_cp_css() {
	return '<style>.cpg{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px}'
		. '.cpc{border:1px solid #dcdfe5;border-radius:8px;overflow:hidden;display:flex;flex-direction:column;background:#fff}.cpc.mine{outline:3px solid #D4A017}'
		. '.cppc{aspect-ratio:9/6.25;background:#1B2A4A;color:#fff;padding:5.5% 6%;display:flex;flex-direction:column;gap:6px;border-bottom:6px solid #D4A017}'
		. '.cppc .bd{align-self:flex-start;background:#D4A017;color:#1B2A4A;font-weight:800;font-size:11px;letter-spacing:.16em;padding:3px 8px;border-radius:3px}'
		. '.cppc h3{margin:2px 0 0;color:#fff;font:700 clamp(20px,2.6vw,26px)/1.08 Georgia,serif}.cppc .sm{font-size:12.5px;line-height:1.35;color:#eef2f8}.cppc .gd{color:#F3D98B;font-weight:700;font-size:14px}'
		. '.cpbar{display:grid;grid-template-columns:96px 1fr;gap:6px;align-items:center;font-size:10.5px}.cptr{display:grid;gap:2px}.cptr i{display:block;height:5px;border-radius:3px;background:rgba(255,255,255,.14);position:relative}'
		. '.cptr i b{position:absolute;left:0;top:0;bottom:0;border-radius:3px}.cptr .nw b{border:1.5px solid #DCE7F5}.cptr .ip b{background:#D4A017}'
		. '.cpb{padding:12px 14px;display:flex;flex-direction:column;gap:6px;flex-grow:1}.cpb .t{font-weight:700;color:#1B2A4A}.cpb .m{font-size:13px;color:#444}'
		. '.cpst{display:inline-block;font-size:13px;font-weight:700;padding:3px 8px;border-radius:12px;align-self:flex-start}.cpst.ok{background:#e6eefb;color:#1B2A4A}.cpst.wait{background:#faf0d6;color:#6b4e00}'
		. '.cpv{margin-top:auto;display:flex;align-items:center;gap:10px;flex-wrap:wrap}.cpv form{margin:0}.cpv button,.cpv a.cpl{background:#DCE7F5;color:#1B2A4A;border:1px solid #1B2A4A;border-radius:5px;padding:8px 14px;font:700 14px Arial;cursor:pointer;min-height:44px;text-decoration:none;display:inline-flex;align-items:center}'
		. '.cpv button:hover,.cpv a.cpl:hover{background:#C3D5EE}.cpc.mine .cpv button{background:#1B2A4A;color:#fff}.cpn{font-size:13px;color:#444}'
		. '.cphow{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}.cphow div{border:1px solid #dcdfe5;border-radius:6px;padding:10px;font-size:14px}.cphow b{display:block;color:#1B2A4A}'
		. '.cpcost{width:100%;border-collapse:collapse;font-size:15px}.cpcost td{border-bottom:1px solid #dcdfe5;padding:8px 6px}.cpcost td:last-child{text-align:right;white-space:nowrap}.cpcost tr.tot td{font-weight:700;border-top:2px solid #1B2A4A}'
		. '.cpbk{aspect-ratio:9/6.25;background:#fff;color:#111;border:1px solid #dcdfe5;border-top:6px solid #D4A017;display:flex;flex-direction:column;font-size:12px;line-height:1.35}.cpbk1{flex-grow:1;display:flex;gap:4%;padding:5% 5.5% 2%}.cpbkl{width:56%;display:flex;flex-direction:column;gap:6px}.cpbkh{font:700 clamp(15px,2vw,20px)/1.1 Georgia,serif;color:#1B2A4A}.cpbkq{display:flex;gap:10px;align-items:center}.cpqr{width:42%;max-width:130px;height:auto;background:#fff;flex:none}.cpbkq b{color:#1B2A4A;white-space:nowrap}.cpbks{color:#333}.cpbkr{flex-grow:1;display:flex;flex-direction:column;justify-content:space-between;align-items:flex-end}.cpind{border:1.5px solid #111;padding:4px 6px;font-size:9px;font-weight:700;text-align:center;line-height:1.3}.cpto{align-self:stretch;padding:0 0 18% 14%;font-weight:700;font-size:12.5px}.cpbkf{border-top:1px solid #dcdfe5;padding:2.5% 5.5%;display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:10.5px;color:#333}.cpbkf b{color:#1B2A4A}@media (max-width:480px){.cpbkq b{font-size:10.5px}.cpind{font-size:7.5px;padding:3px 4px}.cpbkq{gap:6px}}.cpctl{margin-top:auto;border:1px solid rgba(212,160,23,.6);border-radius:6px;padding:6px 8px;display:flex;flex-direction:column;gap:4px}.cpcth{font-size:11.5px;font-weight:700;color:#F3D98B}.cptiles{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px}.cpt{display:flex;justify-content:space-between;align-items:center;font-size:10px;padding:1px 4px;border-radius:3px;border:1px solid #DCE7F5;color:#fff}.cpt b{font-weight:700}.cpt.strong{background:#D4A017;border-color:#D4A017;color:#1B2A4A}.cpt.partial{background:linear-gradient(90deg,rgba(212,160,23,.55) 50%,transparent 50%)}.cpctk{font-size:9.5px;color:#DCE7F5}.cpfb{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px}.cpfb figure{margin:0}.cpfb figcaption{font-size:13px;color:#555;margin:0 0 6px}@media (max-width:720px){.cpfb{grid-template-columns:1fr}}.cpone{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;align-items:start}@media (max-width:720px){.cpone{grid-template-columns:1fr}}</style>';
}

function blts_cp_card( $id, $c ) {
	$h = '<div class="cppc"><span class="bd">' . esc_html( $c['badge'] ) . '</span><h3>' . esc_html( $c['head'] ) . '</h3>';
	if ( '' !== $c['gold'] ) {
		$h .= '<span class="gd">' . esc_html( $c['gold'] ) . '</span>';
	}
	if ( ! empty( $c['bars'] ) ) {
		foreach ( $c['bars'] as $b ) {
			$h .= '<div class="cpbar"><span>' . esc_html( $b[0] ) . '</span><span class="cptr"><i class="nw"><b style="width:' . (float) $b[1] . '%"></b></i><i class="ip"><b style="width:' . (float) $b[2] . '%"></b></i></span></div>';
		}
		$h .= '<span class="sm">Outline = now &middot; gold = if passed</span>';
	}
	if ( ! empty( $c['controls'] ) ) { // 0.81.2: how the bill rates against the 14 AGCL controls
		$n     = blts_cp_control_counts( $c['controls'] );
		$mark  = array( 'strong' => '&#10004;', 'partial' => '&frac12;', 'silent' => '&#9675;' );
		$tiles = '';
		foreach ( $c['controls'] as $code => $r ) {
			$tiles .= '<span class="cpt ' . esc_attr( $r ) . '" title="' . esc_attr( 'AGCL ' . $code . ': ' . $r ) . '"><b>' . esc_html( '000' === $code ? '0' : substr( $code, 2 ) ) . '</b>' . $mark[ $r ] . '</span>';
		}
		$h .= '<div class="cpctl"><span class="cpcth">The 14 AGCL controls: ' . (int) $n['strong'] . ' met &middot; ' . (int) $n['partial'] . ' partly &middot; ' . (int) $n['silent'] . ' not addressed</span><div class="cptiles">' . $tiles . '</div>'
			. '<span class="cpctk">&#10004; met &middot; &frac12; partly &middot; &#9675; not addressed (first read, to be checked)</span></div>';
	}
	foreach ( $c['lines'] as $l ) {
		$h .= '<span class="sm">' . esc_html( $l ) . '</span>';
	}
	return $h . '</div>';
}

/** 0.81.1: the back of a campaign's postcard: QR, printed link, EDDM postage block, "Local Postal Customer", sender lines. */
function blts_cp_back( $id, $c ) {
	$q    = function_exists( 'blts_cp_qr_data' ) ? ( blts_cp_qr_data()[ $id ] ?? null ) : null;
	$show = $q ? preg_replace( '~^https?://~', '', rtrim( $q[0], '/' ) ) : '';
	$qr   = $q ? '<svg role="img" aria-label="QR code to ' . esc_attr( $show ) . '" viewBox="-4 -4 ' . ( (int) $q[1] + 8 ) . ' ' . ( (int) $q[1] + 8 ) . '" class="cpqr"><path stroke="#1B2A4A" d="' . esc_attr( $q[2] ) . '"/></svg>' : '';
	return '<div class="cpbk"><div class="cpbk1"><div class="cpbkl"><b class="cpbkh">' . esc_html( $c['back'] ?? 'Scan to learn more' ) . '</b><div class="cpbkq">' . $qr . '<span>Scan, or type:<br><b>' . esc_html( strtok( $show, '/' ) ) . '</b><br><b>/' . esc_html( (string) substr( $show, strlen( (string) strtok( $show, '/' ) ) + 1 ) ) . '</b></span></div>'
		. '<span class="cpbks">Counts only. Names are never shown.</span></div><div class="cpbkr"><span class="cpind">PRSRT STD<br>ECRWSS<br>U.S. POSTAGE PAID<br>EDDM RETAIL</span><span class="cpto">Local Postal Customer</span></div></div>'
		. '<div class="cpbkf"><span>Paid for by [buyer&rsquo;s name] &middot; Printed by Lean Office Pro LLC</span><b>BlueprintLiberty.com &middot; RuntimeRepublic.com</b></div></div>';
}

function blts_cp_vote_box( $id, $mine, $n, $more ) {
	$uid = get_current_user_id();
	$h   = '<div class="cpv">';
	if ( $uid ) {
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_cp_vote', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_cp_vote"><input type="hidden" name="cp" value="' . esc_attr( $id ) . '"><button type="submit">' . ( $mine ? '&#10004; Your vote' : 'Vote for this one' ) . '</button></form>';
	} else {
		$h .= '<a class="cpl" href="' . esc_url( wp_login_url( blts_cp_url( $id ) ) ) . '">Sign in to vote</a>';
	}
	if ( $more ) {
		$h .= '<a class="cpl" href="' . esc_url( blts_cp_url( $id ) ) . '">More information</a>';
	}
	return $h . '<span class="cpn">' . (int) $n . ( 1 === (int) $n ? ' vote' : ' votes' ) . '</span></div>';
}

function blts_cp_how() {
	return '<div class="cphow"><div><b>1. Pick routes</b>Whole USPS carrier routes, homes only. No names or addresses.</div><div><b>2. Check the card</b>One issue, true facts, &ldquo;Paid for by&rdquo; the buyer.</div>'
		. '<div><b>3. Print</b>A Wichita print shop prints 500 cards.</div><div><b>4. Mail</b>Bundled by route and taken to the Post Office (Every Door Direct Mail). Outside Wichita, shipped there by Priority Mail.</div>'
		. '<div><b>5. Count</b>The QR on the back opens the registry or page. Lawmakers see counts only.</div></div>';
}

function blts_cp_index() {
	$t    = blts_cp_totals();
	$mine = (string) get_user_meta( get_current_user_id(), 'blts_cp_vote', true );
	$h    = '<div class="fphd"><div class="fpk">Proof of Concept &middot; BlueprintLiberty.com</div><h1>Buy a Campaign: pick the first one</h1><div class="fpsub"><span>One campaign = an online registry of supporters plus 500 postcards to every home on the mail routes chosen. Vote for the card you&rsquo;d most like to see mailed first.</span></div></div>';
	$h   .= '<div class="fpc">' . blts_fp_head( 'How a campaign works' ) . blts_cp_how() . '</div>';
	$h   .= '<div class="fpc">' . blts_fp_head( 'The back of every card' ) . '<div class="cpfb"><figure><figcaption>Every campaign uses this back. Only the heading and the QR code change. This one shows campaign 4&rsquo;s QR code.</figcaption>' . blts_cp_back( 'six-bars-hr25', blts_cp_defs()['six-bars-hr25'] ) . '</figure>'
		. '<div><p>No names, addresses or labels: the Post Office delivers one card to every home on the chosen routes (Every Door Direct Mail). The postage block prints in the top right, and &ldquo;Local Postal Customer&rdquo; goes where an address would.</p><p>Every card says who paid for it and who printed it.</p></div></div></div>';
	$h   .= '<div class="fpc">' . blts_fp_head( 'The five campaigns' ) . '<p class="fpm">Members vote once and can change their vote any time. Totals only; no one sees who voted.</p><div class="cpg">';
	foreach ( blts_cp_defs() as $id => $c ) {
		$h .= '<div class="cpc' . ( $mine === $id ? ' mine' : '' ) . '">' . blts_cp_card( $id, $c ) . '<div class="cpb"><span class="t">' . (int) $c['n'] . '. ' . esc_html( $c['title'] ) . '</span><span class="m">QR goes to: ' . esc_html( $c['qr_words'] ) . '</span>'
			. '<span class="cpst ' . esc_attr( $c['status'] ) . '">' . ( 'ok' === $c['status'] ? '&#10004; Ready' : '&#9684; ' . esc_html( $c['needs'] ) ) . '</span>' . blts_cp_vote_box( $id, $mine === $id, $t[ $id ], true ) . '</div></div>';
	}
	return $h . '</div></div>';
}

function blts_cp_one( $id ) {
	$c    = blts_cp_defs()[ $id ];
	$t    = blts_cp_totals();
	$mine = (string) get_user_meta( get_current_user_id(), 'blts_cp_vote', true );
	list( $lines, $known ) = blts_cp_costs( 500 );
	$rows = '';
	foreach ( $lines as $l ) {
		$rows .= '<tr><td>' . esc_html( $l[0] ) . '</td><td>' . ( null === $l[1] ? 'quote pending' : '$' . number_format( $l[1], 2 ) ) . '</td></tr>';
	}
	$rows .= '<tr><td>Card processing (Stripe, 2.9% + 30&cent; of the price)</td><td>added to the price</td></tr><tr class="tot"><td>Known so far (postage)</td><td>$' . number_format( $known, 2 ) . '</td></tr>';
	$h  = '<div class="fphd"><div class="fpk">Campaign ' . (int) $c['n'] . ' of 5 &middot; Proof of Concept</div><h1>' . esc_html( $c['title'] ) . '</h1><div class="fpsub"><span><a style="color:#D4A017" href="' . esc_url( blts_cp_url() ) . '">&lsaquo; All five campaigns</a></span></div></div>';
	$h .= '<div class="fpc"><h2>What it asks</h2><p>' . esc_html( $c['head'] ) . '. The back of the card carries a QR code to <a href="' . esc_url( home_url( $c['qr'] ) ) . '">' . esc_html( $c['qr_words'] ) . '</a>, with the link printed beside it, &ldquo;Paid for by&rdquo; the buyer, and &ldquo;Printed by Lean Office Pro LLC.&rdquo;</p>'
		. '<p><span class="cpst ' . esc_attr( $c['status'] ) . '">' . ( 'ok' === $c['status'] ? '&#10004; Ready to mail once the product audit passes' : '&#9684; ' . esc_html( $c['needs'] ) ) . '</span></p><div class="' . ( $mine === $id ? 'cpc mine' : 'cpc' ) . '" style="border:0;outline:0">' . blts_cp_vote_box( $id, $mine === $id, $t[ $id ], false ) . '</div></div>';
	$h .= '<div class="fpc">' . blts_fp_head( 'The card, front and back' ) . '<div class="cpfb"><figure><figcaption>Front</figcaption><div class="cpc">' . blts_cp_card( $id, $c ) . '</div></figure><figure><figcaption>Back: scan the QR code to try it</figcaption>' . blts_cp_back( $id, $c ) . '</figure></div><p class="fpm">Actual size 9 by 6.25 inches. Shown here as a campaign would arrive in the mailbox.</p></div>';
	$h .= '<div class="fpc">' . blts_fp_head( 'How this campaign works' ) . blts_cp_how() . '</div>';
	$h .= '<div class="fpc">' . blts_fp_head( 'What 500 cards cost (estimate)' ) . '<table class="cpcost">' . $rows . '</table><p class="fpm">USPS prices checked January 1, 2027, and rechecked each January and July. Every payment is one-time; nothing is charged automatically. The full price is set after the printer&rsquo;s quote.</p></div>';
	$steps = array( 'Members vote; the favorite goes first.', 'Product audit signed off (refund policy, test purchases, one-time Stripe price).', 'Legal check of the card and its &ldquo;Paid for by&rdquo; line.' );
	if ( 'ok' !== $c['status'] ) {
		$steps[] = esc_html( $c['needs'] );
	}
	$steps = array_merge( $steps, array( 'Printer quote, then the price is set.', 'Routes picked (homes only); the buyer approves the final card.', 'Print, bundle by route, drop at the Post Office.', 'Registry counts watched for 30 days; results posted (counts only).' ) );
	$h .= '<div class="fpc">' . blts_fp_head( 'Steps to launch' ) . '<ol>';
	foreach ( $steps as $s ) {
		$h .= '<li>' . $s . '</li>'; // escaped above or fixed text
	}
	$h .= '</ol><p class="fpm">The winner also gets a map of its chosen mail routes (routes and home counts, never addresses) and a total-cost card.</p></div>';
	return $h;
}

add_action( 'template_redirect', function () {
	if ( ! blts_cp_on() && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^campaigns(?:/([a-z0-9-]+))?$~', $path, $m ) ) {
		return;
	}
	$id = $m[1] ?? '';
	if ( '' !== $id && ! isset( blts_cp_defs()[ $id ] ) ) {
		return;
	}
	blts_virtual_page( ( '' !== $id ? blts_cp_defs()[ $id ]['title'] . ' – ' : '' ) . 'Campaigns – BluePrintLiberty.com' );
	get_header();
	echo blts_fp_css() . blts_cp_css() . '<div class="fp"><div class="fpw">' . ( '' !== $id ? blts_cp_one( $id ) : blts_cp_index() ) . '<div class="fpfoot">Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );

add_action( 'admin_menu', function () {
	add_management_page( 'Campaigns', 'Campaigns', 'manage_options', 'blts-campaigns', function () {
		if ( isset( $_POST['blts_cp_save'] ) && check_admin_referer( 'blts_cp_admin' ) ) {
			update_option( BLTS_CP_OPT, ! empty( $_POST['on'] ), false );
			delete_transient( 'blts_watch_wa_act' ); // the Act panel shows or hides the link
			echo '<div class="notice notice-success"><p>Saved. Purge SG Cache so visitors see the change.</p></div>';
		}
		$t = blts_cp_totals();
		echo '<div class="wrap"><h1>Campaigns (proof of concept)</h1><form method="post">' . wp_nonce_field( 'blts_cp_admin', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
			. '<p><label><input type="checkbox" name="on" value="1"' . checked( blts_cp_on(), true, false ) . '> Show /campaigns/ and &ldquo;Campaigns: vote&rdquo; under Act</label></p><p><button class="button button-primary" name="blts_cp_save" value="1">Save</button></p></form>'
			. '<h2>Votes</h2><table class="widefat striped" style="max-width:640px"><tr><th>Campaign</th><th>Votes</th></tr>';
		foreach ( blts_cp_defs() as $id => $c ) {
			echo '<tr><td><a href="' . esc_url( blts_cp_url( $id ) ) . '" target="_blank">' . esc_html( $c['n'] . '. ' . $c['title'] ) . '</a></td><td>' . (int) $t[ $id ] . '</td></tr>';
		}
		echo '</table><p class="description">Admins can open the pages while they are off, to check them.</p></div>';
	} );
} );

/** 0.81.1: short link for the AGCL card's QR code: /agcl/ goes to the AGCL pages (only when no page owns /agcl/). */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( 'agcl' === $path ) {
		wp_safe_redirect( home_url( '/category/structural-governance-framework/frameworks/the-gold-contract-for-american-liberty/' ), 301 );
		exit;
	}
}, 5 );
