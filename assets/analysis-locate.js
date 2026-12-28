/**
 * 360 Orbit SEO Toolkit: „Im Text zeigen“ fuer die Analyse (T28a).
 *
 * Die Analyse liefert Fundstellen als Klartext (Saetze, Absaetze). Gesucht wird
 * Wort fuer Wort ueber alle Textknoten des Editors, getrennt nur durch
 * Leerraum (auch ganz ohne, etwa bei <br>); gefunden wird markiert, am
 * Inhalt wird nichts geaendert.
 *
 * - Block-Editor: Block auswaehlen, Stelle als Auswahl markieren, hinscrollen
 *   (auch im Editor-iframe).
 * - Klassischer Editor: TinyMCE (Auswahl) oder Textmodus (Auswahl im Textfeld,
 *   HTML-Tags zwischen den Woertern erlaubt).
 *
 * window.wp360StLocate.blockEditor( text ), .classic( text ): true, wenn gefunden.
 */
( function () {
	'use strict';

	function escape( text ) {
		return String( text ).replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	/**
	 * @param {string} text Fundstelle.
	 * @param {string} gap  Muster zwischen zwei Woertern.
	 * @return {RegExp|null}
	 */
	function pattern( text, gap ) {
		var words = String( text || '' ).split( /\s+/ ).filter( Boolean );
		if ( ! words.length ) {
			return null;
		}
		return new RegExp( words.map( escape ).join( gap ) );
	}

	/**
	 * Bereich der Fundstelle unter einem Element.
	 *
	 * @param {Element}  root Wurzel.
	 * @param {Document} doc  Dokument der Wurzel.
	 * @param {string}   text Fundstelle.
	 * @return {Range|null}
	 */
	function findRange( root, doc, text ) {
		var regex = pattern( text, '[\\s\\u00a0\\u00ad\\u200b]*' );
		if ( ! root || ! regex ) {
			return null;
		}
		var walker = doc.createTreeWalker( root, 4 /* NodeFilter.SHOW_TEXT */ );
		var nodes = [];
		var starts = [];
		var all = '';
		while ( walker.nextNode() ) {
			nodes.push( walker.currentNode );
			starts.push( all.length );
			all += walker.currentNode.data;
		}
		var match = regex.exec( all );
		if ( ! match ) {
			return null;
		}
		var position = function ( offset, end ) {
			for ( var i = nodes.length - 1; i >= 0; i-- ) {
				if ( starts[ i ] < offset || ( ! end && starts[ i ] === offset ) ) {
					return { node: nodes[ i ], offset: offset - starts[ i ] };
				}
			}
			return { node: nodes[ 0 ], offset: 0 };
		};
		var from = position( match.index, false );
		var to = position( match.index + match[ 0 ].length, true );
		var range = doc.createRange();
		range.setStart( from.node, from.offset );
		range.setEnd( to.node, to.offset );
		return range;
	}

	function select( doc, range ) {
		var selection = doc.getSelection ? doc.getSelection() : null;
		if ( selection ) {
			selection.removeAllRanges();
			selection.addRange( range );
		}
	}

	function blockEditor( text ) {
		var frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		var doc = frame && frame.contentDocument ? frame.contentDocument : document;
		var root = doc.querySelector( '.is-root-container' ) || doc.querySelector( '.editor-styles-wrapper' );
		var range = findRange( root, doc, text );
		if ( ! range ) {
			return false;
		}
		var start = range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentElement;
		var block = start ? start.closest( '[data-block]' ) : null;
		var wp = window.wp;
		if ( block && wp && wp.data && wp.data.dispatch( 'core/block-editor' ) ) {
			wp.data.dispatch( 'core/block-editor' ).selectBlock( block.getAttribute( 'data-block' ) );
		}
		// Nach dem Auswaehlen setzt der Editor den Cursor; die Markierung kommt danach.
		window.setTimeout( function () {
			var editable = start ? start.closest( '[contenteditable="true"]' ) : null;
			if ( editable ) {
				editable.focus( { preventScroll: true } );
			}
			select( doc, range );
			( block || start ).scrollIntoView( { block: 'center', behavior: 'smooth' } );
		}, 60 );
		return true;
	}

	function classic( text ) {
		var editor = window.tinymce && window.tinymce.get( 'content' );
		if ( editor && ! editor.isHidden() ) {
			var range = findRange( editor.getBody(), editor.getDoc(), text );
			if ( ! range ) {
				return false;
			}
			var wrap = document.getElementById( 'wp-content-wrap' );
			if ( wrap ) {
				wrap.scrollIntoView( { block: 'start', behavior: 'smooth' } );
			}
			editor.focus();
			editor.selection.setRng( range );
			editor.selection.scrollIntoView( editor.selection.getNode() );
			return true;
		}
		var area = document.getElementById( 'content' );
		if ( ! area ) {
			return false;
		}
		// Im Textmodus stehen HTML-Tags und Leerzeichen-Entitaeten zwischen den Woertern.
		var regex = pattern( text, '(?:\\s|&nbsp;|<[^>]*>)*' );
		var match = regex ? regex.exec( area.value ) : null;
		if ( ! match ) {
			return false;
		}
		area.focus();
		area.setSelectionRange( match.index, match.index + match[ 0 ].length );
		var line = parseFloat( window.getComputedStyle( area ).lineHeight ) || 20;
		area.scrollTop = Math.max( 0, ( area.value.slice( 0, match.index ).split( '\n' ).length - 3 ) * line );
		area.scrollIntoView( { block: 'center', behavior: 'smooth' } );
		return true;
	}

	window.wp360StLocate = {
		findRange: findRange,
		blockEditor: blockEditor,
		classic: classic
	};
}() );
