<?php
/**
 * NBBF control pages (0.76.0, James 2026-12-31: "when you click on a control document, it should take you to a page
 * similar in style to the front page, but focused on that document").
 *
 * /nbbf/          all 17 controls of the Node-Based Budget Framework as boxes
 * /nbbf/<code>/   one control (06, 00b): the question it answers, its sections as boxes, the full text,
 *                 stories tagged nbbf-<code>, all controls with this one marked, and the paste-into-your-AI box
 *
 * Source: RuntimeRepublic/NBBF-Control-Documents, controls/*.md (public), read on the server and cached an hour
 * (Run now clears blts_watch_* caches). The text is shown as written; nothing is rewritten.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_NB_REPO = 'RuntimeRepublic/NBBF-Control-Documents';

/** code => array( file, name ), in repo order. */
function blts_nb_list() {
	$c = get_transient( 'blts_watch_nb_list' );
	if ( is_array( $c ) && $c ) {
		return $c;
	}
	$out  = array();
	$list = function_exists( 'blts_gh_json' ) ? blts_gh_json( 'https://api.github.com/repos/' . BLTS_NB_REPO . '/contents/controls?ref=main' ) : null;
	foreach ( is_array( $list ) ? $list : array() as $f ) {
		$cn = blts_nb_code( (string) ( $f['name'] ?? '' ) );
		if ( $cn ) {
			$out[ $cn[0] ] = array( (string) $f['name'], $cn[1] );
		}
	}
	uksort( $out, function ( $a, $b ) {
		return strcmp( str_pad( $a, 3, ' ' ), str_pad( $b, 3, ' ' ) );
	} );
	set_transient( 'blts_watch_nb_list', $out, $out ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $out;
}

function blts_nb_text( $file ) {
	$key = 'blts_watch_nb_' . md5( $file );
	$c   = get_transient( $key );
	if ( is_string( $c ) && '' !== $c ) {
		return $c;
	}
	$r = wp_remote_get( 'https://raw.githubusercontent.com/' . BLTS_NB_REPO . '/main/controls/' . rawurlencode( $file ), array( 'timeout' => 15 ) );
	$t = ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) ? (string) wp_remote_retrieve_body( $r ) : '';
	set_transient( $key, $t, '' !== $t ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
	return $t;
}

function blts_nb_url( $code = '' ) {
	return home_url( '/nbbf/' . ( '' !== $code ? strtolower( $code ) . '/' : '' ) );
}

/** "WHAT COST AND VALUE ARE MEASURED?" => "What cost and value are measured?" (NBBF kept in capitals). */
function blts_nb_sentence( $q ) {
	$q = ucfirst( strtolower( (string) $q ) );
	return preg_replace( '/\bnbbf\b/', 'NBBF', $q );
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^nbbf(?:/([0-9]{2}[a-z]?))?$~', $path, $m ) ) {
		return;
	}
	$code = strtoupper( $m[1] ?? '' );
	$all  = blts_nb_list();
	if ( '' !== $code && ! isset( $all[ $code ] ) ) {
		return;
	}
	blts_virtual_page( ( '' !== $code ? 'NBBF ' . $code . ' ' . $all[ $code ][1] : 'NBBF: The Budget Rules' ) . ' – BluePrintLiberty.com' );
	get_header();
	echo blts_fp_css() . blts_nb_css() . '<div class="fp"><div class="fpw">' . ( '' !== $code ? blts_nb_page( $code, $all ) : blts_nb_index( $all ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	get_footer();
	exit;
} );

/** The 17 control boxes; $here marks the current one. */
function blts_nb_boxes( $all, $here = '' ) {
	$h = '';
	foreach ( $all as $code => $f ) {
		$h .= '<a href="' . esc_url( blts_nb_url( $code ) ) . '"' . ( $code === $here ? ' class="on" aria-current="page"' : '' ) . '><i>' . esc_html( $code ) . '</i>' . esc_html( $f[1] ) . '</a>';
	}
	return '<div class="fpten fpnb">' . $h . '</div>';
}

function blts_nb_index( $all ) {
	$h = '<div class="fphd"><div class="fpk">The Budget Rules &middot; Control documents</div><h1>Node-Based Budget Framework (NBBF)</h1>'
		. '<div class="fpsub"><span>How every dollar of government spending is scoped, reviewed, renewed or ended.</span><span>' . esc_html( count( $all ) . ' controls' ) . '</span></div></div>';
	if ( ! $all ) {
		return $h . '<div class="fpc"><p>The control documents couldn\'t be loaded just now. Please try again in a few minutes.</p></div>';
	}
	return $h . '<div class="fpc">' . blts_fp_head( 'All controls' ) . '<p class="fpm" style="margin:0 0 10px">Start with 00, the root. Every other control works under it.</p>' . blts_nb_boxes( $all ) . '</div>'
		. '<div class="fpc">' . ( function_exists( 'blts_wk_ai_box' ) ? blts_wk_ai_box( 'Read https://github.com/' . BLTS_NB_REPO . ' and its controls folder. Explain the Node-Based Budget Framework in plain language and lead me one step at a time.' ) : '' ) . '</div>'
		. blts_nb_foot();
}

function blts_nb_page( $code, $all ) {
	$file  = $all[ $code ][0];
	$text  = blts_nb_text( $file );
	$keys  = array_keys( $all );
	$pos   = array_search( $code, $keys, true );
	$prev  = false !== $pos && $pos > 0 ? $keys[ $pos - 1 ] : '';
	$next  = false !== $pos && $pos < count( $keys ) - 1 ? $keys[ $pos + 1 ] : '';
	$src   = 'https://github.com/' . BLTS_NB_REPO . '/blob/main/controls/' . rawurlencode( $file );
	if ( '' === $text ) {
		return '<div class="fphd"><div class="fpk">The Budget Rules &middot; NBBF ' . esc_html( $code ) . '</div><h1>' . esc_html( $all[ $code ][1] ) . '</h1></div><div class="fpc"><p>This control couldn\'t be loaded just now. Please try again in a few minutes.</p></div>' . blts_nb_foot();
	}
	list( $meta, $secs ) = blts_nb_parse( $text );
	$title = '' !== $meta['title'] ? $meta['title'] : $all[ $code ][1];

	$h = '<div class="fphd"><div class="fpk">The Budget Rules &middot; NBBF Control ' . esc_html( $code ) . '</div><h1>' . esc_html( $title ) . '</h1>'
		. '<div class="fpsub"><span>Node-Based Budget Framework</span><span>' . esc_html( trim( ( '' !== $meta['version'] ? 'Version ' . ltrim( $meta['version'], 'v' ) : '' ) . ( '' !== $meta['status'] ? ' · ' . ucfirst( $meta['status'] ) : '' ), ' ·' ) ) . '</span></div></div>';

	if ( '' !== $meta['question'] ) {
		$h .= '<div class="fpc"><div class="fpb fpwant"><span class="fpt">The question this control answers</span><b class="nbq">' . esc_html( blts_nb_sentence( $meta['question'] ) ) . '</b></div></div>';
	}

	// Sections as boxes (jump links), then the full text.
	$toc = '';
	foreach ( $secs as $s ) {
		$toc .= '<a class="fpb" href="#' . esc_attr( $s['id'] ) . '"><b>' . esc_html( $s['title'] ) . '</b></a>';
	}
	$h .= '<div class="fpc">' . blts_fp_head( 'In this control' ) . '<div class="fpg nbtoc">' . $toc . '</div></div>';
	$body = '';
	foreach ( $secs as $s ) {
		$body .= '<section id="' . esc_attr( $s['id'] ) . '" class="nbsec"><h3>' . esc_html( $s['title'] ) . '</h3>' . $s['html'] . '<p class="nbtop"><a href="#top">Back to top</a></p></section>'; // html escaped in blts_nb_parse
	}
	$h .= '<div class="fpc nbdoc" id="top">' . blts_fp_head( 'The full text', $src, 'Source' ) . $body . '</div>';

	// Stories tagged nbbf-06.
	$stories = function_exists( 'blts_fp_tag_posts' ) ? blts_fp_tag_posts( 'nbbf-' . strtolower( $code ), 4 ) : array();
	if ( $stories ) {
		$h .= '<div class="fpc">' . blts_fp_head( 'Stories about this control' ) . '<div class="fpg">';
		foreach ( $stories as $pid ) {
			$h .= blts_fp_box( $pid );
		}
		$h .= '</div></div>';
	}

	// Prev / next and all controls.
	$h .= '<div class="fpc nbnav">' . ( '' !== $prev ? '<a class="fpbtn fpbtn2" href="' . esc_url( blts_nb_url( $prev ) ) . '">&lsaquo; ' . esc_html( $prev . ' ' . $all[ $prev ][1] ) . '</a>' : '<span></span>' )
		. ( '' !== $next ? '<a class="fpbtn fpbtn2" href="' . esc_url( blts_nb_url( $next ) ) . '">' . esc_html( $next . ' ' . $all[ $next ][1] ) . ' &rsaquo;</a>' : '' ) . '</div>';
	$h .= '<div class="fpc">' . blts_fp_head( 'All NBBF controls', blts_nb_url(), 'Overview' ) . blts_nb_boxes( $all, $code ) . '</div>';
	$h .= '<div class="fpc">' . ( function_exists( 'blts_wk_ai_box' ) ? blts_wk_ai_box( 'Read https://raw.githubusercontent.com/' . BLTS_NB_REPO . '/main/controls/' . $file . ' (NBBF Control ' . $code . '). Explain it in plain language, then help me check one real government budget item against it, one step at a time.' ) : '' ) . '</div>';
	return $h . blts_nb_foot();
}

function blts_nb_foot() {
	return '<div class="fpfoot">The control documents are shown as written, from <a href="https://github.com/' . esc_attr( BLTS_NB_REPO ) . '">NBBF-Control-Documents</a>. For education; not legal, tax or financial advice.<br>Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div>';
}

function blts_nb_css() {
	return '<style>.fpnb i{width:auto!important;min-width:30px;padding:0 6px;border-radius:13px!important}.fpnb a.on{border-color:var(--g);box-shadow:0 0 0 2px var(--g);font-weight:700}'
		. '.nbq{font:700 20px/1.35 Georgia,serif!important}.nbtoc .fpb{padding:8px 10px}.nbtoc .fpb b{font-size:15px;margin:0}'
		. '.nbdoc h3{font:700 19px Georgia,serif;color:var(--n);margin:18px 0 6px;padding-top:10px;border-top:1px solid var(--l)}.nbdoc p,.nbdoc li{font-size:15px;line-height:1.55}.nbdoc ul{padding-left:20px}.nbtop{font-size:12px}'
		. '.nbnav{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}</style>';
}
