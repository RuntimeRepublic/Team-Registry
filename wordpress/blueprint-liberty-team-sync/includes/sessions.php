<?php
/**
 * Session and term groups (0.74.0, James 2026-12-31). Decisions: claude/Session-Groups-Brainstorm.md and
 * claude/Executive-Groups-Brainstorm.md.
 *
 * /session/        every session group (a legislature for one two-year term) and term group (an executive branch
 *                  for one term of office), newest first, history last
 * /session/<id>/   one group: tabs Overview, Calendar (House, Senate, Both, Committees), Committees, Caucuses,
 *                  Offices (executive), Controls, Groups. "Researched by <call sign>" in the lower right.
 *
 * Data: Team-Registry sessions/<id>.json (format session/1, sessions/README.md), changed by pull request.
 * Listed in the Bill Watch menu panel; no menu icon of its own.
 */

defined( 'ABSPATH' ) || exit;

/** All groups, keyed by id, cached 15 minutes (Run now clears blts_watch_* transients). */
function blts_ss_all() {
	$c = get_transient( 'blts_watch_ssg' );
	if ( is_array( $c ) ) {
		return $c;
	}
	$out  = array();
	$list = function_exists( 'blts_gh_json' ) ? blts_gh_json( 'https://api.github.com/repos/' . BLTS_REGISTRY_REPO . '/contents/sessions?ref=main' ) : null;
	foreach ( is_array( $list ) ? array_slice( $list, 0, 40 ) : array() as $f ) {
		$name = (string) ( $f['name'] ?? '' );
		if ( 'file' !== ( $f['type'] ?? '' ) || ! preg_match( '/^[a-z0-9-]+\.json$/', $name ) ) {
			continue;
		}
		$s = blts_ss_clean( blts_gh_json( blts_raw_url( BLTS_REGISTRY_REPO, 'sessions/' . $name ) ) );
		if ( $s ) {
			$out[ $s['id'] ] = $s;
		}
	}
	uasort( $out, function ( $a, $b ) {
		return strcmp( $b['from'], $a['from'] );
	} );
	set_transient( 'blts_watch_ssg', $out, is_array( $list ) ? 15 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
	return $out;
}

function blts_ss_today() {
	return wp_date( 'Y-m-d', null, new DateTimeZone( 'America/Chicago' ) );
}

function blts_ss_url( $id = '' ) {
	return home_url( '/session/' . ( '' !== $id ? $id . '/' : '' ) );
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^session(?:/([a-z0-9-]+))?$~', $path, $m ) ) {
		return;
	}
	$id  = $m[1] ?? '';
	$all = blts_ss_all();
	if ( '' !== $id && ! isset( $all[ $id ] ) ) {
		return;
	}
	blts_virtual_page( ( '' !== $id ? $all[ $id ]['name'] : 'Sessions and terms' ) . ' – BluePrintLiberty.com' );
	get_header();
	echo blts_css() . blts_page_css() . '<div class="blts" style="max-width:980px;margin:20px auto;padding:0 12px">' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
		. ( '' !== $id ? blts_ss_page( $all[ $id ] ) : blts_ss_index( $all ) ) . '</div>';
	get_footer();
	exit;
} );

function blts_ss_words( $st ) {
	return array( 'upcoming' => 'Starts soon', 'active' => 'In session now', 'history' => 'History (ended, read-only)' )[ $st ] ?? '';
}

function blts_ss_index( $all ) {
	$today = blts_ss_today();
	$h     = '<div class="card"><h2>Sessions and terms</h2><p class="muted">A session group follows one legislature for its two-year term. A term group follows one executive branch for one term of office. Legislatures and executives are kept separate. When one ends it becomes history.</p>';
	foreach ( array( 'legislature' => 'Legislatures', 'executive' => 'Executive branches' ) as $k => $label ) {
		$rows = '';
		foreach ( $all as $id => $s ) {
			if ( $k === $s['kind'] ) {
				$rows .= '<li><a href="' . esc_url( blts_ss_url( $id ) ) . '">' . esc_html( $s['name'] ) . '</a> <span class="muted">' . esc_html( $s['from'] . ' to ' . $s['to'] . ' · ' . blts_ss_words( blts_ss_status( $s, $today ) ) ) . '</span></li>';
			}
		}
		$h .= '<h3>' . esc_html( $label ) . '</h3>' . ( '' !== $rows ? '<ul>' . $rows . '</ul>' : '<p class="muted">None yet.</p>' );
	}
	return $h . '<p class="muted">Data: <a href="' . esc_url( blts_wk_url_or_gh( 'sessions/README.md' ) ) . '">sessions in Team-Registry</a>, official sources only.</p></div>';
}

