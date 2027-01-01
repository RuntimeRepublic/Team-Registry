<?php
/**
 * 0.83.2: "N online" beside the icon bar (James, 2027-01-01): members signed in and active in the last 10 minutes.
 * A count only: no names, no list, nothing about visitors who aren't signed in. Each member's last-seen time is
 * saved at most every 5 minutes; the count is cached 2 minutes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_ONLINE_WINDOW = 600; // 10 minutes

add_action( 'init', function () {
	if ( ! is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$uid  = get_current_user_id();
	$seen = (int) get_user_meta( $uid, 'blts_seen', true );
	if ( $seen < time() - 300 ) {
		update_user_meta( $uid, 'blts_seen', time() );
		if ( $seen < time() - BLTS_ONLINE_WINDOW ) {
			delete_transient( 'blts_watch_online' ); // someone just came online: count again
		}
	}
} );

function blts_online_count() {
	$n = get_transient( 'blts_watch_online' );
	if ( false !== $n ) {
		return (int) $n;
	}
	$q = new WP_User_Query( array(
		'meta_key'     => 'blts_seen', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'   => time() - BLTS_ONLINE_WINDOW, // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_compare' => '>=',
		'meta_type'    => 'NUMERIC',
		'fields'       => 'ID',
		'number'       => 1,
		'count_total'  => true,
	) );
	$n = (int) $q->get_total();
	set_transient( 'blts_watch_online', $n, 2 * MINUTE_IN_SECONDS );
	return $n;
}

function blts_online_html() {
	$n = blts_online_count();
	if ( $n < 1 ) {
		return '';
	}
	return '<span class="rronline" title="Members signed in and active in the last 10 minutes. A count only, never names."><span aria-hidden="true">&#9679;</span> ' . (int) $n . ' online</span>';
}
