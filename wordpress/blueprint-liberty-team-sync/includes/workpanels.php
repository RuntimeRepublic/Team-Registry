<?php
/**
 * Work panels (0.71.0, James 2026-12-31 16:09): "Every menu choice that takes you to GitHub should be replaced with a
 * dashboard panel box of some kind. The rule should be: you don't have to go to GitHub; you can work from the website,
 * and almost everything should be doable from your Project Folder in Claude, ChatGPT, Grok, etc."
 *
 * /work/read/?r=<repo>&p=<path>   a file, folder or repo home from the RuntimeRepublic org, shown on this site
 * /work/list/?r=<repo>&l=<label>  open issues with one label (the weekly action vote shows its proposals ranked)
 *
 * Every panel ends with a "Use it in your AI project" box: one line to paste into a Claude, ChatGPT or Grok Project.
 * Menu links (header) to github.com/RuntimeRepublic are rewritten to panels on the server; footer and other menus by a
 * small script. Public repos only, read through the site's GitHub token (server side), cached 15 minutes.
 * Query strings hold only public repo, file and label names, never personal data.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_WK_ORG = 'RuntimeRepublic';

function blts_wk_url( $map ) {
	if ( ! $map ) {
		return '';
	}
	return 'read' === $map[0]
		? add_query_arg( array( 'r' => $map[1], 'p' => $map[2] ), home_url( '/work/read/' ) )
		: add_query_arg( array( 'r' => $map[1], 'l' => $map[2] ), home_url( '/work/list/' ) );
}

/** The site panel for a GitHub link, or the link unchanged. */
function blts_wk_panel_for( $url ) {
	$u = blts_wk_url( blts_wk_map( $url ) );
	return '' !== $u ? $u : $url;
}

/** GitHub API call (server side, token from wp-config via blts_vote_token), cached 15 minutes. $accept 'raw' returns a string. */
function blts_wk_api( $method, $path, $body = null, $accept = 'json' ) {
	$key = 'blts_wk_' . md5( $method . $path . wp_json_encode( $body ) . $accept );
	$hit = get_transient( $key );
	if ( false !== $hit ) {
		return $hit;
	}
	$headers = array( 'Accept' => 'raw' === $accept ? 'application/vnd.github.html' : 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' );
	if ( function_exists( 'blts_vote_token' ) && blts_vote_token() ) {
		$headers['Authorization'] = 'Bearer ' . blts_vote_token();
	}
	$args = array( 'method' => $method, 'timeout' => 15, 'headers' => $headers );
	if ( null !== $body ) {
		$args['body']                    = wp_json_encode( $body );
		$args['headers']['Content-Type'] = 'application/json';
	}
	$res  = wp_remote_request( 'https://api.github.com' . $path, $args );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	if ( 200 !== $code ) {
		return null;
	}
	$out = 'raw' === $accept ? (string) wp_remote_retrieve_body( $res ) : json_decode( wp_remote_retrieve_body( $res ), true );
	set_transient( $key, $out, 15 * MINUTE_IN_SECONDS );
	return $out;
}

/* ---------- Menu links ---------- */

add_filter( 'blts_header_kid_url', 'blts_wk_panel_for' );

/** Footer and other menus: rewrite github.com/RuntimeRepublic links to panels in the browser. No ampersand or closing script tag inside. */
add_action( 'wp_footer', function () {
	echo '<script>(function(){var B=' . wp_json_encode( home_url( '/work/' ) ) . ';'
		. 'function m(h){var r=/^https:\/\/github\.com\/RuntimeRepublic\/([A-Za-z0-9._-]+)(\/(blob|tree)\/[^\/]+\/([^?#]*))?\/?$/.exec(h);if(!r)return "";'
		. 'var u=new URL(B+"read/");u.searchParams.set("r",r[1]);u.searchParams.set("p",decodeURIComponent(r[4]||""));return u.href}'
		. 'document.querySelectorAll("footer a[href],nav a[href],.elementor-nav-menu a[href],.elementor-location-footer a[href]").forEach(function(a){var n=m(a.href);if(n){a.href=n;a.removeAttribute("target")}})})();</script>';
}, 99 );

/* ---------- Routing ---------- */

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^work/(read|list)$~', $path, $m ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- read-only public panels
	$repo = sanitize_text_field( wp_unslash( $_GET['r'] ?? '' ) );
	$arg  = sanitize_text_field( wp_unslash( 'read' === $m[1] ? ( $_GET['p'] ?? '' ) : ( $_GET['l'] ?? '' ) ) );
	// phpcs:enable
	$html = 'read' === $m[1] ? blts_wk_read_panel( $repo, $arg ) : blts_wk_list_panel( $repo, $arg );
	blts_virtual_page( ( '' !== $arg ? basename( $arg ) : $repo ) . ' – BluePrintLiberty.com' );
	get_header();
	echo blts_wk_css() . '<div class="wk">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped and kses-filtered parts
	get_footer();
	exit;
} );

