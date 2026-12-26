/*
 * Keep the Commmerce page current while something is moving (the
 * connection check, or the import), the way the Shopify app's page does:
 * reload every few seconds, and stop once nothing is in progress. Only
 * reloads this page; sends nothing anywhere.
 */
( function () {
	var page = document.querySelector( '.cmc[data-cmc-refresh]' );
	if ( ! page ) {
		return;
	}
	var seconds = parseInt( page.getAttribute( 'data-cmc-refresh' ), 10 ) || 5;
	window.setTimeout( function () {
		var url = new URL( window.location.href );
		/* Drop one-off messages so a reload does not repeat them. */
		[ 'success', 'user_id', 'commmerce_linked', 'reason', 'commmerce_error', 'commmerce_notice', '_wpnonce' ].forEach( function ( k ) {
			url.searchParams.delete( k );
		} );
		window.location.replace( url.toString() );
	}, seconds * 1000 );
}() );
