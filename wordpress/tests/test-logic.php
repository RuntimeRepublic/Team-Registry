<?php
require __DIR__ . '/../blueprint-liberty-team-sync/includes/logic.php';
$fail = 0;
function check( $name, $ok ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { $fail++; } }

$listing = array(
	array( 'type' => 'file', 'name' => 'FAIRTaxFrank.md' ),
	array( 'type' => 'file', 'name' => 'jhodges07.md' ),
	array( 'type' => 'dir',  'name' => 'test' ),
	array( 'type' => 'file', 'name' => 'README.md' ),
	array( 'type' => 'file', 'name' => '../evil.md' ),
	array( 'type' => 'file', 'name' => 'notes.txt' ),
);
check( 'logins: files only, lower case, no README, no dirs, no odd names', blts_logins_from_listing( $listing ) === array( 'fairtaxfrank', 'jhodges07' ) );
check( 'logins: bad input gives empty list', blts_logins_from_listing( 'nope' ) === array() );

// user 1 = James (admin), 2 = Frank (linked, not yet in group), 3 = in group but left GitHub, 4 = in group, no GitHub username set.
$plan = blts_plan( array( 'fairtaxfrank', 'jhodges07' ), array( 1 => 'jhodges07', 2 => 'FAIRTaxFrank', 3 => 'oldmember' ), array( 1, 3, 4 ), array( 1 ) );
check( 'plan: adds the linked GitHub member', $plan['add'] === array( 2 ) );
check( 'plan: removes members not on GitHub, keeps admins', $plan['remove'] === array( 3, 4 ) );
check( 'plan: count after sync', $plan['after'] === 2 );
check( 'plan: no one unmatched', $plan['unmatched'] === 0 );

$roster = array();
$linked = array();
for ( $i = 1; $i <= 14; $i++ ) { $roster[] = 'm' . $i; $linked[ $i ] = 'm' . $i; }
$big = blts_plan( $roster, $linked, array(), array() );
check( 'plan: flags over the 13-seat cap', $big['over_cap'] === true );

// 0.2: team files, similar teams, county keys, map pins, safe links.
$ta = blts_valid_team( json_decode( file_get_contents( __DIR__ . '/../../teams/team-america/team.json' ), true ) );
check( 'team: Team America file is valid', $ta && $ta['slug'] === 'team-america' && $ta['members_path'] === 'members' );
check( 'team: bad slug rejected', blts_valid_team( array( 'slug' => 'Bad Slug', 'name' => 'x', 'repo' => 'a/b', 'level' => 'state' ) ) === null );
check( 'team: path escape rejected', blts_valid_team( array( 'slug' => 'ok', 'name' => 'x', 'repo' => 'a/b', 'level' => 'state', 'members_path' => '../secrets' ) ) === null );
check( 'team: unknown level rejected', blts_valid_team( array( 'slug' => 'ok', 'name' => 'x', 'repo' => 'a/b', 'level' => 'galaxy' ) ) === null );
$ks  = blts_valid_team( array( 'slug' => 'kansas-property-tax', 'name' => 'KS', 'repo' => 'a/b', 'level' => 'state', 'place' => 'Kansas', 'topics' => array( 'property-tax' ) ) );
$ks2 = blts_valid_team( array( 'slug' => 'kansas-schools', 'name' => 'KS2', 'repo' => 'a/c', 'level' => 'state', 'place' => 'kansas', 'topics' => array( 'schools' ) ) );
$ft  = blts_valid_team( array( 'slug' => 'fairtax-texas', 'name' => 'TX', 'repo' => 'a/d', 'level' => 'state', 'place' => 'Texas', 'topics' => array( 'FairTax' ) ) );
check( 'similar: shared topic', blts_similar_slugs( $ta, array( $ta, $ks, $ks2, $ft ) ) === array( 'fairtax-texas' ) );
check( 'similar: same level and place', blts_similar_slugs( $ks, array( $ta, $ks, $ks2, $ft ) ) === array( 'kansas-schools' ) );
check( 'county: "Sedgwick County, KS"', blts_county_key( 'Sedgwick County, KS' ) === 'KS|sedgwick' );
check( 'county: "Honolulu, Hawaii"', blts_county_key( 'Honolulu, Hawaii' ) === 'HI|honolulu' );
check( 'county: "St Louis County, mo"', blts_county_key( 'St Louis County, mo' ) === 'MO|st. louis' );
check( 'county: no state gives null', blts_county_key( 'Sedgwick' ) === null );
$map = json_decode( file_get_contents( __DIR__ . '/../blueprint-liberty-team-sync/assets/us-map.json' ), true );
check( 'map: Sedgwick, Honolulu and St. Louis are on the map', isset( $map['counties']['KS|sedgwick'], $map['counties']['HI|honolulu'], $map['counties']['MO|st. louis'] ) );
$pins = blts_pins( array( array( 'Eagle', 'KS|sedgwick' ), array( 'Alpha', 'KS|sedgwick' ), array( 'Surf', 'HI|honolulu' ), array( 'Lost', null ) ), $map['counties'] );
check( 'pins: grouped by county, names sorted, unplaced counted', count( $pins['pins'] ) === 2 && $pins['pins'][1]['names'] === array( 'Alpha', 'Eagle' ) && $pins['unplaced'] === 1 );
check( 'link: GitHub kept', blts_safe_link( 'https://github.com/RuntimeRepublic/Team-America/issues/42' ) !== '' );
check( 'link: other sites dropped', blts_safe_link( 'javascript:alert(1)' ) === '' && blts_safe_link( 'https://evil.example/x' ) === '' );

// 0.3: registry extras and chart.
$reg = null;
$x   = blts_extras( $reg ? $reg['teams'][0] : array( 'story' => array( 'a', 'b', 'c', 'd' ), 'calendar' => array( array( 'date' => '2027-01-03', 'title' => 'x', 'link' => 'javascript:1' ) ), 'state' => array( 'measures' => array( array( 'name' => 'Seats', 'now' => 2, 'target' => 13 ) ) ) ) );
check( 'extras: story at most 3 paragraphs', count( $x['story'] ) >= 1 && count( $x['story'] ) <= 3 );
$bad = blts_extras( array( 'story' => array( '<b>a</b>', 'b', 'c', 'd' ), 'calendar' => array( array( 'date' => '2027-01-03', 'title' => 'x', 'link' => 'javascript:1' ), array( 'date' => 'soon', 'title' => 'y' ) ), 'ideas' => array( array( 'title' => 'i', 'url' => 'https://evil.example/', 'login' => 'bad login!' ) ) ) );
check( 'extras: tags stripped, 4th paragraph dropped', $bad['story'] === array( 'a', 'b', 'c' ) );
check( 'extras: bad calendar date dropped, unsafe link blanked', count( $bad['calendar'] ) === 1 && $bad['calendar'][0]['link'] === '' );
check( 'extras: idea with outside link and bad login cleaned', $bad['ideas'][0]['url'] === '' && $bad['ideas'][0]['login'] === null );
check( 'pct: 2 of 13 is 15, null is 0, over 100 capped', blts_pct( 2, 13 ) === 15 && blts_pct( null, 13 ) === 0 && blts_pct( 20, 13 ) === 100 );

// 0.4: district codes from My Districts boxes.
check( 'district: "KS-4" is U.S. House 04', blts_district_code( 'cd', 'KS-4' ) === '04' );
check( 'district: "27" is state senate 027', blts_district_code( 'sldu', '27' ) === '027' );
check( 'district: "94" is state house 094', blts_district_code( 'sldl', '94' ) === '094' );
check( 'district: "USD 266 Maize" is school district 266', blts_district_code( 'unsd', 'USD 266 Maize' ) === '266' );
check( 'district: blank gives null', blts_district_code( 'sldl', '' ) === null );

// 0.12: projection matches d3.geoAlbersUsa (checked against d3 for these points).
$w = blts_albers_usa( -97.33, 37.69 ); $h = blts_albers_usa( -157.86, 21.31 ); $a = blts_albers_usa( -149.9, 61.22 );
check( 'albers: Wichita 474.375,328.009', abs( $w[0] - 474.375 ) < 0.002 && abs( $w[1] - 328.009 ) < 0.002 );
check( 'albers: Honolulu 266.924,549.120', abs( $h[0] - 266.924 ) < 0.002 && abs( $h[1] - 549.120 ) < 0.002 );
check( 'albers: Anchorage 112.278,544.263', abs( $a[0] - 112.278 ) < 0.002 && abs( $a[1] - 544.263 ) < 0.002 );
check( 'albers: London is off the map', blts_albers_usa( -0.12, 51.5 ) === null );

