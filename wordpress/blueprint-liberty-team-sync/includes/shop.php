<?php
/**
 * 0.35.0 (James, 2026-12-29): members-only checkout. Lean Office Pro LLC sells the Openness Survey ($4.97) and,
 * for members whose survey passed, the County Liberty at a Glance Review ($19.97). Only signed-in members with a
 * verified GitHub name and member-at-large (or team member) standing can buy. The Stripe restricted key lives in
 * wp-config.php as BLTS_STRIPE_KEY and never in the database, a page or GitHub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_SHOP = array(
	// 0.37.0 (James, 2026-12-29): the Openness Survey is merged into the County Map Check. Same Stripe price; key stays 'survey'.
	'survey' => array( 'price' => 'price_1Us36FE3y8gCqOIabGpCI3S0', 'name' => 'County Map Check', 'amount' => '$4.97', 'days' => 3,
		'what' => 'We map the county\'s taxing districts and levies from official sources, or prove with links that it can\'t be mapped yet and then check up to 3 backup counties you name. Includes an A to F openness grade and a Machine-ready rating for each level of government. If no county can be mapped, the written proof is the delivery.' ),
	'review' => array( 'price' => 'price_1Us34kE3y8gCqOIaRyFPT2VY', 'name' => 'County Liberty at a Glance Review', 'amount' => '$19.97', 'days' => 7,
		'what' => 'The six safety bars for every level, who taxes your lot, a tax district map, a Short and a landscape video, a zip file and a letter kit.' ),
);

const BLTS_ABOUT_URL = 'https://leanofficepro.com/about/'; // 0.40.0: who we are, the 2028 goal and the grand plan.

/** "See About Us before buying", shown by every buy button (James, 2026-12-29). */
function blts_about_link() {
	return '<a class="blts-about" href="' . esc_url( BLTS_ABOUT_URL ) . '" target="_blank" rel="noopener">See About Us before buying</a>';
}

function blts_shop_ready() {
	return defined( 'BLTS_STRIPE_KEY' ) && 0 === strpos( (string) BLTS_STRIPE_KEY, 'rk_' );
}

/** Member-at-large or team member, with a verified GitHub name. */
function blts_can_buy( $uid ) {
	if ( ! $uid || ! function_exists( 'blts_gh_ok' ) || ! blts_gh_ok( $uid ) ) {
		return false;
	}
	$login = blts_linked_users()[ (int) $uid ] ?? '';
	if ( ! $login ) {
		return false;
	}
	$level = blts_member_level( $login, blts_callsign_map(), (array) get_option( BLTS_ROSTER_OPTION, array() ) );
	return in_array( $level, array( 'team-member', 'member-at-large' ), true );
}

add_action( 'admin_post_blts_buy', function () {
	$uid  = get_current_user_id();
	$item = sanitize_key( $_POST['item'] ?? '' );
	check_admin_referer( 'blts_buy_' . $uid );
	$back = blts_user_url( $uid ) . '#blts-shop';
	$say  = function ( $m ) use ( $uid, $back ) {
		update_user_meta( $uid, 'blts_shop_msg', $m );
		wp_safe_redirect( $back );
		exit;
	};
	if ( ! isset( BLTS_SHOP[ $item ] ) || ! blts_shop_ready() ) {
		$say( 'The shop is not open yet.' );
	}
	if ( ! blts_can_buy( $uid ) ) {
		$say( 'Buying is for members: verify your GitHub name and finish joining first.' );
	}
	if ( 'review' === $item && ! get_user_meta( $uid, 'blts_review_ok', true ) ) {
		$say( 'The Review opens after your county passes the Openness Survey.' );
	}
	list( $county, $state ) = blts_split_county_state( blts_profile_field( BLTS_COUNTY_FIELD, $uid ) );
	$cancel  = $back;
	$backups = '';
	if ( 'survey' === $item && function_exists( 'blts_ks_counties' ) ) {
		$list = blts_ks_counties();
		$fips = preg_replace( '/\D/', '', (string) ( $_POST['fips'] ?? '' ) );
		if ( '' !== $fips ) { // 0.37.0: bought from the Kansas county map.
			$c = $list[ $fips ] ?? null;
			if ( ! $c ) {
				$say( 'Pick a Kansas county on the map.' );
			}
			if ( in_array( $c['status'], array( 'mapped', 'working', 'none' ), true ) ) {
				$say( $c['name'] . ' County is already ' . blts_map_status_words( $c['status'] ) . '. Pick another county.' );
			}
			list( $county, $state ) = array( $c['name'], 'KS' );
			$backups = blts_clean_backups( $_POST['backups'] ?? '' );
			$cancel  = blts_county_map_url( $uid );
		} elseif ( blts_my_county_mapped( $uid ) ) {
			$say( 'Your county is already mapped. Pick another county on the map.' );
		}
	}
	$u      = get_userdata( $uid );
	$fields = blts_checkout_fields( BLTS_SHOP[ $item ]['price'], $item, $uid, $county, $state, $u ? $u->user_email : '',
		add_query_arg( 'blts_paid', $item, $back ), $cancel, $backups );
	$r = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
		'timeout' => 15,
		'headers' => array( 'Authorization' => 'Bearer ' . BLTS_STRIPE_KEY ), // account's default API version
		'body'    => $fields,
	) );
	$j = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
	if ( ! is_array( $j ) || empty( $j['url'] ) ) {
		$say( 'Checkout could not start just now. Please try again, or email james@leanofficepro.com.' );
	}
	wp_redirect( $j['url'] ); // Stripe-hosted checkout page.
	exit;
} );

