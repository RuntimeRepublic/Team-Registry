<?php
/**
 * Weekly plan box (0.32.0, claude/Weekly-Plan-Box-Brainstorm.md, James 2026-12-27).
 *
 * "5 or more items you plan this week to defend liberty and increase your spending power", on the member's own
 * profile under the icon bar. The member's AI writes the plan in a simple list; the member pastes it here and ticks
 * items done. Private to the member (stored on their account); tabs for past weeks; "Letters answered" at the bottom.
 * Letter photos never leave the member's computer: the browser makes a fingerprint (SHA-256) of the front and back,
 * and only the fingerprints and the facts (office, issue, dates) are saved.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_PLAN_META    = 'blts_plans';    // week Sunday => items
const BLTS_LETTERS_META = 'blts_letters';  // logged letters

function blts_plan_all( $uid ) {
	$p = get_user_meta( (int) $uid, BLTS_PLAN_META, true );
	return is_array( $p ) ? $p : array();
}

function blts_letters_all( $uid ) {
	$l = get_user_meta( (int) $uid, BLTS_LETTERS_META, true );
	return is_array( $l ) ? $l : array();
}

function blts_plan_back() {
	return ( wp_get_referer() ? wp_get_referer() : home_url( '/' ) ) . '#blts-plan';
}

/* ---------- Saving (form posts; signed-in member, own data only) ---------- */

add_action( 'admin_post_blts_plan', function () {
	$uid = get_current_user_id();
	check_admin_referer( 'blts_plan' );
	$do  = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	$all = blts_plan_all( $uid );
	if ( 'paste' === $do ) {
		$weeks = blts_plan_parse( (string) wp_unslash( $_POST['plan'] ?? '' ), blts_today() );
		$mode  = sanitize_key( wp_unslash( $_POST['mode'] ?? 'replace' ) );
		foreach ( $weeks as $wk => $items ) {
			$all[ $wk ] = 'add' === $mode ? array_merge( (array) ( $all[ $wk ] ?? array() ), $items ) : $items;
			$all[ $wk ] = array_slice( $all[ $wk ], 0, 40 );
		}
	} elseif ( 'status' === $do ) {
		$wk = sanitize_text_field( wp_unslash( $_POST['week'] ?? '' ) );
		$i  = (int) ( $_POST['i'] ?? -1 );
		$st = sanitize_key( wp_unslash( $_POST['st'] ?? '' ) );
		if ( isset( $all[ $wk ][ $i ] ) && in_array( $st, array( 'planned', 'done', 'dropped' ), true ) ) {
			$all[ $wk ][ $i ]['status'] = $st;
		}
	} elseif ( 'clear' === $do ) {
		unset( $all[ sanitize_text_field( wp_unslash( $_POST['week'] ?? '' ) ) ] );
	}
	krsort( $all );
	update_user_meta( $uid, BLTS_PLAN_META, array_slice( $all, 0, 104, true ) ); // two years of weeks
	wp_safe_redirect( blts_plan_back() );
	exit;
} );

add_action( 'admin_post_blts_letter_log', function () {
	$uid = get_current_user_id();
	check_admin_referer( 'blts_letter_log' );
	$date = function ( $k ) {
		$v = sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
	};
	$hash = function ( $k ) {
		$v = strtolower( sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) ) );
		return preg_match( '/^[a-f0-9]{64}$/', $v ) ? $v : '';
	};
	$all = blts_letters_all( $uid );
	if ( 'delete' === sanitize_key( wp_unslash( $_POST['do'] ?? '' ) ) ) {
		unset( $all[ (int) ( $_POST['i'] ?? -1 ) ] );
		$all = array_values( $all );
	} else {
		$office = substr( sanitize_text_field( wp_unslash( $_POST['office'] ?? '' ) ), 0, 80 );
		$issue  = substr( sanitize_text_field( wp_unslash( $_POST['issue'] ?? '' ) ), 0, 120 );
		if ( '' !== $office && '' !== $issue ) {
			array_unshift( $all, array(
				'office'   => $office,
				'issue'    => $issue,
				'sent'     => $date( 'sent' ),
				'answered' => $date( 'answered' ),
				'front'    => $hash( 'front' ),
				'back'     => $hash( 'back' ),
				'logged'   => blts_today(),
			) );
		}
	}
	update_user_meta( $uid, BLTS_LETTERS_META, array_slice( $all, 0, 500 ) );
	wp_safe_redirect( blts_plan_back() );
	exit;
} );

/* ---------- The box ---------- */

function blts_plan_form_open( $action ) {
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">'
		. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false );
}