// 0.14.0: ZIP
check( 'zip5: 67205', blts_zip5( '67205' ) === '67205' );
check( 'zip5: ZIP+4 cut to 5', blts_zip5( '67205-1234' ) === '67205' );
check( 'zip5: spaces ok', blts_zip5( ' 67205 ' ) === '67205' );
check( 'zip5: 4 digits rejected', blts_zip5( '6720' ) === '' );
check( 'zip5: letters rejected', blts_zip5( 'KS 67205' ) === '' );
// 0.16.0: call signs and member levels
$cs = blts_clean_callsigns( array( 'JHodges07' => 'Longbow', 'bad login!' => 'X', 'frank' => 'two words' ) );
check( 'callsigns: login lower-cased, bad pairs dropped', $cs === array( 'jhodges07' => 'Longbow' ) );
check( 'level: call sign + roster = team member', blts_member_level( 'jhodges07', $cs, array( 'JHODGES07' ) ) === 'team-member' );
check( 'level: call sign only = member at large', blts_member_level( 'jhodges07', $cs, array() ) === 'member-at-large' );
check( 'level: roster only = member at large', blts_member_level( 'fairtaxfrank', $cs, array( 'fairtaxfrank' ) ) === 'member-at-large' );
check( 'level: no login = member at large', blts_member_level( '', $cs, array( '' ) ) === 'member-at-large' );
// 0.20.0: call-sign rosters
$cs2 = array( 'jhodges07' => 'Longbow', 'fairtaxfrank' => 'Surfrider' );
check( 'roster: login mode lower-cases', blts_roster_logins( array( 'JHodges07' ), 'login', $cs2 ) === array( 'jhodges07' ) );
check( 'roster: callsign mode maps to logins', blts_roster_logins( array( 'longbow', 'surfrider', 'unknown' ), 'callsign', $cs2 ) === array( 'jhodges07', 'fairtaxfrank' ) );
check( 'team: roster field kept', blts_valid_team( array( 'slug' => 'team-kansas', 'name' => 'Team Kansas', 'repo' => 'RuntimeRepublic/Kansas-Property-Tax', 'level' => 'state', 'roster' => 'callsign' ) )['roster'] === 'callsign' );
// 0.22.0: Teams menu tree and status
$tt = array(
	array( 'slug' => 'team-sedgwick-county', 'name' => 'Team Sedgwick County', 'level' => 'county', 'place' => 'Sedgwick County, Kansas' ),
	array( 'slug' => 'team-america', 'name' => 'Team America', 'level' => 'federal', 'place' => 'United States' ),
	array( 'slug' => 'team-kansas', 'name' => 'Team Kansas', 'level' => 'state', 'place' => 'Kansas' ),
	array( 'slug' => 'debt-team', 'name' => 'Debt Team', 'level' => 'federal', 'place' => 'United States' ),
	array( 'slug' => 'team-dallas', 'name' => 'Team Dallas County', 'level' => 'county', 'place' => 'Dallas County, Texas' ),
);
$tree = blts_teams_tree( $tt );
check( 'tree: places in order', array_column( $tree, 'place' ) === array( 'United States', 'Kansas', 'Sedgwick County, Kansas', 'Texas', 'Dallas County, Texas' ) );
check( 'tree: depths', array_column( $tree, 'depth' ) === array( 0, 1, 2, 1, 2 ) );
check( 'tree: national teams A to Z', array_column( $tree[0]['teams'], 'name' ) === array( 'Debt Team', 'Team America' ) );
check( 'tree: a state with only a county team still shows', array() === $tree[3]['teams'] );
check( 'status: shape plus word', blts_status_label( 'needs-help' ) === '▲ needs help' && blts_status_label( 'nope' ) === '' );
check( 'team: bad status dropped', blts_valid_team( array( 'slug' => 'team-kansas', 'name' => 'Team Kansas', 'repo' => 'RuntimeRepublic/Kansas-Property-Tax', 'level' => 'state', 'status' => 'great' ) )['status'] === '' );
// 0.23.0: a team's map opens on the team's own place
$pp = function ( $level, $place ) {
	return blts_place_parts( array( 'level' => $level, 'place' => $place ) );
};
check( 'place: state', $pp( 'state', 'Kansas' ) === array( 'st' => 'KS', 'county' => '', 'name' => '' ) );
check( 'place: county', $pp( 'county', 'Sedgwick County, Kansas' ) === array( 'st' => 'KS', 'county' => 'sedgwick', 'name' => '' ) );
check( 'place: city with county', $pp( 'city', 'Wichita, Sedgwick County, KS' ) === array( 'st' => 'KS', 'county' => 'sedgwick', 'name' => 'Wichita' ) );
check( 'place: school without county', $pp( 'school', 'Maize USD 266, Kansas' ) === array( 'st' => 'KS', 'county' => '', 'name' => 'Maize USD 266' ) );
check( 'place: national and unreadable open on the nation', null === $pp( 'federal', 'United States' ) && null === $pp( 'state', 'Narnia' ) && null === $pp( 'county', '' ) );
check( 'bbox: from path', blts_path_bbox( 'M1.5,2L4,-3.5L2,9Z' ) === array( 1.5, -3.5, 4.0, 9.0 ) && null === blts_path_bbox( '' ) );
$sd = array( array( 'name' => 'Maize Unified School District 266' ), array( 'name' => 'Wichita Unified School District 259' ), array( 'name' => 'Wichita West' ) );
check( 'match: by district number', 'Maize Unified School District 266' === blts_match_place( 'USD 266', $sd )['name'] );
check( 'match: no number, plain name only', null === blts_match_place( 'Mai', $sd ) && 'Wichita West' === blts_match_place( 'wichita west', $sd )['name'] );
// 0.24.0: call signs typed on the website
check( 'call sign: good ones', '' === blts_callsign_problem( 'Falcon' ) && '' === blts_callsign_problem( 'Eagle27' ) );
check( 'call sign: bad shape', '' !== blts_callsign_problem( '' ) && '' !== blts_callsign_problem( 'ab' ) && '' !== blts_callsign_problem( 'Jim Hodges' ) && '' !== blts_callsign_problem( 'a@b.com' ) && '' !== blts_callsign_problem( str_repeat( 'a', 21 ) ) );
check( 'call sign: needs a letter', '' !== blts_callsign_problem( '12345' ) );
check( 'call sign: reserved', '' !== blts_callsign_problem( 'WPadmin' ) && '' !== blts_callsign_problem( 'member1042' ) && '' === blts_callsign_problem( 'Admiral' ) );
// 0.25.0: member dots, James's rules of 2026-12-26
$run = function ( $pattern, $extra = 0 ) { // 'A' = active week, '.' = missed; returns kind+level after each finished week
	$s   = blts_dot_start( '2027-01-04' ); // a Monday
	$wk  = array();
	$out = array();
	foreach ( str_split( $pattern ) as $i => $c ) {
		$m = blts_add_days( '2027-01-04', 7 * $i );
		if ( 'A' === $c ) {
			$wk[] = $m;
		}
		$d     = blts_dot_now( $s, $wk, blts_add_days( $m, 7 ) )['dot']; // looked at the Monday after
		$out[] = $d['kind'] . $d['level'];
	}
	return implode( ' ', $out );
};
check( 'monday', '2026-12-21' === blts_monday( '2026-12-27' ) && '2026-12-28' === blts_monday( '2027-01-01' ) );
check( 'dots: up one level a week, number keeps counting', 'gold1 gold2 gold3 gold4 gold5' === $run( 'AAAAA' ) );
check( 'dots: ring, drop, ring, then gray at 4', 'gold1 gold2 gold3 ring3 gold2 ring2 gray1' === $run( 'AAA....' ) );
check( 'dots: one miss, then back: ring fills in, next week goes up', 'gold1 gold2 ring2 gold2 gold3' === $run( 'AA.AA' ) );
check( 'dots: two misses, then back at the lower level', 'gold1 gold2 gold3 ring3 gold2 gold2 gold3' === $run( 'AAA..AA' ) );
check( 'dots: new member with no work stays blue, then gray', 'blue0 blue0 blue0 gray0' === $run( '....' ) );
$long = explode( ' ', $run( 'AAAAAAAAAAAA' . str_repeat( '.', 15 ) . 'AA' ) );
check( 'dots: gone after 90 days, back at gold 1', 'gold12' === $long[11] && 'gray' === substr( $long[23], 0, 4 ) && 'hidden0' === $long[25] && 'gold1' === $long[27] && 'gold2' === $long[28] );
$s0 = blts_dot_start( '2027-01-04' );
check( 'dots: this week counts as soon as there is work in it', 'gold1' === ( function ( $d ) { return $d['kind'] . $d['level']; } )( blts_dot_now( $s0, array( '2027-01-04' ), '2027-01-05' )['dot'] ) );
check( 'dots: the week in progress is never a miss', 'gold' === blts_dot_now( $s0, array( '2027-01-04' ), '2027-01-17' )['dot']['kind'] );
check( 'dots: no data from GitHub moves nothing', 'blue' === blts_dot_now( $s0, null, '2027-06-01' )['settled']['w'] || $s0 === blts_dot_now( $s0, null, '2027-02-01' )['settled'] );
// Saving along the way gives the same answer as counting from the start, and late data for last week still counts.
$sv = $s0;
$wk = array( '2027-01-04', '2027-01-11', '2027-02-01' );
for ( $d = '2027-01-04'; $d <= '2027-02-20'; $d = blts_add_days( $d, 1 ) ) {
	$sv = blts_dot_now( $sv, $wk, $d )['settled'];
}
check( 'dots: saved state matches a full count', blts_dot_now( $sv, $wk, '2027-02-20' )['dot'] === blts_dot_now( $s0, $wk, '2027-02-20' )['dot'] );
$a = blts_dot_now( $s0, array( '2027-01-04' ), '2027-01-18' );
check( 'dots: late data for last week still counts', 'gold2' === ( function ( $d ) { return $d['kind'] . $d['level']; } )( blts_dot_now( $a['settled'], array( '2027-01-04', '2027-01-11' ), '2027-01-19' )['dot'] ) );
check( 'weeks feed: bad entries dropped, missing feed is null', array( 'jhodges07' => array( '2026-12-21' ) ) === blts_clean_weeks( array( 'JHodges07' => array( '2026-12-21', '2026-12-22', '<x>', 5 ), 'bad login' => array() ) ) && null === blts_clean_weeks( null ) );
// 0.25.1: sign-up spam guard
check( 'hp: person after 10 s passes', blts_hp_ok( '', '1000', true, 1010 ) );
check( 'hp: filled hidden box fails', ! blts_hp_ok( 'http://spam', '1000', true, 1010 ) );
check( 'hp: too fast fails', ! blts_hp_ok( '', '1000', true, 1001 ) );
check( 'hp: forged timestamp fails', ! blts_hp_ok( '', '1000', false, 1010 ) );
check( 'hp: missing timestamp fails', ! blts_hp_ok( '', '', true, 1010 ) );
// 0.26.0: debt clock and finish line
$rows = array(
	array( 'record_date' => '2026-12-23', 'tot_pub_debt_out_amt' => '40100000000000.00' ),
	array( 'record_date' => '2026-12-22', 'tot_pub_debt_out_amt' => '<b>' ),
	array( 'record_date' => '2026-12-13', 'tot_pub_debt_out_amt' => '40013600000000.00' ),
);
$est = blts_debt_estimate( $rows );
check( 'debt: latest figure and date', $est && 40100000000000.0 === $est['amount'] && '2026-12-23' === $est['date'] );
check( 'debt: rate per second across the records (86.4 billion over 10 days = 100,000 a second)', abs( $est['rate'] - 100000 ) < 0.01 );
check( 'debt: estimate one hour after the end of the record day', abs( blts_debt_at( $est, $est['anchor'] + 3600 ) - 40100360000000.0 ) < 1 );
check( 'debt: too little data gives nothing', null === blts_debt_estimate( array( $rows[0] ) ) && null === blts_debt_estimate( null ) );
$f = blts_finish_steps( true, true, false, 0, false );
check( 'finish: 3 of 5, next is GitHub, not finished', 3 === $f['done'] && 5 === $f['total'] && 'github' === $f['next'] && ! $f['finished'] );
$f = blts_finish_steps( true, true, true, 3, true );
check( 'finish: on a roster with 3 teams = finished and both stretch goals', $f['finished'] && 5 === $f['done'] && '' === $f['next'] && array( true, true ) === $f['stretch'] );
check( 'finish: teams without a roster place are not stretch goals', array( false, false ) === blts_finish_steps( true, true, true, 2, false )['stretch'] );
check( 'toc: 800 words and 4 headings', blts_toc_rule( 800, 4 ) && ! blts_toc_rule( 799, 10 ) && ! blts_toc_rule( 2400, 3 ) );
$ad = 'https://example.com/wp-admin/'; $pr = 'https://example.com/members/newguy/';
check( 'login: no target or the dashboard goes to the profile', $pr === blts_login_target( '', $ad, $pr ) && $pr === blts_login_target( $ad, $ad, $pr ) && $pr === blts_login_target( 'https://example.com/wp-admin', $ad, $pr ) );
check( 'login: a page they were on the way to is kept', 'https://example.com/groups/team-kansas/' === blts_login_target( 'https://example.com/groups/team-kansas/', $ad, $pr ) );
check( 'github login: plain, @ and profile link are tidied', 'NewGuy-RR' === blts_github_login( ' NewGuy-RR ' ) && 'NewGuy-RR' === blts_github_login( '@NewGuy-RR' ) && 'NewGuy-RR' === blts_github_login( 'https://github.com/NewGuy-RR/' ) );
check( 'github login: emails, spaces, double hyphens and too long are refused', '' === blts_github_login( 'rr_tester@blueprintliberty.com' ) && '' === blts_github_login( 'New Guy' ) && '' === blts_github_login( 'new--guy' ) && '' === blts_github_login( '-newguy' ) && '' === blts_github_login( str_repeat( 'a', 40 ) ) );
$now = 1800000000;
check( 'join: member, locked and ask', 'member' === blts_join_view( true, false, null, $now ) && 'locked' === blts_join_view( false, false, null, $now ) && 'ask' === blts_join_view( false, true, null, $now ) );
check( 'join: waiting turns late after 7 days', 'waiting' === blts_join_view( false, true, array( 'st' => 'wait', 't' => $now - 6 * 86400 ), $now ) && 'late' === blts_join_view( false, true, array( 'st' => 'wait', 't' => $now - 8 * 86400 ), $now ) );
check( 'join: approved and denied', 'approved' === blts_join_view( false, true, array( 'st' => 'yes', 't' => 1 ), $now ) && 'denied' === blts_join_view( false, true, array( 'st' => 'no', 't' => 1 ), $now ) );
check( 'join: new-file link is filled in', 'https://github.com/RuntimeRepublic/Team-Sedgwick-County/new/main/members?filename=NewGuy.md&value=%23%20NewGuy' === blts_gh_new_file_url( 'RuntimeRepublic/Team-Sedgwick-County', 'members/', 'NewGuy.md', '# NewGuy' ) );
check( 'join: roster file by call sign or login', array( 'NewGuy.md', "# NewGuy\nRole: member\nJoined: 2026-12-27\n" ) === blts_roster_file( 'callsign', 'NewGuy', 'NewGuy-RR', '2026-12-27' ) && 'NewGuy-RR.md' === blts_roster_file( 'login', 'NewGuy', 'NewGuy-RR', '2026-12-27' )[0] );
check( 'find: 29 controls in order, AGCL first', 29 === count( blts_controls_catalog() ) && 'AGCL-000' === array_key_first( blts_controls_catalog() ) && 'NBEF-00' === array_key_last( blts_controls_catalog() ) );
$rt = blts_runtime_clean( array( 'controls' => array( 'AGCL-00C', 'AGCL-00Z', 'NBBF-05' ), 'record' => array( 3, 1, 9, 1 ), 'bills' => array( array( 'id' => 'H.R. 25', 'stages' => array( 1 ) ) ), 'seats' => 9, 'not_covered' => ' Spending. ' ) );
check( 'find: runtime fields cleaned', array( 'AGCL-00C', 'NBBF-05' ) === $rt['controls'] && array( 1, 3 ) === $rt['record'] && 'H.R. 25' === $rt['bills'][0]['id'] && 9 === $rt['seats'] && 'Spending.' === $rt['not_covered'] );
check( 'find: no controls means all', array( 'all' ) === blts_runtime_clean( array() )['controls'] );
check( 'find: bar marks, Team America today', array( 1 => 'filled', 2 => 'outline', 3 => 'outline', 4 => 'outline', 5 => 'outline' ) === blts_stage_marks( array( 'all' ), array( 1 ) ) );
check( 'find: bar marks, one control', 'none' === blts_stage_marks( array( 'NBBF-05' ), array() )[1] && 'outline' === blts_stage_marks( array( 'NBBF-05' ), array() )[3] );
check( 'find: who sees which teams', blts_team_fits( 'federal', 'United States', '' ) && blts_team_fits( 'state', 'Kansas', 'KS|sedgwick' ) && ! blts_team_fits( 'state', 'Kansas', 'HI|honolulu' ) && blts_team_fits( 'county', 'Sedgwick County, Kansas', 'KS|sedgwick' ) && ! blts_team_fits( 'county', 'Butler County, Kansas', 'KS|sedgwick' ) && ! blts_team_fits( 'state', 'Kansas', '' ) );
check( 'find: Team America pinned, then national, state, county', blts_find_sort_key( 'team-america', 'federal', 'Team America' ) < blts_find_sort_key( 'x', 'federal', 'Aaa' ) && blts_find_sort_key( 'x', 'federal', 'Zed' ) < blts_find_sort_key( 'y', 'state', 'Aaa' ) && blts_find_sort_key( 'y', 'state', 'Zed' ) < blts_find_sort_key( 'z', 'county', 'Aaa' ) );
$hist = array( '2026-11-09', '2026-11-16', '2026-11-23', '2026-11-30', '2026-12-07', '2026-12-14', '2026-12-21' );
check( 'dots backfill: 7 weeks in a row in the feed = Level 7', 'gold7' === ( function ( $d ) { return $d['kind'] . $d['level']; } )( blts_dot_now( blts_dot_start_from( '2026-12-27', $hist ), $hist, '2026-12-27' )['dot'] ) );
check( 'dots backfill: no work in the feed = blue start', blts_dot_start( '2026-12-27' ) === blts_dot_start_from( '2026-12-27', array() ) );
check( 'dots backfill: weeks older than 90 days are ignored', '2026-12-14' === blts_dot_start_from( '2026-12-27', array( '2026-08-03', '2026-12-21' ) )['w'] );
check( 'dots: number inside stops at 9+', '7' === blts_dot_number( 7 ) && '9' === blts_dot_number( 9 ) && '9+' === blts_dot_number( 12 ) );
check( 'plan: weeks start Sunday', '2026-12-27' === blts_week_sunday( '2026-12-27' ) && '2026-12-27' === blts_week_sunday( '2027-01-02' ) && '2027-01-03' === blts_week_sunday( '2027-01-03' ) );
$pl = blts_plan_parse( "- [ ] Letter: President Trump, LTR-0006 | https://github.com/x\n## Week of 2027-01-05\n- [x] Team task: review a post\n- [-] something dropped\nnot an item", '2026-12-29' );
check( 'plan: parsed into weeks with kinds, status and links', 1 === count( $pl['2026-12-27'] ) && 'letter' === $pl['2026-12-27'][0]['kind'] && 'President Trump, LTR-0006' === $pl['2026-12-27'][0]['text'] && 'https://github.com/x' === $pl['2026-12-27'][0]['link'] && 'done' === $pl['2027-01-03'][0]['status'] && 'team' === $pl['2027-01-03'][0]['kind'] && 'dropped' === $pl['2027-01-03'][1]['status'] && 'other' === $pl['2027-01-03'][1]['kind'] );
check( 'plan: counts leave out dropped items', array( 1, 1 ) === blts_plan_counts( $pl['2027-01-03'] ) );
$pd = blts_plan_parse( "- [ ] Letter: Sen. Moran, LTR-0001 Audit the Social Security liability | due=2027-01-31 | https://github.com/x", '2026-12-28' )['2026-12-27'][0];
check( 'plan: office, card, due and link read from one line', 'Sen. Moran' === $pd['office'] && 'LTR-0001' === $pd['card'] && '2027-01-31' === $pd['due'] && 'https://github.com/x' === $pd['link'] && 'Sen. Moran, LTR-0001 Audit the Social Security liability' === $pd['text'] );
$pp = blts_plan_prompt( $pd );
check( 'plan: letter prompt is filled in', false !== strpos( $pp, 'to Sen. Moran, addressed' ) && false !== strpos( $pp, 'The one issue: LTR-0001 Audit the Social Security liability.' ) && false !== strpos( $pp, 'card LTR-0001' ) && false !== strpos( $pp, 'reply by 2027-01-31' ) && false !== strpos( $pp, 'AI-RULES.md' ) );
check( 'plan: 8 steps for a letter, 3 for others', 8 === count( blts_plan_steps( 'letter' ) ) && 3 === count( blts_plan_steps( 'team' ) ) );
foreach ( array( 'President Trump — LTR-0006 Enforce the NBBF', 'President Trump - LTR-0006 Enforce the NBBF', 'President Trump: LTR-0006 Enforce the NBBF', 'President Trump, LTR-0006 Enforce the NBBF' ) as $ln ) {
	$pi = blts_plan_parse( '- [ ] Letter: ' . $ln, '2026-12-28' )['2026-12-27'][0];
	check( 'plan: office read before dash/colon/comma: ' . $ln, 'President Trump' === $pi['office'] && 'LTR-0006 Enforce the NBBF' === blts_plan_issue( $pi ) );
}
$pn = blts_plan_parse( '- [ ] Letter: LTR-0006 Enforce the NBBF by the end of January', '2026-12-28' )['2026-12-27'][0];
check( 'plan: no office -> prompt asks, never picks', '' === $pn['office'] && false !== strpos( blts_plan_prompt( $pn ), 'ask me which office' ) && false === strpos( blts_plan_prompt( $pn ), 'elected official' ) );
check( 'plan: office prompt says address it directly', false !== strpos( blts_plan_prompt( $pi ), 'to President Trump, addressed to that office directly' ) );
$old = blts_plan_fill( array( 'text' => 'President Trump, LTR-0006 Enforce the NBBF by the end of January', 'kind' => 'letter', 'status' => 'planned', 'link' => '' ) );
check( 'plan: item saved before 0.33.0 gets office and card when shown', 'President Trump' === $old['office'] && 'LTR-0006' === $old['card'] && false !== strpos( blts_plan_prompt( $old ), 'to President Trump, addressed to that office directly' ) && false !== strpos( blts_plan_prompt( $old ), 'The one issue: LTR-0006 Enforce the NBBF by the end of January.' ) );
$ck = blts_plan_check_prompt( $old );
check( 'plan: check prompt names office, card link, placeholders and links', false !== strpos( $ck, 'addressed to President Trump directly' ) && false !== strpos( $ck, 'CARDS-TO-OPEN.md#ltr-0006' ) && false !== strpos( $ck, '[n]' ) && false !== strpos( $ck, 'Open every link' ) && false !== strpos( $ck, 'PASS' ) );
$sp = blts_plan_prompt( $old );
check( 'plan: starter prompt links the card and its issue, and says drop [n]', false !== strpos( $sp, 'CARDS-TO-OPEN.md#ltr-0006' ) && false !== strpos( $sp, 'issues?q=is%3Aissue%20is%3Aopen%20LTR-0006' ) && false !== strpos( $sp, 'instead of writing [n]' ) );
check( 'plan: letter steps include the check', false !== strpos( implode( ' ', blts_plan_steps( 'letter' ) ), 'Check before you print' ) );
$c1 = blts_gh_code_make( 'a' ); $c2 = blts_gh_code_make( 'b' );
check( 'verify: code looks like BL-XXXX with no 0/O/1/I', (bool) preg_match( '/^BL-[A-HJ-NP-Z2-9]{4}$/', $c1 ) && $c1 === blts_gh_code_make( 'a' ) && $c1 !== $c2 );
check( 'verify: bio match ignores case and surrounding text', blts_bio_has_code( 'Taxpayer. bl-7q4k  #FairTax', 'BL-7Q4K' ) && ! blts_bio_has_code( 'no code here', 'BL-7Q4K' ) && ! blts_bio_has_code( 'anything', '' ) );
check( 'verify: only the checked username counts', blts_gh_is_verified( 'NewGuy-RR', 'newguy-rr' ) && ! blts_gh_is_verified( 'NewGuy-RR', 'jhodges07' ) && ! blts_gh_is_verified( '', 'x' ) );
check( 'shop: county and state split', blts_split_county_state( 'Sedgwick County, KS' ) === array( 'Sedgwick', 'KS' ) && blts_split_county_state( 'nowhere' ) === array( '', '' ) );
$cf = blts_checkout_fields( 'price_x', 'survey', 7, 'Sedgwick', 'KS', 'a@b.co', 'https://s', 'https://c' );
check( 'shop: checkout prefills county/state, tags member, managed payments on', 'Sedgwick' === $cf['custom_fields[0][text][default_value]'] && 'KS' === $cf['custom_fields[1][text][default_value]'] && 'wp-7' === $cf['client_reference_id'] && 'true' === $cf['managed_payments[enabled]'] && 'a@b.co' === $cf['customer_email'] );
$cf2 = blts_checkout_fields( 'price_x', 'survey', 7, '', '', 'bad', 's', 'c' );
check( 'shop: no prefill or email when unknown', ! isset( $cf2['custom_fields[0][text][default_value]'] ) && ! isset( $cf2['customer_email'] ) );
$sec = 'whsec_test'; $pl = '{"a":1}'; $now = 1800000000; $sig = hash_hmac( 'sha256', $now . '.' . $pl, $sec );
check( 'orders: valid Stripe signature passes', blts_stripe_sig_ok( $pl, 't=' . $now . ',v1=' . $sig, $sec, $now + 10 ) );
check( 'orders: wrong body, old time or no secret fails', ! blts_stripe_sig_ok( '{"a":2}', 't=' . $now . ',v1=' . $sig, $sec, $now ) && ! blts_stripe_sig_ok( $pl, 't=' . $now . ',v1=' . $sig, $sec, $now + 400 ) && ! blts_stripe_sig_ok( $pl, 't=' . $now . ',v1=' . $sig, '', $now ) );
check( 'orders: status from issue', 'delivered' === blts_order_status_from_issue( 'closed', array() ) && 'working' === blts_order_status_from_issue( 'open', array( array( 'name' => 'Working' ) ) ) && 'paid' === blts_order_status_from_issue( 'open', array( array( 'name' => 'paid' ) ) ) );
check( 'orders: custom field read', 'Sedgwick' === blts_session_field( array( 'custom_fields' => array( array( 'key' => 'county', 'text' => array( 'value' => ' Sedgwick ' ) ) ) ), 'county' ) && '' === blts_session_field( array(), 'state' ) );
$csv = "fips,name,slug,map_status,map_checked\n20173,Sedgwick,sedgwick,mapped,2026-12-29\n20179,Sheridan,sheridan,open,\n20001,Allen,allen,bogus,\nbad,row,x,open,\n";
$cs = blts_parse_county_status( $csv );
check( 'map: county list parsed, bad status reads open, bad row skipped', 3 === count( $cs ) && 'mapped' === $cs['20173']['status'] && 'open' === $cs['20001']['status'] && 'Sheridan' === $cs['20179']['name'] );
check( 'map: county name finds fips', '20173' === blts_county_fips( $cs, 'Sedgwick County' ) && '20179' === blts_county_fips( $cs, 'sheridan' ) && '' === blts_county_fips( $cs, 'Nowhere' ) );
check( 'map: backups cleaned', 'Graham, Thomas, Rawlins' === blts_clean_backups( ' Graham,  Thomas, Rawlins!@#1' ) && 120 >= strlen( blts_clean_backups( str_repeat( 'abc ', 80 ) ) ) );
check( 'map: County Map Check no longer asks for backup counties', ! isset( blts_checkout_fields( 'p', 'survey', 7, 'Sheridan', 'KS', '', 's', 'c' )['custom_fields[2][key]'] ) );
$wk = blts_apply_working( array( '20179' => array( 'status' => 'open' ), '20173' => array( 'status' => 'mapped' ), '20065' => array( 'status' => 'none' ) ), array( '20179', '20173', '20065', '99999' ) );
check( 'map: paid orders show as being mapped, but never override mapped or none', 'working' === $wk['20179']['status'] && 'mapped' === $wk['20173']['status'] && 'none' === $wk['20065']['status'] );
$tm = array( 'a' => array( 'level' => 'federal', 'place' => 'United States' ), 'b' => array( 'level' => 'state', 'place' => 'Kansas' ), 'c' => array( 'level' => 'county', 'place' => 'Sedgwick County, Kansas' ), 'd' => array( 'level' => 'county', 'place' => 'Sheridan County, Kansas' ), 'e' => array( 'level' => 'state', 'place' => 'Texas' ) );
check( 'registry: county teams first, then state, then national; others left out', array( 'c', 'b', 'a' ) === array_keys( blts_teams_for_county( $tm, 'Sedgwick', 'Kansas' ) ) );
// 0.42.0: logged work on the Log tab
$wk = blts_extras( array( 'work' => array( array( 'date' => '2026-12-26', 'login' => 'jhodges07', 'text' => 'Second check', 'title' => '<b>Start</b> date', 'url' => 'https://github.com/RuntimeRepublic/Team-Registry/issues/50' ), array( 'date' => 'x', 'login' => 'a' ), array( 'date' => '2026-12-26', 'login' => 'a', 'url' => 'https://evil.example/' ), 'junk' ) ) )['work'];
check( 'work: cleaned, bad rows and links dropped', 2 === count( $wk ) && 'Start date' === $wk[0]['title'] && '' === $wk[1]['url'] );
$lg = blts_log_events( array( array( 'date' => '2026-12-27', 'title' => 'c' ), array( 'date' => '2026-12-20', 'title' => 'd' ) ), array( array( 'date' => '2026-12-26', 'title' => 'w' ) ) );
check( 'log: both sources, newest first', array( 'c', 'w', 'd' ) === array_column( $lg, 'title' ) && array() === blts_log_events( null, null ) );
check( 'menu: team state for the picker (national blank, state, county)', '' === blts_team_state( $tm['a'] ) && 'Kansas' === blts_team_state( $tm['b'] ) && 'Kansas' === blts_team_state( $tm['d'] ) && 'Other' === blts_team_state( array( 'level' => 'county', 'place' => 'Nowhere' ) ) );
check( 'menu: state code to name', 'Kansas' === blts_state_name( 'ks' ) && 'Texas' === blts_state_name( 'TX' ) && '' === blts_state_name( 'ZZ' ) );
// 0.48.0: Map menu by state.
$ms = blts_map_states( array( '', 'Kansas', 'KS', 'California', 'Other' ), array( 'KS|sedgwick' => 3, 'HI|honolulu' => 1, 'KS|sheridan' => 0, 'bad' => 4 ) );
check( 'map menu: states with a team or member, sorted by name', array_keys( $ms ) === array( 'CA', 'HI', 'KS' ) );
check( 'map menu: counts teams and members per state', $ms['KS'] === array( 'name' => 'Kansas', 'teams' => 2, 'members' => 3 ) && $ms['HI']['teams'] === 0 && $ms['HI']['members'] === 1 && $ms['CA']['members'] === 0 );
// 0.49.0: capital stars.
$ks_s = array( 'start' => '2027-01-11', 'end' => null );
check( 'stars: no team or member is subdued, even in session', 'subdued' === blts_star_state( $ks_s, '2027-02-01', 0, false ) );
check( 'stars: no dates on file is hollow', 'hollow' === blts_star_state( null, '2027-02-01', 2, true ) );
check( 'stars: in session with active teams is gold', 'gold' === blts_star_state( $ks_s, '2027-02-01', 1, true ) );
check( 'stars: in session with no active team is red', 'red' === blts_star_state( $ks_s, '2027-01-11', 0, true ) );
check( 'stars: 30 days before with no one watching is a warning', 'warn' === blts_star_state( $ks_s, '2026-12-30', 0, true ) && 'warn' === blts_star_state( $ks_s, '2026-12-12', 0, true ) );
check( 'stars: 30 days before with active teams is gold', 'gold' === blts_star_state( $ks_s, '2026-12-30', 1, true ) );
check( 'stars: more than 30 days before is hollow', 'hollow' === blts_star_state( $ks_s, '2026-12-11', 3, true ) );
check( 'stars: after the end date is hollow', 'hollow' === blts_star_state( array( 'start' => '2026-01-12', 'end' => '2026-05-29' ), '2026-07-01', 0, true ) );
check( 'stars: team active with work in the last 4 weeks', blts_team_is_active( array( 'a' => array( '2026-12-07' ) ), '2026-12-30' ) && ! blts_team_is_active( array( 'a' => array( '2026-11-30' ) ), '2026-12-30' ) && ! blts_team_is_active( array(), '2026-12-30' ) );
check( 'stars: team file keeps only "XX-legislature" and "US-congress" watches', blts_valid_team( array( 'slug' => 'w', 'name' => 'W', 'repo' => 'a/b', 'level' => 'state', 'watches' => array( 'KS-legislature', 'bad', 'ks-legislature', 'US-congress', 'us-congress' ) ) )['watches'] === array( 'KS-legislature', 'US-congress' ) );
check( 'national: US-executive covers the DC star and all 15 departments', count( blts_watch_keys( 'US-executive' ) ) === 16 && in_array( 'US-dept-treasury', blts_watch_keys( 'US-executive' ), true ) && ! in_array( 'US-senate', blts_watch_keys( 'US-executive' ), true ) && blts_valid_team( array( 'slug' => 'w', 'name' => 'W', 'repo' => 'a/b', 'level' => 'federal', 'watches' => array( 'US-congress', 'US-executive' ) ) )['watches'] === array( 'US-congress', 'US-executive' ) );
check( 'national: watch keys for congress, a chamber, a department and a state', blts_watch_keys( 'US-congress' ) === array( 'US', 'US-senate', 'US-house' ) && blts_watch_keys( 'US-house' ) === array( 'US', 'US-house' ) && blts_watch_keys( 'US-dept-war' ) === array( 'US-dept-war' ) && blts_watch_keys( 'KS-legislature' ) === array( 'KS' ) && blts_watch_keys( 'US-dept-nope' ) === array() );
check( 'national: 15 departments then Senate and House', 17 === count( blts_national_rows() ) && 'US-house' === array_key_last( blts_national_rows() ) );
check( 'national: departments are always in session (red until watched)', 'red' === blts_star_state( array( 'start' => '1789-03-04', 'end' => null ), '2026-12-30', 0, true ) && 'gold' === blts_star_state( array( 'start' => '1789-03-04', 'end' => null ), '2026-12-30', 1, true ) );
// 0.50.0: Watch tab.
$duty = array( 'format' => 'watch-duty/1', 'id' => 'team-america-hr25-bill', 'scope' => 'bill', 'target' => array( 'congress' => 119, 'bill' => 'H.R. 25', 'follow_refile' => true ), 'watches' => 'US-house', 'status' => 'open', 'human' => null, 'ai' => array( 'type' => null, 'mode' => null ), 'cadence' => 'daily', 'newsletter' => 'lead', 'voted' => null );
$r = blts_watch_duty_row( $duty );
check( 'watch tab: an open bill duty reads in words', $r['what'] === 'H.R. 25 (119th Congress, and its new number)' && $r['watches'] === 'U.S. House' && $r['status'] === 'open' && $r['human'] === '' && $r['ai'] === '' );
$act = blts_watch_duty_row( array_merge( $duty, array( 'id' => 'team-america-treasury-irs', 'scope' => 'department', 'target' => array( 'department' => 'Treasury', 'offices' => array( 'IRS' ) ), 'watches' => 'US-dept-treasury', 'status' => 'active', 'human' => 'Longbow', 'ai' => array( 'type' => 'claude', 'mode' => 'scheduled' ), 'newsletter' => 'washington' ) ) );
check( 'watch tab: an active duty shows call sign, AI and department', $act['human'] === 'Longbow' && $act['ai'] === 'Claude' && $act['what'] === 'Treasury (IRS)' && $act['watches'] === 'Secretary of the Treasury' );
check( 'watch tab: emails never show as a call sign, and junk files are skipped', blts_watch_duty_row( array_merge( $duty, array( 'status' => 'active', 'human' => 'me@x.com' ) ) )['human'] === '' && null === blts_watch_duty_row( array( 'format' => 'nope' ) ) && null === blts_watch_duty_row( array_merge( $duty, array( 'id' => '../x' ) ) ) );
$s = blts_watch_sort( array( $act, $r ) );
check( 'watch tab: newsletter lead first, with counts', $s['rows'][0]['id'] === 'team-america-hr25-bill' && $s['total'] === 2 && $s['active'] === 1 && $s['open'] === 1 );
check( 'watch tab: watch values in words', blts_watch_label( 'US-executive' ) === 'Executive branch (15 departments)' && blts_watch_label( 'KS-legislature' ) === 'KS Legislature' && blts_watch_label( 'bad' ) === '' );
check( 'local stars: county, city and school watch values', blts_watch_keys( 'KS-county-sedgwick' ) === array( 'KS-county-sedgwick' ) && blts_watch_keys( 'KS-usd-266' ) === array( 'KS-usd-266' ) && blts_watch_keys( 'KS-usd-26' ) === array() && blts_watch_label( 'KS-city-park-city' ) === 'Park City City Council, KS' && blts_watch_label( 'KS-usd-259' ) === 'USD 259 Board of Education, KS' && blts_valid_team( array( 'slug' => 'w', 'name' => 'W', 'repo' => 'a/b', 'level' => 'county', 'watches' => array( 'KS-county-sedgwick', 'KS-city-wichita', 'ks-usd-1' ) ) )['watches'] === array( 'KS-county-sedgwick', 'KS-city-wichita' ) );
check( 'named school district watch values (0.52.0)', blts_watch_keys( 'CA-school-riverside-unified' ) === array( 'CA-school-riverside-unified' ) && blts_watch_label( 'CA-school-corona-norco-unified' ) === 'Corona Norco Unified Board of Education, CA' && blts_valid_team( array( 'slug' => 'w', 'name' => 'W', 'repo' => 'a/b', 'level' => 'county', 'watches' => array( 'CA-school-alvord-unified', 'CA-school-Bad' ) ) )['watches'] === array( 'CA-school-alvord-unified' ) );
$mc = blts_map_counties( array( 'KS|sedgwick', 'KS|sheridan', 'bad' ), array( 'KS|sedgwick' => 2, 'CA|riverside' => 1, 'KS|ford' => 0 ) );
check( 'map menu: counties by state with counts', $mc['KS']['sedgwick'] === array( 'name' => 'Sedgwick County', 'teams' => 1, 'members' => 2 ) && $mc['CA']['riverside']['members'] === 1 && ! isset( $mc['KS']['ford'] ) && array_keys( $mc['KS'] ) === array( 'sedgwick', 'sheridan' ) );
// 0.54.0 My Districts reminder
check( 'districts: empty and blank boxes are missing', blts_missing_districts( array( 'County, State' => 'Sedgwick County, KS', 'U.S. House district' => '', 'City council district' => '  ' ) ) === array( 'U.S. House district', 'City council district' ) );
check( 'districts: None and At-large count as filled', blts_missing_districts( array( 'City council district' => 'None', 'School board member district' => 'At-large' ) ) === array() );
$lks = array( 'fallback' => array( 'name' => 'USA.gov', 'url' => 'https://www.usa.gov/elected-officials' ), 'states' => array( 'KS' => array( 'name' => 'VoterView', 'url' => 'https://myvoteinfo.voteks.org/VoterView' ) ) );
check( 'districts: Kansas member gets VoterView', blts_district_lookup( 'Sedgwick County, KS', $lks )['url'] === 'https://myvoteinfo.voteks.org/VoterView' );
check( 'districts: state with no entry gets the fallback, with its state', blts_district_lookup( 'Maricopa County, Arizona', $lks ) === array( 'st' => 'AZ', 'name' => 'USA.gov', 'url' => 'https://www.usa.gov/elected-officials' ) );
check( 'districts: blank county gets the fallback, no state', blts_district_lookup( '', $lks )['st'] === '' );
$real = json_decode( file_get_contents( __DIR__ . '/../blueprint-liberty-team-sync/assets/district-lookups.json' ), true );
check( 'districts: lookup file parses, every link is https', is_array( $real ) && 0 === strpos( $real['fallback']['url'], 'https://' ) && array_reduce( $real['states'], function ( $ok, $e ) { return $ok && 0 === strpos( $e['url'], 'https://' ); }, true ) );

