/**
 * 360 Orbit SEO Toolkit: Block „Breadcrumbs“.
 * Ohne Build-Schritt (wp.element.createElement statt JSX), ohne jQuery.
 * Die Ausgabe rechnet der Server (render_callback) fuer den bearbeiteten Beitrag.
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StBreadcrumbs;
	if ( ! config || ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( config.name, {
		apiVersion: 3,
		title: config.strings.title,
		description: config.strings.description,
		category: 'theme',
		icon: 'arrow-right-alt2',
		usesContext: [ 'postId', 'postType' ],
		supports: { html: false, align: [ 'wide', 'full' ] },
		edit: function ( props ) {
			return el(
				'div',
				be.useBlockProps(),
				el( ServerSideRender, {
					block: config.name,
					attributes: props.attributes,
					urlQueryArgs: props.context && props.context.postId ? { post_id: props.context.postId } : {}
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
