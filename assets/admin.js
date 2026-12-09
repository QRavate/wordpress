/* QRavate: first sync of the catalogue, batch by batch, from the settings page (does not rely on WP-Cron). */
( function () {
	'use strict';
	var box = document.querySelector( '.qravate-sync' );
	if ( ! box || ! window.qravateSync ) {
		return;
	}
	var config = window.qravateSync;
	var button = box.querySelector( '.qravate-sync-start' );
	var bar = box.querySelector( '.qravate-progress' );
	var result = box.querySelector( '.qravate-sync-result' );
	var total = parseInt( box.getAttribute( 'data-total' ), 10 ) || 0;

	function format( text, values ) {
		var i = 0;
		return text.replace( /%(\d\$)?[ds]/g, function ( match, position ) {
			var index = position ? parseInt( position, 10 ) - 1 : i++;
			return String( values[ index ] );
		} );
	}

	function post( fields ) {
		var body = new URLSearchParams( fields );
		body.append( 'action', 'qravate_sync_batch' );
		body.append( 'nonce', config.nonce );
		return fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( res ) {
			return res.json();
		} );
	}

	function run( restart ) {
		var counts = { active: 0, waiting: 0, errors: 0 };
		var processed = 0;
		button.disabled = true;
		bar.hidden = false;
		bar.value = 0;
		result.textContent = format( config.text.running, [ 0, total ] );

		function step( fields ) {
			post( fields ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( res && res.data && res.data.message ? res.data.message : '' );
				}
				var data = res.data;
				counts.active += data.active;
				counts.waiting += data.waiting;
				counts.errors += data.errors;
				processed += data.sent + data.errors;
				bar.value = Math.min( processed, total );
				result.textContent = format( config.text.running, [ Math.min( processed, total ), total ] );
				if ( data.done ) {
					result.textContent = format( config.text.done, [ counts.active, counts.waiting, counts.errors ] );
					window.setTimeout( function () {
						window.location.reload();
					}, 2500 );
					return;
				}
				step( { after: data.after } );
			} ).catch( function ( error ) {
				result.textContent = format( config.text.failed, [ error.message ] );
				button.disabled = false;
			} );
		}
		step( restart ? { restart: '1' } : {} );
	}

	button.addEventListener( 'click', function () {
		run( box.getAttribute( 'data-autostart' ) !== '1' );
	} );
	// Right after the connection, the first sync starts by itself.
	if ( box.getAttribute( 'data-autostart' ) === '1' && /[?&]qravate_msg=connected/.test( window.location.search ) ) {
		run( false );
	}
}() );
