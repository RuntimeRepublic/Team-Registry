<?php
/**
 * Post audit (0.77.0, James 2026-12-31: "We should audit all post to see if their settings are correct. Policy Pillar ID
 * were only 10."). Tools › Post Audit, admins only, read-only: every published post checked for
 *   Policy Pillar ID (must be 1 to 10, James's tblPolicyPillars), Policy Pillar Status (not Draft on a published post),
 *   a category, a clean excerpt (no web addresses or shortcodes), a featured image, and a place tag (Kansas, a county,
 *   or United States) for the front page's state and local sections.
 * The Policy Pillar fields are found by their field name (any post field whose name has "pillar" in it), so the audit
 * works whatever the field plugin called them. Each row links to its editor.
 * 0.77.2 (James, 2027-01-01): the topic categories are the one source for the pillars; the old Policy Pillar ID box
 * is no longer checked, and the 0.77.1 fill button is gone. Read-only.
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
	$todo   = array(); // 0.77.3: approved topic list entries not yet on their post
	$added  = isset( $_GET['added'] ) ? (int) $_GET['added'] : -1; // phpcs:ignore WordPress.Security.NonceVerification -- display only
	$plan   = blts_pa_topic_plan();
	$issue_n = array();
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
		$tops   = blts_pa_topics( $p['cats'] );
		if ( isset( $plan[ $pid ] ) && ! in_array( $plan[ $pid ], $tops, true ) ) {
			$todo[ $pid ] = $plan[ $pid ];
		}
		foreach ( $tops ? $tops : array( 0 ) as $t ) {
			$lbl            = $t ? $t . ' ' . blts_pa_pillars()[ $t ] : 'No topic';
			$bypill[ $lbl ] = ( $bypill[ $lbl ] ?? 0 ) + 1;
		}
		foreach ( $issues as $i ) {
			$k             = preg_replace( '/ ".*?"/', '', preg_replace( '/\s*\(.*$/', '', $i[1] ) ); // group "is not 1 to 10" rows together
			$issue_n[ $k ] = ( $issue_n[ $k ] ?? 0 ) + 1;
		}
		$worst  = 'ok';
		foreach ( $issues as $i ) {
			$worst = 'fix' === $i[0] ? 'fix' : ( 'ok' === $worst ? 'check' : $worst );
		}
		$counts[ $worst ]++;
		if ( '' !== $only && $only !== $worst ) {
			continue;
		}
		$mark  = array( 'ok' => '&#10004; OK', 'fix' => '&#9888; Fix', 'check' => '&#9675; Check' )[ $worst ];
		$list  = $issues ? '<ul style="margin:0;padding-left:16px">' . implode( '', array_map( function ( $i ) {
			return '<li>' . ( 'fix' === $i[0] ? '<b>Fix:</b> ' : 'Check: ' ) . esc_html( $i[1] ) . '</li>';
		}, $issues ) ) . '</ul>' : '';
		$rows .= '<tr><td>' . $mark . '</td><td><a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a><br><span class="description">' . esc_html( get_the_date( 'Y-m-d', $pid ) ) . '</span></td><td>' . esc_html( $tops ? implode( ', ', array_map( function ( $t ) { return $t . ' · ' . blts_pa_pillars()[ $t ]; }, $tops ) ) : '—' ) . '</td><td>' . $list . '</td></tr>';
	}
	$base = admin_url( 'tools.php?page=blts-post-audit' );
	echo '<div class="wrap"><h1>Post Audit</h1><p>Every published post, checked. Read-only: open a post to fix it. Every post needs at least one of the ten topic categories (the Policy Pillars).</p>';
	echo '<p><b>' . (int) count( $ids ) . ' posts:</b> <a href="' . esc_url( add_query_arg( 'only', 'fix', $base ) ) . '">&#9888; ' . (int) $counts['fix'] . ' to fix</a> &middot; <a href="' . esc_url( add_query_arg( 'only', 'check', $base ) ) . '">&#9675; ' . (int) $counts['check'] . ' to check</a> &middot; <a href="' . esc_url( add_query_arg( 'only', 'ok', $base ) ) . '">&#10004; ' . (int) $counts['ok'] . ' OK</a> &middot; <a href="' . esc_url( $base ) . '">All</a></p>';
	if ( $added >= 0 ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $added . ' posts got their topic from the approved list.' ) . '</p></div>';
	}
	if ( $todo ) {
		if ( isset( $_GET['topics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- display only
			echo '<div class="card" style="max-width:none"><h2>Add topics to ' . (int) count( $todo ) . ' posts?</h2><p>From the approved list (claude/Post-Topics-Proposal.md). Each post gets the topic shown. Nothing is removed.</p><ol>';
			foreach ( $todo as $tid => $n ) {
				echo '<li>' . esc_html( get_the_title( $tid ) . ' → ' . $n . ' · ' . blts_pa_pillars()[ $n ] ) . '</li>';
			}
			echo '</ol><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'blts_pa_topics', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="blts_pa_topics"><button class="button button-primary">Confirm: add these ' . (int) count( $todo ) . ' topics</button> <a class="button" href="' . esc_url( $base ) . '">Cancel</a></form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'topics', '1', $base ) ) . '">Apply topic list (' . (int) count( $todo ) . ' posts)…</a> <span class="description">Shows the list first; nothing changes until you confirm.</span></p>';
		}
	}
	arsort( $issue_n );
	echo '<h2>Totals by problem</h2><ul>';
	foreach ( $issue_n as $k => $n ) {
		echo '<li>' . esc_html( $k . ': ' . $n . ( 1 === $n ? ' post' : ' posts' ) ) . '</li>';
	}
	echo '</ul>';
	ksort( $bypill, SORT_NATURAL );
	echo '<h2>Posts by topic</h2><ul>';
	foreach ( $bypill as $k => $n ) {
		echo '<li>' . esc_html( $k . ': ' . $n ) . '</li>';
	}
	echo '</ul><table class="widefat striped"><thead><tr><th style="width:80px">Result</th><th>Post</th><th style="width:260px">Topics (Policy Pillars)</th><th>What to fix or check</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
}

/** 0.77.3: add each approved topic to its post, after the admin confirms. Adds only; never removes a category. */
add_action( 'admin_post_blts_pa_topics', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'blts_pa_topics' ) ) {
		wp_die( 'Not allowed.' );
	}
	$n = 0;
	foreach ( blts_pa_topic_plan() as $pid => $pillar ) {
		$term = get_term_by( 'slug', blts_pa_topic_slug( $pillar ), 'category' );
		if ( ! $term || 'publish' !== get_post_status( $pid ) ) {
			continue;
		}
		$have = wp_get_post_categories( $pid );
		if ( in_array( (int) $term->term_id, array_map( 'intval', $have ), true ) ) {
			continue;
		}
		wp_set_post_categories( $pid, array( (int) $term->term_id ), true );
		$n++;
	}
	wp_safe_redirect( add_query_arg( 'added', $n, admin_url( 'tools.php?page=blts-post-audit' ) ) );
	exit;
} );
