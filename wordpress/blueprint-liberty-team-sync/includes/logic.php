<?php
/**
 * Pure helpers for Blueprint Liberty Team Sync. No WordPress calls here, so they can be tested alone.
 */
if ( ! defined( 'BLTS_LOGIC' ) ) {
	define( 'BLTS_LOGIC', 1 );

	/** Turn a GitHub contents listing into a list of lower-case GitHub logins (one per members/<login>.md file). */
	function blts_logins_from_listing( $listing ) {
		$out = array();
		if ( ! is_array( $listing ) ) {
			return $out;
		}
		foreach ( $listing as $item ) {
			if ( ! is_array( $item ) || ( $item['type'] ?? '' ) !== 'file' ) {
				continue;
			}
			$name = (string) ( $item['name'] ?? '' );
			if ( ! preg_match( '/^([A-Za-z0-9](?:[A-Za-z0-9-]{0,38}))\.md$/', $name, $m ) ) {
				continue;
			}
			if ( strtolower( $m[1] ) === 'readme' ) {
				continue;
			}
			$out[] = strtolower( $m[1] );
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/**
	 * Decide who to add and remove.
	 * $roster: lower-case logins from GitHub. $linked: map user_id => lower-case login (site members with a GitHub username).
	 * $current: user_ids now in the group. $admins: user_ids who are group admins (never removed).
	 */
	function blts_plan( $roster, $linked, $current, $admins, $cap = 13 ) {
		$want = array();
		foreach ( $linked as $uid => $login ) {
			if ( in_array( strtolower( $login ), $roster, true ) ) {
				$want[] = (int) $uid;
			}
		}
		$current = array_map( 'intval', $current );
		$admins  = array_map( 'intval', $admins );
		$add     = array_values( array_diff( $want, $current ) );
		$remove  = array_values( array_diff( array_diff( $current, $want ), $admins ) );
		$after   = count( array_unique( array_merge( array_diff( $current, $remove ), $add ) ) );
		$unmatched = array_values( array_diff( $roster, array_map( 'strtolower', array_values( $linked ) ) ) );
		sort( $add );
		sort( $remove );
		return array(
			'add'       => $add,
			'remove'    => $remove,
			'after'     => $after,
			'over_cap'  => $after > $cap,
			'unmatched' => count( $unmatched ),
		);
	}

	/** Check a team file from GitHub. Returns a clean array, or null if anything is off. */
	function blts_valid_team( $t ) {
		if ( ! is_array( $t ) ) {
			return null;
		}
		$slug = strtolower( (string) ( $t['slug'] ?? '' ) );
		$name = trim( (string) ( $t['name'] ?? '' ) );
		$repo = (string) ( $t['repo'] ?? '' );
		$level = strtolower( (string) ( $t['level'] ?? '' ) );
		$path_ok = function ( $p ) {
			return is_string( $p ) && preg_match( '#^[A-Za-z0-9._/-]{1,120}$#', $p ) && false === strpos( $p, '..' ) && '/' !== substr( $p, 0, 1 );
		};
		if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,48}[a-z0-9])?$/', $slug ) || '' === $name || strlen( $name ) > 80 ) {
			return null;
		}
		if ( ! preg_match( '#^[A-Za-z0-9-]{1,39}/[A-Za-z0-9._-]{1,100}$#', $repo ) || ! in_array( $level, array( 'federal', 'state', 'county', 'city', 'school' ), true ) ) {
			return null;
		}
		$members = $t['members_path'] ?? 'members';
		$activity = $t['activity_path'] ?? 'data/activity.json';
		if ( ! $path_ok( $members ) || ! $path_ok( $activity ) ) {
			return null;
		}
		$topics = array();
		foreach ( (array) ( $t['topics'] ?? array() ) as $tp ) {
			$tp = strtolower( (string) $tp );
			if ( preg_match( '/^[a-z0-9-]{1,40}$/', $tp ) ) {
				$topics[] = $tp;
			}
		}
		return array(
			'slug'          => $slug,
			'name'          => $name,
			'level'         => $level,
			'place'         => substr( trim( (string) ( $t['place'] ?? '' ) ), 0, 80 ),
			'topics'        => array_slice( array_values( array_unique( $topics ) ), 0, 8 ),
			'goal'          => substr( trim( (string) ( $t['goal'] ?? '' ) ), 0, 300 ),
			'repo'          => $repo,
			'members_path'  => trim( $members, '/' ),
			'activity_path' => $activity,
			'roster'        => ( 'callsign' === ( $t['roster'] ?? '' ) ) ? 'callsign' : 'login',
			'status'        => in_array( $t['status'] ?? '', array( 'on-track', 'needs-help', 'paused' ), true ) ? $t['status'] : '',
			// 0.49.0: which legislatures the team watches, like "KS-legislature" or "US-congress" (capital stars).
			'watches'       => array_values( array_filter( array_map( 'strval', (array) ( $t['watches'] ?? array() ) ), function ( $w ) {
				return (bool) preg_match( '/^([A-Z]{2}-legislature|[A-Z]{2}-(county|city)-[a-z0-9-]+|[A-Z]{2}-usd-[0-9]{3}|[A-Z]{2}-school-[a-z0-9-]+|US-congress|US-executive|US-senate|US-house|US-dept-[a-z]+)$/', $w ); // 0.49.2: Congress too
			} ) ),
		);
	}

	/**
	 * Where a team's map should open, from its level and place (0.23.0).
	 * state: "Kansas" · county: "Sedgwick County, Kansas" · city or school: "Wichita, Sedgwick County, Kansas"
	 * (the county is optional). Returns array( st, county, name ), or null for national teams and unreadable places.
	 */
	function blts_place_parts( $team ) {
		$level = (string) ( $team['level'] ?? '' );
		$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $team['place'] ?? '' ) ) ), 'strlen' ) );
		if ( 'federal' === $level || ! $parts ) {
			return null;
		}
		$state = end( $parts );
		$key   = blts_county_key( 'x, ' . $state );
		if ( ! $key ) {
			return null;
		}
		$st     = substr( $key, 0, 2 );
		$county = '';
		if ( 'county' === $level && count( $parts ) > 1 ) {
			$county = $parts[0];
		} elseif ( in_array( $level, array( 'city', 'school' ), true ) && count( $parts ) > 2 ) {
			$county = $parts[ count( $parts ) - 2 ];
		}
		$ck = $county ? blts_county_key( $county . ', ' . $state ) : null;
		return array(
			'st'     => $st,
			'county' => $ck ? substr( $ck, 3 ) : '',
			'name'   => in_array( $level, array( 'city', 'school' ), true ) && count( $parts ) > 1 ? $parts[0] : '',
		);
	}

	/** Bounding box of a path made of absolute M/L points, or null. */
	function blts_path_bbox( $d ) {
		if ( ! preg_match_all( '/(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', (string) $d, $m ) ) {
			return null;
		}
		$x = array_map( 'floatval', $m[1] );
		$y = array_map( 'floatval', $m[2] );
		return array( min( $x ), min( $y ), max( $x ), max( $y ) );
	}

	/** The one boundary whose name matches a city or school district: by district number first, then by plain name. */
	function blts_match_place( $name, $features ) {
		$plain = function ( $n ) {
			$n = preg_replace( '/\b(unified|public|independent|school|schools|district|usd|isd|city of|no)\b|[^a-z ]/', ' ', strtolower( $n ) );
			return trim( preg_replace( '/\s+/', ' ', $n ) );
		};
		$num  = preg_match( '/(\d+)\s*$/', $name, $m ) ? (int) $m[1] : 0;
		$hits = array();
		foreach ( (array) $features as $f ) {
			$fn = (string) ( $f['name'] ?? '' );
			if ( $num ? ( preg_match( '/(\d+)\s*$/', $fn, $m ) && (int) $m[1] === $num ) : ( '' !== $plain( $name ) && $plain( $fn ) === $plain( $name ) ) ) {
				$hits[] = $f;
			}
		}
		return 1 === count( $hits ) ? $hits[0] : null;
	}

	/** Slugs of teams similar to $team: a shared topic tag, or the same level and place. */
	function blts_similar_slugs( $team, $all ) {
		$out = array();
		foreach ( $all as $o ) {
			if ( $o['slug'] === $team['slug'] ) {
				continue;
			}
			$shared = array_intersect( $team['topics'], $o['topics'] );
			$same   = $o['level'] === $team['level'] && '' !== $team['place'] && strtolower( $o['place'] ) === strtolower( $team['place'] );
			if ( $shared || $same ) {
				$out[] = $o['slug'];
			}
		}
		sort( $out );
		return $out;
	}

	/** "Sedgwick County, KS" or "Sedgwick, Kansas" => "KS|sedgwick". Null if it can't be read. */
	function blts_county_key( $text ) {
		static $states = array( 'alabama' => 'AL', 'alaska' => 'AK', 'arizona' => 'AZ', 'arkansas' => 'AR', 'california' => 'CA', 'colorado' => 'CO', 'connecticut' => 'CT', 'delaware' => 'DE', 'district of columbia' => 'DC', 'florida' => 'FL', 'georgia' => 'GA', 'hawaii' => 'HI', 'idaho' => 'ID', 'illinois' => 'IL', 'indiana' => 'IN', 'iowa' => 'IA', 'kansas' => 'KS', 'kentucky' => 'KY', 'louisiana' => 'LA', 'maine' => 'ME', 'maryland' => 'MD', 'massachusetts' => 'MA', 'michigan' => 'MI', 'minnesota' => 'MN', 'mississippi' => 'MS', 'missouri' => 'MO', 'montana' => 'MT', 'nebraska' => 'NE', 'nevada' => 'NV', 'new hampshire' => 'NH', 'new jersey' => 'NJ', 'new mexico' => 'NM', 'new york' => 'NY', 'north carolina' => 'NC', 'north dakota' => 'ND', 'ohio' => 'OH', 'oklahoma' => 'OK', 'oregon' => 'OR', 'pennsylvania' => 'PA', 'rhode island' => 'RI', 'south carolina' => 'SC', 'south dakota' => 'SD', 'tennessee' => 'TN', 'texas' => 'TX', 'utah' => 'UT', 'vermont' => 'VT', 'virginia' => 'VA', 'washington' => 'WA', 'west virginia' => 'WV', 'wisconsin' => 'WI', 'wyoming' => 'WY', 'puerto rico' => 'PR' );
		$text = strtolower( trim( wp_strip_all_tags_safe( (string) $text ) ) );
		if ( ! preg_match( '/^(.+?)\s*,\s*([a-z .]+)$/', $text, $m ) ) {
			return null;
		}
		$st = trim( str_replace( '.', '', $m[2] ) );
		if ( 2 === strlen( $st ) && in_array( strtoupper( $st ), $states, true ) ) {
			$st = strtoupper( $st );
		} elseif ( isset( $states[ $st ] ) ) {
			$st = $states[ $st ];
		} else {
			return null;
		}
		$county = preg_replace( '/\s+(county|parish|borough|census area|city and borough|municipality)$/', '', trim( $m[1] ) );
		$county = preg_replace( '/^st\.?\s+/', 'st. ', $county );
		return '' === $county ? null : $st . '|' . $county;
	}

	/** Plain-text strip that works without WordPress (for tests). */
	function wp_strip_all_tags_safe( $s ) {
		return trim( preg_replace( '/<[^>]*>/', '', $s ) );
	}

	/**
	 * Group people by county for the map. $people: list of array( call sign, county key ).
	 * $points: map county key => array( x, y ). Unknown counties are counted, not pinned.
	 */
	function blts_pins( $people, $points ) {
		$pins = array();
		$unplaced = 0;
		foreach ( $people as $p ) {
			list( $name, $key ) = $p;
			if ( ! $key || ! isset( $points[ $key ] ) ) {
				$unplaced++;
				continue;
			}
			if ( ! isset( $pins[ $key ] ) ) {
				$pins[ $key ] = array( 'key' => $key, 'x' => $points[ $key ][0], 'y' => $points[ $key ][1], 'names' => array() );
			}
			$pins[ $key ]['names'][] = $name;
		}
		ksort( $pins );
		foreach ( $pins as &$pin ) {
			sort( $pin['names'] );
		}
		return array( 'pins' => array_values( $pins ), 'unplaced' => $unplaced );
	}

	/** Only keep https://github.com/ links from the activity file. */
	function blts_safe_link( $url ) {
		return ( is_string( $url ) && preg_match( '~^https://github\.com/[A-Za-z0-9._/#?=&-]+$~', $url ) ) ? $url : '';
	}

	/** Clean the extra registry fields (story, calendar, state, ideas) for display. */
	/** The Log tab: the team's own feed plus work logged in Team-Registry, newest first. */
	function blts_log_events( $events, $work ) {
		$all = array_values( array_merge( (array) $work, (array) $events ) );
		$i   = array_keys( $all );
		usort( $i, function ( $a, $b ) use ( $all ) {
			return strcmp( (string) ( $all[ $b ]['date'] ?? '' ), (string) ( $all[ $a ]['date'] ?? '' ) ) ?: $a - $b;
		} );
		return array_map( function ( $k ) use ( $all ) {
			return $all[ $k ];
		}, $i );
	}

	function blts_extras( $e ) {
		$e   = is_array( $e ) ? $e : array();
		$str = function ( $v, $max ) {
			return substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags_safe( (string) $v ) ) ), 0, $max );
		};
		$date = function ( $v ) {
			return ( is_string( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ) ? $v : '';
		};
		$out = array( 'story' => array(), 'calendar' => array(), 'state' => null, 'ideas' => array(), 'work' => array(), 'days_left' => null, 'deadline' => '' );
		foreach ( array_slice( (array) ( $e['story'] ?? array() ), 0, 3 ) as $para ) {
			$para = $str( $para, 1500 );
			if ( '' !== $para ) {
				$out['story'][] = $para;
			}
		}
		foreach ( array_slice( (array) ( $e['calendar'] ?? array() ), 0, 12 ) as $ev ) {
			if ( ! is_array( $ev ) || '' === $date( $ev['date'] ?? '' ) ) {
				continue;
			}
			$link = (string) ( $ev['link'] ?? '' );
			$out['calendar'][] = array( 'date' => $ev['date'], 'time' => $str( $ev['time'] ?? '', 30 ), 'title' => $str( $ev['title'] ?? '', 90 ), 'link' => preg_match( '~^https://[^\s"<>]+$~', $link ) ? $link : '' );
		}
		foreach ( array_slice( (array) ( $e['work'] ?? array() ), 0, 40 ) as $w ) { // 0.42.0: work logged in Team-Registry
			if ( is_array( $w ) && '' !== $date( $w['date'] ?? '' ) && preg_match( '/^[A-Za-z0-9-]{1,39}$/', (string) ( $w['login'] ?? '' ) ) ) {
				$out['work'][] = array( 'date' => $w['date'], 'login' => $w['login'], 'type' => 'work', 'text' => $str( $w['text'] ?? '', 60 ), 'title' => $str( $w['title'] ?? '', 120 ), 'url' => blts_safe_link( $w['url'] ?? '' ) );
			}
		}
		$st = $e['state'] ?? null;
		if ( is_array( $st ) && is_array( $st['measures'] ?? null ) ) {
			$ms = array();
			foreach ( array_slice( $st['measures'], 0, 6 ) as $m ) {
				if ( ! is_array( $m ) || ! is_numeric( $m['target'] ?? null ) ) {
					continue;
				}
				$ms[] = array( 'name' => $str( $m['name'] ?? '', 60 ), 'now' => is_numeric( $m['now'] ?? null ) ? 0 + $m['now'] : null, 'target' => 0 + $m['target'], 'by' => $date( $m['by'] ?? '' ), 'unit' => $str( $m['unit'] ?? '', 20 ) );
			}
			$flow = array( 'current' => array(), 'future' => array() );
			foreach ( array( 'current', 'future' ) as $k ) {
				foreach ( array_slice( (array) ( $st['flow'][ $k ] ?? array() ), 0, 8 ) as $step ) {
					$flow[ $k ][] = $str( $step, 60 );
				}
			}
			$out['state'] = array( 'as_of' => $date( $st['as_of'] ?? '' ), 'measures' => $ms, 'flow' => $flow );
		}
		foreach ( array_slice( (array) ( $e['ideas'] ?? array() ), 0, 10 ) as $i ) {
			if ( ! is_array( $i ) ) {
				continue;
			}
			$out['ideas'][] = array( 'title' => $str( $i['title'] ?? '', 120 ), 'url' => blts_safe_link( $i['url'] ?? '' ), 'login' => preg_match( '/^[A-Za-z0-9-]{1,39}$/', (string) ( $i['login'] ?? '' ) ) ? $i['login'] : null, 'votes' => (int) ( $i['votes'] ?? 0 ), 'replies' => (int) ( $i['replies'] ?? 0 ), 'date' => $date( $i['date'] ?? '' ) );
		}
		$out['runtime']   = blts_runtime_clean( $e );
		$out['days_left'] = isset( $e['days_left'] ) && is_numeric( $e['days_left'] ) ? (int) $e['days_left'] : null;
		$out['deadline']  = $date( $e['deadline'] ?? '' );
		return $out;
	}

	/** Bar length for the now-vs-target chart, 0..100 (percent of target). */
	function blts_pct( $now, $target ) {
		if ( ! is_numeric( $now ) || ! is_numeric( $target ) || $target <= 0 ) {
			return 0;
		}
		return (int) max( 0, min( 100, round( 100 * $now / $target ) ) );
	}

	/** A member's district code, normalized to match the Census district file ("KS-4" => "04" for U.S. House). */
	function blts_district_code( $layer, $raw ) {
		if ( ! preg_match( '/(\d+)\D*$/', (string) $raw, $m ) ) {
			return null;
		}
		$n = (int) $m[1];
		switch ( $layer ) {
			case 'cd':
				return str_pad( (string) $n, 2, '0', STR_PAD_LEFT );
			case 'sldu':
			case 'sldl':
				return str_pad( (string) $n, 3, '0', STR_PAD_LEFT );
			case 'unsd':
				return (string) $n;
		}
		return null;
	}

	/**
	 * d3.geoAlbersUsa().scale(1300).translate([487.5, 305]): the projection the site's map uses (us-atlas).
	 * Returns array( x, y ) in map units, or null outside the lower 48, Alaska and Hawaii.
	 */
	function blts_albers_usa( $lon, $lat ) {
		$k  = 1300.0;
		$tx = 487.5;
		$ty = 305.0;
		$cea = function ( $lon, $lat, $rot, $center, $par, $scale, $trx, $try ) {
			$r  = M_PI / 180;
			$y0 = $par[0] * $r;
			$y1 = $par[1] * $r;
			$sy0 = sin( $y0 );
			$n   = ( $sy0 + sin( $y1 ) ) / 2;
			$c   = 1 + $sy0 * ( 2 * $n - $sy0 );
			$r0  = sqrt( $c ) / $n;
			$raw = function ( $l, $p ) use ( $n, $c, $r0 ) {
				$rr = sqrt( max( 0, $c - 2 * $n * sin( $p ) ) ) / $n;
				return array( $rr * sin( $l * $n ), $r0 - $rr * cos( $l * $n ) );
			};
			$norm = function ( $l ) {
				while ( $l > M_PI ) {
					$l -= 2 * M_PI;
				}
				while ( $l < -M_PI ) {
					$l += 2 * M_PI;
				}
				return $l;
			};
			$cc = $raw( $norm( $center[0] * $r ), $center[1] * $r );
			$pp = $raw( $norm( ( $lon + $rot ) * $r ), $lat * $r );
			return array( $trx + $scale * ( $pp[0] - $cc[0] ), $try - $scale * ( $pp[1] - $cc[1] ) );
		};
		$lower48 = $cea( $lon, $lat, 96, array( -0.6, 38.7 ), array( 29.5, 45.5 ), $k, $tx, $ty );
		$alaska  = $cea( $lon, $lat, 154, array( -2, 58.5 ), array( 55, 65 ), $k * 0.35, $tx - 0.307 * $k, $ty + 0.201 * $k );
		$hawaii  = $cea( $lon, $lat, 157, array( -3, 19.9 ), array( 8, 18 ), $k, $tx - 0.205 * $k, $ty + 0.212 * $k );
		if ( $lat >= 50 && $lon < -129 ) {
			return $alaska;
		}
		if ( $lat < 24 && $lon < -150 ) {
			return $hawaii;
		}
		if ( $lat >= 24 && $lat <= 50 && $lon >= -125 && $lon <= -66 ) {
			return $lower48;
		}
		return null;
	}

	/** A 5-digit US ZIP from text ("67205", "67205-1234", " 67205 "), else ''. ZIP+4 is cut to 5 digits on purpose. */
	function blts_zip5( $s ) {
		return preg_match( '/^\s*(\d{5})(?:-\d{4})?\s*$/', (string) $s, $m ) ? $m[1] : '';
	}

	/** login => call sign, keeping only well-formed pairs (lower-case GitHub login, 3-20 letters/digits). */
	function blts_clean_callsigns( $m ) {
		$out = array();
		foreach ( (array) $m as $login => $cs ) {
			$login = strtolower( (string) $login );
			if ( preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,38})$/', $login ) && preg_match( '/^[A-Za-z0-9]{3,20}$/', (string) $cs ) ) {
				$out[ $login ] = (string) $cs;
			}
		}
		return $out;
	}

	/* ---------- Member dots (0.25.0) ----------
	 * State: 'w' Monday of the last week counted, 'level', 'missed' weeks in a row, 'last' Monday of the last active
	 * week (or the week they started). Weeks run Monday to Sunday.
	 */

	function blts_monday( $ymd ) {
		$t = strtotime( $ymd . ' 00:00:00 UTC' );
		return gmdate( 'Y-m-d', $t - ( (int) gmdate( 'N', $t ) - 1 ) * 86400 );
	}

	function blts_add_days( $ymd, $n ) {
		return gmdate( 'Y-m-d', strtotime( $ymd . ' 00:00:00 UTC' ) + $n * 86400 );
	}

	/** A new team member: blue, with nothing counted before this week. */
	function blts_dot_start( $today ) {
		$m = blts_monday( $today );
		return array( 'w' => blts_add_days( $m, -7 ), 'level' => 0, 'missed' => 0, 'last' => $m );
	}

	/**
	 * 0.31.1 (James 2026-12-27, A): a member's first count starts at their first week of team work still in GitHub's
	 * 90-day feed, so earlier weeks count; with no work in the feed, the normal blue start.
	 */
	function blts_dot_start_from( $today, $weeks ) {
		$cut  = blts_monday( blts_add_days( $today, -90 ) );
		$seen = array_values( array_filter( (array) $weeks, function ( $w ) use ( $cut, $today ) {
			return is_string( $w ) && $w >= $cut && $w <= $today;
		} ) );
		if ( ! $seen ) {
			return blts_dot_start( $today );
		}
		sort( $seen );
		return array( 'w' => blts_add_days( $seen[0], -7 ), 'level' => 0, 'missed' => 0, 'last' => $seen[0] );
	}

	/** Count one week. */
	function blts_dot_step( $s, $week, $active ) {
		$s['w'] = $week;
		if ( $active ) {
			// After a miss, the first active week fills the ring back in at the same level; otherwise up one.
			$s['level']  = ( $s['missed'] > 0 && $s['level'] > 0 ) ? $s['level'] : $s['level'] + 1;
			$s['missed'] = 0;
			$s['last']   = $week;
			return $s;
		}
		$s['missed']++;
		if ( 0 === $s['missed'] % 2 && $s['level'] > 0 ) {
			$s['level']--;
		}
		if ( blts_dot_idle( $s, blts_add_days( $week, 7 ) ) >= 90 ) {
			$s['level'] = 0; // gone from the map: a later return starts over
		}
		return $s;
	}

	/** Days since the end of the last active week. */
	function blts_dot_idle( $s, $today ) {
		return (int) floor( ( strtotime( $today . ' UTC' ) - strtotime( blts_add_days( $s['last'], 6 ) . ' UTC' ) ) / 86400 );
	}

	/**
	 * Today's dot, and the state to save. The week in progress can only help: it counts once there is work in it, and is
	 * never a miss until it is over. The latest finished week is recounted each time and saved a week later,
	 * so late data from GitHub still counts. $weeks null = no data: nothing moves.
	 */
	function blts_dot_now( $s, $weeks, $today ) {
		$now     = blts_monday( $today );
		$settled = $s;
		if ( null !== $weeks ) {
			for ( $w = blts_add_days( $s['w'], 7 ); $w < $now; $w = blts_add_days( $w, 7 ) ) {
				$s = blts_dot_step( $s, $w, in_array( $w, $weeks, true ) );
				if ( $w < blts_add_days( $now, -7 ) ) {
					$settled = $s;
				}
			}
			if ( $s['w'] < $now && in_array( $now, $weeks, true ) ) {
				$s = blts_dot_step( $s, $now, true );
			}
		}
		$n   = (int) $s['level'];
		$mis = (int) $s['missed'];
		if ( blts_dot_idle( $s, $today ) >= 90 ) {
			$dot = array( 'kind' => 'hidden', 'level' => 0, 'text' => 'Away 90 days or more (not on the map)' );
		} elseif ( $mis >= 4 ) {
			$dot = array( 'kind' => 'gray', 'level' => $n, 'text' => 'Quiet for ' . $mis . ' weeks' );
		} elseif ( 0 === $n ) {
			$dot = array( 'kind' => 'blue', 'level' => 0, 'text' => 'Team member' );
		} elseif ( 1 === $mis % 2 ) {
			$dot = array( 'kind' => 'ring', 'level' => $n, 'text' => 'Level ' . $n . ', missed ' . ( 1 === $mis ? 'a week' : $mis . ' weeks' ) );
		} else {
			$dot = array( 'kind' => 'gold', 'level' => $n, 'text' => 'Level ' . $n . ( $mis ? ', missed ' . $mis . ' weeks' : '' ) );
		}
		return array( 'dot' => $dot, 'settled' => $settled );
	}

	/** Clean the active weeks from the registry feed; null when the feed has none. */
	function blts_clean_weeks( $m ) {
		if ( ! is_array( $m ) ) {
			return null;
		}
		$out = array();
		foreach ( $m as $login => $weeks ) {
			$login = strtolower( (string) $login );
			if ( preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,38})$/', $login ) && is_array( $weeks ) ) {
				$out[ $login ] = array_values( array_filter( $weeks, function ( $w ) {
					return is_string( $w ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $w ) && blts_monday( $w ) === $w;
				} ) );
			}
		}
		return $out;
	}

	/** What is wrong with a call sign, in plain English; '' when the form is fine. Same rules as Team-Registry/members. */
	function blts_callsign_problem( $cs ) {
		$cs = (string) $cs;
		if ( '' === $cs ) {
			return 'Please pick a call sign.';
		}
		if ( ! preg_match( '/^[A-Za-z0-9]{3,20}$/', $cs ) ) {
			return 'Use 3 to 20 letters and numbers, with no spaces or symbols.';
		}
		if ( ! preg_match( '/[A-Za-z]/', $cs ) ) {
			return 'Use at least one letter.';
		}
		if ( preg_match( '/^(wp)?admin(istrator)?$|^(root|system|support|moderator|webmaster|teambot|blueprintliberty|runtimerepublic)$|^member\d*$/i', $cs ) ) {
			return 'That call sign is reserved. Please pick another.';
		}
		return '';
	}

	/** 'team-member' when the login has a call sign AND is on a roster; otherwise 'member-at-large'. */
	function blts_member_level( $login, $callsigns, $roster ) {
		$login = strtolower( (string) $login );
		return ( '' !== $login && isset( $callsigns[ $login ] ) && in_array( $login, array_map( 'strtolower', (array) $roster ), true ) ) ? 'team-member' : 'member-at-large';
	}

	/**
	 * Roster file names to GitHub logins. 'login' rosters name files by GitHub username (Team America);
	 * 'callsign' rosters name them by call sign (repos whose rules forbid usernames, such as the
	 * Kansas-Property-Tax hub), matched through the approved call signs in Team-Registry/members.
	 */
	function blts_roster_logins( $names, $mode, $callsigns ) {
		$names = array_map( 'strtolower', (array) $names );
		if ( 'callsign' !== $mode ) {
			return array_values( array_unique( $names ) );
		}
		$by_cs = array();
		foreach ( (array) $callsigns as $login => $cs ) {
			$by_cs[ strtolower( (string) $cs ) ] = strtolower( (string) $login );
		}
		$out = array();
		foreach ( $names as $n ) {
			if ( isset( $by_cs[ $n ] ) ) {
				$out[] = $by_cs[ $n ];
			}
		}
		return array_values( array_unique( $out ) );
	}
}

