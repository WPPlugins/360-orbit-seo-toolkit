<?php

/**
 * Article, BlogPosting oder NewsArticle fuer Beitraege (SPEC-seo-toolkit-schema.md,
 * Abschnitt 2). Gilt nur, wenn der Kontext einen Artikel traegt. Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Article {

	/** Erlaubte Typen; `none` = kein Artikel. */
	const TYPES = array( 'Article', 'BlogPosting', 'NewsArticle' );

	/** Google empfiehlt Ueberschriften bis 110 Zeichen. */
	const HEADLINE_MAX = 110;

	/**
	 * @param array $ctx Kontext.
	 * @return array<int, array> Knoten.
	 */
	public static function nodes( array $ctx ) {
		$article = (array) ( $ctx['article'] ?? array() );
		$url     = (string) ( $ctx['page']['url'] ?? '' );
		if ( ! $article || '' === $url || ! in_array( $article['type'] ?? '', self::TYPES, true ) ) {
			return array();
		}
		$headline = (string) ( $article['headline'] ?? '' );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $headline ) > self::HEADLINE_MAX ) {
			$headline = rtrim( mb_substr( $headline, 0, self::HEADLINE_MAX - 1 ) ) . '…';
		}
		$image     = ! empty( $ctx['page']['image']['url'] );
		$publisher = Wp360_Seo_Toolkit_Piece_Organization::publisher_id( $ctx );

		return array(
			array(
				'@type'            => (string) $article['type'],
				'@id'              => $url . '#article',
				'isPartOf'         => Wp360_Seo_Toolkit_Schema_Graph::ref( $url ),
				'mainEntityOfPage' => Wp360_Seo_Toolkit_Schema_Graph::ref( $url ),
				'headline'         => $headline,
				'datePublished'    => (string) ( $article['published'] ?? '' ),
				'dateModified'     => (string) ( $article['modified'] ?? '' ),
				'author'           => ! empty( $article['author']['id'] ) ? Wp360_Seo_Toolkit_Schema_Graph::ref( (string) $article['author']['id'] ) : null,
				'publisher'        => '' !== $publisher ? Wp360_Seo_Toolkit_Schema_Graph::ref( $publisher ) : null,
				'image'            => $image ? Wp360_Seo_Toolkit_Schema_Graph::ref( $url . '#primaryimage' ) : null,
				'articleSection'   => array_values( (array) ( $article['section'] ?? array() ) ),
				'wordCount'        => ! empty( $article['word_count'] ) ? (int) $article['word_count'] : null,
				'inLanguage'       => (string) ( $ctx['language'] ?? '' ),
			),
		);
	}

	/**
	 * Woerter im Inhalt (ohne HTML, Shortcodes, Block-Kommentare). Reine Logik.
	 *
	 * @param string $content Inhalt.
	 * @return int
	 */
	public static function word_count( $content ) {
		$text = preg_replace( array( '/<!--.*?-->/s', '/\[[^\]]+\]/', '/<[^>]+>/' ), ' ', (string) $content );
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );

		return (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’\x{2010}\x{2011}-]*/u', $text );
	}
}
