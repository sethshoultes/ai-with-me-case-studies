/**
 * Previous and Next buttons for a case-study scroll row. Scrolling itself stays native (the region is focusable and
 * scrolls with arrow keys, a wheel or a swipe); this only adds the two buttons, and only to a row that overflows. One
 * card per press, smooth only when the reader has not asked for reduced motion. The listeners are each button's click,
 * one passive scroll per row, which keeps the buttons' disabled state, and one focusin per row, which brings a card cut
 * at an edge into view when it takes keyboard focus; nothing else.
 *
 * On load it enhances every row outside a single view (swap.js enhances that one after each swap). Under Node (the
 * tests) the file exports enhance() and does nothing else.
 */
( function ( root ) {
	'use strict';

	var MARK = 'data-aiwm-cs-enhanced';
	var made = 0;

	function labels() {
		var given = root && root.aiwmCsScroller ? root.aiwmCsScroller : {};
		return {
			previous: given.previous || 'Previous',
			next: given.next || 'Next',
			previousLabel: given.previousLabel || 'Previous jobs',
			nextLabel: given.nextLabel || 'Next jobs',
		};
	}

	// Sideways when the row overflows sideways, else up and down (Related's column on a wide screen).
	function sideways( region ) {
		return region.scrollWidth > region.clientWidth;
	}

	function overflows( region ) {
		return sideways( region ) || region.scrollHeight > region.clientHeight;
	}

	// The distance from one card to the next, gap included; one card's size when there is only one.
	function step( region, across ) {
		var items = region.querySelectorAll( 'li' );
		if ( items.length > 1 ) {
			// Absolute, as a right-to-left row's cards run leftwards.
			var d = Math.abs( across ? items[ 1 ].offsetLeft - items[ 0 ].offsetLeft : items[ 1 ].offsetTop - items[ 0 ].offsetTop );
			if ( d > 0 ) {
				return d;
			}
		}
		if ( items.length ) {
			return across ? items[ 0 ].offsetWidth : items[ 0 ].offsetHeight;
		}
		return across ? region.clientWidth : region.clientHeight;
	}

	function behavior( win ) {
		return win && win.matchMedia && win.matchMedia( '(prefers-reduced-motion: no-preference)' ).matches ? 'smooth' : 'auto';
	}

	function button( doc, text, label, controls ) {
		var b = doc.createElement( 'button' );
		b.type = 'button';
		b.className = 'aiwm-cs-scroller-button';
		b.textContent = text;
		b.setAttribute( 'aria-label', label );
		b.setAttribute( 'aria-controls', controls );
		return b;
	}

	function one( region ) {
		region.setAttribute( MARK, '' );
		if ( ! overflows( region ) ) {
			return;
		}
		var doc = region.ownerDocument;
		var win = doc.defaultView;
		var text = labels();
		if ( ! region.id ) {
			made += 1;
			region.id = 'aiwm-cs-scroller-' + made;
		}
		var previous = button( doc, text.previous, text.previousLabel, region.id );
		var next = button( doc, text.next, text.nextLabel, region.id );
		var nav = doc.createElement( 'div' );
		nav.className = 'aiwm-cs-scroller-nav';
		nav.appendChild( previous );
		nav.appendChild( next );
		region.parentNode.insertBefore( nav, region.nextSibling );

		// A right-to-left row scrolls from 0 down to a negative scrollLeft; "how far in" is its size either way.
		function rtl() {
			return 'rtl' === win.getComputedStyle( region ).direction;
		}

		function update() {
			var across = sideways( region );
			var at = across ? Math.abs( region.scrollLeft ) : region.scrollTop;
			var end = across ? region.scrollWidth - region.clientWidth : region.scrollHeight - region.clientHeight;
			previous.disabled = at <= 1;
			next.disabled = at >= end - 1;
			region.classList.toggle( 'aiwm-cs-scroller--more', at < end - 1 );
		}

		function go( sign ) {
			var across = sideways( region );
			var by = sign * step( region, across ) * ( across && rtl() ? -1 : 1 );
			region.scrollBy( { left: across ? by : 0, top: across ? 0 : by, behavior: behavior( win ) } );
		}

		previous.addEventListener( 'click', function () {
			go( -1 );
		} );
		next.addEventListener( 'click', function () {
			go( 1 );
		} );
		// A card that takes keyboard focus while cut at an edge comes into view at its own snap point, at once, so
		// scroll snapping has nothing to pull back and the row stays put when focus moves on to the buttons.
		// Read from the card's and the row's boxes on screen, so it holds in a right-to-left row too, where the start
		// edge is the right one and scrollLeft runs negative; the browser clamps the scroll at the row's ends.
		function reveal( event ) {
			var li = event.target.closest ? event.target.closest( 'li' ) : null;
			if ( ! li || ! region.contains( li ) ) {
				return;
			}
			var card = li.getBoundingClientRect();
			var row = region.getBoundingClientRect();
			var style = win.getComputedStyle( region );
			var pad = function ( side ) {
				return parseFloat( style[ 'scrollPadding' + side ] ) || 0;
			};
			var across = sideways( region );
			var cut = across ? card.left < row.left || card.right > row.right : card.top < row.top || card.bottom > row.bottom;
			if ( ! cut ) {
				return;
			}
			var by;
			if ( ! across ) {
				by = card.top - row.top - pad( 'Top' );
			} else if ( rtl() ) {
				by = card.right - row.right + pad( 'Right' );
			} else {
				by = card.left - row.left - pad( 'Left' );
			}
			region.scrollBy( { left: across ? by : 0, top: across ? 0 : by, behavior: 'instant' } );
		}

		region.addEventListener( 'scroll', update, { passive: true } );
		region.addEventListener( 'focusin', reveal );
		update();
	}

	// Every row in scope that is not enhanced yet.
	function enhance( scope ) {
		var regions = scope.querySelectorAll( '.aiwm-cs-scroller:not([' + MARK + '])' );
		Array.prototype.forEach.call( regions, one );
	}

	if ( typeof module === 'object' && module.exports ) {
		module.exports = { enhance: enhance };
		return;
	}

	root.aiwmCsEnhance = enhance;

	function start() {
		var regions = root.document.querySelectorAll( '.aiwm-cs-scroller:not([' + MARK + '])' );
		Array.prototype.forEach.call( regions, function ( region ) {
			if ( ! region.closest( '.aiwm-cs-single' ) ) {
				one( region );
			}
		} );
	}

	if ( root.document.readyState === 'loading' ) {
		root.document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )( typeof window === 'undefined' ? null : window );
