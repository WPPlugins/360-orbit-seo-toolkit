/**
 * 360 Orbit SEO Toolkit: Reiter „Analyse“ in der Metabox „SEO“ des klassischen
 * Editors (T28a). Ohne Build-Schritt, ohne jQuery.
 *
 * - Analyse ueber denselben REST-Endpunkt wie der Block-Editor, nach 1,5 s
 *   Schreibpause; spaete Antworten aelterer Anfragen werden verworfen.
 * - SEO-Titel und Beschreibung kommen aufgeloest aus der Vorschau der Metabox
 *   (Ereignis `wp360st:classic-preview`); bis dahin rechnet der Server mit den
 *   gespeicherten Feldern.
 * - Keywords stehen als Formularfelder in der Metabox und werden mit dem
 *   Beitrag gespeichert.
 */
( function () {
	'use strict';

	var config = window.wp360StClassicAnalysis;
	var panel = document.querySelector( '[data-wp360-st-analysis]' );
	if ( ! config || ! panel || ! window.fetch ) {
		return;
	}
	var s = config.strings;
	var box = document.querySelector( '[data-wp360-st-classic]' );
	var list = panel.querySelector( '[data-wp360-st-keywords]' );
	var template = panel.querySelector( '[data-wp360-st-keyword-template]' );
	var addButton = panel.querySelector( '[data-wp360-st-keyword-add]' );
	var output = panel.querySelector( '[data-wp360-st-analysis-result]' );
	var ORDER = { problem: 0, improve: 1, good: 2, info: 3 };
	var preview = null;
	var counter = list.querySelectorAll( '[data-wp360-st-keyword]' ).length;

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var index = 0;
		return String( text ).replace( /%(\d\$)?[sd]/g, function ( match, position ) {
			return String( position ? args[ parseInt( position, 10 ) - 1 ] : args[ index++ ] );
		} );
	}

	function node( tag, className, text ) {
		var element = document.createElement( tag );
		if ( className ) {
			element.className = className;
		}
		if ( undefined !== text && null !== text ) {
			element.textContent = text;
		}
		return element;
	}

	/* Keywords --------------------------------------------------- */

	function rows() {
		return Array.prototype.slice.call( list.querySelectorAll( '[data-wp360-st-keyword]' ) );
	}

	function relabel() {
		var all = rows();
		all.forEach( function ( row, index ) {
			row.querySelector( '[data-wp360-st-keyword-label]' ).textContent = 0 === index ? s.mainKeyword : format( s.keywordN, index + 1 );
			row.querySelector( '[data-wp360-st-keyword-remove]' ).hidden = all.length < 2;
		} );
	}

	function keywords() {
		return rows().map( function ( row ) {
			return {
				keyword: row.querySelector( '[data-wp360-st-keyword-field="keyword"]' ).value,
				synonyms: row.querySelector( '[data-wp360-st-keyword-field="synonyms"]' ).value
			};
		} ).filter( function ( item ) {
			return '' !== item.keyword.trim();
		} );
	}

	addButton.hidden = false;
	addButton.addEventListener( 'click', function () {
		var holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.replace( /__i__/g, String( counter++ ) );
		var row = holder.firstElementChild;
		row.querySelectorAll( '.description' ).forEach( function ( help ) {
			help.remove();
		} );
		list.appendChild( row );
		relabel();
		row.querySelector( 'input' ).focus();
	} );
	list.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-wp360-st-keyword-remove]' );
		if ( button ) {
			button.closest( '[data-wp360-st-keyword]' ).remove();
			relabel();
			schedule( 300 );
		}
	} );
	relabel();

	/* Anzeige ---------------------------------------------------- */

	function light( label, value, score ) {
		var name = value || 'none';
		var wrap = node( 'div', 'wp360-st-analysis-light wp360-st-analysis-light--' + name );
		var dot = node( 'span', 'wp360-st-analysis-light__dot' );
		var text = node( 'span', 'wp360-st-analysis-light__text' );
		dot.setAttribute( 'aria-hidden', 'true' );
		text.appendChild( node( 'strong', null, label ) );
		text.appendChild( document.createTextNode( { green: s.good, yellow: s.improve, red: s.action }[ name ] || s.notAvailable ) );
		wrap.appendChild( dot );
		wrap.appendChild( text );
		if ( value ) {
			wrap.appendChild( node( 'span', 'wp360-st-analysis-light__score', format( s.score, score ) ) );
		}
		return wrap;
	}

	function spotButton( spots ) {
		var wrap = node( 'span', 'wp360-st-analysis-spot' );
		var button = node( 'button', 'button-link' );
		var note = node( 'span', 'wp360-st-analysis-spot__missing' );
		var next = 0;
		var label = function () {
			button.textContent = spots.length > 1 ? format( s.showNext, next + 1, spots.length ) : s.showInText;
		};
		button.type = 'button';
		note.setAttribute( 'role', 'status' );
		note.hidden = true;
		label();
		button.addEventListener( 'click', function () {
			var found = window.wp360StLocate && window.wp360StLocate.classic( spots[ next ] );
			note.textContent = found ? '' : s.notFound;
			note.hidden = !! found;
			next = ( next + 1 ) % spots.length;
			label();
		} );
		wrap.appendChild( button );
		wrap.appendChild( note );
		return wrap;
	}

	function checkList( checks ) {
		var ul = node( 'ul', 'wp360-st-analysis-checks' );
		checks.slice().sort( function ( a, b ) {
			return ( ORDER[ a.status ] || 0 ) - ( ORDER[ b.status ] || 0 );
		} ).forEach( function ( check ) {
			var li = node( 'li', 'wp360-st-analysis-check wp360-st-analysis-check--' + check.status );
			var dot = node( 'span', 'wp360-st-analysis-check__dot' );
			var text = node( 'span', null, check.text );
			dot.setAttribute( 'aria-hidden', 'true' );
			li.appendChild( dot );
			li.appendChild( node( 'span', 'screen-reader-text', s[ 'status_' + check.status ] + ': ' ) );
			if ( check.spots && check.spots.length ) {
				text.appendChild( spotButton( check.spots ) );
			}
			li.appendChild( text );
			ul.appendChild( li );
		} );
		return ul;
	}

	function section( title, content, open ) {
		var details = node( 'details' );
		details.open = !! open;
		details.appendChild( node( 'summary', null, title ) );
		details.appendChild( content );
		return details;
	}

	function render( data ) {
		var readability = data.readability;
		output.textContent = '';
		var lights = node( 'div', 'wp360-st-analysis-lights' );
		lights.appendChild( light( s.seo, data.seo.light, data.seo.score ) );
		lights.appendChild( light( s.readability, readability.available ? readability.light : '', readability.score ) );
		output.appendChild( lights );
		if ( data.truncated ) {
			output.appendChild( node( 'div', 'notice notice-info inline' ) ).appendChild( node( 'p', null, s.truncated ) );
		}
		var seo = document.createDocumentFragment();
		if ( data.duplicate && data.duplicate.length ) {
			var notice = node( 'div', 'notice notice-warning inline' );
			var p = node( 'p', null, s.duplicate + ' ' );
			data.duplicate.forEach( function ( post, index ) {
				if ( index ) {
					p.appendChild( document.createTextNode( ', ' ) );
				}
				var label = post.title || '#' + post.id;
				if ( post.url ) {
					var a = node( 'a', null, label );
					a.href = post.url;
					p.appendChild( a );
				} else {
					p.appendChild( document.createTextNode( label ) );
				}
			} );
			notice.appendChild( p );
			seo.appendChild( notice );
		}
		seo.appendChild( checkList( data.seo.checks ) );
		output.appendChild( section( s.seo, seo, true ) );
		data.keywords.forEach( function ( keyword ) {
			output.appendChild( section( format( s.forKeyword, keyword.keyword ), checkList( keyword.checks ), false ) );
		} );
		var read = readability.available ? ( readability.checks.length ? checkList( readability.checks ) : node( 'p', null, s.noText ) ) : node( 'p', null, s.languageMissing );
		output.appendChild( section( s.readability, read, true ) );
		output.appendChild( node( 'p', 'description wp360-st-analysis-note', s.guideNote ) );
	}

	/* Anfrage ---------------------------------------------------- */

	function editorContent() {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		if ( editor && ! editor.isHidden() ) {
			return editor.getContent();
		}
		var area = document.getElementById( 'content' );
		return area ? area.value : '';
	}

	function slug() {
		var field = document.getElementById( 'post_name' );
		if ( field && field.value ) {
			return field.value;
		}
		var shown = document.getElementById( 'editable-post-name-full' );
		return shown ? shown.textContent : '';
	}

	var timer = null;
	var sequence = 0;
	var loaded = false;
	function schedule( delay ) {
		clearTimeout( timer );
		timer = setTimeout( run, undefined === delay ? 1500 : delay );
	}

	function run() {
		var current = ++sequence;
		var title = document.getElementById( 'title' );
		var body = {
			post: parseInt( box ? box.getAttribute( 'data-post' ) : '0', 10 ),
			title: title ? title.value : '',
			slug: slug(),
			content: editorContent(),
			keywords: keywords()
		};
		if ( preview && 'string' === typeof preview.title && 'string' === typeof preview.description ) {
			body.seo_title = preview.title;
			body.seo_description = preview.description;
		}
		if ( ! loaded ) {
			output.textContent = '';
			output.appendChild( node( 'p', 'wp360-st-analysis-loading', s.loading ) );
		}
		output.setAttribute( 'aria-busy', 'true' );
		window.fetch( config.restUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
			body: JSON.stringify( body )
		} ).then( function ( response ) {
			if ( ! response.ok ) {
				throw new Error( String( response.status ) );
			}
			return response.json();
		} ).then( function ( data ) {
			if ( current === sequence ) {
				loaded = true;
				render( data );
			}
		} ).catch( function () {
			if ( current === sequence ) {
				var error = node( 'div', 'notice notice-error inline' );
				error.appendChild( node( 'p', null, s.failed ) );
				output.insertBefore( error, output.firstChild );
			}
		} ).then( function () {
			output.setAttribute( 'aria-busy', 'false' );
		} );
	}

	panel.addEventListener( 'input', function () {
		schedule();
	} );
	document.addEventListener( 'wp360st:classic-preview', function ( event ) {
		preview = event.detail || null;
		schedule();
	} );
	[ 'title', 'content', 'post_name' ].forEach( function ( id ) {
		var element = document.getElementById( id );
		if ( element ) {
			element.addEventListener( 'input', function () {
				schedule();
			} );
		}
	} );
	// TinyMCE startet erst nach diesem Skript.
	window.addEventListener( 'load', function () {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		if ( editor ) {
			editor.on( 'input change keyup SetContent', function () {
				schedule();
			} );
		}
	} );
	schedule( 300 );
}() );