/** Thank-you line (once, right after checkout) and any one-time shop message. */
function blts_shop_notes_html( $uid ) {
	$h   = '';
	$msg = (string) get_user_meta( $uid, 'blts_shop_msg', true );
	delete_user_meta( $uid, 'blts_shop_msg' );
	$paid = sanitize_key( $_GET['blts_paid'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification -- display only.
	if ( $paid && isset( BLTS_SHOP[ $paid ] ) ) {
		$h .= '<p role="status">&#10003; Thank you. Your ' . esc_html( BLTS_SHOP[ $paid ]['name'] ) . ' arrives by email within ' . (int) BLTS_SHOP[ $paid ]['days'] . ' business days.</p>';
	}
	if ( $msg ) {
		$h .= '<p role="status">' . esc_html( $msg ) . '</p>';
	}
	return $h;
}

function blts_shop_box_html( $uid ) {
	if ( ! blts_shop_ready() ) {
		return '';
	}
	$h = '<section id="blts-shop" class="blts-finish"><h3>Lean Office Pro services</h3>' . blts_shop_notes_html( $uid );
	$h .= '<p>Try it yourself first: your AI and the How to Train Your AI page can do much of this for free.</p>';
	if ( ! blts_can_buy( $uid ) ) {
		return $h . '<p class="muted">Buying opens once your GitHub name is verified and you are a member at large or on a team.</p></section>';
	}
	list( $county, $state ) = blts_split_county_state( blts_profile_field( BLTS_COUNTY_FIELD, $uid ) );
	$h .= '<p>For: <b>' . esc_html( $county ? $county . ', ' . $state : 'set your County, State on your profile' ) . '</b></p>';
	foreach ( BLTS_SHOP as $key => $it ) {
		if ( 'review' === $key && ! get_user_meta( $uid, 'blts_review_ok', true ) ) {
			continue;
		}
		$h .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:8px 0">'
			. '<input type="hidden" name="action" value="blts_buy"><input type="hidden" name="item" value="' . esc_attr( $key ) . '">'
			. wp_nonce_field( 'blts_buy_' . $uid, '_wpnonce', true, false )
			. '<p><b>' . esc_html( $it['name'] ) . ' (' . esc_html( $it['amount'] ) . ', tax included)</b>: ' . esc_html( $it['what'] ) . ' Delivered within ' . (int) $it['days'] . ' business days.</p>'
			. '<button class="button button-primary" type="submit">Buy ' . esc_html( $it['amount'] ) . '</button> ' . blts_about_link() . '</form>';
	}
	if ( function_exists( 'blts_county_map_url' ) ) {
		$h .= '<p><a href="' . esc_url( blts_county_map_url( $uid ) ) . '">Or pick another Kansas county on the map &rarr;</a></p>';
	}
	return $h . '<p class="muted">Sold by Lean Office Pro LLC. Research and education only, not legal, tax or financial advice.</p></section>';
}

add_action( 'bp_before_member_home_content', function () {
	if ( function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() ) {
		$uid = get_current_user_id();
		if ( function_exists( 'blts_county_map_wanted' ) && blts_county_map_wanted() ) {
			echo blts_county_map_html( $uid ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} elseif ( function_exists( 'blts_my_county_mapped' ) && blts_my_county_mapped( $uid ) ) {
			echo blts_thin_box_html( $uid ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		} else {
			echo blts_shop_box_html( $uid ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		}
	}
}, 20 );

// Admin: open the $19.97 Review for a member whose survey passed (Users > Edit user).
add_action( 'edit_user_profile', function ( $user ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<h2>Lean Office Pro</h2><label><input type="checkbox" name="blts_review_ok" value="1" ' . checked( (bool) get_user_meta( $user->ID, 'blts_review_ok', true ), true, false ) . '> Survey passed: offer the $19.97 County Review</label>';
} );
add_action( 'edit_user_profile_update', function ( $uid ) {
	if ( current_user_can( 'manage_options' ) ) {
		update_user_meta( $uid, 'blts_review_ok', empty( $_POST['blts_review_ok'] ) ? '' : '1' ); // phpcs:ignore WordPress.Security.NonceVerification -- WP core user form nonce.
	}
} );
