/**
 * assets/stack.js in jsdom (runScripts: 'dangerously'), with the list block's stylesheet on the page: the cards layout as
 * a horizontal accordion. The first card shows open. In a list 640px wide or more the cards sit in one row, the open one
 * wide and the closed ones narrow columns (cover, then title) that a click, Enter, Space or a 300 ms rest of a fine
 * pointer widens where it sits; no card ever changes places, and a pointer leaving the row gives the wide place back to
 * the first card after a hover. The row keeps one height. In a narrower list the cards stack and open in place.
 * Nothing navigates, and a closed card's video never plays. Run: node --test tests/js/stack.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const STACK = fs.readFileSync( path.join( __dirname, '../../assets/stack.js' ), 'utf8' );
const CSS = fs.readFileSync( path.join( __dirname, '../../blocks/case-study-list/style.css' ), 'utf8' );
const ORIGIN = 'https://example.test';
const DESKTOP = 715; // The list's width beside a theme's sidebar on a 1280 screen.
const PHONE = 358;

// One card as Cards::card() renders it.
function card( n ) {
	return (
		'<article class="aiwm-cs-card"><figure class="aiwm-cs-clip"><div class="aiwm-cs-frame">' +
		'<a class="aiwm-cs-play" href="https://www.youtube.com/watch?v=abcdefghij' + n + '"><span class="aiwm-cs-play-icon" aria-hidden="true"></span>' +
		'<span class="screen-reader-text">Play the video</span></a></div></figure>' +
		'<div class="aiwm-cs-card-body"><p class="aiwm-cs-eyebrow">Reno</p>' +
		'<h3 class="aiwm-cs-card-title"><a href="' + ORIGIN + '/jobs/' + n + '/">Why won’t door ' + n + ' close?</a></h3>' +
		'<dl class="aiwm-cs-parts"><div><dt>Problem</dt><dd>P' + n + '</dd></div></dl></div></article>'
	);
}

// The cards layout's list, as Cards::stack() renders it.
function list( count ) {
	let items = '';
	for ( let n = 1; n <= count; n++ ) {
		items += '<li>' + card( n ) + '</li>';
	}
	return '<div class="aiwm-cs-list aiwm-cs-list--cards"><ul class="aiwm-cs-items aiwm-cs-stack">' + items + '</ul></div>';
}

/**
 * A page with the list and the script run in it.
 *
 * @param {number} count   Cards.
 * @param {Object} options fine: the pointer can hover; width: the block's width (DESKTOP by default); heights: the
 *                         row's height with each card open, by its place in the markup; observer: give the page a
 *                         ResizeObserver whose callback the test calls.
 */
async function page( count, options ) {
	const o = Object.assign( { fine: false, reduced: false, width: DESKTOP, heights: null, observer: false }, options || {} );
	const dom = new JSDOM( '<!doctype html><head><style>' + CSS + '</style></head><body>' + list( count ) + '</body>', { url: ORIGIN + '/reno/', runScripts: 'dangerously' } );
	const win = dom.window;
	win.matchMedia = ( query ) => ( { matches: ( !! o.fine && query === '(hover: hover) and (pointer: fine)' ) || ( !! o.reduced && query === '(prefers-reduced-motion: reduce)' ), media: query } );
	const box = win.document.querySelector( '.aiwm-cs-list--cards' );
	const ul = win.document.querySelector( '.aiwm-cs-stack' );
	const items = Array.from( ul.children );
	const size = { width: o.width };
	Object.defineProperty( box, 'clientWidth', { configurable: true, get: () => size.width } );
	const measured = [];
	if ( o.heights ) {
		ul.getBoundingClientRect = () => {
			const open = items.findIndex( ( li ) =>isOpen( li ) );
			const css = ul.style.getPropertyValue( '--aiwm-cs-row-height' );
			measured.push( { open, css, measuring: ul.classList.contains( 'aiwm-cs-stack--measuring' ) } );
			return { top: 0, width: size.width, height: css ? Math.max( parseFloat( css ), o.heights[ open ] ) : o.heights[ open ] };
		};
	}
	const observers = [];
	if ( o.observer ) {
		win.ResizeObserver = class {
			constructor( callback ) {
				this.callback = callback;
				observers.push( this );
			}
			observe( el ) {
				this.target = el;
			}
		};
	}
	const script = win.document.createElement( 'script' );
	script.textContent = STACK;
	win.document.body.appendChild( script );
	if ( win.document.readyState === 'loading' ) {
		await new Promise( ( resolve ) => win.document.addEventListener( 'DOMContentLoaded', resolve ) );
	}
	const resize = ( width ) => {
		size.width = width;
		if ( observers.length ) {
			observers.forEach( ( obs ) => obs.callback( [] ) );
		} else {
			win.dispatchEvent( new win.Event( 'resize' ) );
		}
	};
	return { win, doc: win.document, ul, items, measured, resize, observers };
}

function click( win, el, extra ) {
	const event = new win.MouseEvent( 'click', Object.assign( { bubbles: true, cancelable: true, button: 0 }, extra || {} ) );
	el.dispatchEvent( event );
	return event;
}

function key( win, el, which ) {
	const event = new win.KeyboardEvent( 'keydown', { bubbles: true, cancelable: true, key: which } );
	el.dispatchEvent( event );
	return event;
}

function hover( win, el ) {
	el.dispatchEvent( new win.MouseEvent( 'mouseover', { bubbles: true, cancelable: true } ) );
}

function title( li ) {
	return li.querySelector( '.aiwm-cs-card-title a' );
}

function isOpen( li ) {
	// A closing card keeps its open layout for a moment while it fades out (is-leaving): it is closed.
	return li.classList.contains( 'is-open' ) && ! li.classList.contains( 'is-leaving' );
}

function openOnes( items ) {
	return items.filter( ( li ) =>isOpen( li ) ).length;
}

function order( doc ) {
	return Array.from( doc.querySelectorAll( '.aiwm-cs-stack > li' ) );
}

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

test( 'the first card shows open and the others closed, each closed title a collapsed button', async () => {
	const { doc, items } = await page( 3 );
	assert.ok( doc.querySelector( '.aiwm-cs-stack' ).classList.contains( 'aiwm-cs-stack--live' ) );
	assert.deepEqual(
		items.map( ( li ) =>isOpen( li ) ),
		[ true, false, false ]
	);
	assert.equal( title( items[ 0 ] ).getAttribute( 'role' ), null, 'the open card keeps a real link' );
	for ( const li of items.slice( 1 ) ) {
		assert.equal( title( li ).getAttribute( 'role' ), 'button' );
		assert.equal( title( li ).getAttribute( 'aria-expanded' ), 'false' );
		assert.equal( li.querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), '-1', 'one tab stop per closed card' );
	}
} );

test( 'by the list’s own width: one row from 640px, a stack below it, and it follows a resize', async () => {
	const rows = [];
	for ( const [ width, row ] of [ [ 1100, true ], [ DESKTOP, true ], [ 640, true ], [ 639, false ], [ PHONE, false ] ] ) {
		const { ul } = await page( 3, { width } );
		if ( ul.classList.contains( 'aiwm-cs-stack--row' ) !== row ) {
			rows.push( width + 'px: ' + ( row ? 'not a row' : 'a row' ) );
		}
	}
	assert.deepEqual( rows, [] );

	for ( const observer of [ true, false ] ) {
		const { doc, ul, items, resize, win } = await page( 3, { width: PHONE, observer } );
		click( win, title( items[ 2 ] ) );
		assert.deepEqual( order( doc ), items, 'the stack opens in place' );
		resize( DESKTOP );
		assert.ok( ul.classList.contains( 'aiwm-cs-stack--row' ), observer ? 'ResizeObserver' : 'window resize' );
		assert.deepEqual( order( doc ), items, 'into the row, every card keeps its place' );
		assert.ok(isOpen( items[ 2 ] ), 'and the open card stays open' );
		resize( PHONE );
		assert.ok( ! ul.classList.contains( 'aiwm-cs-stack--row' ) );
	}
} );

test( 'a narrow column shows its cover with the title under it, across and never turned; the open card shows whole', async () => {
	const { win, items } = await page( 3 );
	const shown = ( el ) => win.getComputedStyle( el ).display !== 'none';
	const narrow = items[ 1 ];
	assert.ok( shown( narrow.querySelector( '.aiwm-cs-clip' ) ), 'the cover' );
	assert.ok( shown( narrow.querySelector( '.aiwm-cs-card-title' ) ), 'the title' );
	assert.ok( ! shown( narrow.querySelector( '.aiwm-cs-eyebrow' ) ), 'no city in a column' );
	assert.ok( ! shown( narrow.querySelector( '.aiwm-cs-parts' ) ), 'no parts in a column' );
	assert.ok(
		narrow.querySelector( '.aiwm-cs-clip' ).compareDocumentPosition( narrow.querySelector( '.aiwm-cs-card-title' ) ) & win.Node.DOCUMENT_POSITION_FOLLOWING,
		'the title comes after the cover'
	);
	for ( const part of [ '.aiwm-cs-clip', '.aiwm-cs-eyebrow', '.aiwm-cs-card-title', '.aiwm-cs-parts' ] ) {
		assert.ok( shown( items[ 0 ].querySelector( part ) ), 'open: ' + part );
	}
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-card \{\s*grid-template-columns: minmax\(0, 1fr\);/, 'one column: the cover above the title' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-card-title \{[^}]*writing-mode: horizontal-tb;[^}]*transform: none;/, 'the title reads across' );
	assert.doesNotMatch( CSS, /rotate|writing-mode: vertical|sideways/, 'nothing turns text' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-card-title \{[^}]*hyphens: manual;/, 'a title breaks only between words' );
	assert.doesNotMatch( CSS, /hyphens: auto/, 'never mid-word' );
} );

test( 'every video sits on the row’s middle line: the open card centres its cover, a column puts its cover in the middle', async () => {
	const { win, items } = await page( 3 );
	const cs = ( el ) => win.getComputedStyle( el );
	assert.equal( cs( items[ 0 ].querySelector( '.aiwm-cs-card' ) ).alignContent, 'center', 'the open card’s content in the middle of the card' );
	assert.equal( cs( items[ 0 ].querySelector( '.aiwm-cs-card' ) ).alignItems, 'center', 'its cover centred against its text' );
	const narrow = items[ 1 ].querySelector( '.aiwm-cs-card' );
	assert.equal( cs( narrow ).gridTemplateRows, '1fr auto 1fr', 'a column: room above, the cover, room below' );
	// jsdom does not expand the grid-row shorthand, so these two are read from the stylesheet.
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-clip \{\s*grid-row: 2;/, 'its cover in the middle row' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-card-body \{\s*grid-row: 3;/, 'its title just under it' );
} );

test( 'a closed card answers hover and focus in the accent colour, which a theme can set, with a light shadow', async () => {
	const rule = CSS.match( /\.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-card:hover,\s*\.aiwm-cs-list--cards \.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-card:focus-within \{([^}]*)\}/ );
	assert.ok( rule, 'one rule for hover and for focus inside' );
	assert.match( rule[ 1 ], /border-color: var\(--aiwm-cs-accent, var\(--wp--preset--color--primary, LinkText\)\);/ );
	assert.match( rule[ 1 ], /box-shadow: [^;]*var\(--aiwm-cs-accent, var\(--wp--preset--color--primary, LinkText\)\)/ );
	assert.match( CSS, /\.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-card \{[^}]*transition: border-color 0\.15s ease, box-shadow 0\.15s ease;/ );
	assert.match( CSS, /@media \(prefers-reduced-motion: reduce\) \{\s*\.aiwm-cs-list--cards \.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-card,/, 'no transition with reduced motion' );
} );

test( 'the row keeps the tallest height any open card gives it, so it never jumps', async () => {
	const { win, ul, items, measured } = await page( 3, { heights: [ 300, 520, 410 ] } );
	assert.deepEqual( measured.map( ( m ) => m.open ), [ 0, 1, 2 ], 'measured with each card open' );
	assert.ok( measured.every( ( m ) => m.css === '' && m.measuring ), 'with no height held and no transition while measuring' );
	assert.equal( ul.style.getPropertyValue( '--aiwm-cs-row-height' ), '520px' );
	assert.ok( ! ul.classList.contains( 'aiwm-cs-stack--measuring' ) );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ true, false, false ], 'measuring leaves the first card open' );
	for ( const n of [ 2, 1, 0 ] ) {
		click( win, title( items[ n ] ) );
		assert.equal( ul.style.getPropertyValue( '--aiwm-cs-row-height' ), '520px', 'card ' + n + ' open: the same height' );
	}
	assert.match( CSS, /\.aiwm-cs-list--cards \.aiwm-cs-stack--row \{[^}]*min-height: var\(--aiwm-cs-row-height, auto\);/, 'the row holds it' );

	const phone = await page( 3, { width: PHONE, heights: [ 300, 520, 410 ] } );
	assert.equal( phone.ul.style.getPropertyValue( '--aiwm-cs-row-height' ), '', 'a stack is as tall as its cards' );
} );

