<?php
/**
 * Listener letter PDF (0.64.0, James 2026-12-31). Decisions: claude/Listener-Letter-PDF-and-Video-Brainstorm.md.
 *
 * - The back page ("At a glance", for the office's staff) comes from a file in Team-America
 *   (letters/backs/<id>.json): Ask, Quote, six Bars, How life will be better, where it stands, rules, sources.
 *   Changed only by pull request; the site reads it and keeps the last good copy.
 * - The listener picks their AI service and copies an interview prompt built from that file. Their AI interviews
 *   them, offers the team's suggestions, and ends with one labeled block (LETTER, ASK, QUOTE, BARS, LIFE BETTER).
 * - They paste the block back; the form splits it into editable boxes and pre-fills the bars (overrides allowed).
 * - The page always makes the official PDF (exact LTR-0006 layout); an AI's own PDF is an optional draft (0.65.3).
 * - "Make my letter PDF" builds page 1 (their letter) and page 2 (the back) in their browser and opens the print box.
 *   Changed bars print as "Sender's score" with the team's number beside them.
 * - The letter text, name and addresses never leave the browser. Only the AI service, House/Senate and the bar
 *   numbers are sent, with the letter card (step 5), so the form can be improved.
 */

defined( 'ABSPATH' ) || exit;

const BLTS_LP_REPO      = 'RuntimeRepublic/Team-America';
const BLTS_LP_BACK      = 'hr25-cosponsor';
const BLTS_LP_CACHE     = 'blts_lp_cache'; // option: id => array( 't' => time, 'data' => back ), plus 'officials'

/** Read a JSON file from Team-America (main), cached an hour; on failure the last good copy is used. */
function blts_lp_json( $path, $key ) {
	$cache = get_option( BLTS_LP_CACHE, array() );
	$cache = is_array( $cache ) ? $cache : array();
	$have  = $cache[ $key ] ?? null;
	if ( $have && ( time() - (int) $have['t'] ) < 15 * MINUTE_IN_SECONDS ) {
		return $have['data'];
	}
	$r = function_exists( 'blts_vote_api' ) ? blts_vote_api( 'GET', '/repos/' . BLTS_LP_REPO . '/contents/' . $path . '?ref=main' ) : array( 'code' => 0 );
	if ( 200 === (int) $r['code'] && ! empty( $r['data']['content'] ) ) {
		$data = json_decode( (string) base64_decode( str_replace( "\n", '', $r['data']['content'] ) ), true );
		if ( is_array( $data ) ) {
			$cache[ $key ] = array( 't' => time(), 'data' => $data );
			update_option( BLTS_LP_CACHE, $cache, false );
			return $data;
		}
	}
	if ( $have ) { // keep the last good copy, try again in 10 minutes
		$cache[ $key ]['t'] = time() - 5 * MINUTE_IN_SECONDS;
		update_option( BLTS_LP_CACHE, $cache, false );
		return $have['data'];
	}
	return null;
}

function blts_lp_back( $id = BLTS_LP_BACK ) {
	$id = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $id ) );
	$b  = blts_lp_json( 'letters/backs/' . $id . '.json', 'back:' . $id );
	return ( is_array( $b ) && in_array( $b['format'] ?? '', array( 'letter-back/1', 'letter-back/2' ), true ) && ! empty( $b['bars'] ) ) ? $b : null;
}

function blts_lp_officials() {
	$o = blts_lp_json( 'letters/officials.json', 'officials' );
	return is_array( $o ) && is_array( $o['officials'] ?? null ) ? $o['officials'] : array();
}

/** What the browser needs to build the prompt and the PDF (public data only). */
function blts_lp_data() {
	$b = blts_lp_back();
	if ( ! $b ) {
		return null;
	}
	$keep = array( 'id', 'title', 'header', 'bars_title', 'bill', 'bill_link', 'data_as_of', 'recheck_note', 'ask', 'quotes', 'bars', 'life_better', 'life_better_title', 'life_better_source', 'examples_title', 'examples', 'where_it_stands', 'rules', 'rules_lines', 'links', 'videos', 'campaign_video', 'ltr', 'issue', 'front_footer', 'checklist', 'script', 'layout', 'sources', 'push_back' );
	$out  = array_intersect_key( $b, array_flip( $keep ) );
	$out['officials'] = array_values( array_map( function ( $o ) {
		return array_intersect_key( (array) $o, array_flip( array( 'id', 'name', 'title', 'chamber', 'state', 'district', 'address', 'checked' ) ) );
	}, blts_lp_officials() ) );
	$out['repo']      = 'https://github.com/' . BLTS_LP_REPO . '/blob/main/letters/backs/' . ( $b['id'] ?? BLTS_LP_BACK ) . '.json';
	$out['raw']       = 'https://raw.githubusercontent.com/' . BLTS_LP_REPO . '/main/letters/backs/' . ( $b['id'] ?? BLTS_LP_BACK ) . '.json';
	return $out;
}