if ( ! function_exists( 'blts_teams_tree' ) ) {
	/**
	 * Teams nested by place, for the Teams menu: United States (federal teams), then each
	 * state (state teams), then the counties, cities and school districts inside it.
	 * A team's state is the text after the last comma in its place ("Sedgwick County, Kansas").
	 * Returns a list of nodes: array( 'place', 'depth', 'teams' => list of team arrays ), in display order.
	 */
	function blts_teams_tree( $teams ) {
		$nation = array();
		$states = array();
		$locals = array();
		foreach ( (array) $teams as $t ) {
			if ( ! is_array( $t ) || empty( $t['slug'] ) ) {
				continue;
			}
			$level = $t['level'] ?? '';
			$place = trim( (string) ( $t['place'] ?? '' ) );
			if ( 'federal' === $level ) {
				$nation[] = $t;
			} elseif ( 'state' === $level ) {
				$states[ '' !== $place ? $place : 'Other' ][] = $t;
			} else {
				$cut   = strrpos( $place, ',' );
				$state = false !== $cut ? trim( substr( $place, $cut + 1 ) ) : 'Other';
				$local = '' !== $place ? $place : 'Other';
				$states += array( $state => array() );
				$locals[ $state ][ $local ][] = $t;
			}
		}
		$by_name = function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		};
		usort( $nation, $by_name );
		ksort( $states, SORT_STRING | SORT_FLAG_CASE );
		$out = array( array( 'place' => 'United States', 'depth' => 0, 'teams' => $nation ) );
		foreach ( $states as $state => $ts ) {
			usort( $ts, $by_name );
			$out[] = array( 'place' => $state, 'depth' => 1, 'teams' => $ts );
			$ls = $locals[ $state ] ?? array();
			ksort( $ls, SORT_STRING | SORT_FLAG_CASE );
			foreach ( $ls as $local => $lts ) {
				usort( $lts, $by_name );
				$out[] = array( 'place' => $local, 'depth' => 2, 'teams' => $lts );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'blts_status_label' ) ) {
	/** Shape plus word, never color alone. */
	function blts_status_label( $status ) {
		$m = array( 'on-track' => '● on track', 'needs-help' => '▲ needs help', 'paused' => '■ paused' );
		return $m[ $status ] ?? '';
	}
}

if ( ! function_exists( 'blts_hp_ok' ) ) {
	/**
	 * Sign-up spam guard: true when the hidden box is empty, the form's timestamp is genuine
	 * ($signed_ok) and at least 3 seconds passed since the form was shown.
	 */
	function blts_hp_ok( $filled, $t, $signed_ok, $now, $min_seconds = 3 ) {
		if ( '' !== trim( (string) $filled ) || ! $signed_ok || ! ctype_digit( (string) $t ) ) {
			return false;
		}
		return ( (int) $now - (int) $t ) >= $min_seconds;
	}
}

if ( ! function_exists( 'blts_debt_estimate' ) ) {
	/**
	 * 0.26.0: the profile's debt clock. $rows are Treasury "Debt to the Penny" records, newest first:
	 * list of array( 'record_date' => 'YYYY-MM-DD', 'tot_pub_debt_out_amt' => '40888775757971.12' ).
	 * Returns the latest official figure, its date, the moment it applies to (end of that day, UTC)
	 * and the average change per second across the records, or null if there is not enough data.
	 */
	function blts_debt_estimate( $rows ) {
		$ok = array();
		foreach ( (array) $rows as $r ) {
			$d = (string) ( $r['record_date'] ?? '' );
			$a = (string) ( $r['tot_pub_debt_out_amt'] ?? '' );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && is_numeric( $a ) && (float) $a > 0 ) {
				$ok[ $d ] = (float) $a;
			}
		}
		if ( count( $ok ) < 2 ) {
			return null;
		}
		krsort( $ok );
		$dates  = array_keys( $ok );
		$latest = $dates[0];
		$oldest = $dates[ count( $dates ) - 1 ];
		$secs   = strtotime( $latest . ' 00:00:00 UTC' ) - strtotime( $oldest . ' 00:00:00 UTC' );
		if ( $secs <= 0 ) {
			return null;
		}
		return array(
			'amount' => $ok[ $latest ],
			'date'   => $latest,
			'anchor' => strtotime( $latest . ' 00:00:00 UTC' ) + 86400,
			'rate'   => ( $ok[ $latest ] - $ok[ $oldest ] ) / $secs,
		);
	}

	/** The estimate at Unix time $t. */
	function blts_debt_at( $est, $t ) {
		return $est['amount'] + $est['rate'] * ( $t - $est['anchor'] );
	}

	/**
	 * 0.26.0: the profile finish line. Five steps; on one team roster is the finish, two more teams are stretch goals.
	 * Returns array( 'steps' => list of array( key, label, done ), 'done' => n, 'total' => 5, 'finished' => bool,
	 * 'next' => key of the first open step or '', 'stretch' => array( second team done, third team done ) ).
	 */
	function blts_finish_steps( $has_place, $has_callsign, $has_github, $team_count, $on_roster ) {
		$steps = array(
			array( 'account', 'Make your account', true ),
			array( 'place', 'Add your ZIP code and County, State', (bool) $has_place ),
			array( 'callsign', 'Pick your call sign', (bool) $has_callsign ),
			array( 'github', 'Join GitHub, add your GitHub username and verify it', (bool) $has_github ),
			array( 'team', 'Get on one team: the finish line', (bool) $on_roster ),
		);
		$done = 0;
		$next = '';
		foreach ( $steps as $s ) {
			if ( $s[2] ) {
				$done++;
			} elseif ( '' === $next ) {
				$next = $s[0];
			}
		}
		$n = (int) $team_count;
		return array(
			'steps'    => $steps,
			'done'     => $done,
			'total'    => count( $steps ),
			'finished' => (bool) $on_roster,
			'next'     => $next,
			'stretch'  => array( $on_roster && $n >= 2, $on_roster && $n >= 3 ),
		);
	}
}

if ( ! function_exists( 'blts_toc_rule' ) ) {
	/** 0.27.0: a post gets a Table of Contents only with at least 800 words and at least 4 section headings. */
	function blts_toc_rule( $words, $headings ) {
		return (int) $words >= 800 && (int) $headings >= 4;
	}
}

if ( ! function_exists( 'blts_login_target' ) ) {
	/**
	 * 0.28.0: where to land after sign-in. The profile, unless the person was on their way to a
	 * specific page (a link in an email, a members-only page). WordPress's default target, the
	 * dashboard (wp-admin), counts as no choice.
	 */
	function blts_login_target( $requested, $admin_url, $profile_url ) {
		$r = trim( (string) $requested );
		$a = rtrim( (string) $admin_url, '/' );
		if ( '' === $r || rtrim( $r, '/' ) === $a || rtrim( $r, '/' ) === $a . '/index.php' || '' === (string) $profile_url ) {
			return '' !== (string) $profile_url ? (string) $profile_url : $r;
		}
		return $r;
	}
}

if ( ! function_exists( 'blts_github_login' ) ) {
	/**
	 * 0.28.2: tidy what a member typed in the GitHub username box. Accepts "NewGuy-RR", "@NewGuy-RR" or a
	 * github.com profile link. Returns the login, or '' when it can't be a GitHub username
	 * (letters, digits and single hyphens, not starting or ending with a hyphen, up to 39 characters).
	 */
	function blts_github_login( $raw ) {
		$s = trim( (string) $raw );
		$s = preg_replace( '#^(https?://)?(www\.)?github\.com/#i', '', $s );
		$s = trim( ltrim( $s, '@' ), "/ \t" );
		return preg_match( '/^[A-Za-z0-9](?:[A-Za-z0-9]|-(?=[A-Za-z0-9])){0,38}$/', $s ) ? $s : '';
	}
}

if ( ! function_exists( 'blts_join_view' ) ) {
	/**
	 * 0.29.0 Ask to join: what a member sees on one team's page.
	 * $req: null or array( 'st' => 'wait'|'yes'|'no', 't' => asked time ). Returns one of:
	 * 'member' (already on the team), 'locked' (no GitHub username yet), 'ask', 'waiting', 'late' (waiting over 7 days,
	 * so it has moved up to Longbow), 'approved', 'denied'.
	 */
	function blts_join_view( $on_team, $has_github, $req, $now ) {
		if ( $on_team ) {
			return 'member';
		}
		if ( ! $has_github ) {
			return 'locked';
		}
		if ( ! is_array( $req ) || empty( $req['st'] ) ) {
			return 'ask';
		}
		if ( 'yes' === $req['st'] ) {
			return 'approved';
		}
		if ( 'no' === $req['st'] ) {
			return 'denied';
		}
		return ( (int) $now - (int) ( $req['t'] ?? $now ) ) > 7 * 86400 ? 'late' : 'waiting';
	}
}

if ( ! function_exists( 'blts_gh_new_file_url' ) ) {
	/** GitHub's "create a new file" page, filled in. Someone without write access gets a pull request instead. */
	function blts_gh_new_file_url( $repo, $dir, $filename, $value ) {
		$dir = trim( (string) $dir, '/' );
		return 'https://github.com/' . $repo . '/new/main' . ( '' !== $dir ? '/' . $dir : '' )
			. '?filename=' . rawurlencode( (string) $filename ) . '&value=' . rawurlencode( (string) $value );
	}
}

if ( ! function_exists( 'blts_roster_file' ) ) {
	/** The roster file for a new member: array( file name, text ). Call-sign rosters name the file by call sign. */
	function blts_roster_file( $roster, $callsign, $login, $date ) {
		$name = 'callsign' === $roster ? (string) $callsign : (string) $login;
		return array( $name . '.md', '# ' . $callsign . "\nRole: member\nJoined: " . $date . "\n" );
	}
}

