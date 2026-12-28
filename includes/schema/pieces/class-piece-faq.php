<?php

/**
 * Fragen aus dem FAQ-Block als `Question` mit `acceptedAnswer`
 * (SPEC-seo-toolkit-schema.md, Abschnitt 3: `{url}#faq-{n}`, von der
 * WebPage per `mainEntity` verknuepft). Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Faq {

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$url = (string) ( $ctx['page']['url'] ?? '' );
		if ( '' === $url || empty( $ctx['faq'] ) ) {
			return array();
		}

		return Wp360_Seo_Toolkit_Faq::nodes( (array) $ctx['faq'], $url );
	}
}
