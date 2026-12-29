<?php
/**
 * Find a team (0.30.0, claude/Find-a-Team-Brainstorm.md, James 2026-12-27).
 *
 * A "Find a team" tab on the member's own profile: the open teams they can ask to join, national FairTax team
 * pinned first, then national, state and local teams (state and local only for the member's own place, from
 * the private County, State box). Full and paused teams are left out. Each row has the team's Runtime bar
 * (outline = the team supports that stage, fill = its record shows work there), honest signals and Ask to join.
 * Members filter by level and by ticking control documents (AGCL, NBBF, NBEF), or search by name.
 */

defined( 'ABSPATH' ) || exit;

function blts_find_url( $uid ) {
	return blts_user_url( $uid ) . 'find-a-team/';
}

/** The member's county key ("KS|sedgwick") from their private County, State box, or ''. */
function blts_member_place_key( $uid ) {
	$k = blts_county_key( blts_profile_field( BLTS_COUNTY_FIELD, $uid ) );
	return $k ? $k : '';
}

function blts_team_runtime( $slug ) {
	$x = blts_extras_for( $slug );
	return is_array( $x['runtime'] ?? null ) ? $x['runtime'] : blts_runtime_clean( array() );
}

/** The Runtime bar: five stages, each a shape plus a word (never color alone). */
function blts_runtime_bar_html( $rt, $team_name = '' ) {
	$marks = blts_stage_marks( $rt['controls'], $rt['record'] );
	$h     = '<div class="blts-rbar" role="img" aria-label="' . esc_attr( 'Runtime stages for ' . $team_name ) . '">';
	foreach ( blts_runtime_stage_list() as $n => $st ) {
		$m = $marks[ $n ];
		if ( 'filled' === $m ) {
			$shape = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><circle cx="10" cy="10" r="8" fill="#D4A017" stroke="#D4A017" stroke-width="2"/><path d="M6 10.4l2.6 2.6L14 7.6" fill="none" stroke="#1B2A4A" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
			$word  = 'working on it';
		} elseif ( 'outline' === $m ) {
			$shape = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><circle cx="10" cy="10" r="8" fill="none" stroke="#D4A017" stroke-width="2"/></svg>';
			$word  = 'supports';
		} else {
			$shape = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><circle cx="10" cy="10" r="8" fill="none" stroke="#8a97b3" stroke-width="1.5" stroke-dasharray="3 3"/></svg>';
			$word  = 'not this team';
		}
		$h .= '<span class="blts-rstage is-' . esc_attr( $m ) . '" title="' . esc_attr( $n . '. ' . $st[0] . ': ' . $word ) . '">' . $shape . '<b>' . (int) $n . '. ' . esc_html( $st[0] ) . '</b><em>' . esc_html( $word ) . '</em></span>';
	}
	$h .= '</div>';
	foreach ( $rt['bills'] as $b ) {
		$names = array();
		foreach ( $b['stages'] as $n ) {
			$names[] = 'stage ' . $n;
		}
		$h .= '<p class="muted blts-rbill">Backs ' . esc_html( $b['id'] ) . ( $names ? ': ' . esc_html( implode( ', ', $names ) ) : '' ) . '</p>';
	}
	return $h;
}

