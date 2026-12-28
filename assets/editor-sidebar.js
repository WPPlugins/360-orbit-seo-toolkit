/**
 * 360 Orbit SEO Toolkit: Seitenleiste „SEO“ im Block-Editor.
 * Ohne Build-Schritt (wp.element.createElement statt JSX), ohne jQuery.
 *
 * Reiter Allgemein, Social, Erweitert. Leere Felder verwenden die Vorlage; die
 * Vorschau rechnet der Server (POST wp360-seo-toolkit/v1/preview).
 *
 * Erweiterung: Andere Module haengen Panels ueber den Filter
 * `wp360St.editorPanels` ein (siehe DOCS.md, „Für Entwickler“).
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StEditor;
	var preview = window.wp360StPreview;
	if ( ! config || ! preview || ! wp || ! wp.plugins || ! wp.element ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var c = wp.components;
	var editorApi = wp.editor && wp.editor.PluginSidebar ? wp.editor : wp.editPost;
	var PluginSidebar = editorApi.PluginSidebar;
	var PluginSidebarMoreMenuItem = editorApi.PluginSidebarMoreMenuItem;
	var MediaUpload = wp.blockEditor && wp.blockEditor.MediaUpload;
	var MediaUploadCheck = wp.blockEditor && wp.blockEditor.MediaUploadCheck;
	var s = config.strings || {};
	var prefix = config.prefix;
	var limits = config.limits;
	var NAME = 'wp360-seo-toolkit';
	var BUILTIN_TABS = [ 'general', 'social', 'advanced' ];
	var ROBOTS_FLAGS = [ 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ];

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( text ).replace( /%(\d)\$d/g, function ( match, index ) {
			return String( args[ index - 1 ] );
		} );
	}

	/* ------------------------------------------------------------ */
	/* Daten                                                        */
	/* ------------------------------------------------------------ */

	function useSeoMeta() {
		var meta = useSelect( function ( select ) {
			return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		return {
			get: function ( name ) {
				return meta[ prefix + name ];
			},
			set: function ( name, value ) {
				// Immer das ganze Meta-Objekt: Teil-Objekte ersetzen die Bearbeitung.
				var next = Object.assign( {}, meta );
				next[ prefix + name ] = value;
				editPost( { meta: next } );
			},
		};
	}

	function robotsValue( meta ) {
		var value = meta.get( 'robots' );
		return Object.assign(
			{ noindex: false, nofollow: false, noarchive: false, nosnippet: false, noimageindex: false, max_snippet: -1, max_image_preview: '', max_video_preview: -1 },
			value && 'object' === typeof value ? value : {}
		);
	}

	/** Vorschau vom Server, verzoegert nach Eingaben. */
	function usePreview( meta ) {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				title: editor.getEditedPostAttribute( 'title' ) || '',
				excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
				content: editor.getEditedPostContent ? editor.getEditedPostContent() : editor.getEditedPostAttribute( 'content' ) || '',
				image: editor.getEditedPostAttribute( 'featured_media' ) || 0,
			};
		}, [] );
		var fields = {};
		[ 'title', 'description', 'og_title', 'og_description', 'og_image', 'x_title', 'x_description', 'x_image' ].forEach( function ( name ) {
			var value = meta.get( name );
			fields[ name ] = undefined === value || null === value ? '' : value;
		} );
		var request = JSON.stringify( { post: post.id, title: post.title, excerpt: post.excerpt, content: post.content, image: post.image, fields: fields } );
		var state = useState( { data: null, loading: true, failed: false } );
		var result = state[ 0 ];
		var setResult = state[ 1 ];

		useEffect(
			function () {
				var active = true;
				setResult( function ( previous ) {
					return { data: previous.data, loading: true, failed: false };
				} );
				var timer = setTimeout( function () {
					wp.apiFetch( { path: config.previewPath, method: 'POST', data: JSON.parse( request ) } )
						.then( function ( data ) {
							if ( active ) {
								setResult( { data: data, loading: false, failed: false } );
							}
						} )
						.catch( function () {
							if ( active ) {
								setResult( function ( previous ) {
									return { data: previous.data, loading: false, failed: true };
								} );
							}
						} );
				}, 600 );
				return function () {
					active = false;
					clearTimeout( timer );
				};
			},
			[ request ]
		);

		return result;
	}

	/* ------------------------------------------------------------ */
	/* Bausteine                                                    */
	/* ------------------------------------------------------------ */

	/** Fuegt eine Variable an der Schreibmarke des Felds ein. */
	function VariableMenu( props ) {
		return el( c.Dropdown, {
			className: 'wp360-st-variable-menu',
			popoverProps: { placement: 'bottom-end' },
			renderToggle: function ( toggle ) {
				return el( c.Button, { variant: 'link', onClick: toggle.onToggle, 'aria-expanded': toggle.isOpen }, s.insertVariable );
			},
			renderContent: function ( content ) {
				return el(
					'div',
					{ className: 'wp360-st-variable-list' },
					config.variables.map( function ( name ) {
						return el(
							c.Button,
							{
								key: name,
								variant: 'secondary',
								size: 'small',
								onClick: function () {
									props.onInsert( '%' + name + '%' );
									content.onClose();
								},
							},
							'%' + name + '%'
						);
					} )
				);
			},
		} );
	}

	/**
	 * Textfeld mit Variablen-Auswahl; Platzhalter ist das Ergebnis der Vorlage.
	 */
	function TemplateField( props ) {
		var id = 'wp360-st-field-' + props.name;
		var value = props.meta.get( props.name ) || '';
		var Control = props.multiline ? c.TextareaControl : c.TextControl;

		function insert( variable ) {
			var input = document.getElementById( id );
			var start = input && 'number' === typeof input.selectionStart ? input.selectionStart : value.length;
			var end = input && 'number' === typeof input.selectionEnd ? input.selectionEnd : value.length;
			var before = value.slice( 0, start );
			var spaced = before && ! /\s$/.test( before ) ? ' ' + variable : variable;
			props.meta.set( props.name, before + spaced + value.slice( end ) );
		}

		return el(
			'div',
			{ className: 'wp360-st-field' },
			el(
				Control,
				{
					id: id,
					label: props.label,
					value: value,
					placeholder: props.placeholder || '',
					help: props.help,
					rows: props.multiline ? 3 : undefined,
					onChange: function ( next ) {
						props.meta.set( props.name, next );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: props.multiline ? undefined : true,
				}
			),
			false === props.variables ? null : el( VariableMenu, { onInsert: insert } ),
			// Erweiterungen je Feld (z. B. KI-Vorschlaege aus assets/ai.js).
			wp.hooks ? wp.hooks.applyFilters( 'wp360st.fieldExtra', null, { name: props.name, meta: props.meta } ) : null
		);
	}

	function LengthBar( props ) {
		var width = preview.measure( props.text, props.kind );
		var rating = preview.rate( width, props.max );
		return el(
			'div',
			{ className: 'wp360-st-length is-' + rating.state },
			el( 'div', { className: 'wp360-st-length__track', 'aria-hidden': 'true' }, el( 'span', { style: { width: rating.percent + '%' } } ) ),
			el(
				'p',
				{ className: 'wp360-st-length__label' },
				props.label + ': ' + format( s.width, width, props.max ) + ( 'long' === rating.state ? ' – ' + s.tooLong : '' )
			)
		);
	}

	function ImageField( props ) {
		var id = parseInt( props.meta.get( props.name ), 10 ) || 0;
		var media = useSelect(
			function ( select ) {
				return id ? select( 'core' ).getMedia( id, { context: 'view' } ) : null;
			},
			[ id ]
		);
		var url = media && ( ( media.media_details && media.media_details.sizes && media.media_details.sizes.medium && media.media_details.sizes.medium.source_url ) || media.source_url );

		if ( ! MediaUpload ) {
			return null;
		}
		return el(
			'div',
			{ className: 'wp360-st-image' },
			el( 'p', { className: 'wp360-st-image__label' }, props.label ),
			url ? el( 'img', { src: url, alt: '' } ) : null,
			el(
				MediaUploadCheck,
				null,
				el( MediaUpload, {
					allowedTypes: [ 'image' ],
					value: id,
					title: props.label,
					onSelect: function ( item ) {
						props.meta.set( props.name, item && item.id ? item.id : 0 );
					},
					render: function ( upload ) {
						return el(
							'div',
							{ className: 'wp360-st-image__actions' },
							el( c.Button, { variant: 'secondary', onClick: upload.open }, id ? s.replaceImage : s.chooseImage ),
							id
								? el(
										c.Button,
										{
											variant: 'link',
											isDestructive: true,
											onClick: function () {
												props.meta.set( props.name, 0 );
											},
										},
										s.removeImage
								  )
								: null
						);
					},
				} )
			),
			props.help ? el( 'p', { className: 'components-base-control__help' }, props.help ) : null
		);
	}

	/* ------------------------------------------------------------ */
	/* Vorschauen                                                   */
	/* ------------------------------------------------------------ */

	function Snippet( props ) {
		var mode = useState( 'desktop' );
		var data = props.preview.data || {};
		var url = useSelect( function ( select ) {
			return select( 'core/editor' ).getPermalink() || '';
		}, [] );
		var crumb = preview.breadcrumb( url );
		var descMax = 'mobile' === mode[ 0 ] ? limits.descriptionMobile : limits.description;
		var title = data.title || '';
		var description = data.description || '';
		var fromTemplateTitle = ! ( props.meta.get( 'title' ) || '' ).trim();
		var fromTemplateDescription = ! ( props.meta.get( 'description' ) || '' ).trim();

		return el(
			'div',
			{ className: 'wp360-st-snippet-wrap' },
			el(
				'div',
				{ className: 'wp360-st-preview-head' },
				el( 'p', { className: 'wp360-st-preview-title' }, s.preview ),
				el(
					'div',
					{ className: 'wp360-st-switch', role: 'group', 'aria-label': s.preview },
					[ 'desktop', 'mobile' ].map( function ( key ) {
						return el(
							c.Button,
							{
								key: key,
								size: 'small',
								variant: mode[ 0 ] === key ? 'primary' : 'secondary',
								'aria-pressed': mode[ 0 ] === key,
								onClick: function () {
									mode[ 1 ]( key );
								},
							},
							s[ key ]
						);
					} )
				)
			),
			el(
				'div',
				{ className: 'wp360-st-snippet is-' + mode[ 0 ], 'aria-live': 'polite', 'aria-busy': props.preview.loading },
				el(
					'div',
					{ className: 'wp360-st-snippet__site' },
					el( 'span', { className: 'wp360-st-snippet__name' }, data.site_name || crumb.host ),
					el( 'span', { className: 'wp360-st-snippet__url' }, crumb.host + crumb.path )
				),
				el( 'p', { className: 'wp360-st-snippet__title' + ( fromTemplateTitle ? ' is-template' : '' ) }, preview.truncate( title, 'title', limits.title ) ),
				description
					? el( 'p', { className: 'wp360-st-snippet__desc' + ( fromTemplateDescription ? ' is-template' : '' ) }, preview.truncate( description, 'description', descMax ) )
					: el( 'p', { className: 'wp360-st-snippet__desc is-empty' }, s.noDescription )
			),
			el( LengthBar, { text: title, kind: 'title', max: limits.title, label: s.seoTitle } ),
			el( LengthBar, { text: description, kind: 'description', max: descMax, label: s.description } ),
			el( 'p', { className: 'components-base-control__help' }, s.guide ),
			props.preview.failed ? el( c.Notice, { status: 'warning', isDismissible: false }, s.previewFailed ) : null
		);
	}

	function SocialCard( props ) {
		var image = props.image || {};
		var crumb = preview.breadcrumb( props.url );
		return el(
			'div',
			{ className: 'wp360-st-card is-' + props.variant },
			el( 'p', { className: 'wp360-st-preview-title' }, props.label ),
			el(
				'div',
				{ className: 'wp360-st-card__box' },
				image.url ? el( 'img', { className: 'wp360-st-card__image', src: image.url, alt: '' } ) : el( 'div', { className: 'wp360-st-card__image is-empty' }, s.noImage ),
				el(
					'div',
					{ className: 'wp360-st-card__text' },
					el( 'span', { className: 'wp360-st-card__host' }, crumb.host ),
					el( 'span', { className: 'wp360-st-card__title' }, props.title ),
					props.description ? el( 'span', { className: 'wp360-st-card__desc' }, props.description ) : null
				)
			)
		);
	}

	/* ------------------------------------------------------------ */
	/* Reiter                                                       */
	/* ------------------------------------------------------------ */

	function GeneralTab( props ) {
		var data = props.preview.data || {};
		return el(
			Fragment,
			null,
			el( TemplateField, { meta: props.meta, name: 'title', label: s.seoTitle, placeholder: data.template_title } ),
			el( TemplateField, { meta: props.meta, name: 'description', label: s.description, placeholder: data.template_description, multiline: true, help: s.emptyUsesTpl } ),
			el( Snippet, { meta: props.meta, preview: props.preview } )
		);
	}

	function SocialTab( props ) {
		var data = props.preview.data || {};
		var url = useSelect( function ( select ) {
			return select( 'core/editor' ).getPermalink() || '';
		}, [] );
		var hasOwnX = !! ( props.meta.get( 'x_title' ) || props.meta.get( 'x_description' ) || parseInt( props.meta.get( 'x_image' ), 10 ) );
		var ownX = useState( hasOwnX );
		var showX = ownX[ 0 ] || hasOwnX;

		return el(
			Fragment,
			null,
			el( TemplateField, { meta: props.meta, name: 'og_title', label: s.ogTitle, placeholder: data.title } ),
			el( TemplateField, { meta: props.meta, name: 'og_description', label: s.ogDescription, placeholder: data.description, multiline: true, help: s.ogEmpty } ),
			el( ImageField, { meta: props.meta, name: 'og_image', label: s.image, help: s.imageHint } ),
			el( SocialCard, { variant: 'facebook', label: s.facebook, url: url, image: data.image, title: data.og_title || '', description: data.og_description || '' } ),
			el( c.CheckboxControl, {
				label: s.ownX,
				help: s.ownXHint,
				checked: showX,
				disabled: hasOwnX,
				onChange: ownX[ 1 ],
				__nextHasNoMarginBottom: true,
			} ),
			showX
				? el(
						Fragment,
						null,
						el( TemplateField, { meta: props.meta, name: 'x_title', label: s.xTitle, placeholder: data.og_title } ),
						el( TemplateField, { meta: props.meta, name: 'x_description', label: s.xDescription, placeholder: data.og_description, multiline: true } ),
						el( ImageField, { meta: props.meta, name: 'x_image', label: s.xImage } )
				  )
				: null,
			el( SocialCard, {
				variant: 'x',
				label: s.x + ( config.xSite ? ' (@' + config.xSite + ')' : '' ),
				url: url,
				image: data.x_image && data.x_image.url ? data.x_image : data.image,
				title: data.x_title || '',
				description: data.x_description || '',
			} )
		);
	}

	function AdvancedTab( props ) {
		var robots = robotsValue( props.meta );
		var url = useSelect( function ( select ) {
			return select( 'core/editor' ).getPermalink() || '';
		}, [] );

		function setRobots( key, value ) {
			var next = Object.assign( {}, robots );
			next[ key ] = value;
			props.meta.set( 'robots', next );
		}
		function number( value ) {
			var parsed = parseInt( value, 10 );
			return isNaN( parsed ) ? -1 : Math.max( -1, parsed );
		}

		return el(
			Fragment,
			null,
			el( c.TextControl, {
				label: s.canonical,
				type: 'url',
				value: props.meta.get( 'canonical' ) || '',
				placeholder: url,
				help: s.canonicalHint,
				onChange: function ( value ) {
					props.meta.set( 'canonical', value );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( c.CheckboxControl, {
				label: s.sitemapExclude,
				help: s.sitemapHint,
				checked: !! parseInt( props.meta.get( 'sitemap_exclude' ), 10 ),
				onChange: function ( checked ) {
					props.meta.set( 'sitemap_exclude', checked ? 1 : 0 );
				},
				__nextHasNoMarginBottom: true,
			} ),
			el(
				'fieldset',
				{ className: 'wp360-st-robots' },
				el( 'legend', null, s.robots ),
				ROBOTS_FLAGS.map( function ( flag ) {
					return el( c.CheckboxControl, {
						key: flag,
						label: s[ flag ],
						checked: !! robots[ flag ],
						onChange: function ( checked ) {
							setRobots( flag, checked );
						},
						__nextHasNoMarginBottom: true,
					} );
				} ),
				el( 'p', { className: 'components-base-control__help' }, s.robotsHint )
			),
			el( c.TextControl, {
				label: s.maxSnippet,
				type: 'number',
				min: -1,
				value: String( robots.max_snippet ),
				onChange: function ( value ) {
					setRobots( 'max_snippet', number( value ) );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( c.SelectControl, {
				label: s.maxImagePreview,
				value: robots.max_image_preview,
				options: [
					{ value: '', label: s.previewDefault },
					{ value: 'large', label: s.previewLarge },
					{ value: 'standard', label: s.previewStandard },
					{ value: 'none', label: s.previewNone },
				],
				onChange: function ( value ) {
					setRobots( 'max_image_preview', value );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( c.TextControl, {
				label: s.maxVideoPreview,
				type: 'number',
				min: -1,
				value: String( robots.max_video_preview ),
				onChange: function ( value ) {
					setRobots( 'max_video_preview', number( value ) );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} )
		);
	}

	/* ------------------------------------------------------------ */
	/* Erweiterungspunkt                                            */
	/* ------------------------------------------------------------ */

	/**
	 * Panels anderer Module: Liste von { name, title, tab, order, render }.
	 * tab: 'general', 'social', 'advanced' oder leer (eigener Reiter).
	 * render( { meta, preview, postId, postType } ) liefert ein Element.
	 */
	function extraPanels( postId ) {
		var panels = wp.hooks ? wp.hooks.applyFilters( 'wp360St.editorPanels', [], { postId: postId, postType: config.postType } ) : [];
		return ( Array.isArray( panels ) ? panels : [] )
			.filter( function ( panel ) {
				return panel && panel.name && 'function' === typeof panel.render;
			} )
			.sort( function ( a, b ) {
				return ( a.order || 10 ) - ( b.order || 10 );
			} );
	}

	function PanelList( props ) {
		return props.panels.map( function ( panel ) {
			return el(
				c.PanelBody,
				{ key: panel.name, title: panel.title, initialOpen: false !== panel.initialOpen, className: 'wp360-st-extra-panel' },
				panel.render( props.args )
			);
		} );
	}

	/* ------------------------------------------------------------ */
	/* Seitenleiste                                                 */
	/* ------------------------------------------------------------ */

	function Sidebar() {
		var meta = useSeoMeta();
		var result = usePreview( meta );
		var postId = useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostId();
		}, [] );
		var panels = extraPanels( postId );
		var args = { meta: meta, preview: result, postId: postId, postType: config.postType };
		var tabs = [
			{ name: 'general', title: s.tabGeneral },
			{ name: 'social', title: s.tabSocial },
			{ name: 'advanced', title: s.tabAdvanced },
		];
		panels.forEach( function ( panel ) {
			if ( BUILTIN_TABS.indexOf( panel.tab ) < 0 && ! tabs.some( function ( tab ) { return tab.name === panel.name; } ) ) {
				tabs.push( { name: panel.name, title: panel.title, panel: panel } );
			}
		} );
		var content = { general: GeneralTab, social: SocialTab, advanced: AdvancedTab };

		return el(
			Fragment,
			null,
			el( PluginSidebarMoreMenuItem, { target: NAME, icon: 'search' }, s.menuItem ),
			el(
				PluginSidebar,
				{ name: NAME, title: s.sidebar, icon: 'search', className: 'wp360-st-sidebar' },
				el( c.TabPanel, { className: 'wp360-st-tabs', tabs: tabs }, function ( tab ) {
					if ( tab.panel ) {
						return el( 'div', { className: 'wp360-st-tab' }, tab.panel.render( args ) );
					}
					return el(
						'div',
						{ className: 'wp360-st-tab' },
						el( content[ tab.name ], { meta: meta, preview: result } ),
						el( PanelList, {
							args: args,
							panels: panels.filter( function ( panel ) {
								return panel.tab === tab.name;
							} ),
						} )
					);
				} )
			)
		);
	}

	wp.plugins.registerPlugin( NAME, { render: Sidebar, icon: 'search' } );
} )( window.wp );