// 0.55.0 team votes
$R = array( 'a', 'b', 'c', 'd' ); $o = 1000000; $d = 86400;
$v1 = blts_vote_tally( array( array( 'login' => 'A', 'choice' => 'yes', 'at' => $o + 10 ), array( 'login' => 'b', 'choice' => 'yes', 'at' => $o + 20 ) ), $R, $o, $o + 3 * $d );
check( 'votes: open for 7 days; needs more than half of active (whole roster when unknown)', $v1['open'] && 2 === $v1['yes'] && 3 === $v1['needed'] && 4 === $v1['days_left'] && 'open' === $v1['result'] );
$v2 = blts_vote_tally( array( array( 'login' => 'a', 'choice' => 'yes', 'at' => $o + 10 ), array( 'login' => 'b', 'choice' => 'no', 'at' => $o + 20 ) ), $R, $o, $o + 8 * $d );
check( 'votes: a tie does not pass', ! $v2['open'] && 'failed' === $v2['result'] );
$v3 = blts_vote_tally( array( array( 'login' => 'a', 'choice' => 'yes', 'at' => $o + 10 ) ), $R, $o, $o + 8 * $d );
check( 'votes: one Yes never passes (at least 2)', 'failed' === $v3['result'] && 0 === strpos( $v3['reason'], 'not enough Yes votes' ) && 'failed' === blts_vote_tally( array( array( 'login' => 'a', 'choice' => 'yes', 'at' => $o ) ), $R, $o, $o + 8 * $d, 0, 1 )['result'] );
$v4 = blts_vote_tally( array( array( 'login' => 'a', 'choice' => 'no', 'at' => $o + 10 ), array( 'login' => 'a', 'choice' => 'yes', 'at' => $o + 50 ), array( 'login' => 'b', 'choice' => 'yes', 'at' => $o + 20 ), array( 'login' => 'zed', 'choice' => 'no', 'at' => $o + 20 ), array( 'login' => 'c', 'choice' => 'no', 'at' => $o + 8 * $d ) ), $R, $o, $o + 9 * $d, 0, 2 );
check( 'votes: latest vote counts, outsiders and late votes ignored, passes with 2 of 2 active', 'passed' === $v4['result'] && 2 === $v4['yes'] && 0 === $v4['no'] && 'yes' === $v4['choices']['a'] );
$v5 = blts_vote_tally( array( array( 'login' => 'a', 'choice' => 'yes', 'at' => $o + 10 ), array( 'login' => 'b', 'choice' => 'yes', 'at' => $o + 2 * $d ) ), $R, $o, $o + $d + 5, $o + $d );
check( 'votes: closing the issue ends the vote early', ! $v5['open'] && 1 === $v5['voters'] );
check( 'votes: title parse', blts_vote_title( '[team-america] Vote: Adopt the Kansas watch' ) === array( 'team-america', 'Adopt the Kansas watch' ) && null === blts_vote_title( 'Vote: no team' ) );
check( 'votes: marker parse', blts_vote_marker( "x\n<!-- blts-vote login=JHodges07 choice=no -->" ) === array( 'login' => 'jhodges07', 'choice' => 'no' ) && null === blts_vote_marker( '<!-- blts-vote login=bad_name choice=yes -->' ) );

