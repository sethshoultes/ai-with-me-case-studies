/*
 * The cards layout's stacked view. The list renders every card whole, so with this script off
 * each one shows in full and its links work. The script opens the first card and stacks the others: a click or tap,
 * Enter or Space on a stacked card opens it in place and the one that was open goes back into the stack, with no page
 * load and no new address. With a fine pointer, resting on a stacked card opens it too, unless the open card's video is
 * playing. Switching away from a playing card puts its cover back, so only the open card's video ever plays.
 */
( function ( root ) {
	'use strict';

	if ( ! root || ! root.document ) {
		return;
	}

	var doc = root.document;
	var LIST = '.aiwm-cs-stack';
	var LIVE = 'aiwm-cs-stack--live';
	var OPEN = 'is-open';
	var MARK = 'data-aiwm-cs-stack';
	var HOVER_DELAY = 150;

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

	function one( list ) {
		var cards = items( list );
		if ( list.hasAttribute( MARK ) || cards.length < 2 ) {
			return;
		}
		list.setAttribute( MARK, '' );

		// Each card's cover as it was rendered, to put back when the card closes.
		var covers = cards.map( function ( item ) {
			var frame = item.querySelector( '.aiwm-cs-frame' );
			return frame ? Array.prototype.map.call( frame.childNodes, function ( node ) {
				return node.cloneNode( true );
			} ) : [];
		} );
		var timer = null;
		var pending = null; // The stacked card a hover is waiting to open.
		var pointer = null; // Where the pointer last was, as the list saw it.
		var still = null; // Where it was when a card last opened.

		function current() {
			return cards.filter( function ( item ) {
				return item.classList.contains( OPEN );
			} )[ 0 ] || null;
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
			// A stacked card is one stop for the keyboard: its title.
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

		function open( item, focus ) {
			var was = current();
			if ( was === item ) {
				return;
			}
			if ( was ) {
				close( was );
			}
			mark( item, true );
			// First in the page too, not only on screen, so Tab goes from the open card to the stacked ones.
			if ( list.firstElementChild !== item ) {
				list.insertBefore( item, list.firstElementChild );
			}
			still = pointer ? { x: pointer.x, y: pointer.y } : null;
			if ( focus ) {
				var h = heading( item );
				if ( h ) {
					h.setAttribute( 'tabindex', '-1' );
					h.focus( { preventScroll: true } );
				}
				reveal( item );
			}
		}

		// On a phone the opened card moves to the top of the list, often above the screen: bring its top, with the
		// video, into view (the stylesheet's scroll-margin keeps it clear of a sticky header).
		function reveal( item ) {
			var top = item.getBoundingClientRect().top;
			if ( typeof item.scrollIntoView === 'function' && ( top < 0 || top > root.innerHeight / 2 ) ) {
				var still = typeof root.matchMedia === 'function' && root.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
				item.scrollIntoView( { block: 'start', behavior: still ? 'auto' : 'smooth' } );
			}
		}

		// The stacked card an event is about, or null.
		function stacked( target ) {
			var item = target && target.closest ? target.closest( 'li' ) : null;
			return item && item.parentNode === list && ! item.classList.contains( OPEN ) ? item : null;
		}

		list.addEventListener( 'click', function ( event ) {
			if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
				return;
			}
			var item = stacked( event.target );
			if ( ! item ) {
				return;
			}
			event.preventDefault();
			pointer = { x: event.clientX, y: event.clientY };
			open( item, true );
		} );

		list.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Enter' && event.key !== ' ' ) {
				return;
			}
			var item = stacked( event.target );
			if ( ! item ) {
				return;
			}
			event.preventDefault();
			open( item, true );
		} );

		// Opening a card moves the others, so a pointer that has not moved can end up over a different stacked card, and
		// the browser reports that as a hover. A hover counts only once the pointer has moved from where it was when a
		// card last opened, so one click never sets off a second switch.
		function intend( event ) {
			pointer = { x: event.clientX, y: event.clientY };
			var item = stacked( event.target );
			var moved = ! still || Math.abs( pointer.x - still.x ) >= 4 || Math.abs( pointer.y - still.y ) >= 4;
			if ( ! item || ! moved || pending === item ) {
				return;
			}
			root.clearTimeout( timer );
			pending = item;
			timer = root.setTimeout( function () {
				pending = null;
				var was = current();
				if ( item.isConnected && ! item.classList.contains( OPEN ) && ! ( was && playing( was ) ) ) {
					open( item, false );
				}
			}, HOVER_DELAY );
		}

		var canHover = typeof root.matchMedia === 'function' && root.matchMedia( '(hover: hover) and (pointer: fine)' ).matches;
		if ( canHover ) {
			list.addEventListener( 'mouseover', intend );
			list.addEventListener( 'mousemove', intend );
			list.addEventListener( 'mouseout', function ( event ) {
				var item = stacked( event.target );
				if ( item && ! item.contains( event.relatedTarget ) ) {
					root.clearTimeout( timer );
					pending = null;
				}
			} );
		}

		cards.forEach( function ( item, index ) {
			mark( item, 0 === index );
		} );
		list.classList.add( LIVE );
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
