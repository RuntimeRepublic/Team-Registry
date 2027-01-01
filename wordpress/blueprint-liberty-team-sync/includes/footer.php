<?php
/**
 * 0.78.0 Site footer (James, 2027-01-01, "make it so - go" on the footer demo artifact).
 * Tools › Footer switch (default OFF). When on, the Elementor/theme footer is hidden and this one is printed:
 * Join Us bar, four columns (The Plan, Topics, Take Part, About; stacked boxes on a phone), and a bottom strip with
 * the motto, Facebook and X, "BlueprintLiberty.com · RuntimeRepublic.com", © Lean Office Pro LLC and a short
 * disclaimer. Links not built yet show greyed with "soon". Untick to bring the Elementor footer back.
 *
 * @package BlueprintLibertyTeamSync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_FT_OPT = 'blts_footer_on';

function blts_ft_on() {
	return (bool) get_option( BLTS_FT_OPT, false );
}

add_action( 'admin_menu', function () {
	add_management_page( 'Footer', 'Footer', 'manage_options', 'blts-footer', function () {
		if ( isset( $_POST['blts_ft_save'] ) && check_admin_referer( 'blts_ft' ) ) {
			update_option( BLTS_FT_OPT, ! empty( $_POST['blts_ft_on'] ), false );
			echo '<div class="notice notice-success"><p>Saved. Purge SG Cache so visitors see the change.</p></div>';
		}
		echo '<div class="wrap"><h1>Footer</h1><form method="post">' . wp_nonce_field( 'blts_ft', '_wpnonce', true, false ) // phpcs:ignore WordPress.Security.EscapeOutput
			. '<p><label><input type="checkbox" name="blts_ft_on" value="1"' . checked( blts_ft_on(), true, false ) . '> Use the new site footer (The Plan, Topics, Take Part, About)</label></p>'
			. '<p class="description">Untick to bring back the Elementor footer. <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank">View the site</a></p>'
			. '<p><button class="button button-primary" name="blts_ft_save" value="1">Save</button></p></form></div>';
	} );
} );

function blts_ft_html() {
	$cols = '';
	foreach ( blts_ft_cols() as $head => $links ) {
		$li = '';
		if ( 'About' === $head ) { // Privacy · Disclaimer · Contact on one line
			$legal = array_splice( $links, 3 );
		}
		foreach ( $links as $l ) {
			$w   = '' !== $l[1] ? '<a href="' . esc_url( home_url( $l[1] ) ) . '">' . esc_html( $l[0] ) . '</a>' : '<span class="soon">' . esc_html( $l[0] ) . '</span>';
			$li .= '<li>' . $w . ( '' !== $l[2] ? '<small>' . esc_html( $l[2] ) . '</small>' : '' ) . '</li>';
		}
		if ( ! empty( $legal ) ) {
			$li   .= '<li><span class="soon">' . esc_html( $legal[0][0] ) . '</span> · <a href="#blf-disclaimer">Disclaimer</a> · <span class="soon">' . esc_html( $legal[1][0] ) . '</span></li>';
			$legal = array();
		}
		$cols .= '<nav class="blf-col" aria-label="' . esc_attr( $head ) . '"><h3>' . esc_html( $head ) . '</h3><ul' . ( 'Topics' === $head ? ' class="blf-topics"' : '' ) . '>' . $li . '</ul></nav>';
	}
	$css = '.site-footer,.elementor-location-footer{display:none!important}'
		. '.blf{background:#1B2A4A;color:#fff;border-top:4px solid #D4A017;font-family:Calibri,"Segoe UI",Arial,sans-serif;clear:both}'
		. '.blf a{color:#fff;text-decoration:none}.blf a:hover,.blf a:focus{text-decoration:underline;text-decoration-color:#D4A017}'
		. '.blf-join{background:#22345A;border-bottom:1px solid rgba(255,255,255,.12)}'
		. '.blf-in{max-width:1100px;margin:0 auto;padding:18px 22px;display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap}'
		. '.blf-join p{margin:0;font-size:16px;line-height:1.4;max-width:640px;color:#fff}.blf-join p b{color:#D4A017}'
		. '.blf a.blf-btn{display:inline-block;background:#DCE7F5;color:#1B2A4A;font-weight:700;border-radius:6px;padding:10px 18px;white-space:nowrap}.blf a.blf-btn:hover{background:#C3D5EE;text-decoration:none}'
		. '.blf-cols{max-width:1100px;margin:0 auto;padding:26px 22px 8px;display:grid;grid-template-columns:repeat(4,1fr);gap:22px}'
		. '.blf-col h3{font-family:Cambria,Georgia,serif;font-size:15px;letter-spacing:.08em;text-transform:uppercase;color:#D4A017;margin:0 0 10px;padding-bottom:6px;border-bottom:1px solid rgba(212,160,23,.45)}'
		. '.blf-col ul{list-style:none;margin:0;padding:0}.blf-col li{margin:0 0 7px;font-size:15px;line-height:1.3;color:#fff}'
		. '.blf-col li small{display:block;color:#B9C4D8;font-size:12.5px}.blf .soon{color:#B9C4D8}.blf .soon:after{content:" · soon";font-size:12px}'
		. '.blf-bottom{max-width:1100px;margin:0 auto;padding:14px 22px 22px;border-top:1px solid rgba(255,255,255,.14);display:grid;grid-template-columns:1fr auto;gap:10px 24px;align-items:start}'
		. '.blf-motto{font-family:Cambria,Georgia,serif;font-style:italic;font-size:15px;color:#E8ECF4;margin:0}'
		. '.blf-social{display:flex;gap:10px;justify-content:flex-end}.blf-social a{border:1px solid rgba(255,255,255,.35);border-radius:6px;padding:5px 10px;font-size:13.5px}'
		. '.blf-sites{font-weight:700;margin:0;font-size:15px;color:#fff}.blf-sites span{color:#D4A017}'
		. '.blf-legal{grid-column:1/-1;color:#B9C4D8;font-size:12.5px;line-height:1.45;margin:0}'
		. '@media(max-width:760px){.blf-cols,.blf-bottom{grid-template-columns:1fr}.blf-social{justify-content:flex-start}.blf-col{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.12);border-radius:8px;padding:12px 14px}.blf-topics{columns:2;column-gap:14px}}';
	return '<style id="blts-footer">' . $css . '</style><footer class="blf" aria-label="Site footer">'
		. '<div class="blf-join"><div class="blf-in"><p><b>Join Us.</b> We need one person in every Kansas county. Your first job takes about ten minutes. No spam. No fundraising blasts. No third-party lists.</p><a class="blf-btn" href="' . esc_url( home_url( '/first-job/' ) ) . '">Start your first job</a></div></div>'
		. '<div class="blf-cols">' . $cols . '</div>'
		. '<div class="blf-bottom"><p class="blf-motto">Liberty is a mind held captive by the Word of God. Good civil government is achieved by defending the Crown Rights of King Jesus.</p>'
		. '<div class="blf-social"><a href="https://www.facebook.com/groups/1335775467621542" aria-label="Facebook group">Facebook</a><a href="https://x.com/mrfairtax" aria-label="X (formerly Twitter)">X</a></div>'
		. '<p class="blf-sites">BlueprintLiberty.com <span>·</span> RuntimeRepublic.com</p>'
		. '<p class="blf-legal" id="blf-disclaimer">© ' . esc_html( gmdate( 'Y' ) ) . ' Lean Office Pro LLC. Essays marked CC BY 4.0 may be shared with credit. Everything on BlueprintLiberty.com is for entertainment and educational purposes only. It is not legal or tax advice. Information is valid only as of the date it was published or last checked; laws, forms and deadlines change, so confirm with the official source before you act.</p></div></footer>';
}

add_action( 'wp_footer', function () {
	if ( blts_ft_on() && ! is_admin() ) {
		echo blts_ft_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts
	}
}, 1 );