if ( ! function_exists( 'blts_controls_catalog' ) ) {
	/** 0.30.0 Find a team: every control document a team can work toward, in list order. code => array( framework, short name ). */
	function blts_controls_catalog() {
		return array(
			'AGCL-000' => array( 'AGCL', '000 Scripture Chief' ),
			'AGCL-00A' => array( 'AGCL', '00A Alpha, Authority and Expiration' ),
			'AGCL-00B' => array( 'AGCL', '00B Bravo, Signal and Non-Interference' ),
			'AGCL-00C' => array( 'AGCL', '00C Charlie, Property Rights and Pooling' ),
			'AGCL-00D' => array( 'AGCL', '00D Delta, Exit and Disengagement' ),
			'AGCL-00E' => array( 'AGCL', '00E Echo, Debt and Intergenerational Liability' ),
			'AGCL-00F' => array( 'AGCL', '00F Foxtrot, Uncertainty and Black-Swan Stress' ),
			'AGCL-00G' => array( 'AGCL', '00G Golf, Transparency and Public Ledger' ),
			'AGCL-00H' => array( 'AGCL', '00H Hotel, Constitutional Compatibility' ),
			'AGCL-00I' => array( 'AGCL', '00I India, Enforcement and Remedy' ),
			'AGCL-00J' => array( 'AGCL', '00J Juliett, System Amendment and Version' ),
			'AGCL-00K' => array( 'AGCL', '00K Kilo, Citizen Supremacy and Border Integrity' ),
			'AGCL-00L' => array( 'AGCL', '00L Lima, Smoke Test and Citizen Trigger' ),
			'AGCL-00M' => array( 'AGCL', '00M Mike, Lesser Magistrate and Interposition' ),
			'NBBF-00'  => array( 'NBBF', '00 Control' ),
			'NBBF-01'  => array( 'NBBF', '01 Node Ontology' ),
			'NBBF-02'  => array( 'NBBF', '02 Definitions and Terms' ),
			'NBBF-03'  => array( 'NBBF', '03 Republican Government Model' ),
			'NBBF-04'  => array( 'NBBF', '04 System Structure Model' ),
			'NBBF-05'  => array( 'NBBF', '05 Authority Review and Reauthorization' ),
			'NBBF-06'  => array( 'NBBF', '06 Cost and Value Model' ),
			'NBBF-07'  => array( 'NBBF', '07 Audit and Performance Standards' ),
			'NBBF-08'  => array( 'NBBF', '08 Exit, Clawback and Recovery' ),
			'NBBF-09'  => array( 'NBBF', '09 Legacy and Sealed Nodes' ),
			'NBBF-10'  => array( 'NBBF', '10 Legislative Decision Interface' ),
			'NBBF-11'  => array( 'NBBF', '11 Public Transparency API and Publishing' ),
			'NBBF-12'  => array( 'NBBF', '12 Competitive Node Procurement' ),
			'NBBF-13'  => array( 'NBBF', '13 Hermeneutical System' ),
			'NBEF-00'  => array( 'NBEF', '00 NBEF Root Control' ),
		);
	}

	/** The five Runtime stages and the controls behind each (Find-a-Team brainstorm, section 9). */
	function blts_runtime_stage_list() {
		return array(
			1 => array( 'Tax once', array( 'AGCL-00C', 'AGCL-00H' ) ),
			2 => array( 'Spend once', array( 'AGCL-00A', 'AGCL-00H' ) ),
			3 => array( 'Answer every 4 months', array( 'AGCL-00A', 'NBBF-05', 'NBBF-07' ) ),
			4 => array( 'Clawback', array( 'AGCL-00I', 'NBBF-08' ) ),
			5 => array( 'See it all', array( 'AGCL-00G', 'NBBF-11' ) ),
		);
	}

	/** Clean a team's Runtime fields from the registry feed. */
	function blts_runtime_clean( $e ) {
		$cat      = blts_controls_catalog();
		$controls = array();
		foreach ( (array) ( $e['controls'] ?? array() ) as $c ) {
			$c = (string) $c;
			if ( 'all' === $c ) {
				$controls = array( 'all' );
				break;
			}
			if ( isset( $cat[ $c ] ) && ! in_array( $c, $controls, true ) ) {
				$controls[] = $c;
			}
		}
		$stages = function ( $v ) {
			$out = array();
			foreach ( (array) $v as $n ) {
				$n = (int) $n;
				if ( $n >= 1 && $n <= 5 && ! in_array( $n, $out, true ) ) {
					$out[] = $n;
				}
			}
			sort( $out );
			return $out;
		};
		$bills = array();
		foreach ( array_slice( (array) ( $e['bills'] ?? array() ), 0, 6 ) as $b ) {
			if ( is_array( $b ) && '' !== trim( (string) ( $b['id'] ?? '' ) ) ) {
				$bills[] = array( 'id' => substr( trim( wp_strip_all_tags_safe( (string) $b['id'] ) ), 0, 40 ), 'stages' => $stages( $b['stages'] ?? array() ) );
			}
		}
		$seats = isset( $e['seats'] ) && is_numeric( $e['seats'] ) && (int) $e['seats'] >= 1 && (int) $e['seats'] <= 50 ? (int) $e['seats'] : null;
		return array(
			'controls'    => $controls ? $controls : array( 'all' ),
			'record'      => $stages( $e['record'] ?? array() ),
			'bills'       => $bills,
			'seats'       => $seats,
			'not_covered' => substr( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags_safe( (string) ( $e['not_covered'] ?? '' ) ) ) ), 0, 160 ),
		);
	}

	function blts_team_has_control( $controls, $code ) {
		return in_array( 'all', (array) $controls, true ) || in_array( $code, (array) $controls, true );
	}

	/** Marks for the Runtime bar: stage => 'filled' (record shows work), 'outline' (supported) or 'none'. */
	function blts_stage_marks( $controls, $record ) {
		$out = array();
		foreach ( blts_runtime_stage_list() as $n => $st ) {
			$supports = false;
			foreach ( $st[1] as $c ) {
				$supports = $supports || blts_team_has_control( $controls, $c );
			}
			$out[ $n ] = in_array( $n, (array) $record, true ) ? 'filled' : ( $supports ? 'outline' : 'none' );
		}
		return $out;
	}

	/** State code (KS) from a place like "Kansas", "Sedgwick County, Kansas" or "Wichita, KS"; '' if none. */
	function blts_place_state( $place ) {
		$k = blts_county_key( ( false === strpos( (string) $place, ',' ) ? 'x, ' : '' ) . (string) $place );
		return $k ? substr( $k, 0, strpos( $k, '|' ) ) : '';
	}

	/**
	 * Does a team belong on this member's list? National teams always; state teams in the member's state;
	 * county teams in the member's county; city and school teams in the member's state (county unknown for them).
	 * $member_key: "KS|sedgwick" from the member's private County, State box, or ''.
	 */
	function blts_team_fits( $level, $place, $member_key ) {
		if ( 'federal' === $level ) {
			return true;
		}
		if ( '' === (string) $member_key ) {
			return false;
		}
		$mst = substr( $member_key, 0, strpos( $member_key, '|' ) );
		if ( 'county' === $level ) {
			return blts_county_key( (string) $place ) === $member_key;
		}
		return blts_place_state( $place ) === $mst;
	}

	/** Sort key for Find a team: pinned team first, then level (national to local), then name. */
	function blts_find_sort_key( $slug, $level, $name, $pinned = 'team-america' ) {
		$order = array( 'federal' => 1, 'state' => 2, 'county' => 3, 'city' => 4, 'school' => 5 );
		return ( $slug === $pinned ? '0' : (string) ( $order[ $level ] ?? 9 ) ) . '|' . strtolower( (string) $name );
	}
}

if ( ! function_exists( 'blts_dot_number' ) ) {
	/** 0.31.2 (James 2026-12-27, A): the number inside a dot stops at "9+" so it always fits; the words keep the real level. */
	function blts_dot_number( $level ) {
		$n = (int) $level;
		return $n > 9 ? '9+' : (string) $n;
	}
}


if ( ! function_exists( 'blts_week_sunday' ) ) {
	/** 0.32.0 Weekly plan box: the Sunday that starts the week (weeks run Sunday to Saturday). */
	function blts_week_sunday( $ymd ) {
		$t = strtotime( $ymd . ' 00:00:00 UTC' );
		return gmdate( 'Y-m-d', $t - (int) gmdate( 'w', $t ) * 86400 );
	}

	/** Item kinds the box knows; anything else is "Other". */
	function blts_plan_kinds() {
		return array( 'letter' => 'Letter', 'team' => 'Team task', 'learn' => 'Learn', 'map' => 'County map', 'money' => 'Spending power', 'other' => 'Other' );
	}

	/**
	 * Read a plan the member's AI wrote (pasted into the box). Lines:
	 *   ## Week of 2026-12-27          (any date in the week; items before the first heading go in $default_week)
	 *   - [ ] Letter: President Trump, LTR-0006 Enforce the NBBF | https://link
	 *   - [x] done   - [-] dropped
	 * Returns week Sunday => list of array( text, kind, status, link ).
	 */
	function blts_plan_parse( $text, $default_week ) {
		$out  = array();
		$week = blts_week_sunday( $default_week );
		$kinds = blts_plan_kinds();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^#+\s*week\b.*?(\d{4}-\d{2}-\d{2})/i', $line, $m ) ) {
				$week = blts_week_sunday( $m[1] );
				continue;
			}
			if ( ! preg_match( '/^[-*]\s*\[( |x|X|-)\]\s*(.+)$/', $line, $m ) ) {
				continue;
			}
			$status = ' ' === $m[1] ? 'planned' : ( '-' === $m[1] ? 'dropped' : 'done' );
			$body   = trim( $m[2] );
			$link   = '';
			$extra  = array( 'card' => '', 'due' => '', 'office' => '' );
			// 0.33.0: optional "| https://link", "| card=LTR-0006", "| due=2027-01-31", "| office=…" parts, in any order.
			$parts = array_map( 'trim', explode( '|', $body ) );
			$body  = array_shift( $parts );
			foreach ( $parts as $pt ) {
				if ( preg_match( '~^https://\S+$~', $pt ) ) {
					$link = $pt;
				} elseif ( preg_match( '/^(card|due|office)\s*=\s*(.+)$/i', $pt, $em ) ) {
					$extra[ strtolower( $em[1] ) ] = substr( trim( $em[2] ), 0, 80 );
				}
			}
			$kind = 'other';
			if ( preg_match( '/^([A-Za-z ]{3,20}):\s*(.+)$/', $body, $km ) ) {
				$label = strtolower( trim( $km[1] ) );
				foreach ( $kinds as $k => $name ) {
					if ( $label === strtolower( $name ) || $label === $k ) {
						$kind = $k;
						$body = trim( $km[2] );
						break;
					}
				}
			}
			$body = substr( preg_replace( '/\s+/', ' ', wp_strip_all_tags_safe( $body ) ), 0, 200 );
			if ( '' !== $body ) {
				// For letters, read the office (before the first comma) and an LTR card number from the text when not given.
				if ( '' === $extra['due'] || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $extra['due'] ) ) {
					$extra['due'] = '';
				}
				$out[ $week ][] = blts_plan_fill( array( 'text' => $body, 'kind' => $kind, 'status' => $status, 'link' => $link ) + array_map( 'wp_strip_all_tags_safe', $extra ) );
			}
		}
		return $out;
	}

	/** Counts for one week: array( planned total not dropped, done ). */
	function blts_plan_counts( $items ) {
		$n = 0;
		$d = 0;
		foreach ( (array) $items as $it ) {
			if ( 'dropped' !== $it['status'] ) {
				$n++;
			}
			if ( 'done' === $it['status'] ) {
				$d++;
			}
		}
		return array( $n, $d );
	}
}

if ( ! function_exists( 'blts_plan_prompt' ) ) {
	/** 0.33.0: the starter prompt for one plan item, filled in for the member's AI. */
	function blts_plan_prompt( $it ) {
		$repos = 'Read the AGCL, NBBF and NBEF control documents at github.com/RuntimeRepublic';
		if ( 'letter' === ( $it['kind'] ?? '' ) ) {
			$issue  = blts_plan_issue( $it );
			$to     = '' !== ( $it['office'] ?? '' )
				? 'to ' . $it['office'] . ', addressed to that office directly (not to someone else asking them to pass it on)'
				: 'to an office I have not named yet. Before you write anything, ask me which office this letter goes to; do not pick one yourself';
			return 'Write a one-page, one-issue letter from me, a constituent, ' . $to . '. The one issue: ' . $issue . '.'
				. ( '' !== ( $it['card'] ?? '' ) ? ' It is Team America issue card ' . $it['card'] . '. Read the card\'s full wording at ' . blts_card_url( $it['card'] ) . ' and find its open issue (and issue number, for the footer) at ' . blts_card_issue_search( $it['card'] ) . '; if the card has no open issue yet, leave the footer\'s "This issue" line out instead of writing [n].' : '' )
				. ( '' !== ( $it['due'] ?? '' ) ? ' Ask for a reply by ' . $it['due'] . '.' : '' )
				. ' ' . $repos . ' and the letter rules at github.com/RuntimeRepublic/Team-America/tree/main/letters (AI-RULES.md). Check the office\'s name and mailing address on its official website. Use plain words and one clear ask, cite the controls the ask rests on, add the Team America footer, and sign it as an individual (not for an organization). Then, separately, list the official sources you used, the controls the ask rests on, and one line on what you checked, so I can show my work.';
		}
		return 'Help me do this this week to defend liberty or increase my spending power: ' . (string) $it['text'] . '. ' . $repos . ' where they apply. Lead me one step at a time, and tell me when it is done.';
	}

	/**
	 * 0.33.2: fill office and card from the item's text when they're missing. Used when a plan is pasted AND when a
	 * saved plan is shown, so items saved before 0.33.0 (which have no office field) still get the right office.
	 * The office is the part before the first comma, dash or colon.
	 */
	function blts_plan_fill( $it ) {
		$it    += array( 'office' => '', 'card' => '', 'due' => '', 'link' => '' );
		$text   = (string) ( $it['text'] ?? '' );
		if ( 'letter' === ( $it['kind'] ?? '' ) && '' === $it['office'] && preg_match( '/^(.{2,60}?)\s*(?:,|\s[-–—]\s|:)\s*/u', $text, $om ) && ! preg_match( '/^LTR-\d{4}$/', trim( $om[1] ) ) ) {
			$it['office'] = trim( $om[1] );
		}
		if ( '' === $it['card'] && preg_match( '/\bLTR-\d{4}\b/', $text, $cm ) ) {
			$it['card'] = $cm[0];
		}
		return $it;
	}

	/** 0.33.3: where a card's wording lives, and where to find its open issue. */
	function blts_card_url( $card ) {
		return 'https://github.com/RuntimeRepublic/Team-America/blob/main/letters/CARDS-TO-OPEN.md#' . strtolower( (string) $card );
	}
	function blts_card_issue_search( $card ) {
		return 'https://github.com/RuntimeRepublic/Team-America/issues?q=' . rawurlencode( 'is:issue is:open ' . $card . ' in:title' );
	}

	/** 0.33.3: the "Check before you print" prompt: the member pastes the letter back into their AI under this. */
	function blts_plan_check_prompt( $it ) {
		$office = '' !== ( $it['office'] ?? '' ) ? $it['office'] : 'the office this letter is meant for';
		$lines  = array(
			'Check the letter I paste below before I print and mail it. Do not rewrite it; check it.',
			'Answer PASS if every check passes. Otherwise give a numbered list: what is wrong, and the exact fix.',
			'1. It is addressed to ' . $office . ' directly, not to someone else asking them to pass it on.',
			'2. It is about one issue only, with one clear ask' . ( '' !== ( $it['card'] ?? '' ) ? ', and that issue matches card ' . $it['card'] . ' (' . blts_card_url( $it['card'] ) . ')' : '' ) . '.',
			'3. No placeholders or blanks are left: no [n], <n>, LTR-####, [Name], XX or empty brackets.',
			'4. Open every link in the footer. Each one must load a real page. For "This issue", the issue must be open and its number must match. For "All letters to your office", a page that does not exist yet is OK only if this is the first letter to that office; say so.',
			'5. The office name and mailing address match the office\'s official website today; give the link and the date you checked.',
			'6. Every fact and number has a source, and the controls cited really say what the letter says they say (check them at github.com/RuntimeRepublic).',
			'7. It is signed as an individual, not for an organization, and no phone number, email or account number appears in it. My return address is added by hand after printing.',
			'8. It fits on one printed page at 11 or 12 point type.',
			'9. Plain words: no jargon left unexplained for a staff reader.',
			'Here is the letter:',
		);
		return implode( "\n", $lines );
	}

	/** The issue part of a letter line (the text after the office and its comma, dash or colon). */
	function blts_plan_issue( $it ) {
		$t = (string) ( $it['text'] ?? '' );
		if ( '' !== ( $it['office'] ?? '' ) ) {
			$t = preg_replace( '/^' . preg_quote( (string) $it['office'], '/' ) . '\s*(?:,|\s[-–—]\s|:)\s*/u', '', $t );
		}
		return trim( $t );
	}

	/** The steps for one kind of item, as a short checklist. */
	function blts_plan_steps( $kind ) {
		if ( 'letter' === $kind ) {
			return array( 'Get the office\'s mailing address from its official website', 'Copy the starter prompt into your AI and let it write the letter', 'Run the Check before you print prompt in your AI; fix until it says PASS', 'Note your work: sources, controls, what you checked, which AI', 'Add your name and return address; print and sign', 'Photograph the signed letter and the sealed, stamped envelope', 'Mail it', 'Log this letter below, then tick it done' );
		}
		return array( 'Copy the starter prompt into your AI', 'Do the work it leads you through', 'Tick it done' );
	}
}

if ( ! function_exists( 'blts_gh_code_make' ) ) {
	/** 0.34.0: a short code a member pastes into their GitHub bio, e.g. BL-7Q4K. No 0/O or 1/I, so it reads cleanly. */
	function blts_gh_code_make( $seed ) {
		$abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$h   = hash( 'sha256', (string) $seed );
		$out = '';
		for ( $i = 0; $i < 4; $i++ ) {
			$out .= $abc[ hexdec( substr( $h, $i * 2, 2 ) ) % strlen( $abc ) ];
		}
		return 'BL-' . $out;
	}

	/** True when a GitHub bio holds the code (any case, any spacing around it). */
	function blts_bio_has_code( $bio, $code ) {
		return '' !== (string) $code && false !== stripos( (string) $bio, (string) $code );
	}

	/** Verified only for the GitHub username that was checked: changing the username needs a new check. */
	function blts_gh_is_verified( $verified_login, $current_login ) {
		return '' !== (string) $verified_login && '' !== (string) $current_login && 0 === strcasecmp( (string) $verified_login, (string) $current_login );
	}
}

if ( ! function_exists( 'blts_split_county_state' ) ) {
	/** 0.35.0: "Sedgwick County, KS" => array( 'Sedgwick', 'KS' ). Empty strings when it can't be read. */
	function blts_split_county_state( $text ) {
		$key = blts_county_key( (string) $text );
		if ( ! $key ) {
			return array( '', '' );
		}
		list( $st, $county ) = explode( '|', $key, 2 );
		return array( ucwords( $county ), $st );
	}

	/** Form fields for POST https://api.stripe.com/v1/checkout/sessions (members-only checkout, Managed Payments). */
	function blts_checkout_fields( $price, $product, $uid, $county, $state, $email, $success, $cancel, $backups = '' ) {
		$f = array(
			'mode'                         => 'payment',
			'line_items[0][price]'         => (string) $price,
			'line_items[0][quantity]'      => '1',
			'managed_payments[enabled]'    => 'true',
			'client_reference_id'          => 'wp-' . (int) $uid,
			'metadata[wp_user]'            => (string) (int) $uid,
			'metadata[product_line]'       => (string) $product,
			'success_url'                  => (string) $success,
			'cancel_url'                   => (string) $cancel,
			'custom_fields[0][key]'        => 'county',
			'custom_fields[0][type]'       => 'text',
			'custom_fields[0][label][type]'   => 'custom',
			'custom_fields[0][label][custom]' => 'County',
			'custom_fields[1][key]'        => 'state',
			'custom_fields[1][type]'       => 'text',
			'custom_fields[1][label][type]'   => 'custom',
			'custom_fields[1][label][custom]' => 'State',
		);
		if ( '' !== (string) $county ) {
			$f['custom_fields[0][text][default_value]'] = (string) $county;
		}
		if ( '' !== (string) $state ) {
			$f['custom_fields[1][text][default_value]'] = (string) $state;
		}
		if ( is_email_safe( $email ) ) {
			$f['customer_email'] = (string) $email;
		}
		return $f;
	}

	function is_email_safe( $e ) {
		return (bool) preg_match( '/^[^@\s]+@[^@\s]+\.[^@\s]+$/', (string) $e );
	}
}

if ( ! function_exists( 'blts_stripe_sig_ok' ) ) {
	/** 0.36.0: check a Stripe-Signature header ("t=...,v1=...") against the raw body and the whsec_ secret, within 5 minutes. */
	function blts_stripe_sig_ok( $payload, $header, $secret, $now ) {
		if ( '' === (string) $secret || '' === (string) $header ) {
			return false;
		}
		$t = null;
		$sigs = array();
		foreach ( explode( ',', (string) $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$t = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$sigs[] = $kv[1];
			}
		}
		if ( ! $t || ! $sigs || abs( (int) $now - $t ) > 300 ) {
			return false;
		}
		$want = hash_hmac( 'sha256', $t . '.' . (string) $payload, (string) $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $want, (string) $sig ) ) {
				return true;
			}
		}
		return false;
	}

	/** Order status from a GitHub issue: closed = delivered, "working" label = working, else paid. */
	function blts_order_status_from_issue( $state, $labels ) {
		if ( 'closed' === $state ) {
			return 'delivered';
		}
		foreach ( (array) $labels as $l ) {
			if ( 'working' === strtolower( is_array( $l ) ? (string) ( $l['name'] ?? '' ) : (string) $l ) ) {
				return 'working';
			}
		}
		return 'paid';
	}

	/** Read a Checkout custom field value by key. */
	function blts_session_field( $session, $key ) {
		foreach ( (array) ( $session['custom_fields'] ?? array() ) as $f ) {
			if ( ( $f['key'] ?? '' ) === $key ) {
				return trim( (string) ( $f['text']['value'] ?? $f['dropdown']['value'] ?? '' ) );
			}
		}
		return '';
	}
}