function blts_plan_week_label( $sunday ) {
	$end = blts_add_days( $sunday, 6 );
	return wp_date( 'M j', strtotime( $sunday . ' 12:00:00' ) ) . ' – ' . wp_date( 'M j', strtotime( $end . ' 12:00:00' ) );
}

function blts_plan_mark( $status ) {
	if ( 'done' === $status ) {
		return blts_mark( true );
	}
	if ( 'dropped' === $status ) {
		return '<svg class="blts-mk" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" stroke="#e8edf7" stroke-width="2" stroke-linecap="round"/></svg>';
	}
	return blts_mark( false );
}

function blts_plan_html( $uid ) {
	$all   = blts_plan_all( $uid );
	$now   = blts_week_sunday( blts_today() );
	$weeks = array_keys( $all );
	if ( ! in_array( $now, $weeks, true ) ) {
		$weeks[] = $now;
	}
	// This week first, then later weeks (soonest first), then past weeks (newest first).
	$later = array_filter( $weeks, function ( $w ) use ( $now ) { return $w > $now; } );
	$past  = array_filter( $weeks, function ( $w ) use ( $now ) { return $w < $now; } );
	sort( $later );
	rsort( $past );
	$weeks = array_merge( array( $now ), $later, $past );
	$kinds = blts_plan_kinds();
	$h  = '<section id="blts-plan" class="blts-plan"><h3>5 or more items you plan this week to defend liberty and increase your spending power</h3>';
	// Tabs: future and this week first, then past weeks.
	$h .= '<div class="blts-plan-tabs" role="tablist">';
	foreach ( $weeks as $wk ) {
		$lab = $wk === $now ? 'This week' : ( $wk === blts_add_days( $now, -7 ) ? 'Last week' : ( $wk > $now ? 'Week of ' . blts_plan_week_label( $wk ) : blts_plan_week_label( $wk ) ) );
		$h  .= '<button type="button" role="tab" data-wk="' . esc_attr( $wk ) . '" aria-selected="' . ( $wk === $now ? 'true' : 'false' ) . '">' . esc_html( $lab ) . '</button>';
	}
	$h .= '</div>';
	foreach ( $weeks as $wk ) {
		$items = (array) ( $all[ $wk ] ?? array() );
		list( $n, $d ) = blts_plan_counts( $items );
		$h .= '<div class="blts-plan-week" data-wk="' . esc_attr( $wk ) . '"' . ( $wk === $now ? '' : ' hidden' ) . '>'
			. '<p class="blts-plan-n"><b>' . esc_html( blts_plan_week_label( $wk ) ) . '</b> · ' . (int) $d . ' of ' . (int) $n . ' done' . ( $n < 5 ? ' · <span>Plan at least 5</span>' : '' ) . '</p>';
		if ( ! $items ) {
			$h .= '<p class="muted">Nothing planned for this week yet. Ask your AI to plan 5 or more items with you, then paste them below.</p>';
		} else {
			$h .= '<ol class="blts-plan-items">';
			foreach ( $items as $i => $it ) {
				$next = 'planned' === $it['status'] ? 'done' : ( 'done' === $it['status'] ? 'dropped' : 'planned' );
				$word = array( 'done' => 'Mark done', 'dropped' => 'Drop it', 'planned' => 'Back to planned' );
				$h   .= '<li class="is-' . esc_attr( $it['status'] ) . '">'
					. blts_plan_form_open( 'blts_plan' ) . '<input type="hidden" name="do" value="status"><input type="hidden" name="week" value="' . esc_attr( $wk ) . '"><input type="hidden" name="i" value="' . (int) $i . '"><input type="hidden" name="st" value="' . esc_attr( $next ) . '">'
					. '<button type="submit" class="blts-plan-tick" title="' . esc_attr( $word[ $next ] ) . '" aria-label="' . esc_attr( $word[ $next ] . ': ' . $it['text'] ) . '">' . blts_plan_mark( $it['status'] ) . '</button></form> '
					. blts_plan_do_panel( $it, $wk, $now, $kinds ) . '</li>';
			}
			$h .= '</ol>';
		}
		$h .= '</div>';
	}
	// Paste box and the AI prompt.
	$prompt = 'Help me plan 5 or more items this week to defend liberty and increase my spending power: letters to my officials, team tasks, lessons, county maps, or steps with my own money. Use the AGCL, NBBF and NBEF control documents at github.com/RuntimeRepublic and the letter rules at github.com/RuntimeRepublic/Team-America/tree/main/letters. Give me the plan as a list I can paste, one item per line, like this:' . "\n"
		. '## Week of 2026-12-27' . "\n" . '- [ ] Letter: Rep. Estes, cosponsor the FairTax | https://link-if-any' . "\n" . '- [ ] Team task: second-check a teammate\'s post' . "\n" . '- [ ] Spending power: track every receipt this week' . "\n"
		. 'Kinds: Letter, Team task, Learn, County map, Spending power, Other. Use [x] for done and [-] for dropped. Add a new "## Week of" line for each later week.';
	$h .= '<details class="blts-plan-edit"><summary>Add or replace your plan (paste from your AI)</summary>'
		. blts_prompt_box_text( $prompt, 'Step 1: copy this into your AI (Claude, ChatGPT or Grok) and plan with it' )
		. blts_plan_form_open( 'blts_plan' ) . '<input type="hidden" name="do" value="paste">'
		. '<p><label for="blts-plan-text"><b>Step 2: paste the list your AI gave you</b></label><br><textarea id="blts-plan-text" name="plan" rows="8" style="width:100%" placeholder="## Week of ' . esc_attr( $now ) . "\n- [ ] Letter: …\"></textarea></p>"
		. '<p><label><input type="radio" name="mode" value="replace" checked> Replace those weeks</label> <label><input type="radio" name="mode" value="add"> Add to those weeks</label></p>'
		. '<p><button type="submit" class="button">Save my plan</button> <span class="muted">Only you can see your plan.</span></p></form></details>';
	$h .= blts_letters_html( $uid ) . '</section>';
	return $h;
}

