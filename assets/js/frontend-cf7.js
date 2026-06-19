/**
 * Client-side redirect listener for Contact Form 7 integration.
 */
document.addEventListener( 'wpcf7mailsent', function( event ) {
	if ( event.detail.apiResponse && event.detail.apiResponse.whatsapp_redirect_url ) {
		// Small delay (800ms) to let the success tick message show, then redirect
		setTimeout( function() {
			window.location.href = event.detail.apiResponse.whatsapp_redirect_url;
		}, 800 );
	}
}, false );
