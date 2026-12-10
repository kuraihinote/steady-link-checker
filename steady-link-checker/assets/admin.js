/* Steady Link Checker admin. */
( function () {
	'use strict';
	var cfg = window.steadyLC;
	var button = document.getElementById( 'steady-lc-scan' );
	var status = document.getElementById( 'steady-lc-status' );

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( '.steady-lc-confirm' ) : null;
		if ( link && ! window.confirm( link.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	if ( ! cfg || ! button || ! status ) {
		return;
	}

	function step( restart ) {
		var body = new window.FormData();
		body.append( 'action', 'steady_lc_run' );
		body.append( 'nonce', cfg.nonce );
		if ( restart ) {
			body.append( 'restart', '1' );
		}
		window.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( 'scan' );
				}
				var data = json.data;
				if ( data.running || data.due > 0 ) {
					status.textContent = data.running && ! data.due ? cfg.i18n.indexing : cfg.i18n.progress.replace( '%1$s', String( data.due ) );
					step( false );
				} else {
					status.textContent = cfg.i18n.done;
					window.location.reload();
				}
			} )
			.catch( function () {
				status.textContent = cfg.i18n.error;
				button.disabled = false;
			} );
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		status.textContent = cfg.i18n.indexing;
		step( true );
	} );
}() );
