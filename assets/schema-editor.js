/**
 * 360 Orbit SEO Toolkit: Panel „Schema“ in der Seitenleiste „SEO“ (ueber den
 * Filter wp360St.editorPanels) und Panel „Hauptkategorie“ in den
 * Dokument-Einstellungen. Ohne Build-Schritt, ohne jQuery.
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StSchema;
	if ( ! config || ! wp || ! wp.element || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var c = wp.components;
	var s = config.strings;
	var editorApi = wp.editor && wp.editor.PluginDocumentSettingPanel ? wp.editor : wp.editPost;

	function format( text, value ) {
		return String( text ).replace( '%s', value );
	}

	function options( list, fallback ) {
		return [ { value: '', label: format( s['default'], fallback ) } ].concat( list.map( function ( value ) {
			return { value: value, label: 'none' === value ? s.none : value };
		} ) );
	}

	/* ------------------------------------------------------------ */
	/* Panel „Schema“ in der Seitenleiste von meta                   */
	/* ------------------------------------------------------------ */

	function SchemaPanel( props ) {
		var meta = props.meta;
		var state = useState( null );
		var result = state[ 0 ];
		var setResult = state[ 1 ];
		var loading = useState( false );

		var load = function () {
			loading[ 1 ]( true );
			wp.apiFetch( { path: config.previewPath + props.postId } ).then( function ( data ) {
				setResult( data );
			} ).catch( function () {
				setResult( { error: true } );
			} ).then( function () {
				loading[ 1 ]( false );
			} );
		};

		var links = result && result.url ? el(
			'p',
			null,
			el( c.ExternalLink, { href: 'https://search.google.com/test/rich-results?url=' + encodeURIComponent( result.url ) }, s.richResults ),
			' · ',
			el( c.ExternalLink, { href: 'https://validator.schema.org/#url=' + encodeURIComponent( result.url ) }, s.validator )
		) : null;

		return el(
			'div',
			{ className: 'wp360-st-schema-panel' },
			el( c.SelectControl, {
				label: s.pageType,
				value: meta.get( 'schema_page_type' ) || '',
				options: options( config.pageTypes, config.pageDefault ),
				help: 'FAQPage' === meta.get( 'schema_page_type' ) ? s.faqHint : undefined,
				onChange: function ( value ) {
					meta.set( 'schema_page_type', value );
				},
				__nextHasNoMarginBottom: true
			} ),
			el( c.SelectControl, {
				label: s.articleType,
				value: meta.get( 'schema_article_type' ) || '',
				options: options( config.articleTypes, 'none' === config.articleDefault ? s.none : config.articleDefault ),
				onChange: function ( value ) {
					meta.set( 'schema_article_type', value );
				},
				__nextHasNoMarginBottom: true
			} ),
			el( c.Button, { variant: 'secondary', isBusy: loading[ 0 ], onClick: load }, s.preview ),
			el( 'p', { className: 'description' }, s.previewNote ),
			result && result.error ? el( c.Notice, { status: 'error', isDismissible: false }, s.failed ) : null,
			result && result.silent ? el( c.Notice, { status: 'warning', isDismissible: false }, s.silent ) : null,
			result && result.json ? el( 'pre', { className: 'wp360-st-schema-json', style: { maxHeight: '320px', overflow: 'auto', fontSize: '11px', whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' } }, result.json ) : null,
			links
		);
	}

	if ( wp.hooks ) {
		wp.hooks.addFilter( 'wp360St.editorPanels', 'wp360-seo-toolkit/schema', function ( panels ) {
			return panels.concat( [ {
				name: 'wp360-st-schema',
				title: s.schema,
				tab: 'advanced',
				order: 30,
				initialOpen: false,
				render: function ( args ) {
					return el( SchemaPanel, { meta: args.meta, postId: args.postId } );
				}
			} ] );
		} );
	}

	/* ------------------------------------------------------------ */
	/* Panel „Hauptkategorie“                                        */
	/* ------------------------------------------------------------ */

	function PrimaryControl( props ) {
		var tax = props.taxonomy;
		var data = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			var ids = editor.getEditedPostAttribute( tax.restBase ) || [];
			var meta = editor.getEditedPostAttribute( 'meta' ) || {};
			return {
				ids: ids,
				chosen: meta[ config.metaPrefix + tax.slug ] || 0,
				terms: ids.length ? select( 'core' ).getEntityRecords( 'taxonomy', tax.slug, { include: ids, per_page: 100, context: 'view' } ) : []
			};
		}, [ tax.slug, tax.restBase ] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		if ( ! data.ids || data.ids.length < 2 || ! data.terms ) {
			return null;
		}
		var list = [ { value: '0', label: s.firstAssigned } ].concat( data.terms.map( function ( term ) {
			return { value: String( term.id ), label: term.name };
		} ) );

		return el( c.SelectControl, {
			label: tax.main ? s.primary : format( s.primaryFor, tax.label ),
			value: String( data.ids.indexOf( data.chosen ) === -1 ? 0 : data.chosen ),
			options: list,
			help: tax.main ? s.primaryHelp : undefined,
			onChange: function ( value ) {
				var next = {};
				next[ config.metaPrefix + tax.slug ] = parseInt( value, 10 ) || 0;
				editPost( { meta: next } );
			},
			__nextHasNoMarginBottom: true
		} );
	}

	function PrimaryPanel() {
		var any = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return config.taxonomies.some( function ( tax ) {
				return ( editor.getEditedPostAttribute( tax.restBase ) || [] ).length > 1;
			} );
		}, [] );
		if ( ! any ) {
			return null;
		}

		return el(
			editorApi.PluginDocumentSettingPanel,
			{ name: 'wp360-st-primary-term', title: s.primary, className: 'wp360-st-primary-term' },
			config.taxonomies.map( function ( tax ) {
				return el( PrimaryControl, { key: tax.slug, taxonomy: tax } );
			} )
		);
	}

	if ( config.taxonomies.length && wp.plugins && editorApi && editorApi.PluginDocumentSettingPanel ) {
		wp.plugins.registerPlugin( 'wp360-st-primary-term', { render: PrimaryPanel } );
	}
}( window.wp ) );