/* ---------- Panels ---------- */

function blts_wk_crumbs( $repo, $path ) {
	$h   = '<p class="wk-crumbs"><a href="' . esc_url( blts_wk_url( array( 'read', $repo, '' ) ) ) . '">' . esc_html( $repo ) . '</a>';
	$acc = '';
	foreach ( array_filter( explode( '/', $path ) ) as $seg ) {
		$acc .= ( '' === $acc ? '' : '/' ) . $seg;
		$h   .= ' &rsaquo; <a href="' . esc_url( blts_wk_url( array( 'read', $repo, $acc ) ) ) . '">' . esc_html( $seg ) . '</a>';
	}
	return $h . '</p>';
}

function blts_wk_ai_box( $line ) {
	return '<div class="wk-ai"><b>Use it in your AI project</b><p class="wk-m">Paste this into your Claude, ChatGPT or Grok Project. You never have to open GitHub.</p>'
		. '<textarea readonly rows="3" onclick="this.select()">' . esc_textarea( $line ) . '</textarea>'
		. '<button type="button" onclick="var t=this.previousElementSibling;t.select();navigator.clipboard.writeText(t.value);this.textContent=\'Copied\'">Copy</button></div>';
}

/** Rewrite links inside rendered GitHub HTML so they open as panels; drop GitHub's anchor icons. */
function blts_wk_fix_links( $html, $repo, $path ) {
	$html = preg_replace( '~<a[^>]*class="anchor"[^>]*>.*?</a>~s', '', $html );
	return preg_replace_callback( '~href="([^"]*)"~', function ( $m ) use ( $repo, $path ) {
		$gh = blts_wk_resolve( $m[1], $repo, $path );
		if ( '' === $gh ) {
			return $m[0];
		}
		return 'href="' . esc_url( blts_wk_panel_for( $gh ) ) . '"';
	}, $html );
}

