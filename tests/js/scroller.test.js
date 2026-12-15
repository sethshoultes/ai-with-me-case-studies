/**
 * assets/scroller.js in jsdom. jsdom has no layout, so each test sets the sizes it needs (scrollWidth, clientWidth,
 * each card's offsetLeft) with Object.defineProperty, and stubs window.matchMedia and Element.prototype.scrollBy.
 * Runs under Node's own test runner: node --test tests/js/scroller.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const FILE = path.join( __dirname, '../../assets/scroller.js' );
const { enhance } = require( FILE );

const ROW =
	'<div class="aiwm-cs-scroller aiwm-cs-scroller--row" role="region" tabindex="0" aria-labelledby="h">' +
	'<ul class="aiwm-cs-items"><li>a</li><li>b</li><li>c</li></ul></div>';

function size( el, sizes ) {
	for ( const [ key, value ] of Object.entries( sizes ) ) {
		Object.defineProperty( el, key, { value: value, writable: true, configurable: true } );
	}
}

// A row 600px wide holding three 300px cards 20px apart, scrolled to the start; scrollWidth says whether it overflows.
function row( win, region, scrollWidth ) {
	size( region, { scrollWidth: scrollWidth, clientWidth: 600, scrollHeight: 200, clientHeight: 200, scrollLeft: 0, scrollTop: 0 } );
	region.querySelectorAll( 'li' ).forEach( ( li, i ) => size( li, { offsetLeft: i * 320, offsetTop: 0, offsetWidth: 300, offsetHeight: 200 } ) );
}

function setup( options ) {
	const o = Object.assign( { scrollWidth: 1000, reduced: false, html: '<h2 id="h">Case studies</h2>' + ROW }, options );
	const dom = new JSDOM( '<!doctype html><body>' + o.html + '</body>' );
	const win = dom.window;
	const calls = [];
	win.matchMedia = ( query ) => ( {
		media: query,
		matches: query === '(prefers-reduced-motion: no-preference)' ? ! o.reduced : false,
	} );
	win.Element.prototype.scrollBy = function ( opts ) {
		calls.push( opts );
	};
	const region = win.document.querySelector( '.aiwm-cs-scroller' );
	row( win, region, o.scrollWidth );
	return { win: win, doc: win.document, region: region, calls: calls };
}

function buttons( doc ) {
	return Array.from( doc.querySelectorAll( 'button' ) );
}

test( 'buttons appear only when the row overflows', () => {
	const fits = setup( { scrollWidth: 600 } );
	enhance( fits.doc );
	assert.equal( buttons( fits.doc ).length, 0 );
	assert.ok( fits.region.hasAttribute( 'data-aiwm-cs-enhanced' ), 'still marked, so it is not looked at again' );

	const { doc, region } = setup();
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	assert.equal( buttons( doc ).length, 2 );
	assert.equal( previous.type, 'button' );
	assert.equal( previous.textContent, 'Previous' );
	assert.equal( previous.getAttribute( 'aria-label' ), 'Previous jobs' );
	assert.equal( next.textContent, 'Next' );
	assert.equal( next.getAttribute( 'aria-label' ), 'Next jobs' );
	assert.ok( region.id, 'the region gets an id to be controlled by' );
	assert.equal( previous.getAttribute( 'aria-controls' ), region.id );
	assert.equal( next.getAttribute( 'aria-controls' ), region.id );
	assert.equal( region.nextElementSibling, previous.parentNode, 'the buttons sit after the region, not inside it' );
	assert.equal( region.querySelector( 'button' ), null );
} );

test( 'next scrolls one card, smooth', () => {
	const { doc, calls } = setup();
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	next.click();
	assert.deepEqual( calls, [ { left: 320, top: 0, behavior: 'smooth' } ] );
	previous.disabled = false;
	previous.click();
	assert.deepEqual( calls[ 1 ], { left: -320, top: 0, behavior: 'smooth' } );
} );

test( 'reduced motion scrolls with behavior auto', () => {
	const { doc, calls } = setup( { reduced: true } );
	enhance( doc );
	buttons( doc )[ 1 ].click();
	assert.deepEqual( calls, [ { left: 320, top: 0, behavior: 'auto' } ] );
} );

test( 'previous is disabled at the start, next at the end', () => {
	const { win, doc, region } = setup();
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	assert.equal( previous.disabled, true );
	assert.equal( next.disabled, false );

	region.scrollLeft = 200;
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.equal( previous.disabled, false );
	assert.equal( next.disabled, false );

	region.scrollLeft = 400; // scrollWidth 1000 less clientWidth 600
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.equal( previous.disabled, false );
	assert.equal( next.disabled, true );
} );

// A right-to-left row: the cards run leftwards (negative offsets) and scrollLeft runs from 0 down to -400.
function rtl( region ) {
	region.style.direction = 'rtl';
	region.querySelectorAll( 'li' ).forEach( ( li, i ) => size( li, { offsetLeft: i * -320 } ) );
}

test( 'in a right-to-left row previous is disabled at the start, next at the end, and the more class follows', () => {
	const { win, doc, region } = setup();
	rtl( region );
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	assert.equal( previous.disabled, true, 'at the start' );
	assert.equal( next.disabled, false );
	assert.ok( region.classList.contains( 'aiwm-cs-scroller--more' ) );

	region.scrollLeft = -200;
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.equal( previous.disabled, false, 'part way' );
	assert.equal( next.disabled, false );

	region.scrollLeft = -400; // the end, counted negative
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.equal( previous.disabled, false );
	assert.equal( next.disabled, true, 'at the end' );
	assert.ok( ! region.classList.contains( 'aiwm-cs-scroller--more' ), 'no fade at the end' );
} );

test( 'in a right-to-left row next scrolls one card further in (negative), previous back', () => {
	const { doc, region, calls } = setup();
	rtl( region );
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	next.click();
	assert.deepEqual( calls, [ { left: -320, top: 0, behavior: 'smooth' } ], 'one card, gap included' );
	previous.disabled = false;
	previous.click();
	assert.deepEqual( calls[ 1 ], { left: 320, top: 0, behavior: 'smooth' } );
} );

test( 'in a right-to-left page an up-and-down column still steps down and back up: the flip is for a sideways row only', () => {
	const { doc, region, calls } = setup( { html: '<h2 id="h">Related jobs</h2>' + ROW.replace( 'aiwm-cs-scroller--row', 'aiwm-cs-scroller--column' ) } );
	region.style.direction = 'rtl';
	size( region, { scrollWidth: 300, clientWidth: 300, scrollHeight: 700, clientHeight: 400, scrollLeft: 0, scrollTop: 0 } );
	region.querySelectorAll( 'li' ).forEach( ( li, i ) => size( li, { offsetLeft: 0, offsetTop: i * 240, offsetWidth: 300, offsetHeight: 220 } ) );
	enhance( doc );
	const [ previous, next ] = buttons( doc );
	next.click();
	assert.deepEqual( calls, [ { left: 0, top: 240, behavior: 'smooth' } ], 'down one card' );
	previous.disabled = false;
	previous.click();
	assert.deepEqual( calls[ 1 ], { left: 0, top: -240, behavior: 'smooth' }, 'back up one card' );
} );

test( 'enhance twice adds one pair', () => {
	const { doc } = setup();
	enhance( doc );
	enhance( doc );
	assert.equal( buttons( doc ).length, 2 );
} );

test( 'the only listeners are click, one passive scroll and one focusin', () => {
	const { win, doc, region } = setup();
	const seen = [];
	const add = win.EventTarget.prototype.addEventListener;
	win.EventTarget.prototype.addEventListener = function ( type, listener, opts ) {
		seen.push( { type: type, target: this, opts: opts } );
		return add.call( this, type, listener, opts );
	};
	enhance( doc );
	win.EventTarget.prototype.addEventListener = add;

	assert.deepEqual( seen.map( ( s ) => s.type ).sort(), [ 'click', 'click', 'focusin', 'scroll' ] );
	const scroll = seen.find( ( s ) => s.type === 'scroll' );
	assert.equal( scroll.target, region );
	assert.equal( scroll.opts && scroll.opts.passive, true );
	assert.equal( seen.find( ( s ) => s.type === 'focusin' ).target, region );
	seen.filter( ( s ) => s.type === 'click' ).forEach( ( s ) => assert.equal( s.target.tagName, 'BUTTON' ) );
} );

test( 'on load it enhances every row outside a single view, and none inside one', async () => {
	const html = ROW + '<div class="aiwm-cs-single">' + ROW + '</div>';
	const dom = new JSDOM( '<!doctype html><body>' + html + '</body>', { runScripts: 'outside-only' } );
	const win = dom.window;
	win.matchMedia = () => ( { matches: true } );
	const [ outside, inside ] = win.document.querySelectorAll( '.aiwm-cs-scroller' );
	row( win, outside, 1000 );
	row( win, inside, 1000 );
	win.eval( fs.readFileSync( FILE, 'utf8' ) );
	if ( win.document.readyState === 'loading' ) {
		await new Promise( ( resolve ) => win.document.addEventListener( 'DOMContentLoaded', resolve ) );
	}

	assert.equal( win.document.querySelectorAll( 'button' ).length, 2 );
	assert.ok( outside.hasAttribute( 'data-aiwm-cs-enhanced' ) );
	assert.ok( ! inside.hasAttribute( 'data-aiwm-cs-enhanced' ), 'swap.js enhances the single view' );
	assert.equal( typeof win.aiwmCsEnhance, 'function', 'swap.js reaches enhance() here' );
} );

test( 'the more class is on while there is more to scroll, and off at the end', () => {
	const { win, doc, region } = setup();
	enhance( doc );
	assert.ok( region.classList.contains( 'aiwm-cs-scroller--more' ), 'at the start with more beyond' );

	region.scrollLeft = 200;
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.ok( region.classList.contains( 'aiwm-cs-scroller--more' ) );

	region.scrollLeft = 400; // the end
	region.dispatchEvent( new win.Event( 'scroll' ) );
	assert.ok( ! region.classList.contains( 'aiwm-cs-scroller--more' ), 'dropped at the end' );

	const fits = setup( { scrollWidth: 600 } );
	enhance( fits.doc );
	assert.ok( ! fits.region.classList.contains( 'aiwm-cs-scroller--more' ), 'a row that fits never gets it' );
} );

// Keyboard: three cards with a link each, as the list and Related render them.
const LINKED =
	'<h2 id="h">Case studies</h2><div class="aiwm-cs-scroller aiwm-cs-scroller--row" role="region" tabindex="0" aria-labelledby="h">' +
	'<ul class="aiwm-cs-items"><li><a href="/a/">a</a></li><li><a href="/b/">b</a></li><li><a href="/c/">c</a></li></ul></div>';

function focusCard( win, doc, i ) {
	const link = doc.querySelectorAll( '.aiwm-cs-items a' )[ i ];
	link.dispatchEvent( new win.FocusEvent( 'focusin', { bubbles: true } ) );
}

// Where an element sits on screen; jsdom has no layout, so each test says.
function box( el, left, right, top, bottom ) {
	el.getBoundingClientRect = () => ( { left: left, right: right, top: top, bottom: bottom, width: right - left, height: bottom - top } );
}

// A 600px row on screen at 0 to 600, its three 300px cards at the given left edges.
function boxes( region, lefts ) {
	box( region, 0, 600, 0, 200 );
	region.querySelectorAll( 'li' ).forEach( ( li, i ) => box( li, lefts[ i ], lefts[ i ] + 300, 0, 200 ) );
}

test( 'a card that gets keyboard focus while cut at the right edge scrolls its start to the row start, instantly', () => {
	const { win, doc, region, calls } = setup( { html: LINKED } );
	boxes( region, [ 0, 320, 640 ] );
	enhance( doc );
	focusCard( win, doc, 2 ); // 640 to 940: cut; the browser clamps at the row's end
	assert.deepEqual( calls, [ { left: 640, top: 0, behavior: 'instant' } ], 'instant, so scroll snapping has nothing to pull back' );
} );

test( 'a card cut at the left edge scrolls back to its start; a card in full view does not move the row', () => {
	const { win, doc, region, calls } = setup( { html: LINKED } );
	boxes( region, [ 0, 320, 640 ] );
	enhance( doc );
	focusCard( win, doc, 0 ); // 0 to 300, in full view
	assert.deepEqual( calls, [], 'nothing to do' );
	boxes( region, [ -400, -80, 240 ] ); // scrolled on by 400
	focusCard( win, doc, 0 );
	assert.deepEqual( calls, [ { left: -400, top: 0, behavior: 'instant' } ] );
} );

test( 'in a right-to-left row the start edge is the right one: a card cut at the left scrolls its right edge to the row start', () => {
	const { win, doc, region, calls } = setup( { html: LINKED } );
	region.style.direction = 'rtl';
	boxes( region, [ 300, -20, -340 ] ); // card 1 at the right, the others running left
	enhance( doc );
	focusCard( win, doc, 0 ); // 300 to 600, in full view
	assert.deepEqual( calls, [], 'a card in view causes no call' );
	focusCard( win, doc, 2 ); // -340 to -40: off to the left
	assert.deepEqual( calls, [ { left: -640, top: 0, behavior: 'instant' } ], 'negative: further into the row, as an RTL row scrolls' );
} );

test( 'focus on the row itself or on a button never moves the row', () => {
	const { win, doc, region, calls } = setup( { html: LINKED } );
	boxes( region, [ 0, 320, 640 ] );
	enhance( doc );
	region.dispatchEvent( new win.FocusEvent( 'focusin', { bubbles: true } ) );
	buttons( doc ).forEach( ( b ) => b.dispatchEvent( new win.FocusEvent( 'focusin', { bubbles: true } ) ) );
	assert.deepEqual( calls, [] );
} );

test( 'in an up-and-down column a focused card cut at the bottom scrolls its top to the column top', () => {
	const { win, doc, region, calls } = setup( { html: LINKED.replace( 'aiwm-cs-scroller--row', 'aiwm-cs-scroller--column' ) } );
	size( region, { scrollWidth: 300, clientWidth: 300, scrollHeight: 700, clientHeight: 400, scrollLeft: 0, scrollTop: 0 } );
	box( region, 0, 300, 0, 400 );
	region.querySelectorAll( 'li' ).forEach( ( li, i ) => box( li, 0, 300, i * 240, i * 240 + 220 ) );
	enhance( doc );
	focusCard( win, doc, 0 );
	assert.deepEqual( calls, [], 'the first card is in view' );
	focusCard( win, doc, 1 ); // 240 to 460 in a 400px column: cut
	assert.deepEqual( calls, [ { left: 0, top: 240, behavior: 'instant' } ] );
} );