$wm = array( 'A' => array( '2026-12-21' ), 'b' => array( '2026-11-02' ), 'c' => array() );
check( 'votes: active members = team work in the last 4 weeks', 1 === blts_active_member_count( array( 'a', 'b', 'c', 'd' ), $wm, '2026-12-31' ) );
check( 'votes: 5 active needs 3 Yes', 3 === blts_vote_tally( array(), $R, $o, $o, 0, 5 )['needed'] && 2 === blts_vote_tally( array(), $R, $o, $o, 0, 0 )['needed'] );

// 0.57.0 drafts
check( 'drafts: slug from title', 'my-big-essay-part-2' === blts_draft_slug( 'My Big Essay: Part 2!' ) && 'draft' === blts_draft_slug( '???' ) && strlen( blts_draft_slug( str_repeat( 'abc ', 40 ) ) ) <= 60 );
$df = blts_draft_file( 'script', "Two\nlines", 'review', "Hello\r\nworld  ", 'Longbow<x>' );
check( 'drafts: file has front matter and clean values', 0 === strpos( $df, "---\ntype: script\ntitle: Two lines\nstatus: review\nlast_saved_by: Longbowx\n---\n\nHello\nworld\n" ) );
$dp = blts_draft_parse( $df );
check( 'drafts: parse round-trips', 'script' === $dp['type'] && 'Two lines' === $dp['title'] && 'review' === $dp['status'] && 'Longbowx' === $dp['by'] && "Hello\nworld\n" === $dp['body'] );
check( 'drafts: bad type and status fall back', 'essay' === blts_draft_parse( "---\ntype: hack\nstatus: published\n---\n\nx" )['type'] && 'draft' === blts_draft_parse( "---\ntype: hack\nstatus: published\n---\n\nx" )['status'] );
check( 'drafts: file without front matter is all body', 'plain text' === blts_draft_parse( 'plain text' )['body'] );