if ( ! function_exists( 'blts_parse_county_status' ) ) {
	/**
	 * 0.37.0: read the Kansas-Property-Tax hub's data/counties.csv (fips,name,slug,map_status,map_checked).
	 * Returns fips => array( name, slug, status, checked ). Unknown statuses read as 'open'.
	 */
	function blts_parse_county_status( $csv ) {
		$lines = preg_split( '/\r\n|\n|\r/', trim( (string) $csv ) );
		$head  = str_getcsv( (string) array_shift( $lines ) );
		$out   = array();
		foreach ( $lines as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$row = array_combine( $head, array_pad( str_getcsv( $line ), count( $head ), '' ) );
			if ( ! $row || ! preg_match( '/^\d{5}$/', (string) ( $row['fips'] ?? '' ) ) ) {
				continue;
			}
			$st                  = (string) ( $row['map_status'] ?? '' );
			$out[ $row['fips'] ] = array(
				'name'    => trim( (string) ( $row['name'] ?? '' ) ),
				'slug'    => trim( (string) ( $row['slug'] ?? '' ) ),
				'status'  => in_array( $st, array( 'mapped', 'review', 'working', 'none', 'open' ), true ) ? $st : 'open',
				'checked' => trim( (string) ( $row['map_checked'] ?? '' ) ),
			);
		}
		return $out;
	}

	/** 0.37.0: county name ("Sedgwick" or "Sedgwick County") => fips, from a parsed list. '' if not found. */
	function blts_county_fips( $counties, $name ) {
		$n = strtolower( trim( preg_replace( '/\s+county$/i', '', (string) $name ) ) );
		foreach ( (array) $counties as $fips => $c ) {
			if ( strtolower( $c['name'] ) === $n ) {
				return (string) $fips;
			}
		}
		return '';
	}

	/** 0.37.0: backup counties typed by a buyer: letters, spaces, commas, periods, hyphens; at most 120 characters. */
	function blts_clean_backups( $text ) {
		$t = preg_replace( '/[^A-Za-z ,.\-]/', '', (string) $text );
		return substr( trim( preg_replace( '/\s+/', ' ', $t ) ), 0, 120 );
	}
}

if ( ! function_exists( 'blts_teams_for_county' ) ) {
	/**
	 * 0.38.0: teams that cover a county: that county's teams, the state's teams, then national teams.
	 * $teams is slug => team (level, place, name). Returns the same shape, in that order.
	 */
	function blts_teams_for_county( $teams, $county, $state_name ) {
		$want = strtolower( trim( $county ) ) . ' county, ' . strtolower( trim( $state_name ) );
		$out  = array( 'county' => array(), 'state' => array(), 'federal' => array() );
		foreach ( (array) $teams as $slug => $t ) {
			$lvl   = strtolower( (string) ( $t['level'] ?? '' ) );
			$place = strtolower( trim( (string) ( $t['place'] ?? '' ) ) );
			if ( 'county' === $lvl && $place === $want ) {
				$out['county'][ $slug ] = $t;
			} elseif ( 'state' === $lvl && strtolower( trim( $state_name ) ) === $place ) {
				$out['state'][ $slug ] = $t;
			} elseif ( 'federal' === $lvl ) {
				$out['federal'][ $slug ] = $t;
			}
		}
		return $out['county'] + $out['state'] + $out['federal'];
	}
}

if ( ! function_exists( 'blts_apply_working' ) ) {
	/**
	 * 0.40.1: counties with a paid, undelivered County Map Check show as 'working' (being mapped) on the map,
	 * until the hub says otherwise. Only 'open' and 'review' counties change; $working is a list of FIPS.
	 */
	function blts_apply_working( $counties, $working ) {
		foreach ( (array) $working as $fips ) {
			if ( isset( $counties[ $fips ] ) && in_array( $counties[ $fips ]['status'], array( 'open', 'review' ), true ) ) {
				$counties[ $fips ]['status'] = 'working';
			}
		}
		return $counties;
	}
}

if ( ! function_exists( 'blts_team_state' ) ) {
	/** 0.43.0: the state a team belongs to for the Teams menu picker; '' for national teams. */
	function blts_team_state( $t ) {
		$level = $t['level'] ?? '';
		$place = trim( (string) ( $t['place'] ?? '' ) );
		if ( 'federal' === $level ) {
			return '';
		}
		if ( 'state' === $level ) {
			return '' !== $place ? $place : 'Other';
		}
		$cut = strrpos( $place, ',' );
		return false !== $cut ? trim( substr( $place, $cut + 1 ) ) : 'Other';
	}
}

if ( ! function_exists( 'blts_state_name' ) ) {
	/** 0.43.0: two-letter state code to its name ('KS' to 'Kansas'); '' when unknown. */
	function blts_state_name( $code ) {
		$n = array( 'AL'=>'Alabama','AK'=>'Alaska','AZ'=>'Arizona','AR'=>'Arkansas','CA'=>'California','CO'=>'Colorado','CT'=>'Connecticut','DE'=>'Delaware','DC'=>'District of Columbia','FL'=>'Florida','GA'=>'Georgia','HI'=>'Hawaii','ID'=>'Idaho','IL'=>'Illinois','IN'=>'Indiana','IA'=>'Iowa','KS'=>'Kansas','KY'=>'Kentucky','LA'=>'Louisiana','ME'=>'Maine','MD'=>'Maryland','MA'=>'Massachusetts','MI'=>'Michigan','MN'=>'Minnesota','MS'=>'Mississippi','MO'=>'Missouri','MT'=>'Montana','NE'=>'Nebraska','NV'=>'Nevada','NH'=>'New Hampshire','NJ'=>'New Jersey','NM'=>'New Mexico','NY'=>'New York','NC'=>'North Carolina','ND'=>'North Dakota','OH'=>'Ohio','OK'=>'Oklahoma','OR'=>'Oregon','PA'=>'Pennsylvania','RI'=>'Rhode Island','SC'=>'South Carolina','SD'=>'South Dakota','TN'=>'Tennessee','TX'=>'Texas','UT'=>'Utah','VT'=>'Vermont','VA'=>'Virginia','WA'=>'Washington','WV'=>'West Virginia','WI'=>'Wisconsin','WY'=>'Wyoming' );
		return $n[ strtoupper( trim( (string) $code ) ) ] ?? '';
	}
}

if ( ! function_exists( 'blts_map_states' ) ) {
	/**
	 * 0.48.0: the states for the Map menu, those with at least one team or one placed member.
	 * $team_states: one value per team from blts_team_state() (state name or code; '' for national teams).
	 * $county_counts: county key ('KS|sedgwick') => members placed there.
	 * Returns code => array( name, teams, members ), sorted by state name. Counts only, never names.
	 */
	function blts_map_states( $team_states, $county_counts ) {
		$raw = array();
		foreach ( (array) $team_states as $s ) {
			$k = '' === trim( (string) $s ) ? null : blts_county_key( 'x, ' . $s );
			if ( $k ) {
				$st                = substr( $k, 0, 2 );
				$raw[ $st ]['t'] = ( $raw[ $st ]['t'] ?? 0 ) + 1;
			}
		}
		foreach ( (array) $county_counts as $key => $n ) {
			$st = substr( (string) $key, 0, 2 );
			if ( preg_match( '/^[A-Z]{2}\|/', (string) $key ) && (int) $n > 0 ) {
				$raw[ $st ]['m'] = ( $raw[ $st ]['m'] ?? 0 ) + (int) $n;
			}
		}
		$out = array();
		foreach ( $raw as $st => $v ) {
			$name = blts_state_name( $st );
			if ( '' !== $name ) {
				$out[ $st ] = array( 'name' => $name, 'teams' => (int) ( $v['t'] ?? 0 ), 'members' => (int) ( $v['m'] ?? 0 ) );
			}
		}
		uasort( $out, function ( $a, $b ) { return strcmp( $a['name'], $b['name'] ); } );
		return $out;
	}
}

if ( ! function_exists( 'blts_star_state' ) ) {
	/**
	 * 0.49.0: a capital's star (James, 2026-12-30).
	 * $session: array( start => YYYY-MM-DD, end => YYYY-MM-DD or null ) or null when the dates aren't on file.
	 * $today: YYYY-MM-DD. $active: active teams watching. $people: the state has a team or a member.
	 * Returns 'subdued' (no team or member in the state), 'hollow' (out of session, more than 30 days away, or no dates),
	 * 'warn' (within 30 days before a session, no active team watching), 'gold' (in session or within 30 days, with
	 * active teams watching) or 'red' (in session, no active team watching).
	 */
	function blts_star_state( $session, $today, $active, $people ) {
		if ( ! $people ) {
			return 'subdued';
		}
		$start = is_array( $session ) ? (string) ( $session['start'] ?? '' ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
			return 'hollow';
		}
		$end = (string) ( $session['end'] ?? '' );
		$end = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ? $end : '';
		$pre = gmdate( 'Y-m-d', strtotime( $start . ' -30 days' ) );
		if ( $today >= $start && ( '' === $end || $today <= $end ) ) {
			return $active > 0 ? 'gold' : 'red';
		}
		if ( $today >= $pre && $today < $start ) {
			return $active > 0 ? 'gold' : 'warn';
		}
		return 'hollow';
	}
}