/** Step 4 of the walkthrough: interview prompt, paste-back, editable back, recipient, sender, Make my letter PDF. */
function blts_lp_step_html( $member ) {
	$d = blts_lp_data();
	if ( ! $d ) {
		return '';
	}
	$opt = '';
	foreach ( blts_lp_services() as $k => $label ) {
		$opt .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
	}
	$bars = '';
	foreach ( $d['bars'] as $b ) {
		$bars .= '<tr><td>' . esc_html( $b['label'] ) . '</td><td>' . esc_html( (string) $b['now'] ) . '</td><td><input type="number" step="any" data-bar="' . esc_attr( $b['key'] ) . '" value="' . esc_attr( (string) $b['if'] ) . '" style="width:90px" aria-label="' . esc_attr( $b['label'] . ' if passed' ) . '"></td><td class="muted">team: ' . esc_html( (string) $b['if'] ) . '</td></tr>';
	}
	return '<div id="blts-lp" data-lp="' . esc_attr( wp_json_encode( $d ) ) . '">'
		. '<p><b>a. Which AI are you using?</b> <select id="blts-lp-svc">' . $opt . '</select> <input type="text" id="blts-lp-svc-other" maxlength="30" placeholder="Which one?" hidden></p>'
		. '<p><button type="button" class="button blts-lp-example" hidden>See an example letter (front and back)</button></p>'
		. '<p><b>b. Copy this into your AI.</b> It interviews you, offers the team\'s suggestions, and makes your two-page PDF in the standard layout (and gives you a backup block).</p>'
		. '<textarea readonly rows="8" style="width:100%" id="blts-lp-prompt"></textarea>'
		. '<p><button type="button" class="button" id="blts-lp-copy">Copy for my AI</button></p>'
		. '<p><b>c. Check your AI\'s PDF.</b> Does it have all of these? (Compare it with the example letter.)</p><ul id="blts-lp-check" style="list-style:none;padding-left:0">' . implode( '', array_map( function ( $c, $i ) {
			return '<li><label><input type="checkbox" class="blts-lp-ck" value="' . (int) $i . '"> ' . esc_html( (string) $c ) . '</label></li>';
		}, (array) ( $d['checklist'] ?? array() ), array_keys( (array) ( $d['checklist'] ?? array() ) ) ) ) . '</ul>'
		. '<p><button type="button" class="button button-primary" id="blts-lp-pass" disabled>My PDF passes: print, sign, mail</button> <button type="button" class="button" id="blts-lp-useweb">Something\'s missing, or my AI can\'t make PDFs: use the website</button></p>'
		. '<p id="blts-lp-passmsg" class="muted" role="status"></p>'
		. '<details id="blts-lp-fallback"><summary><b>Website letter maker</b> (backup: paste your AI\'s block and this page makes the official letter)</summary>'
		. '<p><b>Paste the block your AI gave you.</b></p><textarea id="blts-lp-paste" rows="6" style="width:100%" placeholder="=== LETTER === ..."></textarea>'
		. '<p><button type="button" class="button" id="blts-lp-fill">Fill the form</button> <span id="blts-lp-msg" role="status" class="muted"></span></p>'
		. '<details id="blts-lp-form"><summary><b>Check your letter and the back page</b> (change anything)</summary>'
		. '<p><label>Your letter<br><textarea id="blts-lp-letter" rows="10" style="width:100%"></textarea></label></p>'
		. '<p><label>Ask (back page)<br><textarea id="blts-lp-ask" rows="2" style="width:100%">' . esc_textarea( $d['ask'] ) . '</textarea></label></p>'
		. '<p><label>Quote (back page)<br><input type="text" id="blts-lp-quote" style="width:100%" value="' . esc_attr( ( $d['quotes'][0]['text'] ?? '' ) . ( ! empty( $d['quotes'][0]['by'] ) ? ' — ' . $d['quotes'][0]['by'] : '' ) ) . '"></label></p>'
		. '<p><b>Bars</b> (if the bill passes; higher is better; change any you see differently)</p><div style="overflow-x:auto"><table class="mtable"><tr><th>Bar</th><th>Now</th><th>If passed</th><th></th></tr>' . $bars . '</table></div><p id="blts-lp-count" class="muted"></p>'
		. '<p><label>How life will be better (one per line)<br><textarea id="blts-lp-life" rows="4" style="width:100%">' . esc_textarea( implode( "\n", (array) $d['life_better'] ) ) . '</textarea></label></p>'
		. ( ! empty( $d['videos'] ) ? '<p><b>Your second video on the back</b> (the campaign video is always there): <select id="blts-lp-vid">' . implode( '', array_map( function ( $v, $i ) {
			return '<option value="' . (int) $i . '">' . esc_html( (string) ( $v['title'] ?? 'Video' ) ) . '</option>';
		}, $d['videos'], array_keys( $d['videos'] ) ) ) . '</select> <label><input type="checkbox" id="blts-lp-novid"> No second video</label></p>' : '' )
		. '<p><b>To:</b> <label><input type="radio" name="blts-lp-ch" value="house" checked> U.S. Representative</label> <label><input type="radio" name="blts-lp-ch" value="senate"> U.S. Senator</label></p>'
		. ( $d['officials'] ? '<p><select id="blts-lp-off"><option value="">Pick your official (or type below)</option></select></p>' : '' )
		. '<p><label>Their name and title<br><input type="text" id="blts-lp-to" style="width:100%" placeholder="The Honorable Jane Doe"></label></p>'
		. '<p><label>Their office address<br><textarea id="blts-lp-toaddr" rows="3" style="width:100%" placeholder="From house.gov or senate.gov"></textarea></label></p>'
		. '<p><label>Your name<br><input type="text" id="blts-lp-name" style="width:100%"></label></p>'
		. '<p><label>Your return address<br><textarea id="blts-lp-addr" rows="3" style="width:100%"></textarea></label></p>'
		. '<p><label><input type="checkbox" id="blts-lp-remember"> Remember my name and address on this device</label> <button type="button" class="button button-small" id="blts-lp-forget">Forget</button></p>'
		. '<p class="muted">Your letter, name and addresses stay in this browser. The website never receives them.</p>'
		. '<p><button type="button" class="button button-primary" id="blts-lp-pdf">Make my letter PDF</button></p></details></details>'
		. '<p class="muted">Print double-sided (flip on the long edge), sign it, and mail it. On iPhone: Share, then Print, to save the PDF.</p>'
		. '</div><script src="' . esc_url( plugins_url( 'assets/qrcode.min.js', dirname( __FILE__ ) . '/blueprint-liberty-team-sync.php' ) ) . '"></script>' . blts_lp_js();
}

