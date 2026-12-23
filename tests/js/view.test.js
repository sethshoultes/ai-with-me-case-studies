/**
 * blocks/video-case-study/view.js in jsdom: the click-to-load cover. Before a click the page holds only a link to the
 * video, so nothing loads from YouTube; one click puts the youtube-nocookie.com player in its place, and that player
 * sends the site's origin as its referrer whatever Referrer-Policy the site itself sends, since YouTube refuses an
 * embed that does not say which site it is on. Run: node --test tests/js/view.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );

const VIEW = fs.readFileSync( path.join( __dirname, '../../blocks/video-case-study/view.js' ), 'utf8' );

function page( href ) {
	const dom = new JSDOM(
		'<!doctype html><head><meta name="referrer" content="same-origin"></head><body><div class="aiwm-cs-frame">' +
			'<a class="aiwm-cs-play" href="' + href + '"><span class="aiwm-cs-play-icon" aria-hidden="true"></span>' +
			'<span class="screen-reader-text">Play the video</span></a></div></body>',
		{ url: 'https://example.test/jobs/1/', runScripts: 'dangerously' }
	);
	const script = dom.window.document.createElement( 'script' );
	script.textContent = VIEW;
	dom.window.document.body.appendChild( script );
	return dom.window;
}

function click( win, el, extra ) {
	const event = new win.MouseEvent( 'click', Object.assign( { bubbles: true, cancelable: true, button: 0 }, extra || {} ) );
	el.dispatchEvent( event );
	return event;
}

test( 'before a click the cover is only a link: no iframe and nothing from YouTube in the page', () => {
	const win = page( 'https://www.youtube.com/watch?v=AbCdEfGhIjK' );
	const frame = win.document.querySelector( '.aiwm-cs-frame' );
	assert.equal( frame.querySelector( 'iframe' ), null );
	assert.ok( ! /youtube-nocookie|ytimg|\/embed\//.test( frame.innerHTML ), 'no player address before the click' );
} );

test( 'one click puts the youtube-nocookie player there, sending the site’s origin as its referrer', () => {
	const win = page( 'https://www.youtube.com/watch?v=AbCdEfGhIjK' );
	const event = click( win, win.document.querySelector( 'a.aiwm-cs-play' ) );
	assert.ok( event.defaultPrevented );
	const iframe = win.document.querySelector( '.aiwm-cs-frame iframe' );
	assert.ok( iframe, 'the player' );
	assert.equal( iframe.getAttribute( 'src' ), 'https://www.youtube-nocookie.com/embed/AbCdEfGhIjK?autoplay=1' );
	assert.equal( iframe.getAttribute( 'referrerpolicy' ), 'strict-origin-when-cross-origin', 'whatever the site’s own policy (same-origin here)' );
	assert.equal( iframe.getAttribute( 'title' ), 'Play the video' );
	assert.equal( win.document.querySelector( 'a.aiwm-cs-play' ), null, 'the cover is gone' );
} );

test( 'a video file gets a video element, and a modified click is left to the browser', () => {
	const win = page( 'https://example.test/wp-content/uploads/job.mp4' );
	click( win, win.document.querySelector( 'a.aiwm-cs-play' ) );
	assert.ok( win.document.querySelector( '.aiwm-cs-frame video' ) );
	assert.equal( win.document.querySelector( '.aiwm-cs-frame iframe' ), null );

	const tab = page( 'https://www.youtube.com/watch?v=AbCdEfGhIjK' );
	for ( const extra of [ { metaKey: true }, { ctrlKey: true }, { shiftKey: true }, { button: 1 } ] ) {
		assert.equal( click( tab, tab.document.querySelector( 'a.aiwm-cs-play' ), extra ).defaultPrevented, false, JSON.stringify( extra ) );
	}
	assert.equal( tab.document.querySelector( 'iframe' ), null );
} );