/** A site panel link for a Team-Registry file, or the GitHub page when panels are off. */
function blts_wk_url_or_gh( $p ) {
	return function_exists( 'blts_wk_url' ) ? blts_wk_url( array( 'read', 'Team-Registry', $p ) ) : 'https://github.com/' . BLTS_REGISTRY_REPO . '/blob/main/' . $p;
}

function blts_ss_tabs( $s ) {
	$t = array( 'overview' => 'Overview', 'calendar' => 'Calendar' );
	if ( 'executive' === $s['kind'] ) {
		$t['offices'] = 'Offices';
	} else {
		$t['committees'] = 'Committees';
		$t['caucuses']   = 'Caucuses';
	}
	$t['controls'] = 'Controls';
	$t['groups']   = 'Groups';
	return $t;
}

function blts_ss_link( $u ) {
	$u = (string) $u;
	return 0 === strpos( $u, 'https://' ) ? $u : '';
}

function blts_ss_page( $s ) {
	$st  = blts_ss_status( $s, blts_ss_today() );
	$h   = blts_op_css() . blts_ss_css();
	$h  .= '<div class="op"><div class="op-hd"><div><div class="op-k">' . ( 'executive' === $s['kind'] ? 'Term group' : 'Session group' ) . ' &middot; ' . esc_html( $s['place'] ?? '' ) . '</div><h1>' . esc_html( $s['name'] ) . '</h1>'
		. '<div class="op-sub">' . esc_html( $s['from'] . ' to ' . $s['to'] ) . '</div><div class="op-pills"><span class="op-pill">' . ( 'history' === $st ? '&#9632; ' : ( 'active' === $st ? '&#9679; ' : '&#9675; ' ) ) . esc_html( blts_ss_words( $st ) ) . '</span></div></div></div>';
	if ( 'history' === $st ) {
		$h .= '<p class="ss-hist"><b>History.</b> This group has ended. It is kept read-only for the record.</p>';
	}
	$h .= '<div class="op-tabs" id="op-tabs">';
	foreach ( blts_ss_tabs( $s ) as $k => $l ) {
		$h .= '<button type="button" data-k="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</button>';
	}
	$h .= '</div>';
	$panes = array(
		'overview'   => blts_ss_overview( $s ),
		'calendar'   => blts_ss_calendar( $s ),
		'committees' => blts_ss_bodies( $s['committees'], 'Committees', 'committee' ),
		'caucuses'   => blts_ss_bodies( $s['caucuses'], 'Caucuses', 'caucus' ) . ( ! empty( $s['caucus_note'] ) ? '<p class="muted">' . esc_html( $s['caucus_note'] ) . '</p>' : '' ),
		'offices'    => blts_ss_offices( $s ),
		'controls'   => blts_ss_controls( $s ),
		'groups'     => blts_ss_groups( $s ),
	);
	foreach ( array_keys( blts_ss_tabs( $s ) ) as $k ) {
		$h .= '<section class="op-pane" id="op-' . esc_attr( $k ) . '">' . $panes[ $k ] . '</section>';
	}
	$by  = preg_match( '/^[A-Za-z0-9]{3,20}$/', (string) ( $s['researched_by'] ?? '' ) ) ? $s['researched_by'] : '';
	$h  .= '<div class="op-foot ss-foot"><span>BlueprintLiberty.com, a citizens\' site; not a government website. Data: <a href="' . esc_url( blts_wk_url_or_gh( 'sessions/' . $s['id'] . '.json' ) ) . '">sessions/' . esc_html( $s['id'] ) . '.json</a>. &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</span>'
		. '<span class="op-credit">' . ( '' !== $by ? 'Researched by ' . esc_html( $by ) . ', checked ' . esc_html( $s['checked'] ) : 'Not researched yet' ) . '</span></div></div>';
	return $h . blts_ss_js();
}

function blts_ss_overview( $s ) {
	$h = '<h2>Overview</h2>' . ( ! empty( $s['note'] ) ? '<p>' . esc_html( $s['note'] ) . '</p>' : '' );
	if ( ! empty( $s['coverage'] ) && is_array( $s['coverage'] ) ) {
		$h .= '<h3>When an office is covered</h3><ul>';
		foreach ( $s['coverage'] as $k => $n ) {
			$h .= '<li>' . esc_html( ucfirst( (string) $k ) . ': ' . (int) $n . ' active watchers' ) . '</li>';
		}
		$h .= '</ul><p class="muted">Covered means we stop recruiting for it. Active means a report in the last 7 days. <a href="' . esc_url( blts_wk_url_or_gh( 'watch/kit/README.md' ) ) . '">How anyone can be a watcher</a>.</p>';
	}
	$src = '';
	foreach ( $s['sources'] as $u ) {
		if ( blts_ss_link( $u ) ) {
			$src .= '<li><a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( $u, PHP_URL_HOST ) ) . '</a></li>';
		}
	}
	if ( 'legislature' === $s['kind'] ) {
		$h .= '<p><a class="op-btn" href="' . esc_url( home_url( '/office/' ) ) . '">Office Holder pages</a></p>';
	}
	return $h . ( '' !== $src ? '<h3>Official sources</h3><ul>' . $src . '</ul>' : '' );
}