function blts_wk_read_panel( $repo, $path ) {
	$c = blts_wk_clean( $repo, $path );
	if ( ! $c ) {
		return '<div class="wk-card"><h1>Not found</h1><p>That file name isn\'t allowed.</p></div>';
	}
	list( $repo, $path ) = $c;
	$api  = '/repos/' . BLTS_WK_ORG . '/' . rawurlencode( $repo ) . '/contents' . ( '' !== $path ? '/' . str_replace( '%2F', '/', rawurlencode( $path ) ) : '' ) . '?ref=main';
	$meta = blts_wk_api( 'GET', $api );
	$h    = blts_wk_crumbs( $repo, $path );
	if ( ! is_array( $meta ) ) {
		return $h . '<div class="wk-card"><h1>' . esc_html( '' !== $path ? basename( $path ) : $repo ) . '</h1><p>This file couldn\'t be loaded just now. Please try again in a few minutes.</p></div>';
	}
	$raw_url = 'https://raw.githubusercontent.com/' . BLTS_WK_ORG . '/' . $repo . '/main/' . $path;
	if ( isset( $meta[0] ) || array() === $meta ) { // a folder
		$list   = '';
		$readme = '';
		foreach ( $meta as $it ) {
			$icon  = 'dir' === ( $it['type'] ?? '' ) ? '&#128193;' : '&#128196;';
			$list .= '<li>' . $icon . ' <a href="' . esc_url( blts_wk_url( array( 'read', $repo, (string) $it['path'] ) ) ) . '">' . esc_html( $it['name'] ) . '</a></li>';
			if ( preg_match( '/^readme\.md$/i', (string) $it['name'] ) ) {
				$readme = (string) $it['path'];
			}
		}
		$body = '';
		if ( '' !== $readme ) {
			$r    = blts_wk_api( 'GET', '/repos/' . BLTS_WK_ORG . '/' . rawurlencode( $repo ) . '/contents/' . str_replace( '%2F', '/', rawurlencode( $readme ) ) . '?ref=main', null, 'raw' );
			$body = is_string( $r ) ? '<div class="wk-doc">' . wp_kses_post( blts_wk_fix_links( $r, $repo, $readme ) ) . '</div>' : '';
		}
		return $h . '<div class="wk-card">' . ( false === stripos( $body, '<h1' ) ? '<h1>' . esc_html( '' !== $path ? basename( $path ) : $repo ) . '</h1>' : '' ) . $body
			. '<details class="wk-files"' . ( '' === $body ? ' open' : '' ) . '><summary>Files in this folder (' . count( $meta ) . ')</summary><ul>' . $list . '</ul></details></div>'
			. blts_wk_ai_box( 'Read the folder https://github.com/' . BLTS_WK_ORG . '/' . $repo . ( '' !== $path ? '/tree/main/' . $path : '' ) . ' and its README. Explain what it is for and lead me one step at a time.' );
	}
	$name = (string) ( $meta['name'] ?? basename( $path ) );
	if ( preg_match( '/\.(md|markdown|txt)$/i', $name ) ) {
		$r   = blts_wk_api( 'GET', $api, null, 'raw' );
		$doc = is_string( $r ) ? wp_kses_post( blts_wk_fix_links( $r, $repo, $path ) ) : '<p>Couldn\'t load the text.</p>';
	} elseif ( preg_match( '/\.(json|csv|yml|yaml)$/i', $name ) && ! empty( $meta['content'] ) ) {
		$doc = '<pre class="wk-pre">' . esc_html( substr( (string) base64_decode( str_replace( "\n", '', (string) $meta['content'] ) ), 0, 20000 ) ) . '</pre>';
	} else {
		$doc = '<p>This kind of file isn\'t shown here. Your AI project can read it from the link below.</p>';
	}
	return $h . '<div class="wk-card">' . ( false === stripos( $doc, '<h1' ) ? '<h1>' . esc_html( $name ) . '</h1>' : '' ) . '<div class="wk-doc">' . $doc . '</div></div>'
		. blts_wk_ai_box( 'Read ' . $raw_url . ' and follow the AI Guide in it if it has one. Lead me one step at a time.' );
}

