/**
 * blocks/video-case-study/swap.js in jsdom (runScripts: 'dangerously'): the script is evaluated in the window the way
 * a browser runs it, with a fake fetch that records its options. jsdom has no layout, so every scroll region is made to
 * overflow through the prototype, and window.aiwmCsSwap.nav (the script's two ways to leave the page) is replaced by
 * recorders, because jsdom cannot navigate. Run: node --test tests/js/swap.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const SWAP = fs.readFileSync( path.join( __dirname, '../../blocks/video-case-study/swap.js' ), 'utf8' );
const SCROLLER = fs.readFileSync( path.join( __dirname, '../../assets/scroller.js' ), 'utf8' );

const ORIGIN = 'https://example.test';
const REST = ORIGIN + '/wp-json/ai-with-me-case-studies/v1/case-studies/';
const IDS = { 1: 'a', 2: 'b', 3: 'c' };
const TITLES = { 1: 'Spring’s broken — again…', 2: 'A snapped cable', 3: 'A noisy opener' };

// One single view, as Block::single() renders it: the pane and a Related column holding a scroll region.
function view( id, title, extra ) {
	const links = Object.keys( IDS )
		.filter( ( other ) => Number( other ) !== id )
		.map( ( other ) => '<li><a class="aiwm-cs-related-item" href="' + ORIGIN + '/jobs/' + IDS[ other ] + '/" data-aiwm-cs-id="' + other + '">Job ' + other + '</a></li>' )
		.join( '' );
	return (
		'<div class="aiwm-cs-single alignwide" data-aiwm-cs-id="' + id + '" data-aiwm-cs-title="' + title + '" data-aiwm-cs-rest="' + REST + '" tabindex="-1" aria-label="' + title + '">' +
		'<div class="aiwm-cs-pane"><p>The write-up of job ' + id + '</p></div>' +
		'<aside class="aiwm-cs-related"><h2 id="r' + id + '">Related jobs</h2>' +
		'<div class="aiwm-cs-scroller aiwm-cs-scroller--column" role="region" tabindex="0" aria-labelledby="r' + id + '"><ul>' + links + '</ul></div></aside>' +
		( extra || '' ) + '</div>'
	);
}

// The REST answer for a job: id, the displayed title, the link and the single view's html.
function answer( id, extra ) {
	return { id: id, title: TITLES[ id ], link: ORIGIN + '/jobs/' + IDS[ id ] + '/', html: view( id, TITLES[ id ], extra ) };
}

function setup( options ) {
	const o = Object.assign( { around: '', beside: '', admin: '', responses: {}, state: null, title: TITLES[ 1 ] + ' | Site' }, options );
	const html =
		'<!doctype html><title>' + o.title + '</title><body>' + o.admin + '<article><h1 class="entry-title">' + TITLES[ 1 ] + '</h1>' +
		'<main id="content">' + ( o.classic ? view( 1, TITLES[ 1 ] ).replace( ' data-aiwm-cs-rest="' + REST + '"', '' ) : view( 1, TITLES[ 1 ] ) ) + o.beside + '</main>' + o.around + '</article></body>';
	const dom = new JSDOM( html, { url: ORIGIN + '/jobs/a/', runScripts: 'dangerously' } );
	const win = dom.window;
	const fetches = [];
	const navs = [];
	win.fetch = ( url, opts ) => {
		fetches.push( { url: String( url ), options: opts } );
		const id = Number( String( url ).slice( REST.length ) );
		const body = o.responses[ id ];
		if ( body instanceof Error ) {
			return Promise.reject( body );
		}
		return Promise.resolve( {
			ok: body !== undefined && body.status !== 404,
			json: () => Promise.resolve( body ),
		} );
	};
	win.matchMedia = () => ( { matches: false } );
	win.Element.prototype.scrollBy = function () {};
	for ( const [ key, value ] of Object.entries( { scrollWidth: 1000, clientWidth: 600, scrollHeight: 400, clientHeight: 400 } ) ) {
		Object.defineProperty( win.HTMLElement.prototype, key, { get: () => value, configurable: true } );
	}
	if ( o.state ) {
		win.history.replaceState( o.state, '' );
	}
	win.eval( SCROLLER );
	win.eval( SWAP );
	win.aiwmCsSwap.nav.assign = ( url ) => navs.push( [ 'assign', url ] );
	win.aiwmCsSwap.nav.reload = () => navs.push( [ 'reload' ] );
	return { win: win, doc: win.document, fetches: fetches, navs: navs };
}

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 20 ) );

function link( doc, id ) {
	return doc.querySelector( '.aiwm-cs-related a[data-aiwm-cs-id="' + id + '"]' );
}

// A click that bubbles and can be cancelled; the event comes back so a test can read defaultPrevented.
function click( win, el, init ) {
	const event = new win.MouseEvent( 'click', Object.assign( { bubbles: true, cancelable: true, button: 0 }, init ) );
	el.dispatchEvent( event );
	return event;
}

async function swapTo( ctx, id ) {
	click( ctx.win, link( ctx.doc, id ) );
	await flush();
}

const both = { 2: answer( 2 ), 3: answer( 3 ) };

test( 'a related click fetches the REST URL for its id', async () => {
	const ctx = setup( { responses: both } );
	const event = click( ctx.win, link( ctx.doc, 2 ) );
	await flush();
	assert.equal( event.defaultPrevented, true );
	assert.equal( ctx.fetches.length, 1 );
	assert.equal( ctx.fetches[ 0 ].url, REST + '2' );
	assert.deepEqual( ctx.navs, [] );
} );

test( 'with no REST address (a classic theme) a click is a normal page load, and the row still gets its buttons', async () => {
	const ctx = setup( { responses: both, classic: true } );
	assert.equal( ctx.doc.querySelector( '.aiwm-cs-single' ).hasAttribute( 'data-aiwm-cs-rest' ), false );
	const event = click( ctx.win, link( ctx.doc, 2 ) );
	await flush();
	assert.equal( event.defaultPrevented, false, 'the browser follows the link' );
	assert.equal( ctx.fetches.length, 0 );
	assert.ok( ctx.doc.querySelector( '.aiwm-cs-related .aiwm-cs-scroller-nav' ), 'Previous and Next are there' );
} );

test( 'the fetch never sends cookies', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	assert.equal( ctx.fetches[ 0 ].options.credentials, 'omit' );
} );

test( 'the swap pushes the related link with its id as state', async () => {
	const ctx = setup( { responses: both } );
	const before = ctx.win.history.length;
	await swapTo( ctx, 2 );
	assert.equal( ctx.win.history.length, before + 1 );
	assert.equal( ctx.win.location.href, ORIGIN + '/jobs/b/' );
	assert.deepEqual( JSON.parse( JSON.stringify( ctx.win.history.state ) ), { aiwmCs: 2 } );
} );

test( 'the new single view replaces the old one and keeps tabindex on it and its region', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	const views = ctx.doc.querySelectorAll( '.aiwm-cs-single' );
	assert.equal( views.length, 1 );
	assert.equal( views[ 0 ].getAttribute( 'data-aiwm-cs-id' ), '2' );
	assert.equal( views[ 0 ].getAttribute( 'tabindex' ), '-1' );
	assert.equal( views[ 0 ].querySelector( '.aiwm-cs-scroller' ).getAttribute( 'tabindex' ), '0' );
	assert.match( views[ 0 ].textContent, /job 2/ );
	assert.equal( ctx.doc.getElementById( 'content' ).children.length, 1 );
} );

test( 'the h1 holding the old title gets the new title and focus', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	const h1 = ctx.doc.querySelector( 'h1' );
	assert.equal( h1.textContent, TITLES[ 2 ] );
	assert.equal( h1.getAttribute( 'tabindex' ), '-1' );
	assert.equal( ctx.doc.activeElement, h1 );
} );

test( 'a displayed title with curly quotes, a dash and an ellipsis matches', async () => {
	const ctx = setup( { responses: both } );
	assert.equal( ctx.doc.querySelector( 'h1' ).textContent, 'Spring’s broken — again…' );
	await swapTo( ctx, 2 );
	assert.equal( ctx.doc.querySelector( 'h1' ).textContent, 'A snapped cable' );
	assert.equal( ctx.doc.activeElement, ctx.doc.querySelector( 'h1' ) );
} );

test( 'a title holding <b> stays text', async () => {
	const ctx = setup( { responses: { 2: Object.assign( answer( 2 ), { title: 'Tom & <b>Jerry</b>’s door' } ) } } );
	await swapTo( ctx, 2 );
	const h1 = ctx.doc.querySelector( 'h1' );
	assert.equal( h1.querySelector( 'b' ), null );
	assert.equal( h1.textContent, 'Tom & <b>Jerry</b>’s door' );
	assert.equal( ctx.doc.title, 'Tom & <b>Jerry</b>’s door | Site' );
} );

test( 'document.title has the new title', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	assert.equal( ctx.doc.title, 'A snapped cable | Site' );
} );

test( 'with no matching h1 the single view takes focus', async () => {
	const ctx = setup( { responses: both } );
	ctx.doc.querySelector( 'h1' ).textContent = 'Something the theme made up';
	await swapTo( ctx, 2 );
	assert.equal( ctx.doc.querySelector( 'h1' ).textContent, 'Something the theme made up' );
	assert.equal( ctx.doc.activeElement, ctx.doc.querySelector( '.aiwm-cs-single' ) );
} );

test( 'a ctrl or middle click is not intercepted', async () => {
	const ctx = setup( { responses: both } );
	for ( const init of [ { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 } ] ) {
		const event = click( ctx.win, link( ctx.doc, 2 ), init );
		assert.equal( event.defaultPrevented, false, JSON.stringify( init ) );
	}
	await flush();
	assert.deepEqual( ctx.fetches, [] );
} );

test( 'a page with a comment form navigates instead', async () => {
	const ctx = setup( { responses: both, around: '<form><input type="hidden" name="comment_post_ID" value="1"></form>' } );
	const event = click( ctx.win, link( ctx.doc, 2 ) );
	await flush();
	assert.equal( event.defaultPrevented, false );
	assert.deepEqual( ctx.fetches, [] );
} );

test( 'a page with an extra paragraph navigates instead', async () => {
	const ctx = setup( { responses: both, beside: '<p>Posted by the author</p>' } );
	const event = click( ctx.win, link( ctx.doc, 2 ) );
	await flush();
	assert.equal( event.defaultPrevented, false );
	assert.deepEqual( ctx.fetches, [] );

	const bar = setup( { responses: both, admin: '<div id="wp-admin-bar-edit"><a href="#">Edit</a></div>' } );
	assert.equal( click( bar.win, link( bar.doc, 2 ) ).defaultPrevented, false );
	assert.deepEqual( bar.fetches, [] );
} );

test( 'a failed fetch or a wrong id opens the link instead', async () => {
	const cases = {
		'a rejected fetch': new Error( 'offline' ),
		'a 404': { status: 404, code: 'aiwm_cs_not_found' },
		'a wrong id': Object.assign( answer( 3 ), { id: 3 } ),
	};
	for ( const [ name, body ] of Object.entries( cases ) ) {
		const ctx = setup( { responses: { 2: body } } );
		await swapTo( ctx, 2 );
		assert.deepEqual( ctx.navs, [ [ 'assign', ORIGIN + '/jobs/b/' ] ], name );
		assert.equal( ctx.win.location.href, ORIGIN + '/jobs/a/', name );
		assert.equal( ctx.doc.querySelector( '.aiwm-cs-single' ).getAttribute( 'data-aiwm-cs-id' ), '1', name );
	}
} );

test( 'a link history refuses to push opens instead', async () => {
	const ctx = setup( { responses: { 2: answer( 2 ) } } );
	ctx.win.history.pushState = () => {
		throw new ctx.win.DOMException( 'another origin', 'SecurityError' );
	};
	await swapTo( ctx, 2 );
	assert.deepEqual( ctx.navs, [ [ 'assign', ORIGIN + '/jobs/b/' ] ] );
} );

test( 'inserted html has no script element and no on* attribute', async () => {
	const hostile = '<script>window.ran = 1</script><img src="x.png" alt="" onerror="window.ran = 2"><p onclick="window.ran = 3" onmouseover="x">text</p>';
	const ctx = setup( { responses: { 2: answer( 2, hostile ) } } );
	await swapTo( ctx, 2 );
	const view = ctx.doc.querySelector( '.aiwm-cs-single' );
	assert.equal( view.getAttribute( 'data-aiwm-cs-id' ), '2' );
	assert.equal( view.querySelector( 'script' ), null );
	assert.equal( ctx.doc.querySelector( 'script' ), null );
	for ( const el of view.querySelectorAll( '*' ) ) {
		for ( const attr of Array.from( el.attributes ) ) {
			assert.ok( ! attr.name.toLowerCase().startsWith( 'on' ), el.tagName + ' keeps ' + attr.name );
		}
	}
	assert.equal( ctx.win.ran, undefined );
	assert.ok( view.querySelector( 'img' ), 'the harmless parts stay' );
} );

test( 'swapped html cannot change the REST base', async () => {
	const moved = answer( 2 ).html.replace( REST, 'https://evil.test/steal/' );
	const ctx = setup( { responses: { 2: Object.assign( answer( 2 ), { html: moved } ), 3: answer( 3 ) } } );
	await swapTo( ctx, 2 );
	await swapTo( ctx, 3 );
	assert.equal( ctx.fetches[ 1 ].url, REST + '3' );
} );

test( 'Back restores the earlier job, its h1 and focus without a second fetch', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	ctx.win.history.back();
	await flush();
	assert.equal( ctx.fetches.length, 1, 'the first job came from the cache' );
	assert.equal( ctx.win.location.href, ORIGIN + '/jobs/a/' );
	const view = ctx.doc.querySelector( '.aiwm-cs-single' );
	assert.equal( view.getAttribute( 'data-aiwm-cs-id' ), '1' );
	assert.equal( ctx.doc.querySelector( 'h1' ).textContent, TITLES[ 1 ] );
	assert.equal( ctx.doc.activeElement, ctx.doc.querySelector( 'h1' ) );
	assert.equal( ctx.doc.title, TITLES[ 1 ] + ' | Site' );
	assert.equal( ctx.win.history.length, 2, 'Back pushes nothing' );
	assert.deepEqual( ctx.navs, [] );
} );

test( 'Back after a swap shows one button pair, not two', async () => {
	const ctx = setup( { responses: both } );
	assert.equal( ctx.doc.querySelectorAll( 'button' ).length, 2, 'the first page is enhanced' );
	await swapTo( ctx, 2 );
	assert.equal( ctx.doc.querySelectorAll( 'button' ).length, 2 );
	ctx.win.history.back();
	await flush();
	assert.equal( ctx.doc.querySelectorAll( 'button' ).length, 2 );
	assert.equal( ctx.doc.querySelectorAll( '.aiwm-cs-scroller-nav' ).length, 1 );
} );

test( 'Forward after Back shows the later job again', async () => {
	const ctx = setup( { responses: both } );
	await swapTo( ctx, 2 );
	ctx.win.history.back();
	await flush();
	ctx.win.history.forward();
	await flush();
	assert.equal( ctx.win.location.href, ORIGIN + '/jobs/b/' );
	assert.equal( ctx.doc.querySelector( '.aiwm-cs-single' ).getAttribute( 'data-aiwm-cs-id' ), '2' );
	assert.equal( ctx.doc.querySelector( 'h1' ).textContent, TITLES[ 2 ] );
	assert.equal( ctx.fetches.length, 1 );
	assert.equal( ctx.doc.querySelectorAll( 'button' ).length, 2 );
	assert.deepEqual( ctx.navs, [] );
} );

test( 'Back to an anchor entry after a swap reloads', async () => {
	const ctx = setup( { responses: both } );
	ctx.win.location.hash = '#x';
	await swapTo( ctx, 2 );
	ctx.win.history.back();
	await flush();
	assert.equal( ctx.win.location.href, ORIGIN + '/jobs/a/#x' );
	assert.deepEqual( ctx.navs, [ [ 'reload' ] ] );
} );

test( 'an anchor entry on the job on screen does nothing', async () => {
	const ctx = setup( { responses: both } );
	ctx.win.location.hash = '#x';
	await flush();
	ctx.win.history.back();
	await flush();
	assert.deepEqual( ctx.navs, [] );
	assert.equal( ctx.doc.querySelector( '.aiwm-cs-single' ).getAttribute( 'data-aiwm-cs-id' ), '1' );
} );

test( 'Back whose fetch fails reloads and pushes no entry', async () => {
	// An entry whose job this page never held (a swap in an earlier page life): the state says 2, nothing is cached.
	const ctx = setup( { responses: { 2: new Error( 'offline' ) } } );
	ctx.win.history.pushState( { aiwmCs: 2 }, '', '/jobs/b/' );
	ctx.win.history.back();
	await flush();
	const length = ctx.win.history.length;
	ctx.win.history.forward();
	await flush();
	assert.equal( ctx.fetches.length, 1 );
	assert.equal( ctx.fetches[ 0 ].url, REST + '2' );
	assert.deepEqual( ctx.navs, [ [ 'reload' ] ] );
	assert.equal( ctx.win.history.length, length, 'no entry was pushed' );
} );

test( 'replaceState keeps another script’s state', () => {
	const ctx = setup( { state: { other: 'kept' } } );
	assert.deepEqual( JSON.parse( JSON.stringify( ctx.win.history.state ) ), { other: 'kept', aiwmCs: 1 } );
} );
