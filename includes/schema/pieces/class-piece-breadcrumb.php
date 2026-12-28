<?php

/**
 * BreadcrumbList aus demselben Pfad wie die sichtbaren Breadcrumbs
 * (SPEC-seo-toolkit-schema.md, Abschnitt 4); auch ohne eingebundene
 * sichtbare Breadcrumbs. Nicht auf der Startseite (nur ein Eintrag). Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Breadcrumb {

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$node = Wp360_Seo_Toolkit_Breadcrumbs::list_node( (array) ( $ctx['breadcrumb'] ?? array() ), (string) ( $ctx['page']['url'] ?? '' ) );

		return $node ? array( $node ) : array();
	}
}