if ( ! function_exists( 'blts_team_is_active' ) ) {
	/** 0.49.0: a team is active with at least one active week (team work on GitHub) by any member in the last 4 weeks. $weeks: lists of Mondays. */
	function blts_team_is_active( $weeks, $today ) {
		$cut = gmdate( 'Y-m-d', strtotime( $today . ' -28 days' ) );
		foreach ( (array) $weeks as $list ) {
			foreach ( (array) $list as $w ) {
				if ( is_string( $w ) && $w >= $cut && $w <= $today ) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'blts_national_rows' ) ) {
	/** 0.49.2: the national capital list (James, 2026-12-30): the 15 department heads in line-of-succession order, then Congress by chamber. key => label. */
	function blts_national_rows() {
		return array(
			'US-dept-state'          => 'Secretary of State',
			'US-dept-treasury'       => 'Secretary of the Treasury',
			'US-dept-war'            => 'Secretary of War (Defense)',
			'US-dept-justice'        => 'Attorney General (Justice)',
			'US-dept-interior'       => 'Secretary of the Interior',
			'US-dept-agriculture'    => 'Secretary of Agriculture',
			'US-dept-commerce'       => 'Secretary of Commerce',
			'US-dept-labor'          => 'Secretary of Labor',
			'US-dept-hhs'            => 'Secretary of Health and Human Services',
			'US-dept-hud'            => 'Secretary of Housing and Urban Development',
			'US-dept-transportation' => 'Secretary of Transportation',
			'US-dept-energy'         => 'Secretary of Energy',
			'US-dept-education'      => 'Secretary of Education',
			'US-dept-va'             => 'Secretary of Veterans Affairs',
			'US-dept-dhs'            => 'Secretary of Homeland Security',
			'US-senate'              => 'U.S. Senate',
			'US-house'               => 'U.S. House of Representatives',
		);
	}
}

if ( ! function_exists( 'blts_watch_keys' ) ) {
	/**
	 * 0.49.2: what one "watches" value counts toward. "KS-legislature" => KS. "US-congress" => the DC star and both chambers. "US-executive" => the DC star and all 15 departments.
	 * "US-senate" / "US-house" => the DC star and that chamber. "US-dept-war" => that department's row only.
	 */
	function blts_watch_keys( $w ) {
		$w = (string) $w;
		if ( preg_match( '/^([A-Z]{2})-legislature$/', $w, $m ) ) {
			return 'US' === $m[1] ? array() : array( $m[1] );
		}
		if ( 'US-congress' === $w ) {
			return array( 'US', 'US-senate', 'US-house' );
		}
		if ( 'US-executive' === $w ) { // 0.49.4: the whole executive branch = all 15 department rows
			return array_merge( array( 'US' ), array_values( array_filter( array_keys( blts_national_rows() ), function ( $k ) { return 0 === strpos( $k, 'US-dept-' ); } ) ) );
		}
		if ( preg_match( '/^[A-Z]{2}-(county|city|school)-[a-z0-9-]+$|^[A-Z]{2}-usd-[0-9]{3}$/', $w ) ) { // 0.51.0: county seat, city hall, school district office
			return array( $w );
		}
		if ( in_array( $w, array( 'US-senate', 'US-house' ), true ) ) {
			return array( 'US', $w );
		}
		return array_key_exists( $w, blts_national_rows() ) ? array( $w ) : array();
	}
}


if ( ! function_exists( 'blts_watch_label' ) ) {
	/** 0.50.0: a watch value in words, for the Watch tab. */
	function blts_watch_label( $w ) {
		$w = (string) $w;
		if ( preg_match( '/^([A-Z]{2})-legislature$/', $w, $m ) ) {
			return $m[1] . ' Legislature';
		}
		$fixed = array( 'US-congress' => 'Congress', 'US-executive' => 'Executive branch (15 departments)', 'US-senate' => 'U.S. Senate', 'US-house' => 'U.S. House' );
		if ( isset( $fixed[ $w ] ) ) {
			return $fixed[ $w ];
		}
		if ( preg_match( '/^([A-Z]{2})-(county|city)-([a-z0-9-]+)$/', $w, $m ) ) {
			return ucwords( str_replace( '-', ' ', $m[3] ) ) . ( 'county' === $m[2] ? ' County Commission' : ' City Council' ) . ', ' . $m[1];
		}
		if ( preg_match( '/^([A-Z]{2})-school-([a-z0-9-]+)$/', $w, $m ) ) { // 0.52.0: school districts named, not numbered (California)
			return ucwords( str_replace( '-', ' ', $m[2] ) ) . ' Board of Education, ' . $m[1];
		}
		if ( preg_match( '/^([A-Z]{2})-usd-([0-9]{3})$/', $w, $m ) ) {
			return 'USD ' . $m[2] . ' Board of Education, ' . $m[1];
		}
		$rows = blts_national_rows();
		return isset( $rows[ $w ] ) ? $rows[ $w ] : '';
	}
}

if ( ! function_exists( 'blts_watch_duty_row' ) ) {
	/**
	 * 0.50.0: one watch-duty/1 file, cleaned for the Watch tab, or null if it isn't one.
	 * Only call signs and plain labels come through; anything that looks like an email or phone is dropped.
	 */
	function blts_watch_duty_row( $d ) {
		if ( ! is_array( $d ) || 'watch-duty/1' !== ( $d['format'] ?? '' ) || ! preg_match( '/^[a-z0-9-]{3,80}$/', (string) ( $d['id'] ?? '' ) ) ) {
			return null;
		}
		$clean = function ( $s, $max = 80 ) {
			$s = trim( preg_replace( '/\s+/', ' ', (string) $s ) );
			if ( preg_match( '/@|\d{3}[\s.-]?\d{3}[\s.-]?\d{4}/', $s ) ) {
				return '';
			}
			return substr( $s, 0, $max );
		};
		$sign = function ( $s ) {
			return is_string( $s ) && preg_match( '/^[A-Za-z0-9][A-Za-z0-9 _.-]{1,39}$/', $s ) && false === strpos( $s, '@' ) ? $s : '';
		};
		$t     = is_array( $d['target'] ?? null ) ? $d['target'] : array();
		if ( isset( $t['chamber'] ) ) {
			$t['chamber'] = 'both' === $t['chamber'] ? 'House and Senate' : ucfirst( (string) $t['chamber'] );
		}
		$scope = in_array( $d['scope'] ?? '', array( 'bill', 'committee', 'member', 'chamber', 'department', 'agency', 'legislature', 'team' ), true ) ? $d['scope'] : '';
		switch ( $scope ) {
			case 'bill':
				$what = $clean( $t['bill'] ?? '' ) . ( isset( $t['congress'] ) ? ' (' . (int) $t['congress'] . 'th Congress' . ( ! empty( $t['follow_refile'] ) ? ', and its new number' : '' ) . ')' : '' ) . ( false !== strpos( (string) $d['id'], 'cosponsor' ) ? ': cosponsors' : '' );
				break;
			case 'committee':
				$what = $clean( $t['committee'] ?? '' ) . ( isset( $t['chamber'] ) ? ' (' . $clean( $t['chamber'], 20 ) . ')' : '' );
				break;
			case 'member':
				$what = 'Members on record' . ( isset( $t['chamber'] ) ? ': ' . $clean( $t['chamber'], 20 ) : '' ) . ( isset( $t['state'] ) ? ', ' . $clean( $t['state'], 20 ) : '' );
				break;
			case 'legislature':
				$what = $clean( $t['state'] ?? '', 20 ) . ' ' . $clean( $t['chamber'] ?? '', 20 );
				break;
			case 'department':
				$what = $clean( $t['department'] ?? '' ) . ( ! empty( $t['offices'] ) && is_array( $t['offices'] ) ? ' (' . $clean( implode( ', ', array_slice( $t['offices'], 0, 3 ) ) ) . ')' : '' );
				break;
			case 'team':
				$what = 'Team job: ' . $clean( $t['job'] ?? ( $t['team'] ?? '' ) );
				break;
			default:
				$what = $clean( $t[ $scope ] ?? ( $t['chamber'] ?? '' ) );
		}
		$status = in_array( $d['status'] ?? '', array( 'open', 'active', 'paused' ), true ) ? $d['status'] : 'open';
		$ai     = is_array( $d['ai'] ?? null ) && in_array( $d['ai']['type'] ?? '', array( 'claude', 'chatgpt', 'grok', 'gemini', 'copilot', 'other' ), true ) ? $d['ai']['type'] : '';
		$names  = array( 'claude' => 'Claude', 'chatgpt' => 'ChatGPT', 'grok' => 'Grok', 'gemini' => 'Gemini', 'copilot' => 'Copilot', 'other' => 'Other AI' );
		return array(
			'id'         => (string) $d['id'],
			'scope'      => $scope,
			'what'       => trim( $what ),
			'watches'    => blts_watch_label( $d['watches'] ?? '' ),
			'status'     => $status,
			'human'      => 'open' === $status ? '' : $sign( $d['human'] ?? '' ),
			'backup'     => $sign( $d['backup'] ?? '' ),
			'ai'         => $ai ? $names[ $ai ] : '',
			'mode'       => in_array( $d['ai']['mode'] ?? '', array( 'scheduled', 'manual' ), true ) ? $d['ai']['mode'] : '',
			'cadence'    => in_array( $d['cadence'] ?? '', array( 'daily', 'weekly' ), true ) ? $d['cadence'] : '',
			'newsletter' => in_array( $d['newsletter'] ?? '', array( 'lead', 'on-board', 'committee', 'washington', 'action', 'none' ), true ) ? $d['newsletter'] : 'none',
			'voted'      => is_array( $d['voted'] ?? null ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $d['voted']['passed'] ?? '' ) ) ? (string) $d['voted']['passed'] : '',
		);
	}
}

if ( ! function_exists( 'blts_watch_sort' ) ) {
	/** 0.50.0: Watch tab order: the newsletter lead first, then by newsletter section, then id. Returns rows plus counts. */
	function blts_watch_sort( $rows ) {
		$rank = array( 'lead' => 0, 'on-board' => 1, 'committee' => 2, 'washington' => 3, 'action' => 4, 'none' => 5 );
		$rows = array_values( array_filter( (array) $rows, 'is_array' ) );
		usort( $rows, function ( $a, $b ) use ( $rank ) {
			return array( $rank[ $a['newsletter'] ] ?? 9, $a['id'] ) <=> array( $rank[ $b['newsletter'] ] ?? 9, $b['id'] );
		} );
		$filled = count( array_filter( $rows, function ( $r ) { return 'active' === $r['status']; } ) );
		return array( 'rows' => $rows, 'total' => count( $rows ), 'active' => $filled, 'open' => count( array_filter( $rows, function ( $r ) { return 'open' === $r['status']; } ) ) );
	}
}

if ( ! function_exists( 'blts_map_counties' ) ) {
	/**
	 * 0.51.0: counties for the Map menu, by state: ST => array( county => array( name, teams, members ) ), sorted by name.
	 * $team_keys: "KS|sedgwick" for each county, city or school team. $county_counts: "KS|sedgwick" => members. Counts only.
	 */
	function blts_map_counties( $team_keys, $county_counts ) {
		$raw = array();
		foreach ( (array) $team_keys as $k ) {
			if ( preg_match( '/^([A-Z]{2})\|(.+)$/', (string) $k, $m ) ) {
				$raw[ $m[1] ][ $m[2] ]['t'] = ( $raw[ $m[1] ][ $m[2] ]['t'] ?? 0 ) + 1;
			}
		}
		foreach ( (array) $county_counts as $k => $n ) {
			if ( (int) $n > 0 && preg_match( '/^([A-Z]{2})\|(.+)$/', (string) $k, $m ) ) {
				$raw[ $m[1] ][ $m[2] ]['m'] = ( $raw[ $m[1] ][ $m[2] ]['m'] ?? 0 ) + (int) $n;
			}
		}
		$out = array();
		foreach ( $raw as $st => $cs ) {
			ksort( $cs );
			foreach ( $cs as $c => $v ) {
				$out[ $st ][ $c ] = array( 'name' => ucwords( $c ) . ( 'LA' === $st ? ' Parish' : ' County' ), 'teams' => (int) ( $v['t'] ?? 0 ), 'members' => (int) ( $v['m'] ?? 0 ) );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'blts_missing_districts' ) ) {
	/**
	 * 0.54.0 (James, 2026-12-30): names of My Districts boxes that are still empty.
	 * $values is name => value. "None" or "At-large" counts as filled, so a member whose
	 * city has no council districts can still clear the reminder.
	 */
	function blts_missing_districts( $values ) {
		$out = array();
		foreach ( (array) $values as $name => $v ) {
			if ( '' === trim( wp_strip_all_tags_safe( (string) $v ) ) ) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	/** The state lookup entry for a "County, State" value, or the national fallback. */
	function blts_district_lookup( $county_state, $lookups ) {
		$k  = blts_county_key( $county_state );
		$st = $k ? substr( $k, 0, 2 ) : '';
		if ( $st && isset( $lookups['states'][ $st ]['url'] ) ) {
			return array( 'st' => $st ) + $lookups['states'][ $st ];
		}
		return array( 'st' => $st ) + (array) ( $lookups['fallback'] ?? array() );
	}
}

if ( ! function_exists( 'blts_vote_tally' ) ) {
	/**
	 * 0.55.0 (James, 2026-12-30; claude/Team-Votes-Brainstorm.md): team Yes/No votes.
	 * Rule (James, 2026-12-30, one rule for every team vote): open 7 days from the issue's start (closing the
	 * issue ends it early); it passes when Yes votes are more than half of the team's ACTIVE members (team work
	 * in the last 4 weeks), with at least 2 Yes votes. $active = that count; null means the whole roster. One vote per member: the latest one counts, whether it came
	 * from the website or a GitHub reaction. Only roster logins count; votes after the end are ignored.
	 * $ballots: list of array( login, choice 'yes'|'no', at unix time ). Times are unix seconds.
	 */
	function blts_vote_tally( $ballots, $roster, $opened, $now, $closed = 0, $active = null ) {
		$ends = (int) $opened + 7 * 86400;
		if ( $closed && (int) $closed < $ends ) {
			$ends = (int) $closed;
		}
		$set    = array_flip( array_map( 'strtolower', (array) $roster ) );
		$latest = array();
		foreach ( (array) $ballots as $b ) {
			$login  = strtolower( (string) ( $b['login'] ?? '' ) );
			$choice = (string) ( $b['choice'] ?? '' );
			$at     = (int) ( $b['at'] ?? 0 );
			if ( ! isset( $set[ $login ] ) || ! in_array( $choice, array( 'yes', 'no' ), true ) || $at > $ends ) {
				continue;
			}
			if ( ! isset( $latest[ $login ] ) || $at >= $latest[ $login ]['at'] ) {
				$latest[ $login ] = array( 'choice' => $choice, 'at' => $at );
			}
		}
		$yes     = count( array_filter( $latest, function ( $v ) { return 'yes' === $v['choice']; } ) );
		$voters  = count( $latest );
		$members = count( $set );
		$act     = null === $active ? $members : max( 0, (int) $active );
		$needed  = max( 2, intdiv( $act, 2 ) + 1 ); // more than half of active members, and at least 2
		$open    = (int) $now < $ends;
		$no      = $voters - $yes;
		$result  = 'open';
		$reason  = '';
		if ( ! $open ) {
			if ( $yes >= $needed ) {
				$result = 'passed';
			} else {
				$result = 'failed';
				$reason = 'not enough Yes votes (' . $yes . ' of ' . $needed . ' needed)';
			}
		}
		$choices = array();
		foreach ( $latest as $l => $v ) {
			$choices[ $l ] = $v['choice'];
		}
		return array( 'yes' => $yes, 'no' => $no, 'voters' => $voters, 'members' => $members, 'active' => $act, 'needed' => $needed, 'open' => $open,
			'result' => $result, 'reason' => $reason, 'ends' => $ends, 'days_left' => $open ? (int) ceil( ( $ends - (int) $now ) / 86400 ) : 0, 'choices' => $choices );
	}

	/** "[team-america] Vote: Adopt the watch" => array( 'team-america', 'Adopt the watch' ), or null. */
	function blts_vote_title( $title ) {
		if ( preg_match( '/^\[([a-z0-9-]{1,60})\]\s*vote\s*:\s*(.{1,200})$/i', trim( (string) $title ), $m ) ) {
			return array( strtolower( $m[1] ), trim( $m[2] ) );
		}
		return null;
	}

	/** The hidden marker the website puts in its vote comment, or null. */
	function blts_vote_marker( $body ) {
		if ( preg_match( '/<!-- blts-vote login=([A-Za-z0-9-]{1,39}) choice=(yes|no) -->/', (string) $body, $m ) ) {
			return array( 'login' => strtolower( $m[1] ), 'choice' => $m[2] );
		}
		return null;
	}
}

if ( ! function_exists( 'blts_active_member_count' ) ) {
	/** 0.56.0: how many roster logins did team work in the last 4 weeks. $weeks_map: login => Mondays. */
	function blts_active_member_count( $roster, $weeks_map, $today ) {
		$wk = array_change_key_case( (array) $weeks_map, CASE_LOWER );
		$n  = 0;
		foreach ( (array) $roster as $l ) {
			$l = strtolower( (string) $l );
			if ( isset( $wk[ $l ] ) && blts_team_is_active( array( $wk[ $l ] ), $today ) ) {
				$n++;
			}
		}
		return $n;
	}
}

if ( ! function_exists( 'blts_draft_types' ) ) {
	/** 0.57.0 (James, 2026-12-30; claude/GitHub-Optional-Team-Tools-Brainstorm.md): Drafts tab. */
	function blts_draft_types() {
		return array( 'essay' => 'Essay', 'script' => 'Video script', 'movie' => 'Movie / Short plan', 'letter' => 'Letter', 'podcast' => 'Podcast' );
	}

	/** The steps every draft goes through. Publishing to BlueprintLiberty.com stays James's yes. */
	function blts_draft_statuses() {
		return array( 'draft' => 'Draft', 'review' => 'Team review', 'factcheck' => 'Fact check', 'vote' => 'Team vote', 'approved' => 'Approved' );
	}

	/** "My Big Essay: Part 2!" => "my-big-essay-part-2" (at most 60 characters, never empty). */
	function blts_draft_slug( $title ) {
		$s = strtolower( preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $title ) );
		$s = trim( substr( trim( $s, '-' ), 0, 60 ), '-' );
		return '' === $s ? 'draft' : $s;
	}

	/** The file the site saves: a short front matter block, then the text. */
	function blts_draft_file( $type, $title, $status, $body, $by ) {
		$types = blts_draft_types();
		$sts   = blts_draft_statuses();
		$type  = isset( $types[ $type ] ) ? $type : 'essay';
		$status = isset( $sts[ $status ] ) ? $status : 'draft';
		$title = trim( preg_replace( '/[\r\n]+/', ' ', (string) $title ) );
		$by    = trim( preg_replace( '/[^A-Za-z0-9 ._-]/', '', (string) $by ) );
		return "---\ntype: " . $type . "\ntitle: " . $title . "\nstatus: " . $status . "\nlast_saved_by: " . $by . "\n---\n\n" . rtrim( str_replace( "\r\n", "\n", (string) $body ) ) . "\n";
	}

	/** Reads a draft file back: array( type, title, status, by, body ). Unknown values fall back to defaults. */
	function blts_draft_parse( $md ) {
		$md  = str_replace( "\r\n", "\n", (string) $md );
		$out = array( 'type' => 'essay', 'title' => '', 'status' => 'draft', 'by' => '', 'body' => $md );
		if ( preg_match( '/^---\n(.*?)\n---\n\n?(.*)$/s', $md, $m ) ) {
			$out['body'] = $m[2];
			foreach ( explode( "\n", $m[1] ) as $line ) {
				if ( preg_match( '/^(type|title|status|last_saved_by):\s*(.*)$/', $line, $kv ) ) {
					$out[ 'last_saved_by' === $kv[1] ? 'by' : $kv[1] ] = trim( $kv[2] );
				}
			}
		}
		if ( ! isset( blts_draft_types()[ $out['type'] ] ) ) {
			$out['type'] = 'essay';
		}
		if ( ! isset( blts_draft_statuses()[ $out['status'] ] ) ) {
			$out['status'] = 'draft';
		}
		return $out;
	}
}

/* ---------- 0.61.0 team newsletter (pure logic) ---------- */

/** Member choices for the combined team email. */
function blts_nl_freqs() {
	return array( 'mwf' => 'Monday, Wednesday and Friday in session (weekly otherwise)', 'weekly' => 'Once a week (Friday)', 'off' => 'Off' );
}

/** Is an issue due for this member today? $dow: 1 = Monday ... 7 = Sunday (date('N')). */
function blts_nl_due( $dow, $in_session, $freq ) {
	$dow = (int) $dow;
	if ( 'off' === $freq ) {
		return false;
	}
	if ( 5 === $dow ) {
		return true; // Friday: everyone who hasn't turned it off
	}
	return 'weekly' !== $freq && $in_session && ( 1 === $dow || 3 === $dow );
}

/** Is today a send day at all? */
function blts_nl_send_day( $dow, $in_session ) {
	return blts_nl_due( $dow, $in_session, 'mwf' );
}

/** Signature for a one-click unsubscribe link: no sign-in needed, can't be guessed for another member. */
function blts_nl_sig( $uid, $secret ) {
	return substr( hash_hmac( 'sha256', 'blts-nl-unsub|' . (int) $uid, (string) $secret ), 0, 20 );
}

function blts_nl_sig_ok( $uid, $sig, $secret ) {
	return (int) $uid > 0 && is_string( $sig ) && hash_equals( blts_nl_sig( $uid, $secret ), $sig );
}

/** A team section as plain text, cleaned: no tags, CRLF to LF, at most 4,000 characters. */
function blts_nl_clean( $text ) {
	$t = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$t = trim( preg_replace( '/<[^>]*>/', '', $t ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $t, 0, 4000 ) : substr( $t, 0, 4000 );
}

/** Plain text to safe email HTML: paragraphs, "- " bullets, bare https links. */
function blts_nl_text_html( $text ) {
	$out  = '';
	$list = false;
	foreach ( explode( "\n", blts_nl_clean( $text ) ) as $line ) {
		$line = trim( $line );
		$esc  = htmlspecialchars( $line, ENT_QUOTES, 'UTF-8' );
		$esc  = preg_replace( '~(https://[^\s<>"]+)~', '<a href="$1">$1</a>', $esc );
		if ( 0 === strpos( $line, '- ' ) ) {
			$out .= ( $list ? '' : '<ul>' ) . '<li>' . substr( $esc, 2 ) . '</li>';
			$list = true;
			continue;
		}
		if ( $list ) {
			$out .= '</ul>';
			$list = false;
		}
		if ( '' !== $line ) {
			$out .= '<p>' . $esc . '</p>';
		}
	}
	return $out . ( $list ? '</ul>' : '' );
}

/* ---------- 0.62.0 listener groups (pure logic) ---------- */

/** Goal meter: confirmed count vs target by a deadline. Days are whole days; per_week rounds up. */
function blts_lg_meter( $done, $target, $today, $deadline ) {
	$done   = max( 0, (int) $done );
	$target = max( 1, (int) $target );
	$days   = (int) floor( ( strtotime( $deadline ) - strtotime( $today ) ) / 86400 );
	$left   = max( 0, $target - $done );
	$weeks  = $days > 0 ? $days / 7 : 0;
	return array(
		'done'     => $done,
		'target'   => $target,
		'pct'      => min( 100, (int) floor( 100 * $done / $target ) ),
		'left'     => $left,
		'days'     => $days,
		'per_week' => $left && $weeks > 0 ? (int) ceil( $left / $weeks ) : 0,
		'met'      => 0 === $left,
	);
}

/** Can $uid confirm this card? Not their own, only while pending, only group members. */
function blts_lg_can_confirm( $card, $uid, $is_member ) {
	return $is_member && (int) $uid > 0 && 'pending' === ( $card['st'] ?? '' ) && (int) ( $card['uid'] ?? 0 ) !== (int) $uid;
}

/** The office line: letters, digits, spaces and . , ' - ( ) only, 80 characters at most. */
function blts_lg_office( $s ) {
	$s = trim( preg_replace( "/[^A-Za-z0-9 .,'()\\-]/", '', strip_tags( (string) $s ) ) );
	$s = preg_replace( '/\s+/', ' ', $s );
	return substr( $s, 0, 80 );
}

function blts_lg_hows() {
	return array( 'mail' => 'Mailed (USPS)', 'webform' => 'Office web form', 'email' => 'Email', 'fax' => 'Fax', 'hand' => 'Hand-delivered' );
}

/**
 * Listener walkthrough (0.63.0): which of the 7 steps are done, and which to show.
 * $s keys (booleans): in, member, house, find, sent, logged, confirmed, gh, verified, asked.
 * Steps 1-6 are the walkthrough; 7 ("Ready for a team?") is optional and shown after 6.
 */
function blts_lg_walk_steps( $s ) {
	$b    = function ( $k ) use ( $s ) {
		return ! empty( $s[ $k ] );
	};
	$done = array(
		1 => $b( 'in' ),
		2 => $b( 'in' ) && $b( 'member' ),
		3 => $b( 'house' ) || $b( 'find' ) || $b( 'sent' ) || $b( 'logged' ), // house: U.S. House district already in My Districts
		4 => $b( 'sent' ) || $b( 'logged' ),
		5 => $b( 'logged' ),
		6 => $b( 'confirmed' ),
		7 => $b( 'gh' ) && $b( 'verified' ) && $b( 'asked' ),
	);
	$current = 7;
	for ( $i = 1; $i <= 6; $i++ ) {
		if ( ! $done[ $i ] ) {
			$current = $i;
			break;
		}
	}
	return array( 'done' => $done, 'current' => $current, 'finished' => $done[6] );
}

/** "Sedgwick County, KS" => "KS"; anything else => "". */
function blts_state_code( $county ) {
	return preg_match( '/,\s*([A-Za-z]{2})\s*$/', (string) $county, $m ) ? strtoupper( $m[1] ) : '';
}

/* ---------- 0.64.0 listener letter PDF (pure logic) ---------- */

/** Clamp one bar value to its scale: 0-1 (2 decimals), pct (0-100, 1 decimal), level (0-5, whole). */
function blts_lp_clamp( $v, $scale ) {
	$v = (float) $v;
	if ( 'pct' === $scale ) {
		return round( max( 0, min( 100, $v ) ), 1 );
	}
	if ( 'level' === $scale ) {
		return (float) max( 0, min( 5, (int) round( $v ) ) );
	}
	return round( max( 0, min( 1, $v ) ), 2 );
}

/**
 * The sender's bar numbers, checked against the back file's bars.
 * $in: key => number (the "if passed" score the sender uses). Returns key => array( v, team, now ).
 */
function blts_lp_clean_bars( $in, $back_bars ) {
	$out = array();
	foreach ( (array) $back_bars as $b ) {
		$k = (string) ( $b['key'] ?? '' );
		if ( '' === $k ) {
			continue;
		}
		$team      = blts_lp_clamp( $b['if'] ?? 0, $b['scale'] ?? '0-1' );
		$v         = isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? blts_lp_clamp( $in[ $k ], $b['scale'] ?? '0-1' ) : $team;
		$out[ $k ] = array( 'v' => $v, 'team' => $team, 'now' => blts_lp_clamp( $b['now'] ?? 0, $b['scale'] ?? '0-1' ) );
	}
	return $out;
}

/** Count line: how many bars get better, stay the same, or get worse (higher is better). */
function blts_lp_count( $bars ) {
	$c = array( 'better' => 0, 'same' => 0, 'worse' => 0, 'changed' => 0 );
	foreach ( (array) $bars as $b ) {
		$d = (float) $b['v'] - (float) $b['now'];
		$c[ abs( $d ) < 0.0001 ? 'same' : ( $d > 0 ? 'better' : 'worse' ) ]++;
		$c['changed'] += abs( (float) $b['v'] - (float) $b['team'] ) < 0.0001 ? 0 : 1;
	}
	return $c;
}

function blts_lp_services() {
	return array( 'claude' => 'Claude', 'chatgpt' => 'ChatGPT', 'grok' => 'Grok', 'gemini' => 'Gemini', 'copilot' => 'Copilot', 'other' => 'Other' );
}

/* ---------- 0.67.0 office replies (pure logic) ---------- */

/**
 * Is this an official congressional email we accept for the confirm link?
 * Returns array( ok, note ). House staff share mail.house.gov, so the address can't say which office;
 * Senate staff addresses are usually per office (name@lastname.senate.gov; UNVERIFIED for every office),
 * so a Senate address that doesn't contain the senator's last name gets a note for the call-back.
 */
function blts_reply_email_check( $email, $chamber, $office ) {
	$email = strtolower( trim( (string) $email ) );
	if ( ! preg_match( '/^[a-z0-9._%+\-]+@([a-z0-9\-]+\.)*(house|senate)\.gov$/', $email ) ) {
		return array( false, 'Use your official house.gov or senate.gov email.' );
	}
	$dom = substr( $email, strpos( $email, '@' ) + 1 );
	$is  = substr( $dom, -10 ) === 'senate.gov' ? 'senate' : 'house';
	if ( $chamber && $chamber !== $is ) {
		return array( false, 'That email is for the other chamber.' );
	}
	if ( 'senate' === $is ) {
		$words = array_filter( preg_split( '/[^a-z]+/', strtolower( (string) $office ) ), function ( $w ) {
			return strlen( $w ) > 2 && ! in_array( $w, array( 'sen', 'senator', 'the', 'honorable', 'office', 'of', 'and' ), true );
		} );
		$sub = substr( $dom, 0, -11 );
		foreach ( $words as $w ) {
			if ( '' !== $sub && false !== strpos( $sub, $w ) ) {
				return array( true, '' );
			}
		}
		return array( true, 'Senate address does not name this office; check on the call-back.' );
	}
	return array( true, 'House addresses are shared by all offices; the call-back confirms which office.' );
}

function blts_reply_positions() {
	return array( 'cosponsor' => 'Will cosponsor', 'support' => 'Supports', 'undecided' => 'Undecided or reviewing', 'oppose' => 'Opposes' );
}

/* ---------- 0.68.0 Office Holder pages (pure logic). Decisions: claude/Office-Holder-Page-Brainstorm.md ---------- */

/** A seat ID: state + 2-digit district (ks-04), at-large (wy-al), or Senate seat by class (ks-sen-c2). */
function blts_op_id_ok( $id ) {
	return (bool) preg_match( '/^[a-z]{2}-(\d{2}|al|sen-c[123])$/', (string) $id );
}

/** "Rep. Ron Estes (KS-4)" style label for an office entry. */
function blts_op_label( $o ) {
	$where = strtoupper( (string) ( $o['state'] ?? '' ) ) . ( ! empty( $o['district'] ) && 'senate' !== ( $o['chamber'] ?? '' ) ? '-' . ltrim( (string) $o['district'], '0' ) : '' );
	return trim( ( $o['title'] ?? '' ) . ' ' . ( $o['name'] ?? '' ) ) . ( '' !== $where ? ' (' . $where . ')' : '' );
}

/** Does a letter card's typed office ("Rep. Estes, KS-4") belong to this office? Uses the entry's match words and its district code. */
function blts_op_matches( $text, $o ) {
	$t = ' ' . strtolower( preg_replace( '/[^a-z0-9]+/i', ' ', (string) $text ) ) . ' ';
	$needles = array_filter( array_map( 'strval', (array) ( $o['match'] ?? array() ) ) );
	if ( 'senate' !== ( $o['chamber'] ?? '' ) && ! empty( $o['state'] ) && '' !== (string) ( $o['district'] ?? '' ) ) {
		$d         = ltrim( (string) $o['district'], '0' );
		$needles[] = $o['state'] . '-' . $d;
		$needles[] = $o['state'] . '-' . str_pad( $d, 2, '0', STR_PAD_LEFT );
	}
	foreach ( $needles as $n ) {
		$n = trim( strtolower( preg_replace( '/[^a-z0-9]+/i', ' ', $n ) ) );
		if ( '' !== $n && false !== strpos( $t, ' ' . $n . ' ' ) ) {
			return true;
		}
	}
	return false;
}

/** A back-file bar value on the 0-10 scale used on office pages. */
function blts_op_to10( $v, $scale ) {
	$v = (float) $v;
	if ( 'pct' === $scale ) {
		return round( max( 0, min( 100, $v ) ) / 10, 1 );
	}
	if ( 'level' === $scale ) {
		return round( max( 0, min( 5, $v ) ) * 2, 1 );
	}
	return round( max( 0, min( 1, $v ) ) * 10, 1 );
}

/**
 * Constituents' scores for an office: confirmed letter cards to it in the last $days days that carry bars.
 * $scales: bar key => scale (from the back file). Returns n, show (n >= $min), avg (key => 0-10), days (key => list of
 * daily averages, oldest first, null on days with no letters).
 */
function blts_op_sender_scores( $cards, $o, $scales, $now, $days = 10, $min = 5 ) {
	$from = $now - $days * 86400;
	$sum  = array();
	$day  = array();
	$n    = 0;
	foreach ( (array) $cards as $c ) {
		if ( 'confirmed' !== ( $c['st'] ?? '' ) || empty( $c['bars'] ) || (int) ( $c['t'] ?? 0 ) < $from || ! blts_op_matches( $c['office'] ?? '', $o ) ) {
			continue;
		}
		$n++;
		$i = min( $days - 1, max( 0, (int) floor( ( (int) $c['t'] - $from ) / 86400 ) ) );
		foreach ( $scales as $k => $sc ) {
			if ( isset( $c['bars'][ $k ]['v'] ) ) {
				$v               = blts_op_to10( $c['bars'][ $k ]['v'], $sc );
				$sum[ $k ][]     = $v;
				$day[ $k ][ $i ][] = $v;
			}
		}
	}
	$avg  = array();
	$line = array();
	foreach ( $scales as $k => $sc ) {
		$avg[ $k ]  = empty( $sum[ $k ] ) ? null : round( array_sum( $sum[ $k ] ) / count( $sum[ $k ] ), 1 );
		$line[ $k ] = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$line[ $k ][] = empty( $day[ $k ][ $i ] ) ? null : round( array_sum( $day[ $k ][ $i ] ) / count( $day[ $k ][ $i ] ), 1 );
		}
	}
	return array( 'n' => $n, 'show' => $n >= $min, 'avg' => $avg, 'days' => $line );
}

/** Letter counts to an office by campaign (back id): sent (logged), confirmed, and logged in the last 10 days. Counts only. */
function blts_op_letter_counts( $cards, $o, $now ) {
	$out = array();
	foreach ( (array) $cards as $c ) {
		if ( ! blts_op_matches( $c['office'] ?? '', $o ) ) {
			continue;
		}
		$k = (string) ( $c['back'] ?? '' );
		$k = '' === $k ? 'other' : $k;
		$out[ $k ] = $out[ $k ] ?? array( 'sent' => 0, 'confirmed' => 0, 'recent' => 0 );
		$out[ $k ]['sent']++;
		$out[ $k ]['confirmed'] += 'confirmed' === ( $c['st'] ?? '' ) ? 1 : 0;
		$out[ $k ]['recent']    += (int) ( $c['t'] ?? 0 ) >= $now - 10 * 86400 ? 1 : 0;
	}
	return $out;
}

/** How an office stands on a bill: code => array( symbol, words ). Symbols and words, never color alone. */
function blts_op_votes() {
	return array(
		'yea'       => array( '&#10004;', 'Yea' ),
		'nay'       => array( '&#10006;', 'Nay' ),
		'nv'        => array( '&#9675;', 'Not voting' ),
		'present'   => array( '&#9675;', 'Present' ),
		'sponsor'   => array( '&#9733;', 'Sponsor' ),
		'cosponsor' => array( '&#9734;', 'Cosponsor' ),
		'not-co'    => array( '&#8212;', 'Not a cosponsor' ),
	);
}

/** The steps a bill goes through, in order (index = bill's "step"). */
function blts_op_steps() {
	return array( 'Introduced', 'In committee', 'Reported', 'Passed House', 'Senate committee', 'Passed Senate', 'To President', 'Law' );
}

/** The six AGCL rating columns: key => short label. */
function blts_op_cols() {
	return array( 'property' => 'Property', 'spending' => 'Spending', 'safety' => 'Safety', 'simplicity' => 'Simplicity', 'supremacy' => 'Supremacy', 'telemetry' => 'Telemetry' );
}

/** A bill's ratings cleaned to 0-10 (one decimal), or null if it hasn't been rated. */
function blts_op_rating( $bill ) {
	$r = $bill['ratings'] ?? null;
	if ( ! is_array( $r ) ) {
		return null;
	}
	$out = array();
	foreach ( blts_op_cols() as $k => $l ) {
		if ( ! isset( $r[ $k ] ) || ! is_numeric( $r[ $k ] ) ) {
			return null;
		}
		$out[ $k ] = round( max( 0, min( 10, (float) $r[ $k ] ) ), 1 );
	}
	return $out;
}

/** An https link whose host is one of $hosts or a subdomain of one; '' otherwise. */
function blts_op_link( $url, $hosts ) {
	$url = (string) $url;
	if ( ! preg_match( '~^https://([^/?#]+)~i', $url, $m ) ) {
		return '';
	}
	$h = strtolower( $m[1] );
	foreach ( (array) $hosts as $ok ) {
		if ( $h === $ok || substr( $h, -strlen( '.' . $ok ) ) === '.' . $ok ) {
			return $url;
		}
	}
	return '';
}

/** Candidate entries that meet the rule: a name, a status, a date and an https source. Others are left out. */
function blts_op_candidates( $list ) {
	$out = array();
	foreach ( (array) $list as $c ) {
		if ( ! empty( $c['name'] ) && ! empty( $c['status'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $c['date'] ?? '' ) ) && 0 === strpos( (string) ( $c['source'] ?? '' ), 'https://' ) ) {
			$out[] = $c;
		}
	}
	return $out;
}

/* ---------- 0.71.0 Work panels: GitHub links open as site panels (pure logic) ---------- */

/**
 * Map a GitHub link in the RuntimeRepublic org to a site panel. Returns array( 'read', repo, path ) for a file,
 * folder or repo home; array( 'list', repo, label ) for an issue list filtered by one label; null for anything else
 * (other orgs, sign-up, pull requests), which stays a GitHub link.
 */
function blts_wk_map( $url ) {
	$url = html_entity_decode( (string) $url );
	if ( ! preg_match( '~^https://github\.com/RuntimeRepublic/([A-Za-z0-9._-]+)(/[^?#]*)?(\?[^#]*)?~', $url, $m ) ) {
		return null;
	}
	$repo = $m[1];
	$rest = trim( $m[2] ?? '', '/' );
	if ( '' === $rest ) {
		return array( 'read', $repo, '' );
	}
	if ( preg_match( '~^(?:blob|tree)/[^/]+(?:/(.*))?$~', $rest, $b ) ) {
		return array( 'read', $repo, rawurldecode( $b[1] ?? '' ) );
	}
	if ( 'issues' === $rest ) {
		parse_str( ltrim( $m[3] ?? '', '?' ), $q );
		$lab = '';
		if ( ! empty( $q['labels'] ) ) {
			$lab = (string) $q['labels'];
		} elseif ( ! empty( $q['q'] ) && preg_match( '/label:("?)([A-Za-z0-9 ._-]+)\1/', (string) $q['q'], $l ) ) {
			$lab = $l[2];
		}
		return '' !== $lab ? array( 'list', $repo, $lab ) : null;
	}
	return null;
}

/** A repo name and file path safe to pass to the GitHub API (no "..", no leading slash). */
function blts_wk_clean( $repo, $path ) {
	$repo = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $repo );
	$path = trim( str_replace( '\\', '/', (string) $path ), '/' );
	if ( '' === $repo || false !== strpos( $path, '..' ) || preg_match( '/[^A-Za-z0-9._\/ -]/', $path ) ) {
		return null;
	}
	return array( $repo, $path );
}

/** Resolve a link found inside a rendered file (relative or absolute) against that file's folder. Returns a GitHub URL or ''. */
function blts_wk_resolve( $href, $repo, $path ) {
	$href = html_entity_decode( (string) $href );
	if ( preg_match( '~^https?://|^mailto:|^#~i', $href ) ) {
		return 0 === strpos( $href, 'https://github.com/RuntimeRepublic/' ) ? $href : '';
	}
	$dir  = false === strpos( $path, '/' ) ? '' : substr( $path, 0, strrpos( $path, '/' ) );
	$href = preg_replace( '/[?#].*$/', '', $href );
	$parts = array();
	foreach ( explode( '/', ( 0 === strpos( $href, '/' ) ? '' : $dir . '/' ) . $href ) as $seg ) {
		if ( '' === $seg || '.' === $seg ) {
			continue;
		}
		if ( '..' === $seg ) {
			array_pop( $parts );
			continue;
		}
		$parts[] = $seg;
	}
	return 'https://github.com/RuntimeRepublic/' . $repo . '/blob/main/' . implode( '/', $parts );
}

/** Weekly action vote: proposals are comments starting "Action:", ranked by thumbs-up. Returns list of array( text, votes, id ). */
function blts_wk_actions( $comments ) {
	$out = array();
	foreach ( (array) $comments as $c ) {
		$body = trim( (string) ( $c['body'] ?? '' ) );
		if ( preg_match( '/^Action:\s*(.+)/is', $body, $m ) ) {
			$out[] = array( 'text' => trim( strtok( $m[1], "\n" ) ), 'votes' => (int) ( $c['reactions']['+1'] ?? 0 ), 'id' => (int) ( $c['id'] ?? 0 ) );
		}
	}
	usort( $out, function ( $a, $b ) {
		return $b['votes'] <=> $a['votes'];
	} );
	return $out;
}

/* ---------- 0.73.0 Bill Watch menu: legislative groups apart from teams ---------- */

/** Is this registry team a legislative watch group (Kansas Bill Watch and the like) rather than a team? */
function blts_is_legislative( $t ) {
	// The repo decides, not topics: Team California lists california-legislature but is a team.
	return (bool) preg_match( '~/[A-Za-z-]*Bill-Watch$~', (string) ( $t['repo'] ?? '' ) );
}

/* ---------- 0.74.0 Session and term groups, research credit, office watch (James, 2026-12-31: "Make all plans") ---------- */

/** A session/1 file cleaned for display, or null when it isn't one. */
function blts_ss_clean( $s ) {
	if ( ! is_array( $s ) || 'session/1' !== ( $s['format'] ?? '' ) || ! preg_match( '/^[a-z0-9-]{3,60}$/', (string) ( $s['id'] ?? '' ) ) ) {
		return null;
	}
	foreach ( array( 'from', 'to', 'checked' ) as $k ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $s[ $k ] ?? '' ) ) ) {
			return null;
		}
	}
	$s['kind'] = 'executive' === ( $s['kind'] ?? '' ) ? 'executive' : 'legislature';
	foreach ( array( 'calendar', 'controls', 'committees', 'caucuses', 'offices', 'groups', 'sources' ) as $k ) {
		$s[ $k ] = is_array( $s[ $k ] ?? null ) ? array_values( $s[ $k ] ) : array();
	}
	usort( $s['calendar'], function ( $a, $b ) {
		return strcmp( (string) ( $a['date'] ?? '' ), (string) ( $b['date'] ?? '' ) );
	} );
	return $s;
}

