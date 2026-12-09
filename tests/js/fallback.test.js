/**
 * editor.js's save() markup against tests/fixtures/fallback.json. BlockTest holds Block::fallback() to the same
 * fixture, so the two sides are byte for byte the same. Runs under Node's own test runner: node --test tests/js/fallback.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { fallback, fallbackV1 } = require( path.join( __dirname, '../../blocks/video-case-study/editor.js' ) );
const { cases, v1 } = require( path.join( __dirname, '../fixtures/fallback.json' ) );

test( 'the fixture has cases', () => {
	assert.ok( cases.length >= 8 );
	assert.ok( v1.length >= 5 );
} );

for ( const c of cases ) {
	test( 'fallback: ' + c.name, () => {
		assert.equal( fallback( c.attrs ), c.html );
	} );
}

test( 'no field reaches the fallback as markup', () => {
	const html = cases.map( ( c ) => fallback( c.attrs ) ).join( '' );
	assert.doesNotMatch( html, /<script|<img|<!--|javascript:/i );
} );

test( 'a value and its re-encodings give the same fallback', () => {
	const base = { video: { url: 'https://www.youtube.com/watch?v=AbCdEfGhIjK&t=5s' }, problem: 'Smith & Sons <b>' };
	let attrs = base;
	for ( let i = 0; i < 4; i++ ) {
		attrs = {
			video: { url: attrs.video.url.replace( /&/g, '&amp;' ) },
			problem: attrs.problem.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ),
		};
		assert.equal( fallback( attrs ), fallback( base ), 'encoded ' + ( i + 1 ) + ' times' );
	}
} );

// The deprecated save() must give back exactly the markup version 1 saved, or the editor can't migrate those posts.
for ( const c of v1 ) {
	test( 'version 1 fallback: ' + c.name, () => {
		assert.equal( fallbackV1( c.attrs ), c.html );
	} );
}