/**
 * 0.33.0 (James 2026-12-27): click an item to open "Do this now": breadcrumb, a starter prompt already filled in for
 * this item, the steps for its kind, the link, and Log this letter (opens the log form already filled in).
 */
function blts_plan_do_panel( $it, $wk, $now, $kinds ) {
	$it    = blts_plan_fill( $it ); // saved items from before 0.33.0 have no office field
	$kind  = $kinds[ $it['kind'] ] ?? 'Other';
	$week  = $wk === $now ? 'This week' : 'Week of ' . blts_plan_week_label( $wk );
	$label = '' !== ( $it['office'] ?? '' ) ? $it['office'] . ( '' !== ( $it['card'] ?? '' ) ? ' (' . $it['card'] . ')' : '' ) : $it['text'];
	$h  = '<details class="blts-do"><summary><span class="blts-plan-kind">' . esc_html( $kind ) . '</span> ' . esc_html( $it['text'] )
		. ( 'dropped' === $it['status'] ? ' <em>(dropped)</em>' : '' ) . ' <span class="blts-do-open">Do this now ›</span></summary>';
	$h .= '<div class="blts-do-body"><p class="blts-crumb">My plan › ' . esc_html( $week ) . ' › ' . esc_html( $kind ) . ' › ' . esc_html( $label ) . '</p>';
	if ( 'letter' === $it['kind'] && '' === ( $it['office'] ?? '' ) ) {
		$h .= '<p class="blts-warn">&#9888; <b>No office on this line.</b> The prompt will make your AI ask you who it goes to. To fix the line, start it with the office and a comma, for example: <code>Letter: President Trump, Enforce the NBBF | card=LTR-0006</code></p>';
	}
	$h .= blts_prompt_box_text( blts_plan_prompt( $it ), 'Starter prompt for this ' . strtolower( $kind ) . ': copy it into your AI (Claude, ChatGPT or Grok)' );
	if ( 'letter' === $it['kind'] ) {
		$h .= blts_prompt_box_text( blts_plan_check_prompt( $it ), 'Check before you print: when your AI has written the letter, copy this into your AI, paste the letter under it, and fix anything it lists until it says PASS' );
	}
	$h .= '<p><b>Steps</b></p><ol class="blts-do-steps">';
	foreach ( blts_plan_steps( $it['kind'] ) as $st ) {
		$h .= '<li>' . esc_html( $st ) . '</li>';
	}
	$h .= '</ol>';
	if ( ! empty( $it['due'] ) ) {
		$h .= '<p class="muted">Reply asked for by ' . esc_html( $it['due'] ) . '.</p>';
	}
	if ( ! empty( $it['link'] ) ) {
		$h .= '<p><a href="' . esc_url( $it['link'] ) . '" target="_blank" rel="noopener">Open the link for this item</a></p>';
	}
	if ( 'letter' === $it['kind'] ) {
		$issue = blts_plan_issue( $it );
		$h    .= '<p><button type="button" class="button blts-do-log" data-office="' . esc_attr( $it['office'] ?? '' ) . '" data-issue="' . esc_attr( $issue ) . '">Log this letter</button> <span class="muted">After you mail it (and again when it\'s answered).</span></p>';
	}
	return $h . '</div></details>';
}

