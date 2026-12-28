/**
 * 360 Orbit SEO Toolkit: Laengenmessung fuer die Snippet-Vorschau.
 * Gemeinsam fuer die Seitenleiste im Block-Editor und die Metabox.
 *
 * Gemessen wird in Pixel per Canvas mit den Schriften der Google-Ergebnisseite
 * (Arial 20 px fuer den Titel, 14 px fuer die Beschreibung). Richtwerte, Google
 * aendert sie ohne Ankuendigung.
 */
( function () {
	'use strict';

	var FONTS = {
		title: '20px Arial, sans-serif',
		description: '14px Arial, sans-serif',
	};
	var context = null;

	function canvas() {
		if ( ! context ) {
			context = document.createElement( 'canvas' ).getContext( '2d' );
		}
		return context;
	}

	/**
	 * @param {string} text Text.
	 * @param {string} kind 'title' oder 'description'.
	 * @return {number} Breite in Pixel.
	 */
	function measure( text, kind ) {
		var ctx = canvas();
		if ( ! ctx ) {
			return 0;
		}
		ctx.font = FONTS[ kind ] || FONTS.description;
		return Math.round( ctx.measureText( String( text || '' ) ).width );
	}

	/**
	 * Kuerzt am Wortende mit „…“, wie die Ergebnisseite, wenn der Text breiter als max ist.
	 *
	 * @param {string} text Text.
	 * @param {string} kind 'title' oder 'description'.
	 * @param {number} max  Hoechstbreite in Pixel.
	 * @return {string}
	 */
	function truncate( text, kind, max ) {
		text = String( text || '' );
		if ( measure( text, kind ) <= max ) {
			return text;
		}
		var words = text.split( ' ' );
		while ( words.length > 1 && measure( words.join( ' ' ) + ' …', kind ) > max ) {
			words.pop();
		}
		var out = words.join( ' ' );
		while ( out.length > 1 && measure( out + ' …', kind ) > max ) {
			out = out.slice( 0, -1 );
		}
		return out + ' …';
	}

	/**
	 * Zustand des Laengenbalkens.
	 *
	 * @param {number} width Gemessene Breite.
	 * @param {number} max   Richtwert.
	 * @return {{percent: number, state: string}} state: empty, short, good, long.
	 */
	function rate( width, max ) {
		if ( width <= 0 ) {
			return { percent: 0, state: 'empty' };
		}
		var ratio = width / max;
		return {
			percent: Math.min( 100, Math.round( ratio * 100 ) ),
			state: ratio > 1 ? 'long' : ( ratio < 0.4 ? 'short' : 'good' ),
		};
	}

	/**
	 * Adresse wie in der Ergebnisseite: Domain › Pfad › Teile.
	 *
	 * @param {string} url Adresse.
	 * @return {{host: string, path: string}}
	 */
	function breadcrumb( url ) {
		try {
			var parsed = new URL( url );
			var parts = parsed.pathname.split( '/' ).filter( Boolean ).map( function ( part ) {
				try {
					return decodeURIComponent( part );
				} catch ( e ) {
					return part;
				}
			} );
			return {
				host: parsed.host.replace( /^www\./, '' ),
				path: parts.length ? ' › ' + parts.join( ' › ' ) : '',
			};
		} catch ( e ) {
			return { host: String( url || '' ), path: '' };
		}
	}

	window.wp360StPreview = {
		measure: measure,
		truncate: truncate,
		rate: rate,
		breadcrumb: breadcrumb,
	};
} )();
