/*
 * The in-pane swap for a single view's Related jobs. A plain click on a Related link fetches that job's single view
 * from the plugin's REST route and puts it where the old one was, with the address, the heading, the tab title and
 * Back and Forward following. Every link stays a real link: when the page is not one this can swap safely, or anything
 * fails, the browser does its normal page load. Under Node (the tests) the file does nothing, since there is no window.
 */
( function ( root ) {
	'use strict';

	if ( ! root || ! root.document ) {
		return;
	}

	var doc = root.document;
	var SINGLE = '.aiwm-cs-single';
	var LINK = '.aiwm-cs-related a[data-aiwm-cs-id]';

	// The two ways out of the page; a test replaces them because jsdom cannot navigate.
	var nav = {
		assign: function ( url ) {
			root.location.assign( url );
		},
		reload: function () {
			root.location.reload();
		},
	};
	root.aiwmCsSwap = { nav: nav };

	var first = doc.querySelector( SINGLE );
	if ( ! first ) {
		return;
	}

	// Read once from the first page's own markup, never from swapped html.
	var base = first.getAttribute( 'data-aiwm-cs-rest' ) || '';
	var cache = {};
	var currentPath = root.location.pathname;

	function enhance( scope ) {
		if ( typeof root.aiwmCsEnhance === 'function' ) {
			root.aiwmCsEnhance( scope );
		}
	}

	function view() {
		return doc.querySelector( SINGLE );
	}

	function idOf( wrapper ) {
		return parseInt( wrapper.getAttribute( 'data-aiwm-cs-id' ), 10 );
	}

	function squash( text ) {
		return text.replace( /\s+/g, ' ' ).trim();
	}

	// Decision 6: only where the single view is the content's one element and nothing else on the page belongs to the post, and
	// only with a REST address, which the server leaves out on a classic theme.
	function safe() {
		var wrapper = view();
		return '' !== base && !! wrapper && wrapper.parentNode.children.length === 1 && ! doc.querySelector( 'input[name="comment_post_ID"]' ) && ! doc.getElementById( 'wp-admin-bar-edit' );
	}

	// The server's html through the DOM parser, with every script element and on* attribute removed, as the single view.
	function parse( html ) {
		var parsed = new root.DOMParser().parseFromString( html, 'text/html' );
		Array.prototype.forEach.call( parsed.querySelectorAll( 'script' ), function ( script ) {
			script.remove();
		} );
		Array.prototype.forEach.call( parsed.querySelectorAll( '*' ), function ( el ) {
			Array.prototype.slice.call( el.attributes ).forEach( function ( attr ) {
				if ( attr.name.toLowerCase().indexOf( 'on' ) === 0 ) {
					el.removeAttribute( attr.name );
				}
			} );
		} );
		return parsed.querySelector( SINGLE );
	}

	// Puts an entry ( { id, title, html } ) on screen. False when its html holds no single view, so the caller falls back.
	function show( entry ) {
		var old = view();
		var next = parse( entry.html );
		if ( ! old || ! next ) {
			return false;
		}
		var oldTitle = old.getAttribute( 'data-aiwm-cs-title' ) || '';
		next = doc.importNode( next, true );
		old.replaceWith( next );
		enhance( next );

		var heading = null;
		Array.prototype.forEach.call( doc.querySelectorAll( 'h1' ), function ( h1 ) {
			if ( ! heading && oldTitle !== '' && squash( h1.textContent ) === squash( oldTitle ) ) {
				heading = h1;
			}
		} );
		if ( heading ) {
			heading.textContent = entry.title;
			heading.setAttribute( 'tabindex', '-1' );
			heading.focus();
		} else {
			next.focus();
		}
		if ( oldTitle !== '' ) {
			doc.title = doc.title.replace( oldTitle, function () {
				return entry.title;
			} );
		}
		return true;
	}

	function fetchEntry( id ) {
		return root
			.fetch( base + id, { credentials: 'omit' } )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( json ) {
				if ( ! json || json.id !== id || typeof json.html !== 'string' || typeof json.title !== 'string' ) {
					return null;
				}
				return { id: id, title: json.title, link: json.link, html: json.html };
			} )
			.catch( function () {
				return null;
			} );
	}

	function pathOf( href ) {
		var a = doc.createElement( 'a' );
		a.href = href;
		return a.pathname;
	}

	// The first page's view is cached before it is enhanced, so a later Back restores it without the buttons.
	cache[ idOf( first ) ] = { id: idOf( first ), title: first.getAttribute( 'data-aiwm-cs-title' ) || '', html: first.outerHTML };
	enhance( first );
	root.history.replaceState( Object.assign( {}, root.history.state, { aiwmCs: idOf( first ) } ), '' );

	doc.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( LINK ) : null;
		if ( ! link || ! safe() ) {
			return;
		}
		event.preventDefault();
		var id = parseInt( link.getAttribute( 'data-aiwm-cs-id' ), 10 );
		fetchEntry( id ).then( function ( entry ) {
			if ( ! entry || ! show( entry ) ) {
				nav.assign( link.href );
				return;
			}
			cache[ id ] = entry;
			try {
				root.history.pushState( { aiwmCs: id }, '', link.href );
			} catch ( e ) {
				// A link on another origin can't be pushed (SecurityError): load it instead, as any other failure does.
				nav.assign( link.href );
				return;
			}
			currentPath = pathOf( link.href );
		} );
	} );

	root.addEventListener( 'popstate', function ( event ) {
		var state = event.state;
		var id = state && typeof state.aiwmCs === 'number' ? state.aiwmCs : null;
		var wrapper = view();
		if ( null === id ) {
			// An entry this script did not make: an in-page anchor on the job on screen is left alone, anything else reloads.
			if ( root.location.pathname !== currentPath ) {
				nav.reload();
			}
			return;
		}
		if ( wrapper && idOf( wrapper ) === id ) {
			currentPath = root.location.pathname;
			return;
		}
		var settle = function ( entry ) {
			if ( entry && show( entry ) ) {
				cache[ id ] = entry;
				currentPath = root.location.pathname;
			} else {
				nav.reload();
			}
		};
		if ( cache[ id ] ) {
			settle( cache[ id ] );
		} else {
			fetchEntry( id ).then( settle );
		}
	} );
} )( typeof window === 'undefined' ? null : window );