// 0.61.0 newsletter
check( 'newsletter: Mon/Wed/Fri in session, Friday out of session', blts_nl_due( 1, true, 'mwf' ) && blts_nl_due( 3, true, 'mwf' ) && blts_nl_due( 5, true, 'mwf' ) && ! blts_nl_due( 2, true, 'mwf' ) && ! blts_nl_due( 1, false, 'mwf' ) && blts_nl_due( 5, false, 'mwf' ) );
check( 'newsletter: weekly gets Friday only; off gets nothing', ! blts_nl_due( 1, true, 'weekly' ) && blts_nl_due( 5, true, 'weekly' ) && ! blts_nl_due( 5, true, 'off' ) );
check( 'newsletter: unsubscribe signature', blts_nl_sig_ok( 7, blts_nl_sig( 7, 's' ), 's' ) && ! blts_nl_sig_ok( 8, blts_nl_sig( 7, 's' ), 's' ) && ! blts_nl_sig_ok( 7, blts_nl_sig( 7, 's' ), 't' ) && ! blts_nl_sig_ok( 0, '', 's' ) );
check( 'newsletter: text to safe html', '<p>Hi &amp;lt;b&amp;gt;</p><ul><li>one <a href="https://x.org/a">https://x.org/a</a></li></ul>' === blts_nl_text_html( "Hi &lt;b&gt;\n- one https://x.org/a" ) && '<p>5 &gt; 3</p>' === blts_nl_text_html( '5 > 3' ) );
check( 'newsletter: tags stripped', '<p>alert(1)</p>' === blts_nl_text_html( '<script>alert(1)</script>' ) );

// 0.62.0 listener groups
$m = blts_lg_meter( 30, 100, '2027-01-01', '2027-04-16' );
check( 'listeners: meter pace', 30 === $m['pct'] && 70 === $m['left'] && 105 === $m['days'] && 5 === $m['per_week'] && ! $m['met'] );
check( 'listeners: meter met and past deadline', blts_lg_meter( 120, 100, '2027-05-01', '2027-04-15' )['met'] && 100 === blts_lg_meter( 120, 100, '2027-05-01', '2027-04-15' )['pct'] && 0 === blts_lg_meter( 5, 100, '2027-05-01', '2027-04-15' )['per_week'] );
check( 'listeners: confirm rules', blts_lg_can_confirm( array( 'uid' => 2, 'st' => 'pending' ), 3, true ) && ! blts_lg_can_confirm( array( 'uid' => 3, 'st' => 'pending' ), 3, true ) && ! blts_lg_can_confirm( array( 'uid' => 2, 'st' => 'confirmed' ), 3, true ) && ! blts_lg_can_confirm( array( 'uid' => 2, 'st' => 'pending' ), 3, false ) );
check( 'listeners: office cleaned', "Rep. Ron Estes (KS-4)" === blts_lg_office( " Rep.  Ron <b>Estes</b> (KS-4)\n" ) && 80 === strlen( blts_lg_office( str_repeat( 'a', 200 ) ) ) );

// 0.63.0 listener walkthrough
$w = blts_lg_walk_steps( array() );
check( 'walk: visitor starts at step 1', 1 === $w['current'] && ! $w['finished'] );
check( 'walk: signed in, not joined -> step 2', 2 === blts_lg_walk_steps( array( 'in' => 1 ) )['current'] );
check( 'walk: logging a card counts for steps 3-5', 6 === blts_lg_walk_steps( array( 'in' => 1, 'member' => 1, 'logged' => 1 ) )['current'] );
check( 'walk: marked find -> step 4; sent -> step 5', 4 === blts_lg_walk_steps( array( 'in' => 1, 'member' => 1, 'find' => 1 ) )['current'] && 5 === blts_lg_walk_steps( array( 'in' => 1, 'member' => 1, 'sent' => 1 ) )['current'] );
$w = blts_lg_walk_steps( array( 'in' => 1, 'member' => 1, 'logged' => 1, 'confirmed' => 1 ) );
check( 'walk: confirmed -> finished, optional step 7 shown', $w['finished'] && 7 === $w['current'] && ! $w['done'][7] );
check( 'walk: step 7 done needs GitHub, verified and asked', blts_lg_walk_steps( array( 'gh' => 1, 'verified' => 1, 'asked' => 1 ) )['done'][7] && ! blts_lg_walk_steps( array( 'gh' => 1, 'asked' => 1 ) )['done'][7] );
check( 'walk: district already in profile skips step 3', 4 === blts_lg_walk_steps( array( 'in' => 1, 'member' => 1, 'house' => 1 ) )['current'] );
check( 'state code from County, State', 'KS' === blts_state_code( 'Sedgwick County, ks ' ) && '' === blts_state_code( 'Sedgwick' ) );

