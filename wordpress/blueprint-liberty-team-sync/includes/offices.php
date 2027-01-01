<?php
/**
 * Office Holder pages (0.68.0, James 2026-12-31). Decisions: claude/Office-Holder-Page-Brainstorm.md.
 *
 * /office/            all offices with a page
 * /office/<seat-id>/  one office (ks-04, ks-sen-c2): portrait, then tabs. A letter's QR opens ?ltr=0007#reply,
 *                     so the Reply tab loads first; otherwise Overview. #glance opens At a glance, #bill-hr25 a bill.
 *
 * Everything shown is public: the office holder's public record and our published ratings, plus counts of letters.
 * Data, all from RuntimeRepublic/Team-America (main), changed by pull request:
 *   letters/officials.json  one entry per seat (profile, press page, portrait link, committees, candidates, watch log)
 *   bills/ratings.json      bills by number: where each is, committees, our six AGCL ratings (0-10), each office's vote
 * Letter counts and constituents' scores come from listener letter cards (confirmed ones for the scores).
 */

defined( 'ABSPATH' ) || exit;

const BLTS_OP_PHOTO_HOSTS = array( 'bioguide.congress.gov', 'house.gov', 'senate.gov', 'congress.gov', 'raw.githubusercontent.com' );
const BLTS_OP_GOV_HOSTS   = array( 'house.gov', 'senate.gov', 'congress.gov' );
const BLTS_OP_MIN_LETTERS = 5; // the six bars hide below this many confirmed letters in 10 days

/** Office entries with a valid seat ID, keyed by ID. */
function blts_op_offices() {
	$out = array();
	foreach ( function_exists( 'blts_lp_officials' ) ? blts_lp_officials() : array() as $o ) {
		$id = strtolower( (string) ( $o['id'] ?? '' ) );
		if ( blts_op_id_ok( $id ) ) {
			$o['id']    = $id;
			$out[ $id ] = $o;
		}
	}
	return $out;
}

/** Bills from bills/ratings.json, keyed by bill ID (hr25). */
function blts_op_bills() {
	$d   = function_exists( 'blts_lp_json' ) ? blts_lp_json( 'bills/ratings.json', 'bills' ) : null;
	$out = array();
	foreach ( is_array( $d['bills'] ?? null ) ? $d['bills'] : array() as $b ) {
		$id = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $b['id'] ?? '' ) ) );
		if ( '' !== $id && ! empty( $b['num'] ) ) {
			$b['id']    = $id;
			$out[ $id ] = $b;
		}
	}
	return $out;
}

/**
 * Serve a plugin page at a path WordPress has no post for (0.68.1): not a 404 to WordPress, the theme or Yoast,
 * so the tab title and body classes are right.
 */
function blts_virtual_page( $title ) {
	global $wp_query;
	if ( $wp_query ) {
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
	}
	status_header( 200 );
	nocache_headers();
	$t = function () use ( $title ) {
		return $title;
	};
	add_filter( 'pre_get_document_title', $t, 99 );
	add_filter( 'wpseo_title', $t, 99 );
	add_filter( 'body_class', function ( $c ) {
		return array_diff( (array) $c, array( 'error404' ) );
	} );
}

function blts_op_url( $id = '' ) {
	return home_url( '/office/' . ( '' !== $id ? $id . '/' : '' ) );
}

/* ---------- Routing ---------- */

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^office(?:/([a-z0-9-]+))?$~', $path, $m ) ) {
		return;
	}
	$id  = $m[1] ?? '';
	$all = blts_op_offices();
	if ( '' !== $id && ! isset( $all[ $id ] ) ) {
		return; // unknown seat: let WordPress show its 404
	}
	blts_virtual_page( ( '' !== $id ? blts_op_label( $all[ $id ] ) : 'Office Holders' ) . ' – BluePrintLiberty.com' );
	get_header();
	echo blts_css() . blts_page_css() . '<div class="blts" style="max-width:980px;margin:20px auto;padding:0 12px">' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
		. ( '' !== $id ? blts_op_page( $all[ $id ] ) : blts_op_index( $all ) ) . '</div>';
	get_footer();
	exit;
} );

/* ---------- Pages ---------- */

function blts_op_index( $all ) {
	$h = blts_op_css() . '<div class="op"><div class="op-hd"><div><div class="op-k">BlueprintLiberty.com</div><h1>Office Holders</h1></div></div><div class="op-pane on"><p>Each office has its own page: the public record, how it stands on the bills we rate, letters from constituents and replies.</p>';
	if ( ! $all ) {
		return $h . '<p>No office pages yet. They come from letters/officials.json in Team America.</p></div></div>' . ( function_exists( 'blts_rs_form' ) ? blts_rs_form() : '' );
	}
	$h .= '<ul>';
	foreach ( $all as $id => $o ) {
		$h .= '<li><a href="' . esc_url( blts_op_url( $id ) ) . '">' . esc_html( blts_op_label( $o ) ) . '</a> <span class="muted">' . esc_html( 'senate' === ( $o['chamber'] ?? '' ) ? 'U.S. Senate' : 'U.S. House' ) . '</span></li>';
	}
	return $h . '</ul></div></div>' . ( function_exists( 'blts_rs_form' ) ? blts_rs_form() : '' );
}

function blts_op_tabs() {
	return array( 'reply' => 'Reply', 'overview' => 'Overview', 'glance' => 'At a glance', 'bars' => 'Six bars', 'letters' => 'Letters', 'record' => 'Record', 'replies' => 'Replies', 'cands' => 'Candidates', 'map' => 'District map', 'watch' => 'Watch log', 'money' => 'Money' );
}

