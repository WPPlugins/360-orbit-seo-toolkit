/**
 * 360 Orbit SEO Toolkit: Snackbar nach einer Adressaenderung im Block-Editor
 * („Weiterleitung von … angelegt“ mit „Rueckgaengig“). Ohne Build, ohne jQuery.
 */
( function ( wp ) {
	'use strict';

	var config = window.wp360StSlugNotice;
	if ( ! config || ! wp || ! wp.data || ! wp.apiFetch ) {
		return;
	}
	var s = config.strings;
	var wasSaving = false;

	function check( postId ) {
		wp.apiFetch( { path: config.path + '/slug-notice/' + postId } ).then( function ( notice ) {
			if ( ! notice || ! notice.id ) {
				return;
			}
			var text = notice.count > 1 ? s.children.replace( '%1$s', notice.source ).replace( '%2$d', String( notice.count - 1 ) ) : s.created.replace( '%s', notice.source );
			if ( notice.overflow ) {
				text += ' ' + s.overflow;
			}
			var actions = notice.can_undo ? [ {
				label: s.undo,
				onClick: function () {
					wp.apiFetch( { path: config.path + '/redirects/' + notice.id, method: 'DELETE' } ).then( function () {
						wp.data.dispatch( 'core/notices' ).createNotice( 'info', s.undone, { type: 'snackbar', isDismissible: true } );
					} );
				}
			} ] : [];
			wp.data.dispatch( 'core/notices' ).createNotice( 'info', text, { type: 'snackbar', isDismissible: true, actions: actions, id: 'wp360-st-slug-notice' } );
		} ).catch( function () {} );
	}

	wp.data.subscribe( function () {
		var editor = wp.data.select( 'core/editor' );
		if ( ! editor || ! editor.getCurrentPostId ) {
			return;
		}
		var saving = editor.isSavingPost() && ! editor.isAutosavingPost();
		if ( wasSaving && ! saving && editor.didPostSaveRequestSucceed() ) {
			check( editor.getCurrentPostId() );
		}
		wasSaving = saving;
	} );
}( window.wp ) );
