<?php
/**
 * 0.85.0 Bill pages (James, 2027-01-01: "We need a page for each piece of legislation. Member, step in where
 * API or a good way to find out what is happening. We still need to read them." Choice A: all Kansas bills now).
 * Data: Team-America data/states/ks/bills.json, written every morning from the official Kansas Legislature API.
 *   /bills/            index with search and status filter
 *   /bills/ks/hb2001/  one bill: facts, official text and fiscal note, "I read it", member updates checked by
 *                      another member, and call or write your legislators.
 * Machines gather the facts; members read, act, and add only what the feed misses.
 * Colorblind-safe: status shown with words and shapes. No inline scripts.
 *
 * @package BlueprintLibertyTeamSync
 */

defined( 'ABSPATH' ) || exit;

const BLTS_BL_RAW   = 'https://raw.githubusercontent.com/RuntimeRepublic/Team-America/main/data/states/ks/bills.json';
const BLTS_BL_NOTES = 'blts_bill_notes';
const BLTS_BL_READS = 'blts_bill_reads';
const BLTS_BL_RATES = 'blts_bill_ratings'; // 0.85.1

/** The Kansas feed, cached 6 hours (Run now clears blts_watch_*). Keeps the last good copy. */
function blts_bl_feed() {
	$c = get_transient( 'blts_watch_ksbills' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$r = wp_remote_get( BLTS_BL_RAW, array( 'timeout' => 20 ) );
	$d = 200 === (int) wp_remote_retrieve_response_code( $r ) ? json_decode( (string) wp_remote_retrieve_body( $r ), true ) : null;
	if ( is_array( $d ) && ! empty( $d['bills'] ) ) {
		$by = array();
		foreach ( $d['bills'] as $b ) {
			if ( is_array( $b ) && ! empty( $b['bill'] ) ) {
				$by[ $b['bill'] ] = $b;
			}
		}
		$d['by'] = $by;
		unset( $d['bills'] );
		set_transient( 'blts_watch_ksbills', $d, 6 * HOUR_IN_SECONDS );
		update_option( 'blts_ksbills_last', $d, false );
		return $d;
	}
	$last = get_option( 'blts_ksbills_last', null );
	if ( is_array( $last ) ) {
		set_transient( 'blts_watch_ksbills', $last, 10 * MINUTE_IN_SECONDS );
		return $last;
	}
	return array( 'by' => array() );
}

function blts_bl_url( $st = '', $no = '' ) {
	return home_url( '/bills/' . ( '' !== $st ? $st . '/' : '' ) . ( '' !== $no ? strtolower( $no ) . '/' : '' ) );
}

function blts_bl_badge( $status, $biennium = '' ) {
	$k = blts_bl_kind_now( $status, $biennium, (int) wp_date( 'Y' ) );
	$s = array( 'law' => '&#10004; Law', 'vetoed' => '&#10006; Vetoed', 'dead' => '&#9675; Died', 'moving' => '&#9654; In progress' );
	return '<span class="bl-b">' . $s[ $k ] . '</span>';
}

function blts_bl_notes( $key ) {
	$all = get_option( BLTS_BL_NOTES, array() );
	return is_array( $all[ $key ] ?? null ) ? $all[ $key ] : array();
}

function blts_bl_rates( $key ) {
	$all = get_option( BLTS_BL_RATES, array() );
	return is_array( $all[ $key ] ?? null ) ? $all[ $key ] : array();
}

function blts_bl_reads( $key ) {
	$all = get_option( BLTS_BL_READS, array() );
	return (int) ( $all[ $key ] ?? 0 );
}

function blts_bl_css() {
	return '<style>.bl-b{display:inline-block;border:2px solid #1B2A4A;border-radius:12px;padding:1px 9px;font-weight:700;font-size:13px;white-space:nowrap}.bl-t td{vertical-align:top;padding:6px 8px;border-bottom:1px solid #e3e7ef}.bl-f input[type=text],.bl-f select,.bl-f textarea{padding:6px;border:1px solid #9aa6bd;border-radius:4px;max-width:100%}.bl-h li{margin:2px 0}.bl-n{border-left:0;background:#f4f6fa;border-radius:6px;padding:8px 10px;margin:8px 0}.wk-ai textarea{width:100%;font-size:14px}.wk-m{font-size:14px;color:#445}</style>';
}

/* ---------- Index ---------- */

function blts_bl_index() {
	$d    = blts_bl_feed();
	$q    = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- search only
	$kind = sanitize_key( wp_unslash( $_GET['k'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$kind = in_array( $kind, array( 'law', 'vetoed', 'dead', 'moving' ), true ) ? $kind : '';
	$pg   = max( 1, (int) ( $_GET['pg'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$GLOBALS['blts_bl_biennium'] = (string) ( $d['biennium'] ?? '' ); // the filter counts ended sessions as dead
	$list = blts_bl_filter( array_values( $d['by'] ?? array() ), $q, $kind );
	$per  = 50;
	$h    = '<div class="fphd"><div class="fpk">Bill Watch &middot; BlueprintLiberty.com</div><h1>Kansas bills</h1><div class="fpsub"><span>'
		. esc_html( number_format( count( $d['by'] ?? array() ) ) . ' bills, ' . ( $d['biennium'] ?? '' ) . ' session. From the official Kansas Legislature, checked every morning.' ) . '</span></div></div>';
	$opt  = '';
	foreach ( array( '' => 'Any status', 'moving' => 'In progress', 'law' => 'Became law', 'vetoed' => 'Vetoed', 'dead' => 'Died' ) as $v => $l ) {
		$opt .= '<option value="' . esc_attr( $v ) . '"' . selected( $kind, $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	$h .= '<div class="fpc"><form class="bl-f" method="get" action="' . esc_url( blts_bl_url() ) . '"><label>Search <input type="text" name="q" value="' . esc_attr( $q ) . '" placeholder="HB2001, property tax, a sponsor"></label> <select name="k" aria-label="Status">' . $opt . '</select> <button class="fpbtn" type="submit">Find</button></form>'
		. '<p class="fpm">Machines gather the facts so members can spend their time reading bills, writing letters and making calls.</p></div>';
	$rows = '';
	foreach ( array_slice( $list, ( $pg - 1 ) * $per, $per ) as $b ) {
		$rows .= '<tr><td><a href="' . esc_url( blts_bl_url( 'ks', $b['bill'] ) ) . '"><b>' . esc_html( $b['bill'] ) . '</b></a></td><td>' . esc_html( (string) ( $b['title'] ?? '' ) ) . '</td><td>' . blts_bl_badge( $b['status'] ?? '', $d['biennium'] ?? '' ) . '<br><span class="fpm">' . esc_html( (string) ( $b['last_action_date'] ?? '' ) ) . '</span></td></tr>';
	}
	$h .= '<div class="fpc">' . ( '' !== $rows ? '<table class="bl-t"><tr><th>Bill</th><th>What it does</th><th>Status</th></tr>' . $rows . '</table>' : '<p>No bills match.</p>' );
	$n  = (int) ceil( count( $list ) / $per );
	if ( $n > 1 ) {
		$h .= '<p>' . esc_html( 'Page ' . $pg . ' of ' . $n . ' (' . count( $list ) . ' bills)' ) . ' ';
		if ( $pg > 1 ) {
			$h .= '<a class="fpbtn" href="' . esc_url( add_query_arg( array( 'q' => $q, 'k' => $kind, 'pg' => $pg - 1 ), blts_bl_url() ) ) . '">&larr; Newer</a> ';
		}
		if ( $pg < $n ) {
			$h .= '<a class="fpbtn" href="' . esc_url( add_query_arg( array( 'q' => $q, 'k' => $kind, 'pg' => $pg + 1 ), blts_bl_url() ) ) . '">Older &rarr;</a>';
		}
		$h .= '</p>';
	}
	return $h . '</div>';
}

/* ---------- One bill ---------- */

function blts_bl_page( $no ) {
	$d   = blts_bl_feed();
	$b   = $d['by'][ $no ] ?? null;
	$key = 'ks/' . $no;
	$uid = get_current_user_id();
	$msg = sanitize_key( wp_unslash( $_GET['bl'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- display only
	$say = array( 'read' => '&#10004; Marked as read. Thank you.', 'note' => '&#10004; Update added. Another member checks it next.', 'checked' => '&#10004; Checked. Both of you get credit.', 'bad' => 'That update was not added: ' . esc_html( (string) get_transient( 'blts_bl_bad_' . $uid ) ), 'own' => 'Another member has to check your work.', 'rated' => '&#10004; Rating saved. Another member runs it and checks it next.', 'ragree' => '&#10004; Checked. Both of you get credit.' );
	$h   = isset( $say[ $msg ] ) ? '<p role="status"><b>' . $say[ $msg ] . '</b></p>' : '';
	$h  .= '<div class="fphd"><div class="fpk"><a href="' . esc_url( blts_bl_url() ) . '">Kansas bills</a> &middot; ' . esc_html( (string) ( $d['biennium'] ?? '' ) ) . '</div><h1>' . esc_html( $no ) . '</h1><div class="fpsub"><span>' . esc_html( (string) ( $b['title'] ?? '' ) ) . '</span></div></div>';
	$kind = blts_bl_kind_now( $b['status'] ?? '', $d['biennium'] ?? '', (int) wp_date( 'Y' ) );
	$ended = 'dead' === $kind && 'moving' === blts_bl_kind( $b['status'] ?? '' ) ? ' &middot; Died when the ' . esc_html( (string) ( $d['biennium'] ?? '' ) ) . ' session ended' : '';
	$h  .= '<div class="fpc"><p>' . blts_bl_badge( $b['status'] ?? '', $d['biennium'] ?? '' ) . ' ' . esc_html( (string) ( $b['status'] ?? '' ) ) . $ended . ( ! empty( $b['last_action_date'] ) ? ' &middot; ' . esc_html( $b['last_action_date'] ) : '' ) . '</p>'
		. ( ! empty( $b['long_title'] ) ? '<p>' . esc_html( $b['long_title'] ) . '</p>' : '' )
		. ( ! empty( $b['sponsors'] ) ? '<p><b>Sponsors:</b> ' . esc_html( blts_bl_short_list( $b['sponsors'], 6 ) ) . '</p>' : '' ) . '</div>';

	// Read it.
	$reads = blts_bl_reads( $key );
	$mine  = $uid ? (array) get_user_meta( $uid, 'blts_read', true ) : array();
	$h    .= '<div class="fpc"><h2>Read it</h2><p>Machines gather the facts. Members still read the bill: open the official text before you write or call.</p><p>'
		. ( ! empty( $b['text_url'] ) ? '<a class="fpbtn" href="' . esc_url( $b['text_url'] ) . '" target="_blank" rel="noopener">Read the bill text &#8599;</a> ' : '' )
		. ( ! empty( $b['fiscal_note_url'] ) ? '<a class="fpbtn" href="' . esc_url( $b['fiscal_note_url'] ) . '" target="_blank" rel="noopener">Fiscal note &#8599;</a> ' : '' )
		. ( ! empty( $b['link'] ) ? '<a href="' . esc_url( $b['link'] ) . '" target="_blank" rel="noopener">Official bill page &#8599;</a>' : '' ) . '</p>';
	if ( $uid && empty( $mine[ $key ] ) ) {
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_bl_' . $key, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_bill_read"><input type="hidden" name="bill" value="' . esc_attr( $key ) . '"><button class="fpbtn" type="submit">I read it</button></form>';
	} elseif ( $uid ) {
		$h .= '<p>&#10004; You read this bill on ' . esc_html( (string) $mine[ $key ] ) . '.</p>';
	}
	$h .= '<p class="fpm">' . esc_html( $reads . ( 1 === $reads ? ' member has' : ' members have' ) . ' read this bill.' ) . '</p></div>';

	// History from the feed.
	if ( ! empty( $b['history'] ) ) {
		$li = '';
		foreach ( $b['history'] as $x ) {
			$li .= '<li>' . esc_html( trim( ( $x['date'] ?? '' ) . ' ' . ( $x['chamber'] ?? '' ) . ': ' . ( $x['action'] ?? '' ) ) ) . '</li>';
		}
		$h .= '<div class="fpc"><h2>What has happened</h2><ul class="bl-h">' . $li . '</ul><p class="fpm">Newest first, from the Kansas Legislature.</p></div>';
	}

	// 0.85.1 Rate it with your AI, then save the Six Bars; another member checks it.
	$anyway = ! empty( $_GET['rate'] ); // phpcs:ignore WordPress.Security.NonceVerification -- display only: the member chose to rate a dead bill
	$canr   = blts_bl_can_rate( $kind, $anyway );
	$h     .= '<div class="fpc"><h2>Rate it with your AI</h2>';
	if ( ! $canr ) {
		$h .= '<p>&#9675; <b>This bill is dead, so it is not rated.</b> Spend your time on live bills. If you know it is coming back (refiled or amended into another bill), you can rate it anyway.</p><p><a class="fpbtn" href="' . esc_url( add_query_arg( 'rate', '1', blts_bl_url( 'ks', $no ) ) ) . '#rate">Rate it anyway</a></p>';
	} else {
		$h .= ( 'dead' === $kind ? '<p id="rate"><b>You chose to rate a dead bill.</b> Say why in your summary.</p>' : '' ) . '<p>After you read it, copy this into Claude, ChatGPT or Grok. It rates the bill against the AGCL Control Documents on the Six Citizen Taxpayer Safety Bars.</p>'
			. ( function_exists( 'blts_wk_ai_box' ) ? blts_wk_ai_box( blts_bl_agcl_prompt( $b ) ) : '<textarea readonly rows="4" style="width:100%">' . esc_textarea( blts_bl_agcl_prompt( $b ) ) . '</textarea>' )
			. '<p class="fpm">Check the AI: every point should quote the bill. If a quote is not in the bill, do not save that point. If the AI cannot open the link, download the PDF and attach it.</p>';
	}
	$rates = blts_bl_rates( $key );
	$sym   = array( 1 => '&#9650; Better', 0 => '&#8212; No change', -1 => '&#9660; Worse' );
	foreach ( array_reverse( $rates, true ) as $i => $r ) {
		$rows = '';
		foreach ( blts_bl_bars() as $j => $name ) {
			$rows .= '<tr><td>' . esc_html( $name ) . '</td><td>' . $sym[ (int) ( $r['bars'][ $j ] ?? 0 ) ] . '</td></tr>';
		}
		$chk = ! empty( $r['checker'] ) ? ' &middot; Checked by ' . esc_html( blts_label_callsign( (int) $r['checker'] ) ) : ' &middot; <b>Not checked yet</b>';
		$h  .= '<div class="bl-n"><p><b>' . esc_html( (string) $r['summary'] ) . '</b></p><table class="bl-t">' . $rows . '</table><p class="fpm">Rated by ' . esc_html( blts_label_callsign( (int) $r['uid'] ) ) . ' with ' . esc_html( (string) $r['ai'] ) . ' on ' . esc_html( wp_date( 'Y-m-d', (int) $r['t'] ) ) . $chk . '</p>';
		if ( $uid && empty( $r['checker'] ) && (int) $r['uid'] !== $uid ) {
			$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_bl_' . $key, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_bill_rate_check"><input type="hidden" name="bill" value="' . esc_attr( $key ) . '"><input type="hidden" name="i" value="' . (int) $i . '"><button class="fpbtn" type="submit">I ran it too and agree</button></form>';
		}
		$h .= '</div>';
	}
	if ( $uid && $canr ) {
		$sel = '';
		foreach ( blts_bl_bars() as $j => $name ) {
			$sel .= '<p><label>' . esc_html( $name ) . ' <select name="bar[' . (int) $j . ']" required><option value="">Pick</option><option value="1">Better</option><option value="0">No change</option><option value="-1">Worse</option></select></label></p>';
		}
		$h .= '<details><summary><b>Save your AI&#8217;s rating</b></summary><form class="bl-f" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_bl_' . $key, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_bill_rate"><input type="hidden" name="bill" value="' . esc_attr( $key ) . '">' . ( 'dead' === $kind ? '<input type="hidden" name="anyway" value="1">' : '' )
			. $sel . '<p><label>Which AI <select name="ai"><option>Claude</option><option>ChatGPT</option><option>Grok</option><option>Other</option></select></label></p>'
			. '<p><label>One-line summary (10 to 200 characters)<br><input type="text" name="summary" size="60" maxlength="200" required></label></p><p><button class="fpbtn" type="submit">Save rating</button></p></form></details>';
	}
	$h .= '</div>';

	// Member updates: only what the feed misses, checked by another member.
	$notes = blts_bl_notes( $key );
	$h    .= '<div class="fpc"><h2>Member updates</h2><p class="fpm">Add only what the official record above does not show yet (a hearing change, a committee note), with an official .gov link. Another member checks it.</p>';
	foreach ( $notes as $i => $n ) {
		$by  = blts_label_callsign( (int) $n['uid'] );
		$chk = ! empty( $n['checker'] ) ? ' &middot; Checked by ' . esc_html( blts_label_callsign( (int) $n['checker'] ) ) : ' &middot; <b>Not checked yet</b>';
		$h  .= '<div class="bl-n"><p>' . esc_html( (string) $n['text'] ) . '</p>' . ( ! empty( $n['url'] ) ? '<p><a href="' . esc_url( $n['url'] ) . '" target="_blank" rel="noopener">Source &#8599;</a></p>' : '' )
			. '<p class="fpm">Added by ' . esc_html( $by ) . ' on ' . esc_html( wp_date( 'Y-m-d', (int) $n['t'] ) ) . $chk . '</p>';
		if ( $uid && empty( $n['checker'] ) && (int) $n['uid'] !== $uid ) {
			$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_bl_' . $key, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_bill_check"><input type="hidden" name="bill" value="' . esc_attr( $key ) . '"><input type="hidden" name="i" value="' . (int) $i . '"><button class="fpbtn" type="submit">I checked the source: it is right</button></form>';
		}
		$h .= '</div>';
	}
	if ( $uid ) {
		$h .= '<form class="bl-f" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_bl_' . $key, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_bill_note"><input type="hidden" name="bill" value="' . esc_attr( $key ) . '">'
			. '<p><label>What the record misses<br><textarea name="text" rows="3" cols="60" maxlength="1000" required></textarea></label></p><p><label>Official .gov link<br><input type="text" name="url" size="60" placeholder="https://www.kslegislature.gov/..."></label></p><p><button class="fpbtn" type="submit">Add update</button></p></form>';
	} else {
		$h .= '<p><a class="fpbtn" href="' . esc_url( wp_login_url( blts_bl_url( 'ks', $no ) ) ) . '">Sign in to add an update</a></p>';
	}
	$h .= '</div>';

	// Act.
	$h .= '<div class="fpc"><h2>Act on it</h2><p>Tell your Kansas senator and representative what you think of ' . esc_html( $no ) . '. A short letter or call from a constituent counts.</p><p><a class="fpbtn" href="https://www.kslegislature.gov/li/" target="_blank" rel="noopener">Find your legislators &#8599;</a></p><p class="fpm">Rate it against the AGCL first, in the box above.</p></div>';
	return $h;
}

/* ---------- Actions ---------- */

function blts_bl_post_key() {
	$key = sanitize_text_field( wp_unslash( $_POST['bill'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by the caller
	$no  = blts_bl_norm_no( substr( $key, 3 ) );
	if ( 0 !== strpos( $key, 'ks/' ) || '' === $no || ! get_current_user_id() || ! check_admin_referer( 'blts_bl_ks/' . $no ) ) {
		wp_die( 'Not allowed.' );
	}
	return array( 'ks/' . $no, $no );
}

add_action( 'admin_post_blts_bill_read', function () {
	list( $key, $no ) = blts_bl_post_key();
	$uid  = get_current_user_id();
	$mine = (array) get_user_meta( $uid, 'blts_read', true );
	if ( empty( $mine[ $key ] ) ) {
		$mine[ $key ] = wp_date( 'Y-m-d' );
		update_user_meta( $uid, 'blts_read', $mine );
		$all         = get_option( BLTS_BL_READS, array() );
		$all         = is_array( $all ) ? $all : array();
		$all[ $key ] = (int) ( $all[ $key ] ?? 0 ) + 1;
		update_option( BLTS_BL_READS, $all, false );
	}
	wp_safe_redirect( add_query_arg( 'bl', 'read', blts_bl_url( 'ks', $no ) ) );
	exit;
} );

add_action( 'admin_post_blts_bill_note', function () {
	list( $key, $no ) = blts_bl_post_key();
	$uid  = get_current_user_id();
	$text = sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above
	$url  = esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$bad  = blts_bl_note_problem( $text, $url );
	if ( '' !== $bad ) {
		set_transient( 'blts_bl_bad_' . $uid, $bad, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'bl', 'bad', blts_bl_url( 'ks', $no ) ) );
		exit;
	}
	$all           = get_option( BLTS_BL_NOTES, array() );
	$all           = is_array( $all ) ? $all : array();
	$all[ $key ][] = array( 'uid' => $uid, 'text' => $text, 'url' => $url, 't' => time(), 'checker' => 0 );
	update_option( BLTS_BL_NOTES, $all, false );
	wp_safe_redirect( add_query_arg( 'bl', 'note', blts_bl_url( 'ks', $no ) ) );
	exit;
} );

add_action( 'admin_post_blts_bill_check', function () {
	list( $key, $no ) = blts_bl_post_key();
	$uid = get_current_user_id();
	$i   = (int) ( $_POST['i'] ?? -1 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above
	$all = get_option( BLTS_BL_NOTES, array() );
	$n   = $all[ $key ][ $i ] ?? null;
	if ( ! is_array( $n ) || ! empty( $n['checker'] ) ) {
		wp_safe_redirect( blts_bl_url( 'ks', $no ) );
		exit;
	}
	if ( (int) $n['uid'] === $uid ) {
		wp_safe_redirect( add_query_arg( 'bl', 'own', blts_bl_url( 'ks', $no ) ) );
		exit;
	}
	$all[ $key ][ $i ]['checker'] = $uid;
	$all[ $key ][ $i ]['checked'] = time();
	update_option( BLTS_BL_NOTES, $all, false );
	wp_safe_redirect( add_query_arg( 'bl', 'checked', blts_bl_url( 'ks', $no ) ) );
	exit;
} );

add_action( 'admin_post_blts_bill_rate', function () {
	list( $key, $no ) = blts_bl_post_key();
	$uid  = get_current_user_id();
	$bars = array();
	foreach ( range( 0, 5 ) as $j ) {
		$bars[] = isset( $_POST['bar'][ $j ] ) ? sanitize_text_field( wp_unslash( $_POST['bar'][ $j ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above
	}
	$sum = sanitize_text_field( wp_unslash( $_POST['summary'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$ai  = sanitize_text_field( wp_unslash( $_POST['ai'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$ai  = in_array( $ai, array( 'Claude', 'ChatGPT', 'Grok', 'Other' ), true ) ? $ai : 'Other';
	$d    = blts_bl_feed();
	$kind = blts_bl_kind_now( $d['by'][ $no ]['status'] ?? '', $d['biennium'] ?? '', (int) wp_date( 'Y' ) );
	$bad  = blts_bl_can_rate( $kind, ! empty( $_POST['anyway'] ) ) ? blts_bl_rating_problem( $bars, $sum ) : 'This bill is dead. Use Rate it anyway first.'; // phpcs:ignore WordPress.Security.NonceVerification -- checked above
	if ( '' !== $bad ) {
		set_transient( 'blts_bl_bad_' . $uid, $bad, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'bl', 'bad', blts_bl_url( 'ks', $no ) ) );
		exit;
	}
	$all           = get_option( BLTS_BL_RATES, array() );
	$all           = is_array( $all ) ? $all : array();
	$all[ $key ][] = array( 'uid' => $uid, 'bars' => array_map( 'intval', $bars ), 'summary' => $sum, 'ai' => $ai, 't' => time(), 'checker' => 0 );
	update_option( BLTS_BL_RATES, $all, false );
	wp_safe_redirect( add_query_arg( 'bl', 'rated', blts_bl_url( 'ks', $no ) ) );
	exit;
} );

add_action( 'admin_post_blts_bill_rate_check', function () {
	list( $key, $no ) = blts_bl_post_key();
	$uid = get_current_user_id();
	$i   = (int) ( $_POST['i'] ?? -1 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above
	$all = get_option( BLTS_BL_RATES, array() );
	$r   = $all[ $key ][ $i ] ?? null;
	if ( ! is_array( $r ) || ! empty( $r['checker'] ) || (int) $r['uid'] === $uid ) {
		wp_safe_redirect( add_query_arg( 'bl', is_array( $r ) && (int) $r['uid'] === $uid ? 'own' : '', blts_bl_url( 'ks', $no ) ) );
		exit;
	}
	$all[ $key ][ $i ]['checker'] = $uid;
	$all[ $key ][ $i ]['checked'] = time();
	update_option( BLTS_BL_RATES, $all, false );
	wp_safe_redirect( add_query_arg( 'bl', 'ragree', blts_bl_url( 'ks', $no ) ) );
	exit;
} );

/* ---------- Routing ---------- */

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^bills(?:/(ks)(?:/([a-z0-9]+))?)?$~', $path, $m ) ) {
		return;
	}
	$no = blts_bl_norm_no( $m[2] ?? '' );
	if ( '' !== ( $m[2] ?? '' ) && ( '' === $no || empty( blts_bl_feed()['by'][ $no ] ) ) ) {
		return; // unknown bill: the normal 404
	}
	blts_virtual_page( ( '' !== $no ? $no . ' (Kansas)' : 'Kansas bills' ) . ' – BluePrintLiberty.com' );
	get_header();
	echo ( function_exists( 'blts_fp_css' ) ? blts_fp_css() : '' ) . blts_bl_css() . '<div class="fp"><div class="fpw">' . ( '' !== $no ? blts_bl_page( $no ) : blts_bl_index() ) . '<div class="fpfoot">BlueprintLiberty.com &middot; RuntimeRepublic.com</div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );
