/**
 * assets/stack.js in jsdom (runScripts: 'dangerously'): the cards layout's stacked view. The first
 * card shows open; a click, a tap, Enter or Space on a stacked card opens it in place and the one that was open goes
 * back into the stack; with a fine pointer, resting on a stacked card opens it too, unless the open card's video is
 * playing. Nothing navigates. Run: node --test tests/js/stack.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const STACK = fs.readFileSync( path.join( __dirname, '../../assets/stack.js' ), 'utf8' );
const ORIGIN = 'https://example.test';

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

// A page with the list and the script run in it. `fine`: whether the pointer can hover.
async function page( count, fine ) {
	const dom = new JSDOM( '<!doctype html><body>' + list( count ) + '</body>', { url: ORIGIN + '/reno/', runScripts: 'dangerously' } );
	const win = dom.window;
	win.matchMedia = ( query ) => ( { matches: !! fine && query === '(hover: hover) and (pointer: fine)', media: query } );
	const script = win.document.createElement( 'script' );
	script.textContent = STACK;
	win.document.body.appendChild( script );
	if ( win.document.readyState === 'loading' ) {
		await new Promise( ( resolve ) => win.document.addEventListener( 'DOMContentLoaded', resolve ) );
	}
	const items = Array.from( win.document.querySelectorAll( '.aiwm-cs-stack > li' ) );
	return { win, doc: win.document, items };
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

function openOnes( items ) {
	return items.filter( ( li ) => li.classList.contains( 'is-open' ) ).length;
}

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

test( 'the first card shows open and the others stacked, each stacked title a collapsed button', async () => {
	const { doc, items } = await page( 3 );
	assert.ok( doc.querySelector( '.aiwm-cs-stack' ).classList.contains( 'aiwm-cs-stack--live' ) );
	assert.deepEqual(
		items.map( ( li ) => li.classList.contains( 'is-open' ) ),
		[ true, false, false ]
	);
	assert.equal( title( items[ 0 ] ).getAttribute( 'role' ), null, 'the open card keeps a real link' );
	for ( const li of items.slice( 1 ) ) {
		assert.equal( title( li ).getAttribute( 'role' ), 'button' );
		assert.equal( title( li ).getAttribute( 'aria-expanded' ), 'false' );
		assert.equal( li.querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), '-1', 'one tab stop per stacked card' );
	}
} );

test( 'a click on a stacked card opens it in place, closes the open one, and moves focus to its heading', async () => {
	const { win, doc, items } = await page( 3 );
	const event = click( win, title( items[ 2 ] ) );
	assert.ok( event.defaultPrevented, 'no navigation' );
	assert.equal( win.location.href, ORIGIN + '/reno/' );
	assert.ok( items[ 2 ].classList.contains( 'is-open' ) );
	assert.equal( openOnes( items ), 1 );
	assert.equal( title( items[ 2 ] ).getAttribute( 'role' ), null );
	assert.equal( title( items[ 0 ] ).getAttribute( 'role' ), 'button', 'the one that was open is stacked now' );
	assert.equal( doc.activeElement, items[ 2 ].querySelector( '.aiwm-cs-card-title' ) );
	assert.equal( items[ 2 ].querySelector( '.aiwm-cs-card-title' ).getAttribute( 'tabindex' ), '-1' );
	assert.deepEqual(
		Array.from( doc.querySelectorAll( '.aiwm-cs-stack > li' ) ),
		[ items[ 2 ], items[ 0 ], items[ 1 ] ],
		'the open card comes first in the page too, so Tab goes from it to the stacked ones, in their order'
	);
} );

test( 'a click on a stacked card’s cover opens the card and does not start its video', async () => {
	const { win, items } = await page( 3 );
	const cover = items[ 1 ].querySelector( 'a.aiwm-cs-play' );
	const event = click( win, cover );
	assert.ok( event.defaultPrevented, 'the click-to-load script sees a handled click and stays out' );
	assert.ok( items[ 1 ].classList.contains( 'is-open' ) );
	assert.ok( items[ 1 ].querySelector( 'a.aiwm-cs-play' ), 'still the cover, not a player' );
	assert.equal( items[ 1 ].querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), null, 'the open cover is a tab stop again' );
} );

test( 'clicks on the open card, and modified clicks anywhere, are left to the browser', async () => {
	const { win, items } = await page( 3 );
	assert.equal( click( win, title( items[ 0 ] ) ).defaultPrevented, false, 'the open card’s title is a real link' );
	assert.equal( click( win, items[ 0 ].querySelector( 'a.aiwm-cs-play' ) ).defaultPrevented, false, 'the open cover plays through the click-to-load script' );
	for ( const extra of [ { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 } ] ) {
		assert.equal( click( win, title( items[ 1 ] ), extra ).defaultPrevented, false, JSON.stringify( extra ) );
	}
	assert.ok( items[ 0 ].classList.contains( 'is-open' ), 'nothing changed' );
} );

test( 'Enter or Space on a stacked card opens it and moves focus to its heading', async () => {
	for ( const which of [ 'Enter', ' ' ] ) {
		const { win, doc, items } = await page( 3 );
		const event = key( win, title( items[ 1 ] ), which );
		assert.ok( event.defaultPrevented, which + ': handled, so no second activation' );
		assert.ok( items[ 1 ].classList.contains( 'is-open' ), which );
		assert.equal( doc.activeElement, items[ 1 ].querySelector( '.aiwm-cs-card-title' ), which );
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
	assert.equal( frame.innerHTML.replace( ' tabindex="-1"', '' ), before, 'the cover is back as it was rendered, stacked' );
	assert.equal( items[ 0 ].querySelector( 'a.aiwm-cs-play' ).getAttribute( 'tabindex' ), '-1' );
} );

test( 'with a fine pointer, resting on a stacked card opens it, without moving focus', async () => {
	const { win, doc, items } = await page( 3, true );
	hover( win, items[ 2 ].querySelector( '.aiwm-cs-card-body' ) );
	assert.ok( ! items[ 2 ].classList.contains( 'is-open' ), 'not at once' );
	await wait( 250 );
	assert.ok( items[ 2 ].classList.contains( 'is-open' ) );
	assert.equal( openOnes( items ), 1 );
	assert.notEqual( doc.activeElement, items[ 2 ].querySelector( '.aiwm-cs-card-title' ) );
} );

test( 'passing over a stacked card, or hovering while the open video plays, changes nothing', async () => {
	const passing = await page( 3, true );
	hover( passing.win, passing.items[ 1 ] );
	passing.items[ 1 ].dispatchEvent( new passing.win.MouseEvent( 'mouseout', { bubbles: true, relatedTarget: passing.doc.body } ) );
	await wait( 250 );
	assert.ok( passing.items[ 0 ].classList.contains( 'is-open' ), 'the pointer left before the delay' );

	const playing = await page( 3, true );
	playing.items[ 0 ].querySelector( '.aiwm-cs-frame' ).innerHTML = '<iframe src="https://www.youtube-nocookie.com/embed/x"></iframe>';
	hover( playing.win, playing.items[ 1 ] );
	await wait( 250 );
	assert.ok( playing.items[ 0 ].classList.contains( 'is-open' ), 'a playing video is never cut off by a hover' );
	assert.ok( playing.items[ 0 ].querySelector( 'iframe' ) );
} );

test( 'after a click, a card that slides under the still pointer does not open; moving the pointer does', async () => {
	const { win, items } = await page( 3, true );
	const at = ( type, el, x, y ) => el.dispatchEvent( new win.MouseEvent( type, { bubbles: true, cancelable: true, clientX: x, clientY: y } ) );
	click( win, title( items[ 1 ] ), { clientX: 600, clientY: 300 } );
	assert.ok( items[ 1 ].classList.contains( 'is-open' ) );
	// The layout moved card 1 into the slot under the pointer, and the browser reports a hover at the same place.
	at( 'mouseover', items[ 0 ], 600, 300 );
	at( 'mousemove', items[ 0 ], 602, 301 );
	await wait( 250 );
	assert.ok( items[ 1 ].classList.contains( 'is-open' ), 'still the clicked card' );
	at( 'mousemove', items[ 0 ], 640, 330 );
	await wait( 250 );
	assert.ok( items[ 0 ].classList.contains( 'is-open' ), 'a real move opens it' );
} );

test( 'a touch screen (no fine pointer) opens nothing on hover', async () => {
	const { win, items } = await page( 3, false );
	hover( win, items[ 1 ] );
	await wait( 250 );
	assert.ok( items[ 0 ].classList.contains( 'is-open' ) );
} );

test( 'an opened card whose top is off the screen scrolls into view; one already in view stays put', async () => {
	const { win, items } = await page( 3 );
	const calls = [];
	for ( const li of items ) {
		li.scrollIntoView = ( options ) => calls.push( [ li, options ] );
	}
	items[ 2 ].getBoundingClientRect = () => ( { top: -130 } );
	click( win, title( items[ 2 ] ) );
	assert.equal( calls.length, 1 );
	assert.equal( calls[ 0 ][ 0 ], items[ 2 ] );
	assert.equal( calls[ 0 ][ 1 ].block, 'start' );

	items[ 1 ].getBoundingClientRect = () => ( { top: 40 } );
	click( win, title( items[ 1 ] ) );
	assert.equal( calls.length, 1, 'in view: no scroll' );
} );

test( 'one card is left as it is', async () => {
	const { doc, items } = await page( 1 );
	assert.ok( ! doc.querySelector( '.aiwm-cs-stack' ).classList.contains( 'aiwm-cs-stack--live' ) );
	assert.ok( ! items[ 0 ].classList.contains( 'is-open' ) );
} );