function blts_find_css() {
	return '<style>'
		// The map's .blts svg rule (full width, dark box) must not reach these small marks.
		. '.blts .blts-rbar svg,.blts .blts-mk{width:20px!important;height:20px!important;max-width:none;background:none!important;border-radius:0;display:block;margin:0 auto 3px}'
		. '.blts .blts-mk{display:inline-block;width:16px!important;height:16px!important;margin:0;vertical-align:-3px}'
		// Five equal boxes in one row, each the same size: icon, step name, what it means for this team.
		. '.blts-rbar{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin:10px 0 4px;max-width:560px}'
		. '.blts-rstage{display:flex;flex-direction:column;align-items:center;text-align:center;padding:6px 4px;border:1px solid rgba(212,160,23,.35);border-radius:8px;min-height:74px}'
		. '.blts-rstage b{font-size:11px;line-height:1.25;font-weight:600}.blts-rstage em{font-style:normal;font-size:10px;opacity:.75;margin-top:2px}'
		. '.blts-rstage.is-filled{border-color:#D4A017;border-width:2px}'
		. '.blts-rbill{margin:2px 0 0;font-size:12px}'
		// Team card head: the team's banner with its picture on top, like its group page.
		. '.blts-ft-head{position:relative;height:84px;border-radius:10px;background:#0f1a33 center/cover no-repeat;margin:0 0 30px}'
		. '.blts-ft-head img{position:absolute;left:12px;bottom:-24px;width:56px!important;height:56px!important;border-radius:10px;border:2px solid #D4A017;background:#1b2a4a;object-fit:cover}'
		. '.blts-ft-head h4{position:absolute;left:80px;bottom:-26px;margin:0}'
		. '.blts-ft-row{border-top:1px solid rgba(255,255,255,.15);padding:12px 0}.blts-ft-row h4{margin:0 0 2px}'
		. '.blts-ft-tags{font-size:11px;opacity:.8}.blts-ft-filter{border:1px dashed rgba(212,160,23,.6);border-radius:8px;padding:10px;margin:10px 0}'
		. '.blts-ft-filter label{display:inline-block;margin:2px 10px 2px 0;font-size:13px}.blts-ft-filter details{margin:6px 0}'
		. '.blts-ft-filter input[type=search]{width:100%;max-width:420px;padding:6px 8px;border-radius:6px;border:1px solid #8a97b3;background:#0f1a33;color:#fff}'
		. '.blts-ft-level{margin:18px 0 0;color:#D4A017;font-size:16px}'
		. '</style>';
}

/** Open teams for this member, sorted: pinned FairTax team, then national, state, county, city, school. */
function blts_find_teams( $uid ) {
	$key  = blts_member_place_key( $uid );
	$rows = array();
	foreach ( blts_teams() as $slug => $t ) {
		if ( 'paused' === ( $t['status'] ?? '' ) || ! blts_team_fits( $t['level'], (string) ( $t['place'] ?? '' ), $key ) ) {
			continue;
		}
		$rt    = blts_team_runtime( $slug );
		$cap   = $rt['seats'] ? $rt['seats'] : BLTS_SEAT_CAP;
		$a     = blts_activity( $slug );
		$seats = blts_team_seats( $slug, $a );
		$gid   = (int) groups_get_id( $slug );
		$mine  = $gid && groups_is_user_member( $uid, $gid );
		if ( $seats >= $cap && ! $mine ) {
			continue; // Full teams are not shown (James, 2026-12-27).
		}
		$last = '';
		foreach ( (array) ( $a['events'] ?? array() ) as $ev ) {
			$d = (string) ( $ev['date'] ?? '' );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', $d ) && $d > $last ) {
				$last = substr( $d, 0, 10 );
			}
		}
		$rows[ blts_find_sort_key( $slug, $t['level'], $t['name'] ) . '|' . $slug ] = array( 'slug' => $slug, 'team' => $t, 'rt' => $rt, 'cap' => $cap, 'seats' => $seats, 'gid' => $gid, 'mine' => $mine, 'last' => $last );
	}
	ksort( $rows );
	return array_values( $rows );
}

/** The team's banner (group cover image) with its picture (group avatar) and name, as on its group page. */
function blts_team_card_head( $gid, $slug, $name ) {
	$cover  = ( $gid && function_exists( 'bp_attachments_get_attachment' ) ) ? (string) bp_attachments_get_attachment( 'url', array( 'object_dir' => 'groups', 'item_id' => $gid ) ) : '';
	$avatar = ( $gid && function_exists( 'bp_core_fetch_avatar' ) ) ? (string) bp_core_fetch_avatar( array( 'item_id' => $gid, 'object' => 'group', 'type' => 'full', 'html' => false ) ) : '';
	$link   = home_url( '/groups/' . $slug . '/' );
	return '<div class="blts-ft-head"' . ( $cover ? ' style="background-image:url(' . esc_url( $cover ) . ')"' : '' ) . '>'
		. ( $avatar ? '<a href="' . esc_url( $link ) . '"><img src="' . esc_url( $avatar ) . '" alt="" loading="lazy"></a>' : '' )
		. '<h4><a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a></h4></div>';
}

