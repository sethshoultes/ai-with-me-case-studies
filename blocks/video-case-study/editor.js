/**
 * The "Video case study" block in the editor. No build step: plain wp.* globals.
 *
 * save() returns the fallback, the markup a post keeps when this add-on is switched off. fallback() here and
 * Block::fallback() in src/Block.php build it byte for byte the same (tests/fixtures/fallback.json holds both to it),
 * so a post written by a tool opens in the editor as a valid block. A later change to the fallback adds a
 * `deprecated` entry holding the old save(); never edit it in place.
 *
 * Under Node (the parity test) the file exports fallback() and registers nothing.
 */
( function ( root ) {
	'use strict';

	// Saved markup can't follow a language (the editor would call the block invalid when it changes), so these stay as written.
	var LABELS = {
		problem: 'What happened',
		work: 'What the technician did',
		take: "Expert's take",
		link: 'Watch the video',
	};
	var PARTS = [ 'problem', 'work', 'take' ];

	var NAMED = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };
	var ENTITY = /&(?:(amp|lt|gt|quot|apos)|#([0-9]{1,7})|#[xX]([0-9a-fA-F]{1,6}));/g;

	// The five named entities and numeric ones as their characters, again and again until none is left, so any depth
	// of re-encoding comes back to the text. A numeric entity outside Unicode, a surrogate or NUL stays as written.
	// As Block::decode().
	function decode( text ) {
		var before;
		do {
			before = text;
			text = text.replace( ENTITY, function ( all, name, dec, hex ) {
				if ( name ) {
					return NAMED[ name ];
				}
				var code = hex ? parseInt( hex, 16 ) : parseInt( dec, 10 );
				var ok = code > 0 && code <= 0x10ffff && ( code < 0xd800 || code > 0xdfff );
				return ok ? String.fromCodePoint( code ) : all;
			} );
		} while ( text !== before );
		return text;
	}

	// &, <, >, " and ' as entities, always: the first fallback's escape (version 1, kept for its deprecation).
	function escapeV1( text ) {
		return String( text )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	// After decode(), so a value kses rewrote on save ("&" to "&amp;", "&amp;" to "&amp;amp;") gives the same fallback as
	// the value before; and only named references, which kses keeps on WordPress 6.9 and 7.2 alike (6.9 pads a numeric
	// one to &#039;, 7.2 strips it to &#39;). Block::escape() does exactly this.
	function escape( text ) {
		return decode( String( text ) )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&apos;' );
	}

	// Only spaces, tabs and line feeds, as PHP's trim( $s, " \t\n" ).
	function trim( text ) {
		return text.replace( /^[ \t\n]+|[ \t\n]+$/g, '' );
	}

	// Blank lines split paragraphs, single line breaks become <br>. As Block::paragraphs().
	function paragraphs( text, esc ) {
		if ( typeof text !== 'string' ) {
			return '';
		}
		return text
			.replace( /\r\n?/g, '\n' )
			.split( /\n[ \t]*\n/ )
			.map( trim )
			.filter( function ( p ) {
				return p !== '';
			} )
			.map( function ( p ) {
				return '<p>' + esc( p ).replace( /\n/g, '<br>' ) + '</p>';
			} )
			.join( '' );
	}

	// The fallback's markup, with the given escape: escape for the current save(), escapeV1 for version 1's.
	function build( attrs, esc ) {
		var html = '';
		var location = typeof attrs.location === 'string' ? trim( attrs.location ) : '';
		if ( location !== '' ) {
			html += '<p class="aiwm-cs-location">' + esc( location ) + '</p>';
		}
		var jobType = typeof attrs.job_type === 'string' ? trim( attrs.job_type ) : '';
		if ( jobType !== '' ) {
			html += '<p class="aiwm-cs-job-type">' + esc( jobType ) + '</p>';
		}
		PARTS.forEach( function ( key ) {
			var ps = paragraphs( attrs[ key ], esc );
			if ( ps !== '' ) {
				html += '<h2>' + esc( LABELS[ key ] ) + '</h2>' + ps;
			}
		} );
		html += paragraphs( attrs.writeup, esc );
		var url = attrs.video && typeof attrs.video.url === 'string' ? trim( attrs.video.url ) : '';
		if ( url.indexOf( 'https://' ) === 0 ) {
			html += '<p><a href="' + esc( url ) + '">' + esc( LABELS.link ) + '</a></p>';
		}
		return '<div class="wp-block-ai-with-me-case-studies-video-case-study">' + html + '</div>';
	}

	function fallback( attrs ) {
		return build( attrs, escape );
	}

	// Version 1's save() markup (its first escape, not entity-idempotent), for the deprecation below.
	function fallbackV1( attrs ) {
		return build( attrs, escapeV1 );
	}

	if ( typeof module === 'object' && module.exports ) {
		module.exports = { fallback: fallback, fallbackV1: fallbackV1 };
		return;
	}

	var wp = root.wp;
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'ai-with-me-case-studies/video-case-study', {
		edit: root.aiwmCsForm.edit, // form.js, which block.json loads first.
		save: function ( props ) {
			return el( wp.element.RawHTML, null, fallback( props.attributes ) );
		},
		// Newest first. Each holds a save() whose markup a post may still carry; the editor migrates it to save().
		deprecated: [
			{
				// Version 1: escape() did not decode entities first, so a value kses re-encoded gave other bytes.
				save: function ( props ) {
					return el( wp.element.RawHTML, null, fallbackV1( props.attributes ) );
				},
			},
		],
	} );
} )( this );
