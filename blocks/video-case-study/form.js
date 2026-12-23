/**
 * The guided form the "Video case study" block shows in the editor: one question per field, in the order a person tells
 * a job, and under it the case study as visitors will see it. It only sets the block's attributes; editor.js saves them.
 * The customer's question is the post's own title, above the form (src/Editor.php words its placeholder).
 *
 * No build step: plain wp.* globals. Under Node the file exports its plain functions for the tests.
 */
( function ( root ) {
	'use strict';

	var MAX_PHOTOS = 6; // As Photos::MAX.

	// The photos after adding some: each once, in order, at most MAX_PHOTOS. An upload under way has no id yet.
	function addPhotos( have, added ) {
		var ids = have.concat( added.map( function ( m ) {
			return m.id;
		} ) ).filter( function ( id, i, all ) {
			return !! id && all.indexOf( id ) === i;
		} );
		return { ids: ids.slice( 0, MAX_PHOTOS ), dropped: Math.max( 0, ids.length - MAX_PHOTOS ) };
	}

	// The list with the photo at `from` put first.
	function putFirst( ids, from ) {
		return [ ids[ from ] ].concat( ids.filter( function ( id, i ) {
			return i !== from;
		} ) );
	}

	// The id in a YouTube link of any usual kind, with or without https://, or null. The form saves the plain watch link,
	// which is the one Video::youtube_id() always takes.
	function youtubeId( text ) {
		var m = /^(?:https?:\/\/)?(?:youtu\.be\/|(?:www\.|m\.)?youtube\.com\/(?:(?:shorts|embed|live)\/|watch\/?\?(?:[^#]*&)?v=))([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])/i.exec( text.trim() );
		return m ? m[ 1 ] : null;
	}

	// Whether a saved video looks like one the site can play. The preview, which asks the site, has the last word.
	function canPlay( video ) {
		return !! video.attachment_id || !! youtubeId( video.url || '' ) || /^https:\/\/.+\.(mp4|webm)$/i.test( video.url || '' );
	}

	// A name for a chosen video: its file's own, or '' for a YouTube link, which has none to show.
	function videoName( video ) {
		var file = /\/([^\/?#]+\.(?:mp4|webm))(?:[?#]|$)/i.exec( video.url || '' );
		if ( ! file ) {
			return youtubeId( video.url || '' ) ? '' : video.url || '';
		}
		try {
			return decodeURIComponent( file[ 1 ] );
		} catch ( e ) {
			return file[ 1 ];
		}
	}

	if ( typeof module === 'object' && module.exports ) {
		module.exports = { addPhotos: addPhotos, putFirst: putFirst, youtubeId: youtubeId, canPlay: canPlay, videoName: videoName };
		return;
	}

	var wp = root.wp;
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var be = wp.blockEditor;
	var c = wp.components;

	var CANT_PLAY = __( 'This video can\'t be shown. Use a YouTube link, or an .mp4 or .webm video from your Media Library.', 'ai-with-me-case-studies' );

	// A phone has no way to drop a file, so the words don't offer it there.
	var CAN_DROP = ! root.matchMedia( '(hover: none)' ).matches;

	// The block's attributes at this moment. An upload can end long after it began, when the ones it began with are old.
	function now( clientId ) {
		return wp.data.select( 'core/block-editor' ).getBlockAttributes( clientId ) || {};
	}

	function uploading( busy ) {
		return busy ? el( 'p', { className: 'aiwm-cs-form-hint', role: 'status' }, el( c.Spinner ), __( 'Uploading…', 'ai-with-me-case-studies' ) ) : null;
	}

	function notice( words ) {
		wp.data.dispatch( 'core/notices' ).createWarningNotice( words, { type: 'snackbar' } );
	}

	// One text question: its label, a hint, and how much room is left once it starts to run out.
	function text( props, key, label, hint, max, long ) {
		var value = props.attributes[ key ] || '';
		var left = max - value.length;
		/* translators: %d: how many more characters fit. */
		var room = sprintf( _n( '%d character left.', '%d characters left.', left, 'ai-with-me-case-studies' ), left );
		return el( long ? c.TextareaControl : c.TextControl, {
			label: label,
			help: left <= max / 3 ? hint + ' ' + room : hint,
			value: value,
			maxLength: max,
			rows: long ? 4 : undefined,
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: long ? undefined : true,
			onChange: function ( v ) {
				var next = {};
				next[ key ] = v || undefined;
				props.setAttributes( next );
			},
		} );
	}

	function group( title, hint, children ) {
		return el.apply( null, [ 'fieldset', { className: 'aiwm-cs-form-group' }, el( 'legend', null, title ), hint ? el( 'p', { className: 'aiwm-cs-form-hint' }, hint ) : null ].concat( children ) );
	}

	function remove( label, onClick ) {
		return el( c.Button, { variant: 'link', isDestructive: true, 'aria-label': label, onClick: onClick }, __( 'Remove', 'ai-with-me-case-studies' ) );
	}

	// What went wrong with an upload, kept beside its box until the next try.
	function problem( words ) {
		return words ? el( 'p', { className: 'aiwm-cs-form-warning', role: 'alert' }, words ) : null;
	}

	// A box to focus when the button just pressed goes away, so the keyboard keeps its place.
	function useHome( label ) {
		var home = wp.element.useRef( null );
		return {
			props: { ref: home, tabIndex: -1, role: 'group', 'aria-label': label, className: 'aiwm-cs-form-home' },
			go: function () {
				if ( home.current ) {
					home.current.focus();
				}
			},
		};
	}

	function Photos( props ) {
		var ids = props.ids;
		var busy = wp.element.useState( false );
		var wrong = wp.element.useState( '' );
		var home = useHome( __( 'Photos', 'ai-with-me-case-studies' ) );
		var media = wp.data.useSelect( function ( select ) {
			return ids.map( function ( id ) {
				return select( 'core' ).getMedia( id, { context: 'view' } );
			} );
		}, [ ids.join() ] );
		return el(
			'div',
			home.props,
			ids.length ? el( 'ol', { className: 'aiwm-cs-form-photos' }, ids.map( function ( id, i ) {
				var m = media[ i ];
				var sizes = ( m && m.media_details && m.media_details.sizes ) || {};
				var src = m && ( ( sizes.medium && sizes.medium.source_url ) || m.source_url );
				/* translators: %d: a photo's place in the list. */
				var name = sprintf( __( 'Photo %d', 'ai-with-me-case-studies' ), i + 1 );
				return el(
					'li',
					{ key: id },
					src ? el( 'img', { src: src, alt: m.alt_text || name } ) : el( 'span', { className: 'aiwm-cs-form-missing' }, name ),
					i === 0 ? el( 'strong', { className: 'aiwm-cs-form-tag' }, props.hasVideo ? __( 'Shown first', 'ai-with-me-case-studies' ) : __( 'Main photo', 'ai-with-me-case-studies' ) ) : null,
					el(
						'div',
						null,
						i > 0 ? el( c.Button, {
							variant: 'link',
							/* translators: %s: a photo, such as "Photo 2". */
							'aria-label': sprintf( __( 'Put %s first', 'ai-with-me-case-studies' ), name ),
							onClick: function () {
								props.onChange( putFirst( ids, i ) );
								home.go();
							},
						}, __( 'Put first', 'ai-with-me-case-studies' ) ) : null,
						/* translators: %s: a photo, such as "Photo 2". */
						remove( sprintf( __( 'Remove %s', 'ai-with-me-case-studies' ), name ), function () {
							props.onChange( ids.filter( function ( other ) {
								return other !== id;
							} ) );
							home.go();
						} )
					)
				);
			} ) ) : null,
			ids.length < MAX_PHOTOS ? el( be.MediaPlaceholder, {
				labels: {
					title: ids.length ? __( 'Add more photos', 'ai-with-me-case-studies' ) : ( CAN_DROP ? __( 'Drop photos here, or choose them', 'ai-with-me-case-studies' ) : __( 'Choose photos', 'ai-with-me-case-studies' ) ),
					instructions: '', // WordPress hides these in a narrow box, so the hints above say it all.
				},
				accept: 'image/*',
				allowedTypes: [ 'image' ],
				multiple: true,
				onSelect: function ( list ) {
					// Called again as each file of a drop ends: they are added together, once all have.
					var added = [].concat( list );
					var waiting = added.some( function ( m ) {
						return ! m.id;
					} );
					busy[ 1 ]( waiting );
					if ( waiting ) {
						wrong[ 1 ]( '' );
						return;
					}
					var current = now( props.clientId ).photos;
					var next = addPhotos( ( current && current.ids ) || [], added );
					wrong[ 1 ]( next.dropped ? __( 'A case study holds 6 photos. The first 6 were kept.', 'ai-with-me-case-studies' ) : '' );
					props.onChange( next.ids );
				},
				onError: function ( words ) {
					busy[ 1 ]( false );
					wrong[ 1 ]( words );
				},
			} ) : el( 'p', { className: 'aiwm-cs-form-hint' }, __( 'That\'s all 6 photos. Remove one to add another.', 'ai-with-me-case-studies' ) ),
			uploading( busy[ 0 ] ),
			problem( wrong[ 0 ] )
		);
	}

	// Takes a YouTube link as soon as it is whole, so a pasted one is never left behind in the box, and says so when it isn't
	// one: plainly while it is typed, and as a warning once the person has left the box.
	function Link( props ) {
		var state = wp.element.useState( '' );
		var left = wp.element.useState( false );
		var words = state[ 0 ].trim() ? __( 'This isn\'t a whole YouTube link yet. It should look like https://www.youtube.com/watch?v=… or https://youtu.be/…', 'ai-with-me-case-studies' ) : '';
		return el(
			'div',
			null,
			el( c.TextControl, {
				label: __( 'Or paste a YouTube link', 'ai-with-me-case-studies' ),
				type: 'url',
				value: state[ 0 ],
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				onFocus: function () {
					left[ 1 ]( false );
				},
				onBlur: function () {
					left[ 1 ]( true );
				},
				onChange: function ( v ) {
					var id = youtubeId( v );
					state[ 1 ]( id ? '' : v );
					if ( id ) {
						props.onUse( 'https://www.youtube.com/watch?v=' + id );
					}
				},
			} ),
			left[ 0 ] ? problem( words ) : words && el( 'p', { className: 'aiwm-cs-form-hint' }, words )
		);
	}

	function Video( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var busy = wp.element.useState( false );
		var wrong = wp.element.useState( '' );
		var home = useHome( __( 'Video', 'ai-with-me-case-studies' ) );
		if ( ! a.video ) {
			return el( 'div', home.props, el( be.MediaPlaceholder, {
				labels: {
					title: CAN_DROP ? __( 'Drop a video here, or choose one', 'ai-with-me-case-studies' ) : __( 'Choose a video', 'ai-with-me-case-studies' ),
					instructions: '',
				},
				accept: 'video/mp4,video/webm',
				allowedTypes: [ 'video' ],
				onSelect: function ( m ) {
					busy[ 1 ]( !! m && ! m.id );
					wrong[ 1 ]( '' );
					if ( ! m || ! m.id ) {
						return; // Still uploading.
					}
					if ( now( props.clientId ).video ) {
						notice( __( 'Your upload is in the Media Library. The video you chose meanwhile was kept.', 'ai-with-me-case-studies' ) );
						return;
					}
					if ( [ 'video/mp4', 'video/webm' ].indexOf( m.mime || m.mime_type ) < 0 ) {
						wrong[ 1 ]( __( 'Many phones and browsers can\'t play this kind of video (a .mov from an iPhone is one). Save it as .mp4, or put it on YouTube and paste the link.', 'ai-with-me-case-studies' ) );
						return;
					}
					set( { video: { attachment_id: m.id, url: m.url } } );
				},
				onError: function ( words ) {
					busy[ 1 ]( false );
					wrong[ 1 ]( words );
				},
			} ), uploading( busy[ 0 ] ), problem( wrong[ 0 ] ), el( Link, {
				onUse: function ( url ) {
					set( { video: { url: url } } );
					home.go();
				},
			} ) );
		}
		return el(
			'div',
			home.props,
			el( 'p', { className: 'aiwm-cs-form-chosen' }, el( 'strong', null, videoName( a.video ) || __( 'YouTube video', 'ai-with-me-case-studies' ) ), ' ', a.video.url ? el( c.ExternalLink, { href: a.video.url }, __( 'Watch it', 'ai-with-me-case-studies' ) ) : null, ' ', remove( __( 'Remove the video', 'ai-with-me-case-studies' ), function () {
				set( { video: undefined, poster: undefined } ); // Its picture goes too, or Related jobs would go on showing it.
				home.go();
			} ) ),
			problem( canPlay( a.video ) ? '' : CANT_PLAY ),
			el( be.MediaUploadCheck, null, el( be.MediaUpload, {
				allowedTypes: [ 'image' ],
				value: a.poster,
				onSelect: function ( m ) {
					set( { poster: m.id } );
				},
				render: function ( o ) {
					return el( c.Button, { variant: 'secondary', onClick: o.open }, a.poster ? __( 'Change the picture shown before it plays', 'ai-with-me-case-studies' ) : __( 'Choose the picture shown before it plays', 'ai-with-me-case-studies' ) );
				},
			} ) ),
			a.poster ? remove( __( 'Remove the picture shown before it plays', 'ai-with-me-case-studies' ), function () {
				set( { poster: undefined } );
				home.go();
			} ) : null,
			a.poster || ! youtubeId( a.video.url || '' ) ? null : el( 'p', { className: 'aiwm-cs-form-hint' }, __( 'With none chosen, the video\'s own picture is copied from YouTube to your Media Library when you save.', 'ai-with-me-case-studies' ) )
		);
	}

	// Open or closed is the person's choice, whatever the box holds: emptying it must not close it under the cursor.
	function Story( props ) {
		var open = wp.element.useState( !! props.attributes.writeup );
		return el( 'details', {
			open: open[ 0 ],
			onToggle: function ( e ) {
				open[ 1 ]( e.currentTarget.open );
			},
		}, el( 'summary', null, __( 'A longer story (optional)', 'ai-with-me-case-studies' ) ), text( props, 'writeup', __( 'The longer story', 'ai-with-me-case-studies' ), __( 'Leave an empty line between paragraphs.', 'ai-with-me-case-studies' ), 4000, true ) );
	}

	// The card and the page as the site draws them (Rest::preview()), with its own fonts, half a second after typing stops.
	function Preview( props ) {
		var a = props.attributes;
		var title = wp.data.useSelect( function ( select ) {
			return ( select( 'core/editor' ) && select( 'core/editor' ).getEditedPostAttribute( 'title' ) ) || '';
		}, [] );
		var shown = wp.element.useState( null );
		var sent = JSON.stringify( { attributes: a, title: title } );
		wp.element.useEffect( function () {
			var old = false;
			var timer = setTimeout( function () {
				wp.apiFetch( { path: '/ai-with-me-case-studies/v1/preview', method: 'POST', data: JSON.parse( sent ) } ).then( function ( r ) {
					if ( ! old ) {
						shown[ 1 ]( r );
					}
				}, function () {
					if ( ! old ) {
						shown[ 1 ]( { failed: true } );
					}
				} );
			}, 500 );
			return function () {
				old = true;
				clearTimeout( timer );
			};
		}, [ sent ] );

		var r = shown[ 0 ];
		var body;
		if ( ! r ) {
			body = el( c.Spinner );
		} else if ( r.failed ) {
			body = problem( __( 'The preview could not load. What you typed is still here.', 'ai-with-me-case-studies' ) );
		} else if ( ! r.page ) {
			body = el( 'p', { className: title || Object.keys( a ).some( function ( key ) {
				return !! a[ key ];
			} ) ? 'aiwm-cs-form-warning' : 'aiwm-cs-form-hint' }, a.video
				? CANT_PLAY
				: __( 'Without a video or a photo, this case study won\'t show on your site, even after you publish it.', 'ai-with-me-case-studies' ) );
		} else {
			body = el(
				c.Disabled,
				null,
				el( 'h3', { className: 'aiwm-cs-form-preview-label' }, __( 'In a list of jobs', 'ai-with-me-case-studies' ) ),
				el( wp.element.RawHTML, null, r.card ),
				el( 'h3', { className: 'aiwm-cs-form-preview-label' }, __( 'On its own page', 'ai-with-me-case-studies' ) ),
				el( wp.element.RawHTML, null, r.page )
			);
		}
		return el( 'div', { className: 'aiwm-cs-form-preview' }, el( 'h2', { className: 'aiwm-cs-form-preview-title' }, __( 'How it will look', 'ai-with-me-case-studies' ) ), body );
	}

	function edit( props ) {
		var a = props.attributes;
		var ids = ( a.photos && a.photos.ids ) || [];
		return el(
			'div',
			be.useBlockProps(),
			el(
				'div',
				{ className: 'aiwm-cs-form' },
				group( __( 'The job', 'ai-with-me-case-studies' ), __( 'The customer\'s question goes in the title, at the top of this page.', 'ai-with-me-case-studies' ), [
					text( props, 'location', __( 'Town or area', 'ai-with-me-case-studies' ), __( 'Such as Sandy.', 'ai-with-me-case-studies' ), 60, false ),
					text( props, 'job_type', __( 'Kind of job', 'ai-with-me-case-studies' ), __( 'Such as Spring repair.', 'ai-with-me-case-studies' ), 60, false ),
				] ),
				group( __( 'Video', 'ai-with-me-case-studies' ), __( 'An .mp4 or .webm file, or a YouTube link. With no video or photo, it won\'t show on your site.', 'ai-with-me-case-studies' ), [
					el( Video, props ),
				] ),
				group( __( 'Photos', 'ai-with-me-case-studies' ), a.video
					? __( 'Up to 6. They show under the video and the text, in this order.', 'ai-with-me-case-studies' )
					: __( 'Up to 6. The main photo comes first on the page and is the one shown in lists. The rest follow the text.', 'ai-with-me-case-studies' ), [
					el( Photos, {
						clientId: props.clientId,
						ids: ids,
						hasVideo: !! a.video,
						onChange: function ( next ) {
							// As Photos::attribute(), which says why the ids sit under this name.
							props.setAttributes( { photos: next.length ? { ids: next } : undefined } );
						},
					} ),
				] ),
				group( __( 'What happened', 'ai-with-me-case-studies' ), '', [
					text( props, 'problem', __( 'Problem', 'ai-with-me-case-studies' ), __( 'Where the customer called from, and what was wrong.', 'ai-with-me-case-studies' ), 600, true ),
					text( props, 'work', __( 'Solution', 'ai-with-me-case-studies' ), __( 'What the technician checked, found and did.', 'ai-with-me-case-studies' ), 600, true ),
					text( props, 'take', __( 'Result', 'ai-with-me-case-studies' ), __( 'How it ended: how long it took, and how things were left.', 'ai-with-me-case-studies' ), 600, true ),
					el( Story, props ),
				] )
			),
			el( Preview, props )
		);
	}

	root.aiwmCsForm = { edit: edit };
} )( this );