/** One row: banner and picture, name, place, goal, Runtime bar, honest signals, join button. */
function blts_find_row_html( $r, $uid ) {
	$t    = $r['team'];
	$x    = blts_extras_for( $r['slug'] );
	$days = null !== ( $x['days_left'] ?? null ) ? ( $x['days_left'] >= 0 ? $x['days_left'] . ' days left' : 'deadline passed' ) : '';
	$lvl  = array( 'federal' => 'National', 'state' => 'State', 'county' => 'County', 'city' => 'City', 'school' => 'School' );
	$ctrl = in_array( 'all', $r['rt']['controls'], true ) ? array_keys( blts_controls_catalog() ) : $r['rt']['controls'];
	$h    = '<div class="blts-ft-row" data-name="' . esc_attr( strtolower( $t['name'] . ' ' . implode( ' ', (array) ( $t['topics'] ?? array() ) ) . ' ' . ( $t['goal'] ?? '' ) ) ) . '" data-level="' . esc_attr( $t['level'] ) . '" data-controls="' . esc_attr( implode( ' ', $ctrl ) ) . '">'
		. blts_team_card_head( $r['gid'], $r['slug'], $t['name'] )
		. '<p class="muted">' . esc_html( ( $lvl[ $t['level'] ] ?? ucfirst( $t['level'] ) ) . ( ! empty( $t['place'] ) ? ' · ' . $t['place'] : '' ) . ' · ' . $r['seats'] . ' of ' . $r['cap'] . ' seats' . ( $days ? ' · ' . $days : '' ) . ( $r['last'] ? ' · last team action ' . $r['last'] : ' · no team actions logged yet' ) ) . '</p>';
	if ( ! empty( $t['goal'] ) ) {
		$h .= '<p><b>Goal:</b> ' . esc_html( $t['goal'] ) . '</p>';
	}
	$h .= blts_runtime_bar_html( $r['rt'], $t['name'] );
	if ( '' !== $r['rt']['not_covered'] ) {
		$h .= '<p class="muted"><b>What this doesn\'t fix:</b> ' . esc_html( $r['rt']['not_covered'] ) . '</p>';
	}
	$h .= '<p class="blts-ft-tags">Works toward: ' . esc_html( in_array( 'all', $r['rt']['controls'], true ) ? 'all AGCL, NBBF and NBEF control documents (for now)' : implode( ', ', $r['rt']['controls'] ) ) . '</p>';
	if ( $r['mine'] ) {
		$h .= '<p>' . blts_mark( true ) . ' You\'re on this team.</p>';
	} else {
		$req  = blts_join_get( $r['slug'], $uid );
		$view = blts_join_view( false, blts_gh_ok( $uid ), $req, time() );
		if ( 'locked' === $view ) {
			$h .= blts_needs_github( $uid )
				? '<p><a href="' . esc_url( blts_github_edit_url( $uid ) ) . '">Add your GitHub username first</a></p>'
				: '<p><a href="' . esc_url( blts_verify_url( $uid ) ) . '">Verify your GitHub name first</a></p>';
		} elseif ( 'ask' === $view ) {
			$h .= blts_join_open_for( $uid ) ? '<p class="muted">You have a request waiting with another team (one at a time).</p>' : blts_join_form( $r['slug'], 'blts_join', array( 'do' => 'ask' ), 'Ask to join' );
		} elseif ( 'waiting' === $view || 'late' === $view ) {
			$h .= '<p>' . blts_mark( false ) . ' Request sent ' . esc_html( blts_join_date( $req['t'] ) ) . '. <a href="' . esc_url( home_url( '/groups/' . $r['slug'] . '/#blts-join' ) ) . '">See it</a></p>';
		} elseif ( 'approved' === $view ) {
			$h .= '<p>' . blts_mark( true ) . ' Approved. <a href="' . esc_url( BLTS_ORG_INVITE ) . '" target="_blank" rel="noopener">Accept your GitHub invitation</a> (check spam if the email didn\'t come).</p>';
		} else {
			$h .= '<p class="muted">Not this time. Try another team.</p>';
		}
	}
	return $h . '</div>';
}

