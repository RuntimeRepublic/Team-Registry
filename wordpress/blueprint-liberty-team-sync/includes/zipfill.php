<?php
/**
 * Sign-up and profile edit helpers.
 * 0.44.0: typing a 5-digit ZIP fills in "County, State" for any U.S. county.
 * 0.46.0: the ZIP table is written into the page itself (no separate file request), because some
 * browsers and SiteGround's bot check blocked the file. The lookup still runs only in the browser;
 * the ZIP is never sent anywhere. A county the member typed by hand is never overwritten.
 * 0.46.0: on the sign-up form, the Complete Sign Up button turns dark blue with a check mark
 * once every required box is filled in correctly.
 */

defined( 'ABSPATH' ) || exit;

/** True on the BuddyPress sign-up page or the member's own profile edit page. */
function blts_zipfill_wanted() {
	if ( function_exists( 'bp_is_register_page' ) && bp_is_register_page() ) {
		return true;
	}
	return function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && bp_is_my_profile();
}

/** The compact ZIP table (assets/zip-county.json): {c:[county names], g:[ZIPs run together per county]}. */
function blts_zip_table_raw() {
	$raw = @file_get_contents( dirname( __DIR__ ) . '/assets/zip-county.json' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return is_string( $raw ) ? $raw : '';
}

add_action( 'wp_footer', function () {
	if ( ! blts_zipfill_wanted() || ! function_exists( 'blts_field_id' ) ) {
		return;
	}
	$zip    = (int) blts_field_id( BLTS_ZIP_FIELD );
	$county = (int) blts_field_id( BLTS_COUNTY_FIELD );
	$raw    = blts_zip_table_raw();
	if ( ! $zip || ! $county || '' === $raw ) {
		return;
	}
	$register = function_exists( 'bp_is_register_page' ) && bp_is_register_page();
	?>
	<style>
	.caps-warning .caps-icon svg,.caps-icon svg{width:16px!important;height:16px!important}
	.blts-zipnote{font-size:13px;margin:4px 0 0;color:#1b2a4a}
	#signup-form #submit.blts-ready,#signup_submit.blts-ready,#buddypress #signup-form input[type=submit].blts-ready{background:#1b2a4a!important;color:#fff!important;border:2px solid #D4A017!important;font-weight:bold}
	</style>
	<script type="application/json" id="blts-zipdata"><?php echo str_replace( '</', '<\/', $raw ); // phpcs:ignore WordPress.Security.EscapeOutput -- our own static JSON file. ?></script>
	<script>
	(function(){
		var z=document.getElementById('field_<?php echo (int) $zip; ?>'),c=document.getElementById('field_<?php echo (int) $county; ?>');
		if(!z||!c)return;
		var map=null,note=document.createElement('p');
		note.className='blts-zipnote';note.setAttribute('aria-live','polite');
		c.parentNode.insertBefore(note,c.nextSibling);
		c.addEventListener('input',function(){c.removeAttribute('data-auto')});
		function load(){
			if(map)return map;
			try{
				var d=JSON.parse(document.getElementById('blts-zipdata').textContent);map={};
				for(var i=0;i<d.g.length;i++){for(var k=0;k<d.g[i].length;k+=5){map[d.g[i].substr(k,5)]=d.c[i]}}
			}catch(e){map={}}
			return map;
		}
		function fill(){
			var v=(z.value||'').replace(/\D/g,'');
			if(v.length!==5)return;
			if(c.value.trim()!==''){if(!c.hasAttribute('data-auto'))return}
			var name=load()[v];
			if(!name){note.textContent='We could not find that ZIP. Please type your county and state.';return}
			c.value=name;c.setAttribute('data-auto','1');
			note.textContent='Filled in from your ZIP. If it is wrong, just change it.';
		}
		z.addEventListener('input',fill);z.addEventListener('change',fill);fill();
		<?php if ( $register ) : ?>
		// Complete Sign Up turns dark blue with a check mark when everything required is right.
		var f=z.form,b=f?f.querySelector('input[type=submit],button[type=submit]'):null;
		if(!f||!b)return;
		var label=b.value||b.textContent;
		function val(sel){var e=f.querySelector(sel);return e?(e.value||'').trim():''}
		function ready(){
			var cs=val('#signup_username'),em=val('#signup_email'),pw=val('#pass1')||val('#signup_password');
			var csNote=document.querySelector('#signup_username + p'),csOk=cs.length>=3&&!(csNote&&/taken|not|use 3|letters and numbers only/i.test(csNote.textContent)&&!/free/i.test(csNote.textContent));
			var emOk=/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em),pwOk=pw.length>=8,zipOk=(z.value||'').replace(/\D/g,'').length===5;
			var weak=document.getElementById('pass-strength-result'),weakOk=!weak||!/\b(short|bad|mismatch)\b/.test(weak.className||'');
			var ok=csOk&&emOk&&pwOk&&zipOk&&weakOk;
			b.classList.toggle('blts-ready',ok);
			var t=ok?label+' \u2713':label;if(b.tagName==='INPUT'){b.value=t}else{b.textContent=t}
		}
		f.addEventListener('input',ready);f.addEventListener('change',ready);
		new MutationObserver(ready).observe(f,{subtree:true,childList:true,characterData:true});
		ready();
		<?php endif; ?>
	})();
	</script>
	<?php
} );
