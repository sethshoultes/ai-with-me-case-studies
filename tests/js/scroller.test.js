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

test( 'enhance twice adds one pair', () => {
	const { doc } = setup();
	enhance( doc );
	enhance( doc );
	assert.equal( buttons( doc ).length, 2 );
} );

test( 'the only listeners are click and one passive scroll', () => {
	const { win, doc, region } = setup();
	const seen = [];
	const add = win.EventTarget.prototype.addEventListener;
	win.EventTarget.prototype.addEventListener = function ( type, listener, opts ) {
		seen.push( { type: type, target: this, opts: opts } );
		return add.call( this, type, listener, opts );
	};
	enhance( doc );
	win.EventTarget.prototype.addEventListener = add;

	assert.deepEqual( seen.map( ( s ) => s.type ).sort(), [ 'click', 'click', 'scroll' ] );
	const scroll = seen.find( ( s ) => s.type === 'scroll' );
	assert.equal( scroll.target, region );
	assert.equal( scroll.opts && scroll.opts.passive, true );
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