function blts_ss_calendar( $s ) {
	$h = '<h2>Calendar</h2>';
	if ( 'legislature' === $s['kind'] ) {
		$h .= '<div class="ss-f" role="group" aria-label="Show">';
		foreach ( array( 'all' => 'All', 'house' => 'House', 'senate' => 'Senate', 'both' => 'Both chambers', 'committee' => 'Committees' ) as $k => $l ) {
			$h .= '<button type="button" data-f="' . esc_attr( $k ) . '"' . ( 'all' === $k ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"' ) . '>' . esc_html( $l ) . '</button>';
		}
		$h .= '</div>';
	}
	if ( ! $s['calendar'] ) {
		return $h . '<p class="muted">No dates entered yet.</p>';
	}
	$words = array( 'house' => 'House', 'senate' => 'Senate', 'both' => 'Both chambers', 'committee' => 'Committee', 'executive' => 'Executive' );
	$h    .= '<table class="op-t ss-cal"><tr><th>Date</th><th>What</th><th>Who</th><th>Checked</th></tr>';
	foreach ( $s['calendar'] as $e ) {
		$src = blts_ss_link( $e['source'] ?? '' );
		$ok  = ! empty( $e['verified'] );
		$h  .= '<tr data-c="' . esc_attr( (string) ( $e['chamber'] ?? '' ) ) . '"><td class="op-bn">' . esc_html( (string) ( $e['date'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $e['what'] ?? '' ) ) . '</td><td>' . esc_html( $words[ $e['chamber'] ?? '' ] ?? '' ) . '</td>'
			. '<td>' . ( $ok ? '&#10004; Verified' : '&#9888; UNVERIFIED' ) . ( $src ? ' <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">source</a>' : '' ) . '</td></tr>';
	}
	return $h . '</table><p class="muted">UNVERIFIED dates are not yet confirmed on an official page. Researchers confirm them; a second member checks.</p>';
}

function blts_ss_bodies( $list, $title, $one ) {
	$h = '<h2>' . esc_html( $title ) . '</h2>';
	if ( ! $list ) {
		return $h . '<p class="muted">None listed yet. A researcher adds each ' . esc_html( $one ) . ' from official pages, with the date checked.</p>';
	}
	$words = array( 'house' => 'House', 'senate' => 'Senate', 'joint' => 'Joint' );
	$h    .= '<div class="op-grid">';
	foreach ( $list as $c ) {
		$lk = blts_ss_link( $c['link'] ?? '' );
		$m  = array_filter( array_map( 'strval', (array) ( $c['members'] ?? array() ) ) );
		$h .= '<div class="op-box"><b>' . esc_html( ( $words[ $c['chamber'] ?? '' ] ?? '' ) . ' ' . ( $c['name'] ?? '' ) ) . '</b>'
			. ( ! empty( $c['why'] ) ? '<div class="muted">' . esc_html( $c['why'] ) . '</div>' : '' )
			. ( $m ? '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $m ) ) . '</li></ul>' : '<div class="muted">' . ( empty( $c['researched'] ) ? 'Members not researched yet.' : 'No members listed.' ) . '</div>' )
			. ( $lk ? '<div><a href="' . esc_url( $lk ) . '" target="_blank" rel="noopener">Official page</a></div>' : '' ) . '</div>';
	}
	return $h . '</div>';
}

function blts_ss_offices( $s ) {
	$h = '<h2>Offices</h2>';
	if ( ! $s['offices'] ) {
		return $h . '<p class="muted">None listed yet.</p>';
	}
	$h .= '<table class="op-t"><tr><th>Office</th><th>Holder</th><th>Researched</th></tr>';
	foreach ( $s['offices'] as $o ) {
		$who = ! empty( $o['holder'] ) ? $o['holder'] : ( ! empty( $o['elect'] ) ? 'Elect: ' . $o['elect'] : 'Not researched yet' );
		$h  .= '<tr><td>' . esc_html( (string) ( $o['title'] ?? '' ) ) . '</td><td>' . esc_html( (string) $who ) . '</td><td>' . ( ! empty( $o['researched'] ) ? '&#10004; Yes' : '&#9675; Not yet' ) . '</td></tr>';
	}
	return $h . '</table><p class="muted">Each office gets its own Office Holder page once a member researches it to the standard. Members research their own offices, or pay to have one researched.</p>';
}

function blts_ss_controls( $s ) {
	$h = '<h2>Control documents</h2><p class="muted">What governs this body, highest first. The AGCL Control Documents are our rating standard, not law.</p>';
	if ( ! $s['controls'] ) {
		return $h . '<p class="muted">None listed yet.</p>';
	}
	$lv = array( 'constitution' => 'Constitution', 'rules' => 'Chamber rules', 'joint-rules' => 'Joint rules', 'statute' => 'Statute', 'order' => 'Order or standard' );
	$h .= '<table class="op-t"><tr><th>Document</th><th>Kind</th><th>Governs</th></tr>';
	foreach ( $s['controls'] as $c ) {
		$lk = blts_ss_link( $c['link'] ?? '' );
		$h .= '<tr><td>' . ( $lk ? '<a href="' . esc_url( $lk ) . '" target="_blank" rel="noopener">' . esc_html( (string) ( $c['name'] ?? '' ) ) . '</a>' : esc_html( (string) ( $c['name'] ?? '' ) ) ) . ( ! empty( $c['note'] ) ? '<div class="muted">' . esc_html( $c['note'] ) . '</div>' : '' ) . '</td><td>' . esc_html( $lv[ $c['level'] ?? '' ] ?? '' ) . '</td><td>' . esc_html( (string) ( $c['governs'] ?? '' ) ) . '</td></tr>';
	}
	return $h . '</table>';
}

function blts_ss_groups( $s ) {
	$h = '<h2>Groups working in this ' . ( 'executive' === $s['kind'] ? 'term' : 'session' ) . '</h2>';
	if ( ! $s['groups'] ) {
		return $h . '<p class="muted">No groups yet.</p>';
	}
	$h .= '<ul>';
	foreach ( $s['groups'] as $g ) {
		$g  = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $g );
		$u  = function_exists( 'blts_wk_url' ) ? blts_wk_url( array( 'read', $g, '' ) ) : 'https://github.com/RuntimeRepublic/' . $g;
		$h .= '<li><a href="' . esc_url( $u ) . '">' . esc_html( str_replace( '-', ' ', $g ) ) . '</a></li>';
	}
	return $h . '</ul>';
}

function blts_ss_css() {
	return '<style>.ss-hist{background:#eef1f6;border:1px solid #dcdfe5;padding:8px 12px;margin:0}.ss-f{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 10px}.ss-f button:hover{background:#C3D5EE}.ss-f button{border:1px solid #1B2A4A;background:#DCE7F5;color:#1B2A4A;border-radius:14px;padding:4px 12px;font:600 13px Arial,sans-serif;cursor:pointer}.ss-f button.on,.ss-f button.on:hover{background:#1B2A4A;color:#fff}'
		. '.ss-foot{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.op-credit{font-style:italic;margin-left:auto;text-align:right}</style>';
}

/** Tabs by hash and the calendar filter. No ampersands or closing script tags in here. */
function blts_ss_js() {
	return '<script>(function(){var tabs=document.getElementById("op-tabs");if(!tabs)return;'
		. 'function go(k){var ok=false;[].forEach.call(tabs.children,function(t){var on=t.getAttribute("data-k")===k;t.classList.toggle("on",on);if(on)ok=true});if(!ok)return go("overview");'
		. '[].forEach.call(document.querySelectorAll(".op-pane"),function(p){p.classList.toggle("on",p.id==="op-"+k)});if(history.replaceState)history.replaceState(null,"",location.pathname+"#"+k)}'
		. 'tabs.addEventListener("click",function(e){var k=e.target.getAttribute("data-k");if(k)go(k)});'
		. 'document.addEventListener("click",function(e){var f=e.target.getAttribute("data-f");if(!f)return;'
		. '[].forEach.call(e.target.parentNode.children,function(b){var on=b===e.target;b.classList.toggle("on",on);b.setAttribute("aria-pressed",on?"true":"false")});'
		. '[].forEach.call(document.querySelectorAll(".ss-cal tr[data-c]"),function(r){var c=r.getAttribute("data-c");r.hidden=!(f==="all"||c===f||((f==="house"||f==="senate")?c==="both":false))})});'
		. 'go(location.hash.slice(1)||"overview")})();</script>';
}
