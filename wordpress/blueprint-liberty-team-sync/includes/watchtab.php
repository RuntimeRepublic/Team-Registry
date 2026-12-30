<?php
/**
 * 0.50.0: the "Watch" tab on each team's page.
 *
 * Lists the team's human + AI watch duties from its own GitHub repo (watch/duties/*.json, format watch-duty/1,
 * the standard in Team-Registry watch/SPEC.md). Read-only: taking a duty is a pull request in the team repo.
 * Call signs only. Cached for an hour; Run now and every plugin update clear it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The team's duties, cleaned: array( rows, total, active, open ), or null when the repo has no watch folder yet. */
function blts_watch_duties( $team ) {
	$repo = (string) ( $team['repo'] ?? '' );
	if ( ! preg_match( '#^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$#', $repo ) ) {
		return null;
	}
	$key = 'blts_watch_' . md5( $repo );
	$c   = get_transient( $key );
	if ( is_array( $c ) ) {
		return $c['none'] ?? false ? null : $c;
	}
	$list = blts_gh_json( 'https://api.github.com/repos/' . $repo . '/contents/watch/duties' );
	if ( ! is_array( $list ) ) {
		set_transient( $key, array( 'none' => true ), HOUR_IN_SECONDS );
		return null;
	}
	$rows = array();
	foreach ( array_slice( $list, 0, 40 ) as $f ) {
		$name = (string) ( $f['name'] ?? '' );
		if ( 'file' !== ( $f['type'] ?? '' ) || ! preg_match( '/^[a-z0-9-]+\.json$/', $name ) ) {
			continue;
		}
		$row = blts_watch_duty_row( blts_gh_json( blts_raw_url( $repo, 'watch/duties/' . $name ) ) );
		if ( $row ) {
			$row['file'] = 'https://github.com/' . $repo . '/blob/main/watch/duties/' . $name;
			$rows[]      = $row;
		}
	}
	$out = blts_watch_sort( $rows );
	set_transient( $key, $out, HOUR_IN_SECONDS );
	return $out;
}

/** Status in a shape and a word (never color alone). */
function blts_watch_status_html( $s ) {
	$map = array(
		'active' => array( '<circle r="6" fill="#D4A017"/>', 'Active' ),
		'open'   => array( '<circle r="5.5" fill="none" stroke="#e8eefc" stroke-width="2"/>', 'Open' ),
		'paused' => array( '<rect x="-5" y="-6" width="3.5" height="12" fill="#e8eefc"/><rect x="1.5" y="-6" width="3.5" height="12" fill="#e8eefc"/>', 'Paused' ),
	);
	$m = $map[ $s ] ?? $map['open'];
	return '<svg class="doti" viewBox="-8 -8 16 16" aria-hidden="true">' . $m[0] . '</svg> ' . esc_html( $m[1] );
}

