<?php
/**
 * 0.57.0 (James, 2026-12-30; claude/GitHub-Optional-Team-Tools-Brainstorm.md): the Drafts tab.
 *
 * Team members write and review essays, scripts, movie plans, letters and podcast scripts on the site.
 * The site files each draft in the TEAM'S OWN REPO: branch draft/<name>, file drafts/<type>/<name>.md,
 * and one pull request per draft. Every save is a commit (a version), and comments are pull request
 * comments, so private teams stay private and GitHub keeps the record.
 * Token: the GitHub App (0.58.0), or BLTS_DRAFTS_TOKEN in wp-config.php only (fine-grained; team repos; Contents and Pull requests
 * read/write). Never in a page or GitHub. Text only: media stays out of GitHub (links are fine).
 * Steps: Draft, Team review, Fact check, Team vote; merging the pull request on GitHub = Approved.
 * Publishing to BlueprintLiberty.com stays James's yes. Only the team's roster members (and site admins) see drafts.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BLTS_DRAFT_MAX = 100000; // characters

function blts_drafts_token() {
	if ( function_exists( 'blts_ghapp_token' ) && blts_ghapp_token() ) {
		return blts_ghapp_token(); // 0.58.0: the GitHub App
	}
	return defined( 'BLTS_DRAFTS_TOKEN' ) && '' !== (string) BLTS_DRAFTS_TOKEN && 'PASTE_TOKEN_HERE' !== (string) BLTS_DRAFTS_TOKEN ? (string) BLTS_DRAFTS_TOKEN : '';
}

function blts_drafts_api( $method, $path, $body = null ) {
	$headers = array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'BlueprintLiberty-TeamSync', 'Authorization' => 'Bearer ' . blts_drafts_token() );
	$args    = array( 'method' => $method, 'timeout' => 20, 'headers' => $headers );
	if ( null !== $body ) {
		$args['body']                     = wp_json_encode( $body );
		$args['headers']['Content-Type'] = 'application/json';
	}
	$res  = wp_remote_request( 'https://api.github.com' . $path, $args );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	$data = $code ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
	return array( 'code' => $code, 'data' => is_array( $data ) ? $data : null );
}

function blts_drafts_repo( $team ) {
	$repo = (string) ( $team['repo'] ?? '' );
	return preg_match( '#^RuntimeRepublic/[A-Za-z0-9._-]+$#', $repo ) ? $repo : '';
}

/** May this user see and write this team's drafts? Roster members, plus site admins. */
function blts_drafts_can( $uid, $slug ) {
	return (bool) $uid && ( user_can( $uid, 'manage_options' ) || ( function_exists( 'blts_vote_login_for' ) && blts_vote_login_for( $uid, $slug ) ) );
}

function blts_drafts_who( $uid ) {
	return function_exists( 'blts_label_callsign' ) ? (string) blts_label_callsign( $uid ) : 'Member';
}

