<?php
/**
 * Post audit (0.77.0, James 2026-12-31: "We should audit all post to see if their settings are correct. Policy Pillar ID
 * were only 10."). Tools › Post Audit, admins only, read-only: every published post checked for
 *   Policy Pillar ID (must be 1 to 10, James's tblPolicyPillars), Policy Pillar Status (not Draft on a published post),
 *   a category, a clean excerpt (no web addresses or shortcodes), a featured image, and a place tag (Kansas, a county,
 *   or United States) for the front page's state and local sections.
 * The Policy Pillar fields are found by their field name (any post field whose name has "pillar" in it), so the audit
 * works whatever the field plugin called them. Nothing is changed; each row links to its editor.
 */

defined( 'ABSPATH' ) || exit;

/** The post-field names for the pillar ID and status, found by name: array( id_key, status_key ). */
function blts_pa_keys() {
	global $wpdb;
	$keys = $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE '%pillar%' AND meta_key NOT LIKE '\\_%' LIMIT 50" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$id   = '';
	$st   = '';
	foreach ( (array) $keys as $k ) {
		if ( '' === $id && preg_match( '/pillar_?id$/i', $k ) ) {
			$id = $k;
		}
		if ( '' === $st && preg_match( '/pillar_?status$/i', $k ) ) {
			$st = $k;
		}
	}
	return array( $id, $st, (array) $keys );
}

add_action( 'admin_menu', function () {
	add_management_page( 'Post Audit', 'Post Audit', 'manage_options', 'blts-post-audit', 'blts_pa_admin' );
} );

function blts_pa_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	list( $kid, $kst, $all ) = blts_pa_keys();
	$only   = isset( $_GET['only'] ) ? sanitize_key( wp_unslash( $_GET['only'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- display filter only
	$ids    = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
	$rows   = '';
	$counts = array( 'ok' => 0, 'fix' => 0, 'check' => 0 );
	$bypill = array();
	foreach ( $ids as $pid ) {
		$post = get_post( $pid );
		$pill = '' !== $kid ? (string) get_post_meta( $pid, $kid, true ) : '';
		$p    = array(
			'pillar_id'     => $pill,
			'pillar_status' => '' !== $kst ? (string) get_post_meta( $pid, $kst, true ) : '',
			'cats'          => wp_list_pluck( get_the_category( $pid ), 'slug' ),
			'excerpt'       => (string) $post->post_excerpt,
			'thumb'         => has_post_thumbnail( $pid ),
			'tags'          => wp_list_pluck( get_the_tags( $pid ) ?: array(), 'slug' ),
		);
		$issues = blts_pa_checks( $p );
		$worst  = 'ok';
		foreach ( $issues as $i ) {
			$worst = 'fix' === $i[0] ? 'fix' : ( 'ok' === $worst ? 'check' : $worst );
		}
		$counts[ $worst ]++;
		$name                        = blts_pa_pillars()[ (int) $pill ] ?? '';
		$bypill[ '' !== $name ? $pill . ' ' . $name : 'No valid pillar' ] = ( $bypill[ '' !== $name ? $pill . ' ' . $name : 'No valid pillar' ] ?? 0 ) + 1;
		if ( '' !== $only && $only !== $worst ) {
			continue;
		}
		$mark  = array( 'ok' => '&#10004; OK', 'fix' => '&#9888; Fix', 'check' => '&#9675; Check' )[ $worst ];
		$list  = $issues ? '<ul style="margin:0;padding-left:16px">' . implode( '', array_map( function ( $i ) {
			return '<li>' . ( 'fix' === $i[0] ? '<b>Fix:</b> ' : 'Check: ' ) . esc_html( $i[1] ) . '</li>';
		}, $issues ) ) . '</ul>' : '';
		$rows .= '<tr><td>' . $mark . '</td><td><a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a><br><span class="description">' . esc_html( get_the_date( 'Y-m-d', $pid ) ) . '</span></td><td>' . esc_html( '' !== $name ? $pill . ' · ' . $name : ( '' !== $pill ? $pill : '—' ) ) . '</td><td>' . $list . '</td></tr>';
	}
	$base = admin_url( 'tools.php?page=blts-post-audit' );
	echo '<div class="wrap"><h1>Post Audit</h1><p>Every published post, checked. Read-only: open a post to fix it. Policy Pillar IDs must be 1 to 10.</p>';
	echo '<p><b>' . (int) count( $ids ) . ' posts:</b> <a href="' . esc_url( add_query_arg( 'only', 'fix', $base ) ) . '">&#9888; ' . (int) $counts['fix'] . ' to fix</a> &middot; <a href="' . esc_url( add_query_arg( 'only', 'check', $base ) ) . '">&#9675; ' . (int) $counts['check'] . ' to check</a> &middot; <a href="' . esc_url( add_query_arg( 'only', 'ok', $base ) ) . '">&#10004; ' . (int) $counts['ok'] . ' OK</a> &middot; <a href="' . esc_url( $base ) . '">All</a></p>';
	echo '<p class="description">Policy Pillar fields found: ' . esc_html( '' !== $kid ? 'ID = ' . $kid : 'ID field not found' ) . '; ' . esc_html( '' !== $kst ? 'Status = ' . $kst : 'Status field not found' ) . ( $all ? esc_html( ' (all pillar fields: ' . implode( ', ', $all ) . ')' ) : '' ) . '</p>';
	ksort( $bypill, SORT_NATURAL );
	echo '<h2>Posts by Policy Pillar</h2><ul>';
	foreach ( $bypill as $k => $n ) {
		echo '<li>' . esc_html( $k . ': ' . $n ) . '</li>';
	}
	echo '</ul><table class="widefat striped"><thead><tr><th style="width:80px">Result</th><th>Post</th><th style="width:220px">Policy Pillar</th><th>What to fix or check</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
}
