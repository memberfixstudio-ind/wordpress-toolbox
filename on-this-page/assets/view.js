/**
 * Front end of the On This Page block: marks the link of the section being read.
 *
 * Without this script every link still works; it only adds aria-current and a
 * highlight. No dependencies, loaded with defer only on pages that show the block.
 */
( function () {
	var nav = document.querySelector( '.wp-block-on-this-page-toc' );
	if ( ! nav || ! ( 'IntersectionObserver' in window ) ) {
		return;
	}

	// Each link paired with the heading it points to.
	var pairs = Array.prototype.slice
		.call( nav.querySelectorAll( 'a[href^="#"]' ) )
		.map( function ( link ) {
			var id;
			try {
				id = decodeURIComponent( link.getAttribute( 'href' ).slice( 1 ) );
			} catch ( e ) {
				return null;
			}
			var target = document.getElementById( id );
			return target ? { link: link, target: target } : null;
		} )
		.filter( Boolean );

	if ( ! pairs.length ) {
		return;
	}

	var visible = new Set();

	function mark() {
		var current = null;

		// The first heading on screen wins; if none is, the last one scrolled past.
		for ( var i = 0; i < pairs.length; i++ ) {
			if ( visible.has( pairs[ i ].target ) ) {
				current = pairs[ i ];
				break;
			}
			if ( pairs[ i ].target.getBoundingClientRect().top < 0 ) {
				current = pairs[ i ];
			}
		}

		pairs.forEach( function ( pair ) {
			if ( pair === current ) {
				pair.link.setAttribute( 'aria-current', 'location' );
			} else {
				pair.link.removeAttribute( 'aria-current' );
			}
		} );
	}

	var observer = new IntersectionObserver(
		function ( entries ) {
			entries.forEach( function ( entry ) {
				if ( entry.isIntersecting ) {
					visible.add( entry.target );
				} else {
					visible.delete( entry.target );
				}
			} );
			mark();
		},
		{ rootMargin: '0px 0px -60% 0px' }
	);

	pairs.forEach( function ( pair ) {
		observer.observe( pair.target );
	} );
} )();
