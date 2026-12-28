<?php

/**
 * Organisation der Website mit Logo (SPEC-seo-toolkit-schema.md, Abschnitt 2).
 * Gilt, wenn die Website eine Organisation vertritt. Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Organization {

	/**
	 * @param array $ctx Kontext (Wp360_Seo_Toolkit_Schema::context()).
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$site = (array) ( $ctx['site'] ?? array() );
		if ( 'person' === ( $site['kind'] ?? '' ) ) {
			return array();
		}
		$home  = (string) $ctx['home'];
		$logo  = (array) ( $site['logo'] ?? array() );
		$nodes = array(
			array(
				'@type'         => 'Organization',
				'@id'           => $home . '#organization',
				'name'          => (string) ( $site['name'] ?? '' ),
				'alternateName' => (string) ( $site['alternate_name'] ?? '' ),
				'url'           => $home,
				'logo'          => Wp360_Seo_Toolkit_Schema_Graph::ref( $home . '#logo' ),
				'image'         => Wp360_Seo_Toolkit_Schema_Graph::ref( $home . '#logo' ),
				'sameAs'        => array_values( (array) ( $site['same_as'] ?? array() ) ),
			),
		);
		if ( ! empty( $logo['url'] ) ) {
			$nodes[] = Wp360_Seo_Toolkit_Piece_Image::node( $home . '#logo', $logo, (string) ( $site['name'] ?? '' ), (string) ( $ctx['language'] ?? '' ) );
		}

		return $nodes;
	}

	/**
	 * @param array $ctx Kontext.
	 * @return string `@id` des Herausgebers (Organisation oder Person der Website), leer ohne.
	 */
	public static function publisher_id( array $ctx ) {
		$site = (array) ( $ctx['site'] ?? array() );
		if ( 'person' === ( $site['kind'] ?? '' ) ) {
			return ! empty( $site['person']['id'] ) ? (string) $site['person']['id'] : '';
		}

		return (string) $ctx['home'] . '#organization';
	}
}
