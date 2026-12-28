/**
 * 360 Orbit SEO Toolkit: Speichern der Reiter per fetch, Logo-Auswahl,
 * Felder je Website-Art. Reines JavaScript, kein jQuery.
 */
( function () {
	'use strict';

	var config = window.wp360StAdmin;
	if ( ! config ) {
		return;
	}
	var strings = config.strings || {};

	function setStatus( form, text, isError ) {
		var status = form.querySelector( '[data-wp360-st-status]' );
		if ( ! status ) {
			return;
		}
		status.textContent = text || '';
		status.classList.toggle( 'is-error', !! isError );
	}

	function save( form, submitter ) {
		var body = new URLSearchParams();
		body.append( 'action', form.getAttribute( 'data-action' ) || 'wp360_st_save' );
		body.append( 'nonce', config.nonce );
		body.append( 'section', form.getAttribute( 'data-section' ) || '' );
		new FormData( form ).forEach( function ( value, key ) {
			if ( 0 === key.indexOf( 'values[' ) ) {
				body.append( key, value );
			}
		} );
		if ( submitter && submitter.name && 0 === submitter.name.indexOf( 'values[' ) ) {
			body.append( submitter.name, submitter.value );
		}

		var button = form.querySelector( '[type="submit"]' );
		if ( button ) {
			button.disabled = true;
		}
		setStatus( form, strings.saving, false );

		fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok || ! payload || ! payload.success ) {
					throw new Error( ( payload && payload.data && payload.data.message ) || strings.failed );
				}
				return payload.data;
			} );
		} ).then( function ( data ) {
			if ( data && data.redirect ) {
				window.location.href = data.redirect;
				return;
			}
			if ( form.hasAttribute( 'data-reload' ) ) {
				// Module ein/aus aendern die Reiter: Seite neu laden.
				window.location.reload();
				return;
			}
			if ( data && data.replace ) {
				// Pruefung und Vorschauen kommen fertig escaped vom Server.
				Object.keys( data.replace ).forEach( function ( key ) {
					form.querySelectorAll( '[data-wp360-st-replace="' + key + '"]' ).forEach( function ( area ) {
						area.innerHTML = data.replace[ key ];
					} );
				} );
			}
			setStatus( form, ( data && data.message ) || strings.saved, false );
		} ).catch( function ( error ) {
			setStatus( form, ( error && error.message ) || strings.failed, true );
		} ).then( function () {
			if ( button ) {
				button.disabled = false;
			}
		} );
	}

	// Selbsttest „doppelte Ausgabe“: ausfuehren, dann die Uebersicht neu laden.
	var selfTest = document.querySelector( '[data-wp360-st-self-test]' );
	if ( selfTest ) {
		selfTest.addEventListener( 'click', function () {
			var box = selfTest.closest( '.wp360-st-box' );
			var body = new URLSearchParams();
			body.append( 'action', 'wp360_st_self_test' );
			body.append( 'nonce', config.nonce );
			selfTest.disabled = true;
			setStatus( box, strings.checking, false );
			fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			} ).then( function ( response ) {
				return response.json().then( function ( payload ) {
					if ( ! response.ok || ! payload || ! payload.success ) {
						throw new Error( ( payload && payload.data && payload.data.message ) || strings.failed );
					}
					window.location.reload();
				} );
			} ).catch( function ( error ) {
				setStatus( box, ( error && error.message ) || strings.failed, true );
				selfTest.disabled = false;
			} );
		} );
	}

	document.querySelectorAll( 'form[data-wp360-st-form]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			save( form, event.submitter );
		} );
	} );

	// Assistent: Schritt fuer Schritt, gespeichert wird erst mit „Fertig“.
	var wizard = document.querySelector( '[data-wp360-st-wizard]' );
	if ( wizard ) {
		var steps = Array.prototype.slice.call( wizard.querySelectorAll( '[data-wp360-st-step]' ) );
		var labels = wizard.querySelectorAll( '[data-wp360-st-step-label]' );
		var back = wizard.querySelector( '[data-wp360-st-back]' );
		var next = wizard.querySelector( '[data-wp360-st-next]' );
		var finish = wizard.querySelector( '[data-wp360-st-finish]' );
		var current = 0;

		var show = function ( index, focus ) {
			current = index;
			steps.forEach( function ( step, i ) {
				step.hidden = i !== index;
			} );
			labels.forEach( function ( label, i ) {
				label.classList.toggle( 'is-current', i === index );
				label.classList.toggle( 'is-done', i < index );
				if ( i === index ) {
					label.setAttribute( 'aria-current', 'step' );
				} else {
					label.removeAttribute( 'aria-current' );
				}
			} );
			back.hidden = 0 === index;
			next.hidden = index === steps.length - 1;
			finish.hidden = index !== steps.length - 1;
			if ( focus ) {
				var heading = steps[ index ].querySelector( 'h2' );
				if ( heading ) {
					heading.focus();
				}
			}
		};
		next.addEventListener( 'click', function () {
			show( Math.min( current + 1, steps.length - 1 ), true );
		} );
		back.addEventListener( 'click', function () {
			show( Math.max( current - 1, 0 ), true );
		} );
		show( 0, false );

		// Felder je Art der Website.
		var kinds = wizard.querySelectorAll( '[data-wp360-st-kind]' );
		var toggleKind = function () {
			var checked = wizard.querySelector( '[data-wp360-st-kind]:checked' );
			var kind = checked ? checked.value : 'organization';
			wizard.querySelectorAll( '[data-wp360-st-for-kind]' ).forEach( function ( row ) {
				var forKind = row.getAttribute( 'data-wp360-st-for-kind' );
				row.hidden = 'person' === forKind ? 'person' !== kind : 'person' === kind;
			} );
			wizard.querySelectorAll( '[data-wp360-st-kind-hint]' ).forEach( function ( hint ) {
				hint.hidden = hint.getAttribute( 'data-wp360-st-kind-hint' ) !== kind;
			} );
		};
		kinds.forEach( function ( radio ) {
			radio.addEventListener( 'change', toggleKind );
		} );
		toggleKind();
	}

	// Felder je Website-Art (Organisation oder Person).
	var type = document.querySelector( '[data-wp360-st-site-type]' );
	function toggleType() {
		document.querySelectorAll( '[data-wp360-st-for]' ).forEach( function ( row ) {
			row.hidden = row.getAttribute( 'data-wp360-st-for' ) !== type.value;
		} );
	}
	if ( type ) {
		type.addEventListener( 'change', toggleType );
		toggleType();
	}

	// Bilder aus der Mediathek (Logo, Social-Bilder): wp.media ueber seine API, ohne jQuery.
	document.querySelectorAll( '[data-wp360-st-media]' ).forEach( function ( box ) {
		var choose = box.querySelector( '[data-wp360-st-logo-choose]' );
		var remove = box.querySelector( '[data-wp360-st-logo-remove]' );
		var idField = box.querySelector( '[data-wp360-st-logo-id]' );
		var preview = box.querySelector( '[data-wp360-st-logo-preview]' );
		var frame = null;

		// wp.media erst beim Klick pruefen: Die Mediathek von WordPress laedt nach diesem Skript.
		if ( choose && idField ) {
			choose.addEventListener( 'click', function () {
				if ( ! window.wp || ! window.wp.media ) {
					return;
				}
				if ( ! frame ) {
					frame = window.wp.media( {
						title: choose.getAttribute( 'data-title' ) || strings.chooseLogo,
						button: { text: choose.getAttribute( 'data-button' ) || strings.useLogo },
						library: { type: 'image' },
						multiple: false
					} );
					frame.on( 'select', function () {
						var item = frame.state().get( 'selection' ).first().toJSON();
						var size = ( item.sizes && ( item.sizes.medium || item.sizes.full ) ) || item;
						idField.value = String( item.id );
						preview.textContent = '';
						var img = document.createElement( 'img' );
						img.src = size.url;
						img.alt = '';
						preview.appendChild( img );
						if ( remove ) {
							remove.hidden = false;
						}
					} );
				}
				frame.open();
			} );
		}

		if ( remove && idField ) {
			remove.addEventListener( 'click', function () {
				idField.value = '0';
				if ( preview ) {
					preview.textContent = '';
				}
				remove.hidden = true;
			} );
		}
	} );

	// Variablen-Auswahl: fuegt %variable% in das zuletzt gewaehlte Vorlagenfeld ein.
	var lastTemplate = null;
	document.querySelectorAll( '[data-wp360-st-template]' ).forEach( function ( field ) {
		field.addEventListener( 'focus', function () {
			lastTemplate = field;
		} );
	} );
	document.querySelectorAll( '[data-wp360-st-variable]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var field = lastTemplate || document.querySelector( '[data-wp360-st-template]' );
			if ( ! field ) {
				return;
			}
			var token = button.getAttribute( 'data-wp360-st-variable' );
			var start = typeof field.selectionStart === 'number' ? field.selectionStart : field.value.length;
			var end = typeof field.selectionEnd === 'number' ? field.selectionEnd : start;
			var before = field.value.slice( 0, start );
			var spaceBefore = before && ! /\s$/.test( before ) ? ' ' : '';
			var insert = spaceBefore + token;
			field.value = before + insert + field.value.slice( end );
			field.focus();
			field.selectionStart = field.selectionEnd = start + insert.length;
		} );
	} );
}() );