/** Step 5 fields (0.66.0): AI service, House/Senate and the six bar numbers, logged with the card. Nothing personal. */
function blts_lp_card_fields_html() {
	$d = blts_lp_back();
	if ( ! $d ) {
		return '';
	}
	$opt = '<option value="">Pick one</option>';
	foreach ( blts_lp_services() as $k => $label ) {
		$opt .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
	}
	$bars = '';
	foreach ( $d['bars'] as $b ) {
		$bars .= '<label style="display:inline-block;margin:2px 12px 2px 0">' . esc_html( $b['label'] ) . ' <input type="number" step="any" name="bars[' . esc_attr( $b['key'] ) . ']" value="' . esc_attr( (string) $b['if'] ) . '" style="width:80px"></label>';
	}
	return '<p><label>Which AI helped you? <select name="svc">' . $opt . '</select></label> <input type="text" name="svc_other" maxlength="30" placeholder="If other, which?"></p>'
		. '<p>Who did you write? <label><input type="radio" name="chamber" value="house" checked> U.S. Representative</label> <label><input type="radio" name="chamber" value="senate"> U.S. Senator</label></p>'
		. '<p><b>Your six bars</b> (the if-passed numbers on your letter; team numbers shown; change any you changed)<br>' . $bars . '</p>';
}