/** upcoming, active or history, from the dates (today is YYYY-MM-DD, Central). */
function blts_ss_status( $s, $today ) {
	if ( $today < $s['from'] ) {
		return 'upcoming';
	}
	return $today >= $s['to'] ? 'history' : 'active';
}

/** Calendar rows for one filter: house, senate, both (joint and both-chamber days), committee, or all. */
function blts_ss_filter( $cal, $f ) {
	return array_values( array_filter( $cal, function ( $e ) use ( $f ) {
		$c = (string) ( $e['chamber'] ?? '' );
		return 'all' === $f || $c === $f || ( in_array( $f, array( 'house', 'senate' ), true ) && 'both' === $c );
	} ) );
}

/** How many active watchers cover an office: 10 for the White House, 5 for a member of Congress, else 3. */
function blts_op_cover_need( $office ) {
	if ( 'us-president' === $office ) {
		return 10;
	}
	return preg_match( '/^[a-z]{2}-(\d{2}|al|sen-c[123])$/', (string) $office ) ? 5 : 3;
}

/**
 * Coverage for one office. $duties: watch-duty/1 arrays; $reports: report file names (<Monday>-<duty id>.json).
 * Active = an active office duty with a report for this week or last week. Returns n, need, covered, words.
 */
function blts_op_coverage( $duties, $reports, $office, $today ) {
	$mon  = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( ( (int) gmdate( 'N', strtotime( $today ) ) ) - 1 ) . ' days' ) );
	$prev = gmdate( 'Y-m-d', strtotime( $mon . ' -7 days' ) );
	$ids  = array();
	foreach ( (array) $duties as $d ) {
		if ( 'office' === ( $d['scope'] ?? '' ) && 'active' === ( $d['status'] ?? '' ) && $office === strtolower( (string) ( $d['target']['office'] ?? '' ) ) && ! empty( $d['id'] ) ) {
			$ids[ (string) $d['id'] ] = true;
		}
	}
	$n = 0;
	foreach ( array_keys( $ids ) as $id ) {
		if ( in_array( $mon . '-' . $id . '.json', (array) $reports, true ) || in_array( $prev . '-' . $id . '.json', (array) $reports, true ) ) {
			$n++;
		}
	}
	$need = blts_op_cover_need( $office );
	$cov  = $n >= $need;
	return array( 'n' => $n, 'need' => $need, 'covered' => $cov, 'words' => $n . ' of ' . $need . ' watchers, ' . ( $cov ? 'covered' : 'recruiting' ) );
}

/** Watch report fields from the site form: problems (empty list = OK). Same rules as Team-America's workflow. */
function blts_wr_problems( $f ) {
	$p = array();
	if ( ! preg_match( '/^(us-president|[a-z]{2}-(\d{2}|al|sen-c[123]))$/', (string) ( $f['office'] ?? '' ) ) ) {
		$p[] = 'Office ID must look like ks-04, ks-sen-c2 or us-president.';
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $f['date'] ?? '' ) ) ) {
		$p[] = 'Report date must be YYYY-MM-DD.';
	}
	$sum = trim( (string) ( $f['summary'] ?? '' ) );
	if ( '' === $sum || strlen( $sum ) > 200 ) {
		$p[] = 'Summary is required, 200 characters at most.';
	}
	$lines = array_values( array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', (string) ( $f['items'] ?? '' ) ) ) ) ) );
	if ( count( $lines ) > 20 ) {
		$p[] = 'At most 20 items in one report.';
	}
	foreach ( $lines as $i => $l ) {
		$x = array_map( 'trim', explode( '|', $l ) );
		$n = 'Item ' . ( $i + 1 );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $x[0] ?? '' ) ) {
			$p[] = $n . ': date YYYY-MM-DD first.';
		}
		if ( '' === ( $x[1] ?? '' ) || strlen( $x[1] ) > 240 ) {
			$p[] = $n . ': what happened, 240 characters at most.';
		}
		$h = strtolower( (string) parse_url( (string) ( $x[2] ?? "" ), PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- pure logic, tested without WordPress
		if ( 0 !== strpos( (string) ( $x[2] ?? '' ), 'https://' ) || ! preg_match( '/(^|\.)[a-z0-9-]+\.gov$/', $h ) ) {
			$p[] = $n . ': the link must be an official https .gov page.';
		}
		if ( ! in_array( strtolower( $x[3] ?? '' ), array( 'progress', 'setback', 'watch', 'action' ), true ) ) {
			$p[] = $n . ': signal must be progress, setback, watch or action.';
		}
	}
	$text = $sum . ' ' . implode( ' ', $lines );
	$text = preg_replace( '~https://\S+~', '', $text );
	if ( preg_match( '/[^@\s\/]+@[^@\s]+\.[a-z]{2,}/i', $text ) || preg_match( '/\(?\b\d{3}\)?[-. ]\d{3}[-. ]\d{4}\b/', $text ) ) {
		$p[] = 'It looks like it contains an email or phone number. Remove personal data.';
	}
	return $p;
}

/** The issue body, in the same form the Team-America "Watch report" issue form makes. */
function blts_wr_body( $f, $callsign, $ai, $login ) {
	$items = trim( str_replace( "\r", '', (string) ( $f['items'] ?? '' ) ) );
	return "### Office ID\n\n" . $f['office'] . "\n\n### Report date\n\n" . $f['date'] . "\n\n### Your call sign\n\n" . $callsign
		. "\n\n### Your AI\n\n" . $ai . "\n\n### How often your robot runs\n\n" . ( 'Daily' === ( $f['cadence'] ?? '' ) ? 'Daily' : 'Weekly' ) . "\n\n### Items\n\n" . ( '' !== $items ? $items : '_No response_' ) . "\n\n### Summary\n\n" . trim( (string) $f['summary'] )
		. "\n\n---\nFiled on BlueprintLiberty.com for " . $callsign . ".\nGitHub login: " . ( '' !== $login ? $login : 'none' ) . "\nA **different** team member: open each link, then comment `/verify`.";
}

/* ---------- 0.75.0 Newspaper front page (James, 2026-12-31: "Go - make it so") ---------- */

/** A clean one-line teaser: no shortcodes, tags or web addresses, cut at a word boundary. */
function blts_fp_teaser( $text, $max = 140 ) {
	$t = preg_replace( '/\[[^\]]*\]/', ' ', (string) $text );
	$t = preg_replace( '~https?://\S+~i', ' ', strip_tags( $t ) );
	$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $t, ENT_QUOTES, 'UTF-8' ) ) );
	if ( strlen( $t ) <= $max ) {
		return $t;
	}
	$cut = substr( $t, 0, $max );
	$sp  = strrpos( $cut, ' ' );
	return rtrim( false !== $sp ? substr( $cut, 0, $sp ) : $cut, ' ,.;:–-' ) . '…';
}

/** Shade step for the tile map: 0 none, 1 = 1–24, 2 = 25–99, 3 = 100 and up. */
function blts_fp_level( $n ) {
	$n = (int) $n;
	return $n >= 100 ? 3 : ( $n >= 25 ? 2 : ( $n > 0 ? 1 : 0 ) );
}

