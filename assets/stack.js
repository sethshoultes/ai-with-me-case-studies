/*
 * The cards layout as a horizontal accordion. The list renders every card whole, so with this script off each one shows
 * in full and its links work. The script opens the first card and closes the others.
 *
 * In a list 640px wide or more (its own width, not the screen's) the cards sit in one row, each in its own place: the
 * open card wide and the others narrow columns with their cover and their title under it. Opening a column widens it
 * where it sits and narrows the others; no card ever changes places, so Tab order is the order shown. The row keeps
 * one height whichever card is open: the script measures the row with each card open and holds the tallest. In a
 * narrower list the cards stack, and opening one opens it in place and closes the other.
 *
 * A click or tap, Enter or Space opens a closed card, with no page load and no new address, and focus moves to its
 * heading. A click on a closed card's cover opens the card; it does not play there. In the row, with a fine pointer,
 * resting on a column for HOVER_DELAY opens it too, unless the open card's video is playing, and when the pointer leaves
 * the row for HOVER_DELAY a card that a hover opened gives the wide place back to the first card. A card opened by a
 * click, a tap or a key stays open. Switching away from a playing card puts its cover back, so only the open card's
 * video ever plays.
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
	var LEAVING = 'is-leaving'; // A closing card, in its open layout while its words and picture fade out.
	var ENTERING = 'is-entering'; // An opening card while its words and picture fade in.
	var SETTLING = 'is-settling'; // A closed card while its narrow layout fades in.
	var FADE_OUT = 600; // ms: the stylesheet's fade-out; then the card takes its narrow layout.
	var FADE_IN = 1300; // ms: the opening card's fade-in, its delay included.
	var SETTLE = 800; // ms: the narrow layout's fade-in.
	var MOVING = 1700; // ms: the stylesheet's 1.6 s width ease, and a frame or two.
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
		var byHover = false; // Whether the open card was opened by a hover, so leaving the row gives the first card back.
		var back = null; // The wait before that.
		var width = -1; // The box's width the layout was last set for.

		var leaving = []; // Cards fading out of their open layout, each with its timer.
		var timers = []; // [card, class, timer] for is-entering and is-settling, each taken off when its fade is over.

		// Puts a passing class on a card from the start, and takes it off after ms. The class is what runs the fade, so
		// only a card that changes fades, and a fade never runs again by itself.
		function pass( item, name, ms ) {
			drop( item, name );
			item.classList.add( name );
			timers.push( [ item, name, root.setTimeout( function () {
				drop( item, name );
			}, ms ) ] );
		}

		function drop( item, name ) {
			timers = timers.filter( function ( t ) {
				if ( t[ 0 ] === item && t[ 1 ] === name ) {
					root.clearTimeout( t[ 2 ] );
					return false;
				}
				return true;
			} );
			item.classList.remove( name );
		}

		function current() {
			return cards.filter( function ( item ) {
				return item.classList.contains( OPEN ) && ! item.classList.contains( LEAVING );
			} )[ 0 ] || null;
		}

		function calm() {
			return typeof root.matchMedia === 'function' && root.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		}

		// A closing card's fade-out is over (or cut short): it takes its narrow layout, whose contents fade in.
		function settle( item ) {
			leaving = leaving.filter( function ( entry ) {
				if ( entry.item === item ) {
					root.clearTimeout( entry.timer );
					return false;
				}
				return true;
			} );
			if ( item.classList.contains( LEAVING ) ) {
				item.classList.remove( LEAVING );
				item.classList.remove( OPEN );
				if ( ! quiet ) {
					pass( item, SETTLING, SETTLE );
				}
			}
		}

		var quiet = false; // While measuring: everything settles at once, with no fade.
		var movingUntil = 0; // Until then the widths are easing, and measuring (which stops them) waits.

		// A picture or a font arriving late changes the cards' heights, so the row is measured again, but never while
		// the cards are moving: measuring holds every transition off for a moment, which would make a moving card jump.
		function measureSoon() {
			var wait = movingUntil - Date.now();
			if ( wait > 0 ) {
				root.clearTimeout( measureSoon.timer );
				measureSoon.timer = root.setTimeout( measureSoon, wait );
				return;
			}
			measure();
		}

		// Ends every fade at once: before the row is measured, so measuring never restarts one.
		function settleAll() {
			quiet = true;
			leaving.slice().forEach( function ( entry ) {
				settle( entry.item );
			} );
			quiet = false;
			timers.slice().forEach( function ( t ) {
				drop( t[ 0 ], t[ 1 ] );
			} );
		}

		function row() {
			return list.classList.contains( ROW );
		}

		// open: the card's state for the keyboard and for screen readers. keep: leave its class alone (a closing card in
		// the row keeps its open layout while it fades out; settle() takes the class off).
		function mark( item, open, keep ) {
			if ( ! keep ) {
				item.classList.toggle( OPEN, open );
			}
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
			if ( row() && ! calm() ) {
				// In the row the card narrows in its own place while its words and picture fade out (the stylesheet's
				// is-leaving), then takes its narrow layout, which fades in.
				mark( item, false, true );
				item.classList.add( LEAVING );
				leaving.push( { item: item, timer: root.setTimeout( function () {
					settle( item );
				}, FADE_OUT ) } );
				return;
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
			settleAll();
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

		// Row or stack, by the box's width. Every card keeps its place in both.
		function layout() {
			var now = box.clientWidth;
			if ( now === width ) {
				return;
			}
			width = now;
			var wide = now >= ROW_MIN;
			list.classList.toggle( ROW, wide );
			measure();
		}

		function open( item, focus, hovered ) {
			var was = current();
			byHover = !! hovered;
			if ( was === item ) {
				return;
			}
			var from = row() ? item.getBoundingClientRect().width : 0;
			settle( item ); // Opened again while it was still fading out: it stops fading and widens from where it is.
			if ( was ) {
				close( was );
			}
			mark( item, true );
			drop( item, SETTLING );
			if ( row() && was ) {
				// The opened card widens where it sits while its words and picture fade in; the one that was open narrows
				// in its own place while its own fade out (close()).
				if ( ! calm() ) {
					pass( item, ENTERING, FADE_IN );
					movingUntil = Date.now() + MOVING;
				}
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

		// The opened card widens from its column's width to its wide share of the row (the stylesheet's transition; none
		// with reduced motion), in its own place. It always covers the column it was, so no other card comes under a
		// pointer resting there. Only the opened card's transition is held off while its starting width is set: the card
		// that closes keeps its own, so it narrows through the same ease instead of snapping shut.
		function grow( item, from ) {
			if ( ! from ) {
				return;
			}
			item.style.transition = 'none';
			item.style.flexBasis = from + 'px';
			void item.offsetWidth;
			item.style.removeProperty( 'transition' );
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
			return item && item.parentNode === list && ( ! item.classList.contains( OPEN ) || item.classList.contains( LEAVING ) ) ? item : null;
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

		// While the widths animate, cards slide past a pointer that has not moved, and the browser reports that as a
		// hover. So a hover counts only once the pointer has moved from where it was when a card last opened.
		function intend( event ) {
			pointer = { x: event.clientX, y: event.clientY };
			root.clearTimeout( back );
			var item = closed( event.target );
			var moved = ! still || Math.abs( pointer.x - still.x ) >= 4 || Math.abs( pointer.y - still.y ) >= 4;
			if ( ! row() || ! item || ! moved || pending === item ) {
				return;
			}
			root.clearTimeout( timer );
			pending = item;
			timer = root.setTimeout( function () {
				pending = null;
				var was = current();
				if ( row() && item.isConnected && ! item.classList.contains( OPEN ) && ! ( was && playing( was ) ) ) {
					open( item, false, true );
				}
			}, HOVER_DELAY );
		}

		// The pointer has left the row: after the same wait, a card a hover opened gives the wide place back to the first.
		function leave() {
			root.clearTimeout( back );
			back = root.setTimeout( function () {
				var was = current();
				if ( byHover && row() && was && was !== cards[ 0 ] && ! playing( was ) ) {
					open( cards[ 0 ], false, false );
				}
			}, HOVER_DELAY );
		}

		var canHover = typeof root.matchMedia === 'function' && root.matchMedia( '(hover: hover) and (pointer: fine)' ).matches;
		if ( canHover ) {
			list.addEventListener( 'mouseover', intend );
			list.addEventListener( 'mousemove', intend );
			list.addEventListener( 'mouseout', function ( event ) {
				if ( ! list.contains( event.relatedTarget ) ) {
					leave();
				}
				var item = event.target && event.target.closest ? event.target.closest( 'li' ) : null;
				if ( ! item || item.parentNode !== list || item.contains( event.relatedTarget ) ) {
					return;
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
		list.addEventListener( 'load', measureSoon, true );
		root.addEventListener( 'load', measureSoon );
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
