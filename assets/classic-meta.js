/**
 * 360 Orbit SEO Toolkit: Metabox „SEO“ im klassischen Editor, SEO-Felder bei
 * Begriffen. Reines JavaScript, kein jQuery.
 *
 * - Bildauswahl aus der Mediathek ([data-wp360-st-image])
 * - Variable in das zuletzt gewaehlte Textfeld einfuegen
 * - Metabox: Reiter, Vorschau im Suchergebnis und fuer soziale Netzwerke ueber
 *   denselben REST-Endpunkt wie die Seitenleiste im Block-Editor
 */
( function () {
	'use strict';

	var config = window.wp360StClassic || {};
	var strings = config.strings || {};
	var preview = window.wp360StPreview;

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( text ).replace( /%(\d)\$d/g, function ( match, index ) {
			return String( args[ index - 1 ] );
		} );
	}

	/* Bildauswahl ------------------------------------------------- */

	document.querySelectorAll( '[data-wp360-st-image]' ).forEach( function ( box ) {
		var choose = box.querySelector( '[data-wp360-st-image-choose]' );
		var remove = box.querySelector( '[data-wp360-st-image-remove]' );
		var idField = box.querySelector( '[data-wp360-st-image-id]' );
		var output = box.querySelector( '[data-wp360-st-image-preview]' );
		var frame = null;

		if ( ! choose || ! idField ) {
			return;
		}
		// wp.media erst beim Klick pruefen: Die Mediathek von WordPress kann nach diesem Skript laden.
		choose.addEventListener( 'click', function () {
			if ( ! window.wp || ! window.wp.media ) {
				return;
			}
			if ( ! frame ) {
				frame = window.wp.media( {
					title: choose.getAttribute( 'data-title' ) || strings.chooseImage,
					button: { text: strings.useImage },
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'select', function () {
					var item = frame.state().get( 'selection' ).first().toJSON();
					var size = ( item.sizes && ( item.sizes.medium || item.sizes.full ) ) || item;
					var img = document.createElement( 'img' );
					idField.value = String( item.id );
					img.src = size.url;
					img.alt = '';
					output.textContent = '';
					output.appendChild( img );
					remove.hidden = false;
					idField.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				} );
			}
			frame.open();
		} );
		remove.addEventListener( 'click', function () {
			idField.value = '';
			output.textContent = '';
			remove.hidden = true;
			idField.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
	} );

	/* Variablen --------------------------------------------------- */

	var lastField = null;
	document.addEventListener( 'focusin', function ( event ) {
		var target = event.target;
		if ( target && target.matches && target.matches( 'input[type="text"][data-wp360-st-input], textarea[data-wp360-st-input]' ) ) {
			lastField = target;
		}
	} );
	document.querySelectorAll( '[data-wp360-st-variables]' ).forEach( function ( wrap ) {
		var select = wrap.querySelector( 'select' );
		wrap.hidden = false;
		select.addEventListener( 'change', function () {
			var variable = select.value;
			select.value = '';
			if ( ! variable ) {
				return;
			}
			var field = lastField || document.querySelector( '[data-wp360-st-input="title"]' );
			if ( ! field ) {
				return;
			}
			var value = field.value;
			var start = 'number' === typeof field.selectionStart ? field.selectionStart : value.length;
			var end = 'number' === typeof field.selectionEnd ? field.selectionEnd : value.length;
			var before = value.slice( 0, start );
			var insert = before && ! /\s$/.test( before ) ? ' ' + variable : variable;
			field.value = before + insert + value.slice( end );
			field.focus();
			field.setSelectionRange( before.length + insert.length, before.length + insert.length );
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
	} );

	/* Metabox ----------------------------------------------------- */

	var box = document.querySelector( '[data-wp360-st-classic]' );
	if ( ! box || ! config.preview || ! preview ) {
		return;
	}
	var limits = config.limits;
	var mode = 'desktop';

	// Reiter: ohne JavaScript stehen alle Bereiche untereinander.
	var tablist = box.querySelector( '[role="tablist"]' );
	var tabs = box.querySelectorAll( '[data-wp360-st-tab]' );
	var panels = box.querySelectorAll( '[data-wp360-st-panel]' );
	function showTab( name ) {
		tabs.forEach( function ( tab ) {
			var active = tab.getAttribute( 'data-wp360-st-tab' ) === name;
			tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			tab.tabIndex = active ? 0 : -1;
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-wp360-st-panel' ) !== name;
		} );
	}
	tablist.hidden = false;
	box.classList.add( 'has-tabs' );
	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function () {
			showTab( tab.getAttribute( 'data-wp360-st-tab' ) );
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowRight' !== event.key && 'ArrowLeft' !== event.key ) {
				return;
			}
			var next = tabs[ ( index + ( 'ArrowRight' === event.key ? 1 : tabs.length - 1 ) ) % tabs.length ];
			showTab( next.getAttribute( 'data-wp360-st-tab' ) );
			next.focus();
		} );
	} );
	showTab( 'general' );

	// Desktop/Mobil.
	var modes = box.querySelector( '[data-wp360-st-modes]' );
	var snippet = box.querySelector( '[data-wp360-st-snippet]' );
	modes.hidden = false;
	modes.querySelectorAll( '[data-wp360-st-mode]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			mode = button.getAttribute( 'data-wp360-st-mode' );
			modes.querySelectorAll( '[data-wp360-st-mode]' ).forEach( function ( other ) {
				other.setAttribute( 'aria-pressed', other === button ? 'true' : 'false' );
				other.classList.toggle( 'button-primary', other === button );
			} );
			snippet.classList.toggle( 'is-desktop', 'desktop' === mode );
			snippet.classList.toggle( 'is-mobile', 'mobile' === mode );
			render( lastData );
		} );
	} );
	modes.querySelector( '[data-wp360-st-mode="desktop"]' ).classList.add( 'button-primary' );

	function input( name ) {
		var field = box.querySelector( '[data-wp360-st-input="' + name + '"]' );
		return field ? field.value : '';
	}

	function bar( text, kind, max, label ) {
		var width = preview.measure( text, kind );
		var rating = preview.rate( width, max );
		var wrap = document.createElement( 'div' );
		var track = document.createElement( 'div' );
		var fill = document.createElement( 'span' );
		var note = document.createElement( 'p' );
		wrap.className = 'wp360-st-length is-' + rating.state;
		track.className = 'wp360-st-length__track';
		track.setAttribute( 'aria-hidden', 'true' );
		fill.style.width = rating.percent + '%';
		track.appendChild( fill );
		note.className = 'wp360-st-length__label';
		note.textContent = label + ': ' + format( strings.width, width, max ) + ( 'long' === rating.state ? ' – ' + strings.tooLong : '' );
		wrap.appendChild( track );
		wrap.appendChild( note );
		return wrap;
	}

	function card( variant, image, title, description ) {
		var element = box.querySelector( '[data-wp360-st-card="' + variant + '"]' );
		if ( ! element ) {
			return;
		}
		var current = element.querySelector( '[data-wp360-st-card-image]' );
		var next;
		if ( image && image.url ) {
			next = document.createElement( 'img' );
			next.src = image.url;
			next.alt = '';
			next.className = 'wp360-st-card__image';
		} else {
			next = document.createElement( 'div' );
			next.className = 'wp360-st-card__image is-empty';
			next.textContent = strings.noImage;
		}
		next.setAttribute( 'data-wp360-st-card-image', '' );
		current.replaceWith( next );
		element.querySelector( '[data-wp360-st-card-title]' ).textContent = title || '';
		element.querySelector( '[data-wp360-st-card-desc]' ).textContent = description || '';
	}

	var lastData = null;
	function render( data ) {
		var title = data ? data.title : box.querySelector( '[data-wp360-st-out="title"]' ).textContent;
		var description = data ? data.description : '';
		var descMax = 'mobile' === mode ? limits.descriptionMobile : limits.description;
		var titleOut = box.querySelector( '[data-wp360-st-out="title"]' );
		var descOut = box.querySelector( '[data-wp360-st-out="description"]' );
		var bars = box.querySelector( '[data-wp360-st-bars]' );

		if ( data ) {
			titleOut.textContent = preview.truncate( title, 'title', limits.title );
			titleOut.classList.toggle( 'is-template', ! input( 'title' ).trim() );
			descOut.textContent = description ? preview.truncate( description, 'description', descMax ) : strings.noDescription;
			descOut.classList.toggle( 'is-template', !! description && ! input( 'description' ).trim() );
			descOut.classList.toggle( 'is-empty', ! description );
			box.querySelectorAll( '[data-wp360-st-placeholder]' ).forEach( function ( field ) {
				var key = field.getAttribute( 'data-wp360-st-placeholder' );
				if ( 'string' === typeof data[ key ] ) {
					field.placeholder = data[ key ];
				}
			} );
			card( 'facebook', data.image, data.og_title, data.og_description );
			card( 'x', data.x_image && data.x_image.url ? data.x_image : data.image, data.x_title, data.x_description );
		} else {
			description = descOut.classList.contains( 'is-empty' ) ? '' : descOut.textContent;
		}
		bars.textContent = '';
		bars.appendChild( bar( title, 'title', limits.title, strings.seoTitle ) );
		bars.appendChild( bar( description, 'description', descMax, strings.description ) );
	}

	function editorContent() {
		if ( window.tinymce && window.tinymce.get( 'content' ) && ! window.tinymce.get( 'content' ).isHidden() ) {
			return window.tinymce.get( 'content' ).getContent();
		}
		var area = document.getElementById( 'content' );
		return area ? area.value : '';
	}

	function value( id ) {
		var element = document.getElementById( id );
		return element ? element.value : '';
	}

	var timer = null;
	var sequence = 0;
	function refresh() {
		clearTimeout( timer );
		timer = setTimeout( function () {
			var current = ++sequence;
			var fields = {};
			[ 'title', 'description', 'og_title', 'og_description', 'og_image', 'x_title', 'x_description', 'x_image' ].forEach( function ( name ) {
				fields[ name ] = input( name );
			} );
			var thumbnail = parseInt( value( '_thumbnail_id' ), 10 );
			snippet.setAttribute( 'aria-busy', 'true' );
			window.fetch( config.restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
				body: JSON.stringify( {
					post: parseInt( box.getAttribute( 'data-post' ), 10 ),
					title: value( 'title' ),
					excerpt: value( 'excerpt' ),
					content: editorContent(),
					image: thumbnail > 0 ? thumbnail : 0,
					fields: fields,
				} ),
			} )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( String( response.status ) );
					}
					return response.json();
				} )
				.then( function ( data ) {
					if ( current === sequence ) {
						lastData = data;
						render( data );
						// Fuer die Analyse: aufgeloester SEO-Titel und Beschreibung.
						document.dispatchEvent( new window.CustomEvent( 'wp360st:classic-preview', { detail: data } ) );
					}
				} )
				.catch( function () {
					var bars = box.querySelector( '[data-wp360-st-bars]' );
					var note = document.createElement( 'p' );
					note.className = 'wp360-st-length__label is-error';
					note.textContent = strings.previewFailed;
					bars.appendChild( note );
				} )
				.then( function () {
					snippet.setAttribute( 'aria-busy', 'false' );
				} );
		}, 600 );
	}

	// Eingaben in eigenen Bereichen anderer Module (z. B. Keywords der Analyse) aendern die Vorschau nicht.
	function own( event ) {
		if ( ! event.target.closest || ! event.target.closest( '[data-wp360-st-own-panel]' ) ) {
			refresh();
		}
	}
	box.addEventListener( 'input', own );
	box.addEventListener( 'change', own );
	[ 'title', 'excerpt', 'content' ].forEach( function ( id ) {
		var element = document.getElementById( id );
		if ( element ) {
			element.addEventListener( 'input', refresh );
		}
	} );
	// TinyMCE startet erst nach diesem Skript.
	window.addEventListener( 'load', function () {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		if ( editor ) {
			editor.on( 'input change keyup', refresh );
		}
	} );
	render( null );
} )();