test( 'in the row the open card is wide and the others narrow, both widths easing in and out unless motion is reduced', async () => {
	const { win, ul, items } = await page( 3 );
	assert.equal( ul.style.getPropertyValue( '--aiwm-cs-others' ), '2' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li \{\s*flex: 0 0 var\(--aiwm-cs-narrow\);/ );
	assert.match( CSS, /\.aiwm-cs-stack--row > li\.is-open \{\s*flex-basis: calc\(100% - var\(--aiwm-cs-others, 2\) \* \(var\(--aiwm-cs-narrow\) \+ var\(--aiwm-cs-row-gap\)\)\);/ );
	assert.match( CSS, /\.aiwm-cs-stack--row \{[^}]*--aiwm-cs-narrow: clamp\(88px, 13\.5cqi, 140px\);[^}]*--aiwm-cs-row-gap: 12px;/, 'narrow by the list’s width: about 96px of a 715px list, leaving the open card about 70% of it' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li\.is-open \.aiwm-cs-card \{\s*grid-template-columns: minmax\(0, clamp\(150px, 40cqi, 240px\)\) minmax\(16rem, 1fr\);/, 'the open card’s video takes the width the columns gave up, and its text never lays out narrower than 16rem' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li \.aiwm-cs-card \{\s*overflow: hidden;/, 'a card still too narrow for its text clips it, so it never wraps tall' );
	assert.match( CSS, /\.aiwm-cs-stack--row \{[^}]*height: var\(--aiwm-cs-row-height, auto\);/, 'the row’s height is held, so nothing below it moves' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li \{[^}]*transition: flex-basis 1\.6s cubic-bezier\(0\.4, 0, 0\.2, 1\);/, '1.6 s, ease-in-out, on every card, so growing and shrinking ease alike' );
	assert.match( CSS, /@media \(prefers-reduced-motion: reduce\) \{[^@]*\.aiwm-cs-stack--row > li \{\s*transition: none;/, 'no width animation with reduced motion' );

	// The opened card starts at its column's width with its own transition off, then widens to its share. The card
	// that closes keeps its transition the whole time, so it narrows through the ease instead of snapping shut.
	items[ 2 ].getBoundingClientRect = () => ( { top: 0, width: 114, height: 400 } );
	const set = [];
	const style = items[ 2 ].style;
	const real = Object.getOwnPropertyDescriptor( Object.getPrototypeOf( style ), 'flexBasis' );
	Object.defineProperty( style, 'flexBasis', {
		configurable: true,
		get: () => real.get.call( style ),
		set: ( value ) => {
			set.push( [ value, style.getPropertyValue( 'transition' ), ul.classList.contains( 'aiwm-cs-stack--measuring' ), items[ 0 ].style.getPropertyValue( 'transition' ) ] );
			real.set.call( style, value );
		},
	} );
	click( win, title( items[ 2 ] ) );
	assert.deepEqual( set, [ [ '114px', 'none', false, '' ] ], 'only the opened card’s transition is held; the row is not in measuring mode and the closing card keeps its own' );
	assert.equal( style.getPropertyValue( 'flex-basis' ), '', 'then the stylesheet’s width, through its transition' );
	assert.equal( style.getPropertyValue( 'transition' ), '', 'and its transition back' );
	assert.ok( ! ul.classList.contains( 'aiwm-cs-stack--measuring' ) );
} );

test( 'only the two cards that change cross-fade: the closing one fades out in its open layout, then fades in narrow', async () => {
	const { win, ul, items } = await page( 3 );
	assert.ok( ! items.some( ( li ) => /is-(entering|leaving|settling)/.test( li.className ) ), 'nothing fades at load' );
	click( win, title( items[ 1 ] ) );
	assert.ok( items[ 1 ].classList.contains( 'is-entering' ), 'the opened card fades in as it widens' );
	assert.ok( items[ 0 ].classList.contains( 'is-open' ) && items[ 0 ].classList.contains( 'is-leaving' ), 'the closing card keeps its open layout while it fades out' );
	assert.equal( title( items[ 0 ] ).getAttribute( 'aria-expanded' ), 'false', 'but for the keyboard and screen readers it is closed at once' );
	assert.ok( ! /is-(entering|leaving|settling)/.test( items[ 2 ].className ), 'the third card is left alone' );
	await wait( 650 );
	assert.ok( ! items[ 0 ].classList.contains( 'is-open' ) && items[ 0 ].classList.contains( 'is-settling' ), 'then it takes its narrow layout, which fades in' );
	await wait( 900 );
	assert.ok( ! items.some( ( li ) => /is-(entering|leaving|settling)/.test( li.className ) ), 'every passing class is off once its fade is over' );
	assert.match( CSS, /\.aiwm-cs-stack--row > li\.is-open\.is-leaving \{\s*flex-basis: var\(--aiwm-cs-narrow\);/, 'the closing card narrows while it fades' );
	assert.match( CSS, /li\.is-open\.is-leaving \.aiwm-cs-card > \* \{\s*animation: aiwm-cs-fade-out 0\.6s /, 'out in 0.6 s' );
	assert.match( CSS, /li\.is-open\.is-entering \.aiwm-cs-card > \* \{\s*animation: aiwm-cs-fade-in 1\.2s /, 'the opened card’s contents in over 1.2 s' );
	assert.match( CSS, /@keyframes aiwm-cs-fade-in \{\s*from \{\s*opacity: 0\.15;/, 'never from blank' );
	assert.match( CSS, /li\.is-settling:not\(\.is-open\) \.aiwm-cs-card > \* \{\s*animation: aiwm-cs-column-in /, 'the narrow layout fades in' );
	assert.doesNotMatch( CSS, /\.aiwm-cs-card \{\s*animation/, 'the card’s own box and border never fade, only what is in it' );
	// With reduced motion, every rule that animates is cancelled by the very same selector, so the cancel always wins.
	const reduced = CSS.slice( CSS.lastIndexOf( '@media (prefers-reduced-motion: reduce)' ) );
	const off = reduced.match( /([^{}]+)\{\s*animation: none;\s*\}/ );
	assert.ok( off, 'the reduced-motion block turns animations off' );
	const cancelled = off[ 1 ].replace( /\/\*[\s\S]*?\*\//g, '' ).split( ',' ).map( ( x ) => x.trim() );
	const animated = Array.from( CSS.slice( 0, CSS.lastIndexOf( '@media (prefers-reduced-motion: reduce)' ) ).matchAll( /([^{}]+)\{\s*animation: aiwm-cs-[^;]+;/g ), ( m ) => m[ 1 ].replace( /\/\*[\s\S]*?\*\//g, '' ).trim() );
	assert.equal( animated.length, 3, 'the three fades' );
	for ( const selector of animated ) {
		assert.ok( cancelled.includes( selector ), 'reduced motion cancels it with the same selector: ' + selector );
	}
	assert.equal( ul.classList.contains( 'aiwm-cs-stack--moved' ), false, 'no row-wide class: only the changing cards fade' );
} );

test( 'with reduced motion a card changes at once: no fade-out, no passing class', async () => {
	const { win, items } = await page( 3, { reduced: true } );
	click( win, title( items[ 1 ] ) );
	assert.deepEqual( items.map( ( li ) => li.className.trim() ), [ '', 'is-open', '' ] );
} );

test( 'measuring the row (a picture arriving late) ends every fade first and never runs while the cards move', async () => {
	const { win, ul, items } = await page( 3, { heights: [ 500, 520, 480 ] } );
	click( win, title( items[ 1 ] ) );
	assert.ok( items[ 0 ].classList.contains( 'is-leaving' ) );
	const measuredBefore = ul.style.getPropertyValue( '--aiwm-cs-row-height' );
	items[ 0 ].querySelector( '.aiwm-cs-card' ).dispatchEvent( new win.Event( 'load', { bubbles: false } ) );
	assert.ok( items[ 0 ].classList.contains( 'is-leaving' ), 'a load while the cards move waits' );
	assert.equal( ul.style.getPropertyValue( '--aiwm-cs-row-height' ), measuredBefore );
	await wait( 1800 );
	assert.ok( ! items.some( ( li ) => /is-(entering|leaving|settling)/.test( li.className ) ), 'measured after the move, with every fade ended' );
	assert.deepEqual( items.map( ( li ) => isOpen( li ) ), [ false, true, false ] );
} );

test( 'a closing card’s cover never balloons while the card is still wide: it is held at the column’s width', async () => {
	assert.match( CSS, /\.aiwm-cs-stack--row > li:not\(\.is-open\) \.aiwm-cs-clip \{\s*grid-row: 2;\s*justify-self: center;\s*width: 100%;\s*max-width: calc\(var\(--aiwm-cs-narrow\) - 16px\);/ );
} );

test( 'crossing the gap between two cards keeps the card that is open; the row does not fall back to the first', async () => {
	const { win, ul, items } = await page( 3, { fine: true } );
	const at = ( type, el, x, y, related ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y, relatedTarget: related || null } ) );
	at( 'mouseover', items[ 1 ], 400, 300 );
	await wait( 360 );
	assert.ok(isOpen( items[ 1 ] ) );
	// Out of card 2 into the row's own gap, then into card 3.
	at( 'mouseout', items[ 1 ], 590, 300, ul );
	at( 'mouseover', ul, 592, 300, items[ 1 ] );
	at( 'mousemove', ul, 594, 300 );
	await wait( 400 );
	assert.ok(isOpen( items[ 1 ] ), 'still card 2 after resting in the gap' );
	at( 'mouseout', ul, 596, 300, items[ 2 ] );
	at( 'mouseover', items[ 2 ], 600, 300, ul );
	await wait( 360 );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ false, false, true ], 'then card 3, never card 1 between' );
} );

test( 'a click on a column widens it where it sits, the open card narrows in its own place, and focus moves to its heading', async () => {
	const { win, doc, items } = await page( 3 );
	const event = click( win, title( items[ 2 ] ) );
	assert.ok( event.defaultPrevented, 'no navigation' );
	assert.equal( win.location.href, ORIGIN + '/reno/' );
	assert.ok(isOpen( items[ 2 ] ) );
	assert.equal( openOnes( items ), 1 );
	assert.equal( title( items[ 2 ] ).getAttribute( 'role' ), null );
	assert.equal( title( items[ 0 ] ).getAttribute( 'role' ), 'button', 'the one that was open is a column now' );
	assert.equal( doc.activeElement, items[ 2 ].querySelector( '.aiwm-cs-card-title' ) );
	assert.equal( items[ 2 ].querySelector( '.aiwm-cs-card-title' ).getAttribute( 'tabindex' ), '-1' );
	assert.deepEqual( order( doc ), items, 'no card changes places, in the page either, so Tab order is the order shown' );
	click( win, title( items[ 1 ] ) );
	assert.deepEqual( order( doc ), items );
	assert.ok(isOpen( items[ 1 ] ) );
	assert.equal( openOnes( items ), 1 );
} );

test( 'play on a closed card opens it and does not start its video', async () => {
	for ( const width of [ DESKTOP, PHONE ] ) {
		const { win, items } = await page( 3, { width } );
		const cover = items[ 1 ].querySelector( 'a.aiwm-cs-play' );
		const event = click( win, cover );
		assert.ok( event.defaultPrevented, width + ': the click-to-load script sees a handled click and stays out' );
		assert.ok(isOpen( items[ 1 ] ), width );
		assert.ok( items[ 1 ].querySelector( 'a.aiwm-cs-play' ), width + ': still the cover, not a player' );
		assert.equal( items[ 1 ].querySelector( 'iframe' ), null );
		assert.equal( items[ 1 ].querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), null, width + ': the open cover is a tab stop again' );
		assert.equal( click( win, items[ 1 ].querySelector( 'a.aiwm-cs-play' ) ).defaultPrevented, false, width + ': now open, play is the click-to-load script’s' );
	}
} );

test( 'clicks on the open card, and modified clicks anywhere, are left to the browser', async () => {
	const { win, items } = await page( 3 );
	assert.equal( click( win, title( items[ 0 ] ) ).defaultPrevented, false, 'the open card’s title is a real link' );
	assert.equal( click( win, items[ 0 ].querySelector( 'a.aiwm-cs-play' ) ).defaultPrevented, false, 'the open cover plays through the click-to-load script' );
	for ( const extra of [ { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 } ] ) {
		assert.equal( click( win, title( items[ 1 ] ), extra ).defaultPrevented, false, JSON.stringify( extra ) );
	}
	assert.ok(isOpen( items[ 0 ] ), 'nothing changed' );
} );

test( 'Enter or Space on a closed card opens it and moves focus to its heading', async () => {
	for ( const which of [ 'Enter', ' ' ] ) {
		const { win, doc, items } = await page( 3 );
		const event = key( win, title( items[ 1 ] ), which );
		assert.ok( event.defaultPrevented, which + ': handled, so no second activation' );
		assert.ok(isOpen( items[ 1 ] ), which );
		assert.equal( openOnes( items ), 1, which );
		assert.equal( doc.activeElement, items[ 1 ].querySelector( '.aiwm-cs-card-title' ), which );
		assert.deepEqual( order( doc ), items, which + ': in its own place' );
	}
	const { win, items } = await page( 3 );
	assert.equal( key( win, title( items[ 1 ] ), 'a' ).defaultPrevented, false, 'other keys pass' );
	assert.equal( key( win, title( items[ 0 ] ), ' ' ).defaultPrevented, false, 'Space on the open card’s link does nothing special' );
} );

test( 'switching away from a playing card puts its cover back, so its video stops', async () => {
	const { win, items } = await page( 3 );
	const frame = items[ 0 ].querySelector( '.aiwm-cs-frame' );
	const before = frame.innerHTML;
	frame.innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/abcdefghij1?autoplay=1"></iframe>'; // what view.js does
	click( win, title( items[ 1 ] ) );
	assert.equal( items[ 0 ].querySelector( 'iframe' ), null, 'the player is gone' );
	assert.equal( frame.innerHTML.replace( ' tabindex="-1"', '' ), before, 'the cover is back as it was rendered, closed' );
	assert.equal( items[ 0 ].querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), '-1' );
} );

test( 'with a fine pointer, resting on a column 300 ms opens it, not before, and without moving focus', async () => {
	const { win, doc, items } = await page( 3, { fine: true } );
	hover( win, items[ 2 ].querySelector( '.aiwm-cs-card-body' ) );
	await wait( 200 );
	assert.ok( !isOpen( items[ 2 ] ), 'not at 200 ms' );
	await wait( 160 );
	assert.ok(isOpen( items[ 2 ] ), 'by 360 ms' );
	assert.equal( openOnes( items ), 1 );
	assert.deepEqual( order( doc ), items, 'wide where it sits' );
	assert.notEqual( doc.activeElement, items[ 2 ].querySelector( '.aiwm-cs-card-title' ) );
} );

test( 'passing over a column, hovering while the open video plays, or hovering in a stack changes nothing', async () => {
	const passing = await page( 3, { fine: true } );
	hover( passing.win, passing.items[ 1 ] );
	passing.items[ 1 ].dispatchEvent( new passing.win.MouseEvent( 'mouseout', { bubbles: true, relatedTarget: passing.doc.body } ) );
	await wait( 400 );
	assert.ok(isOpen( passing.items[ 0 ] ), 'the pointer left before the delay' );

	const playing = await page( 3, { fine: true } );
	playing.items[ 0 ].querySelector( '.aiwm-cs-frame' ).innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/x"></iframe>';
	hover( playing.win, playing.items[ 1 ] );
	await wait( 400 );
	assert.ok(isOpen( playing.items[ 0 ] ), 'a playing video is never cut off by a hover' );
	assert.ok( playing.items[ 0 ].querySelector( 'iframe' ) );

	const stack = await page( 3, { fine: true, width: PHONE } );
	hover( stack.win, stack.items[ 1 ] );
	await wait( 400 );
	assert.ok(isOpen( stack.items[ 0 ] ), 'a stack opens only on a click, a tap or a key' );

	const shrinking = await page( 3, { fine: true } );
	hover( shrinking.win, shrinking.items[ 1 ] );
	shrinking.resize( PHONE );
	await wait( 400 );
	assert.ok(isOpen( shrinking.items[ 0 ] ), 'a row that became a stack during the wait opens nothing' );
} );

test( 'pointing at the middle card, then the last, widens each where it sits; no card ever moves', async () => {
	const { win, doc, items } = await page( 3, { fine: true } );
	const at = ( type, el, x, y, related ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y, relatedTarget: related || null } ) );
	at( 'mouseover', items[ 1 ], 400, 300 );
	await wait( 360 );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ false, true, false ], 'the middle card is the wide one' );
	assert.deepEqual( order( doc ), items, 'card 1 still on the left, card 3 on the right' );
	at( 'mouseout', items[ 1 ], 600, 300, items[ 2 ] );
	at( 'mouseover', items[ 2 ], 600, 300, items[ 1 ] );
	await wait( 360 );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ false, false, true ], 'the last card is the wide one' );
	assert.deepEqual( order( doc ), items, 'the two to its left stay in their places' );
} );

test( 'when the pointer leaves the row, a card a hover opened gives the wide place back to the first card', async () => {
	const { win, doc, items } = await page( 3, { fine: true } );
	const at = ( type, el, x, y, related ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y, relatedTarget: related || null } ) );
	at( 'mouseover', items[ 2 ], 600, 300 );
	await wait( 360 );
	assert.ok(isOpen( items[ 2 ] ) );
	at( 'mouseout', items[ 2 ], 900, 300, doc.body );
	await wait( 200 );
	assert.ok(isOpen( items[ 2 ] ), 'not at once' );
	await wait( 160 );
	assert.ok(isOpen( items[ 0 ] ), 'the first card is wide again' );
	assert.equal( openOnes( items ), 1 );
	assert.notEqual( doc.activeElement, items[ 0 ].querySelector( '.aiwm-cs-card-title' ), 'focus does not move' );

	const back = await page( 3, { fine: true } );
	const at2 = ( type, el, x, y, related ) => el.dispatchEvent( new back.win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y, relatedTarget: related || null } ) );
	at2( 'mouseover', back.items[ 1 ], 400, 300 );
	await wait( 360 );
	at2( 'mouseout', back.items[ 1 ], 400, 700, back.doc.body );
	at2( 'mouseover', back.items[ 1 ], 400, 310, back.doc.body );
	await wait( 400 );
	assert.ok(isOpen( back.items[ 1 ] ), 'coming back within the wait keeps it' );
} );

test( 'a card opened by a click or a key, or one whose video plays, stays open when the pointer leaves', async () => {
	for ( const how of [ 'click', 'key', 'playing' ] ) {
		const { win, doc, items } = await page( 3, { fine: true } );
		const at = ( type, el, x, y, related ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y, relatedTarget: related || null } ) );
		if ( how === 'click' ) {
			click( win, title( items[ 2 ] ), { clientX: 600, clientY: 300 } );
		} else if ( how === 'key' ) {
			key( win, title( items[ 2 ] ), 'Enter' );
		} else {
			at( 'mouseover', items[ 2 ], 600, 300 );
			await wait( 360 );
			items[ 2 ].querySelector( '.aiwm-cs-frame' ).innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/x"></iframe>';
		}
		at( 'mouseout', items[ 2 ], 900, 300, doc.body );
		await wait( 400 );
		assert.ok(isOpen( items[ 2 ] ), how );
	}
} );

