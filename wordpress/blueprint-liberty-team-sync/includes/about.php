<?php
/**
 * About Us pages (0.69.0, James 2026-12-31: "I approve all three. Add an About Us icon to the top menu and list all 3 pages as links.").
 *
 * /about/               the three pages as cards
 * /about/how-it-works/  How BlueprintLiberty.com Works
 * /about/concept/       The Runtime Republic Concept (R72 accounts, clawback, runtime error handling)
 * /about/lean-civics/   Lean Civics (incremental process improvement)
 * /about/publisher/     Publisher's Statement (0.74.4): Lean Office Pro LLC publishes the site as an online newspaper
 *
 * The pages are static HTML and SVG fragments in pages/ (no scripts), with their CSS scoped to .rrpg so the theme isn't touched.
 * Sources and decisions: claude/Site-and-Concept-Diagram-Pages.md.
 */

defined( 'ABSPATH' ) || exit;

/** slug => array( title, one line ). */
function blts_about_pages() {
	return array(
		'concept'      => array( 'The Runtime Republic Concept', 'Make the taxpayer the lender, and catch government errors before they crash the country.' ),
		'how-it-works' => array( 'How BlueprintLiberty.com Works', 'Front door, filing cabinet, and how a fact gets checked before you see it.' ),
		'lean-civics'  => array( 'Lean Civics', 'Small, steady improvements by citizen teams, checked every step of the way.' ),
		'publisher'    => array( 'Publisher\'s Statement', 'BlueprintLiberty.com is an online newspaper published by Lean Office Pro LLC.' ), // 0.74.4
	);
}

function blts_about_url( $slug = '' ) {
	return home_url( '/about/' . ( '' !== $slug ? $slug . '/' : '' ) );
}

/** The About Us item for the icon header. */
function blts_about_item() {
	$kids = array();
	foreach ( blts_about_pages() as $slug => $p ) {
		$kids[] = array( 'title' => $p[0], 'url' => blts_about_url( $slug ) );
	}
	return array( 'title' => 'About Us', 'url' => blts_about_url(), 'icon' => 'about', 'kids' => $kids );
}

add_action( 'template_redirect', function () {
	$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path = '' !== $base && 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) + 1 ) : $path;
	if ( ! preg_match( '~^about(?:/([a-z-]+))?$~', $path, $m ) ) {
		return;
	}
	$slug  = $m[1] ?? '';
	$pages = blts_about_pages();
	if ( '' !== $slug && ! isset( $pages[ $slug ] ) ) {
		return;
	}
	if ( '' === $slug && get_page_by_path( 'about' ) ) {
		return; // a real WordPress page named "about" wins
	}
	blts_virtual_page( ( '' !== $slug ? $pages[ $slug ][0] : 'About Us' ) . ' – BluePrintLiberty.com' );
	get_header();
	echo '<div style="max-width:1000px;margin:16px auto;padding:0 8px">' . ( '' !== $slug ? blts_about_page( $slug ) : blts_about_index() ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed files in the plugin; built from escaped parts
	get_footer();
	exit;
} );

function blts_about_page( $slug ) {
	$f = dirname( __DIR__ ) . '/pages/' . $slug . '.html';
	$h = is_readable( $f ) ? (string) file_get_contents( $f ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$nav = '';
	foreach ( blts_about_pages() as $s => $p ) {
		$nav .= $s === $slug ? '<b>' . esc_html( $p[0] ) . '</b>' : '<a href="' . esc_url( blts_about_url( $s ) ) . '">' . esc_html( $p[0] ) . '</a>';
		$nav .= ' &middot; ';
	}
	return '<p style="font:14px Arial,sans-serif;margin:0 0 8px"><a href="' . esc_url( blts_about_url() ) . '">About Us</a> &rsaquo; ' . rtrim( $nav, ' &middot; ' ) . '</p>' . $h;
}

function blts_about_index() {
	$h = '<div style="background:#1B2A4A;color:#fff;border-bottom:4px solid #D4A017;border-radius:6px 6px 0 0;padding:20px"><div style="color:#D4A017;font:700 12px Arial;letter-spacing:.12em;text-transform:uppercase">About Us</div><h1 style="color:#fff;margin:6px 0;font:700 28px Georgia,serif">What we are and how it works</h1></div>'
		. '<div style="background:#fff;border:1px solid #dcdfe5;border-top:0;border-radius:0 0 6px 6px;padding:16px;display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">';
	foreach ( blts_about_pages() as $slug => $p ) {
		$h .= '<a href="' . esc_url( blts_about_url( $slug ) ) . '" style="display:block;border:1px solid #dcdfe5;border-radius:6px;padding:14px;text-decoration:none;color:#111"><b style="color:#1B2A4A;font:700 18px Georgia,serif">' . esc_html( $p[0] ) . '</b><br><span style="font:14px Arial,sans-serif;color:#555">' . esc_html( $p[1] ) . '</span></a>';
	}
	return $h . '</div><p style="font:13px Arial,sans-serif;color:#555;text-align:center">Sponsored by Lean Office Pro LLC &middot; <a href="' . esc_url( home_url( '/sponsors/' ) ) . '">Become a sponsor</a></p>';
}
