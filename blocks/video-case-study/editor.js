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

	// Version 1's save() markup (Task 2's first escape, not entity-idempotent), for the deprecation below.
	function fallbackV1( attrs ) {
		return build( attrs, escapeV1 );
	}

	if ( typeof module === 'object' && module.exports ) {
		module.exports = { fallback: fallback, fallbackV1: fallbackV1 };
		return;
	}

	var wp = root.wp;
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;

	var FIELDS = [
		[ 'location', __( 'Location', 'ai-with-me-case-studies' ), 60, false ],
		[ 'problem', __( 'What happened', 'ai-with-me-case-studies' ), 600, true ],
		[ 'work', __( 'What the technician did', 'ai-with-me-case-studies' ), 600, true ],
		[ 'take', __( 'Expert’s take', 'ai-with-me-case-studies' ), 600, true ],
		[ 'writeup', __( 'Write-up', 'ai-with-me-case-studies' ), 4000, true ],
	];

	function media( label, allowed, value, onSelect, onClear ) {
		return el(
			be.MediaUploadCheck,
			null,
			el( be.MediaUpload, {
				allowedTypes: allowed,
				value: value,
				onSelect: onSelect,
				render: function ( o ) {
					return el(
						'div',
						{ className: 'aiwm-cs-edit-media' },
						el( c.Button, { variant: 'secondary', onClick: o.open }, label ),
						value ? el( c.Button, { variant: 'link', isDestructive: true, onClick: onClear }, __( 'Remove', 'ai-with-me-case-studies' ) ) : null
					);
				},
			} )
		);
	}

	function edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var video = a.video || {};
		return el(
			'div',
			be.useBlockProps( { className: 'aiwm-cs-edit' } ),
			el( 'p', { className: 'aiwm-cs-edit-title' }, __( 'Video case study', 'ai-with-me-case-studies' ) ),
			el( c.TextControl, {
				label: __( 'Video link (YouTube, or a .mp4 or .webm file in this site’s uploads)', 'ai-with-me-case-studies' ),
				value: video.attachment_id ? '' : video.url || '',
				disabled: !! video.attachment_id,
				onChange: function ( v ) {
					set( { video: v ? { url: v } : undefined } );
				},
			} ),
			media(
				video.attachment_id ? __( 'Change the Media Library video', 'ai-with-me-case-studies' ) : __( 'Or choose a Media Library video', 'ai-with-me-case-studies' ),
				[ 'video/mp4', 'video/webm' ],
				video.attachment_id,
				function ( m ) {
					set( { video: { attachment_id: m.id, url: m.url } } );
				},
				function () {
					set( { video: undefined } );
				}
			),
			media(
				a.poster ? __( 'Change the cover image', 'ai-with-me-case-studies' ) : __( 'Choose a cover image (optional)', 'ai-with-me-case-studies' ),
				[ 'image' ],
				a.poster,
				function ( m ) {
					set( { poster: m.id } );
				},
				function () {
					set( { poster: undefined } );
				}
			),
			FIELDS.map( function ( f ) {
				return el( f[ 3 ] ? c.TextareaControl : c.TextControl, {
					key: f[ 0 ],
					label: f[ 1 ],
					value: a[ f[ 0 ] ] || '',
					maxLength: f[ 2 ],
					onChange: function ( v ) {
						var next = {};
						next[ f[ 0 ] ] = v || undefined;
						set( next );
					},
				} );
			} )
		);
	}

	wp.blocks.registerBlockType( 'ai-with-me-case-studies/video-case-study', {
		edit: edit,
		save: function ( props ) {
			return el( wp.element.RawHTML, null, fallback( props.attributes ) );
		},
		// Newest first. Each holds a save() whose markup a post may still carry; the editor migrates it to save().
		deprecated: [
			{
				// Version 1 (#402 task 2): escape() did not decode entities first, so a value kses re-encoded gave other bytes.
				save: function ( props ) {
					return el( wp.element.RawHTML, null, fallbackV1( props.attributes ) );
				},
			},
		],
	} );
} )( this );