function blts_lp_js() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return '<script>(function(){'
	// helpers
	. 'function $(i){return document.getElementById(i)}function esc(s){return String(s==null?"":s).replace(/[&<>"]/g,function(c){return{"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;"}[c]})}'
	. 'var SS=window.sessionStorage,LS=window.localStorage;function sget(k){try{return JSON.parse(SS.getItem(k)||"null")}catch(e){return null}}function sset(k,v){try{SS.setItem(k,JSON.stringify(v))}catch(e){}}'
	. 'function fmt(v,sc){v=+v;return sc==="pct"?(Math.round(v*10)/10)+"%":sc==="level"?"level "+Math.round(v):v.toFixed(2)}'
	// prompt
	. 'function prompt(D){var b="",keys="";D.bars.forEach(function(x){b+=x.label+": now "+x.now+", if passed "+x.if+"\\n";keys+=(keys?", ":"")+"\\""+x.key+"\\" ("+x.label+")"});'
	. 'var q=(D.quotes||[]).map(function(x){return "\\""+x.text+"\\" ("+x.by+")"}).join("; ");'
	. 'return "Interview me, then help me write a one-page letter to one of my members of Congress about one issue: "+D.ask+"\\n\\n"'
	. '+"Use and check facts against: the bill on congress.gov ("+D.bill+"), https://github.com/RuntimeRepublic/Team-America, https://github.com/RuntimeRepublic/AGCL-Control-Documents (Point 1), and the team\'s back-page file: "+D.raw+"\\n\\n"'
	. '+"Ask me, one question at a time: my name and return address; who I am writing to and their office address (from house.gov or senate.gov); why this matters to me. Then offer me the team\'s suggestions below and ask if I want to keep or change each one:\\n"'
	. '+"- ASK: "+D.ask+"\\n- QUOTE: "+q+" (or a short line of my own, attributed; no song lyrics)\\n- BARS (higher is better; I may change any \'if passed\' number):\\n"+b'
	. '+"- LIFE BETTER: "+(D.life_better||[]).join(" | ")+"\\n"'
	. '+((D.videos||[]).length?"- VIDEO for the QR codes: "+D.videos.map(function(v,i){return i+" = "+v.title}).join("; ")+", or none\\n":"")+"\\n"'
	. '+"Rules: one issue only (don\'t add other issues like the debt or lobbying); I write as an individual, not for a group; respectful tone, no insults; include one sentence in my own words on why this matters to me; plain language; under 300 words; one clear ask with the bill number; keep the team\'s scorecard and bars on the back page, not in the letter; use a number only if you can name its source, otherwise leave it out; check office addresses and committee seats on house.gov or senate.gov (they can change after January 3, 2027); never include account numbers.\\n\\n"'
	. '+"Then make my two-page PDF in the team\'s standard layout:\\n"'
	. '+"1. If you can run Python: get the script "+(D.script||"")+" and the back file "+D.raw+" (if you can\'t download them, read them from those links and save them), write answers.json with: letter, ask, quote, bars (an object with keys "+keys+" and my if-passed numbers), life_better (a list), name, address, to, to_address, city, video (a number or null)"+(D._office?", office (\""+D._office+"\")":"")+". Run: python make_letter.py --back "+D.id+".json --answers answers.json --out letter.pdf and give me the PDF.\\n"'
	. '+"2. If you can\'t run Python but can make PDFs: follow "+(D.layout||"")+" exactly.\\n"'
	. '+"3. If you can\'t make PDFs, say so.\\n\\n"'
	. '+"Last, give me this backup block exactly (I use it on the website if your PDF misses anything):\\n=== LETTER ===\\n(the full letter, greeting to signature)\\n=== ASK ===\\n(one or two sentences)\\n=== QUOTE ===\\n(the quote and who said it)\\n=== BARS ===\\nProperty Security: 1.00\\n(one line per bar: name, colon, the if-passed number I chose)\\n=== LIFE BETTER ===\\n- (one line each)\\n=== END ==="}'
	// parse block
	. 'function parse(t){var o={},cur=null;String(t).split(/\\r?\\n/).forEach(function(l){var m=l.match(/^\\s*=+\\s*(LETTER|ASK|QUOTE|BARS|LIFE BETTER|END)\\s*=+\\s*$/i);if(m){cur=m[1].toUpperCase();if(cur!=="END")o[cur]=[];else cur=null;return}if(cur)o[cur].push(l)});'
	. 'Object.keys(o).forEach(function(k){o[k]=o[k].join("\\n").trim()});return o}'
	. 'function count(D){var c={b:0,i:0,s:0,w:0,ch:0};D.bars.forEach(function(x){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]"),v=i?+i.value:+x.if,f=fx(x,v);c[f]++;if(Math.abs(v-(+x.if))>1e-4)c.ch++});'
	. 'var p=$("blts-lp-count");if(p)p.textContent="If you act: "+c.b+" better (scored) \\u00b7 "+c.i+" better indirectly \\u00b7 "+c.s+" no change \\u00b7 "+c.w+" worse"+(c.ch?" \\u00b7 you changed "+c.ch:"");return c}'
	. 'function bars(D){var o={};D.bars.forEach(function(x){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]");o[x.key]=i?+i.value:+x.if});return o}'
	. 'function save(D){var ch=document.querySelector("input[name=blts-lp-ch]:checked"),svc=$("blts-lp-svc").value;sset("blts_lp",{svc:svc==="other"?("other:"+($("blts-lp-svc-other").value||"")):svc,ch:ch?ch.value:"",bars:bars(D),to:$("blts-lp-to").value});'
	. 'if($("blts-lp-remember").checked){try{LS.setItem("blts_lp_me",JSON.stringify({n:$("blts-lp-name").value,a:$("blts-lp-addr").value}))}catch(e){}}}'
	// pdf: same layout as LTR-0006 (front: plain business letter + issue footer; back: navy header, ask, quote box, bar tracks, count banner, sections, QR codes, sources)
	. 'function norm(v,sc){v=+v;return sc==="pct"?v/100:sc==="level"?v/5:v}'
	. 'function fx(x,v){var d=v-(+x.now),ch=Math.abs(v-(+x.if))>1e-4;if(!ch&&x.effect==="indirect")return"i";if(Math.abs(d)<1e-4)return x.effect==="indirect"?"i":"s";return d>0?"b":"w"}'
	. 'function track(x,v){var W=150,a=12+norm(x.now,x.scale)*(W-24),b=12+norm(v,x.scale)*(W-24),dm=function(cx,fill){return "<polygon points=\""+cx+",3 "+(cx+5)+",9 "+cx+",15 "+(cx-5)+",9\" fill=\""+(fill?"#D4A017":"#fff")+"\" stroke=\"#1B2A4A\" stroke-width=\"1.2\"/>"};'
	. 'return "<svg width=\""+W+"\" height=\"18\" viewBox=\"0 0 "+W+" 18\"><rect x=\"6\" y=\"7\" width=\""+(W-12)+"\" height=\"4\" rx=\"2\" fill=\"#d8d8d8\"/><rect x=\"6\" y=\"7\" width=\""+Math.max(0,a-6)+"\" height=\"4\" rx=\"2\" fill=\"#1B2A4A\"/>"+(Math.abs(b-a)>.5?"<line x1=\""+a+"\" y1=\"9\" x2=\""+b+"\" y2=\"9\" stroke=\"#1B2A4A\" stroke-dasharray=\"2,2\"/>":"")+dm(a,true)+(Math.abs(b-a)>.5?dm(b,false):"")+"</svg>"}'
	. 'function qr(u){try{var q=qrcode(0,"M");q.addData(u);q.make();return q.createSvgTag({cellSize:3,margin:0,scalable:false})}catch(e){return ""}}'
	. 'function pdf(D,V){function g(k){return V?(V[k]||""):$("blts-lp-"+k).value}function bv(x){if(V)return V.bars&&V.bars[x.key]!=null?+V.bars[x.key]:+x.if;var i=document.querySelector("[data-bar=\\""+x.key+"\\"]");return i?+i.value:+x.if}var L=g("letter").trim();if(!L){$("blts-lp-msg").textContent="Paste your letter first.";return}if(L.split(/\\s+/).length>450){$("blts-lp-msg").textContent="Your letter is over one page. Ask your AI to shorten it.";return}'
	. 'if(!V)save(D);var name=g("name").trim(),addr=g("addr").trim(),city=(addr.split(/\\n/).pop()||"").replace(/\\s+\\d{5}(-\\d{4})?$/,""),c={b:0,i:0,s:0,w:0},rows="";'
	. 'var today=new Date().toLocaleDateString("en-US",{year:"numeric",month:"long",day:"numeric"});'
	. 'D.bars.forEach(function(x){var v=bv(x),f=fx(x,v),ch=Math.abs(v-(+x.if))>1e-4;c[f]++;'
	. 'var now=fmt(x.now,x.scale)+(x.scale==="pct"?" kept":""),val=Math.abs(v-(+x.now))<1e-4?now:fmt(x.now,x.scale)+" \\u2192 "+fmt(v,x.scale);'
	. 'var lab=f==="b"?"\\u25b2 Better: "+fmt(x.now,x.scale)+" to "+fmt(v,x.scale):f==="i"?"\\u25b3 Better, indirectly (not scored)":f==="w"?"\\u25bc Worse: "+fmt(x.now,x.scale)+" to "+fmt(v,x.scale):"\\u2550 No change";'
	. 'rows+="<tr><td class=bl>"+esc(x.label)+"</td><td class=bv>"+esc(val)+"</td><td class=bt>"+track(x,v)+"</td><td class=be><b>"+esc(lab)+"</b>"+(ch?" <i>(sender\'s score; team: "+esc(fmt(x.if,x.scale))+")</i>":"")+"<br><span>"+esc(x.note||"")+"</span></td></tr>"});'
	. 'var cnt="If you act: "+c.b+" better (scored) \\u00b7 "+c.i+" better indirectly \\u00b7 "+c.s+" no change \\u00b7 "+c.w+" worse";'
	. 'var life=g("life").split(/\\n/).map(function(s){return s.replace(/^[-\\u2022*]\\s*/,"").trim()}).filter(Boolean).map(function(s){return "<li>"+esc(s)+"</li>"}).join("");'
	. 'var body=L.split(/\\n\\s*\\n/).map(function(p){var t=esc(p).replace(/\\n/g,"<br>");return /^(sincerely|respectfully|thank you|regards)/i.test(p.trim())?"<p class=sig>"+t.replace(/<br>/,"<br><br><br><br>")+"</p>":"<p>"+t+"</p>"}).join("");'
	. 'var foot=(D.front_footer||[]).map(function(l){return esc(l)}).join("<br>");'
	. 'var q=g("quote").trim(),qt=q.replace(/\\s+[\\u2014-]\\s+[^\\u2014]*$/,"");'
	. 'var vs=[],vsel=$("blts-lp-vid"),cv=D.campaign_video||{},vo=V?(D.videos||[])[0]:(vsel&&!$("blts-lp-novid").checked?(D.videos||[])[vsel.value]:null);if(cv.youtube||cv.rumble)vs.push({label:"Campaign video",url:cv.youtube||cv.rumble,extra:cv.youtube?cv.rumble:""});if(vo&&(vo.youtube||vo.rumble))vs.push({label:vo.title||"Watch next",url:vo.youtube||vo.rumble,extra:vo.youtube?vo.rumble:""});'
	. 'var links=vs.concat((D.links||[]).map(function(l){return l.office_url&&D._office?{label:l.label,url:l.office_url.replace("{office}",D._office)}:l})).filter(function(l){return l.url}).slice(0,4).map(function(l){return "<div class=qr>"+qr(l.url)+"<div><b>"+esc(l.label)+"</b><br><span>"+esc(l.url.replace(/^https?:\\/\\//,"")).replace(/\\//g,"/<wbr>")+(l.extra?"<br>Rumble: "+esc(l.extra.replace(/^https?:\\/\\//,"")):"")+"</span></div></div>"}).join("");'
	. 'var css="@page{size:letter;margin:0}*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact;color-adjust:exact}body{margin:0;color:#111}.pg{width:8.5in;height:11in;padding:0.75in 0.9in;page-break-after:always;position:relative;overflow:hidden}.pg:last-child{page-break-after:auto}'
	. '.f{font-family:\\"Times New Roman\\",Times,serif;font-size:12pt;line-height:1.35}.f p{margin:0 0 10px}.f .sig{margin-top:14px}.ff{position:absolute;left:0.9in;right:0.9in;bottom:0.6in;font-size:8.5pt;line-height:1.3}.ff i{display:block}'
	. '.b{font-family:Helvetica,Arial,sans-serif;font-size:9.5pt;line-height:1.3;padding:0 0 0.5in}.hd{background:#1B2A4A;color:#fff;padding:22px 0.6in 14px}.hd h1{font-size:19pt;margin:0 0 6px}.hd div{font-size:9.5pt}.in{padding:0 0.6in}h2{font-size:10.5pt;margin:12px 0 3px;text-transform:uppercase;color:#1B2A4A}'
	. '.qb{border:1.5px solid #D4A017;background:#fbf6e6;border-radius:6px;text-align:center;font-family:Georgia,serif;font-style:italic;font-size:13pt;color:#1B2A4A;padding:7px 10px;margin:10px 0}.lg{font-size:8pt;color:#444}table{width:100%;border-collapse:collapse}td{vertical-align:top;padding:4px 3px}.bl{font-weight:bold;width:1.45in;white-space:nowrap}.bv{width:1.05in;font-size:8.5pt;white-space:nowrap}.bt{width:1.6in}.be span{font-size:8pt;color:#444}.be i{font-size:8pt}'
	. '.cn{background:#1B2A4A;color:#fff;text-align:center;font-weight:bold;border-radius:8px;padding:6px;margin:8px 0}.qrs{display:flex;flex-wrap:wrap;gap:14px 30px;margin-top:16px}.qr{display:flex;gap:10px;width:45%;font-size:8.5pt}.qr span{color:#444;font-size:8pt}.src{margin:14px 0.6in 0;font-size:7.5pt;color:#444}ul{margin:2px 0 0 18px;padding:0}";'
	. 'var wm=V?"<div style=\\"position:absolute;top:42%;left:0;right:0;text-align:center;font:bold 90pt Helvetica,Arial,sans-serif;color:rgba(27,42,74,.06);transform:rotate(-28deg)\\">SAMPLE</div>":"";var front="<div class=\\"pg f\\">"+wm+"<p>"+esc(name)+"<br>"+esc(addr).replace(/\\n/g,"<br>")+"</p><p>"+today+"</p><p>"+esc(g("to"))+"<br>"+esc(g("toaddr")).replace(/\\n/g,"<br>")+"</p>"+body+"<div class=ff>"+foot+"<i>Over: the request at a glance, for staff.</i></div></div>";'
	. 'var back="<div class=\\"pg b\\" style=\\"padding:0\\">"+wm+"<div class=hd><h1>"+esc(D.header||"At a glance")+"</h1><div>For staff. One request from one citizen, "+esc(name||"a constituent")+(city?" of "+esc(city):"")+". "+today+".</div></div><div class=in>"'
	. '+"<h2>The ask</h2><div>"+esc(g("ask"))+"</div>"+(qt?"<div class=qb>\\u201c"+esc(qt.replace(/^[\\u201c\\"]|[\\u201d\\"]$/g,""))+"\\u201d</div>":"")'
	. '+"<h2>"+esc(D.bars_title||"Six citizen taxpayer safety bars: now, and if you act")+"</h2><div class=lg>Gold diamond = now \\u00b7 hollow diamond = if you act \\u00b7 left = worse, right = better.<br>Filled triangle = better, scored \\u00b7 hollow triangle = better indirectly, not yet scored \\u00b7 double line = no change.</div>"'
	. '+"<table>"+rows+"</table><div class=cn>"+esc(cnt)+"</div>"'
	. '+(life?"<h2>"+esc(D.life_better_title||"How life will be better")+"</h2><ul>"+life+"</ul>":"")'
	. '+((D.examples||[]).length?"<h2>"+esc(D.examples_title||"Examples")+"</h2>"+D.examples.map(function(e){return "<div>"+esc(e)+"</div>"}).join(""):"")'
	. '+"<h2>Where it stands</h2><div>"+esc(D.where_it_stands)+"</div><h2>What the rules say</h2><div>"+((D.rules_lines||[D.rules]).map(esc).join("<br>"))+" "+esc(D.push_back||"")+"</div>"'
	. '+(links?"<div class=qrs>"+links+"</div>":"")+"</div><div class=src>Sources: "+esc((D.sources||[]).join("; "))+". Data as of "+esc(D.data_as_of)+". BlueprintLiberty.com \\u00b7 RuntimeRepublic.com</div></div>";'
	. 'var w=window.open("","_blank");if(!w){$("blts-lp-msg").textContent="Allow pop-ups for this site to make the PDF.";return}'
	. 'w.document.write("<!doctype html><html><head><meta charset=utf-8><title>"+(V?"Example letter":"My letter")+"</title><style>"+css+"</style></head><body>"+front+back+"<"+"script>setTimeout(function(){window.print()},400)<"+"/script></body></html>");w.document.close();'
	. 'if(!V)$("blts-lp-msg").textContent="Your PDF is open in a new tab. Print it double-sided, sign it, mail it, then click I sent it."}'
	. 'function sample(D){var b={};D.bars.forEach(function(x){b[x.key]=x.if});var q=(D.quotes||[])[0];pdf(D,{letter:"Dear Representative,\\n\\nI live in your district, and I am writing for myself. "+D.ask+"\\n\\nThis is an example. Your letter will be in your own words, with why this matters to you, written with your own Artificial Intelligence.\\n\\nWill you cosponsor it? If yes, please tell me when. If not, please tell me why.\\n\\nSincerely,\\nSample Listener\\nYour City, State",ask:D.ask,quote:q?q.text:"",life:(D.life_better||[]).join("\\n"),bars:b,name:"Sample Listener",addr:"Your street or PO Box\\nYour City, ST 00000",to:"The Honorable [Your Representative]",toaddr:"U.S. House of Representatives\\nWashington, DC 20515"})}'
	// wire
	. 'function wire(){var box=$("blts-lp");if(!box||box.dataset.wired)return;box.dataset.wired=1;var D=JSON.parse(box.dataset.lp);'
	. 'function re(){$("blts-lp-prompt").value=prompt(D)}re();'
	. '$("blts-lp-svc").addEventListener("change",function(){$("blts-lp-svc-other").hidden=this.value!=="other";save(D)});'
	. '$("blts-lp-copy").addEventListener("click",function(){var t=$("blts-lp-prompt");t.select();try{navigator.clipboard.writeText(t.value)}catch(e){document.execCommand("copy")}this.textContent="Copied";save(D)});'
	. '$("blts-lp-fill").addEventListener("click",function(){var o=parse($("blts-lp-paste").value);if(!o.LETTER){$("blts-lp-msg").textContent="I couldn\'t find === LETTER === in what you pasted. Paste the whole block.";return}'
	. '$("blts-lp-letter").value=o.LETTER;if(o.ASK)$("blts-lp-ask").value=o.ASK;if(o.QUOTE)$("blts-lp-quote").value=o.QUOTE;if(o["LIFE BETTER"])$("blts-lp-life").value=o["LIFE BETTER"];'
	. 'if(o.BARS)o.BARS.split(/\\n/).forEach(function(l){var m=l.match(/^\\s*[-*]?\\s*([A-Za-z ]+?)\\s*:\\s*.*?(-?[0-9]+(?:\\.[0-9]+)?)\\s*%?\\s*$/);if(!m)return;var n=m[1].toLowerCase();D.bars.forEach(function(x){if(x.label.toLowerCase()===n||x.label.toLowerCase().indexOf(n)===0){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]");if(i)i.value=m[2]}})});'
	. '$("blts-lp-form").open=true;count(D);save(D);$("blts-lp-msg").textContent="Filled. Check everything below, then make your PDF."});'
	. 'box.addEventListener("input",function(e){if(e.target.dataset&&e.target.dataset.bar)count(D);save(D)});box.addEventListener("change",function(){save(D)});'
	. 'try{var me=JSON.parse(LS.getItem("blts_lp_me")||"null");if(me){$("blts-lp-name").value=me.n||"";$("blts-lp-addr").value=me.a||"";$("blts-lp-remember").checked=true}}catch(e){}'
	. '$("blts-lp-forget").addEventListener("click",function(){try{LS.removeItem("blts_lp_me")}catch(e){}$("blts-lp-name").value="";$("blts-lp-addr").value="";$("blts-lp-remember").checked=false});'
	. 'var sel=$("blts-lp-off");if(sel){D.officials.forEach(function(o,i){var op=document.createElement("option");op.value=i;op.textContent=(o.title?o.title+" ":"")+o.name+(o.state?" ("+o.state+(o.district?"-"+o.district:"")+")":"");sel.appendChild(op)});'
	. 'sel.addEventListener("change",function(){var o=D.officials[this.value];if(!o)return;D._office=o.id||"";$("blts-lp-to").value=(o.title?o.title+" ":"")+o.name;$("blts-lp-toaddr").value=o.address||"";var r=document.querySelector("input[name=blts-lp-ch][value="+(o.chamber==="senate"?"senate":"house")+"]");if(r)r.checked=true;save(D)})}'
	. 'var cks=box.querySelectorAll(".blts-lp-ck");function ckd(){var all=cks.length>0;cks.forEach(function(c){if(!c.checked)all=false});$("blts-lp-pass").disabled=!all}cks.forEach(function(c){c.addEventListener("change",ckd)});'
	. '$("blts-lp-pass").addEventListener("click",function(){sset("blts_lp_path","ai");$("blts-lp-passmsg").textContent="Great. Print it double-sided, sign it, mail it, then click I sent it."});'
	. '$("blts-lp-useweb").addEventListener("click",function(){var f=$("blts-lp-fallback");f.open=true;f.scrollIntoView({block:"start"});$("blts-lp-paste").focus()});'
	. 'count(D);$("blts-lp-pdf").addEventListener("click",function(){pdf(D)});window.bltsLpD=D;document.querySelectorAll(".blts-lp-example").forEach(function(e){e.hidden=false;if(e.dataset.w)return;e.dataset.w=1;e.addEventListener("click",function(ev){ev.preventDefault();sample(window.bltsLpD)})})}'
	// fill step 5 hidden fields from this browser's session
	. 'window.bltsLpAfter=function(){wire();var s=sget("blts_lp"),f=document.querySelector(".blts-walk-act[data-do=log]");if(!s||!f)return;'
	. 'function put(n,v){var i=f.querySelector("input[name="+n+"]");if(!i){i=document.createElement("input");i.type="hidden";i.name=n;f.appendChild(i)}i.value=v}'
	. 'var sv=f.querySelector("select[name=svc]");if(sv&&s.svc){if(s.svc.indexOf("other:")===0){sv.value="other";var so=f.querySelector("input[name=svc_other]");if(so)so.value=s.svc.slice(6)}else sv.value=s.svc}if(!sv)put("svc",s.svc||"");'
	. 'var r=f.querySelector("input[name=chamber][value="+(s.ch==="senate"?"senate":"house")+"]");if(r)r.checked=true;'
	. 'Object.keys(s.bars||{}).forEach(function(k){var i=f.querySelector("input[name=\\"bars["+k+"]\\"]");if(i)i.value=s.bars[k]});var o=f.querySelector("input[name=office]");if(o&&!o.value&&s.to)o.value=s.to};'
	. 'if(document.readyState!=="loading")window.bltsLpAfter();else document.addEventListener("DOMContentLoaded",window.bltsLpAfter)})();</script>';
}
