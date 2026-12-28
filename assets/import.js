/**
 * 360 Orbit SEO Toolkit: Reiter „Import“. Probelauf, Import und Rueckgaengig
 * in Paketen per fetch; „Jetzt importieren“ erst nach einem Probelauf mit
 * denselben Angaben. Reines JavaScript, kein jQuery.
 */
( function () {
	'use strict';

	var config = window.wp360StImport;
	var root = document.querySelector( '[data-wp360-st-import]' );
	if ( ! config || ! root ) {
		return;
	}
	var strings = config.strings || {};
	var form = root.querySelector( '[data-wp360-st-import-form]' );
	var runButton = root.querySelector( '[data-wp360-st-import-run]' );
	var progressBox = root.querySelector( '[data-wp360-st-import-progress]' );
	var bar = progressBox ? progressBox.querySelector( 'progress' ) : null;
	var status = root.querySelector( '[data-wp360-st-import-status]' );
	var report = root.querySelector( '[data-wp360-st-import-report]' );
	var dryChoices = null;
	var busy = false;

	function choices() {
		if ( ! form ) {
			return '';
		}
		var data = new FormData( form );
		return JSON.stringify( [ data.get( 'source' ), data.getAll( 'areas[]' ), data.get( 'overwrite' ) ] );
	}

	function setBusy( value ) {
		busy = value;
		root.querySelectorAll( 'button' ).forEach( function ( button ) {
			if ( value ) {
				button.dataset.wasDisabled = button.disabled ? '1' : '0';
				button.disabled = true;
			} else {
				button.disabled = '1' === button.dataset.wasDisabled;
			}
		} );
	}

	function post( params ) {
		var body = new URLSearchParams();
		body.append( 'action', config.action );
		body.append( 'nonce', config.nonce );
		Object.keys( params ).forEach( function ( key ) {
			var value = params[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( item ) {
					body.append( key + '[]', item );
				} );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( config.ajaxUrl, {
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
		} );
	}

	function show( percent, text ) {
		if ( progressBox ) {
			progressBox.hidden = false;
		}
		if ( bar ) {
			bar.value = percent;
		}
		if ( status ) {
			status.textContent = text;
		}
	}

	function loop( data, isDry ) {
		show( data.progress, strings.running + ' ' + data.progress + ' %' );
		if ( ! data.done ) {
			return post( { op: 'step' } ).then( function ( next ) {
				return loop( next, isDry );
			} );
		}
		show( 100, isDry ? strings.dryDone : strings.importDone );
		if ( report ) {
			report.innerHTML = data.report;
		}
		return data;
	}

	function fail( error ) {
		show( bar ? bar.value : 0, error && error.message ? error.message : strings.failed );
		if ( status ) {
			status.classList.add( 'is-error' );
		}
	}

	if ( form ) {
		form.addEventListener( 'change', function () {
			if ( runButton && ! busy ) {
				runButton.disabled = choices() !== dryChoices;
			}
		} );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			var isDry = ! event.submitter || '0' !== event.submitter.getAttribute( 'data-dry' );
			var data = new FormData( form );
			var current = choices();
			if ( status ) {
				status.classList.remove( 'is-error' );
			}
			if ( report ) {
				report.innerHTML = '';
			}
			setBusy( true );
			show( 0, strings.running );
			post( {
				op: 'start',
				source: data.get( 'source' ) || '',
				areas: data.getAll( 'areas[]' ),
				overwrite: data.get( 'overwrite' ) ? '1' : '',
				dry: isDry ? '1' : ''
			} ).then( function ( started ) {
				return loop( started, isDry );
			} ).then( function () {
				setBusy( false );
				dryChoices = isDry ? current : null;
				if ( runButton ) {
					runButton.disabled = ! isDry;
				}
			} ).catch( function ( error ) {
				setBusy( false );
				fail( error );
			} );
		} );
	}

	root.querySelectorAll( '[data-wp360-st-import-resume]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var isDry = '1' === button.getAttribute( 'data-dry' );
			setBusy( true );
			post( { op: 'step' } ).then( function ( data ) {
				return loop( data, isDry );
			} ).then( function () {
				setBusy( false );
				button.closest( '.notice' ).remove();
			} ).catch( function ( error ) {
				setBusy( false );
				fail( error );
			} );
		} );
	} );

	root.querySelectorAll( '[data-wp360-st-import-undo]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			if ( ! window.confirm( strings.confirmUndo ) ) {
				return;
			}
			setBusy( true );
			show( 0, strings.running );
			var undo = function () {
				return post( { op: 'undo' } ).then( function ( data ) {
					return data.done ? data : undo();
				} );
			};
			undo().then( function () {
				show( 100, strings.undoDone );
				setBusy( false );
				button.disabled = true;
				// Ein abgebrochener Import ist damit erledigt.
				root.querySelectorAll( '[data-wp360-st-import-resume]' ).forEach( function ( resume ) {
					resume.closest( '.notice' ).remove();
				} );
			} ).catch( function ( error ) {
				setBusy( false );
				fail( error );
			} );
		} );
	} );
}() );