function blts_wk_list_panel( $repo, $label ) {
	$c = blts_wk_clean( $repo, '' );
	$label = preg_replace( '/[^A-Za-z0-9 ._-]/', '', (string) $label );
	if ( ! $c || '' === $label ) {
		return '<div class="wk-card"><h1>Not found</h1></div>';
	}
	$repo   = $c[0];
	$issues = blts_wk_api( 'GET', '/repos/' . BLTS_WK_ORG . '/' . rawurlencode( $repo ) . '/issues?state=open&per_page=10&labels=' . rawurlencode( $label ) );
	$h      = '<p class="wk-crumbs"><a href="' . esc_url( blts_wk_url( array( 'read', $repo, '' ) ) ) . '">' . esc_html( $repo ) . '</a> &rsaquo; ' . esc_html( $label ) . '</p>';
	if ( ! is_array( $issues ) ) {
		return $h . '<div class="wk-card"><p>This list couldn\'t be loaded just now. Please try again in a few minutes.</p></div>';
	}
	$issues = array_values( array_filter( $issues, function ( $i ) {
		return empty( $i['pull_request'] );
	} ) );
	if ( 'action-vote' === $label ) {
		$h .= '<div class="wk-card"><h1>This week\'s team vote</h1>';
		if ( ! $issues ) {
			return $h . '<p>No vote is open right now. A new one opens every Friday evening.</p></div>';
		}
		$i    = $issues[0];
		$cms  = blts_wk_api( 'GET', '/repos/' . BLTS_WK_ORG . '/' . rawurlencode( $repo ) . '/issues/' . (int) $i['number'] . '/comments?per_page=100' );
		$acts = blts_wk_actions( is_array( $cms ) ? $cms : array() );
		$h   .= '<p class="wk-m">' . esc_html( $i['title'] ) . '. Proposals ranked by votes; the top 3 become this week\'s actions when the vote closes Friday at 6 PM Central.</p>';
		if ( $acts ) {
			$h .= '<ol class="wk-acts">';
			foreach ( $acts as $a ) {
				$h .= '<li><span class="wk-v">' . (int) $a['votes'] . ' vote' . ( 1 === $a['votes'] ? '' : 's' ) . '</span> ' . esc_html( $a['text'] ) . '</li>';
			}
			$h .= '</ol>';
		} else {
			$h .= '<p>No proposals yet this week.</p>';
		}
		$h .= '<p class="wk-m">Voting and proposing from this site are coming next. Until then your AI project can draft a proposal for you.</p></div>';
		return $h . blts_wk_ai_box( 'Read this week\'s Team America action vote at https://api.github.com/repos/' . BLTS_WK_ORG . '/' . $repo . '/issues/' . (int) $i['number'] . '/comments . List the proposals (comments starting "Action:") with their thumbs-up counts, then help me write one new proposal: one action, one sentence, with an official link.' );
	}
	$h .= '<div class="wk-card"><h1>' . esc_html( ucfirst( str_replace( '-', ' ', $label ) ) ) . '</h1>';
	if ( ! $issues ) {
		return $h . '<p>Nothing open right now.</p></div>';
	}
	$h .= '<ul class="wk-issues">';
	foreach ( $issues as $i ) {
		$h .= '<li><b>' . esc_html( $i['title'] ) . '</b> <span class="wk-m">' . esc_html( gmdate( 'M j', strtotime( (string) $i['created_at'] ) ) ) . ' &middot; ' . (int) $i['comments'] . ' comments</span><br><span class="wk-m">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $i['body'] ), 40 ) ) . '</span></li>';
	}
	return $h . '</ul></div>' . blts_wk_ai_box( 'Read the open ' . $label . ' issues at https://api.github.com/repos/' . BLTS_WK_ORG . '/' . $repo . '/issues?labels=' . rawurlencode( $label ) . ' and summarize them for me in plain language.' );
}

function blts_wk_css() {
	return '<style>.wk{max-width:900px;margin:20px auto;padding:0 14px;color:#111;font:16px/1.55 Arial,Helvetica,sans-serif}.wk-crumbs{font-size:14px;margin:0 0 8px}'
		. '.wk-card{background:#fff;border:1px solid #dcdfe5;border-top:5px solid #1B2A4A;border-radius:6px;padding:18px 20px;margin:0 0 14px}.wk-card h1{font:700 28px Georgia,serif;color:#1B2A4A;margin:0 0 10px}'
		. '.wk-doc h1,.wk-doc h2,.wk-doc h3{font-family:Georgia,serif;color:#1B2A4A}.wk-doc table{border-collapse:collapse}.wk-doc td,.wk-doc th{border:1px solid #dcdfe5;padding:4px 8px}.wk-doc pre,.wk-pre{background:#f5f6f8;padding:10px;overflow:auto;font-size:13px}'
		. '.wk-m{color:#555;font-size:14px}.wk-files ul{list-style:none;padding-left:4px}.wk-acts li{margin:6px 0}.wk-v{display:inline-block;min-width:70px;font-weight:700;color:#1B2A4A}.wk-issues li{margin:0 0 10px}'
		. '.wk-ai{background:#faf7ee;border:2px solid #D4A017;border-radius:6px;padding:14px 16px}.wk-ai textarea{width:100%;font:13px monospace}.wk-ai button{background:#1B2A4A;color:#fff;border:0;border-radius:4px;padding:7px 14px;font-weight:700;cursor:pointer}</style>';
}