function blts_op_page( $o ) {
	$id     = $o['id'];
	$senate = 'senate' === ( $o['chamber'] ?? '' );
	$photo  = blts_op_link( $o['photo'] ?? '', BLTS_OP_PHOTO_HOSTS );
	$pills  = '';
	foreach ( (array) ( $o['committees'] ?? array() ) as $c ) {
		$pills .= '<span class="op-pill">Committee: ' . esc_html( $c ) . '</span>';
	}
	$sub = array_filter( array(
		$senate ? 'U.S. Senate, ' . strtoupper( (string) ( $o['state'] ?? '' ) ) : 'U.S. House, ' . strtoupper( (string) ( $o['state'] ?? '' ) ) . '-' . ltrim( (string) ( $o['district'] ?? '' ), '0' ),
		$o['party'] ?? '',
		! empty( $o['since'] ) ? 'Serving since ' . $o['since'] : '',
		! empty( $o['term_ends'] ) ? 'Term ends ' . $o['term_ends'] : '',
	) );
	$h  = blts_op_css();
	$h .= '<div class="op"><div class="op-hd">'
		. ( $photo ? '<figure class="op-fig"><img class="op-photo" src="' . esc_url( $photo ) . '" alt="Official portrait of ' . esc_attr( $o['name'] ?? '' ) . '">' . blts_op_photo_credit( $o ) . '</figure>' : blts_op_nophoto( $id, $o ) )
		. '<div><div class="op-k">Office Holder Page &middot; ' . ( $senate ? 'U.S. Senate' : 'U.S. House' ) . '</div><h1>' . esc_html( trim( ( $o['title'] ?? '' ) . ' ' . ( $o['name'] ?? '' ) ) ) . '</h1>'
		. '<div class="op-sub">' . esc_html( implode( ' · ', $sub ) ) . '</div>'
		. '<div class="op-pills">' . $pills . '<span class="op-pill">Office ID: ' . esc_html( $id ) . '</span></div></div></div>';
	$h .= '<div class="op-tabs" id="op-tabs">';
	foreach ( blts_op_tabs() as $k => $l ) {
		$h .= '<button type="button" data-k="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</button>';
	}
	$h .= '</div>';
	$panes = array(
		'reply'    => function_exists( 'blts_rp_page' ) ? blts_rp_page( $o ) : '',
		'overview' => blts_op_overview( $o ),
		'glance'   => blts_op_glance( $o ),
		'bars'     => blts_op_bars( $o ),
		'letters'  => blts_op_letters( $o ),
		'record'   => blts_op_record( $o ),
		'replies'  => blts_op_replies( $o ),
		'cands'    => blts_op_cands( $o ),
		'map'      => blts_op_map( $o ),
		'watch'    => blts_op_watch( $o ),
		'money'    => blts_op_money( $o ),
	);
	foreach ( $panes as $k => $p ) {
		$h .= '<section class="op-pane" id="op-' . esc_attr( $k ) . '">' . $p . '</section>';
	}
	$h .= '<div class="op-foot"><span>BlueprintLiberty.com, a citizens\' site; not a government website. Data: <a href="https://github.com/' . esc_attr( BLTS_LP_REPO ) . '/blob/main/letters/officials.json" target="_blank" rel="noopener">officials.json</a> and <a href="https://github.com/' . esc_attr( BLTS_LP_REPO ) . '/blob/main/bills/ratings.json" target="_blank" rel="noopener">ratings.json</a> in Team America'
		. ( ! empty( $o['checked'] ) ? ', checked ' . esc_html( $o['checked'] ) : '' ) . '. &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</span>'
		. '<span class="op-credit">' . ( preg_match( '/^[A-Za-z0-9]{3,20}$/', (string) ( $o['researched_by'] ?? '' ) ) ? 'Researched by ' . esc_html( $o['researched_by'] ) . ( ! empty( $o['checked'] ) ? ', ' . esc_html( $o['checked'] ) : '' ) : 'Not researched yet &middot; <a href="' . esc_url( blts_op_url() . '#research' ) . '">Research this office</a>' ) . '</span></div></div>';
	return $h . blts_op_js();
}

function blts_op_overview( $o ) {
	$web   = blts_op_link( $o['website'] ?? '', BLTS_OP_GOV_HOSTS );
	$press = blts_op_link( $o['press'] ?? '', BLTS_OP_GOV_HOSTS );
	$ph    = '';
	foreach ( (array) ( $o['phones'] ?? array() ) as $p ) {
		$ph .= '<li>' . esc_html( ( $p['label'] ?? 'Phone' ) . ': ' . ( $p['number'] ?? '' ) ) . '</li>';
	}
	$com = '';
	foreach ( (array) ( $o['committees'] ?? array() ) as $c ) {
		$com .= '<li>' . esc_html( $c ) . '</li>';
	}
	$bio = preg_match( '/^[A-Z]\d{6}$/', (string) ( $o['bioguide'] ?? '' ) ) ? 'https://bioguide.congress.gov/search/bio/' . $o['bioguide'] : '';
	return '<h2>Overview</h2><div class="op-grid">'
		. '<div class="op-box"><b>Office</b><ul><li>' . esc_html( blts_op_label( $o ) ) . '</li>' . ( ! empty( $o['party'] ) ? '<li>' . esc_html( $o['party'] ) . '</li>' : '' ) . ( ! empty( $o['next_election'] ) ? '<li>Next election: ' . esc_html( $o['next_election'] ) . '</li>' : '' ) . '</ul></div>'
		. '<div class="op-box"><b>Contact (public)</b><ul>' . $ph . ( ! empty( $o['address'] ) ? '<li>' . nl2br( esc_html( $o['address'] ) ) . '</li>' : '' ) . ( $web ? '<li><a href="' . esc_url( $web ) . '" target="_blank" rel="noopener">Official website</a></li>' : '' ) . ( $press ? '<li><a href="' . esc_url( $press ) . '" target="_blank" rel="noopener">Press releases</a></li>' : '' ) . '</ul></div>'
		. '<div class="op-box"><b>Committees</b>' . ( '' !== $com ? '<ul>' . $com . '</ul>' : '<p class="muted">Not listed yet.</p>' ) . '</div>'
		. '</div>' . ( $bio ? '<p class="muted"><a href="' . esc_url( $bio ) . '" target="_blank" rel="noopener">Official biography (Biographical Directory of the U.S. Congress)</a></p>' : '' )
		. ( ! empty( $o['recheck'] ) ? '<p class="muted">&#9888; ' . esc_html( $o['recheck'] ) . '</p>' : '' );
}

/** One rating cell: number plus a small navy bar (numbers carry the meaning; the bar only helps the eye). */
function blts_op_cell( $v ) {
	return '<td class="op-cell"><b>' . esc_html( (string) $v ) . '</b><div class="op-mini"><i style="width:' . (int) round( $v * 10 ) . '%"></i></div></td>';
}

function blts_op_vote_html( $code ) {
	$v = blts_op_votes()[ $code ] ?? null;
	return $v ? '<span class="op-vote">' . $v[0] . ' ' . esc_html( $v[1] ) . '</span>' : '<span class="muted">No record yet</span>';
}

