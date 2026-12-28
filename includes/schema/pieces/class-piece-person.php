<?php

/**
 * Personen (SPEC-seo-toolkit-schema.md, Abschnitt 2): die Person hinter der
 * Website (wenn sie eine Person vertritt) und der Autor eines Beitrags.
 * Ist beides derselbe Benutzer, fuehrt der Graph die Knoten zusammen. Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Person {

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$nodes = array();
		$site  = (array) ( $ctx['site'] ?? array() );
		if ( 'person' === ( $site['kind'] ?? '' ) && ! empty( $site['person']['id'] ) ) {
			$node           = self::node( (array) $site['person'] );
			$node['@type']  = array( 'Person', 'Organization' );
			$node['logo']   = Wp360_Seo_Toolkit_Schema_Graph::ref( (string) $ctx['home'] . '#logo' );
			$node['sameAs'] = array_values( array_unique( array_merge( (array) ( $site['same_as'] ?? array() ), (array) ( $site['person']['same_as'] ?? array() ) ) ) );
			$nodes[]        = $node;
			if ( ! empty( $site['logo']['url'] ) ) {
				$nodes[] = Wp360_Seo_Toolkit_Piece_Image::node( (string) $ctx['home'] . '#logo', (array) $site['logo'], (string) ( $site['person']['name'] ?? '' ), (string) ( $ctx['language'] ?? '' ) );
			}
		}
		if ( ! empty( $ctx['article']['author']['id'] ) ) {
			$nodes[] = self::node( (array) $ctx['article']['author'] );
		}

		return $nodes;
	}

	/**
	 * @param array $person id, name, url, image, description, same_as.
	 * @return array
	 */
	private static function node( array $person ) {
		return array(
			'@type'       => 'Person',
			'@id'         => (string) $person['id'],
			'name'        => (string) ( $person['name'] ?? '' ),
			'url'         => (string) ( $person['url'] ?? '' ),
			'image'       => ! empty( $person['image'] ) ? array(
				'@type' => 'ImageObject',
				'url'   => (string) $person['image'],
			) : null,
			'description' => (string) ( $person['description'] ?? '' ),
			'sameAs'      => array_values( (array) ( $person['same_as'] ?? array() ) ),
		);
	}
}
