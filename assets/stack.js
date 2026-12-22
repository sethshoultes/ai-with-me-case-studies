/*
 * The cards layout as a horizontal accordion. The list renders every card whole, so with this script off each one shows
 * in full and its links work. The script opens the first card and closes the others.
 *
 * In a list 640px wide or more (its own width, not the screen's) the cards sit in one row: the open card wide on the
 * left, each closed card a narrow column on the right with its cover and its title under it. Opening a column swaps it
 * with the open card, so the opened card takes the wide spot and the one that was open takes its column, and Tab order
 * matches what shows. The row keeps one height whichever card is open: the script measures the row with each card
 * open and holds the tallest. In a narrower list the cards stack, and opening one opens it in place and closes the other.
 *
 * A click or tap, Enter or Space opens a closed card, with no page load and no new address, and focus moves to its
 * heading. A click on a closed card's cover opens the card; it does not play there. In the row, with a fine pointer,
 * resting on a column for HOVER_DELAY opens it too, unless the open card's video is playing. Switching away from a
 * playing card puts its cover back, so only the open card's video ever plays.
 */
( function ( root ) {
	'use strict';

	if ( ! root || ! root.document ) {
		return;
	}

	var doc = root.document;
	var LIST = '.aiwm-cs-stack';
	var LIVE = 'aiwm-cs-stack--live';
	var ROW = 'aiwm-cs-stack--row';
	var MEASURING = 'aiwm-cs-stack--measuring';
	var ROW_HEIGHT = '--aiwm-cs-row-height';
	var OTHERS = '--aiwm-cs-others';
	var OPEN = 'is-open';
	var MARK = 'data-aiwm-cs-stack';
	var HOVER_DELAY = 300;
	var ROW_MIN = 640; // The list's width, in CSS pixels, from which the cards sit in one row.

	function items( list ) {
		return Array.prototype.filter.call( list.children, function ( child ) {
			return child.tagName === 'LI';
		} );
	}

	function titleLink( item ) {
		return item.querySelector( '.aiwm-cs-card-title a' );
	}

	function heading( item ) {
		return item.querySelector( '.aiwm-cs-card-title' );
	}

	// A card's video is playing once the click-to-load script has swapped its cover for a player.
	function playing( item ) {
		var frame = item.querySelector( '.aiwm-cs-frame' );
		return !! frame && ! frame.querySelector( 'a.aiwm-cs-play' ) && !! frame.querySelector( 'iframe, video' );
	}

	// Puts a where b was and b where a was.
	function swap( list, a, b ) {
		var after = a.nextSibling;
		list.insertBefore( a, b );
		list.insertBefore( b, after === b ? a : after );
	}

	function one( list ) {
		var cards = items( list );
		if ( list.hasAttribute( MARK ) || cards.length < 2 ) {
			return;
		}
		list.setAttribute( MARK, '' );
		// The block's own box, whose width decides the layout (the stylesheet's container is the same element).
		var box = list.closest( '.aiwm-cs-list--cards' ) || list.parentElement || list;

		// Each card's cover as it was rendered, to put back when the card closes.
		var covers = cards.map( function ( item ) {
			var frame = item.querySelector( '.aiwm-cs-frame' );
			return frame ? Array.prototype.map.call( frame.childNodes, function ( node ) {
				return node.cloneNode( true );
			} ) : [];
		} );
		var timer = null;
		var pending = null; // The column a hover is waiting to open.
		var pointer = null; // Where the pointer last was, as the list saw it.
		var still = null; // Where it was when a card last opened.
		var rested = null; // The card that took the opened card's column, under a pointer that has not left it yet.
		var width = -1; // The box's width the layout was last set for.

		function current() {
			return cards.filter( function ( item ) {
				return item.classList.contains( OPEN );
			} )[ 0 ] || null;
		}

		function row() {
			return list.classList.contains( ROW );
		}

		function mark( item, open ) {
			item.classList.toggle( OPEN, open );
			var link = titleLink( item );
			if ( link ) {
				if ( open ) {
					link.removeAttribute( 'role' );
					link.removeAttribute( 'aria-expanded' );
				} else {
					link.setAttribute( 'role', 'button' );
					link.setAttribute( 'aria-expanded', 'false' );
				}
			}
			// A closed card is one stop for the keyboard: its title.
			var play = item.querySelector( 'a.aiwm-cs-play' );
			if ( play ) {
				if ( open ) {
					play.removeAttribute( 'tabindex' );
				} else {
					play.setAttribute( 'tabindex', '-1' );
				}
			}
		}

		function close( item ) {
			if ( playing( item ) ) {
				var frame = item.querySelector( '.aiwm-cs-frame' );
				var stored = covers[ cards.indexOf( item ) ];
				frame.replaceChildren.apply( frame, stored.map( function ( node ) {
					return node.cloneNode( true );
				} ) );
			}
			mark( item, false );
		}

		// The row's height with each card open in turn, the tallest held as the row's least height, so the row never
		// changes height when another card opens. Classes only, and with no transition, so nothing shows or animates.
		function measure() {
			if ( ! row() ) {
				list.style.removeProperty( ROW_HEIGHT );
				return;
			}
			var open = current();
			var tallest = 0;
			list.classList.add( MEASURING );
			list.style.removeProperty( ROW_HEIGHT );
			cards.forEach( function ( item ) {
				cards.forEach( function ( card ) {
					card.classList.toggle( OPEN, card === item );
				} );
				tallest = Math.max( tallest, list.getBoundingClientRect().height || 0 );
			} );
			cards.forEach( function ( card ) {
				card.classList.toggle( OPEN, card === open );
			} );
			if ( tallest > 0 ) {
				list.style.setProperty( ROW_HEIGHT, Math.ceil( tallest ) + 'px' );
			}
			void list.offsetWidth; // Settle the open card's width before transitions come back.
			list.classList.remove( MEASURING );
		}

		// Row or stack, by the box's width. Into the row, the open card moves to the wide spot, first.
		function layout() {
			var now = box.clientWidth;
			if ( now === width ) {
				return;
			}
			width = now;
			var wide = now >= ROW_MIN;
			list.classList.toggle( ROW, wide );
			var open = current();
			if ( wide && open && list.firstElementChild !== open ) {
				swap( list, list.firstElementChild, open );
			}
			measure();
		}

		function open( item, focus ) {
			var was = current();
			if ( was === item ) {
				return;
			}
			var from = row() ? item.getBoundingClientRect().width : 0;
			if ( was ) {
				close( was );
			}
			mark( item, true );
			if ( row() && was ) {
				// The opened card takes the wide spot and the one that was open takes its column.
				swap( list, was, item );
				rested = was;
				grow( item, from );
			}
			still = pointer ? { x: pointer.x, y: pointer.y } : null;
			if ( focus ) {
				var h = heading( item );
				if ( h ) {
					h.setAttribute( 'tabindex', '-1' );
					h.focus( { preventScroll: true } );
				}
				if ( ! row() ) {
					reveal( item );
				}
			}
		}

		// The opened card widens from its column's width to the wide spot (the stylesheet's transition; none with
		// reduced motion), pushing the columns back to the right.
		function grow( item, from ) {
			if ( ! from ) {
				return;
			}
			list.classList.add( MEASURING );
			item.style.flexBasis = from + 'px';
			void item.offsetWidth;
			list.classList.remove( MEASURING );
			item.style.removeProperty( 'flex-basis' );
		}

		// In the stack, an opened card can sit above the screen once the one above it closes: bring its top, with the
		// video, into view (the stylesheet's scroll-margin keeps it clear of a sticky header).
		function reveal( item ) {
			var top = item.getBoundingClientRect().top;
			if ( typeof item.scrollIntoView === 'function' && ( top < 0 || top > root.innerHeight / 2 ) ) {
				var calm = typeof root.matchMedia === 'function' && root.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
				item.scrollIntoView( { block: 'start', behavior: calm ? 'auto' : 'smooth' } );
			}
		}

		// The closed card an event is about, or null.
		function closed( target ) {
			var item = target && target.closest ? target.closest( 'li' ) : null;
			return item && item.parentNode === list && ! item.classList.contains( OPEN ) ? item : null;
		}

		list.addEventListener( 'click', function ( event ) {
			if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
				return;
			}
			var item = closed( event.target );
			if ( ! item ) {
				return;
			}
			// Handled here, so the click-to-load script stays out: a closed card's cover opens the card, never plays.
			event.preventDefault();
			pointer = { x: event.clientX, y: event.clientY };
			open( item, true );
		} );

		list.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Enter' && event.key !== ' ' ) {
				return;
			}
			var item = closed( event.target );
			if ( ! item ) {
				return;
			}
			event.preventDefault();
			open( item, true );
		} );

		// Opening a column puts the card that was open in that column, under a pointer that has not moved, and the
		// browser reports that as a hover. So a hover counts only once the pointer has moved from where it was when a
		// card last opened, and never on the card that just took the pointer's column until the pointer leaves it.
		function intend( event ) {
			pointer = { x: event.clientX, y: event.clientY };
			var item = closed( event.target );
			var moved = ! still || Math.abs( pointer.x - still.x ) >= 4 || Math.abs( pointer.y - still.y ) >= 4;
			if ( ! row() || ! item || ! moved || item === rested || pending === item ) {
				return;
			}
			root.clearTimeout( timer );
			pending = item;
			timer = root.setTimeout( function () {
				pending = null;
				var was = current();
				if ( row() && item.isConnected && ! item.classList.contains( OPEN ) && ! ( was && playing( was ) ) ) {
					open( item, false );
				}
			}, HOVER_DELAY );
		}

		var canHover = typeof root.matchMedia === 'function' && root.matchMedia( '(hover: hover) and (pointer: fine)' ).matches;
		if ( canHover ) {
			list.addEventListener( 'mouseover', intend );
			list.addEventListener( 'mousemove', intend );
			list.addEventListener( 'mouseout', function ( event ) {
				var item = event.target && event.target.closest ? event.target.closest( 'li' ) : null;
				if ( ! item || item.parentNode !== list || item.contains( event.relatedTarget ) ) {
					return;
				}
				if ( item === rested ) {
					rested = null;
				}
				if ( item === pending ) {
					root.clearTimeout( timer );
					pending = null;
				}
			} );
		}

		cards.forEach( function ( item, index ) {
			mark( item, 0 === index );
		} );
		list.style.setProperty( OTHERS, String( cards.length - 1 ) );
		list.classList.add( LIVE );
		layout();

		if ( typeof root.ResizeObserver === 'function' ) {
			new root.ResizeObserver( layout ).observe( box );
		} else {
			root.addEventListener( 'resize', layout );
		}
		// A cover's image or the page's fonts arriving late change the cards' heights: measure again.
		list.addEventListener( 'load', measure, true );
		root.addEventListener( 'load', measure );
	}

	function start() {
		Array.prototype.forEach.call( doc.querySelectorAll( LIST ), one );
	}

	root.aiwmCsStack = { start: start };

	if ( doc.readyState === 'loading' ) {
		doc.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )( typeof window === 'undefined' ? null : window );