// 0.64.0 letter PDF
$bb = array( array( 'key' => 'property', 'scale' => '0-1', 'now' => 0.83, 'if' => 1 ), array( 'key' => 'spending', 'scale' => 'pct', 'now' => 79, 'if' => 93.2 ), array( 'key' => 'telemetry', 'scale' => 'level', 'now' => 3, 'if' => 3 ) );
$cb = blts_lp_clean_bars( array( 'property' => '1.7', 'spending' => 'x', 'telemetry' => 4.4, 'bogus' => 1 ), $bb );
check( 'letter: bars clamped, bad values fall back to the team number, unknown keys dropped', 1.0 === $cb['property']['v'] && 93.2 === $cb['spending']['v'] && 4.0 === $cb['telemetry']['v'] && ! isset( $cb['bogus'] ) && 3 === count( $cb ) );
$cn = blts_lp_count( $cb );
check( 'letter: count line and changed bars', 3 === $cn['better'] && 0 === $cn['worse'] && 1 === $cn['changed'] );
check( 'letter: worse counted', 1 === blts_lp_count( blts_lp_clean_bars( array( 'telemetry' => 2 ), $bb ) )['worse'] );
check( 'letter: clamp scales', 0.0 === blts_lp_clamp( -3, '0-1' ) && 100.0 === blts_lp_clamp( 120, 'pct' ) && 5.0 === blts_lp_clamp( 9, 'level' ) );

// 0.67.0 office replies
check( 'reply: only house.gov / senate.gov', ! blts_reply_email_check( 'a@gmail.com', 'house', 'Rep. X' )[0] && ! blts_reply_email_check( 'a@house.gov.evil.com', 'house', '' )[0] && blts_reply_email_check( 'jane.doe@mail.house.gov', 'house', 'Rep. Ron Estes' )[0] );
check( 'reply: chamber must match', ! blts_reply_email_check( 'jane@mail.house.gov', 'senate', 'Sen. X' )[0] );
check( 'reply: senate office match or note', '' === blts_reply_email_check( 'jane_doe@moran.senate.gov', 'senate', 'Sen. Jerry Moran' )[1] && '' !== blts_reply_email_check( 'jane_doe@other.senate.gov', 'senate', 'Sen. Jerry Moran' )[1] );
check( 'reply: house always noted for call-back', '' !== blts_reply_email_check( 'jane@mail.house.gov', 'house', 'Rep. Ron Estes' )[1] );

// 0.68.0 Office Holder pages
check( 'office: seat IDs', blts_op_id_ok( 'ks-04' ) && blts_op_id_ok( 'ks-sen-c2' ) && blts_op_id_ok( 'wy-al' ) && ! blts_op_id_ok( 'ks-4' ) && ! blts_op_id_ok( 'ks-sen-c4' ) && ! blts_op_id_ok( '../x' ) );
$of = array( 'id' => 'ks-04', 'title' => 'Rep.', 'name' => 'Ron Estes', 'chamber' => 'house', 'state' => 'KS', 'district' => '04', 'match' => array( 'Estes' ) );
check( 'office: label', 'Rep. Ron Estes (KS-4)' === blts_op_label( $of ) && 'Sen. A B (KS)' === blts_op_label( array( 'title' => 'Sen.', 'name' => 'A B', 'chamber' => 'senate', 'state' => 'KS', 'district' => '' ) ) );
check( 'office: card text matches by name or district code', blts_op_matches( 'Rep. Ron Estes (KS-4)', $of ) && blts_op_matches( 'KS-04 office', $of ) && blts_op_matches( 'ks 4', $of ) && ! blts_op_matches( 'Rep. Smith (KS-3)', $of ) && ! blts_op_matches( 'KS-40', $of ) && ! blts_op_matches( 'Estesville', $of ) );
check( 'office: 0-10 scale', 10.0 === blts_op_to10( 1, '0-1' ) && 9.3 === blts_op_to10( 93.2, 'pct' ) && 6.0 === blts_op_to10( 3, 'level' ) && 0.0 === blts_op_to10( -2, '0-1' ) );
$now = 2000000000;
$sc  = array( 'property' => '0-1', 'spending' => 'pct' );
$mk  = function ( $o, $st, $daysago, $p ) use ( $now ) { return array( 'office' => $o, 'st' => $st, 't' => $now - (int) ( $daysago * 86400 ), 'back' => 'hr25-cosponsor', 'bars' => array( 'property' => array( 'v' => $p ), 'spending' => array( 'v' => 80 ) ) ); };
$cards = array( $mk( 'Rep. Estes', 'confirmed', 1.5, 1 ), $mk( 'KS-4', 'confirmed', 0.2, 0.5 ), $mk( 'Rep. Estes', 'pending', 1, 0 ), $mk( 'Rep. Estes', 'confirmed', 12, 0 ), $mk( 'Rep. Smith (KS-3)', 'confirmed', 1, 0 ) );
$ss = blts_op_sender_scores( $cards, $of, $sc, $now, 10, 2 );
check( 'office: scores use confirmed, matching, last 10 days only', 2 === $ss['n'] && $ss['show'] && 7.5 === $ss['avg']['property'] && 8.0 === $ss['avg']['spending'] );
check( 'office: daily line has 10 days, newest last, blanks null', 10 === count( $ss['days']['property'] ) && 5.0 === $ss['days']['property'][9] && 10.0 === $ss['days']['property'][8] && null === $ss['days']['property'][0] );
check( 'office: bars hidden below the minimum', ! blts_op_sender_scores( $cards, $of, $sc, $now, 10, 5 )['show'] );
$lc = blts_op_letter_counts( $cards, $of, $now );
check( 'office: letter counts by campaign', 4 === $lc['hr25-cosponsor']['sent'] && 3 === $lc['hr25-cosponsor']['confirmed'] && 3 === $lc['hr25-cosponsor']['recent'] );
check( 'office: rating needs all six, clamped', null === blts_op_rating( array( 'ratings' => array( 'property' => 5 ) ) ) && 10.0 === blts_op_rating( array( 'ratings' => array( 'property' => 12, 'spending' => 1, 'safety' => 2, 'simplicity' => 3, 'supremacy' => 4, 'telemetry' => 5 ) ) )['property'] && null === blts_op_rating( array() ) );
check( 'office: links only https on allowed hosts', 'https://estes.house.gov/x' === blts_op_link( 'https://estes.house.gov/x', array( 'house.gov' ) ) && '' === blts_op_link( 'http://estes.house.gov/', array( 'house.gov' ) ) && '' === blts_op_link( 'https://evilhouse.gov/', array( 'house.gov' ) ) && '' === blts_op_link( 'https://house.gov.evil.com/', array( 'house.gov' ) ) && '' === blts_op_link( 'javascript:alert(1)', array( 'house.gov' ) ) );
check( 'office: candidates need name, status, date and https source', 1 === count( blts_op_candidates( array( array( 'name' => 'A', 'status' => 'Filed', 'date' => '2026-12-01', 'source' => 'https://www.fec.gov/x' ), array( 'name' => 'B', 'status' => 'Rumored', 'date' => '', 'source' => 'https://x' ), array( 'name' => 'C', 'status' => 'Exploring', 'date' => '2026-12-01', 'source' => 'http://x' ) ) ) ) );
check( 'office: steps and vote words', 8 === count( blts_op_steps() ) && 'Not voting' === blts_op_votes()['nv'][1] && 6 === count( blts_op_cols() ) );