test( 'after a click, a card that slides under the still pointer does not open; moving the pointer does', async () => {
	const { win, items } = await page( 3, { fine: true } );
	const at = ( type, el, x, y ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y } ) );
	click( win, title( items[ 2 ] ), { clientX: 600, clientY: 300 } );
	// While the opened card widens, the middle column passes under the pointer.
	at( 'mouseover', items[ 1 ], 600, 300 );
	at( 'mousemove', items[ 1 ], 602, 301 );
	await wait( 400 );
	assert.ok(isOpen( items[ 2 ] ), 'still the clicked card' );
	at( 'mousemove', items[ 1 ], 640, 330 );
	await wait( 400 );
	assert.ok(isOpen( items[ 1 ] ), 'a real move opens it' );
} );

test( 'a touch screen (no fine pointer) opens nothing on hover', async () => {
	const { win, items } = await page( 3, { fine: false } );
	hover( win, items[ 1 ] );
	await wait( 400 );
	assert.ok(isOpen( items[ 0 ] ) );
} );

test( 'in a stack, a tap opens a card in place and closes the other; an opened card above the screen scrolls into view', async () => {
	const { win, doc, items } = await page( 3, { width: PHONE } );
	const calls = [];
	for ( const li of items ) {
		li.scrollIntoView = ( options ) => calls.push( [ li, options ] );
	}
	items[ 2 ].getBoundingClientRect = () => ( { top: -130 } );
	click( win, title( items[ 2 ] ) );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ false, false, true ] );
	assert.deepEqual( order( doc ), items, 'nothing moves in the page' );
	assert.equal( doc.activeElement, items[ 2 ].querySelector( '.aiwm-cs-card-title' ) );
	assert.equal( calls.length, 1 );
	assert.equal( calls[ 0 ][ 0 ], items[ 2 ] );
	assert.equal( calls[ 0 ][ 1 ].block, 'start' );

	items[ 1 ].getBoundingClientRect = () => ( { top: 40 } );
	click( win, title( items[ 1 ] ) );
	assert.deepEqual( items.map( ( li ) =>isOpen( li ) ), [ false, true, false ] );
	assert.equal( calls.length, 1, 'in view: no scroll' );
	assert.match( CSS, /\.aiwm-cs-stack--live > li:not\(\.is-open\) \.aiwm-cs-card \{\s*grid-template-columns: minmax\(0, 64px\) minmax\(0, 1fr\);/, 'a closed card in the stack is compact' );
	assert.doesNotMatch( CSS, /order: -1/, 'the stack keeps the cards’ order' );
} );

test( 'in the row, opening a column never scrolls the page', async () => {
	const { win, items } = await page( 3 );
	let scrolled = 0;
	items[ 2 ].scrollIntoView = () => scrolled++;
	items[ 2 ].getBoundingClientRect = () => ( { top: -130, width: 0 } );
	click( win, title( items[ 2 ] ) );
	assert.equal( scrolled, 0 );
} );

test( 'two cards: one open, one column; one card is left as it is', async () => {
	const two = await page( 2 );
	assert.equal( two.ul.style.getPropertyValue( '--aiwm-cs-others' ), '1' );
	click( two.win, title( two.items[ 1 ] ) );
	assert.deepEqual( order( two.doc ), two.items, 'the second widens on the right' );
	assert.ok(isOpen( two.items[ 1 ] ) );

	const { doc, items } = await page( 1 );
	assert.ok( ! doc.querySelector( '.aiwm-cs-stack' ).classList.contains( 'aiwm-cs-stack--live' ) );
	assert.ok( !isOpen( items[ 0 ] ) );
} );
