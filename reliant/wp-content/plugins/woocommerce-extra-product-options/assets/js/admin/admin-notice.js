( function( window, document, $ ) {
	'use strict';

	var TCEPOADMINNOTICEJS = window.TCEPOADMINNOTICEJS;

	if ( ! TCEPOADMINNOTICEJS ) {
		return;
	}

	// document ready
	$( function() {
		$( document ).on( 'click', '.tcepo-admin-notice .notice-dismiss', function() {
			$.post( TCEPOADMINNOTICEJS.ajaxurl, {
				action: 'tcepo_dismiss_admin_notice',
				nonce: TCEPOADMINNOTICEJS.nonce
			} );
		} );
	} );
}( window, document, window.jQuery ) );