function blts_op_glance( $o ) {
	$bills = blts_op_bills();
	$cols  = blts_op_cols();
	$h     = '<div id="op-glance-list"><h2>At a glance: bills and our ratings</h2><p class="muted">How this office stands on each bill, and how the bill scores on the six AGCL bars (0 to 10; higher is better for the taxpayer). Tap a bill to open its page.</p>';
	if ( ! $bills ) {
		return $h . '<p>No bills rated yet.</p></div>';
	}
	$h .= '<div style="overflow-x:auto"><table class="op-t"><tr><th>Bill</th><th>This office</th>';
	foreach ( $cols as $l ) {
		$h .= '<th>' . esc_html( $l ) . '</th>';
	}
	$h    .= '<th>Avg</th></tr>';
	$pages = '';
	foreach ( $bills as $bid => $b ) {
		$r    = blts_op_rating( $b );
		$code = (string) ( $b['votes'][ $o['id'] ] ?? '' );
		$h   .= '<tr class="op-click" data-bill="' . esc_attr( $bid ) . '" tabindex="0"><td><span class="op-bn">' . esc_html( $b['num'] ) . '</span><br><span class="muted">' . esc_html( $b['title'] ?? '' ) . '</span></td><td>' . blts_op_vote_html( $code ) . '</td>';
		$h   .= $r ? implode( '', array_map( 'blts_op_cell', $r ) ) . '<td><b>' . esc_html( (string) round( array_sum( $r ) / count( $r ), 1 ) ) . '</b></td>' : '<td colspan="7" class="muted">Not rated yet</td>';
		$h   .= '</tr>';
		$pages .= blts_op_bill_page( $b, $o, $r, $code );
	}
	$h .= '</table></div><p class="muted">Ratings by the Team America review against the AGCL Control Documents. Each bill page links to its review card.</p></div>';
	return $h . '<div id="op-bill-pages">' . $pages . '</div>';
}

