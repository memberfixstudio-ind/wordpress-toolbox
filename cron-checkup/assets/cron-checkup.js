/**
 * Cron Checkup: stop a double click from sending the same change twice.
 * No confirmation is needed: a removed event can be put back on the same screen.
 */
( function () {
	'use strict';

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.classList || ! form.classList.contains( 'cc-action' ) ) {
			return;
		}

		if ( form.getAttribute( 'data-cc-sent' ) ) {
			event.preventDefault();
			return;
		}

		form.setAttribute( 'data-cc-sent', '1' );
		var button = form.querySelector( 'button' );
		if ( button ) {
			button.setAttribute( 'aria-disabled', 'true' );
		}
	} );

	// A page restored with the Back button keeps its JavaScript state, so unlock the buttons again.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( ! event.persisted ) {
			return;
		}
		Array.prototype.forEach.call( document.querySelectorAll( 'form.cc-action[data-cc-sent]' ), function ( form ) {
			form.removeAttribute( 'data-cc-sent' );
			var button = form.querySelector( 'button' );
			if ( button ) {
				button.removeAttribute( 'aria-disabled' );
			}
		} );
	} );
}() );
