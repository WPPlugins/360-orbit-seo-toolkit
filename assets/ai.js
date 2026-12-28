/**
 * KI-Vorschlaege des SEO Toolkit (SPEC-seo-toolkit-ai.md, Abschnitt 7).
 *
 * - Block-Editor: Knopf „Vorschlagen“ unter SEO-Titel, Beschreibung und
 *   Social-Texten der Seitenleiste (Filter wp360st.fieldExtra) und Bereich
 *   „KI-Vorschlag“ beim Bild-Block (Alt-Text).
 * - Klassischer Editor: dieselben Knoepfe in der Metabox „SEO“.
 * - Mediathek und „Anhang bearbeiten“: Knopf unter dem Alt-Text.
 * - Reiter „KI“: Verbindungstest.
 *
 * Nichts wird ohne Klick gesendet; ein Vorschlag landet erst mit Klick im
 * Feld und wird mit dem Beitrag bzw. Bild gespeichert. Ohne jQuery.
 */
( function ( wp ) {
	'use strict';

	var cfg = window.wp360StAi;
	if ( ! cfg || ! wp || ! wp.apiFetch ) {
		return;
	}
	var s = cfg.strings || {};
	var POST_FIELDS = [ 'title', 'description', 'og_title', 'og_description' ];
	// Beitraege, fuer die der Hinweis „privat / geschuetzt“ in dieser Sitzung bestaetigt wurde.
	var confirmed = {};

	function chars( text ) {
		return String( s.chars ).replace( '%d', String( Array.from( text ).length ) );
	}

	/**
	 * @param {Object} params field, post, title, content, keyword
	 * @return {Promise<Array<string>>}
	 */
	function request( params ) {
		var data = Object.assign( {}, params, { confirm: !! ( params.confirm || confirmed[ params.post ] ) } );
		return wp.apiFetch( { path: cfg.suggest, method: 'POST', data: data } ).then( function ( response ) {
			if ( data.confirm ) {
				confirmed[ params.post ] = true;
			}
			return ( response && response.suggestions ) || [];
		} );
	}

	function errorText( error ) {
		return ( error && error.message ) || s.failed;
	}

	/* ------------------------------------------------------------ */
	/* DOM-Variante (klassischer Editor, Mediathek)                  */
	/* ------------------------------------------------------------ */

	function make( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text ) {
			node.textContent = text;
		}
		return node;
	}

	/**
	 * Knopf mit Ergebnisbereich hinter einem Eingabefeld.
	 *
	 * @param {HTMLElement} input   Feld.
	 * @param {string}      label   Beschriftung des Knopfs.
	 * @param {Function}    collect Liefert die Parameter der Anfrage (oder null).
	 * @param {HTMLElement} [after] Element, hinter dem der Knopf steht (Standard: das Feld).
	 */
	function attachDom( input, label, collect, after ) {
		if ( input.hasAttribute( 'data-wp360-st-ai' ) ) {
			return;
		}
		input.setAttribute( 'data-wp360-st-ai', '1' );
		var box = make( 'div', 'wp360-st-ai' );
		var button = make( 'button', 'button button-small wp360-st-ai-button', label );
		button.type = 'button';
		var output = make( 'div', 'wp360-st-ai-output' );
		output.setAttribute( 'role', 'status' );
		output.setAttribute( 'aria-live', 'polite' );
		box.appendChild( button );
		box.appendChild( output );
		( after || input ).insertAdjacentElement( 'afterend', box );

		function use( text ) {
			input.value = text;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			output.textContent = '';
			input.focus();
		}

		function run( confirm ) {
			var params = collect();
			if ( ! params ) {
				output.textContent = s.saveFirst;
				return;
			}
			params.confirm = !! confirm;
			button.disabled = true;
			output.textContent = s.working;
			request( params ).then( function ( list ) {
				output.textContent = '';
				if ( 1 === list.length && 'alt' === params.field ) {
					var row = make( 'div', 'wp360-st-ai-item' );
					row.appendChild( make( 'span', 'wp360-st-ai-text', list[ 0 ] ) );
					var take = make( 'button', 'button button-small', s.use );
					take.type = 'button';
					take.addEventListener( 'click', function () {
						use( list[ 0 ] );
					} );
					var drop = make( 'button', 'button-link', s.discard );
					drop.type = 'button';
					drop.addEventListener( 'click', function () {
						output.textContent = '';
					} );
					row.appendChild( take );
					row.appendChild( drop );
					output.appendChild( row );
					return;
				}
				output.appendChild( make( 'p', 'wp360-st-ai-hint', s.pick ) );
				list.forEach( function ( text ) {
					var item = make( 'button', 'wp360-st-ai-item wp360-st-ai-pick' );
					item.type = 'button';
					item.appendChild( make( 'span', 'wp360-st-ai-text', text ) );
					item.appendChild( make( 'span', 'wp360-st-ai-chars', chars( text ) ) );
					item.addEventListener( 'click', function () {
						use( text );
					} );
					output.appendChild( item );
				} );
			} ).catch( function ( error ) {
				output.textContent = '';
				output.appendChild( make( 'p', 'wp360-st-ai-error', errorText( error ) ) );
				if ( error && 'wp360_st_ai_confirm' === error.code ) {
					var again = make( 'button', 'button button-small', s.send );
					again.type = 'button';
					again.addEventListener( 'click', function () {
						run( true );
					} );
					output.appendChild( again );
				}
			} ).then( function () {
				button.disabled = false;
			} );
		}

		button.addEventListener( 'click', function () {
			run( false );
		} );
	}

	function classicContent() {
		if ( window.tinymce && window.tinymce.get( 'content' ) && ! window.tinymce.get( 'content' ).isHidden() ) {
			return window.tinymce.get( 'content' ).getContent();
		}
		var area = document.getElementById( 'content' );
		return area ? area.value : '';
	}

	function postId() {
		var field = document.getElementById( 'post_ID' );
		return field ? parseInt( field.value, 10 ) || 0 : 0;
	}

	function setupClassic() {
		if ( ! cfg.buttons ) {
			return;
		}
		document.querySelectorAll( '[data-wp360-st-input]' ).forEach( function ( input ) {
			var name = input.getAttribute( 'data-wp360-st-input' );
			if ( POST_FIELDS.indexOf( name ) < 0 || ! /^(INPUT|TEXTAREA)$/.test( input.tagName ) || 'hidden' === input.type ) {
				return;
			}
			attachDom( input, s.suggest, function () {
				var title = document.getElementById( 'title' );
				return { field: name, post: postId(), title: title ? title.value : '', content: classicContent() };
			} );
		} );
	}

	var ALT_SELECTOR = '#attachment-details-two-column-alt-text, #attachment-details-alt-text, #attachment_alt';

	function setupAltFields( root ) {
		if ( ! cfg.buttons || ! root.querySelectorAll ) {
			return;
		}
		root.querySelectorAll( ALT_SELECTOR ).forEach( function ( area ) {
			if ( area.readOnly ) {
				return;
			}
			attachDom( area, s.suggestAlt, function () {
				var id = mediaId( area );
				if ( ! id ) {
					return null;
				}
				var page = document.getElementById( 'title' );
				var editor = wp.data && wp.data.select( 'core/editor' );
				var title = editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute( 'title' ) : ( page && 'attachment_alt' !== area.id ? page.value : '' );
				return { field: 'alt', post: id, title: title || '' };
			}, ( area.closest( '.attachment-details' ) || document ).querySelector( '#alt-text-description' ) );
		} );
	}

	/**
	 * Anhang zum Alt-Text-Feld: Seite „Anhang bearbeiten“, Mediathek (Rasteransicht)
	 * oder Auswahl im Medien-Dialog.
	 *
	 * @param {HTMLElement} area Feld.
	 * @return {number}
	 */
	function mediaId( area ) {
		if ( 'attachment_alt' === area.id ) {
			return postId();
		}
		var holder = area.closest( '[data-id]' );
		if ( holder ) {
			return parseInt( holder.getAttribute( 'data-id' ), 10 ) || 0;
		}
		var frame = wp.media && wp.media.frame;
		if ( ! frame ) {
			return 0;
		}
		if ( frame.model && frame.model.get && frame.model.get( 'id' ) ) {
			return parseInt( frame.model.get( 'id' ), 10 ) || 0;
		}
		var state = frame.state && frame.state();
		var selection = state && state.get && state.get( 'selection' );
		var single = selection && selection.single && selection.single();
		return single && single.get ? parseInt( single.get( 'id' ), 10 ) || 0 : 0;
	}

	function setupTest() {
		var button = document.querySelector( '[data-wp360-st-ai-test]' );
		if ( ! button ) {
			return;
		}
		var status = document.querySelector( '[data-wp360-st-ai-test-status]' );
		button.addEventListener( 'click', function () {
			button.disabled = true;
			status.classList.remove( 'is-error' );
			status.textContent = s.testing;
			wp.apiFetch( { path: cfg.test, method: 'POST' } ).then( function ( response ) {
				status.textContent = String( s.testOk ).replace( '%s', ( response && response.sample ) || '' );
			} ).catch( function ( error ) {
				status.classList.add( 'is-error' );
				status.textContent = errorText( error );
			} ).then( function () {
				button.disabled = false;
			} );
		} );
	}

	function ready( fn ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		setupTest();
		setupClassic();
		setupAltFields( document );
		if ( cfg.buttons && window.MutationObserver ) {
			// Mediathek-Dialoge werden nachtraeglich eingefuegt.
			new window.MutationObserver( function ( records ) {
				records.forEach( function ( record ) {
					record.addedNodes.forEach( function ( node ) {
						if ( 1 === node.nodeType ) {
							setupAltFields( node.parentNode || node );
						}
					} );
				} );
			} ).observe( document.body, { childList: true, subtree: true } );
		}
	} );

	/* ------------------------------------------------------------ */
	/* Block-Editor                                                  */
	/* ------------------------------------------------------------ */

	if ( ! cfg.buttons || ! wp.element || ! wp.components || ! wp.hooks || ! wp.data ) {
		return;
	}
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var c = wp.components;

	function firstKeyword( meta ) {
		var list = meta && meta.get ? meta.get( 'focus_keywords' ) : null;
		return Array.isArray( list ) && list[ 0 ] && list[ 0 ].keyword ? String( list[ 0 ].keyword ) : '';
	}

	/**
	 * Knopf und Ergebnisliste (gemeinsam fuer Felder und Alt-Text).
	 *
	 * @param {Object} props label, collect(), onUse(text), single
	 */
	function Suggest( props ) {
		var state = useState( { busy: false, list: [], error: '', confirm: false } );
		var value = state[ 0 ];
		var set = state[ 1 ];

		function run( confirm ) {
			var params = props.collect();
			if ( ! params ) {
				set( { busy: false, list: [], error: s.saveFirst, confirm: false } );
				return;
			}
			params.confirm = !! confirm;
			set( { busy: true, list: [], error: '', confirm: false } );
			request( params ).then( function ( list ) {
				set( { busy: false, list: list, error: '', confirm: false } );
			} ).catch( function ( error ) {
				set( { busy: false, list: [], error: errorText( error ), confirm: !! ( error && 'wp360_st_ai_confirm' === error.code ) } );
			} );
		}

		function use( text ) {
			props.onUse( text );
			set( { busy: false, list: [], error: '', confirm: false } );
		}

		return el(
			'div',
			{ className: 'wp360-st-ai' },
			el( c.Button, { variant: 'secondary', size: 'small', className: 'wp360-st-ai-button', isBusy: value.busy, disabled: value.busy, onClick: function () {
				run( false );
			} }, value.busy ? s.working : props.label ),
			value.error ? el( 'p', { className: 'wp360-st-ai-error', role: 'alert' }, value.error ) : null,
			value.confirm ? el( c.Button, { variant: 'secondary', size: 'small', onClick: function () {
				run( true );
			} }, s.send ) : null,
			value.list.length && ! props.single ? el( 'p', { className: 'wp360-st-ai-hint' }, s.pick ) : null,
			value.list.map( function ( text ) {
				if ( props.single ) {
					return el(
						'div',
						{ key: text, className: 'wp360-st-ai-item' },
						el( 'span', { className: 'wp360-st-ai-text' }, text ),
						el( c.Button, { variant: 'primary', size: 'small', onClick: function () {
							use( text );
						} }, s.use ),
						el( c.Button, { variant: 'link', onClick: function () {
							set( { busy: false, list: [], error: '', confirm: false } );
						} }, s.discard )
					);
				}
				return el(
					'button',
					{ key: text, type: 'button', className: 'wp360-st-ai-item wp360-st-ai-pick', onClick: function () {
						use( text );
					} },
					el( 'span', { className: 'wp360-st-ai-text' }, text ),
					el( 'span', { className: 'wp360-st-ai-chars' }, chars( text ) )
				);
			} )
		);
	}

	wp.hooks.addFilter( 'wp360st.fieldExtra', 'wp360-seo-toolkit/ai', function ( extra, ctx ) {
		if ( ! ctx || POST_FIELDS.indexOf( ctx.name ) < 0 ) {
			return extra;
		}
		return el(
			Fragment,
			null,
			extra,
			el( Suggest, {
				label: s.suggest,
				collect: function () {
					var editor = wp.data.select( 'core/editor' );
					return {
						field: ctx.name,
						post: editor.getCurrentPostId(),
						title: editor.getEditedPostAttribute( 'title' ) || '',
						content: editor.getEditedPostContent ? editor.getEditedPostContent() : '',
						keyword: firstKeyword( ctx.meta ),
					};
				},
				onUse: function ( text ) {
					ctx.meta.set( ctx.name, text );
				},
			} )
		);
	} );

	if ( wp.compose && wp.blockEditor && wp.blockEditor.InspectorControls ) {
		var withAltSuggest = wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
			return function ( props ) {
				if ( 'core/image' !== props.name || ! props.isSelected ) {
					return el( BlockEdit, props );
				}
				return el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el(
						wp.blockEditor.InspectorControls,
						// Reiter „Inhalt“ beim Alt-Text (Gruppe `content`, WordPress 7.x).
						{ group: 'content' },
						el(
							c.PanelBody,
							{ title: s.panel, initialOpen: true },
							el( Suggest, {
								label: s.suggestAlt,
								single: true,
								collect: function () {
									var id = parseInt( props.attributes.id, 10 ) || 0;
									if ( ! id ) {
										return null;
									}
									var editor = wp.data.select( 'core/editor' );
									return { field: 'alt', post: id, title: ( editor && editor.getEditedPostAttribute( 'title' ) ) || '' };
								},
								onUse: function ( text ) {
									props.setAttributes( { alt: text } );
								},
							} )
						)
					)
				);
			};
		}, 'wp360StAiAltSuggest' );
		wp.hooks.addFilter( 'editor.BlockEdit', 'wp360-seo-toolkit/ai-alt', withAltSuggest );
	}
}( window.wp ) );
