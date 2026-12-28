/**
 * 360 Orbit SEO Toolkit: Block „Sitemap“ (HTML-Sitemap fuer Besucher).
 * Ohne Build-Schritt (wp.element.createElement statt JSX), ohne jQuery.
 * Die Ausgabe rechnet der Server (render_callback), der Editor zeigt sie
 * ueber ServerSideRender.
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StHtmlSitemap;
	if ( ! config || ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var c = wp.components;
	var be = wp.blockEditor;
	var ServerSideRender = wp.serverSideRender;

	function parse( value ) {
		return String( value || '' ).split( ',' ).map( function ( slug ) {
			return slug.trim();
		} ).filter( Boolean );
	}

	wp.blocks.registerBlockType( config.name, {
		apiVersion: 3,
		title: config.strings.title,
		description: config.strings.description,
		category: 'widgets',
		icon: 'networking',
		attributes: {
			types: { type: 'string', default: config.default }
		},
		supports: { html: false, align: [ 'wide', 'full' ] },
		edit: function ( props ) {
			var selected = parse( props.attributes.types );
			var toggle = function ( slug, on ) {
				var next = config.types.map( function ( type ) {
					return type.value;
				} ).filter( function ( value ) {
					return value === slug ? on : selected.indexOf( value ) !== -1;
				} );
				props.setAttributes( { types: next.join( ',' ) } );
			};

			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: config.strings.contents, initialOpen: true },
						config.types.map( function ( type ) {
							return el( c.CheckboxControl, {
								key: type.value,
								label: type.label,
								checked: selected.indexOf( type.value ) !== -1,
								onChange: function ( on ) {
									toggle( type.value, on );
								},
								__nextHasNoMarginBottom: true
							} );
						} )
					)
				),
				el( ServerSideRender, { block: config.name, attributes: props.attributes } )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
