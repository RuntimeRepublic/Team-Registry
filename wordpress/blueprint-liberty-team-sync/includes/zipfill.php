<?php
/**
 * 0.44.0: on the sign-up form and the profile edit form, typing a 5-digit ZIP fills in
 * "County, State" (for example 92501 to "Riverside County, CA"). The lookup runs in the
 * visitor's browser against a static file (assets/zip-county-us.json); the ZIP is never
 * sent anywhere. A ZIP can cross county lines, so the member confirms or changes it, and
 * a county the member typed by hand is never overwritten.
 */

defined( 'ABSPATH' ) || exit;

/** True on the BuddyPress sign-up page or the member's own profile edit page. */
function blts_zipfill_wanted() {
	if ( function_exists( 'bp_is_register_page' ) && bp_is_register_page() ) {
		return true;
	}
	return function_exists( 'bp_is_user_profile_edit' ) && bp_is_user_profile_edit() && bp_is_my_profile();
}

add_action( 'wp_footer', function () {
	if ( ! blts_zipfill_wanted() || ! function_exists( 'blts_field_id' ) ) {
		return;
	}
	$zip    = (int) blts_field_id( BLTS_ZIP_FIELD );
	$county = (int) blts_field_id( BLTS_COUNTY_FIELD );
	if ( ! $zip || ! $county ) {
		return;
	}
	$src = plugins_url( 'assets/zip-county-us.json', dirname( __FILE__ ) );
	?>
	<style>
	.caps-warning .caps-icon svg,.caps-icon svg{width:16px!important;height:16px!important}
	.blts-zipnote{font-size:13px;margin:4px 0 0;color:#1b2a4a}
	</style>
	<script>
	(function(){
		var z=document.getElementById('field_<?php echo (int) $zip; ?>'),c=document.getElementById('field_<?php echo (int) $county; ?>');
		if(!z||!c)return;
		var data=null,busy=false,note=document.createElement('p');
		note.className='blts-zipnote';note.setAttribute('aria-live','polite');
		c.parentNode.insertBefore(note,c.nextSibling);
		c.addEventListener('input',function(){c.removeAttribute('data-auto')});
		function fill(){
			var v=(z.value||'').replace(/\D/g,'');
			if(v.length!==5)return;
			if(c.value.trim()!==''){if(!c.hasAttribute('data-auto'))return}
			var i=data.z[v];
			if(i===undefined){note.textContent='We could not find that ZIP. Please type your county and state.';return}
			c.value=data.c[i];c.setAttribute('data-auto','1');
			note.textContent='Filled in from your ZIP. If it is wrong, just change it.';
		}
		function go(){
			if(data){fill();return}
			if(busy)return;busy=true;
			// 0.44.1: send the site's own cookies (same-origin), so SiteGround's bot check lets the request through.
			fetch(<?php echo wp_json_encode( $src ); ?>,{credentials:'same-origin',cache:'force-cache'}).then(function(r){if(!r.ok)throw 0;return r.json()}).then(function(j){if(!j||!j.z)throw 0;data=j;fill()}).catch(function(){busy=false;note.textContent='Please type your county and state.'});
		}
		z.addEventListener('input',go);z.addEventListener('change',go);
		if((z.value||'').replace(/\D/g,'').length===5)go();
	})();
	</script>
	<?php
} );
