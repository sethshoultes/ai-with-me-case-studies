/**
 * The guided form's plain functions (form.js). Runs under Node's own test runner: node --test tests/js/form.test.js
 */
'use strict';

const test = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { addPhotos, putFirst, youtubeId, canPlay, videoName } = require( path.join( __dirname, '../../blocks/video-case-study/form.js' ) );

test( 'photos are added in order, each once, and one still uploading waits', () => {
	assert.deepEqual( addPhotos( [ 1, 2 ], [ { id: 2 }, { id: 3 }, { url: 'blob:x' } ] ), { ids: [ 1, 2, 3 ], dropped: 0 } );
} );

test( 'past six, the first six stay and the rest are counted', () => {
	assert.deepEqual( addPhotos( [ 1, 2, 3, 4, 5 ], [ { id: 6 }, { id: 7 }, { id: 8 } ] ), { ids: [ 1, 2, 3, 4, 5, 6 ], dropped: 2 } );
} );

test( 'a photo can be put first', () => {
	assert.deepEqual( putFirst( [ 1, 2, 3 ], 2 ), [ 3, 1, 2 ] );
} );

test( 'a whole YouTube link of any usual kind is read, and nothing else', () => {
	for ( const link of [ 'https://www.youtube.com/watch?v=AbCdEfGhIjK', 'youtube.com/watch?app=desktop&v=AbCdEfGhIjK&t=5s', ' https://youtu.be/AbCdEfGhIjK?si=x ', 'https://m.youtube.com/shorts/AbCdEfGhIjK', 'https://www.youtube.com/live/AbCdEfGhIjK' ] ) {
		assert.equal( youtubeId( link ), 'AbCdEfGhIjK', link );
	}
	for ( const link of [ '', 'https://youtu.be/AbCdEfGhIj', 'https://youtu.be/AbCdEfGhIjKL', 'https://vimeo.com/123456789', 'https://evil.example/?u=https://youtu.be/AbCdEfGhIjK', 'https://notyoutube.com/watch?v=AbCdEfGhIjK' ] ) {
		assert.equal( youtubeId( link ), null, link );
	}
} );

test( 'a saved video that cannot play is known', () => {
	assert.equal( canPlay( { attachment_id: 3 } ), true );
	assert.equal( canPlay( { url: 'https://example.com/wp-content/uploads/a.mp4' } ), true );
	assert.equal( canPlay( { url: 'https://example.com/wp-content/uploads/a.webm' } ), true );
	assert.equal( canPlay( { url: 'https://vimeo.com/1' } ), false );
} );

test( 'a chosen video is named by its file, and a YouTube one has no name', () => {
	assert.equal( videoName( { url: 'https://example.com/wp-content/uploads/2026/12/spring%20job.mp4' } ), 'spring job.mp4' );
	assert.equal( videoName( { url: 'https://example.com/wp-content/uploads/2026/12/spring%20job.webm' } ), 'spring job.webm' );
	assert.equal( videoName( { url: 'https://example.com/uploads/bad%E0%A4%A.mp4' } ), 'bad%E0%A4%A.mp4' );
	assert.equal( videoName( { url: 'https://youtu.be/AbCdEfGhIjK' } ), '' );
	assert.equal( videoName( { url: 'https://vimeo.com/1' } ), 'https://vimeo.com/1' );
} );
