<?php
/**
 * 0.36.0 (James, 2026-12-29): order alerts and order status. A paid Stripe checkout (webhook
 * checkout.session.completed, signed with BLTS_STRIPE_WEBHOOK_SECRET) opens a private issue in
 * LeanOfficePro-LLC/orders using BLTS_ORDERS_TOKEN (issues only, that repo only). The issue holds the call sign,
 * county, product and Stripe session ID only: no email or real name. Members see their order status below the
 * services box: Paid, then Working ("working" label), then Delivered (issue closed). Synced hourly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_ORDERS_REPO   = 'LeanOfficePro-LLC/orders';
const BLTS_ORDERS_OPTION = 'blts_open_orders'; // session id => array( uid, issue number )

function blts_orders_gh( $method, $path, $body = null ) {
	if ( ! defined( 'BLTS_ORDERS_TOKEN' ) ) {
		return null;
	}
	$args = array(
		'method'  => $method,
		'timeout' => 15,
		'headers' => array( 'Authorization' => 'Bearer ' . BLTS_ORDERS_TOKEN, 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync' ),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$r = wp_remote_request( 'https://api.github.com/repos/' . BLTS_ORDERS_REPO . $path, $args );
	if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) >= 300 ) {
		update_option( 'blts_orders_last_error', gmdate( 'c' ) . ' ' . ( is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_response_code( $r ) ), false );
		return null;
	}
	return json_decode( wp_remote_retrieve_body( $r ), true );
}

function blts_record_order( $session ) {
	$uid     = (int) ( $session['metadata']['wp_user'] ?? 0 );
	$product = sanitize_key( (string) ( $session['metadata']['product_line'] ?? '' ) );
	$sid     = (string) ( $session['id'] ?? '' );
	if ( ! $uid || '' === $sid ) {
		return;
	}
	$orders = (array) get_user_meta( $uid, 'blts_orders', true );
	if ( isset( $orders[ $sid ] ) ) {
		return; // Stripe can resend: record once.
	}
	$county = sanitize_text_field( blts_session_field( $session, 'county' ) );
	$state  = sanitize_text_field( blts_session_field( $session, 'state' ) );
	$backup = function_exists( 'blts_clean_backups' ) ? blts_clean_backups( blts_session_field( $session, 'backups' ) ) : '';
	$name   = defined( 'BLTS_SHOP' ) && isset( BLTS_SHOP[ $product ] ) ? BLTS_SHOP[ $product ]['name'] : $product;
	$u      = get_userdata( $uid );
	$call   = $u ? $u->display_name : ( 'member ' . $uid );
	$issue  = blts_orders_gh( 'POST', '/issues', array(
		'title'  => 'Order: ' . $name . ' - ' . $county . ', ' . $state . ' - ' . $call,
		'body'   => "| Field | Value |\n|---|---|\n| Product | " . $name . " |\n| County | " . $county . ', ' . $state . " |\n" . ( '' !== $backup ? "| Backup counties | " . $backup . " |\n" : '' ) . "| Call sign | " . $call . " |\n| Site member ID | " . $uid . " |\n| Stripe session | " . $sid . " |\n\nIf the county can't be mapped yet: prove it with links, watch it weekly for 3 months, and send the county a records request. Add the **working** label when you start. Close this issue when delivered; the member's status updates within an hour. Customer email and name stay in Stripe.",
		'labels' => array( 'paid', $product ),
	) );
	$num = is_array( $issue ) ? (int) ( $issue['number'] ?? 0 ) : 0;
	$orders[ $sid ] = array( 'product' => $product, 'county' => $county, 'state' => $state, 'backups' => $backup, 'status' => 'paid', 'issue' => $num, 'at' => time() );
	update_user_meta( $uid, 'blts_orders', $orders );
	if ( $num ) {
		$open         = (array) get_option( BLTS_ORDERS_OPTION, array() );
		$open[ $sid ] = array( $uid, $num );
		update_option( BLTS_ORDERS_OPTION, $open, false );
	}
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'blts/v1', '/stripe-webhook', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true', // Authenticated by Stripe's signature below.
		'callback'            => function ( $req ) {
			$raw = (string) $req->get_body();
			if ( ! defined( 'BLTS_STRIPE_WEBHOOK_SECRET' ) || ! blts_stripe_sig_ok( $raw, (string) $req->get_header( 'stripe_signature' ), BLTS_STRIPE_WEBHOOK_SECRET, time() ) ) {
				return new WP_REST_Response( array( 'ok' => false ), 400 );
			}
			$ev = json_decode( $raw, true );
			if ( is_array( $ev ) && 'checkout.session.completed' === ( $ev['type'] ?? '' ) ) {
				$s = (array) ( $ev['data']['object'] ?? array() );
				if ( 'paid' === ( $s['payment_status'] ?? '' ) ) {
					blts_record_order( $s );
				}
			}
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		},
	) );
} );

// Hourly: move statuses forward from the GitHub issues.
add_action( BLTS_HOURLY_HOOK, function () {
	$open = (array) get_option( BLTS_ORDERS_OPTION, array() );
	foreach ( $open as $sid => $pair ) {
		list( $uid, $num ) = $pair;
		$i = blts_orders_gh( 'GET', '/issues/' . (int) $num );
		if ( ! is_array( $i ) ) {
			continue;
		}
		$status = blts_order_status_from_issue( (string) ( $i['state'] ?? '' ), (array) ( $i['labels'] ?? array() ) );
		$orders = (array) get_user_meta( $uid, 'blts_orders', true );
		if ( isset( $orders[ $sid ] ) ) {
			$orders[ $sid ]['status'] = $status;
			update_user_meta( $uid, 'blts_orders', $orders );
		}
		if ( 'delivered' === $status ) {
			unset( $open[ $sid ] );
		}
	}
	update_option( BLTS_ORDERS_OPTION, $open, false );
} );

/** "Your orders" panel, below the services box. Shapes plus words, never color alone. */
function blts_orders_panel_html( $uid ) {
	$list = blts_orders_list_html( $uid );
	return '' === $list ? '' : '<section id="blts-orders" class="blts-finish"><h3>Your orders</h3>' . $list . '</section>';
}