function blts_op_bill_page( $b, $o, $r, $code ) {
	$step  = max( 0, min( 7, (int) ( $b['step'] ?? 0 ) ) );
	$steps = '';
	foreach ( blts_op_steps() as $i => $s ) {
		$c      = $i < $step ? 'done' : ( $i === $step ? 'now' : '' );
		$steps .= '<div class="op-step ' . $c . '"><div class="op-d"></div>' . esc_html( $s ) . ( $i === $step ? '<span class="op-w">&#9664; now</span>' : ( $i < $step ? '<span class="op-w">done</span>' : '' ) ) . '</div>';
	}
	$com = '';
	foreach ( (array) ( $b['committees'] ?? array() ) as $c ) {
		$com .= '<li>' . esc_html( $c ) . '</li>';
	}
	$bars = '';
	if ( $r ) {
		foreach ( blts_op_cols() as $k => $l ) {
			$bars .= '<div class="op-bar"><div class="op-bt"><span>' . esc_html( $l ) . '</span><b>' . esc_html( (string) $r[ $k ] ) . ' / 10</b></div><div class="op-track"><i style="width:' . (int) round( $r[ $k ] * 10 ) . '%"></i></div></div>';
		}
	}
	$link   = blts_op_link( $b['link'] ?? '', array( 'congress.gov' ) );
	$review = blts_op_link( $b['review'] ?? '', array( 'github.com' ) );
	return '<div class="op-bill" id="op-bill-' . esc_attr( $b['id'] ) . '" hidden><button type="button" class="op-btn op-ghost" data-back="1">&larr; All bills</button>'
		. '<h2>' . esc_html( $b['num'] . ': ' . ( $b['title'] ?? '' ) ) . '</h2>' . ( ! empty( $b['congress'] ) ? '<p class="muted">' . esc_html( $b['congress'] ) . 'th Congress</p>' : '' )
		. ( ! empty( $b['summary'] ) ? '<p>' . esc_html( $b['summary'] ) . '</p>' : '' )
		. '<h3>Where it is</h3><div class="op-steps">' . $steps . '</div>' . ( ! empty( $b['status_note'] ) ? '<p class="muted">' . esc_html( $b['status_note'] ) . '</p>' : '' )
		. '<h3>Committees</h3>' . ( '' !== $com ? '<ul>' . $com . '</ul>' : '<p class="muted">Not listed yet.</p>' )
		. '<h3>This office</h3><p>' . blts_op_vote_html( $code ) . '</p>'
		. '<h3>Our AGCL rating</h3>' . ( $bars ? $bars : '<p class="muted">Not rated yet.</p>' )
		. '<p class="muted">' . ( $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">The bill on congress.gov</a>' : '' ) . ( $review ? ' &middot; <a href="' . esc_url( $review ) . '" target="_blank" rel="noopener">Our review card</a>' : '' ) . ( ! empty( $b['as_of'] ) ? ' &middot; as of ' . esc_html( $b['as_of'] ) : '' ) . '</p></div>';
}

function blts_op_bars( $o ) {
	$back = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	if ( ! $back ) {
		return '<h2>Constituents\' scores</h2><p class="muted">No letter campaign is open.</p>';
	}
	$scales = array();
	$labels = array();
	foreach ( $back['bars'] as $b ) {
		$scales[ $b['key'] ] = $b['scale'] ?? '0-1';
		$labels[ $b['key'] ] = $b['label'] ?? $b['key'];
	}
	$s = blts_op_sender_scores( function_exists( 'blts_lg_cards' ) ? blts_lg_cards() : array(), $o, $scales, time(), 10, BLTS_OP_MIN_LETTERS );
	$h = '<h2>Constituents\' scores: last 10 days</h2><p class="muted">The average of the six bars constituents put on their confirmed letters to this office (' . esc_html( $back['ltr'] ?? '' ) . '), on a 0 to 10 scale. <b>n = ' . (int) $s['n'] . ' letter' . ( 1 === $s['n'] ? '' : 's' ) . '</b>.</p>';
	if ( ! $s['show'] ) {
		return $h . '<p>The bars show once ' . (int) BLTS_OP_MIN_LETTERS . ' confirmed letters arrive in 10 days, so a few letters can\'t swing them.</p>';
	}
	foreach ( $s['avg'] as $k => $v ) {
		if ( null === $v ) {
			continue;
		}
		$spark = '';
		foreach ( $s['days'][ $k ] as $d ) {
			$spark .= '<span style="height:' . ( null === $d ? 0 : (int) round( $d * 10 ) ) . '%" title="' . esc_attr( null === $d ? 'no letters' : (string) $d ) . '"></span>';
		}
		$h .= '<div class="op-bar"><div class="op-bt"><span>' . esc_html( $labels[ $k ] ) . '</span><b>' . esc_html( (string) $v ) . ' / 10</b></div><div class="op-track"><i style="width:' . (int) round( $v * 10 ) . '%"></i></div><div class="op-spark" aria-label="Daily average, oldest first">' . $spark . '</div></div>';
	}
	return $h . '<p class="muted">Small bars under each line: the daily average, oldest day on the left. A blank day had no letters.</p>';
}

function blts_op_letters( $o ) {
	$counts = blts_op_letter_counts( function_exists( 'blts_lg_cards' ) ? blts_lg_cards() : array(), $o, time() );
	$h      = '<h2>Letters to this office</h2>' . apply_filters( 'blts_op_letters_top', '', $o ); // 0.80.0: registry counts
	if ( ! $counts ) {
		return $h . '<p class="muted">No letters logged to this office yet.</p>';
	}
	$back = function_exists( 'blts_lp_back' ) ? blts_lp_back() : null;
	$h   .= '<table class="op-t"><tr><th>Campaign</th><th>Logged</th><th>Confirmed</th><th>Last 10 days</th></tr>';
	foreach ( $counts as $k => $c ) {
		$name = $back && $k === ( $back['id'] ?? '' ) ? ( $back['ltr'] ?? '' ) . ' ' . ( $back['title'] ?? '' ) : ( 'other' === $k ? 'Other letters' : $k );
		$h   .= '<tr><td>' . esc_html( $name ) . '</td><td>' . (int) $c['sent'] . '</td><td>' . (int) $c['confirmed'] . '</td><td>' . (int) $c['recent'] . '</td></tr>';
	}
	return $h . '</table><p class="muted">Counts only. Senders are never named here.</p>';
}

function blts_op_record( $o ) {
	$rows = '';
	foreach ( blts_op_bills() as $b ) {
		$code = (string) ( $b['votes'][ $o['id'] ] ?? '' );
		if ( '' === $code ) {
			continue;
		}
		$link  = blts_op_link( $b['link'] ?? '', array( 'congress.gov' ) );
		$rows .= '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $b['num'] ) . '</a>' : esc_html( $b['num'] ) ) . '</td><td>' . esc_html( $b['title'] ?? '' ) . '</td><td>' . blts_op_vote_html( $code ) . '</td></tr>';
	}
	$bio = preg_match( '/^[A-Z]\d{6}$/', (string) ( $o['bioguide'] ?? '' ) ) ? 'https://bioguide.congress.gov/search/bio/' . $o['bioguide'] : '';
	return '<h2>Record</h2><p class="muted">Sponsorships, cosponsorships and votes on the bills we track. Each links to the official record.</p>'
		. ( '' !== $rows ? '<table class="op-t"><tr><th>Bill</th><th>Title</th><th>This office</th></tr>' . $rows . '</table>' : '<p>No recorded positions on the bills we track yet.</p>' )
		. '<p class="muted">Full record: <a href="https://www.congress.gov/members" target="_blank" rel="noopener">congress.gov members</a>' . ( $bio ? ' &middot; <a href="' . esc_url( $bio ) . '" target="_blank" rel="noopener">official biography</a>' : '' ) . ' &middot; roll calls: <a href="https://clerk.house.gov/Votes" target="_blank" rel="noopener">House Clerk</a>, <a href="https://www.senate.gov/legislative/votes_new.htm" target="_blank" rel="noopener">Senate</a>.</p>';
}

function blts_op_replies( $o ) {
	$ok = '';
	foreach ( function_exists( 'blts_rp_all' ) ? blts_rp_all() : array() as $r ) {
		if ( 'confirmed' !== ( $r['st'] ?? '' ) || ! ( ( $r['oid'] ?? '' ) === $o['id'] || ( empty( $r['oid'] ) && blts_op_matches( $r['office'] ?? '', $o ) ) ) ) {
			continue;
		}
		$ok .= '<li><b>' . esc_html( gmdate( 'M j, Y', (int) $r['conf_t'] ) ) . ' (' . esc_html( $r['ltr'] ) . '):</b> ' . esc_html( blts_reply_positions()[ $r['position'] ] ?? '' )
			. ( ! empty( $r['press_ok'][0] ) ? ' &middot; <a href="' . esc_url( $r['press'] ) . '" target="_blank" rel="noopener">official press release</a>' : '' )
			. ( ! empty( $r['publish'] ) && '' !== (string) $r['text'] ? '<br><i>' . esc_html( wp_trim_words( $r['text'], 80 ) ) . '</i>' : '' ) . '</li>';
	}
	$press = blts_op_link( $o['press'] ?? '', BLTS_OP_GOV_HOSTS );
	return '<h2>Replies and press releases</h2>' . ( '' !== $ok ? '<ul>' . $ok . '</ul>' : '<p class="muted">No confirmed replies yet.</p>' )
		. '<p class="muted">Published only after the office confirmed by official email and by phone or a press release on its own site.' . ( $press ? ' We check <a href="' . esc_url( $press ) . '" target="_blank" rel="noopener">this office\'s press page</a>.' : '' ) . '</p>';
}

function blts_op_cands( $o ) {
	$list = blts_op_candidates( $o['candidates'] ?? array() );
	$h    = '<h2>Candidates for this seat' . ( ! empty( $o['next_election'] ) ? ': ' . esc_html( $o['next_election'] ) : '' ) . '</h2><p class="muted">Only people who have publicly said they are running or exploring a run. Each has a dated source. Every party is treated the same. No ratings until someone has a record.</p>';
	if ( ! $list ) {
		return $h . '<p>None listed yet.</p>';
	}
	$h .= '<table class="op-t"><tr><th>Name</th><th>Party</th><th>Status</th><th>Source</th></tr>';
	foreach ( $list as $c ) {
		$h .= '<tr><td>' . esc_html( $c['name'] ) . '</td><td>' . esc_html( $c['party'] ?? '' ) . '</td><td>' . esc_html( $c['status'] ) . '</td><td><a href="' . esc_url( $c['source'] ) . '" target="_blank" rel="noopener">' . esc_html( ( $c['source_label'] ?? 'Source' ) . ' (' . $c['date'] . ')' ) . '</a></td></tr>';
	}
	return $h . '</table>';
}

/** Members per county in the district (counts only, cached 6 hours). $counties: list of county names. */
function blts_op_county_counts( $o ) {
	$counties = array_values( array_filter( array_map( 'strval', (array) ( $o['counties'] ?? array() ) ) ) );
	if ( ! $counties || ! function_exists( 'blts_profile_field' ) || ! defined( 'BLTS_COUNTY_FIELD' ) ) {
		return array();
	}
	$key = 'blts_op_cc_' . $o['id'];
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		return $hit;
	}
	$out = array_fill_keys( $counties, 0 );
	$st  = strtoupper( (string) ( $o['state'] ?? '' ) );
	foreach ( get_users( array( 'fields' => 'ID', 'number' => 20000 ) ) as $uid ) {
		list( $county, $state ) = function_exists( 'blts_split_county_state' ) ? blts_split_county_state( blts_profile_field( BLTS_COUNTY_FIELD, $uid ) ) : array( '', '' );
		$county = preg_replace( '/\s+county$/i', '', trim( (string) $county ) );
		foreach ( $counties as $c ) {
			if ( $state === $st && 0 === strcasecmp( $county, preg_replace( '/\s+county$/i', '', $c ) ) ) {
				$out[ $c ]++;
			}
		}
	}
	set_transient( $key, $out, 6 * HOUR_IN_SECONDS );
	return $out;
}