/** Copy box with fixed text (like blts_prompt_box, without a repo file). */
function blts_prompt_box_text( $text, $label ) {
	$id = 'blts-pb-' . substr( md5( $text ), 0, 8 );
	return '<div class="blts-pbox"><p class="muted">' . esc_html( $label ) . '</p><textarea id="' . esc_attr( $id ) . '" readonly rows="6" style="width:100%">' . esc_textarea( $text ) . '</textarea>'
		. '<button type="button" class="button" onclick="var t=document.getElementById(\'' . esc_js( $id ) . '\');t.select();navigator.clipboard&&navigator.clipboard.writeText(t.value);this.textContent=\'Copied\'">Copy</button></div>';
}

/** Letters answered (and logged), with the photo fingerprints. */
function blts_letters_html( $uid ) {
	$all = blts_letters_all( $uid );
	$h   = '<h4>Letters answered</h4>';
	$ans = array_filter( $all, function ( $l ) {
		return '' !== $l['answered'];
	} );
	if ( $ans ) {
		$h .= '<div style="overflow-x:auto"><table class="blts-steps" style="width:100%;font-size:13px"><tr><th>Office</th><th>Issue</th><th>Sent</th><th>Answered</th><th>Days</th><th>Photo fingerprints</th></tr>';
		foreach ( $ans as $l ) {
			$days = ( $l['sent'] && $l['answered'] ) ? (int) round( ( strtotime( $l['answered'] ) - strtotime( $l['sent'] ) ) / 86400 ) : '';
			$fp   = trim( ( $l['front'] ? 'front ' . substr( $l['front'], 0, 12 ) . '…' : '' ) . ( $l['back'] ? ' · back ' . substr( $l['back'], 0, 12 ) . '…' : '' ) );
			$h   .= '<tr><td>' . esc_html( $l['office'] ) . '</td><td>' . esc_html( $l['issue'] ) . '</td><td>' . esc_html( $l['sent'] ) . '</td><td>' . esc_html( $l['answered'] ) . '</td><td>' . esc_html( (string) $days ) . '</td><td title="' . esc_attr( $l['front'] . ' ' . $l['back'] ) . '">' . esc_html( $fp ) . '</td></tr>';
		}
		$h .= '</table></div>';
	} else {
		$h .= '<p class="muted">No answers logged yet.</p>';
	}
	$waiting = count( $all ) - count( $ans );
	if ( $waiting ) {
		$h .= '<p class="muted">' . (int) $waiting . ' letter' . ( 1 === $waiting ? '' : 's' ) . ' sent and waiting for an answer.</p>';
	}
	// Log a letter: photos are fingerprinted in the browser; the files themselves are never sent.
	$h .= '<details class="blts-plan-edit"><summary>Log a letter (sent or answered)</summary>'
		. blts_plan_form_open( 'blts_letter_log' ) . '<input type="hidden" name="do" value="add"><input type="hidden" name="front" class="blts-fp-front"><input type="hidden" name="back" class="blts-fp-back">'
		. '<p><label>Office <input type="text" name="office" required maxlength="80" placeholder="Rep. Ron Estes (KS-4)"></label></p>'
		. '<p><label>Issue <input type="text" name="issue" required maxlength="120" placeholder="LTR-0001 Audit the Social Security liability"></label></p>'
		. '<p><label>Date sent <input type="date" name="sent"></label> <label>Date answered <input type="date" name="answered"></label></p>'
		. '<p><label>Photo of the front <input type="file" accept="image/*" class="blts-fp-file" data-into="front"></label><br>'
		. '<label>Photo of the back <input type="file" accept="image/*" class="blts-fp-file" data-into="back"></label></p>'
		. '<p class="muted">Your photos stay on your computer or phone. Your browser makes a fingerprint of each one and only the fingerprints are saved, so you can later prove the photo is the one you logged. Keep the photos.</p>'
		. '<p class="blts-fp-say muted"></p><p><button type="submit" class="button">Save letter</button></p></form></details>';
	return $h;
}

