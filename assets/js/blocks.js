/**
 * Ostal blocks for the block editor (server-side rendered, no build step).
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var Notice = wp.components.Notice;
	var ServerSideRender = wp.serverSideRender;
	var data = window.ostalBlocks || { properties: [], i18n: {} };
	var t = data.i18n || {};

	function propertyOptions() {
		return [ { value: 0, label: t.firstProperty || '—' } ].concat( data.properties || [] );
	}

	function stayEdit( name ) {
		return function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps();
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: t.settings, initialOpen: true },
						( data.properties || [] ).length ? null : el( Notice, { status: 'warning', isDismissible: false }, t.noProperties ),
						el( SelectControl, {
							label: t.property,
							value: a.apartment,
							options: propertyOptions(),
							onChange: function ( v ) {
								set( { apartment: parseInt( v, 10 ) || 0 } );
							},
						} ),
						el( RangeControl, {
							label: t.months,
							value: a.months,
							min: 1,
							max: 6,
							onChange: function ( v ) {
								set( { months: v } );
							},
						} ),
						el( ToggleControl, {
							label: t.prices,
							checked: !! a.prices,
							onChange: function ( v ) {
								set( { prices: v } );
							},
						} ),
						el( TextControl, {
							label: t.title,
							value: a.title,
							onChange: function ( v ) {
								set( { title: v } );
							},
						} )
					)
				),
				el( 'div', blockProps, el( ServerSideRender, { block: name, attributes: a } ) )
			);
		};
	}

	wp.blocks.registerBlockType( 'ostal/booking', { edit: stayEdit( 'ostal/booking' ), save: function () {
		return null;
	} } );
	wp.blocks.registerBlockType( 'ostal/calendar', { edit: stayEdit( 'ostal/calendar' ), save: function () {
		return null;
	} } );
	wp.blocks.registerBlockType( 'ostal/engine', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps();
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: t.settings, initialOpen: true },
						el( TextControl, {
							label: t.url,
							value: a.url,
							placeholder: data.engineUrl || 'https://login.smoobu.com/fr/booking-tool/iframe/…',
							onChange: function ( v ) {
								set( { url: v } );
							},
						} ),
						el( ToggleControl, {
							label: t.consent,
							checked: !! a.consent,
							onChange: function ( v ) {
								set( { consent: v } );
							},
						} )
					)
				),
				el( 'div', blockProps, el( ServerSideRender, { block: 'ostal/engine', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		},
	} );

}( window.wp ) );
