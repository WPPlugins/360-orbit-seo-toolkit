/**
 * 360 Orbit SEO Toolkit: Block „FAQ“.
 * Ohne Build-Schritt (wp.element.createElement statt JSX), ohne jQuery.
 * Gespeichert wird festes Markup (<details>/<summary>, ohne Skript auf der
 * Website); die Fragen stehen zusaetzlich als Attribut `items` im
 * Block-Kommentar, daraus liest der Server das FAQPage-Schema.
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StFaq;
	if ( ! config || ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var c = wp.components;
	var s = config.strings;

	function update( items, index, key, value ) {
		return items.map( function ( item, i ) {
			if ( i !== index ) {
				return item;
			}
			var next = { question: item.question || '', answer: item.answer || '' };
			next[ key ] = value;
			return next;
		} );
	}

	wp.blocks.registerBlockType( config.name, {
		apiVersion: 3,
		title: config.strings.title,
		description: config.strings.description,
		category: 'text',
		icon: 'editor-help',
		attributes: {
			items: { type: 'array', default: [] }
		},
		supports: { html: false, anchor: true, spacing: { margin: true } },
		edit: function ( props ) {
			var items = props.attributes.items || [];
			if ( ! items.length ) {
				items = [ { question: '', answer: '' } ];
			}
			var set = function ( next ) {
				props.setAttributes( { items: next } );
			};

			return el(
				'div',
				be.useBlockProps( { className: 'wp360-st-faq' } ),
				el(
					be.InspectorControls,
					null,
					el( c.PanelBody, { title: config.strings.title, initialOpen: true }, el( 'p', null, s.note ) )
				),
				items.map( function ( item, index ) {
					return el(
						'div',
						{ key: index, className: 'wp360-st-faq__edit-item', style: { marginBottom: '1em' } },
						el( be.RichText, {
							tagName: 'p',
							className: 'wp360-st-faq__question',
							style: { fontWeight: 600, marginBottom: '0.25em' },
							value: item.question,
							allowedFormats: [],
							placeholder: s.question,
							'aria-label': s.question,
							onChange: function ( value ) {
								set( update( items, index, 'question', value ) );
							}
						} ),
						el( be.RichText, {
							tagName: 'div',
							className: 'wp360-st-faq__answer',
							value: item.answer,
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
							placeholder: s.answer,
							'aria-label': s.answer,
							onChange: function ( value ) {
								set( update( items, index, 'answer', value ) );
							}
						} ),
						items.length > 1 ? el( c.Button, {
							variant: 'link',
							isDestructive: true,
							onClick: function () {
								set( items.filter( function ( entry, i ) {
									return i !== index;
								} ) );
							}
						}, s.remove ) : null
					);
				} ),
				el( c.Button, {
					variant: 'secondary',
					onClick: function () {
						set( items.concat( [ { question: '', answer: '' } ] ) );
					}
				}, s.add )
			);
		},
		save: function ( props ) {
			var items = ( props.attributes.items || [] ).filter( function ( item ) {
				return item.question && item.answer;
			} );

			return el(
				'div',
				be.useBlockProps.save( { className: 'wp360-st-faq' } ),
				items.map( function ( item, index ) {
					return el(
						'details',
						{ key: index, className: 'wp360-st-faq__item' },
						el( be.RichText.Content, { tagName: 'summary', className: 'wp360-st-faq__question', value: item.question } ),
						el( be.RichText.Content, { tagName: 'div', className: 'wp360-st-faq__answer', value: item.answer } )
					);
				} )
			);
		}
	} );
}( window.wp ) );
