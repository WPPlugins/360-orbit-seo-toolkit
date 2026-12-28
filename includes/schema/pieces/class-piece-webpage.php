<?php

/**
 * WebPage der aktuellen Seite (SPEC-seo-toolkit-schema.md, Abschnitt 2):
 * WebPage, CollectionPage (Archive), ProfilePage (Autor), SearchResultsPage
 * oder ein fuer Seiten gewaehlter Typ. Verweis auf `#breadcrumb` nur, wenn der
 * Knoten existiert (der Graph prueft). Mit Fragen aus dem FAQ-Block zusaetzlich
 * `FAQPage` mit `mainEntity`; ohne Fragen nie `FAQPage` (auch nicht als
 * gewaehlter Seitentyp). Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Webpage {

	/** Erlaubte Typen. */
	const TYPES = array( 'WebPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ItemPage', 'CheckoutPage', 'CollectionPage', 'ProfilePage', 'SearchResultsPage' );

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$page = (array) ( $ctx['page'] ?? array() );
		$url  = (string) ( $page['url'] ?? '' );
		if ( '' === $url ) {
			return array();
		}
		$home  = (string) $ctx['home'];
		$type  = in_array( $page['type'] ?? '', self::TYPES, true ) ? $page['type'] : 'WebPage';
		$faq   = array_values( (array) ( $ctx['faq'] ?? array() ) );
		if ( 'FAQPage' === $type ) {
			$type = 'WebPage';
		}
		$type  = $faq ? array_values( array_unique( array( $type, 'FAQPage' ) ) ) : $type;
		$image = ! empty( $page['image']['url'] );
		$node  = array(
			'@type'              => $type,
			'@id'                => $url,
			'url'                => $url,
			'name'               => (string) ( $page['name'] ?? '' ),
			'description'        => (string) ( $page['description'] ?? '' ),
			'isPartOf'           => Wp360_Seo_Toolkit_Schema_Graph::ref( $home . '#website' ),
			'primaryImageOfPage' => $image ? Wp360_Seo_Toolkit_Schema_Graph::ref( $url . '#primaryimage' ) : null,
			'image'              => $image ? Wp360_Seo_Toolkit_Schema_Graph::ref( $url . '#primaryimage' ) : null,
			'datePublished'      => (string) ( $page['published'] ?? '' ),
			'dateModified'       => (string) ( $page['modified'] ?? '' ),
			'breadcrumb'         => Wp360_Seo_Toolkit_Schema_Graph::ref( $url . '#breadcrumb' ),
			'inLanguage'         => (string) ( $ctx['language'] ?? '' ),
		);
		if ( ! empty( $page['front'] ) ) {
			$node['about'] = Wp360_Seo_Toolkit_Schema_Graph::ref( Wp360_Seo_Toolkit_Piece_Organization::publisher_id( $ctx ) );
		}
		if ( ! empty( $ctx['article']['author']['id'] ) ) {
			$node['author'] = Wp360_Seo_Toolkit_Schema_Graph::ref( (string) $ctx['article']['author']['id'] );
		}
		if ( $faq ) {
			$node['mainEntity'] = array();
			foreach ( array_keys( $faq ) as $index ) {
				$node['mainEntity'][] = Wp360_Seo_Toolkit_Schema_Graph::ref( $url . '#faq-' . ( $index + 1 ) );
			}
		}
		$nodes = array( $node );
		if ( $image ) {
			$nodes[] = Wp360_Seo_Toolkit_Piece_Image::node( $url . '#primaryimage', (array) $page['image'], '', (string) ( $ctx['language'] ?? '' ) );
		}

		return $nodes;
	}
}