// 0.71.0 Work panels
check( 'work: file link maps to a read panel', array( 'read', 'Team-Registry', 'prompts/join-a-team.md' ) === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-Registry/blob/main/prompts/join-a-team.md' ) );
check( 'work: repo home and folder', array( 'read', 'AGCL-Control-Documents', '' ) === blts_wk_map( 'https://github.com/RuntimeRepublic/AGCL-Control-Documents' ) && array( 'read', 'Team-America', 'letters' ) === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-America/tree/main/letters/' ) );
check( 'work: issue list by label from q=', array( 'list', 'Team-America', 'action-vote' ) === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-America/issues?q=is%3Aissue+is%3Aopen+label%3Aaction-vote' ) && array( 'list', 'Team-America', 'letter-card' ) === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-America/issues?labels=letter-card' ) );
check( 'work: other links stay GitHub', null === blts_wk_map( 'https://github.com/signup' ) && null === blts_wk_map( 'https://github.com/otherorg/x' ) && null === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-America/pull/5' ) && null === blts_wk_map( 'https://github.com/RuntimeRepublic/Team-America/issues' ) );
check( 'work: unsafe paths refused', null === blts_wk_clean( 'Team-America', '../secrets' ) && null === blts_wk_clean( '', 'x' ) && array( 'Team-America', 'letters/README.md' ) === blts_wk_clean( 'Team-America', '/letters/README.md' ) );
check( 'work: relative links resolve inside the repo', 'https://github.com/RuntimeRepublic/AGCL-Control-Documents/blob/main/plan/05_1_power_72.md' === blts_wk_resolve( 'plan/05_1_power_72.md', 'AGCL-Control-Documents', 'README.md' ) && 'https://github.com/RuntimeRepublic/X/blob/main/a.md' === blts_wk_resolve( '../a.md', 'X', 'dir/b.md' ) && '' === blts_wk_resolve( 'https://example.com', 'X', 'a.md' ) && '' === blts_wk_resolve( '#top', 'X', 'a.md' ) );
$ac = blts_wk_actions( array( array( 'id' => 1, 'body' => "Action: Call Estes\nmore", 'reactions' => array( '+1' => 2 ) ), array( 'id' => 2, 'body' => 'nice', 'reactions' => array( '+1' => 9 ) ), array( 'id' => 3, 'body' => 'action: Write Moran', 'reactions' => array( '+1' => 5 ) ) ) );
check( 'work: action proposals ranked by thumbs-up', 2 === count( $ac ) && 'Write Moran' === $ac[0]['text'] && 'Call Estes' === $ac[1]['text'] );

// 0.73.0 Bill Watch menu
check( 'billwatch: Bill-Watch repos are legislative groups', blts_is_legislative( array( 'repo' => 'RuntimeRepublic/Kansas-Bill-Watch' ) ) && blts_is_legislative( array( 'repo' => 'RuntimeRepublic/California-Bill-Watch' ) ) );
check( 'billwatch: teams stay teams, even with a legislature topic', ! blts_is_legislative( array( 'repo' => 'RuntimeRepublic/Team-California', 'topics' => array( 'california-legislature' ) ) ) && ! blts_is_legislative( array( 'repo' => 'RuntimeRepublic/Team-America' ) ) && ! blts_is_legislative( array() ) );

// 0.74.0 Session groups, coverage, watch reports
$ss = blts_ss_clean( array( 'format' => 'session/1', 'id' => 'us-congress-120', 'name' => '120th', 'from' => '2027-01-03', 'to' => '2029-01-03', 'checked' => '2026-12-31', 'calendar' => array( array( 'date' => '2027-02-01', 'chamber' => 'senate' ), array( 'date' => '2027-01-03', 'chamber' => 'both' ), array( 'date' => '2027-01-10', 'chamber' => 'committee' ) ) ) );
check( 'session: cleans and sorts the calendar', $ss && '2027-01-03' === $ss['calendar'][0]['date'] && 'legislature' === $ss['kind'] && array() === $ss['controls'] );
check( 'session: refuses other files', null === blts_ss_clean( array( 'format' => 'season/1' ) ) && null === blts_ss_clean( array( 'format' => 'session/1', 'id' => 'x y', 'from' => '2027-01-01', 'to' => '2028-01-01', 'checked' => '2026-12-31' ) ) );
check( 'session: status by date', 'upcoming' === blts_ss_status( $ss, '2026-12-31' ) && 'active' === blts_ss_status( $ss, '2027-06-01' ) && 'history' === blts_ss_status( $ss, '2029-01-03' ) );
check( 'session: House tab shows House and both-chamber days', 2 === count( blts_ss_filter( $ss['calendar'], 'senate' ) ) && 1 === count( blts_ss_filter( $ss['calendar'], 'house' ) ) && 1 === count( blts_ss_filter( $ss['calendar'], 'committee' ) ) && 3 === count( blts_ss_filter( $ss['calendar'], 'all' ) ) );
$du = array(
	array( 'id' => 'team-america-ks-04-longbow', 'scope' => 'office', 'status' => 'active', 'target' => array( 'office' => 'ks-04' ) ),
	array( 'id' => 'team-america-ks-04-frank', 'scope' => 'office', 'status' => 'active', 'target' => array( 'office' => 'ks-04' ) ),
	array( 'id' => 'team-america-ks-04-quiet', 'scope' => 'office', 'status' => 'active', 'target' => array( 'office' => 'ks-04' ) ),
	array( 'id' => 'team-america-ks-04-paused', 'scope' => 'office', 'status' => 'paused', 'target' => array( 'office' => 'ks-04' ) ),
	array( 'id' => 'team-america-hr25-bill', 'scope' => 'bill', 'status' => 'active', 'target' => array() ),
);
$cv = blts_op_coverage( $du, array( '2027-01-11-team-america-ks-04-longbow.json', '2027-01-04-team-america-ks-04-frank.json', '2026-12-21-team-america-ks-04-quiet.json', '2027-01-11-team-america-ks-04-paused.json' ), 'ks-04', '2027-01-13' );
check( 'coverage: active = report this week or last', 2 === $cv['n'] && 5 === $cv['need'] && ! $cv['covered'] && '2 of 5 watchers, recruiting' === $cv['words'] );
check( 'coverage: White House needs 10, Congress 5', 10 === blts_op_cover_need( 'us-president' ) && 5 === blts_op_cover_need( 'ks-sen-c2' ) && 3 === blts_op_cover_need( 'ks-governor' ) );
$wr = array( 'office' => 'ks-04', 'date' => '2027-01-06', 'items' => "2027-01-05 | Statement posted | https://estes.house.gov/media | watch", 'summary' => 'One statement.' );
check( 'watch report: good form passes', array() === blts_wr_problems( $wr ) );
check( 'watch report: quiet day passes', array() === blts_wr_problems( array_merge( $wr, array( 'items' => '' ) ) ) );
check( 'watch report: non-.gov, bad signal and phone refused', 3 <= count( blts_wr_problems( array_merge( $wr, array( 'items' => '2027-01-05 | x | https://example.com/ | maybe', 'summary' => 'call (316) 555-1212' ) ) ) ) && 1 === count( blts_wr_problems( array_merge( $wr, array( 'items' => '2027-01-05 | x | https://evil.gov.example.com/ | watch' ) ) ) ) );
$bd = blts_wr_body( $wr, 'Longbow', 'Claude', 'jhodges07' );
check( 'watch report: body matches the issue form', false !== strpos( $bd, "### Office ID\n\nks-04\n\n### Report date" ) && false !== strpos( $bd, "GitHub login: jhodges07" ) && false !== strpos( blts_wr_body( array_merge( $wr, array( 'items' => '' ) ), 'A1b', 'Grok', '' ), "### Items\n\n_No response_" ) );

// 0.75.0 Newspaper front page
check( 'front: teaser drops shortcodes, links and tags, cuts at a word', 'Watch: Every Tax Dollar Has an Owner' === blts_fp_teaser( '[vc_row]Watch: <b>Every</b> https://www.youtube.com/watch?v=x Tax Dollar Has an Owner' ) && 'One two…' === blts_fp_teaser( 'One two three four', 9 ) );
check( 'front: tile shade steps', 0 === blts_fp_level( 0 ) && 1 === blts_fp_level( 24 ) && 2 === blts_fp_level( 25 ) && 3 === blts_fp_level( 100 ) );
check( 'front: 51 tiles, no two in one square', 51 === count( blts_fp_tiles() ) && 51 === count( array_unique( array_map( 'json_encode', blts_fp_tiles() ) ) ) );
check( 'front: place needs a real state; county is 5 digits or empty', array( 'KS', '20173' ) === blts_fp_place( 'ks', '20173' ) && array( 'TX', '' ) === blts_fp_place( 'TX', '12' ) && null === blts_fp_place( 'ZZ', '' ) && null === blts_fp_place( 'Kansas', '' ) );

// 0.76.0 NBBF pages and Want Ads
check( 'nbbf: code and name from the file name', array( '06', 'Cost and Value Model' ) === blts_nb_code( '06_Cost_and_Value_Model.md' ) && array( '00B', 'Signal and Non-Interference' ) === blts_nb_code( '00B_Signal_and_Non-Interference_Control.md' ) && array( '00', 'Control (the root)' ) === blts_nb_code( '00_Control.md' ) && null === blts_nb_code( 'manifest.txt' ) );
$nb = blts_nb_parse( "---\ntitle: Cost and Value Model\nversion: v1.1.2\nstatus: canonical\n---\n\nNBBF 06\nintro line\n\n=====\nGOVERNING AUTHORITY\n=====\n\nThis CONTROL SHALL NOT:\n\n• Override CONTROL 00\n• Override another\n  CONTROL\n\n=====\nAUTHORITATIVE HOME\n=====\n\nThis CONTROL answers:\n\nWHAT COST AND VALUE ARE MEASURED?\n" );
check( 'nbbf: front matter, question and sections', 'Cost and Value Model' === $nb[0]['title'] && 'v1.1.2' === $nb[0]['version'] && 'WHAT COST AND VALUE ARE MEASURED?' === $nb[0]['question'] && 3 === count( $nb[1] ) && 'Governing Authority' === $nb[1][1]['title'] && 'NBBF 06.1. Purpose' === blts_nb_parse( "=====\nNBBF 06.1. PURPOSE\n=====\n\ntext" )[1][0]['title'] );
check( 'nbbf: bullets become a list, wrapped lines join, text is escaped', false !== strpos( $nb[1][1]['html'], '<li>Override another CONTROL</li>' ) && false === strpos( blts_nb_parse( "<b>x</b>" )[1][0]['html'], '<b>' ) );
$ws = blts_wa_sort( array( array( 'k' => 'a', 'need' => 2 ), array( 'k' => 'b', 'need' => 0, 'filled' => true ), array( 'k' => 'c', 'need' => 9 ) ) );
check( 'wantads: unfilled first, most needed first', 'c' === $ws[0]['k'] && 'a' === $ws[1]['k'] && 'b' === $ws[2]['k'] );

// 0.77.0 AGCL point pages and post audit
check( 'agcl: ten points, Point 5 has three parts', 10 === count( blts_ag_points() ) && 3 === count( blts_ag_points()['point-05-hamilton-power-of-72-sinking-fund'][2] ) && 10 === count( blts_pa_pillars() ) );
$pa = blts_pa_checks( array( 'cats' => array( 'uncategorized' ), 'excerpt' => 'Watch https://youtu.be/x', 'thumb' => false, 'tags' => array() ) );
check( 'audit: no topic, link in excerpt, no image, no place tag', 4 === count( $pa ) && 'fix' === $pa[0][0] && false !== strpos( $pa[0][1], 'No topic' ) );
check( 'audit: a good post passes (topic category, no pillar box needed)', array() === blts_pa_checks( array( 'cats' => array( 'essay', 'taxation-revenue-architecture' ), 'excerpt' => 'Plain words.', 'thumb' => true, 'tags' => array( 'kansas' ) ) ) );
check( 'topics: several topics listed in order', array( 3, 4 ) === blts_pa_topics( array( 'property-rights-ownership', 'essay', 'taxation-revenue-architecture' ) ) && array() === blts_pa_topics( array( 'essay' ) ) && 10 === count( blts_pa_topic_map() ) );

// 0.77.3 approved topic list
check( 'topic list: 87 posts, every value a real topic', 87 === count( blts_pa_topic_plan() ) && ! array_diff( array_unique( blts_pa_topic_plan() ), range( 1, 10 ) ) && 'culture-church-moral-order' === blts_pa_topic_slug( 9 ) && '' === blts_pa_topic_slug( 11 ) );
// 0.78.0 footer
$ftc = blts_ft_cols();
check( 'footer: four columns, ten topics, soon links have no path', array( 'The Plan', 'Topics', 'Take Part', 'About' ) === array_keys( $ftc ) && 10 === count( $ftc['Topics'] ) && '/category/topics/culture-church-moral-order/' === $ftc['Topics'][8][1] && '' === $ftc['Take Part'][3][1] && false === strpos( json_encode( $ftc ), 'github.io' ) );
// 0.78.1 Want Ads under Act
$war = blts_wa_act_rows( array( array( 'head' => 'WANTED: 5 watchers for KS-04', 'url' => 'u1', 'need' => 5 ), array( 'head' => 'WANTED: 0 watchers for X', 'url' => 'u2', 'need' => 0 ), array( 'head' => 'WANTED: a vote', 'url' => 'u3', 'filled' => true ) ) );
check( 'act panel: open ads only, WANTED dropped', array( array( '5 watchers for KS-04', 'u1' ) ) === $war );
// 0.80.0 registry
check( 'registry: district codes normalize', 'KS-04' === blts_reg_norm_cd( 'KS-4' ) && 'KS-04' === blts_reg_norm_cd( 'ks 04' ) && 'WY-AL' === blts_reg_norm_cd( 'WY-AL' ) && 'DE-AL' === blts_reg_norm_cd( 'DE-0' ) && '' === blts_reg_norm_cd( 'Kansas' ) );
$rt = blts_reg_tally( array( array( 'KS-4', true ), array( 'KS-04', false ), array( 'CA-41', false ), array( '', true ) ) );
check( 'registry: tally counts only rows with a district', 3 === $rt['reg'] && 1 === $rt['ver'] && array( 2, 1 ) === $rt['states']['KS'] && array( 2, 1 ) === $rt['districts']['KS-04'] && 2 === count( $rt['districts'] ) );
check( 'registry: want ad line', 'WANTED: a vote on H.R. 25 (FairTax). 1,204 Registered, 311 Verified.' === blts_reg_wanted( blts_reg_defs()['hr25'], 1204, 311 ) );
// 0.81.0 campaigns
check( 'campaigns: five, numbered 1 to 5, each with a status', 5 === count( blts_cp_defs() ) && array( 1, 2, 3, 4, 5 ) === array_values( array_map( function ( $c ) { return $c['n']; }, blts_cp_defs() ) ) && ! array_diff( array_unique( array_column( blts_cp_defs(), 'status' ) ), array( 'ok', 'wait' ) ) );
list( $cl, $ck ) = blts_cp_costs( 500 );
check( 'campaigns: 500 pieces of postage = $130, printing pending', 130.0 === $ck && null === $cl[1][1] && 3 === count( $cl ) );
check( 'campaigns: tally drops unknown ids', 2 === blts_cp_tally( array( 'r72', 'r72', 'nope', 'agcl-10-points' ) )['r72'] && 0 === blts_cp_tally( array() )['in-the-way'] );
// 0.81.1 card backs
defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../blueprint-liberty-team-sync/includes/campaign-qr.php';
check( 'campaigns: every campaign has a back heading and a QR for its own address', ! array_diff_key( blts_cp_defs(), blts_cp_qr_data() ) && ! array_filter( blts_cp_defs(), function ( $c ) { return empty( $c['back'] ); } ) && 'https://blueprintliberty.com/registry/hr25/' === blts_cp_qr_data()['six-bars-hr25'][0] && 'https://blueprintliberty.com/agcl/' === blts_cp_qr_data()['agcl-10-points'][0] );
// 0.81.2 control tiles
$cc = blts_cp_control_counts( blts_cp_defs()['six-bars-hr25']['controls'] );
check( 'campaigns: H.R. 25 against 14 controls = 3 met, 4 partly, 7 not addressed', 14 === count( blts_cp_defs()['six-bars-hr25']['controls'] ) && array( 'strong' => 3, 'partial' => 4, 'silent' => 7 ) === $cc );
// 0.82.0 situation feed
$sfd = array( array( 'id' => 'team-america-ks-04-longbow', 'human' => 'Longbow', 'status' => 'active', 'target' => array( 'office' => 'ks-04' ) ), array( 'id' => 'team-america-ks-sen-c3-other', 'human' => 'Other', 'status' => 'active', 'target' => array( 'office' => 'ks-sen-c3' ) ) );
$sfr = array( '2026-12-21-team-america-ks-04-longbow.json', '2026-12-28-team-america-ks-04-longbow.json', 'README.md' );
$sf  = blts_sf_robots( $sfd, $sfr, 'longbow', '2027-01-01' );
check( 'situation: Longbow has one robot, last report 2026-12-28, active (this week is Dec 28)', 1 === count( $sf ) && '2026-12-28' === $sf[0]['last'] && true === $sf[0]['active'] && 'ks-04' === $sf[0]['office'] );
$sf2 = blts_sf_robots( $sfd, $sfr, 'longbow', '2027-01-20' );
check( 'situation: a report three weeks old is not active', false === $sf2[0]['active'] );
$sh = blts_sf_share( 'https://blueprintliberty.com/a-post/', 'A & B' );
check( 'situation: share links encode the post link and title', false !== strpos( $sh['x'], 'text=A%20%26%20B' ) && false !== strpos( $sh['facebook'], 'u=https%3A%2F%2Fblueprintliberty.com%2Fa-post%2F' ) );
check( 'situation: call sign check', blts_sf_cs_ok( 'Longbow' ) && ! blts_sf_cs_ok( 'a/b' ) && ! blts_sf_cs_ok( 'x' ) );
// 0.82.3 robot cadence on the report body
check( 'watch report: body carries Weekly by default and Daily when picked', false !== strpos( blts_wr_body( $wr, 'Longbow', 'Claude', '' ), "### How often your robot runs\n\nWeekly" ) && false !== strpos( blts_wr_body( array_merge( $wr, array( 'cadence' => 'Daily' ) ), 'Longbow', 'Claude', '' ), "### How often your robot runs\n\nDaily" ) );
// 0.82.4 portrait from the site
check( 'portrait: an official bioguide image passes; a page or outside link does not', array() === blts_ou_photo_problems( 'https://bioguide.congress.gov/photo/b5efc7640cba665500941cd68225a75b.jpg' ) && blts_ou_photo_problems( 'https://bioguide.congress.gov/search/bio/M000934' ) && blts_ou_photo_problems( 'https://example.com/a.jpg' ) && blts_ou_photo_problems( 'http://bioguide.congress.gov/photo/a.jpg' ) );
$oub = blts_ou_photo_body( 'ks-sen-c3', 'https://bioguide.congress.gov/photo/x.jpg', 'https://bioguide.congress.gov/search/bio/M000934', 'Longbow', '', 'jhodges07' );
check( 'portrait: body matches the Office update form', false !== strpos( $oub, "### What to update\n\nOfficial portrait" ) && false !== strpos( $oub, "### Your team\n\n_No response_" ) && false !== strpos( $oub, "GitHub login: jhodges07" ) );
// 0.83.1 site verify
$oup = blts_ou_parse( $oub );
check( 'portrait: parse the filed body back (seat, value, call sign, login)', 'ks-sen-c3' === $oup['seat'] && 'Official portrait' === $oup['what'] && 'https://bioguide.congress.gov/photo/x.jpg' === $oup['value'] && 'Longbow' === $oup['callsign'] && 'jhodges07' === $oup['login'] );
check( 'portrait: verify comment names the checker', 0 === strpos( blts_ou_verify_body( 'NewGuy', '' ), "/verify\n\nVerified on BlueprintLiberty.com by NewGuy.\nGitHub login: none" ) );
// 0.83.3 tidy pasted items
$wrap = "2026-12-31 | Moran's office announced that the President signed the ROTOR Act, an\naviation safety bill. |\nhttps://www.moran.senate.gov/newsroom/press-releases/signed-into-law-the-\nrotor-act/\n| watch\n2026-12-30 | Second item. | https://www.moran.senate.gov/a/ | watch\nSummary: No FairTax change.";
$nw   = blts_wr_norm_items( $wrap );
check( 'watch report: wrapped items are joined, the Summary line is dropped, and they pass', 2 === count( explode( "\n", $nw ) ) && false !== strpos( $nw, 'an aviation safety bill. | https://www.moran.senate.gov/newsroom/press-releases/signed-into-law-the-rotor-act/ | watch' ) && array() === blts_wr_problems( array( 'office' => 'ks-sen-c3', 'date' => '2027-01-01', 'summary' => 'No FairTax change.', 'items' => $nw ) ) );
$whole = "Office ID: ks-sen-c3\nReport date: 2027-01-01\nItems:\n2026-12-30 | Second item. | https://www.moran.senate.gov/a/ | watch\nSummary: No FairTax change. Office announced three bills and two\nKansas funding items.";
check( 'watch report: a whole pasted box keeps only the items (summary and its wrap left out)', "2026-12-30 | Second item. | https://www.moran.senate.gov/a/ | watch" === blts_wr_norm_items( $whole ) );
// 0.83.5 my reports this week
check( 'watch to-do: filed this week counts; last week does not', blts_wr_week_done( array( 'ks-sen-c3|2027-01-01' ), 'ks-sen-c3', '2027-01-01' ) && ! blts_wr_week_done( array( 'ks-sen-c3|2026-12-24' ), 'ks-sen-c3', '2027-01-01' ) && ! blts_wr_week_done( array( 'ks-sen-c3|2027-01-01' ), 'ks-04', '2027-01-01' ) );
// 0.84.0 H.R. 25 board
$cl = array( array( 'name' => 'New', 'bioguide' => 'N000001', 'date' => '2026-12-28' ), array( 'name' => 'Old', 'bioguide' => 'O000001', 'date' => '2025-03-01' ), array( 'name' => 'Gone', 'bioguide' => 'G000001', 'date' => '2026-12-30', 'withdrawn' => '2026-12-31' ) );
check( 'hr25 board: new cosponsors in 14 days, withdrawn left out', array( 'New' ) === array_column( blts_hb_new( $cl, '2027-01-01', 14 ), 'name' ) );
$hd = array( 'sponsor_bioguide' => 'S000001', 'introduced' => '2025-01-03', 'cosponsor_list' => $cl );
check( 'hr25 board: sponsor, cosponsor, withdrawn, not yet', array( 'sponsor', '2025-01-03' ) === blts_hb_stand( $hd, 's000001' ) && array( 'cosponsor', '2025-03-01' ) === blts_hb_stand( $hd, 'O000001' ) && array( 'withdrawn', '2026-12-31' ) === blts_hb_stand( $hd, 'G000001' ) && array( 'no', '' ) === blts_hb_stand( $hd, 'E000298' ) );
// 0.85.0 bill pages
check( 'bills: numbers normalize', 'HB2001' === blts_bl_norm_no( 'hb 2001' ) && 'SB5' === blts_bl_norm_no( 'SB-5' ) && '' === blts_bl_norm_no( 'hello' ) );
check( 'bills: status kinds', 'law' === blts_bl_kind( 'Approved by Governor' ) && 'law' === blts_bl_kind( 'Vetoes Overridden' ) && 'vetoed' === blts_bl_kind( 'Vetoed' ) && 'dead' === blts_bl_kind( 'Dead / Failed' ) && 'moving' === blts_bl_kind( 'Introduced' ) );
$bb = array( array( 'bill' => 'HB2001', 'title' => 'Property tax notices', 'status' => 'Dead / Failed', 'last_action_date' => '2026-04-10' ), array( 'bill' => 'SB5', 'title' => 'Sales tax', 'status' => 'Approved by Governor', 'last_action_date' => '2026-05-01' ) );
check( 'bills: search by number, words, status; newest first', array( 'HB2001' ) === array_column( blts_bl_filter( $bb, 'hb 2001' ), 'bill' ) && array( 'HB2001' ) === array_column( blts_bl_filter( $bb, 'property' ), 'bill' ) && array( 'SB5' ) === array_column( blts_bl_filter( $bb, '', 'law' ), 'bill' ) && array( 'SB5', 'HB2001' ) === array_column( blts_bl_filter( $bb ), 'bill' ) );
check( 'bills: member update rules', '' === blts_bl_note_problem( 'Hearing moved to Tuesday at 9.', 'https://www.kslegislature.gov/li/x' ) && '' !== blts_bl_note_problem( 'short', '' ) && '' !== blts_bl_note_problem( 'Hearing moved to Tuesday at 9.', 'http://kslegislature.gov/x' ) && '' !== blts_bl_note_problem( 'Hearing moved to Tuesday at 9.', 'https://news.example.com/x' ) );
// 0.85.1 bill ratings
$pr = blts_bl_agcl_prompt( array( 'bill' => 'HB2001', 'title' => 'T', 'text_url' => 'https://www.kslegislature.gov/api/v1/files/?apn=a.pdf', 'link' => 'https://www.kslegislature.gov/li/x/' ) );
check( 'ratings: prompt starts /AGCL, has the text link and all six bars', 0 === strpos( $pr, '/AGCL Rate Kansas bill HB2001' ) && false !== strpos( $pr, 'apn=a.pdf' ) && false !== strpos( $pr, 'Taxpayer Telemetry' ) && false === strpos( $pr, '&' ) );
check( 'ratings: six picks and a summary', '' === blts_bl_rating_problem( array( '1', '0', '-1', '0', '0', '1' ), 'Cuts a fee; no other change.' ) && '' !== blts_bl_rating_problem( array( '1', '0', '', '0', '0', '1' ), 'Cuts a fee; no other change.' ) && '' !== blts_bl_rating_problem( array( '1', '0', '0', '0', '0' ), 'Cuts a fee; no other change.' ) && '' !== blts_bl_rating_problem( array( '1', '0', '2', '0', '0', '1' ), 'Cuts a fee; no other change.' ) && '' !== blts_bl_rating_problem( array( '1', '0', '0', '0', '0', '1' ), 'short' ) );
// 0.85.2 dead bills
check( 'dead bills: introduced in an ended session counts as dead; this session does not', 'dead' === blts_bl_kind_now( 'Introduced', 'b2025_26', 2027 ) && 'moving' === blts_bl_kind_now( 'Introduced', 'b2025_26', 2026 ) && 'moving' === blts_bl_kind_now( 'Introduced', 'b2027_28', 2027 ) && 'law' === blts_bl_kind_now( 'Approved by Governor', 'b2025_26', 2027 ) );
check( 'dead bills: not rated unless overridden', ! blts_bl_can_rate( 'dead', false ) && blts_bl_can_rate( 'dead', true ) && blts_bl_can_rate( 'moving', false ) );
check( 'dead bills: long sponsor lists shortened', 'A; B and 2 more' === blts_bl_short_list( 'A; B; C; D', 2 ) && 'A; B' === blts_bl_short_list( 'A; B', 6 ) );
exit( $fail ? 1 : 0 );
