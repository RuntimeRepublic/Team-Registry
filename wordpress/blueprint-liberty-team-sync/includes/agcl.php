<?php
/**
 * AGCL point pages (0.77.0, James 2026-12-31: "Do the AGCL Point the same way as the NBBF, but list the post or essays
 * like done on the frontpage. Can we get rid of the sidebar ... so it matches the front page?").
 *
 * The ten AGCL point category pages (/category/.../the-gold-contract-for-american-liberty/point-02-.../) and the AGCL
 * parent category are drawn in the front-page style, with no sidebar:
 *   masthead (The Plan · AGCL Point 2), the posts and essays in that point (lead story and boxes, newest first),
 *   the point's plan text from RuntimeRepublic/AGCL-Control-Documents/plan (as written, cached), all ten points with
 *   this one marked, and the paste-into-your-AI box.
 * Everything else about the category (its address, feeds, search engines' view of the title) stays the same.
 * Also: posts, tags and other archives use the theme's no-sidebar layout, which reads better on a phone.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_AG_REPO   = 'RuntimeRepublic/AGCL-Control-Documents';
const BLTS_AG_PARENT = 'the-gold-contract-for-american-liberty';

function blts_ag_url( $slug = '' ) {
	return home_url( '/category/structural-governance-framework/frameworks/' . BLTS_AG_PARENT . '/' . ( '' !== $slug ? $slug . '/' : '' ) );
}

/** The plan file as GitHub-rendered HTML (kses-filtered), cached by the work-panel reader. */
function blts_ag_plan_html( $file ) {
	if ( ! function_exists( 'blts_wk_api' ) ) {
		return '';
	}
	$r = blts_wk_api( 'GET', '/repos/' . BLTS_AG_REPO . '/contents/plan/' . rawurlencode( $file ) . '?ref=main', null, 'raw' );
	if ( ! is_string( $r ) || '' === $r ) {
		return '';
	}
	$r = preg_replace( '~<a[^>]*class="anchor"[^>]*>.*?</a>~s', '', $r );
	return wp_kses_post( function_exists( 'blts_wk_fix_links' ) ? blts_wk_fix_links( $r, 'AGCL-Control-Documents', 'plan/' . $file ) : $r );
}

/* ---------- No sidebar on posts and archives (GeneratePress and themes that use its filter) ---------- */

add_filter( 'generate_sidebar_layout', function ( $layout ) {
	return ( is_single() || is_archive() || is_home() || is_search() ) ? 'no-sidebar' : $layout;
} );

/* ---------- Routing ---------- */

add_action( 'template_redirect', function () {
	if ( ! is_category() || is_feed() || is_paged() ) {
		return;
	}
	$term = get_queried_object();
	$slug = is_object( $term ) ? (string) $term->slug : '';
	$pts  = blts_ag_points();
	if ( BLTS_AG_PARENT !== $slug && ! isset( $pts[ $slug ] ) ) {
		return;
	}
	get_header();
	echo blts_fp_css() . blts_ag_css() . '<div class="fp"><div class="fpw">' . ( BLTS_AG_PARENT === $slug ? blts_ag_index( $term ) : blts_ag_page( $slug, $term ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped and kses-filtered parts
	get_footer();
	exit;
}, 20 );

/** The ten point boxes; $here marks the current one. */
function blts_ag_boxes( $here = '' ) {
	$h = '';
	foreach ( blts_ag_points() as $slug => $p ) {
		$h .= '<a href="' . esc_url( blts_ag_url( $slug ) ) . '"' . ( $slug === $here ? ' class="on" aria-current="page"' : '' ) . '><i>' . esc_html( $p[0] ) . '</i>' . esc_html( $p[1] ) . '</a>';
	}
	return '<div class="fpten fpnb">' . $h . '</div>';
}

/** Posts in a category as a lead box and story boxes, the same as the front page. */
function blts_ag_stories( $term_id, $title ) {
	$ids = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 25, 'fields' => 'ids', 'cat' => (int) $term_id, 'ignore_sticky_posts' => true ) );
	if ( ! $ids ) {
		return '<div class="fpc">' . blts_fp_head( $title ) . '<p class="fpm">No posts in this point yet.</p></div>';
	}
	$lead = array_shift( $ids );
	$img  = get_the_post_thumbnail_url( $lead, 'medium_large' );
	$h    = '<div class="fpc">' . blts_fp_head( $title ) . '<div class="fplead">' . ( $img ? '<a href="' . esc_url( get_permalink( $lead ) ) . '"><img src="' . esc_url( $img ) . '" alt="" loading="lazy"></a>' : '' )
		. '<div><span class="fpt">Newest &middot; ' . esc_html( blts_fp_label( $lead ) ) . '</span><h3><a href="' . esc_url( get_permalink( $lead ) ) . '">' . esc_html( get_the_title( $lead ) ) . '</a></h3>'
		. '<p>' . esc_html( blts_fp_teaser( get_the_excerpt( $lead ), 240 ) ) . '</p><p class="fpm">' . esc_html( get_the_date( 'F j, Y', $lead ) ) . '</p>'
		. '<a class="fpbtn" href="' . esc_url( get_permalink( $lead ) ) . '">Read it</a></div></div>';
	if ( $ids ) {
		$h .= '<div class="fpg" style="margin-top:12px">';
		foreach ( $ids as $id ) {
			$h .= blts_fp_box( $id );
		}
		$h .= '</div>';
	}
	return $h . '</div>';
}