function blts_watch_tab_html( $team ) {
	$sec   = array( 'lead' => 'Lead item', 'on-board' => 'On board', 'committee' => 'Committees', 'washington' => 'Washington this week', 'action' => 'Action', 'none' => '–' );
	$names = array_filter( array_map( 'blts_watch_label', (array) ( $team['watches'] ?? array() ) ) );
	$h     = '<div class="blts-watch"><h3>What ' . esc_html( (string) $team['name'] ) . ' watches</h3>';
	$h    .= '<p><b>On the map:</b> ' . ( $names ? esc_html( implode( ' · ', $names ) ) : 'nothing yet' ) . ' (<a href="' . esc_url( blts_map_page_url() ) . '">see the map</a>)</p>';
	$d     = blts_watch_duties( $team );
	$repo  = 'https://github.com/' . (string) $team['repo'];
	if ( ! $d || ! $d['total'] ) {
		$h .= '<p>This team hasn\'t listed its watch duties yet. A duty is one thing the team watches, kept by one human with their own AI, reported every week. '
			. '<a href="https://github.com/RuntimeRepublic/Team-Registry/blob/main/watch/SPEC.md" target="_blank" rel="noopener">How watch duties work ↗</a></p>';
		return $h . '</div>';
	}
	$h .= '<p><b>' . (int) $d['active'] . ' of ' . (int) $d['total'] . ' duties filled</b>' . ( $d['open'] ? ' · ' . (int) $d['open'] . ' open: take one and pair it with your own AI.' : '.' ) . '</p>';
	$h .= '<div class="blts-watchtbl"><table><thead><tr><th>Duty</th><th>Counts toward</th><th>Who (human + AI)</th><th>How often</th><th>In The Watch</th><th>Status</th></tr></thead><tbody>';
	foreach ( $d['rows'] as $r ) {
		$who = $r['human'] ? esc_html( $r['human'] ) . ( $r['ai'] ? ' + ' . esc_html( $r['ai'] ) . ( 'scheduled' === $r['mode'] ? ' (scheduled)' : '' ) : '' ) . ( $r['backup'] ? '<br><small>Backup: ' . esc_html( $r['backup'] ) . '</small>' : '' ) : '<i>Open</i>';
		$h  .= '<tr><td><a href="' . esc_url( $r['file'] ) . '" target="_blank" rel="noopener">' . esc_html( $r['what'] ? $r['what'] : $r['id'] ) . '</a></td>'
			. '<td>' . esc_html( $r['watches'] ? $r['watches'] : '–' ) . '</td>'
			. '<td>' . $who . '</td>'
			. '<td>' . esc_html( ucfirst( $r['cadence'] ) ) . '</td>'
			. '<td>' . esc_html( $sec[ $r['newsletter'] ] ?? '–' ) . '</td>'
			. '<td>' . blts_watch_status_html( $r['status'] ) . ( $r['voted'] ? '' : '<br><small>Team vote pending</small>' ) . '</td></tr>';
	}
	$h .= '</tbody></table></div>';
	$h .= '<p class="muted"><b>Take a duty:</b> open a pull request in <a href="' . esc_url( $repo . '/tree/main/watch' ) . '" target="_blank" rel="noopener">the team\'s watch folder ↗</a> that puts your call sign and AI in one open duty. One duty per active member. Every report is checked by a second member before it goes into The Watch, every Saturday.</p>';
	return $h . '</div>';
}

function blts_watch_css() {
	return '<style>.blts-watch{background:#0f1a30;color:#e8eefc;border-radius:12px;padding:16px 18px;margin:12px 0}.blts-watch h3{color:#D4A017;margin:0 0 8px}.blts-watch a{color:#9cc3ff}.blts-watch .muted{color:#c9d3e6;font-size:14px}'
		. '.blts-watchtbl{overflow-x:auto}.blts-watch table{width:100%;border-collapse:collapse;font-size:14px}.blts-watch th{text-align:left;color:#D4A017;border-bottom:2px solid #D4A017;padding:6px}.blts-watch td{border-bottom:1px solid #2a3a5c;padding:6px;vertical-align:top}'
		. '.blts-watch .doti{width:14px;height:14px;vertical-align:-2px}</style>';
}

add_action( 'bp_init', function () {
	if ( ! class_exists( 'BP_Group_Extension' ) || class_exists( 'BLTS_Watch_Tab' ) ) {
		return;
	}
	class BLTS_Watch_Tab extends BP_Group_Extension {
		public function __construct() {
			$slug  = function_exists( 'bp_get_current_group_slug' ) ? (string) bp_get_current_group_slug() : '';
			$teams = function_exists( 'blts_teams' ) ? blts_teams() : array();
			parent::init( array(
				'slug'              => 'watch',
				'name'              => 'Watch',
				'nav_item_position' => 35,
				'enable_nav_item'   => '' !== $slug && isset( $teams[ $slug ] ),
				'screens'           => array( 'create' => array( 'enabled' => false ), 'edit' => array( 'enabled' => false ), 'admin' => array( 'enabled' => false ) ),
			) );
		}
		public function display( $group_id = null ) {
			$teams = blts_teams();
			$slug  = (string) bp_get_current_group_slug();
			if ( isset( $teams[ $slug ] ) ) {
				echo blts_watch_css() . blts_watch_tab_html( $teams[ $slug ] ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
			}
		}
	}
	bp_register_group_extension( 'BLTS_Watch_Tab' );
} );