/** How many controls have a national team, per framework, with the empty ones listed. */
function blts_find_coverage_html( $rows ) {
	$cat = blts_controls_catalog();
	$by  = array();
	foreach ( $cat as $code => $c ) {
		$by[ $c[0] ][ $code ] = array();
	}
	foreach ( $rows as $r ) {
		if ( 'federal' !== $r['team']['level'] ) {
			continue;
		}
		foreach ( $cat as $code => $c ) {
			if ( blts_team_has_control( $r['rt']['controls'], $code ) ) {
				$by[ $c[0] ][ $code ][] = $r['team']['name'];
			}
		}
	}
	$h = '<h4>Which controls have a national team</h4>';
	foreach ( $by as $fw => $list ) {
		$have = count( array_filter( $list ) );
		$h   .= '<details><summary>' . esc_html( $fw . ': ' . $have . ' of ' . count( $list ) . ' controls have a team' ) . '</summary><ul>';
		foreach ( $list as $code => $teams ) {
			$h .= '<li>' . ( $teams ? blts_mark( true ) : blts_mark( false ) ) . ' ' . esc_html( $cat[ $code ][1] ) . ': '
				. ( $teams ? esc_html( implode( ', ', $teams ) ) : 'No team yet: <a href="' . esc_url( home_url( '/groups/' . BLTS_MAL_SLUG . '/#blts-howjoin' ) ) . '">start one</a>' ) . '</li>';
		}
		$h .= '</ul></details>';
	}
	return $h;
}

function blts_find_content() {
	$uid  = get_current_user_id();
	$rows = blts_find_teams( $uid );
	$cat  = blts_controls_catalog();
	$h    = blts_css() . blts_page_css() . blts_find_css() . '<div class="blts"><div class="card" id="blts-find"><h3>Find a team</h3>'
		. '<p><b>How joining works:</b> pick a team, click <b>Ask to join</b>, and a team admin answers within 7 days. GitHub then emails you an invitation to the RuntimeRepublic organization. One request at a time.</p>';
	if ( '' === blts_member_place_key( $uid ) ) {
		$h .= '<p>' . blts_mark( false ) . ' Add your <b>County, State</b> in <a href="' . esc_url( blts_user_url( $uid ) . 'profile/edit/group/2/' ) . '">My Districts</a> to see state and county teams for your area. Until then you see national teams only.</p>';
	}
	$h .= '<p class="muted">The bar on each team shows the five Runtime stages: an outline means the team supports that stage; a filled check means its record shows work there.</p>';
	// Filters: level, control check boxes by framework, and a name search. Browser only; nothing is sent.
	$h .= '<div class="blts-ft-filter"><input type="search" id="blts-ft-q" placeholder="Search teams by name or topic (FairTax, budget, jury)" aria-label="Search teams"><div>'
		. '<label><input type="radio" name="blts-ft-lvl" value="" checked> All levels</label><label><input type="radio" name="blts-ft-lvl" value="federal"> National</label><label><input type="radio" name="blts-ft-lvl" value="state"> My state</label><label><input type="radio" name="blts-ft-lvl" value="local"> My county and city</label></div>';
	$fw = '';
	foreach ( $cat as $code => $c ) {
		if ( $c[0] !== $fw ) {
			$h .= ( '' !== $fw ? '</details>' : '' ) . '<details><summary>' . esc_html( $c[0] ) . ' controls</summary>';
			$fw = $c[0];
		}
		$h .= '<label><input type="checkbox" class="blts-ft-c" value="' . esc_attr( $code ) . '"> ' . esc_html( $c[1] ) . '</label>';
	}
	$h .= '</details><p class="muted" id="blts-ft-n"></p></div>';
	$level = '';
	$names = array( 'federal' => 'National teams', 'state' => 'State teams', 'county' => 'County teams', 'city' => 'City teams', 'school' => 'School district teams' );
	foreach ( $rows as $r ) {
		if ( $r['team']['level'] !== $level ) {
			$level = $r['team']['level'];
			$h    .= '<h4 class="blts-ft-level" data-level="' . esc_attr( $level ) . '">' . esc_html( $names[ $level ] ?? ucfirst( $level ) ) . '</h4>';
		}
		$h .= blts_find_row_html( $r, $uid );
	}
	if ( ! $rows ) {
		$h .= '<p>No open teams right now.</p>';
	}
	$h .= blts_find_coverage_html( $rows ) . '</div></div>';
	echo $h; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	?>
	<script>
	(function () {
		var q = document.getElementById('blts-ft-q'), n = document.getElementById('blts-ft-n');
		if (!q) { return; }
		function run() {
			var term = q.value.trim().toLowerCase(), lvl = (document.querySelector('input[name="blts-ft-lvl"]:checked') || {}).value || '';
			var want = [].map.call(document.querySelectorAll('.blts-ft-c:checked'), function (c) { return c.value; });
			var shown = 0;
			document.querySelectorAll('.blts-ft-row').forEach(function (row) {
				var l = row.dataset.level, ok = true;
				if (lvl === 'local') { ok = l === 'county' || l === 'city' || l === 'school'; } else if (lvl) { ok = l === lvl; }
				if (ok && term) { ok = row.dataset.name.indexOf(term) >= 0; }
				if (ok && want.length) { var have = row.dataset.controls.split(' '); ok = want.some(function (w) { return have.indexOf(w) >= 0; }); }
				row.style.display = ok ? '' : 'none';
				if (ok) { shown++; }
			});
			document.querySelectorAll('.blts-ft-level').forEach(function (hd) {
				var any = false, el = hd.nextElementSibling;
				while (el && el.classList.contains('blts-ft-row')) { if (el.style.display !== 'none') { any = true; } el = el.nextElementSibling; }
				hd.style.display = any ? '' : 'none';
			});
			n.textContent = shown + (shown === 1 ? ' team shown' : ' teams shown') + (want.length ? ' for ' + want.length + ' ticked control' + (want.length === 1 ? '' : 's') : '');
		}
		q.addEventListener('input', run);
		document.querySelectorAll('input[name="blts-ft-lvl"], .blts-ft-c').forEach(function (i) { i.addEventListener('change', run); });
		run();
	})();
	</script>
	<?php
}

