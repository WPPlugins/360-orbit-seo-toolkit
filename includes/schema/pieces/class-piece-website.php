<?php

/**
 * WebSite (SPEC-seo-toolkit-schema.md, Abschnitt 2), ohne `SearchAction`
 * (Google hat das Sitelinks-Suchfeld Ende 2024 eingestellt). Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Website {

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$home = (string) $ctx['home'];
		$site = (array) ( $ctx['site'] ?? array() );

		return array(
			array(
				'@type'         => 'WebSite',
				'@id'           => $home . '#website',
				'url'           => $home,
				'name'          => (string) ( $site['name'] ?? '' ),
				'alternateName' => (string) ( $site['alternate_name'] ?? '' ),
				'description'   => (string) ( $site['description'] ?? '' ),
				'publisher'     => Wp360_Seo_Toolkit_Schema_Graph::ref( Wp360_Seo_Toolkit_Piece_Organization::publisher_id( $ctx ) ),
				'inLanguage'    => (string) ( $ctx['language'] ?? '' ),
			),
		);
	}
}