function blts_ag_page( $slug, $term ) {
	$p    = blts_ag_points()[ $slug ];
	$desc = trim( wp_strip_all_tags( (string) $term->description ) );
	$h    = '<div class="fphd"><div class="fpk">The Plan &middot; AGCL Point ' . esc_html( $p[0] ) . '</div><h1>' . esc_html( $p[1] ) . '</h1>'
		. '<div class="fpsub"><span>American Gold Contract for Liberty</span><span>' . esc_html( (int) $term->count . ( 1 === (int) $term->count ? ' post' : ' posts' ) ) . '</span></div></div>';
	if ( '' !== $desc ) {
		$h .= '<div class="fpc"><div class="fpb fpwant"><span class="fpt">What this point does</span><b class="nbq">' . esc_html( blts_fp_teaser( $desc, 300 ) ) . '</b></div></div>';
	}
	$h .= blts_ag_stories( $term->term_id, 'Posts and essays' );

	// The plan text (Point 5 has three parts).
	foreach ( $p[2] as $i => $file ) {
		$doc = blts_ag_plan_html( $file );
		$src = 'https://github.com/' . BLTS_AG_REPO . '/blob/main/plan/' . rawurlencode( $file );
		$h  .= '<div class="fpc nbdoc agdoc">' . blts_fp_head( count( $p[2] ) > 1 ? 'The plan, part ' . ( $i + 1 ) . ' of ' . count( $p[2] ) : 'The plan', $src, 'Source' )
			. ( '' !== $doc ? '<details class="agmore"' . ( 0 === $i ? ' open' : '' ) . '><summary>Read the plan text</summary>' . $doc . '</details>' : '<p class="fpm">The plan text couldn\'t be loaded just now. Please try again in a few minutes.</p>' ) . '</div>';
	}

	$h .= '<div class="fpc">' . blts_fp_head( 'All ten points', blts_ag_url(), 'Overview' ) . blts_ag_boxes( $slug ) . '</div>';
	$h .= '<div class="fpc">' . ( function_exists( 'blts_wk_ai_box' ) ? blts_wk_ai_box( 'Read https://raw.githubusercontent.com/' . BLTS_AG_REPO . '/main/plan/' . $p[2][0] . ' (AGCL Point ' . $p[0] . '). Explain it in plain language and show me how one real bill or budget item measures up, one step at a time.' ) : '' ) . '</div>';
	return $h . blts_ag_foot();
}

function blts_ag_index( $term ) {
	$h = '<div class="fphd"><div class="fpk">The Plan &middot; Ten points</div><h1>American Gold Contract for Liberty</h1>'
		. '<div class="fpsub"><span>Restoring honest money, property rights and self-government</span><span>Goal: a nation free of national debt by July 4, 2076</span></div></div>';
	$h .= '<div class="fpc">' . blts_fp_head( 'The ten points' ) . blts_ag_boxes() . '</div>';
	$h .= blts_ag_stories( $term->term_id, 'Newest posts and essays' );
	$doc = blts_ag_plan_html( '00_Master_Framework.md' );
	if ( '' !== $doc ) {
		$h .= '<div class="fpc nbdoc agdoc">' . blts_fp_head( 'The master framework', 'https://github.com/' . BLTS_AG_REPO . '/blob/main/plan/00_Master_Framework.md', 'Source' ) . '<details class="agmore"><summary>Read the master framework</summary>' . $doc . '</details></div>';
	}
	$h .= '<div class="fpc">' . blts_fp_head( 'The budget rules behind it', function_exists( 'blts_nb_url' ) ? blts_nb_url() : '', 'NBBF controls' ) . '<p>Every point is checked against the Node-Based Budget Framework: how each dollar of spending is scoped, reviewed, renewed or ended.</p></div>';
	return $h . blts_ag_foot();
}

function blts_ag_foot() {
	return '<div class="fpfoot">The plan is shown as written, from <a href="https://github.com/' . esc_attr( BLTS_AG_REPO ) . '">AGCL-Control-Documents</a>. For education; not legal, tax or financial advice.<br>Published by Lean Office Pro LLC &middot; BlueprintLiberty.com &middot; RuntimeRepublic.com</div>';
}

function blts_ag_css() {
	return '<style>.agdoc details h1{font:700 22px Georgia,serif;color:var(--n)}.agdoc details h2{display:block;font:700 19px Georgia,serif;color:var(--n);margin:18px 0 6px;padding-top:10px;border-top:1px solid var(--l)}.agdoc details h3{font:700 16px Georgia,serif;color:var(--n)}'
		. '.agdoc p,.agdoc li{font-size:15px;line-height:1.55}.agdoc table{border-collapse:collapse;width:100%;font-size:14px}.agdoc td,.agdoc th{border:1px solid var(--l);padding:5px 7px;text-align:left}.agdoc hr{border:0;border-top:1px solid var(--l)}'
		. '.agmore summary{cursor:pointer;font:700 14px Arial;color:var(--n);padding:6px 0}.nbq{font:700 18px/1.4 Georgia,serif!important}</style>';
}