function blts_op_map( $o ) {
	$img    = blts_op_link( $o['map'] ?? '', array( 'raw.githubusercontent.com', 'census.gov', 'blueprintliberty.com' ) );
	$counts = blts_op_county_counts( $o );
	$h      = '<h2>District map</h2>' . ( $img ? '<p><img src="' . esc_url( $img ) . '" alt="Map of ' . esc_attr( blts_op_label( $o ) ) . '\'s district" style="max-width:100%;border:1px solid #dcdfe5;border-radius:6px"></p>' : '<p class="muted">Map not added yet.</p>' );
	if ( $counts ) {
		arsort( $counts );
		$h .= '<h3>Members by county</h3><table class="op-t"><tr><th>County</th><th>Team members</th></tr>';
		foreach ( $counts as $c => $n ) {
			$h .= '<tr><td>' . esc_html( $c ) . '</td><td>' . (int) $n . '</td></tr>';
		}
		$h .= '</table><p class="muted">Counts only, at the county level, from members\' own My Districts.</p>';
	}
	return $h;
}

function blts_op_watch( $o ) {
	$rows = '';
	foreach ( (array) ( $o['watch'] ?? array() ) as $w ) {
		$src = blts_op_link( $w['source'] ?? '', array( 'house.gov', 'senate.gov', 'congress.gov' ) );
		if ( empty( $w['date'] ) || empty( $w['what'] ) || ! $src ) {
			continue; // official sources only
		}
		$rows .= '<li><b>' . esc_html( $w['date'] ) . ':</b> ' . esc_html( $w['what'] ) . ' <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">source</a></li>';
	}
	return blts_op_cover_html( $o['id'] ) . '<h2>Watch log (Eagle Eyes)</h2>' . ( '' !== $rows ? '<ul>' . $rows . '</ul>' : '<p class="muted">Nothing logged yet.</p>' ) . '<p class="muted">Town halls, hearings and public events, from official sources only.</p>'
		. ( function_exists( 'blts_wr_form' ) ? blts_wr_form( $o['id'] ) : '' );
}

function blts_op_money( $o ) {
	$fec = blts_op_link( $o['fec'] ?? '', array( 'fec.gov' ) );
	return '<h2>Money</h2><p>Campaign finance is filed with the Federal Election Commission. We link to it; we don\'t copy it.</p>'
		. '<p>' . ( $fec ? '<a class="op-btn" href="' . esc_url( $fec ) . '" target="_blank" rel="noopener">Open this office holder\'s FEC page</a>' : '<a href="https://www.fec.gov/data/candidates/" target="_blank" rel="noopener">Search candidates on fec.gov</a>' ) . '</p>';
}

/* ---------- Look and behaviour ---------- */

