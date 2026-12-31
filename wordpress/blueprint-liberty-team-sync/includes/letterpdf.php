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
	if ( $have && ( time() - (int) $have['t'] ) < HOUR_IN_SECONDS ) {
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
		$cache[ $key ]['t'] = time() - HOUR_IN_SECONDS + 10 * MINUTE_IN_SECONDS;
		update_option( BLTS_LP_CACHE, $cache, false );
		return $have['data'];
	}
	return null;
}

function blts_lp_back( $id = BLTS_LP_BACK ) {
	$id = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $id ) );
	$b  = blts_lp_json( 'letters/backs/' . $id . '.json', 'back:' . $id );
	return ( is_array( $b ) && 'letter-back/1' === ( $b['format'] ?? '' ) && ! empty( $b['bars'] ) ) ? $b : null;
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
	$keep = array( 'id', 'title', 'bill', 'bill_link', 'data_as_of', 'recheck_note', 'ask', 'quotes', 'bars', 'life_better', 'life_better_source', 'where_it_stands', 'rules', 'sources', 'push_back' );
	$out  = array_intersect_key( $b, array_flip( $keep ) );
	$out['officials'] = array_values( array_map( function ( $o ) {
		return array_intersect_key( (array) $o, array_flip( array( 'name', 'title', 'chamber', 'state', 'district', 'address', 'checked' ) ) );
	}, blts_lp_officials() ) );
	$out['repo']      = 'https://github.com/' . BLTS_LP_REPO . '/blob/main/letters/backs/' . ( $b['id'] ?? BLTS_LP_BACK ) . '.json';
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
		. '<p><label><input type="checkbox" id="blts-lp-nopdf" checked> My AI can\'t make a PDF (this page makes it)</label></p>'
		. '<p><b>b. Copy this into your AI.</b> It interviews you, offers the team\'s suggestions, and ends with one block to paste back.</p>'
		. '<textarea readonly rows="8" style="width:100%" id="blts-lp-prompt"></textarea>'
		. '<p><button type="button" class="button" id="blts-lp-copy">Copy for my AI</button></p>'
		. '<p><b>c. Paste the block your AI gave you.</b></p><textarea id="blts-lp-paste" rows="6" style="width:100%" placeholder="=== LETTER === ..."></textarea>'
		. '<p><button type="button" class="button" id="blts-lp-fill">Fill the form</button> <span id="blts-lp-msg" role="status" class="muted"></span></p>'
		. '<details id="blts-lp-form"><summary><b>d. Check your letter and the back page</b> (change anything)</summary>'
		. '<p><label>Your letter<br><textarea id="blts-lp-letter" rows="10" style="width:100%"></textarea></label></p>'
		. '<p><label>Ask (back page)<br><textarea id="blts-lp-ask" rows="2" style="width:100%">' . esc_textarea( $d['ask'] ) . '</textarea></label></p>'
		. '<p><label>Quote (back page)<br><input type="text" id="blts-lp-quote" style="width:100%" value="' . esc_attr( ( $d['quotes'][0]['text'] ?? '' ) . ( ! empty( $d['quotes'][0]['by'] ) ? ' — ' . $d['quotes'][0]['by'] : '' ) ) . '"></label></p>'
		. '<p><b>Bars</b> (if the bill passes; higher is better; change any you see differently)</p><div style="overflow-x:auto"><table class="mtable"><tr><th>Bar</th><th>Now</th><th>If passed</th><th></th></tr>' . $bars . '</table></div><p id="blts-lp-count" class="muted"></p>'
		. '<p><label>How life will be better (one per line)<br><textarea id="blts-lp-life" rows="4" style="width:100%">' . esc_textarea( implode( "\n", (array) $d['life_better'] ) ) . '</textarea></label></p>'
		. '<p><b>To:</b> <label><input type="radio" name="blts-lp-ch" value="house" checked> U.S. Representative</label> <label><input type="radio" name="blts-lp-ch" value="senate"> U.S. Senator</label></p>'
		. ( $d['officials'] ? '<p><select id="blts-lp-off"><option value="">Pick your official (or type below)</option></select></p>' : '' )
		. '<p><label>Their name and title<br><input type="text" id="blts-lp-to" style="width:100%" placeholder="The Honorable Jane Doe"></label></p>'
		. '<p><label>Their office address<br><textarea id="blts-lp-toaddr" rows="3" style="width:100%" placeholder="From house.gov or senate.gov"></textarea></label></p>'
		. '<p><label>Your name<br><input type="text" id="blts-lp-name" style="width:100%"></label></p>'
		. '<p><label>Your return address<br><textarea id="blts-lp-addr" rows="3" style="width:100%"></textarea></label></p>'
		. '<p><label><input type="checkbox" id="blts-lp-remember"> Remember my name and address on this device</label> <button type="button" class="button button-small" id="blts-lp-forget">Forget</button></p>'
		. '<p class="muted">Your letter, name and addresses stay in this browser. The website never receives them.</p>'
		. '<p><button type="button" class="button button-primary" id="blts-lp-pdf">Make my letter PDF</button></p></details>'
		. '<p class="muted">Print double-sided (flip on the long edge), sign it, and mail it. On iPhone: Share, then Print, to save the PDF.</p>'
		. '</div>' . blts_lp_js();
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
	. 'function fmt(v,sc){v=+v;return sc==="pct"?v.toFixed(1)+"%":sc==="level"?"level "+Math.round(v):v.toFixed(2)}'
	// prompt
	. 'function prompt(D){var nopdf=$("blts-lp-nopdf").checked,b="";D.bars.forEach(function(x){b+=x.label+": now "+x.now+", if passed "+x.if+"\\n"});'
	. 'var q=(D.quotes||[]).map(function(x){return "\\""+x.text+"\\" ("+x.by+")"}).join("; ");'
	. 'return "Interview me, then help me write a one-page letter to one of my members of Congress about one issue: "+D.ask+"\\n\\n"'
	. '+"Use and check facts against: the bill on congress.gov ("+D.bill+"), https://github.com/RuntimeRepublic/Team-America, https://github.com/RuntimeRepublic/AGCL-Control-Documents (Point 1), and the team\'s back-page file: "+D.repo+"\\n\\n"'
	. '+"Ask me, one question at a time: my name, city and state; who I am writing to; why this matters to me. Then offer me the team\'s suggestions below and ask if I want to keep or change each one:\\n"'
	. '+"- ASK: "+D.ask+"\\n- QUOTE: "+q+" (or a short line of my own, attributed; no song lyrics)\\n- BARS (higher is better; I may change any \'if passed\' number):\\n"+b'
	. '+"- LIFE BETTER: "+(D.life_better||[]).join(" | ")+"\\n\\n"'
	. '+"Rules: one issue only; I write as an individual, not for a group; plain language; under 300 words; one clear ask with the bill number; no made-up facts or numbers (mark anything you can\'t check); never include account numbers.\\n\\n"'
	. '+"When we\'re done, give me ONE block exactly like this, with nothing after it:\\n=== LETTER ===\\n(the full letter, greeting to signature)\\n=== ASK ===\\n(one or two sentences)\\n=== QUOTE ===\\n(the quote and who said it)\\n=== BARS ===\\nProperty Security: 1.00\\n(one line per bar: name, colon, the if-passed number I chose)\\n=== LIFE BETTER ===\\n- (one line each)\\n=== END ==="'
	. '+(nopdf?"\\n\\nDon\'t make a PDF; I\'ll paste the block into the website.":"\\n\\nIf you can make PDF files, also make a two-page US Letter PDF: page 1 the letter; page 2 \\"At a glance\\" for the office\'s staff with the Ask, the Quote, a table of the six bars (now and if passed), how life will be better, where it stands ("+D.where_it_stands+"), and: "+D.push_back+" Footer: BlueprintLiberty.com · RuntimeRepublic.com.")}'
	// parse block
	. 'function parse(t){var o={},cur=null;String(t).split(/\\r?\\n/).forEach(function(l){var m=l.match(/^\\s*=+\\s*(LETTER|ASK|QUOTE|BARS|LIFE BETTER|END)\\s*=+\\s*$/i);if(m){cur=m[1].toUpperCase();if(cur!=="END")o[cur]=[];else cur=null;return}if(cur)o[cur].push(l)});'
	. 'Object.keys(o).forEach(function(k){o[k]=o[k].join("\\n").trim()});return o}'
	. 'function count(D){var c={b:0,s:0,w:0,ch:0};D.bars.forEach(function(x){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]"),v=i?+i.value:+x.if,d=v-(+x.now);if(Math.abs(d)<1e-4)c.s++;else if(d>0)c.b++;else c.w++;if(Math.abs(v-(+x.if))>1e-4)c.ch++});'
	. 'var p=$("blts-lp-count");if(p)p.textContent=c.b+" better \\u00b7 "+c.s+" no change \\u00b7 "+c.w+" worse"+(c.ch?" \\u00b7 you changed "+c.ch:"");return c}'
	. 'function bars(D){var o={};D.bars.forEach(function(x){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]");o[x.key]=i?+i.value:+x.if});return o}'
	. 'function save(D){var ch=document.querySelector("input[name=blts-lp-ch]:checked"),svc=$("blts-lp-svc").value;sset("blts_lp",{svc:svc==="other"?("other:"+($("blts-lp-svc-other").value||"")):svc,ch:ch?ch.value:"",bars:bars(D),to:$("blts-lp-to").value});'
	. 'if($("blts-lp-remember").checked){try{LS.setItem("blts_lp_me",JSON.stringify({n:$("blts-lp-name").value,a:$("blts-lp-addr").value}))}catch(e){}}}'
	// pdf
	. 'function pdf(D){var L=$("blts-lp-letter").value.trim();if(!L){$("blts-lp-msg").textContent="Paste your letter first.";return}if(L.split(/\\s+/).length>450){$("blts-lp-msg").textContent="Your letter is over one page. Ask your AI to shorten it.";return}'
	. 'save(D);var c=count(D),rows="";D.bars.forEach(function(x){var i=document.querySelector("[data-bar=\\""+x.key+"\\"]"),v=i?+i.value:+x.if,d=v-(+x.now),ch=Math.abs(v-(+x.if))>1e-4;'
	. 'rows+="<tr><td>"+esc(x.label)+"</td><td>"+fmt(x.now,x.scale)+"</td><td><b>"+fmt(v,x.scale)+"</b>"+(ch?"<br><small>Sender\'s score (team: "+fmt(x.if,x.scale)+")</small>":"")+"</td><td>"+(Math.abs(d)<1e-4?"\\u25cf no change":d>0?"\\u25b2 better":"\\u25bc worse")+"</td></tr>"});'
	. 'var life=$("blts-lp-life").value.split(/\\n/).map(function(s){return s.replace(/^[-\\u2022*]\\s*/,"").trim()}).filter(Boolean).map(function(s){return "<li>"+esc(s)+"</li>"}).join("");'
	. 'var para=L.split(/\\n\\s*\\n/).map(function(p){return "<p>"+esc(p).replace(/\\n/g,"<br>")+"</p>"}).join("");'
	. 'var today=new Date().toLocaleDateString("en-US",{year:"numeric",month:"long",day:"numeric"});'
	. 'var css="@page{size:letter;margin:0.75in}body{font-family:Georgia,serif;font-size:11.5pt;line-height:1.45;color:#111}.pg{page-break-after:always}.pg:last-child{page-break-after:auto}h1{font-size:17pt;margin:0 0 4px}h2{font-size:12pt;margin:14px 0 4px}table{border-collapse:collapse;width:100%;font-size:10.5pt}td,th{border:1px solid #888;padding:3px 6px;text-align:left}.box{border:2px solid #111;padding:6px 10px}.q{border-left:4px solid #111;padding:4px 10px;font-style:italic}.sm{font-size:9pt;color:#333}.foot{margin-top:14px;font-size:9pt;text-align:center}";'
	. 'var front="<div class=pg><p>"+esc($("blts-lp-name").value)+"<br>"+esc($("blts-lp-addr").value).replace(/\\n/g,"<br>")+"</p><p>"+today+"</p><p>"+esc($("blts-lp-to").value)+"<br>"+esc($("blts-lp-toaddr").value).replace(/\\n/g,"<br>")+"</p>"+para+"</div>";'
	. 'var back="<div class=pg><h1>At a glance, for your staff</h1><div class=sm>"+esc(D.bill)+"</div><h2>The ask</h2><div class=box>"+esc($("blts-lp-ask").value)+"</div>"+($("blts-lp-quote").value.trim()?"<h2>Quote</h2><div class=q>"+esc($("blts-lp-quote").value)+"</div>":"")'
	. '+"<h2>Six bars: now and if it passes</h2><table><tr><th>Bar</th><th>Now</th><th>If passed</th><th>Change</th></tr>"+rows+"</table><p><b>"+c.b+" better \\u00b7 "+c.s+" no change \\u00b7 "+c.w+" worse</b> (higher is better)</p>"'
	. '+(life?"<h2>How life will be better</h2><ul>"+life+"</ul>":"")+"<h2>Where it stands</h2><p>"+esc(D.where_it_stands)+"</p><h2>Rules</h2><p>"+esc(D.rules)+"</p>"'
	. '+"<p class=sm>Sources: "+esc((D.sources||[]).join("; "))+". Data as of "+esc(D.data_as_of)+".</p><p class=sm>"+esc(D.push_back)+"</p><div class=foot>BlueprintLiberty.com \\u00b7 RuntimeRepublic.com</div></div>";'
	. 'var w=window.open("","_blank");if(!w){$("blts-lp-msg").textContent="Allow pop-ups for this site to make the PDF.";return}'
	. 'w.document.write("<!doctype html><html><head><meta charset=utf-8><title>My letter</title><style>"+css+"</style></head><body>"+front+back+"<"+"script>setTimeout(function(){window.print()},300)<"+"/script></body></html>");w.document.close();'
	. '$("blts-lp-msg").textContent="Your PDF is open in a new tab. Print it double-sided, sign it, mail it, then click I sent it."}'
	// wire
	. 'function wire(){var box=$("blts-lp");if(!box||box.dataset.wired)return;box.dataset.wired=1;var D=JSON.parse(box.dataset.lp);'
	. 'function re(){$("blts-lp-prompt").value=prompt(D)}re();$("blts-lp-nopdf").addEventListener("change",re);'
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
	. 'sel.addEventListener("change",function(){var o=D.officials[this.value];if(!o)return;$("blts-lp-to").value=(o.title?o.title+" ":"")+o.name;$("blts-lp-toaddr").value=o.address||"";var r=document.querySelector("input[name=blts-lp-ch][value="+(o.chamber==="senate"?"senate":"house")+"]");if(r)r.checked=true;save(D)})}'
	. 'count(D);$("blts-lp-pdf").addEventListener("click",function(){pdf(D)})}'
	// fill step 5 hidden fields from this browser's session
	. 'window.bltsLpAfter=function(){wire();var s=sget("blts_lp"),f=document.querySelector(".blts-walk-act[data-do=log]");if(!s||!f)return;'
	. 'function put(n,v){var i=f.querySelector("input[name="+n+"]");if(!i){i=document.createElement("input");i.type="hidden";i.name=n;f.appendChild(i)}i.value=v}'
	. 'put("svc",s.svc||"");put("chamber",s.ch||"");put("bars",JSON.stringify(s.bars||{}));var o=f.querySelector("input[name=office]");if(o&&!o.value&&s.to)o.value=s.to};'
	. 'if(document.readyState!=="loading")window.bltsLpAfter();else document.addEventListener("DOMContentLoaded",window.bltsLpAfter)})();</script>';
}
