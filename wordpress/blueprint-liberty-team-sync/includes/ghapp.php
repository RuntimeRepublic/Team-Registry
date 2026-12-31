<?php
/**
 * 0.58.0 (James, 2026-12-31; claude/GitHub-Optional-Team-Tools-Brainstorm.md): one GitHub App instead of per-job tokens.
 *
 * App "Blueprint Liberty Bot" (App ID 6481934, RuntimeRepublic, all repositories; Contents, Issues and
 * Pull requests read/write). Its private key is a file OUTSIDE the web folder:
 *   default  <folder that holds public_html>/blueprint-liberty-bot.pem   (permissions 600)
 *   override define( 'BLTS_GH_APP_KEY_FILE', '/full/path.pem' ) and/or define( 'BLTS_GH_APP_ID', '...' ) in wp-config.php
 * The site signs a 9-minute app key, swaps it for a 1-hour installation key, and caches that for 50 minutes.
 * Nothing secret is stored in the database except that short-lived key; the private key never leaves the file.
 * Votes, drafts and comments then show as "blueprint-liberty-bot[bot]" on GitHub, not as a person.
 * The old tokens (BLTS_VOTE_TOKEN, BLTS_DRAFTS_TOKEN, BLTS_TEAMS_TOKEN) still work as a fallback until removed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_GH_APP_DEFAULT_ID = '6481934';
const BLTS_GH_ORG            = 'RuntimeRepublic';

function blts_ghapp_id() {
	return defined( 'BLTS_GH_APP_ID' ) && '' !== (string) BLTS_GH_APP_ID ? (string) BLTS_GH_APP_ID : BLTS_GH_APP_DEFAULT_ID;
}

function blts_ghapp_key_file() {
	return defined( 'BLTS_GH_APP_KEY_FILE' ) ? (string) BLTS_GH_APP_KEY_FILE : dirname( rtrim( ABSPATH, '/' ) ) . '/blueprint-liberty-bot.pem';
}

function blts_b64url( $s ) {
	return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
}

/** A signed app key (JWT, RS256), or '' if the key file is missing or unreadable. */
function blts_ghapp_jwt() {
	$file = blts_ghapp_key_file();
	if ( ! is_readable( $file ) || ! function_exists( 'openssl_sign' ) ) {
		return '';
	}
	$key = openssl_pkey_get_private( (string) file_get_contents( $file ) );
	if ( ! $key ) {
		return '';
	}
	$now  = time();
	$data = blts_b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . blts_b64url( wp_json_encode( array( 'iat' => $now - 60, 'exp' => $now + 540, 'iss' => blts_ghapp_id() ) ) );
	$sig  = '';
	if ( ! openssl_sign( $data, $sig, $key, OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	return $data . '.' . blts_b64url( $sig );
}

function blts_ghapp_call( $method, $path, $bearer ) {
	$res  = wp_remote_request( 'https://api.github.com' . $path, array(
		'method'  => $method,
		'timeout' => 15,
		'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync', 'Authorization' => 'Bearer ' . $bearer ),
	) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$data = $code ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
	return array( 'code' => $code, 'data' => is_array( $data ) ? $data : null );
}

/** A 1-hour installation key for the RuntimeRepublic org, cached 50 minutes; '' when the app isn't set up. */
function blts_ghapp_token() {
	$t = get_transient( 'blts_ghapp_token' );
	if ( is_string( $t ) && '' !== $t ) {
		return $t;
	}
	if ( get_transient( 'blts_ghapp_fail' ) ) {
		return ''; // don't hammer GitHub after a failure; try again in 10 minutes
	}
	$jwt = blts_ghapp_jwt();
	$tok = '';
	$why = $jwt ? '' : 'key file missing or unreadable';
	if ( $jwt ) {
		$inst = blts_ghapp_call( 'GET', '/orgs/' . BLTS_GH_ORG . '/installation', $jwt );
		$id   = (int) ( $inst['data']['id'] ?? 0 );
		$why  = $id ? '' : 'app not installed on ' . BLTS_GH_ORG . ' (HTTP ' . $inst['code'] . ')';
		if ( $id ) {
			$r   = blts_ghapp_call( 'POST', '/app/installations/' . $id . '/access_tokens', $jwt );
			$tok = (string) ( $r['data']['token'] ?? '' );
			$why = $tok ? '' : 'GitHub refused the installation key (HTTP ' . $r['code'] . ')';
			update_option( 'blts_ghapp_status', array( 'at' => time(), 'installation' => $id, 'repos' => (string) ( $inst['data']['repository_selection'] ?? '' ), 'perms' => (array) ( $inst['data']['permissions'] ?? array() ), 'error' => $why ), false );
		}
	}
	if ( $tok ) {
		set_transient( 'blts_ghapp_token', $tok, 50 * MINUTE_IN_SECONDS );
	} else {
		set_transient( 'blts_ghapp_fail', 1, 10 * MINUTE_IN_SECONDS );
		update_option( 'blts_ghapp_status', array( 'at' => time(), 'error' => $why ), false );
	}
	return $tok;
}

/** The app's GitHub login, e.g. "blueprint-liberty-bot[bot]" (comments by this login are the site's). */
function blts_ghapp_login() {
	$s = get_option( 'blts_ghapp_slug', '' );
	if ( '' === $s ) {
		$jwt = blts_ghapp_jwt();
		if ( $jwt ) {
			$r = blts_ghapp_call( 'GET', '/app', $jwt );
			$s = (string) ( $r['data']['slug'] ?? '' );
			if ( $s ) {
				update_option( 'blts_ghapp_slug', $s, false );
			}
		}
	}
	return $s ? strtolower( $s ) . '[bot]' : '';
}

/** One line for Tools > Team Sync. */
function blts_ghapp_status_html() {
	$tok = blts_ghapp_token();
	$st  = (array) get_option( 'blts_ghapp_status', array() );
	if ( $tok ) {
		$p = array();
		foreach ( (array) ( $st['perms'] ?? array() ) as $k => $v ) {
			$p[] = $k . ': ' . $v;
		}
		return '<p><b>GitHub App:</b> &#10004; connected as ' . esc_html( blts_ghapp_login() ) . ' (installation ' . (int) ( $st['installation'] ?? 0 ) . ', ' . esc_html( (string) ( $st['repos'] ?? '' ) ) . ' repositories; ' . esc_html( implode( ', ', $p ) ) . ').</p>';
	}
	return '<p><b>GitHub App:</b> &#10006; not connected: ' . esc_html( (string) ( $st['error'] ?? 'not checked yet' ) ) . '. Key file expected at <code>' . esc_html( blts_ghapp_key_file() ) . '</code>. Old tokens are used meanwhile.</p>';
}