function blts_op_css() {
	return '<style>.op{background:#fff;border:1px solid #dcdfe5;border-radius:6px;overflow:hidden;color:#111}.op-hd{background:#1B2A4A;color:#fff;display:flex;gap:16px;padding:16px;border-bottom:4px solid #D4A017;align-items:center;flex-wrap:wrap}'
		. '.op-photo{width:96px;height:120px;object-fit:cover;border:2px solid #D4A017;background:#2c3d63;flex:none}.op-nophoto{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;text-align:center;font-size:11px;color:#cfd6e4;padding:6px;position:relative}.op-fig{margin:0;flex:none;display:flex;flex-direction:column;align-items:center;gap:4px;position:relative;max-width:140px}.op-ph-by{font-size:10.5px;color:#cfd6e4;max-width:120px;text-align:center;line-height:1.25}.op-ph-a{color:#F3D98B;font-weight:700;text-decoration:underline}.op-ph-help summary{cursor:pointer;border:1px solid #D4A017;border-radius:4px;padding:1px 8px;color:#fff;list-style:none}.op-ph-help summary::-webkit-details-marker{display:none}.op-ph-help[open]>div{position:absolute;left:0;top:100%;margin-top:6px;z-index:5;width:300px;background:#fff;color:#1B2A4A;border:2px solid #D4A017;border-radius:6px;padding:10px 12px;text-align:left;font-size:13px;box-shadow:0 4px 14px rgba(0,0,0,.25)}.op-ph-help label{display:block;font-weight:700;margin-top:6px}.op-ph-help input{width:100%;box-sizing:border-box;padding:5px 6px;border:1px solid #9aa6bd;border-radius:4px;font-size:13px}.op-ph-help .op-btn{margin-top:8px}.op-ph-m{font-weight:700;margin:0 0 6px}.op-ph-w{font-size:10.5px;color:#F3D98B}.op-pend{position:relative;width:96px;height:120px}.op-unv{position:absolute;left:0;right:0;bottom:0;background:#F3D98B;color:#1B2A4A;font-size:10px;font-weight:700;text-align:center;padding:2px 0}.op-ph-help ol{margin:6px 0 6px 18px;padding:0}.op-ph-help a{color:#1B2A4A;text-decoration:underline}.op-ph-n{font-size:12px;color:#4a5570}'
		. '.op-k{color:#D4A017;font:700 11px Arial,sans-serif;letter-spacing:.12em;text-transform:uppercase}.op-hd h1{color:#fff;margin:4px 0;font:700 26px Georgia,"Times New Roman",serif}.op-sub{color:#dfe5ef;font-size:14px}.op-pills{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}.op-pill{border:1px solid #6d7ea3;border-radius:12px;padding:2px 9px;font-size:12px;color:#fff}'
		. '.op-tabs{display:flex;overflow-x:auto;border-bottom:1px solid #dcdfe5;background:#fff}.op-tabs button{flex:none;border:0;background:none;padding:11px 13px;font:600 14px Arial,sans-serif;color:#555;cursor:pointer;border-bottom:3px solid transparent;border-radius:0}.op-tabs button.on{color:#1B2A4A;border-bottom-color:#D4A017}'
		. '.op-pane{display:none;padding:16px}.op-pane.on{display:block}.op-pane h2{font:700 19px Georgia,serif;color:#1B2A4A;margin:0 0 8px}.op-pane h3{font:700 16px Georgia,serif;color:#1B2A4A;margin:14px 0 6px}.op .muted{color:#555;font-size:13px}'
		. '.op-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}.op-box{border:1px solid #dcdfe5;border-radius:6px;padding:10px}.op-box ul{padding-left:18px;margin:6px 0}'
		. '.op-t{width:100%;border-collapse:collapse;font-size:14px}.op .op-t th,.op .op-t td{background:#fff;color:#111;padding:7px 6px;border-bottom:1px solid #dcdfe5;text-align:left;vertical-align:middle}.op .op-t th{font-size:12px;color:#555;text-transform:uppercase;background:#eef1f6}.op-click{cursor:pointer}.op .op-t tr.op-click:hover td,.op .op-t tr.op-click:focus td{background:#eef1f6}.op .op-t tr.op-click:focus{outline:2px solid #D4A017}.op-bn{font-weight:700;color:#1B2A4A;white-space:nowrap}'
		. '.op-cell{min-width:58px}.op-mini{height:8px;background:#e3e7ee;border-radius:4px;overflow:hidden;margin-top:3px}.op-mini i{display:block;height:100%;background:#1B2A4A}.op-vote{font-weight:700;white-space:nowrap}'
		. '.op-bar{margin:10px 0}.op-bt{display:flex;justify-content:space-between;font-size:14px}.op-track{height:14px;background:#e3e7ee;border-radius:7px;margin-top:4px;overflow:hidden}.op-track i{display:block;height:100%;background:#1B2A4A}.op-spark{display:flex;gap:3px;align-items:flex-end;height:34px;margin-top:4px}.op-spark span{flex:1;background:#8a97b5;border-radius:2px 2px 0 0;min-height:1px}'
		. '.op-steps{display:flex;flex-wrap:wrap;margin:10px 0}.op-step{flex:1 1 110px;text-align:center;font-size:12px;padding:6px 2px}.op-d{width:18px;height:18px;margin:0 auto 4px;transform:rotate(45deg);border:2px solid #1B2A4A;background:#fff}.op-step.done .op-d{background:#1B2A4A}.op-step.now .op-d{background:#D4A017}.op-step.now{font-weight:700}.op-w{display:block;font-size:11px;color:#555}'
		. '.op-btn{display:inline-block;background:#1B2A4A;color:#fff;border:0;border-radius:3px;padding:9px 16px;font:600 14px Arial,sans-serif;cursor:pointer;text-decoration:none}.op-ghost{background:#DCE7F5;color:#1B2A4A;border:1px solid #1B2A4A;margin-bottom:10px}.op-ghost:hover,.op-ghost:focus{background:#C3D5EE}'
		. '.op-foot{border-top:1px solid #dcdfe5;padding:10px 16px;font-size:12px;color:#555;display:flex;flex-wrap:wrap;gap:8px 16px}.op-credit{margin-left:auto;font-style:italic;text-align:right}.op-cov{border:1px solid #dcdfe5;border-radius:6px;padding:10px 12px;margin:0 0 14px;background:#f7f8fb}.op-cov b{font-size:17px}.op-form label{display:block;font-weight:600;margin:10px 0 3px}.op-form input,.op-form select,.op-form textarea{width:100%;box-sizing:border-box;padding:7px;border:1px solid #b9c0cc;border-radius:3px;font:14px Arial,sans-serif}@media (max-width:640px){.op-hd h1{font-size:21px}}</style>';
}

/** Tabs and bill pages by URL hash (#reply, #glance, #bill-hr25), no reloads. No ampersands or closing script tags in here. */
function blts_op_js() {
	return '<script>(function(){var tabs=document.getElementById("op-tabs");if(!tabs)return;'
		. 'function $(i){return document.getElementById(i)}'
		. 'function bill(id){var l=$("op-glance-list");if(!l)return;var ps=document.querySelectorAll(".op-bill"),f=null;for(var i=0;i<ps.length;i++){var on=ps[i].id==="op-bill-"+id;ps[i].hidden=!on;if(on)f=ps[i]}l.hidden=!!f}'
		. 'function go(k,b){var ok=false;[].forEach.call(tabs.children,function(t){var on=t.getAttribute("data-k")===k;t.classList.toggle("on",on);if(on)ok=true});if(!ok)return go("overview");'
		. '[].forEach.call(document.querySelectorAll(".op-pane"),function(p){p.classList.toggle("on",p.id==="op-"+k)});if(k==="glance")bill(b||"");'
		. 'if(history.replaceState)history.replaceState(null,"",location.pathname+location.search+"#"+(b?"bill-"+b:k))}'
		. 'tabs.addEventListener("click",function(e){var k=e.target.getAttribute("data-k");if(k)go(k)});'
		. 'document.addEventListener("click",function(e){var r=e.target.closest?e.target.closest(".op-click"):null;if(r){go("glance",r.getAttribute("data-bill"));window.scrollTo(0,tabs.offsetTop)}if(e.target.getAttribute("data-back"))go("glance")});'
		. 'document.addEventListener("keydown",function(e){if(e.key==="Enter"&&e.target.classList&&e.target.classList.contains("op-click"))go("glance",e.target.getAttribute("data-bill"))});'
		. 'var h=location.hash.slice(1);if(h.indexOf("bill-")===0)go("glance",h.slice(5));else go(h||"overview")})();</script>';
}

/**
 * 0.82.1 / 0.82.4: an empty portrait box. "Find the portrait" opens a small panel: open the official page, paste the
 * image address, Submit. The site files an Office update in Team America signed with the member's call sign and team;
 * a different member verifies it, and both are credited under the portrait (James, 2027-01-01).
 */