/** 0.37.0: the orders list alone, so the thin box under a mapped county can show it too. */
function blts_orders_list_html( $uid ) {
	$orders = array_filter( (array) get_user_meta( $uid, 'blts_orders', true ), 'is_array' );
	if ( ! $orders ) {
		return '';
	}
	$mark = array( 'paid' => '&#9675; Paid, in the queue', 'working' => '&#9680; Working on it', 'delivered' => '&#10003; Delivered' );
	$h    = '<ul>';
	uasort( $orders, function ( $a, $b ) { return (int) ( $b['at'] ?? 0 ) - (int) ( $a['at'] ?? 0 ); } );
	foreach ( $orders as $o ) {
		$name = defined( 'BLTS_SHOP' ) && isset( BLTS_SHOP[ $o['product'] ?? '' ] ) ? BLTS_SHOP[ $o['product'] ]['name'] : (string) ( $o['product'] ?? '' );
		$h   .= '<li><b>' . esc_html( $name ) . '</b> for ' . esc_html( trim( ( $o['county'] ?? '' ) . ', ' . ( $o['state'] ?? '' ), ', ' ) ) . ' (' . esc_html( wp_date( 'M j, Y', (int) ( $o['at'] ?? 0 ) ) ) . '): ' . ( $mark[ $o['status'] ?? 'paid' ] ?? $mark['paid'] ) . '</li>';
	}
	return $h . '</ul><p class="muted">Status updates within an hour. Questions: james@leanofficepro.com</p>';
}

add_action( 'bp_before_member_home_content', function () {
	if ( function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() && empty( $_GET['blts_paid'] ) // phpcs:ignore WordPress.Security.NonceVerification -- display only.
		&& ! ( function_exists( 'blts_county_map_wanted' ) && blts_county_map_wanted() )
		&& ! ( function_exists( 'blts_my_county_mapped' ) && blts_my_county_mapped( get_current_user_id() ) ) ) { // 0.37.0: the thin box shows orders.
		echo blts_orders_panel_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	}
}, 21 );
