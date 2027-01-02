<?php
/**
 * Office watch and office research (0.74.0, James 2026-12-31). Decisions: claude/Robot-Member-Claude-Brainstorm.md,
 * claude/Office-Research-Service-Brainstorm.md, claude/GitHub-Free-Rule.md.
 *
 * Watch log tab: how many watchers cover this office ("2 of 5 watchers, recruiting") and, for signed-in members,
 * "File this week's report" (weekly since 0.81.3). The form files the same "Watch report" issue in Team-America that GitHub users file;
 * a different member checks and comments /verify, the bot opens a pull request, the Human Engineer merges it.
 * Members need no GitHub account. Call signs only.
 *
 * /office/ index: "Research an office or local government" request. It emails the site admin; no payment is taken.
 * 0.79.1 (James, 2027-01-01, product audit): research a county or local government is merged into this one product,
 * $9.97 suggested per office or local government (not final until the product audit passes).
 */

defined( 'ABSPATH' ) || exit;

const BLTS_WR_REPO = 'RuntimeRepublic/Team-America';

/** Office duties and report names from Team-America, cached 15 minutes (Run now clears blts_watch_*). */
function blts_op_cover_data() {
	$c = get_transient( 'blts_watch_cov' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$duties = array();
	$dl     = blts_gh_json( 'https://api.github.com/repos/' . BLTS_WR_REPO . '/contents/watch/duties?ref=main' );
	foreach ( is_array( $dl ) ? $dl : array() as $f ) {
		$n = (string) ( $f['name'] ?? '' );
		if ( count( $duties ) < 60 && preg_match( '/^team-america-(us-president|[a-z]{2}-(\d{2}|al|sen-c[123]))-[a-z0-9]+\.json$/', $n ) ) {
			$d = blts_gh_json( blts_raw_url( BLTS_WR_REPO, 'watch/duties/' . $n ) );
			if ( is_array( $d ) ) {
				$duties[] = $d;
			}
		}
	}
	$reports = array();
	$rl      = blts_gh_json( 'https://api.github.com/repos/' . BLTS_WR_REPO . '/contents/watch/reports?ref=main' );
	foreach ( is_array( $rl ) ? $rl : array() as $f ) {
		$reports[] = (string) ( $f['name'] ?? '' );
	}
	$c = array( 'duties' => $duties, 'reports' => $reports );
	set_transient( 'blts_watch_cov', $c, is_array( $dl ) ? 15 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
	return $c;
}

function blts_op_cover_html( $office ) {
	$d  = blts_op_cover_data();
	$cv = blts_op_coverage( $d['duties'], $d['reports'], $office, wp_date( 'Y-m-d', null, new DateTimeZone( 'America/Chicago' ) ) );
	$kit = function_exists( 'blts_wk_url_or_gh' ) ? blts_wk_url_or_gh( 'watch/kit/README.md' ) : 'https://github.com/RuntimeRepublic/Team-Registry/blob/main/watch/kit/README.md';
	return '<div class="op-cov"><div class="op-k" style="color:#1B2A4A">Who is watching this office?</div><b>' . ( $cv['covered'] ? '&#10004; ' : '&#9675; ' ) . esc_html( $cv['words'] ) . '</b>'
		. '<div class="muted">Active means a verified report in the last 7 days. ' . ( $cv['covered'] ? 'This office is covered, so we are not recruiting for it.' : 'We need ' . (int) ( $cv['need'] - $cv['n'] ) . ' more.' ) . ' <a href="' . esc_url( $kit ) . '">How anyone can be a watcher</a>.</div></div>';
}

/* ---------- File this week's report ---------- */

function blts_wr_form( $office ) {
	$msg = '';
	if ( isset( $_GET['wr'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only
		$w   = sanitize_key( wp_unslash( $_GET['wr'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$msg = array( 'ok' => '&#10004; Filed. A different member checks it next. Thank you for watching.', 'dup' => 'You already filed a report for this office today.', 'fail' => 'It couldn\'t be filed just now. Please try again later.', 'bad' => 'Please fix the report and try again.' )[ $w ] ?? '';
	}
	$h = '<h3 id="file-report">File this week\'s report</h3>';
	if ( ! is_user_logged_in() ) {
		return $h . '<p class="muted">Members sign in to file a report. <a href="' . esc_url( home_url( '/first-job/' ) ) . '">Become a watcher</a>.</p>';
	}
	$uid  = get_current_user_id();
	$errs = get_transient( 'blts_wr_err_' . $uid );
	if ( is_array( $errs ) ) {
		delete_transient( 'blts_wr_err_' . $uid );
	}
	$h .= '' !== $msg ? '<p><b>' . $msg . '</b></p>' : '';
	$h .= blts_wr_todo_html( $uid, $office ); // 0.83.5: my reports this week, with a Next report button
	if ( $errs ) {
		$h .= '<ul>' . implode( '', array_map( function ( $e ) {
			return '<li>' . esc_html( $e ) . '</li>';
		}, $errs['p'] ) ) . '</ul>';
	}
	$v   = $errs['f'] ?? array();
	$ais = array( 'Claude', 'ChatGPT', 'Grok', 'Gemini', 'Copilot', 'Other' );
	$opt = '';
	foreach ( $ais as $a ) {
		$opt .= '<option' . selected( $v['ai'] ?? '', $a, false ) . '>' . esc_html( $a ) . '</option>';
	}
	return $h . '<form class="op-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
		. wp_nonce_field( 'blts_wr', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_wr"><input type="hidden" name="office" value="' . esc_attr( $office ) . '">'
		. '<p class="muted">Paste what your Watcher AI gave you. Open every link first: you answer for the report. Official .gov links only. A quiet week (or day) is still a report: leave Items empty and write "No change."</p>'
		. '<label for="wr-date">Report date</label><input id="wr-date" name="date" type="date" required value="' . esc_attr( $v['date'] ?? wp_date( 'Y-m-d', null, new DateTimeZone( 'America/Chicago' ) ) ) . '">'
		. '<label for="wr-ai">Your AI</label><select id="wr-ai" name="ai">' . $opt . '</select>'
		. '<label for="wr-cad">How often your robot runs</label><select id="wr-cad" name="cadence"><option' . selected( $v['cadence'] ?? 'Weekly', 'Weekly', false ) . '>Weekly</option><option' . selected( $v['cadence'] ?? 'Weekly', 'Daily', false ) . '>Daily</option></select>'
		. '<label for="wr-items">Items (one per line: date | what happened | official link | signal)</label><textarea id="wr-items" name="items" rows="5" placeholder="2027-01-05 | Rep. Estes posted a statement on the House rules package | https://estes.house.gov/media/press-releases | watch">' . esc_textarea( $v['items'] ?? '' ) . '</textarea>'
		. '<div class="muted">Signals: progress (toward H.R. 25), setback (away from it), watch (no change), action (members should act now). Add " | unverified" at the end if you could not confirm it.</div>'
		. '<label for="wr-sum">Summary (one line, 200 characters at most)</label><input id="wr-sum" name="summary" maxlength="200" required value="' . esc_attr( $v['summary'] ?? '' ) . '" placeholder="No change.">'
		. '<p><button class="op-btn" type="submit" style="margin-top:10px">File report</button></p></form>';
}

add_action( 'admin_post_blts_wr', function () {
	if ( ! is_user_logged_in() || ! check_admin_referer( 'blts_wr' ) ) {
		wp_die( 'Please sign in.' );
	}
	$uid = get_current_user_id();
	$f   = array(
		'office'  => sanitize_key( wp_unslash( $_POST['office'] ?? '' ) ),
		'date'    => sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ),
		'ai'      => sanitize_text_field( wp_unslash( $_POST['ai'] ?? '' ) ),
		'cadence' => 'Daily' === ( $_POST['cadence'] ?? '' ) ? 'Daily' : 'Weekly', // the member's choice (0.82.3)
		'items'   => blts_wr_norm_items( sanitize_textarea_field( wp_unslash( $_POST['items'] ?? '' ) ) ), // 0.83.3: rejoin wrapped lines
		'summary' => sanitize_text_field( wp_unslash( $_POST['summary'] ?? '' ) ),
	);
	$back = blts_op_url( $f['office'] );
	if ( ! in_array( $f['ai'], array( 'Claude', 'ChatGPT', 'Grok', 'Gemini', 'Copilot', 'Other' ), true ) ) {
		$f['ai'] = 'Other';
	}
	$p = blts_wr_problems( $f );
	if ( ! $p && 'us-president' !== $f['office'] && ! isset( blts_op_offices()[ $f['office'] ] ) ) {
		$p[] = 'This office has no Office Holder page yet.';
	}
	if ( $p ) {
		set_transient( 'blts_wr_err_' . $uid, array( 'p' => $p, 'f' => $f ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'wr', 'bad', $back ) . '#watch' );
		exit;
	}
	$done = (array) get_user_meta( $uid, 'blts_wr_done', true );
	$key  = $f['office'] . '|' . $f['date'];
	if ( in_array( $key, $done, true ) ) {
		wp_safe_redirect( add_query_arg( 'wr', 'dup', $back ) . '#watch' );
		exit;
	}
	$cs    = function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : '';
	$cs    = preg_match( '/^[A-Za-z0-9]{3,20}$/', $cs ) ? $cs : 'Member' . $uid;
	$login = ( function_exists( 'xprofile_get_field_data' ) && function_exists( 'blts_github_login' ) ) ? (string) blts_github_login( (string) xprofile_get_field_data( BLTS_FIELD_NAME, $uid ) ) : '';
	$r     = blts_vote_api( 'POST', '/repos/' . BLTS_WR_REPO . '/issues', array(
		'title'  => '[Watch report] ' . $f['office'] . ', ' . $f['date'] . ', ' . $cs,
		'body'   => blts_wr_body( $f, $cs, $f['ai'], $login ),
		'labels' => array( 'watch-report', 'unverified' ),
	) );
	if ( 201 !== (int) $r['code'] ) {
		set_transient( 'blts_wr_err_' . $uid, array( 'p' => array(), 'f' => $f ), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'wr', 'fail', $back ) . '#watch' );
		exit;
	}
	$done[] = $key;
	update_user_meta( $uid, 'blts_wr_done', array_slice( array_values( array_filter( $done ) ), -60 ) );
	wp_safe_redirect( add_query_arg( 'wr', 'ok', $back ) . '#watch' );
	exit;
} );

/* ---------- Research an office (request) ---------- */

function blts_rs_types() {
	return array( 'congress' => 'U.S. House or Senate', 'executive' => 'White House or a federal department', 'state-leg' => 'State legislator', 'state-exec' => 'Governor or statewide officer', 'county' => 'County office', 'city' => 'City office', 'school' => 'School board', 'local-gov' => 'A whole county, city or school district', 'other' => 'Other' );
}

function blts_rs_form() {
	$ok = isset( $_GET['rs'] ) && 'ok' === sanitize_key( wp_unslash( $_GET['rs'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- display only
	$h  = blts_op_css() . '<div class="op" id="research" style="margin-top:16px"><div class="op-pane on"><h2>Research an office or local government</h2>'
		. '<p>Every office holder page is researched by a member to one standard, from official sources, and credited in the lower right ("Researched by Longbow"). It is refreshed each session. Members research the offices on their own ballot, or ask for an office, or a whole county, city or school district, to be researched.</p>';
	if ( $ok ) {
		return $h . '<p><b>&#10004; Request received.</b> We\'ll reply by email with what it takes and when it can be done.</p></div></div>';
	}
	if ( ! is_user_logged_in() ) {
		return $h . '<p class="muted">Members sign in to request research. <a href="' . esc_url( home_url( '/first-job/' ) ) . '">Join</a>.</p></div></div>';
	}
	$opt = '';
	foreach ( blts_rs_types() as $k => $l ) {
		$opt .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	return $h . '<form class="op-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_rs', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_rs">'
		. '<label for="rs-type">Kind of office</label><select id="rs-type" name="type">' . $opt . '</select>'
		. '<label for="rs-office">Which office or government (for example "Sedgwick County Commission, District 3" or "City of Maize")</label><input id="rs-office" name="office" maxlength="120" required>'
		. '<label for="rs-need">Needed by (optional)</label><input id="rs-need" name="need" type="date">'
		. '<p class="muted">About $9.97 per office or local government (not final yet). We reply with the price and delivery date before any work starts. No payment is taken here.</p>'
		. '<p><button class="op-btn" type="submit">Request research</button></p></form></div></div>';
}

add_action( 'admin_post_blts_rs', function () {
	if ( ! is_user_logged_in() || ! check_admin_referer( 'blts_rs' ) ) {
		wp_die( 'Please sign in.' );
	}
	$uid  = get_current_user_id();
	$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
	$type = isset( blts_rs_types()[ $type ] ) ? $type : 'other';
	$off  = sanitize_text_field( wp_unslash( $_POST['office'] ?? '' ) );
	$need = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) wp_unslash( $_POST['need'] ?? '' ) ) ? (string) wp_unslash( $_POST['need'] ) : '';
	if ( '' === $off ) {
		wp_safe_redirect( blts_op_url() . '#research' );
		exit;
	}
	$cs   = function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : 'Member';
	$list = (array) get_option( 'blts_research_requests', array() );
	$list[] = array( 't' => time(), 'uid' => $uid, 'cs' => $cs, 'type' => $type, 'office' => $off, 'need' => $need );
	update_option( 'blts_research_requests', array_slice( $list, -200 ), false );
	$u = get_userdata( $uid );
	wp_mail( get_option( 'admin_email' ), 'Research request: ' . $off, "Call sign: " . $cs . "\nKind: " . blts_rs_types()[ $type ] . "\nOffice: " . $off . "\nNeeded by: " . ( '' !== $need ? $need : 'not given' ) . "\nReply to: " . ( $u ? $u->user_email : '' ) . "\n\nSuggested price: $9.97 per office or local government (not final). Reply with price and delivery before any work starts." );
	wp_safe_redirect( add_query_arg( 'rs', 'ok', blts_op_url() ) . '#research' );
	exit;
} );

/**
 * 0.83.5: "My reports this week" (James, 2027-01-01: a handy button that takes the member to the next report).
 * The offices in this office's state, each marked filed (this week) or to do, and a Next report button.
 */
function blts_wr_todo_html( $uid, $office ) {
	$offs = blts_op_offices();
	$st   = strtoupper( (string) ( $offs[ $office ]['state'] ?? '' ) );
	if ( '' === $st ) {
		return '';
	}
	$done  = (array) get_user_meta( $uid, 'blts_wr_done', true );
	$today = function_exists( 'blts_ss_today' ) ? blts_ss_today() : wp_date( 'Y-m-d' );
	$rows  = '';
	$next  = '';
	$left  = 0; // 0.84.0: this page counts too, so "all filed" shows only when every office is filed
	foreach ( $offs as $oid => $o ) {
		if ( strtoupper( (string) ( $o['state'] ?? '' ) ) !== $st ) {
			continue;
		}
		$filed = blts_wr_week_done( $done, $oid, $today );
		$left += $filed ? 0 : 1;
		$name  = trim( ( $o['title'] ?? '' ) . ' ' . ( $o['name'] ?? $oid ) );
		if ( ! $filed && $oid !== $office && '' === $next ) {
			$next = '<a class="op-btn" href="' . esc_url( blts_op_url( $oid ) ) . '#watch">Next report: ' . esc_html( $name ) . ' &rarr;</a>';
		}
		$rows .= '<li>' . ( $filed ? '&#10004; Filed' : '&#9744; To do' ) . ' &middot; <a href="' . esc_url( blts_op_url( $oid ) ) . '#watch">' . esc_html( $name ) . '</a>' . ( $oid === $office ? ' <span class="muted">(this page)</span>' : '' ) . '</li>';
	}
	return '<div class="op-cov" style="margin:8px 0"><div class="op-k" style="color:#1B2A4A">My reports this week</div><ul style="margin:6px 0 8px 18px">' . $rows . '</ul>'
		. ( '' !== $next ? $next : ( $left ? '<span class="muted">This page is the last one to file this week.</span>' : '<span class="muted">&#10004; All your ' . esc_html( $st ) . ' offices are filed this week.</span>' ) ) . '</div>';
}