function blts_op_nophoto( $id, $o ) {
	$src  = blts_op_photo_source( $o );
	$pend = blts_ou_pending( $id );
	$note = array( 'ok' => '&#10004; Sent. It shows here as unverified until a different team member checks it.', 'ver' => '&#10004; Thank you. Your check was sent; the photo goes live after the team merges it.', 'bad' => 'That link isn\'t an official portrait. Copy the image address of the photo itself (it ends in .jpg or .png).', 'fail' => 'It couldn\'t be sent just now. Please try again later.', 'self' => 'A different member must check it. You sent this one.' )[ sanitize_key( $_GET['ou'] ?? '' ) ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $pend ) {
		$uid  = get_current_user_id();
		$mine = $uid && blts_ou_is_filer( $uid, $pend );
		$h    = '<figure class="op-fig"><div class="op-pend"><img class="op-photo" src="' . esc_url( $pend['url'] ) . '" alt="Portrait sent for ' . esc_attr( $o['name'] ?? '' ) . ', not checked yet"><span class="op-unv">&#9888; UNVERIFIED</span></div>'
			. '<figcaption class="op-ph-by">Found by ' . esc_html( $pend['cs'] ) . '</figcaption>';
		if ( $pend['verified'] ) {
			$h .= '<span class="op-ph-w">&#10004; Checked. Live after the team merges it.</span>';
		} elseif ( $mine ) {
			$h .= '<span class="op-ph-w">You sent this. Another team member checks it.</span>';
		} elseif ( $uid && blts_ou_can_check( $uid ) ) {
			$h .= '<details class="op-ph-help" id="portrait"><summary>Click here to verify</summary><div>'
				. '<ol><li><a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">Open the official page</a> (new tab).</li><li>Is it the same person and photo as here?</li></ol>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_ou_verify', '_wpnonce', true, false )
				. '<input type="hidden" name="action" value="blts_ou_verify"><input type="hidden" name="seat" value="' . esc_attr( $id ) . '">'
				. '<button type="submit" class="op-btn">Yes, it matches: verify</button></form>'
				. '<p class="op-ph-n">You\'ll be credited as the checker under the portrait. If it doesn\'t match, don\'t verify; tell the team.</p></div></details>';
		} elseif ( ! $uid ) {
			$h .= '<span class="op-ph-w"><a class="op-ph-a" href="' . esc_url( wp_login_url( blts_op_url( $id ) . '#portrait' ) ) . '">Sign in</a> to check it.</span>';
		}
		return $h . ( '' !== $note ? '<span class="op-ph-w">' . $note . '</span>' : '' ) . '</figure>';
	}
	$h = '<div class="op-photo op-nophoto"><span>Official portrait not added yet</span>';
	$h .= '<details class="op-ph-help" id="portrait"' . ( '' !== $note ? ' open' : '' ) . '><summary>Find the portrait</summary><div>';
	if ( '' !== $note ) {
		$h .= '<p class="op-ph-m">' . $note . '</p>';
	}
	$h .= '<ol><li><a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">Open the official page</a> (it opens in a new tab).</li>'
		. '<li>Right-click the photo and choose <i>Copy image address</i>.</li><li>Paste it here and press Submit.</li></ol>';
	if ( ! is_user_logged_in() ) {
		return $h . '<p class="op-ph-n"><a href="' . esc_url( wp_login_url( blts_op_url( $id ) . '#portrait' ) ) . '">Sign in</a> to add it. Members get credit for what they find.</p></div></details></div>';
	}
	$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_ou_photo', '_wpnonce', true, false )
		. '<input type="hidden" name="action" value="blts_ou_photo"><input type="hidden" name="seat" value="' . esc_attr( $id ) . '">'
		. '<label for="ou-url">Image address</label><input id="ou-url" name="url" type="url" required placeholder="https://bioguide.congress.gov/photo/....jpg">'
		. '<label for="ou-team">Your team</label><input id="ou-team" name="team" maxlength="60" value="Team America">'
		. '<button type="submit" class="op-btn">Submit</button></form>'
		. '<p class="op-ph-n">It shows here as unverified until a different team member checks it. You and the checker are both credited under the portrait.</p></div></details></div>';
	return $h;
}

/** Open portrait updates in Team America, by seat (the source of truth), cached 5 minutes. */
function blts_ou_pending( $seat ) {
	$all = get_transient( 'blts_watch_ou' );
	if ( ! is_array( $all ) ) {
		$all = array();
		$r   = blts_vote_api( 'GET', '/repos/' . ( defined( 'BLTS_WR_REPO' ) ? BLTS_WR_REPO : 'RuntimeRepublic/Team-America' ) . '/issues?labels=office-update&state=open&per_page=50' );
		foreach ( (array) ( $r['data'] ?? array() ) as $i ) {
			if ( ! empty( $i['pull_request'] ) ) {
				continue;
			}
			$f = blts_ou_parse( (string) ( $i['body'] ?? '' ) );
			if ( 'Official portrait' !== $f['what'] || array() !== blts_ou_photo_problems( $f['value'] ) || isset( $all[ $f['seat'] ] ) ) {
				continue;
			}
			$labels               = array_map( function ( $l ) { return (string) ( $l['name'] ?? '' ); }, (array) ( $i['labels'] ?? array() ) );
			$all[ $f['seat'] ]    = array( 'n' => (int) $i['number'], 'url' => $f['value'], 'cs' => $f['callsign'], 'login' => $f['login'], 'verified' => in_array( 'verified', $labels, true ) );
		}
		set_transient( 'blts_watch_ou', $all, 200 === (int) ( $r['code'] ?? 0 ) ? 5 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS );
	}
	return $all[ $seat ] ?? null;
}

function blts_ou_is_filer( $uid, $pend ) {
	$cs    = function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : '';
	$login = ( function_exists( 'xprofile_get_field_data' ) && function_exists( 'blts_github_login' ) ) ? (string) blts_github_login( (string) xprofile_get_field_data( BLTS_FIELD_NAME, $uid ) ) : '';
	return ( '' !== $cs && 0 === strcasecmp( $cs, (string) $pend['cs'] ) ) || ( '' !== $login && '' !== $pend['login'] && 0 === strcasecmp( $login, (string) $pend['login'] ) );
}

