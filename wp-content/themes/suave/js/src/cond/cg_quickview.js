// quickview

;
( function( $ ) {
    "use strict";

    $( document ).ready( function(){

		$( '.cg-quick-view' ).click( function( e ) {

			$( this ).closest( '.cg-product-wrap' ).addClass( 'loading' );
	   		var product_id = $( this ).attr( 'data-id' );
	   		var data = { action: 'cg_quickview', productid: product_id };

	    	$.post(
	    		cg_ajax.cg_ajax_url, data, function( response ) {
	     		$.magnificPopup.open( {
	        	mainClass: 'cg-quick-view-mfp-lightbox',
	        	items: {
	          		src: '<div class="cg-quickview-product-pop">'+response+'</div>',
	          		type: 'inline'
	        	},
	        	callbacks: {
	        		open: function() {
	        			if ( typeof $.fn.wc_variation_form === 'function' ) {
	        				$('.cg-quickview-product-pop form').wc_variation_form();
	        			}
	        		},
	        		change: function() {
	        			if ( typeof $.fn.wc_variation_form === 'function' ) {
	        				$('.cg-quickview-product-pop form').wc_variation_form();
	        			}
	        		}
	        	},
	        	removalDelay: 300,
	      		});

	     	$( '.cg-product-wrap.loading' ).removeClass( 'loading' );
	    });
		    e.preventDefault();
		});

});
}( jQuery ) );
