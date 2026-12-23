/**
 * The "Case study list" block in the editor. No build step: plain wp.* globals. The preview is the server's own
 * render (ServerSideRender), so the editor shows exactly the cards a visitor gets; the settings sit in the sidebar.
 * Dynamic block: save() is null and nothing but the attributes is stored.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var decode = wp.htmlEntities.decodeEntities;

	var TEXTS = [
		[ 'kicker', __( 'Kicker', 'ai-with-me-case-studies' ), 80, false, undefined, __( 'Type {location} for the chosen location\'s name, as in "Real jobs in {location}". With all locations, " in {location}" is left out.', 'ai-with-me-case-studies' ) ],
		[ 'heading', __( 'Heading', 'ai-with-me-case-studies' ), 120, false, __( 'Case studies', 'ai-with-me-case-studies' ) ],
		[ 'intro', __( 'Intro', 'ai-with-me-case-studies' ), 400, true ],
		[ 'banner', __( 'Banner', 'ai-with-me-case-studies' ), 160, false ],
	];

	function empty() {
		return el( 'p', { className: 'aiwm-cs-list-empty' }, __( 'No published case studies match these settings.', 'ai-with-me-case-studies' ) );
	}

	function edit( props ) {
		var a = props.attributes;
		var set = props.setAttributes;
		var terms = wp.data.useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'aiwm_location', { hide_empty: true, per_page: 100 } );
		}, [] );
		var places = [ { label: __( 'All locations', 'ai-with-me-case-studies' ), value: '' } ].concat(
			( terms || [] ).map( function ( t ) {
				return { label: decode( t.name ), value: t.slug };
			} )
		);

		return el(
			'div',
			be.useBlockProps(),
			el(
				be.InspectorControls,
				null,
				el(
					c.PanelBody,
					{ title: __( 'Settings', 'ai-with-me-case-studies' ) },
					TEXTS.map( function ( f ) {
						return el( f[ 3 ] ? c.TextareaControl : c.TextControl, {
							key: f[ 0 ],
							label: f[ 1 ],
							placeholder: f[ 4 ],
							help: f[ 5 ],
							value: a[ f[ 0 ] ] || '',
							maxLength: f[ 2 ],
							onChange: function ( v ) {
								var next = {};
								next[ f[ 0 ] ] = v;
								set( next );
							},
						} );
					} ),
					el( c.SelectControl, {
						label: __( 'Location', 'ai-with-me-case-studies' ),
						value: a.location || '',
						options: places,
						onChange: function ( v ) {
							set( { location: v } );
						},
					} ),
					el( c.RangeControl, {
						label: __( 'How many case studies', 'ai-with-me-case-studies' ),
						value: a.layout === 'cards' ? Math.min( a.count, 3 ) : a.count,
						min: 1,
						max: a.layout === 'cards' ? 3 : 12,
						onChange: function ( v ) {
							set( { count: v || 1 } );
						},
					} ),
					el( c.SelectControl, {
						label: __( 'Layout', 'ai-with-me-case-studies' ),
						value: a.layout === 'cards' ? 'cards' : 'row',
						options: [
							{ label: __( 'Row that scrolls sideways', 'ai-with-me-case-studies' ), value: 'row' },
							{ label: __( 'One wide, the others narrow, each in its place (3 at most)', 'ai-with-me-case-studies' ), value: 'cards' },
						],
						onChange: function ( v ) {
							set( { layout: v } );
						},
					} ),
					el( c.ToggleControl, {
						label: __( 'Newest first', 'ai-with-me-case-studies' ),
						checked: a.newestFirst !== false,
						onChange: function ( v ) {
							set( { newestFirst: v } );
						},
					} )
				)
			),
			el( wp.serverSideRender, {
				block: 'ai-with-me-case-studies/case-study-list',
				attributes: a,
				EmptyResponsePlaceholder: empty,
			} )
		);
	}

	wp.blocks.registerBlockType( 'ai-with-me-case-studies/case-study-list', {
		edit: edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