/** The team's draft pull requests (open first, then the last few approved). Cached 5 minutes. */
function blts_team_drafts( $team, $fresh = false ) {
	$repo = blts_drafts_repo( $team );
	$key  = 'blts_drafts_' . md5( $repo );
	$c    = $fresh ? false : get_transient( $key );
	if ( is_array( $c ) ) {
		return $c;
	}
	$r   = blts_drafts_api( 'GET', '/repos/' . $repo . '/pulls?state=all&per_page=50&sort=updated&direction=desc' );
	$out = array( 'error' => 200 !== $r['code'], 'rows' => array() );
	foreach ( (array) ( $r['data'] ?? array() ) as $p ) {
		$ref = (string) ( $p['head']['ref'] ?? '' );
		if ( 0 !== strpos( $ref, 'draft/' ) ) {
			continue;
		}
		$merged = ! empty( $p['merged_at'] );
		if ( 'closed' === ( $p['state'] ?? '' ) && ! $merged ) {
			continue; // withdrawn
		}
		$out['rows'][] = array(
			'name'    => substr( $ref, 6 ),
			'title'   => (string) ( $p['title'] ?? '' ),
			'number'  => (int) $p['number'],
			'url'     => (string) ( $p['html_url'] ?? '' ),
			'merged'  => $merged,
			'updated' => substr( (string) ( $p['updated_at'] ?? '' ), 0, 10 ),
		);
	}
	set_transient( $key, $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

/** One draft: its file (parsed), the file's sha, its path, and its pull request. */
function blts_draft_get( $team, $name ) {
	$repo = blts_drafts_repo( $team );
	$name = blts_draft_slug( $name );
	foreach ( array( 'draft/' . $name, 'main' ) as $ref ) { // main: after an approved draft's branch is deleted
	foreach ( array_keys( blts_draft_types() ) as $type ) {
		$path = 'drafts/' . $type . '/' . $name . '.md';
		$r    = blts_drafts_api( 'GET', '/repos/' . $repo . '/contents/' . $path . '?ref=' . rawurlencode( $ref ) );
		if ( 200 === $r['code'] && isset( $r['data']['content'] ) ) {
			$d         = blts_draft_parse( base64_decode( (string) $r['data']['content'] ) );
			$d['sha']  = (string) $r['data']['sha'];
			$d['path'] = $path;
			$d['name'] = $name;
			$pr        = blts_drafts_api( 'GET', '/repos/' . $repo . '/pulls?state=all&head=' . rawurlencode( 'RuntimeRepublic:draft/' . $name ) );
			$d['pr']   = (array) ( $pr['data'][0] ?? array() );
			return $d;
		}
	}
	}
	return null;
}

function blts_drafts_url( $team, $name = '' ) {
	return home_url( '/groups/' . $team['slug'] . '/' ) . ( $name ? '?draft=' . rawurlencode( blts_draft_slug( $name ) ) : '' ) . '#drafts';
}

function blts_drafts_ai_prompts( $type ) {
	$p = array(
		'Tighten it'   => 'Tighten this draft. Keep my meaning and voice, cut repeated words, short sentences, plain language. Mark any claim that needs a source as UNVERIFIED. Draft:',
		'Fact-check it' => 'Fact-check this draft. List every factual claim, the official source that supports it (link), or UNVERIFIED if you cannot find one. Do not rewrite the draft. Draft:',
	);
	if ( 'essay' === $type ) {
		$p['Essay to video script'] = 'Turn this essay into a narrated video script of about 5 minutes: one section per slide, plain spoken language, numbers spelled out as words. Draft:';
	}
	if ( 'script' === $type ) {
		$p['Script to shot list'] = 'Turn this script into a shot list: one row per shot with what is on screen, the narration line, and the length in seconds. No real people without permission. Draft:';
	}
	return $p;
}

/** The Drafts tab. */
function blts_drafts_tab_html( $team ) {
	$slug = (string) $team['slug'];
	$uid  = get_current_user_id();
	if ( ! blts_drafts_can( $uid, $slug ) ) {
		return '<p class="muted">Drafts are visible to this team\'s members only. Sign in, and make sure your GitHub username is in your profile.</p>';
	}
	if ( ! blts_drafts_repo( $team ) ) {
		return '<p class="muted">This team has no GitHub repo on file yet.</p>';
	}
	if ( ! blts_drafts_token() ) {
		return '<p class="muted">Drafts are not switched on yet. The site admin needs to add the drafts token to wp-config.php.</p>';
	}
	$h     = '';
	$flash = get_user_meta( $uid, 'blts_draft_msg', true );
	if ( $flash ) {
		delete_user_meta( $uid, 'blts_draft_msg' );
		$h .= '<p style="background:#D4A017;color:#0f1a30;padding:6px 10px;border-radius:8px;font-weight:bold">' . esc_html( (string) $flash ) . '</p>';
	}
	$form = function ( $extra ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $extra . '</form>';
	};
	$sel  = isset( $_GET['draft'] ) ? blts_draft_slug( sanitize_text_field( wp_unslash( $_GET['draft'] ) ) ) : '';
	if ( $sel ) {
		$d = blts_draft_get( $team, $sel );
		if ( ! $d ) {
			return $h . '<p class="muted">That draft was not found. <a href="' . esc_url( blts_drafts_url( $team ) ) . '">Back to drafts</a></p>';
		}
		$merged = ! empty( $d['pr']['merged_at'] );
		$sts    = blts_draft_statuses();
		$h     .= '<p><a href="' . esc_url( blts_drafts_url( $team ) ) . '">&larr; All drafts</a></p>';
		$h     .= '<h4>' . esc_html( $d['title'] ) . '</h4><p class="muted">' . esc_html( blts_draft_types()[ $d['type'] ] ) . ' &middot; Step: <b>' . esc_html( $merged ? 'Approved (merged)' : $sts[ $d['status'] ] ) . '</b>'
			. ( $d['by'] ? ' &middot; last saved by ' . esc_html( $d['by'] ) : '' )
			. ( ! empty( $d['pr']['html_url'] ) ? ' &middot; <a href="' . esc_url( $d['pr']['html_url'] ) . '" target="_blank" rel="noopener">versions and comments on GitHub</a>' : '' ) . '</p>';
		if ( $merged ) {
			$h .= '<div class="story" style="white-space:pre-wrap">' . esc_html( $d['body'] ) . '</div>';
		} else {
			$opts = '';
			foreach ( $sts as $k => $label ) {
				if ( 'approved' !== $k ) {
					$opts .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $d['status'], false ) . '>' . esc_html( $label ) . '</option>';
				}
			}
			$h .= $form(
				'<input type="hidden" name="action" value="blts_draft_save"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="name" value="' . esc_attr( $d['name'] ) . '">'
				. '<input type="hidden" name="sha" value="' . esc_attr( $d['sha'] ) . '"><input type="hidden" name="type" value="' . esc_attr( $d['type'] ) . '">' . wp_nonce_field( 'blts_draft_' . $slug, '_blts_draft', true, false )
				. '<p><label>Title<br><input type="text" name="title" maxlength="140" value="' . esc_attr( $d['title'] ) . '" style="width:100%"></label></p>'
				. '<p><label>Text (Markdown is fine; links, no media files)<br><textarea name="body" rows="18" maxlength="' . BLTS_DRAFT_MAX . '" style="width:100%;font-family:inherit">' . esc_textarea( $d['body'] ) . '</textarea></label></p>'
				. '<p><label>Step <select name="status">' . $opts . '</select></label> <button type="submit">Save a version</button></p>'
				. '<p class="muted">Each save is a new version on GitHub. When it reaches Team vote, start a vote on the Vote tab. Merging the pull request on GitHub marks it Approved; publishing on BlueprintLiberty.com is James\'s yes.</p>'
			);
			$h .= '<details class="story"><summary>Copy for my AI</summary><p class="muted">Paste into your own AI with the draft text, then paste the result back above.</p>';
			foreach ( blts_drafts_ai_prompts( $d['type'] ) as $label => $prompt ) {
				$h .= '<p><b>' . esc_html( $label ) . '</b><br><textarea readonly rows="3" style="width:100%" onclick="this.select()">' . esc_textarea( $prompt ) . '</textarea></p>';
			}
			$h .= '</details>';
		}
		// Comments: the pull request's conversation.
		$num = (int) ( $d['pr']['number'] ?? 0 );
		if ( $num ) {
			$cm  = blts_drafts_api( 'GET', '/repos/' . blts_drafts_repo( $team ) . '/issues/' . $num . '/comments?per_page=100' );
			$h  .= '<h4>Comments</h4>';
			$any = false;
			foreach ( (array) ( $cm['data'] ?? array() ) as $c ) {
				$any  = true;
				$body = (string) ( $c['body'] ?? '' );
				$who  = preg_match( '/^\*\*([A-Za-z0-9 ._-]{1,40})\*\* \(on BlueprintLiberty\.com\):/', $body, $wm ) ? $wm[1] : blts_who( (string) ( $c['user']['login'] ?? '' ) );
				$body = preg_replace( '/^\*\*[A-Za-z0-9 ._-]{1,40}\*\* \(on BlueprintLiberty\.com\):\s*/', '', $body );
				$h   .= '<div class="story" style="margin:6px 0"><b>' . esc_html( $who ) . '</b> <span class="muted">' . esc_html( substr( (string) ( $c['created_at'] ?? '' ), 0, 10 ) ) . '</span><div style="white-space:pre-wrap">' . esc_html( $body ) . '</div></div>';
			}
			if ( ! $any ) {
				$h .= '<p class="muted">No comments yet.</p>';
			}
			$h .= $form(
				'<input type="hidden" name="action" value="blts_draft_comment"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="name" value="' . esc_attr( $d['name'] ) . '"><input type="hidden" name="num" value="' . $num . '">'
				. wp_nonce_field( 'blts_draft_' . $slug, '_blts_draft', true, false )
				. '<p><label>Quote the paragraph you mean (optional)<br><input type="text" name="quote" maxlength="400" style="width:100%"></label></p>'
				. '<p><label>Your comment<br><textarea name="comment" rows="3" maxlength="4000" style="width:100%"></textarea></label></p><p><button type="submit">Add comment</button></p>'
			);
		}
		return $h;
	}
	// The list.
	$list = blts_team_drafts( $team );
	if ( ! empty( $list['error'] ) ) {
		$h .= '<p class="muted">GitHub is not answering right now, or the drafts token cannot reach this team\'s repo.</p>';
	}
	if ( empty( $list['rows'] ) ) {
		$h .= '<p class="muted">No drafts yet.</p>';
	} else {
		$h .= '<ul>';
		foreach ( $list['rows'] as $r ) {
			$h .= '<li><a href="' . esc_url( blts_drafts_url( $team, $r['name'] ) ) . '">' . esc_html( preg_replace( '/^\[Draft\]\s*/', '', $r['title'] ) ) . '</a> <span class="muted">' . esc_html( ( $r['merged'] ? '&#10004; Approved' : 'In progress' ) . ' &middot; ' . $r['updated'] ) . '</span></li>';
		}
		$h .= '</ul>';
	}
	$types = '';
	foreach ( blts_draft_types() as $k => $label ) {
		$types .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
	}
	$h .= '<details class="story"><summary><b>New draft</b></summary>' . $form(
		'<input type="hidden" name="action" value="blts_draft_new"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">' . wp_nonce_field( 'blts_draft_' . $slug, '_blts_draft', true, false )
		. '<p><label>Kind <select name="type">' . $types . '</select></label></p>'
		. '<p><label>Title<br><input type="text" name="title" maxlength="140" required style="width:100%"></label></p>'
		. '<p><label>Start writing (you can keep going later)<br><textarea name="body" rows="8" maxlength="' . BLTS_DRAFT_MAX . '" style="width:100%"></textarea></label></p>'
		. '<p><button type="submit">Create draft</button></p>'
	) . '</details>';
	return $h;
}

/** Shared checks for the three handlers; returns array( team, uid, back-url-maker, say() ). */
function blts_drafts_handler_start() {
	$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	$team = null;
	foreach ( ( function_exists( 'blts_teams' ) ? blts_teams() : array() ) as $t ) {
		if ( ( $t['slug'] ?? '' ) === $slug ) {
			$team = $t;
		}
	}
	$uid = get_current_user_id();
	if ( ! $team || ! check_admin_referer( 'blts_draft_' . $slug, '_blts_draft' ) || ! blts_drafts_can( $uid, $slug ) || ! blts_drafts_repo( $team ) || ! blts_drafts_token() ) {
		wp_safe_redirect( home_url( '/groups/' . $slug . '/#drafts' ) );
		exit;
	}
	if ( get_transient( 'blts_draft_wait_' . $uid ) ) {
		update_user_meta( $uid, 'blts_draft_msg', 'One moment: wait a few seconds between saves.' );
		wp_safe_redirect( blts_drafts_url( $team ) );
		exit;
	}
	set_transient( 'blts_draft_wait_' . $uid, 1, 5 );
	return array( $team, $uid );
}

function blts_drafts_done( $team, $uid, $msg, $name = '' ) {
	delete_transient( 'blts_drafts_' . md5( blts_drafts_repo( $team ) ) );
	update_user_meta( $uid, 'blts_draft_msg', $msg );
	wp_safe_redirect( blts_drafts_url( $team, $name ) );
	exit;
}

function blts_drafts_text( $key ) {
	$v = isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
	return substr( wp_check_invalid_utf8( $v ), 0, BLTS_DRAFT_MAX );
}

// New draft: branch + file + pull request.
add_action( 'admin_post_blts_draft_new', function () {
	list( $team, $uid ) = blts_drafts_handler_start();
	$repo  = blts_drafts_repo( $team );
	$title = trim( sanitize_text_field( blts_drafts_text( 'title' ) ) );
	$type  = sanitize_key( blts_drafts_text( 'type' ) );
	if ( '' === $title ) {
		blts_drafts_done( $team, $uid, 'Give the draft a title.' );
	}
	$name = blts_draft_slug( $title );
	if ( blts_draft_get( $team, $name ) ) {
		$name = substr( $name, 0, 52 ) . '-' . gmdate( 'md-His' );
	}
	$main = blts_drafts_api( 'GET', '/repos/' . $repo . '/git/ref/heads/main' );
	$sha  = (string) ( $main['data']['object']['sha'] ?? '' );
	if ( ! $sha || 201 !== blts_drafts_api( 'POST', '/repos/' . $repo . '/git/refs', array( 'ref' => 'refs/heads/draft/' . $name, 'sha' => $sha ) )['code'] ) {
		blts_drafts_done( $team, $uid, 'GitHub did not create the draft. Check that the drafts token can reach this team\'s repo.' );
	}
	$who  = blts_drafts_who( $uid );
	$path = 'drafts/' . ( isset( blts_draft_types()[ $type ] ) ? $type : 'essay' ) . '/' . $name . '.md';
	$put  = blts_drafts_api( 'PUT', '/repos/' . $repo . '/contents/' . $path, array(
		'message' => '[' . $team['name'] . '] - Added - Draft: ' . $title . ' (by ' . $who . ')',
		'content' => base64_encode( blts_draft_file( $type, $title, 'draft', blts_drafts_text( 'body' ), $who ) ),
		'branch'  => 'draft/' . $name,
	) );
	if ( 201 !== $put['code'] ) {
		blts_drafts_done( $team, $uid, 'GitHub did not save the draft text.' );
	}
	blts_drafts_api( 'POST', '/repos/' . $repo . '/pulls', array(
		'title' => '[Draft] ' . blts_draft_types()[ isset( blts_draft_types()[ $type ] ) ? $type : 'essay' ] . ': ' . $title,
		'head'  => 'draft/' . $name,
		'base'  => 'main',
		'body'  => 'Started on BlueprintLiberty.com by ' . $who . '. Each save is a commit; comments here show on the team\'s Drafts tab. Merging this pull request marks the draft Approved. Publishing on BlueprintLiberty.com is a separate yes.',
		'draft' => false,
	) );
	blts_drafts_done( $team, $uid, 'Draft created. Keep writing below.', $name );
} );

// Save a version.
add_action( 'admin_post_blts_draft_save', function () {
	list( $team, $uid ) = blts_drafts_handler_start();
	$name = blts_draft_slug( blts_drafts_text( 'name' ) );
	$d    = blts_draft_get( $team, $name );
	if ( ! $d || ! empty( $d['pr']['merged_at'] ) ) {
		blts_drafts_done( $team, $uid, 'That draft is approved or missing, so it can\'t be changed here.', $name );
	}
	if ( blts_drafts_text( 'sha' ) !== $d['sha'] ) {
		blts_drafts_done( $team, $uid, 'Someone saved a newer version while you were editing. Your text was NOT saved; copy it, reload, and add your changes again.', $name );
	}
	$who    = blts_drafts_who( $uid );
	$title  = trim( sanitize_text_field( blts_drafts_text( 'title' ) ) );
	$title  = '' === $title ? $d['title'] : $title;
	$status = sanitize_key( blts_drafts_text( 'status' ) );
	$status = 'approved' === $status ? $d['status'] : $status;
	$put    = blts_drafts_api( 'PUT', '/repos/' . blts_drafts_repo( $team ) . '/contents/' . $d['path'], array(
		'message' => '[' . $team['name'] . '] - Changed - Draft: ' . $title . ' (' . ( blts_draft_statuses()[ $status ] ?? 'Draft' ) . ', by ' . $who . ')',
		'content' => base64_encode( blts_draft_file( $d['type'], $title, $status, blts_drafts_text( 'body' ), $who ) ),
		'sha'     => $d['sha'],
		'branch'  => 'draft/' . $name,
	) );
	blts_drafts_done( $team, $uid, 200 === $put['code'] ? 'Saved a new version.' : 'GitHub did not save it. Copy your text, reload, and try again.', $name );
} );

// Comment.
add_action( 'admin_post_blts_draft_comment', function () {
	list( $team, $uid ) = blts_drafts_handler_start();
	$name    = blts_draft_slug( blts_drafts_text( 'name' ) );
	$num     = isset( $_POST['num'] ) ? absint( $_POST['num'] ) : 0;
	$comment = trim( substr( blts_drafts_text( 'comment' ), 0, 4000 ) );
	$quote   = trim( preg_replace( '/[\r\n]+/', ' ', substr( blts_drafts_text( 'quote' ), 0, 400 ) ) );
	if ( ! $num || '' === $comment ) {
		blts_drafts_done( $team, $uid, 'Write a comment first.', $name );
	}
	$body = '**' . blts_drafts_who( $uid ) . '** (on BlueprintLiberty.com): ' . ( $quote ? "\n\n> " . $quote . "\n\n" : '' ) . $comment;
	$r    = blts_drafts_api( 'POST', '/repos/' . blts_drafts_repo( $team ) . '/issues/' . $num . '/comments', array( 'body' => $body ) );
	blts_drafts_done( $team, $uid, 201 === $r['code'] ? 'Comment added.' : 'GitHub did not take the comment.', $name );
} );