/** Who may check a portrait on the site: a member of any team group (or a site admin). */
function blts_ou_can_check( $uid ) {
	if ( user_can( $uid, 'manage_options' ) ) {
		return true;
	}
	if ( ! function_exists( 'groups_is_user_member' ) || ! function_exists( 'groups_get_id' ) ) {
		return false;
	}
	foreach ( array_keys( blts_teams() ) as $slug ) {
		$gid = (int) groups_get_id( $slug );
		if ( $gid && groups_is_user_member( $uid, $gid ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'admin_post_blts_ou_verify', function () {
	if ( ! is_user_logged_in() || ! check_admin_referer( 'blts_ou_verify' ) ) {
		wp_die( 'Please sign in.' );
	}
	$uid  = get_current_user_id();
	$seat = sanitize_key( wp_unslash( $_POST['seat'] ?? '' ) );
	$back = blts_op_url( $seat );
	delete_transient( 'blts_watch_ou' );
	$pend = blts_ou_pending( $seat );
	if ( ! $pend || $pend['verified'] || ! blts_ou_can_check( $uid ) ) {
		wp_safe_redirect( $back . '#portrait' );
		exit;
	}
	if ( blts_ou_is_filer( $uid, $pend ) ) {
		wp_safe_redirect( add_query_arg( 'ou', 'self', $back ) . '#portrait' );
		exit;
	}
	$cs    = function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : '';
	$cs    = preg_match( '/^[A-Za-z0-9]{3,20}$/', $cs ) ? $cs : 'Member' . $uid;
	$login = ( function_exists( 'xprofile_get_field_data' ) && function_exists( 'blts_github_login' ) ) ? (string) blts_github_login( (string) xprofile_get_field_data( BLTS_FIELD_NAME, $uid ) ) : '';
	$r     = blts_vote_api( 'POST', '/repos/' . ( defined( 'BLTS_WR_REPO' ) ? BLTS_WR_REPO : 'RuntimeRepublic/Team-America' ) . '/issues/' . (int) $pend['n'] . '/comments', array( 'body' => blts_ou_verify_body( $cs, $login ) ) );
	delete_transient( 'blts_watch_ou' );
	wp_safe_redirect( add_query_arg( 'ou', 201 === (int) $r['code'] ? 'ver' : 'fail', $back ) . '#portrait' );
	exit;
} );

add_action( 'admin_post_blts_ou_photo', function () {
	if ( ! is_user_logged_in() || ! check_admin_referer( 'blts_ou_photo' ) ) {
		wp_die( 'Please sign in.' );
	}
	$uid  = get_current_user_id();
	$seat = sanitize_key( wp_unslash( $_POST['seat'] ?? '' ) );
	$url  = esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ?? '' ) ) );
	$team = sanitize_text_field( wp_unslash( $_POST['team'] ?? '' ) );
	$offs = blts_op_offices();
	if ( ! isset( $offs[ $seat ] ) ) {
		wp_safe_redirect( home_url( '/office/' ) );
		exit;
	}
	$back = blts_op_url( $seat );
	if ( blts_ou_photo_problems( $url ) ) {
		wp_safe_redirect( add_query_arg( 'ou', 'bad', $back ) . '#portrait' );
		exit;
	}
	$cs    = function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : '';
	$cs    = preg_match( '/^[A-Za-z0-9]{3,20}$/', $cs ) ? $cs : 'Member' . $uid;
	$login = ( function_exists( 'xprofile_get_field_data' ) && function_exists( 'blts_github_login' ) ) ? (string) blts_github_login( (string) xprofile_get_field_data( BLTS_FIELD_NAME, $uid ) ) : '';
	$r     = blts_vote_api( 'POST', '/repos/' . ( defined( 'BLTS_WR_REPO' ) ? BLTS_WR_REPO : 'RuntimeRepublic/Team-America' ) . '/issues', array(
		'title'  => 'OFFICE: ' . $seat . ' Official portrait',
		'body'   => blts_ou_photo_body( $seat, $url, blts_op_photo_source( $offs[ $seat ] ), $cs, $team, $login ),
		'labels' => array( 'office-update', 'unverified' ),
	) );
	if ( 201 !== (int) $r['code'] ) {
		wp_safe_redirect( add_query_arg( 'ou', 'fail', $back ) . '#portrait' );
		exit;
	}
	delete_transient( 'blts_watch_ou' ); // show the new photo as unverified right away
	wp_safe_redirect( add_query_arg( 'ou', 'ok', $back ) . '#portrait' );
	exit;
} );

/** Where the official portrait lives: the member's bioguide page when the ID is on file, else bioguide search, else the office website. */
function blts_op_photo_source( $o ) {
	if ( preg_match( '/^[A-Z]\d{6}$/', (string) ( $o['bioguide'] ?? '' ) ) ) {
		return 'https://bioguide.congress.gov/search/bio/' . $o['bioguide'];
	}
	if ( in_array( (string) ( $o['chamber'] ?? '' ), array( 'house', 'senate' ), true ) ) {
		return 'https://bioguide.congress.gov/';
	}
	return ! empty( $o['website'] ) ? (string) $o['website'] : 'https://www.whitehouse.gov/';
}

/** 0.82.2: "Found by <call sign> · <team>" under a portrait (credit the finder, James, 2027-01-01). Call signs only. */
function blts_op_photo_credit( $o ) {
	$b = isset( $o['photo_by'] ) && is_array( $o['photo_by'] ) ? $o['photo_by'] : array();
	$m = preg_match( '/^[A-Za-z0-9]{3,20}$/', (string) ( $b['member'] ?? '' ) ) ? $b['member'] : '';
	if ( '' === $m ) {
		return '';
	}
	$t  = trim( (string) ( $b['team'] ?? '' ) );
	$v  = (string) ( $b['verified_by'] ?? '' );
	$vc = preg_match( '/^[A-Za-z0-9]{3,20}$/', (string) ( $b['checked_by'] ?? '' ) ) ? (string) $b['checked_by'] : ''; // checked on the site (call sign)
	if ( '' === $vc && '' !== $v && function_exists( 'blts_callsign_map' ) ) { // the checker's GitHub login, shown as their call sign
		foreach ( blts_callsign_map() as $lg => $c ) {
			if ( 0 === strcasecmp( (string) $lg, $v ) ) {
				$vc = (string) $c;
			}
		}
	}
	return '<figcaption class="op-ph-by">Found by ' . esc_html( $m ) . ( '' !== $t ? ' &middot; ' . esc_html( $t ) : '' ) . ( '' !== $vc ? '<br>Checked by ' . esc_html( $vc ) : '' ) . '</figcaption>';
}