function blts_plan_css() {
	return '<style>'
		. '.blts-plan{background:#1b2a4a;border:2px solid #D4A017;border-radius:12px;padding:14px 16px;margin:12px 0;color:#fff}'
		. '.blts-plan h3{color:#D4A017;margin:0 0 8px;font-size:18px}.blts-plan h4{color:#D4A017;margin:16px 0 6px}'
		. '.blts-plan-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 8px}.blts-plan .blts-plan-tabs button{background:#0f1a33!important;border:1px solid #D4A017!important;color:#fff!important;border-radius:16px;padding:3px 10px;font-size:12px;cursor:pointer;box-shadow:none}'
		. '.blts-plan .blts-plan-tabs button[aria-selected=true]{background:#D4A017!important;color:#1B2A4A!important;font-weight:700}'
		. '.blts-plan-n span{color:#D4A017;font-weight:700}.blts-plan-items{list-style:none;padding:0;margin:0}.blts-plan-items li{padding:6px 0;border-top:1px solid rgba(255,255,255,.12)}'
		. '.blts-plan-items li.is-dropped{opacity:.6}.blts-plan-items li.is-done{opacity:.9}'
		. '.blts-plan .blts-plan-tick{background:transparent!important;border:0!important;box-shadow:none!important;padding:0 6px 0 0!important;min-height:0;line-height:1;cursor:pointer;vertical-align:middle}'
		. '.blts-plan-kind{display:inline-block;font-size:11px;border:1px solid rgba(212,160,23,.6);border-radius:10px;padding:0 6px;margin-right:4px}'
		. '.blts-plan-edit{margin:10px 0}.blts-plan-edit summary{cursor:pointer;color:#D4A017;font-weight:600}.blts-plan input[type=text]{width:100%;max-width:420px}'
		. '.blts-plan textarea{background:#0f1a33;color:#fff;border:1px solid #8a97b3;border-radius:6px}'
		. '.blts-do{display:inline;}.blts-do summary{display:inline;cursor:pointer;list-style:none}.blts-do summary::-webkit-details-marker{display:none}'
		. '.blts-do-open{font-size:12px;color:#D4A017;margin-left:6px;white-space:nowrap}.blts-do[open] .blts-do-open{opacity:.6}'
		. '.blts-do-body{margin:8px 0 6px 26px;padding:10px;border-left:2px solid #D4A017;background:#0f1a33;border-radius:0 8px 8px 0}'
		. '.blts-warn{border:1px dashed #D4A017;padding:6px 8px;border-radius:6px}.blts-crumb{font-size:12px;opacity:.85;margin:0 0 6px}.blts-do-steps{margin:4px 0 8px 18px}'
		. '.blts-plan th,.blts-plan td{text-align:left;padding:4px 6px;border-bottom:1px solid rgba(255,255,255,.15);vertical-align:top}'
		. '</style>';
}

// On the member's own profile, right under the icon bar.
add_action( 'bp_before_member_home_content', function () {
	if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() ) {
		return;
	}
	echo blts_plan_css() . blts_plan_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
	?>
	<script>
	(function () {
		function place() {
			var plan = document.getElementById('blts-plan'), top = document.getElementById('blts-ptop');
			if (plan && top && top.parentNode) { top.parentNode.insertBefore(plan, top.nextSibling); }
		}
		if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', place); } else { place(); }
		document.querySelectorAll('.blts-plan-tabs button').forEach(function (b) {
			b.addEventListener('click', function () {
				document.querySelectorAll('.blts-plan-tabs button').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
				document.querySelectorAll('.blts-plan-week').forEach(function (w) { w.hidden = w.dataset.wk !== b.dataset.wk; });
			});
		});
		// Log this letter: open the log form with the office and issue filled in.
		document.querySelectorAll('.blts-do-log').forEach(function (b) {
			b.addEventListener('click', function () {
				var forms = document.querySelectorAll('#blts-plan details.blts-plan-edit'), box = forms[forms.length - 1];
				if (!box) { return; }
				box.open = true;
				box.querySelector('input[name=office]').value = b.dataset.office || '';
				box.querySelector('input[name=issue]').value = b.dataset.issue || '';
				var sent = box.querySelector('input[name=sent]');
				if (sent && !sent.value) { sent.value = new Date().toISOString().slice(0, 10); }
				box.scrollIntoView({ block: 'center' });
			});
		});
		// Photo fingerprints, made on this computer; the files are never uploaded.
		document.querySelectorAll('.blts-fp-file').forEach(function (inp) {
			inp.addEventListener('change', function () {
				var f = inp.files && inp.files[0], form = inp.form, say = form.querySelector('.blts-fp-say');
				if (!f || !window.crypto || !crypto.subtle) { return; }
				f.arrayBuffer().then(function (buf) { return crypto.subtle.digest('SHA-256', buf); }).then(function (d) {
					var hex = Array.prototype.map.call(new Uint8Array(d), function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
					form.querySelector('.blts-fp-' + inp.dataset.into).value = hex;
					if (say) { say.textContent = 'Fingerprint of the ' + inp.dataset.into + ' photo: ' + hex.slice(0, 16) + '… (the photo itself stays here).'; }
				});
			});
		});
	})();
	</script>
	<?php
}, 15 );
