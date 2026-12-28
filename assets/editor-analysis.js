/**
 * 360 Orbit SEO Toolkit: Reiter „Analyse“ in der Seitenleiste „SEO“ (ueber den
 * Filter wp360St.editorPanels) und ein unsichtbarer Beobachter, der nach dem
 * Speichern die Ergebnisse mit den Pixel-Laengen speichert. Ohne Build-Schritt.
 *
 * - Analyse nach 1,5 s Schreibpause; spaete Antworten aelterer Anfragen werden verworfen.
 * - Keywords nur ueber meta.set() (ganzes Meta-Objekt, siehe editor-sidebar.js).
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StAnalysis;
	if ( ! config || ! wp || ! wp.element || ! wp.data || ! wp.apiFetch ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var useSelect = wp.data.useSelect;
	var c = wp.components;
	var s = config.strings;
	var measure = window.wp360StPreview;
	var editorConfig = window.wp360StEditor || {};
	var limits = editorConfig.limits || { title: 580, description: 920 };
	var ORDER = { problem: 0, improve: 1, good: 2, info: 3 };

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var index = 0;
		return String( text ).replace( /%(\d\$)?[sd]/g, function ( match, position ) {
			var value = position ? args[ parseInt( position, 10 ) - 1 ] : args[ index++ ];
			return String( value );
		} );
	}

	/**
	 * Pixel-Ergebnis wie in der Snippet-Vorschau.
	 *
	 * @param {string} text Text.
	 * @param {string} kind title oder description.
	 * @return {string} good, improve, problem oder leer.
	 */
	function pxState( text, kind ) {
		if ( ! measure ) {
			return '';
		}
		var state = measure.rate( measure.measure( String( text || '' ), kind ), limits[ kind ] ).state;
		return { good: 'good', short: 'improve', long: 'improve', empty: 'problem' }[ state ] || '';
	}

	function useEditedPost() {
		return useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				title: editor.getEditedPostAttribute( 'title' ) || '',
				slug: editor.getEditedPostAttribute( 'slug' ) || '',
				content: editor.getEditedPostContent ? editor.getEditedPostContent() : editor.getEditedPostAttribute( 'content' ) || '',
			};
		}, [] );
	}

	/* ------------------------------------------------------------ */
	/* Anzeige                                                      */
	/* ------------------------------------------------------------ */

	function Light( props ) {
		var light = props.light || 'none';
		var text = { green: s.good, yellow: s.improve, red: s.action }[ light ] || s.notAvailable;
		return el(
			'div',
			{ className: 'wp360-st-analysis-light wp360-st-analysis-light--' + light },
			el( 'span', { className: 'wp360-st-analysis-light__dot', 'aria-hidden': 'true' } ),
			el( 'span', { className: 'wp360-st-analysis-light__text' }, el( 'strong', null, props.label ), text ),
			props.score !== undefined && props.light ? el( 'span', { className: 'wp360-st-analysis-light__score' }, format( s.score, props.score ) ) : null
		);
	}

	/**
	 * „Im Text zeigen“: jeder Klick markiert die naechste Fundstelle.
	 */
	function SpotButton( props ) {
		var spots = props.spots;
		var state = useState( { next: 0, missing: false } );
		var current = state[ 0 ];
		var setState = state[ 1 ];
		var locate = window.wp360StLocate;
		if ( ! locate || ! spots.length ) {
			return null;
		}
		var label = spots.length > 1 ? format( s.showNext, current.next + 1, spots.length ) : s.showInText;
		return el(
			'span',
			{ className: 'wp360-st-analysis-spot' },
			el( c.Button, {
				variant: 'link',
				onClick: function () {
					var found = locate.blockEditor( spots[ current.next ] );
					setState( { next: ( current.next + 1 ) % spots.length, missing: ! found } );
				}
			}, label ),
			current.missing ? el( 'span', { className: 'wp360-st-analysis-spot__missing', role: 'status' }, s.notFound ) : null
		);
	}

	function CheckList( props ) {
		var checks = props.checks.slice().sort( function ( a, b ) {
			return ( ORDER[ a.status ] || 0 ) - ( ORDER[ b.status ] || 0 );
		} );
		return el(
			'ul',
			{ className: 'wp360-st-analysis-checks' },
			checks.map( function ( check, index ) {
				return el(
					'li',
					{ key: check.id + index, className: 'wp360-st-analysis-check wp360-st-analysis-check--' + check.status },
					el( 'span', { className: 'wp360-st-analysis-check__dot', 'aria-hidden': 'true' } ),
					el( 'span', { className: 'screen-reader-text' }, s[ 'status_' + check.status ] + ': ' ),
					el( 'span', null, check.text, check.spots && check.spots.length ? el( SpotButton, { key: check.spots.join( '|' ), spots: check.spots } ) : null )
				);
			} )
		);
	}

	function KeywordEditor( props ) {
		var list = Array.isArray( props.keywords ) ? props.keywords : [];
		var rows = list.length ? list : [ { keyword: '', synonyms: '' } ];
		var update = function ( index, key, value ) {
			var next = rows.map( function ( item ) {
				return { keyword: item.keyword || '', synonyms: item.synonyms || '' };
			} );
			next[ index ][ key ] = value;
			props.onChange( next );
		};
		var remove = function ( index ) {
			props.onChange( rows.filter( function ( item, position ) {
				return position !== index;
			} ) );
		};

		return el(
			'div',
			{ className: 'wp360-st-analysis-keywords' },
			rows.map( function ( item, index ) {
				return el(
					'div',
					{ key: index, className: 'wp360-st-analysis-keyword' },
					el( c.TextControl, {
						label: 0 === index ? s.mainKeyword : format( s.keywordN, index + 1 ),
						value: item.keyword || '',
						help: 0 === index ? s.mainKeywordHelp : undefined,
						onChange: function ( value ) {
							update( index, 'keyword', value );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true
					} ),
					el( c.TextControl, {
						label: s.synonyms,
						value: item.synonyms || '',
						help: 0 === index ? s.synonymsHelp : undefined,
						onChange: function ( value ) {
							update( index, 'synonyms', value );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true
					} ),
					rows.length > 1 ? el( c.Button, { variant: 'link', isDestructive: true, onClick: function () {
						remove( index );
					} }, s.remove ) : null
				);
			} ),
			el( c.Button, { variant: 'secondary', onClick: function () {
				props.onChange( rows.concat( [ { keyword: '', synonyms: '' } ] ) );
			} }, s.addKeyword )
		);
	}

	function Result( props ) {
		var data = props.data;
		var readability = data.readability;
		var areas = [
			el( c.PanelBody, { key: 'seo', title: s.seo, initialOpen: true },
				data.duplicate && data.duplicate.length ? el(
					c.Notice,
					{ status: 'warning', isDismissible: false },
					s.duplicate + ' ',
					data.duplicate.map( function ( post, index ) {
						var label = post.title || '#' + post.id;
						return el( 'span', { key: post.id }, index ? ', ' : '', post.url ? el( 'a', { href: post.url }, label ) : label );
					} )
				) : null,
				el( CheckList, { checks: data.seo.checks } )
			),
		];
		data.keywords.forEach( function ( keyword, index ) {
			areas.push( el( c.PanelBody, { key: 'kw' + index, title: format( s.forKeyword, keyword.keyword ), initialOpen: false },
				el( CheckList, { checks: keyword.checks } )
			) );
		} );
		areas.push( el( c.PanelBody, { key: 'readability', title: s.readability, initialOpen: true },
			readability.available ? ( readability.checks.length ? el( CheckList, { checks: readability.checks } ) : el( 'p', null, s.noText ) ) : el( 'p', null, s.languageMissing )
		) );

		return el(
			'div',
			null,
			el( 'div', { className: 'wp360-st-analysis-lights' },
				el( Light, { label: s.seo, light: data.seo.light, score: data.seo.score } ),
				el( Light, { label: s.readability, light: readability.available ? readability.light : '', score: readability.score } )
			),
			data.truncated ? el( c.Notice, { status: 'info', isDismissible: false }, s.truncated ) : null,
			areas,
			el( 'p', { className: 'description wp360-st-analysis-note' }, s.guideNote )
		);
	}

	/* ------------------------------------------------------------ */
	/* Reiter „Analyse“                                              */
	/* ------------------------------------------------------------ */

	function AnalysisPanel( props ) {
		var meta = props.meta;
		var post = useEditedPost();
		var keywords = meta.get( config.keywordsField ) || [];
		var preview = props.preview && props.preview.data ? props.preview.data : null;
		var state = useState( { data: null, loading: true, failed: false } );
		var result = state[ 0 ];
		var setResult = state[ 1 ];
		var counter = useRef( 0 );
		var request = JSON.stringify( {
			post: post.id,
			title: post.title,
			slug: post.slug,
			content: post.content,
			keywords: keywords,
			seo_title: preview ? preview.title : undefined,
			seo_description: preview ? preview.description : undefined,
			title_px: preview ? pxState( preview.title, 'title' ) : '',
			desc_px: preview ? pxState( preview.description, 'description' ) : ''
		} );

		useEffect( function () {
			var number = ++counter.current;
			var timer = setTimeout( function () {
				setResult( function ( previous ) {
					return { data: previous.data, loading: true, failed: false };
				} );
				wp.apiFetch( { path: config.path, method: 'POST', data: JSON.parse( request ) } ).then( function ( data ) {
					if ( number === counter.current ) {
						setResult( { data: data, loading: false, failed: false } );
					}
				} ).catch( function () {
					if ( number === counter.current ) {
						setResult( function ( previous ) {
							return { data: previous.data, loading: false, failed: true };
						} );
					}
				} );
			}, result.data ? 1500 : 300 );
			return function () {
				clearTimeout( timer );
			};
		}, [ request ] );

		// Nach dem Speichern liefert der Beobachter das gespeicherte Ergebnis.
		useEffect( function () {
			if ( ! wp.hooks ) {
				return undefined;
			}
			wp.hooks.addAction( 'wp360St.analysisStored', 'wp360-seo-toolkit/analysis-panel', function ( data ) {
				++counter.current;
				setResult( { data: data, loading: false, failed: false } );
			} );
			return function () {
				wp.hooks.removeAction( 'wp360St.analysisStored', 'wp360-seo-toolkit/analysis-panel' );
			};
		}, [] );

		return el(
			'div',
			{ className: 'wp360-st-analysis' },
			el( KeywordEditor, {
				keywords: keywords,
				onChange: function ( next ) {
					meta.set( config.keywordsField, next );
				}
			} ),
			result.failed ? el( c.Notice, { status: 'error', isDismissible: false }, s.failed ) : null,
			result.data ? el( Result, { data: result.data } ) : el( 'p', { className: 'wp360-st-analysis-loading' }, el( c.Spinner ), s.loading ),
			result.loading && result.data ? el( 'p', { className: 'wp360-st-analysis-busy', 'aria-live': 'polite' }, s.updating ) : null
		);
	}

	if ( wp.hooks ) {
		wp.hooks.addFilter( 'wp360St.editorPanels', 'wp360-seo-toolkit/analysis', function ( panels ) {
			return panels.concat( [ {
				name: 'wp360-st-analysis',
				title: s.analysis,
				order: 5,
				render: function ( args ) {
					return el( AnalysisPanel, { meta: args.meta, preview: args.preview, postId: args.postId } );
				}
			} ] );
		} );
	}

	/* ------------------------------------------------------------ */
	/* Beobachter: nach dem Speichern mit Pixel-Laengen speichern     */
	/* ------------------------------------------------------------ */

	function store( postId ) {
		var select = wp.data.select( 'core/editor' );
		var meta = select.getEditedPostAttribute( 'meta' ) || {};
		var fields = {};
		[ 'title', 'description', 'og_title', 'og_description', 'og_image', 'x_title', 'x_description', 'x_image' ].forEach( function ( name ) {
			var value = meta[ editorConfig.prefix + name ];
			fields[ name ] = undefined === value || null === value ? '' : value;
		} );
		var previewRequest = editorConfig.previewPath ? wp.apiFetch( {
			path: editorConfig.previewPath,
			method: 'POST',
			data: {
				post: postId,
				title: select.getEditedPostAttribute( 'title' ) || '',
				excerpt: select.getEditedPostAttribute( 'excerpt' ) || '',
				content: select.getEditedPostContent ? select.getEditedPostContent() : '',
				image: select.getEditedPostAttribute( 'featured_media' ) || 0,
				fields: fields
			}
		} ) : Promise.resolve( null );

		previewRequest.catch( function () {
			return null;
		} ).then( function ( resolved ) {
			return wp.apiFetch( {
				path: config.path,
				method: 'POST',
				data: {
					post: postId,
					store: true,
					title_px: resolved ? pxState( resolved.title, 'title' ) : '',
					desc_px: resolved ? pxState( resolved.description, 'description' ) : ''
				}
			} );
		} ).then( function ( data ) {
			if ( wp.hooks ) {
				wp.hooks.doAction( 'wp360St.analysisStored', data );
			}
		} ).catch( function () {} );
	}

	function SaveWatcher() {
		var status = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				saving: editor.isSavingPost() && ! editor.isAutosavingPost(),
				succeeded: editor.didPostSaveRequestSucceed()
			};
		}, [] );
		var was = useRef( false );

		useEffect( function () {
			if ( was.current && ! status.saving && status.succeeded ) {
				store( status.id );
			}
			was.current = status.saving;
		}, [ status.saving ] );

		return null;
	}

	if ( wp.plugins ) {
		wp.plugins.registerPlugin( 'wp360-st-analysis-store', { render: SaveWatcher } );
	}
}( window.wp ) );
