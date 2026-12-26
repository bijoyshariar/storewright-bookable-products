( function ( $ ) {
	'use strict';

	function toggleFields() {
		$( '.swbook-fields' ).toggleClass( 'swbook-is-off', ! $( '#_swbook_enabled' ).is( ':checked' ) );
	}

	$( function () {
		toggleFields();
		$( '#_swbook_enabled' ).on( 'change', toggleFields );
	} );
} )( jQuery );