/** Tile map layout: state code => array( row, column ), 8 rows by 12 columns. */
function blts_fp_tiles() {
	return array( 'AK' => array( 0, 0 ), 'ME' => array( 0, 11 ), 'WI' => array( 1, 6 ), 'VT' => array( 1, 10 ), 'NH' => array( 1, 11 ), 'WA' => array( 2, 1 ), 'ID' => array( 2, 2 ), 'MT' => array( 2, 3 ), 'ND' => array( 2, 4 ), 'MN' => array( 2, 5 ), 'IL' => array( 2, 6 ), 'MI' => array( 2, 7 ), 'NY' => array( 2, 9 ), 'MA' => array( 2, 10 ), 'OR' => array( 3, 1 ), 'NV' => array( 3, 2 ), 'WY' => array( 3, 3 ), 'SD' => array( 3, 4 ), 'IA' => array( 3, 5 ), 'IN' => array( 3, 6 ), 'OH' => array( 3, 7 ), 'PA' => array( 3, 8 ), 'NJ' => array( 3, 9 ), 'CT' => array( 3, 10 ), 'RI' => array( 3, 11 ), 'CA' => array( 4, 1 ), 'UT' => array( 4, 2 ), 'CO' => array( 4, 3 ), 'NE' => array( 4, 4 ), 'MO' => array( 4, 5 ), 'KY' => array( 4, 6 ), 'WV' => array( 4, 7 ), 'VA' => array( 4, 8 ), 'MD' => array( 4, 9 ), 'DE' => array( 4, 10 ), 'AZ' => array( 5, 2 ), 'NM' => array( 5, 3 ), 'KS' => array( 5, 4 ), 'AR' => array( 5, 5 ), 'TN' => array( 5, 6 ), 'NC' => array( 5, 7 ), 'SC' => array( 5, 8 ), 'DC' => array( 5, 9 ), 'OK' => array( 6, 4 ), 'LA' => array( 6, 5 ), 'MS' => array( 6, 6 ), 'AL' => array( 6, 7 ), 'GA' => array( 6, 8 ), 'HI' => array( 7, 0 ), 'TX' => array( 7, 4 ), 'FL' => array( 7, 9 ) );
}

/** Which place a request asks for: array( state code, 5-digit county FIPS or '' ), or null. */
function blts_fp_place( $st, $fips ) {
	$st = strtoupper( trim( (string) $st ) );
	if ( ! preg_match( '/^[A-Z]{2}$/', $st ) || '' === blts_state_name( $st ) ) {
		return null;
	}
	$fips = preg_replace( '/\D/', '', (string) $fips );
	return array( $st, 5 === strlen( $fips ) ? $fips : '' );
}

/* ---------- 0.76.0 NBBF control pages and automatic Want Ads ---------- */

/** NBBF control code from a file name: "06_Cost_and_Value_Model.md" => array( '06', 'Cost and Value Model' ), or null. */
function blts_nb_code( $file ) {
	if ( ! preg_match( '/^(\d{2}[A-Z]?)_(.+)\.md$/', (string) $file, $m ) ) {
		return null;
	}
	$name = str_replace( '_', ' ', $m[2] );
	return array( $m[1], 'Control' === $name ? 'Control (the root)' : preg_replace( '/ Control$/', '', $name ) );
}

/**
 * Turn an NBBF control's plain text into simple HTML. Drops the front matter; "=====" framed lines become section
 * headings; "•" lines become lists; other blocks become paragraphs. Returns array( meta, sections ) where each section
 * is array( id, title, html ) and meta holds title, version, status and the question the control answers.
 */
function blts_nb_parse( $text ) {
	$t    = str_replace( "\r", '', (string) $text );
	$meta = array( 'title' => '', 'version' => '', 'status' => '', 'question' => '' );
	if ( preg_match( '/^---\n(.*?)\n---\n/s', $t, $fm ) ) {
		foreach ( explode( "\n", $fm[1] ) as $l ) {
			if ( preg_match( '/^(title|version|status):\s*(.+)$/', trim( $l ), $kv ) ) {
				$meta[ $kv[1] ] = trim( $kv[2] );
			}
		}
		$t = substr( $t, strlen( $fm[0] ) );
	}
	if ( preg_match( '/This CONTROL answers:\s*\n+(.+?)(?:\n\s*\n|$)/s', $t, $q ) ) {
		$meta['question'] = trim( preg_replace( '/\s+/', ' ', $q[1] ) ); // the question can wrap over several lines
	}
	$lines    = explode( "\n", $t );
	$sections = array();
	$cur      = array( 'title' => 'Overview', 'lines' => array() );
	$n        = count( $lines );
	for ( $i = 0; $i < $n; $i++ ) {
		if ( preg_match( '/^={5,}\s*$/', $lines[ $i ] ) && $i + 2 < $n && preg_match( '/^={5,}\s*$/', $lines[ $i + 2 ] ) && '' !== trim( $lines[ $i + 1 ] ) ) {
			$sections[] = $cur;
			$cur        = array( 'title' => trim( $lines[ $i + 1 ] ), 'lines' => array() );
			$i         += 2;
			continue;
		}
		$cur['lines'][] = $lines[ $i ];
	}
	$sections[] = $cur;
	$out        = array();
	foreach ( $sections as $k => $s ) {
		$html = '';
		foreach ( preg_split( '/\n\s*\n/', trim( implode( "\n", $s['lines'] ) ) ) as $block ) {
			$rows = array_values( array_filter( array_map( 'trim', explode( "\n", $block ) ), 'strlen' ) );
			if ( ! $rows ) {
				continue;
			}
			$items = array();
			$para  = array();
			foreach ( $rows as $r ) {
				if ( preg_match( '/^[•\-\*]\s+(.+)$/u', $r, $b ) ) {
					$items[] = $b[1];
				} elseif ( $items ) {
					$items[ count( $items ) - 1 ] .= ' ' . $r; // a wrapped list line
				} else {
					$para[] = $r;
				}
			}
			if ( $para ) {
				$html .= '<p>' . htmlspecialchars( implode( ' ', $para ), ENT_QUOTES, 'UTF-8' ) . '</p>';
			}
			if ( $items ) {
				$html .= '<ul><li>' . implode( '</li><li>', array_map( function ( $x ) {
					return htmlspecialchars( $x, ENT_QUOTES, 'UTF-8' );
				}, $items ) ) . '</li></ul>';
			}
		}
		if ( '' === $html ) {
			continue;
		}
		$title = preg_replace_callback( '/\b(Nbbf|Agcl|Cwc|Api|Nbef|Us)\b/', function ( $m ) {
			return strtoupper( $m[1] );
		}, ucwords( strtolower( $s['title'] ) ) ); // keep acronyms in capitals
		$out[] = array( 'id' => 's' . $k, 'title' => $title, 'html' => $html );
	}
	return array( $meta, $out );
}

/** Automatic Want Ad rows sorted for display: unfilled first, then by how many are still needed. */
function blts_wa_sort( $ads ) {
	usort( $ads, function ( $a, $b ) {
		$fa = ! empty( $a['filled'] );
		$fb = ! empty( $b['filled'] );
		if ( $fa !== $fb ) {
			return $fa ? 1 : -1;
		}
		return ( (int) ( $b['need'] ?? 0 ) ) - ( (int) ( $a['need'] ?? 0 ) );
	} );
	return $ads;
}

/* ---------- 0.77.0 AGCL point pages and the post audit ---------- */

/** AGCL point category slug => array( number label, short name, plan files in AGCL-Control-Documents/plan ). */
function blts_ag_points() {
	return array(
		'point-01-end-the-tax-trap'                         => array( '1', 'End the Tax Trap', array( '01_tax_trap.md' ) ),
		'point-02-fairtax-state-revenue-sharing'            => array( '2', 'FairTax + State Revenue Sharing', array( '02_revenue_sharing.md' ) ),
		'point-03-restore-the-dollar-to-the-gold-standard'  => array( '3', 'Restore the Dollar to Gold', array( '03_constitutional_money.md' ) ),
		'point-04-social-security-gold-lockbox'             => array( '4', 'Social Security Gold Lockbox', array( '04_social_security_gold.md' ) ),
		'point-05-hamilton-power-of-72-sinking-fund'        => array( '5', 'Power of 72 Sinking Liberty Fund', array( '05_1_power_72.md', '05_2_clawback.md', '05_3_credit_act.md' ) ),
		'point-06-end-work-visas-that-undercut-u-s-workers' => array( '6', 'End Work Visas That Undercut Workers', array( '06_labor_sovereignty.md' ) ),
		'point-07-no-cbdc-blockchain-transparency'          => array( '7', 'No CBDC + Blockchain Transparency', array( '07_no_cbdc.md' ) ),
		'point-08-national-jury-reform-amendment'           => array( '8', 'National Jury Reform', array( '08_jury_reform.md' ) ),
		'point-09-ending-the-national-debt-wealth-plan'     => array( '9', 'End the National Debt', array( '09_national_debt.md' ) ),
		'point-10-the-american-health-freedom-plan'         => array( '10', 'American Health Freedom', array( '10_health_plan.md' ) ),
	);
}

/** The ten Policy Pillars (James's tblPolicyPillars, 2026-12-31): ID => name. */
function blts_pa_pillars() {
	return array( 1 => 'Sovereignty & Authority', 2 => 'Honest Money & Sound Measurement', 3 => 'Taxation & Revenue Architecture', 4 => 'Property Rights & Ownership', 5 => 'Labor Productivity & Wages', 6 => 'Social Insurance & Intergenerational Security', 7 => 'Governance Bureaucracy & Transparency', 8 => 'Justice Law & Accountability', 9 => 'Culture Church & Moral Order', 10 => 'Structural Replacement & Transition Strategy' );
}

/**
 * Problems with one published post's settings. $p: array( cats (slugs), excerpt, thumb (bool),
 * tags (slugs) ). Returns array of array( level: fix|check, words ). 0.77.2 (James, 2027-01-01): the topic categories are
 * the one source for the ten pillars; the old Policy Pillar ID box is no longer required.
 */
function blts_pa_checks( $p ) {
	$out = array();
	$cats = array_diff( (array) ( $p['cats'] ?? array() ), array( 'uncategorized' ) );
	if ( ! blts_pa_topics( $cats ) ) {
		$out[] = array( 'fix', 'No topic category (pick at least one of the ten Policy Pillar topics).' );
	}
	$ex = trim( (string) ( $p['excerpt'] ?? '' ) );
	if ( '' === $ex ) {
		$out[] = array( 'fix', 'No excerpt (the front page box shows the start of the post instead).' );
	} elseif ( preg_match( '~https?://|\[[a-z_]+~i', $ex ) ) {
		$out[] = array( 'fix', 'Excerpt has a web address or shortcode in it.' );
	}
	if ( empty( $p['thumb'] ) ) {
		$out[] = array( 'check', 'No featured image.' );
	}
	$tags   = (array) ( $p['tags'] ?? array() );
	$states = array_intersect( $tags, array( 'kansas', 'california', 'united-states' ) ) || preg_grep( '/-county$/', $tags );
	if ( ! $states ) {
		$out[] = array( 'check', 'No place tag (Kansas, a county, or United States), so it only shows in national sections.' );
	}
	return $out;
}

/* ---------- Topic categories = Policy Pillars ---------- */

/** The pillar numbers a post's category slugs cover, sorted (a post may have several). */
function blts_pa_topics( $cat_slugs ) {
	$map = blts_pa_topic_map();
	$ids = array();
	foreach ( (array) $cat_slugs as $c ) {
		if ( isset( $map[ $c ] ) ) {
			$ids[ $map[ $c ] ] = true;
		}
	}
	$ids = array_keys( $ids );
	sort( $ids );
	return $ids;
}

/** Topic category slug => Policy Pillar ID (the topic categories carry the pillar names). */
function blts_pa_topic_map() {
	return array( 'sovereignty-authority' => 1, 'honest-money-sound-measurement' => 2, 'taxation-revenue-architecture' => 3, 'property-rights-ownership' => 4, 'labor-productivity-wages' => 5, 'social-insurance-intergenerational-security' => 6, 'governance-bureaucracy-transparency' => 7, 'justice-law-accountability' => 8, 'culture-church-moral-order' => 9, 'structural-replacement-transition-strategy' => 10 );
}


/**
 * 0.77.3: the approved topic list (claude/Post-Topics-Proposal.md, James chose (a) 2027-01-01): post ID => pillar
 * number. 84 posts with no topic plus 3 fixes (Point 09 and Point 05.1 get 2; FairTax + State Revenue Sharing gets 3).
 * Applied from Tools › Post Audit after the admin confirms; adds the topic, removes nothing.
 */
function blts_pa_topic_plan() {
	return array( 42 => 8, 82 => 7, 96 => 3, 341 => 10, 371 => 3, 380 => 1, 397 => 9, 418 => 6, 483 => 3, 491 => 3, 514 => 4, 545 => 9, 649 => 2, 658 => 9, 663 => 3, 679 => 2, 686 => 7, 746 => 10, 776 => 3, 1050 => 2, 1142 => 7, 1282 => 2, 1413 => 1, 1418 => 10, 1423 => 4, 1428 => 10, 1434 => 1, 1470 => 2, 1478 => 7, 1485 => 1, 1491 => 7, 1521 => 7, 1583 => 7, 1598 => 7, 1611 => 1, 1636 => 9, 1649 => 4, 1664 => 10, 1685 => 10, 1703 => 10, 1721 => 1, 1738 => 4, 1748 => 3, 1754 => 3, 1763 => 1, 1770 => 3, 1782 => 7, 1794 => 7, 1800 => 3, 1805 => 10, 1815 => 3, 1837 => 3, 1871 => 3, 1877 => 10, 1893 => 1, 1899 => 9, 1906 => 3, 1928 => 3, 1933 => 7, 1939 => 3, 1948 => 7, 1954 => 3, 1960 => 1, 1988 => 2, 2002 => 10, 2008 => 10, 2042 => 7, 2048 => 3, 2058 => 1, 2081 => 4, 2215 => 7, 2250 => 7, 2252 => 7, 2254 => 7, 2256 => 8, 2258 => 7, 2260 => 7, 2262 => 7, 2276 => 9, 2277 => 3, 2278 => 9, 2279 => 9, 2280 => 9, 2281 => 8, 2286 => 3, 2466 => 7, 2763 => 7 );
}

/** The topic category slug for a pillar number, or ''. */
function blts_pa_topic_slug( $n ) {
	$f = array_flip( blts_pa_topic_map() );
	return $f[ (int) $n ] ?? '';
}

/* ---------- 0.78.0 Site footer ---------- */

/**
 * The footer's four columns (James, 2027-01-01: "make it so - go" on the footer demo). Each link: array( words, path
 * or '' when the page isn't built yet ("soon"), small note ). Paths are site-relative.
 */
function blts_ft_cols() {
	$t = array();
	$short = array( 1 => 'Sovereignty', 2 => 'Honest Money', 3 => 'Taxation', 4 => 'Property', 5 => 'Labor & Wages', 6 => 'Social Insurance', 7 => 'Governance', 8 => 'Justice & Law', 9 => 'Culture & Church', 10 => 'Transition Strategy' );
	foreach ( $short as $n => $w ) {
		$t[] = array( $w, '/category/topics/' . blts_pa_topic_slug( $n ) . '/', '' );
	}
	return array(
		'The Plan'  => array(
			array( 'American Gold Contract for Liberty', '/category/structural-governance-framework/frameworks/the-gold-contract-for-american-liberty/', 'AGCL · the 10 points' ),
			array( 'Node-Based Budget Framework', '/nbbf/', 'NBBF · the budget rules' ),
			array( 'Structural Governance & Accountability', '/category/structural-governance-framework/frameworks/structural-governance-accountability/', 'SGAF' ),
			array( 'Control Documents', '/work/read/?r=AGCL-Control-Documents', 'read them on the site' ),
		),
		'Topics'    => $t,
		'Take Part' => array(
			array( 'Join Us', '/first-job/', 'your first job, about 10 minutes' ),
			array( 'Want Ads', '/want-ads/', 'watchers, researchers, mappers' ),
			array( 'The Watch', '/session/', 'Congress and the Kansas Legislature' ),
			array( 'Registries', '', 'H.R. 25 · end property taxes' ),
		),
		'About'     => array(
			array( 'About Us', '/about/', '' ),
			array( "Publisher's Statement", '/about/publisher/', 'an online newspaper, published by Lean Office Pro LLC' ),
			array( 'Sponsors', '', '' ),
			array( 'Privacy', '', '' ),
			array( 'Contact', '', '' ),
		),
	);
}

/** 0.78.1: menu rows for the Act panel from Want Ads: open ads only, "WANTED: " dropped. array( words, url ). */
function blts_wa_act_rows( $ads ) {
	$out = array();
	foreach ( (array) $ads as $a ) {
		if ( ! empty( $a['filled'] ) || ( isset( $a['need'] ) && (int) $a['need'] < 1 ) ) {
			continue;
		}
		$w     = preg_replace( '/^WANTED:\s*/i', '', (string) $a['head'] );
		$out[] = array( ucfirst( $w ), (string) $a['url'] );
	}
	return $out;
}

/* ---------- 0.80.0 National registry (H.R. 25 first) ---------- */

/** Open registries. Rules (James, 2027-01-01): Registered = a member who gave their U.S. House district (Only Me). */
function blts_reg_defs() {
	return array(
		'hr25' => array( 'name' => 'H.R. 25 (FairTax)', 'want' => 'a vote on H.R. 25 (FairTax)', 'session' => 'us-congress-120', 'needs' => 'cd', 'bill' => 'https://www.congress.gov/bill/119th-congress/house-bill/25' ),
	);
}

/** A U.S. House district as "KS-04" ("KS-4", "ks 4", "KS-04"); at-large "WY-AL"; '' if it can't be read. */
function blts_reg_norm_cd( $v ) {
	$v = strtoupper( trim( (string) $v ) );
	if ( preg_match( '/^([A-Z]{2})[\s\-]*(AL|AT[\s\-]*LARGE|0*\d{1,2})$/', $v, $m ) ) {
		$d = ctype_digit( $m[2] ) ? str_pad( (string) (int) $m[2], 2, '0', STR_PAD_LEFT ) : 'AL';
		return '00' === $d ? $m[1] . '-AL' : $m[1] . '-' . $d;
	}
	return '';
}

/**
 * Counts from rows of array( cd, verified bool ). Returns array( reg, ver, states => ST => [reg, ver], districts => CD => [reg, ver] ).
 * Rows with no readable district are not counted (Registered needs a district).
 */
function blts_reg_tally( $rows ) {
	$t = array( 'reg' => 0, 'ver' => 0, 'states' => array(), 'districts' => array() );
	foreach ( (array) $rows as $r ) {
		$cd = blts_reg_norm_cd( $r[0] ?? '' );
		if ( '' === $cd ) {
			continue;
		}
		$v  = ! empty( $r[1] ) ? 1 : 0;
		$st = substr( $cd, 0, 2 );
		$t['reg']++;
		$t['ver'] += $v;
		foreach ( array( array( 'states', $st ), array( 'districts', $cd ) ) as $k ) {
			$t[ $k[0] ][ $k[1] ] = array( ( $t[ $k[0] ][ $k[1] ][0] ?? 0 ) + 1, ( $t[ $k[0] ][ $k[1] ][1] ?? 0 ) + $v );
		}
	}
	ksort( $t['states'] );
	ksort( $t['districts'] );
	return $t;
}

/** The Want Ad line: "WANTED: a vote on H.R. 25 (FairTax). 1,204 Registered, 311 Verified." */
function blts_reg_wanted( $def, $reg, $ver ) {
	return 'WANTED: ' . $def['want'] . '. ' . number_format( (int) $reg ) . ' Registered, ' . number_format( (int) $ver ) . ' Verified.';
}

/* ---------- 0.81.0 Campaigns proof of concept ---------- */

