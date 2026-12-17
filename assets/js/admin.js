( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '[data-copy-button]' );
		if ( ! btn ) {
			return;
		}
		var code = btn.parentNode.querySelector( '[data-copy]' );
		if ( code && navigator.clipboard ) {
			navigator.clipboard.writeText( code.textContent.trim() ).then( function () {
				var label = btn.textContent;
				btn.textContent = ( window.ostalAdmin && window.ostalAdmin.copied ) || 'Copied';
				setTimeout( function () {
					btn.textContent = label;
				}, 1500 );
			} );
		}
	} );
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( 'a[data-confirm]' );
		if ( link && ! window.confirm( link.dataset.confirm ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( form.dataset && form.dataset.confirm && ! window.confirm( form.dataset.confirm ) ) {
			e.preventDefault();
		}
	} );
}() );