add_action( 'bp_setup_nav', function () {
	if ( ! function_exists( 'bp_core_new_nav_item' ) || ! is_user_logged_in() ) {
		return;
	}
	bp_core_new_nav_item( array(
		'name'                    => 'Find a team',
		'slug'                    => 'find-a-team',
		'position'                => 26,
		'show_for_displayed_user' => false,
		'screen_function'         => function () {
			if ( ! bp_is_my_profile() ) {
				bp_core_redirect( bp_displayed_user_domain() );
				return;
			}
			add_action( 'bp_template_content', 'blts_find_content' );
			bp_core_load_template( 'members/single/plugins' );
		},
	) );
}, 21 );

// The Runtime bar at the top of each team's own page.
add_action( 'bp_before_group_home_content', function () {
	if ( ! function_exists( 'bp_get_current_group_slug' ) ) {
		return;
	}
	$slug  = bp_get_current_group_slug();
	$teams = blts_teams();
	if ( ! isset( $teams[ $slug ] ) ) {
		return;
	}
	$rt = blts_team_runtime( $slug );
	echo blts_css() . blts_page_css() . blts_find_css() . '<div class="blts"><div class="card"><h4 style="margin-top:0">Where ' . esc_html( $teams[ $slug ]['name'] ) . ' fits the Runtime Republic</h4>' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		. '<p class="muted">Government that runs like a well-tested program: tax once, spend once, answer every 4 months, claw back what fails, and show it all. Outline = this team supports the stage; filled check = its record shows work there.</p>'
		. blts_runtime_bar_html( $rt, $teams[ $slug ]['name'] )
		. ( '' !== $rt['not_covered'] ? '<p class="muted"><b>What this doesn\'t fix:</b> ' . esc_html( $rt['not_covered'] ) . '</p>' : '' )
		. '</div></div>';
}, 4 );