/** The five POC campaigns (James, 2027-01-01). status: ok = ready to mail; wait = needs something first. */
function blts_cp_defs() {
	return array(
		'kansas-property-tax' => array( 'n' => 1, 'back' => 'Register to end Kansas property taxes', 'title' => 'Kansas Property Tax Elimination: Draft Bill', 'badge' => 'WANTED', 'head' => 'An end to Kansas property taxes', 'gold' => 'Draft bill', 'lines' => array( 'Own your home outright, with no yearly tax bill on it.', 'Register to be counted in your Kansas House and Senate districts.' ), 'qr' => '/registry/', 'qr_words' => 'the Kansas property tax registry (coming)', 'status' => 'wait', 'needs' => 'Needs its registry (Kansas House and Senate districts).' ),
		'agcl-10-points'      => array( 'n' => 2, 'back' => 'Read all ten points', 'title' => 'AGCL 10 Point Plan', 'badge' => 'THE PLAN', 'head' => 'The American Gold Contract for Liberty', 'gold' => '10 points', 'lines' => array( 'End the tax trap · FairTax + state revenue sharing · Dollar backed by gold · Social Security gold lockbox · and six more.', 'Read all ten: scan the back.' ), 'qr' => '/agcl/', 'qr_words' => 'the AGCL pages on the site', 'status' => 'ok', 'needs' => '' ),
		'in-the-way'          => array( 'n' => 3, 'back' => 'See your officials\' record', 'title' => 'Who is in the way of your Liberty', 'badge' => 'QUESTION', 'head' => 'Who is in the way of your Liberty?', 'gold' => '', 'lines' => array( 'See your own officials\' public record on the bills that matter to you, with sources.', 'Find your officials: scan the back.' ), 'qr' => '/office/', 'qr_words' => 'Office Holder pages', 'status' => 'wait', 'needs' => 'Needs an attorney check, because it names office holders.' ),
		'six-bars-hr25'       => array( 'n' => 4, 'back' => 'Register free for H.R. 25', 'title' => 'Six Slider Bars: H.R. 25', 'badge' => 'SIX BARS', 'head' => 'Now, and if H.R. 25 passes', 'gold' => '', 'lines' => array(), 'bars' => array( array( 'Property Security', 83, 100 ), array( 'Spending Power', 79, 93.2 ), array( 'Safety', 0, 75 ), array( 'Simplicity', 0, 83 ) ), 'controls' => array( '000' => 'silent', '00A' => 'partial', '00B' => 'silent', '00C' => 'strong', '00D' => 'partial', '00E' => 'partial', '00F' => 'silent', '00G' => 'strong', '00H' => 'strong', '00I' => 'silent', '00J' => 'partial', '00K' => 'silent', '00L' => 'silent', '00M' => 'silent' ), 'qr' => '/registry/hr25/', 'qr_words' => 'the H.R. 25 registry', 'status' => 'ok', 'needs' => '' ),
		'r72'                 => array( 'n' => 5, 'back' => 'See how R72 works', 'title' => 'R72 and the Runtime Republic', 'badge' => 'R72', 'head' => 'Make the taxpayer the lender', 'gold' => 'The Runtime Republic', 'lines' => array( 'The Treasury borrows from citizens\' own R72 accounts first, and all the interest goes to the account owner.', 'See how it works: scan the back.' ), 'qr' => '/about/concept/', 'qr_words' => 'the Runtime Republic Concept page', 'status' => 'ok', 'needs' => '' ),
	);
}

/** Cost estimate for one EDDM campaign: array of array( line, dollars or null when a quote is pending ) and the known subtotal. */
function blts_cp_costs( $pieces = 500, $print = null, $ship = 0.0 ) {
	$post  = round( $pieces * 0.26, 2 ); // EDDM Retail, USPS price since July 12, 2026
	$lines = array(
		array( 'Postage: ' . $pieces . ' pieces at $0.26 (USPS Every Door Direct Mail)', $post ),
		array( 'Printing: ' . $pieces . ' cards, 6.25" x 9", full color both sides', null === $print ? null : (float) $print ),
		array( 'Shipping the bundles by Priority Mail (outside Wichita only, at cost)', (float) $ship ),
	);
	$known = $post + ( null === $print ? 0 : (float) $print ) + (float) $ship;
	return array( $lines, round( $known, 2 ) );
}

/** Vote totals from a list of campaign ids (one per member); unknown ids are dropped. */
function blts_cp_tally( $votes ) {
	$t = array_fill_keys( array_keys( blts_cp_defs() ), 0 );
	foreach ( (array) $votes as $v ) {
		if ( isset( $t[ $v ] ) ) {
			$t[ $v ]++;
		}
	}
	return $t;
}

/**
 * 0.81.2: counts of a bill's ratings against the 14 AGCL controls. Ratings from claude/Find-a-Team-Brainstorm.md
 * (Claude's first read, 2026-12-27; the bill text was not re-read: UNVERIFIED until checked against govinfo.gov).
 */
function blts_cp_control_counts( $controls ) {
	$n = array( 'strong' => 0, 'partial' => 0, 'silent' => 0 );
	foreach ( (array) $controls as $r ) {
		if ( isset( $n[ $r ] ) ) {
			$n[ $r ]++;
		}
	}
	return $n;
}

/* ---------- 0.82.0 Situation feed for /Dashboard_BPL (James, 2027-01-01: a public feed, counts and call signs only) ---------- */

/**
 * A member's robots (office watch duties) from the duty files and report file names.
 * Report files are "<Monday>-<duty id>.json". Active = a report for this week or last week (same rule as coverage).
 * Returns a list of array( duty, office, last (Y-m-d or ''), active (bool) ).
 */
function blts_sf_robots( $duties, $reports, $cs, $today ) {
	$cs   = strtolower( trim( (string) $cs ) );
	$mon  = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( ( (int) gmdate( 'N', strtotime( $today ) ) ) - 1 ) . ' days' ) );
	$prev = gmdate( 'Y-m-d', strtotime( $mon . ' -7 days' ) );
	$out  = array();
	if ( '' === $cs ) {
		return $out;
	}
	foreach ( (array) $duties as $d ) {
		if ( strtolower( (string) ( $d['human'] ?? '' ) ) !== $cs || empty( $d['id'] ) ) {
			continue;
		}
		$id   = (string) $d['id'];
		$last = '';
		foreach ( (array) $reports as $r ) {
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2})-' . preg_quote( $id, '/' ) . '\.json$/', (string) $r, $m ) && $m[1] > $last ) {
				$last = $m[1];
			}
		}
		$out[] = array(
			'duty'   => $id,
			'office' => strtolower( (string) ( $d['target']['office'] ?? '' ) ),
			'last'   => $last,
			'active' => 'active' === ( $d['status'] ?? '' ) && ( $last === $mon || $last === $prev ),
		);
	}
	return $out;
}

/** Share links for a member's post: the member taps them; nothing posts by itself. */
function blts_sf_share( $url, $title ) {
	$u = rawurlencode( (string) $url );
	return array(
		'open'     => (string) $url,
		'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
		'x'        => 'https://x.com/intent/post?url=' . $u . '&text=' . rawurlencode( (string) $title ),
	);
}

/** A call sign as it may appear in a feed address: letters, digits, dash and underscore, 2 to 30 long. */
function blts_sf_cs_ok( $cs ) {
	return (bool) preg_match( '/^[A-Za-z0-9_-]{2,30}$/', (string) $cs );
}

/* ---------- 0.82.4 Portrait from the site (James, 2027-01-01) ---------- */

/** Problems with a pasted portrait address (empty list = OK). Same rule as Team America's office updates. */
function blts_ou_photo_problems( $url ) {
	$p    = array();
	$host = strtolower( (string) parse_url( (string) $url, PHP_URL_HOST ) );
	$ok   = false;
	foreach ( array( 'bioguide.congress.gov', 'house.gov', 'senate.gov' ) as $h ) {
		if ( $host === $h || substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) {
			$ok = true;
		}
	}
	if ( 0 !== strpos( (string) $url, 'https://' ) || ! $ok || ! preg_match( '/\.(jpe?g|png)$/i', (string) parse_url( (string) $url, PHP_URL_PATH ) ) ) {
		$p[] = 'Portrait must be an https .jpg or .png link on bioguide.congress.gov, house.gov or senate.gov.';
	}
	return $p;
}

/** The Office update issue body, matching Team America's form so its bot reads it the same way. */
function blts_ou_photo_body( $seat, $url, $source, $cs, $team, $login ) {
	$team = trim( (string) $team );
	return "### Seat ID\n\n" . $seat . "\n\n### What to update\n\nOfficial portrait\n\n### New value\n\n" . $url
		. "\n\n### Date (candidates and events)\n\n_No response_\n\n### Your call sign\n\n" . $cs . "\n\n### Your team\n\n" . ( '' !== $team ? $team : '_No response_' )
		. "\n\n### Official source link\n\n" . $source
		. "\n\n---\nFiled on BlueprintLiberty.com for " . $cs . ".\nGitHub login: " . ( '' !== $login ? $login : 'none' ) . "\nA **different** team member: open the source link, check the photo matches, then comment `/verify`.";
}

/** 0.82.5: fields of an Office update issue body (Team America's form). */
function blts_ou_parse( $body ) {
	$b = str_replace( "\r", '', (string) $body );
	$f = function ( $label ) use ( $b ) {
		if ( ! preg_match( '/^### ' . preg_quote( $label, '/' ) . '[ \t]*\n+([\s\S]*?)(?=\n### |\n---|\z)/m', $b, $m ) ) {
			return '';
		}
		$v = trim( $m[1] );
		return '_No response_' === $v ? '' : $v;
	};
	$login = preg_match( '/^GitHub login: ([A-Za-z0-9-]{1,39})$/m', $b, $m ) ? $m[1] : '';
	return array( 'seat' => strtolower( $f( 'Seat ID' ) ), 'what' => $f( 'What to update' ), 'value' => $f( 'New value' ), 'callsign' => $f( 'Your call sign' ), 'login' => 'none' === $login ? '' : $login );
}

/** The /verify comment the site posts for a team member who clicked "Click here to verify". */
function blts_ou_verify_body( $cs, $login ) {
	return "/verify\n\nVerified on BlueprintLiberty.com by " . $cs . ".\nGitHub login: " . ( '' !== $login ? $login : 'none' ) . "\nThey opened the official page and confirmed the photo matches.";
}

/**
 * 0.83.3: tidy pasted Items (James, 2027-01-01). An AI's copy box can wrap one item over several lines; a line that
 * doesn't start with a date is joined to the item above. Label lines pasted by mistake (Office ID, Report date,
 * Items, Summary) and "(none)" are dropped.
 */
function blts_wr_norm_items( $text ) {
	$out = array();
	foreach ( explode( "\n", str_replace( "\r", '', (string) $text ) ) as $l ) {
		$l = trim( $l );
		if ( preg_match( '/^summary\s*:/i', $l ) ) {
			break; // the summary and anything after it belong in the Summary box
		}
		if ( '' === $l || preg_match( '/^(office id|report date|items)\s*:/i', $l ) || preg_match( '/^\(?none\)?\.?$/i', $l ) ) {
			continue;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}\b/', $l ) || ! $out ) {
			$out[] = $l;
		} else {
			$prev = $out[ count( $out ) - 1 ];
			$url  = (bool) preg_match( '#https://\S+$#', $prev ) && '|' !== $l[0] && ! preg_match( '#^[^|]*\s#', $l ); // a link cut in the middle
			$glue = $url ? '' : ' ';
			$out[ count( $out ) - 1 ] = $prev . $glue . $l;
		}
	}
	return implode( "\n", $out );
}

/** 0.83.5: has this member filed a report for this office this week (Monday to Sunday)? $done holds "office|Y-m-d". */
function blts_wr_week_done( $done, $office, $today ) {
	$mon = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( ( (int) gmdate( 'N', strtotime( $today ) ) ) - 1 ) . ' days' ) );
	foreach ( (array) $done as $k ) {
		$p = explode( '|', (string) $k );
		if ( ( $p[0] ?? '' ) === $office && ( $p[1] ?? '' ) >= $mon && ( $p[1] ?? '' ) <= $today ) {
			return true;
		}
	}
	return false;
}

/* ---------- 0.84.0 H.R. 25 board (Congress.gov API daily feed in Team-America data/congress/hr-25.json) ---------- */

/** Cosponsors who signed on in the last $days days and have not withdrawn, newest first. */
function blts_hb_new( $list, $today, $days = 14 ) {
	$from = gmdate( 'Y-m-d', strtotime( $today . ' -' . (int) $days . ' days' ) );
	$out  = array();
	foreach ( is_array( $list ) ? $list : array() as $c ) {
		if ( ! is_array( $c ) || empty( $c['date'] ) || ! empty( $c['withdrawn'] ) ) {
			continue;
		}
		if ( (string) $c['date'] >= $from ) {
			$out[] = $c;
		}
	}
	usort( $out, function ( $a, $b ) { return strcmp( (string) $b['date'], (string) $a['date'] ); } );
	return $out;
}

/** Where one member of Congress stands on H.R. 25: array( 'sponsor'|'cosponsor'|'withdrawn'|'no', date ). */
function blts_hb_stand( $data, $bioguide ) {
	$bioguide = strtoupper( (string) $bioguide );
	if ( '' === $bioguide || ! is_array( $data ) ) {
		return array( '', '' );
	}
	if ( strtoupper( (string) ( $data['sponsor_bioguide'] ?? '' ) ) === $bioguide ) {
		return array( 'sponsor', (string) ( $data['introduced'] ?? '' ) );
	}
	foreach ( (array) ( $data['cosponsor_list'] ?? array() ) as $c ) {
		if ( is_array( $c ) && strtoupper( (string) ( $c['bioguide'] ?? '' ) ) === $bioguide ) {
			return ! empty( $c['withdrawn'] ) ? array( 'withdrawn', (string) $c['withdrawn'] ) : array( 'cosponsor', (string) ( $c['date'] ?? '' ) );
		}
	}
	return array( 'no', '' );
}

/* ---------- 0.85.0 Bill pages (Kansas first; Team-America data/states/ks/bills.json) ---------- */

/** "HB 2001", "hb2001" and "HB-2001" all become "HB2001"; anything else becomes ''. */
function blts_bl_norm_no( $s ) {
	$s = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $s ) );
	return preg_match( '/^(HB|SB|HCR|SCR|HR|SR|HCR|SCR|E?RO)?\d{1,5}$/', $s ) && preg_match( '/^[A-Z]+\d+$/', $s ) ? $s : '';
}

/** Kind of status, for words and shapes (never color alone): law, vetoed, dead, moving. */
function blts_bl_kind( $status ) {
	$s = strtolower( (string) $status );
	if ( false !== strpos( $s, 'approved by governor' ) || false !== strpos( $s, 'overrid' ) || false !== strpos( $s, 'became law' ) ) {
		return 'law';
	}
	if ( false !== strpos( $s, 'veto' ) ) {
		return 'vetoed';
	}
	if ( false !== strpos( $s, 'dead' ) || false !== strpos( $s, 'failed' ) || false !== strpos( $s, 'died' ) ) {
		return 'dead';
	}
	return 'moving';
}

/** Search and filter bills: $q matches the number or title words; $kind is '', law, vetoed, dead or moving. Newest action first. */
function blts_bl_filter( $bills, $q = '', $kind = '' ) {
	$q   = strtolower( trim( (string) $q ) );
	$no  = blts_bl_norm_no( $q );
	$out = array();
	foreach ( is_array( $bills ) ? $bills : array() as $b ) {
		if ( ! is_array( $b ) || empty( $b['bill'] ) ) {
			continue;
		}
		if ( '' !== $kind && blts_bl_kind_now( $b['status'] ?? '', $GLOBALS['blts_bl_biennium'] ?? '', (int) gmdate( 'Y' ) ) !== $kind ) {
			continue;
		}
		if ( '' !== $q ) {
			$hay = strtolower( ( $b['bill'] ?? '' ) . ' ' . ( $b['title'] ?? '' ) . ' ' . ( $b['sponsors'] ?? '' ) );
			if ( ( '' !== $no && $no !== $b['bill'] ) && false === strpos( $hay, $q ) ) {
				continue;
			}
			if ( '' === $no && false === strpos( $hay, $q ) ) {
				continue;
			}
		}
		$out[] = $b;
	}
	usort( $out, function ( $a, $b ) { return strcmp( (string) ( $b['last_action_date'] ?? '' ), (string) ( $a['last_action_date'] ?? '' ) ) ?: strnatcmp( (string) $a['bill'], (string) $b['bill'] ); } );
	return $out;
}

/** A member update: 10 to 1000 characters, and a link (if any) must be https on a .gov site. Returns '' when fine, else the problem. */
function blts_bl_note_problem( $text, $url ) {
	$n = strlen( trim( (string) $text ) );
	if ( $n < 10 || $n > 1000 ) {
		return 'Write 10 to 1000 characters.';
	}
	if ( '' !== trim( (string) $url ) ) {
		$p = parse_url( trim( (string) $url ) );
		$h = strtolower( (string) ( $p['host'] ?? '' ) );
		if ( 'https' !== strtolower( (string) ( $p['scheme'] ?? '' ) ) || ! preg_match( '/(^|\.)[a-z0-9-]+\.gov$/', $h ) ) {
			return 'Links must be official .gov pages (https).';
		}
	}
	return '';
}

/* ---------- 0.85.1 Bill ratings (AGCL, Six Citizen Taxpayer Safety Bars) ---------- */

function blts_bl_bars() {
	return array( 'Property Security', 'Spending Power', 'Safety', 'Simplicity', 'Taxpayer Supremacy', 'Taxpayer Telemetry' );
}

/** The copy-ready /AGCL prompt for one bill. */
function blts_bl_agcl_prompt( $b ) {
	$b = is_array( $b ) ? $b : array();
	$p = '/AGCL Rate Kansas bill ' . ( $b['bill'] ?? '' ) . ' (' . ( $b['title'] ?? '' ) . ') against the AGCL Control Documents.';
	$p .= ' Read the official text: ' . ( ! empty( $b['text_url'] ) ? $b['text_url'] : ( $b['link'] ?? '' ) ) . '.';
	if ( ! empty( $b['fiscal_note_url'] ) ) {
		$p .= ' Fiscal note: ' . $b['fiscal_note_url'] . '.';
	}
	$p .= ' Quote the bill for every point. If you cannot open the text, say so and stop. End with the Six Bars, each as Better, No change or Worse with one reason: ' . implode( ', ', blts_bl_bars() ) . '.';
	return $p;
}

/** A saved rating: six bars, each 1 (better), 0 (no change) or -1 (worse), and a 10 to 200 character summary. '' when fine. */
function blts_bl_rating_problem( $bars, $summary ) {
	if ( ! is_array( $bars ) || 6 !== count( $bars ) ) {
		return 'Pick all six bars.';
	}
	foreach ( $bars as $v ) {
		if ( ! in_array( (int) $v, array( -1, 0, 1 ), true ) || '' === (string) $v ) {
			return 'Pick all six bars.';
		}
	}
	$n = strlen( trim( (string) $summary ) );
	return ( $n < 10 || $n > 200 ) ? 'Write a summary of 10 to 200 characters.' : '';
}

/* ---------- 0.85.2 Dead bills are not rated unless the member overrides (James, 2027-01-01) ---------- */

/** A bill's kind, counting the session: a bill still "in progress" after its biennium ended (b2025_26 ends in 2026) died. */
function blts_bl_kind_now( $status, $biennium, $year ) {
	$k = blts_bl_kind( $status );
	if ( 'moving' === $k && preg_match( '/^b\d{4}_(\d{2})$/', (string) $biennium, $m ) && (int) $year > 2000 + (int) $m[1] ) {
		return 'dead';
	}
	return $k;
}

/** Rate a bill? Not when dead, unless the member chose to rate it anyway. */
function blts_bl_can_rate( $kind, $override ) {
	return 'dead' !== $kind || (bool) $override;
}

/** "A; B; C; D" shown as the first $n names and "and N more". */
function blts_bl_short_list( $list, $n = 6 ) {
	$parts = array_values( array_filter( array_map( 'trim', explode( ';', (string) $list ) ) ) );
	if ( count( $parts ) <= $n ) {
		return implode( '; ', $parts );
	}
	return implode( '; ', array_slice( $parts, 0, $n ) ) . ' and ' . ( count( $parts ) - $n ) . ' more';
}
