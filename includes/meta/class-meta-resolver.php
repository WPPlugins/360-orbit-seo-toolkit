<?php

/**
 * Feld → Vorlage → Variablen (SPEC-seo-toolkit-meta.md, Abschnitt 2). Reine Logik.
 *
 * Ein eingetragenes Feld gewinnt; ein leeres Feld faellt auf die Vorlage zurueck.
 * Felder duerfen selbst Variablen enthalten. Open Graph faellt auf Titel und
 * Beschreibung zurueck, X auf Open Graph.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Meta_Resolver {

	/** Hoechstlaenge der Beschreibung im Tag, gekuerzt am Wortende. */
	const DESCRIPTION_LENGTH = 320;

	/**
	 * @param array $fields   Feldwerte: title, description, og_title, og_description, x_title, x_description.
	 * @param array $template Vorlage: title, description.
	 * @param array $context  Variablen-Kontext (Wp360_Seo_Toolkit_Variables_Context).
	 * @return array{title: string, description: string, og_title: string, og_description: string, x_title: string, x_description: string, title_source: string, description_source: string}
	 */
	public static function resolve( array $fields, array $template, array $context ) {
		$title_field = self::field( $fields, 'title' );
		$desc_field  = self::field( $fields, 'description' );

		$title       = self::title( '' !== $title_field ? $title_field : (string) ( $template['title'] ?? '' ), $context );
		$description = self::description( '' !== $desc_field ? $desc_field : (string) ( $template['description'] ?? '' ), $context );

		$og_title       = self::field( $fields, 'og_title' );
		$og_description = self::field( $fields, 'og_description' );
		$og_title       = '' !== $og_title ? self::title( $og_title, $context ) : $title;
		$og_description = '' !== $og_description ? self::description( $og_description, $context ) : $description;

		$x_title       = self::field( $fields, 'x_title' );
		$x_description = self::field( $fields, 'x_description' );

		return array(
			'title'              => $title,
			'description'        => $description,
			'og_title'           => $og_title,
			'og_description'     => $og_description,
			'x_title'            => '' !== $x_title ? self::title( $x_title, $context ) : $og_title,
			'x_description'      => '' !== $x_description ? self::description( $x_description, $context ) : $og_description,
			'title_source'       => '' !== $title_field ? 'field' : 'template',
			'description_source' => '' !== $desc_field ? 'field' : 'template',
		);
	}

	/**
	 * Titel aus Vorlage oder Feld.
	 *
	 * @param string $template Vorlage.
	 * @param array  $context  Kontext.
	 * @return string
	 */
	public static function title( $template, array $context ) {
		return Wp360_Seo_Toolkit_Variables::clean( Wp360_Seo_Toolkit_Variables::replace( $template, $context ) );
	}

	/**
	 * Beschreibung: HTML entfernt, Entities dekodiert, am Wortende auf 320 Zeichen gekuerzt.
	 *
	 * @param string $template Vorlage.
	 * @param array  $context  Kontext.
	 * @return string
	 */
	public static function description( $template, array $context ) {
		return Wp360_Seo_Toolkit_Variables::excerpt_from( Wp360_Seo_Toolkit_Variables::replace( $template, $context ), self::DESCRIPTION_LENGTH );
	}

	/**
	 * @param array  $fields Feldwerte.
	 * @param string $key    Schluessel.
	 * @return string Getrimmter Text, leer wenn nicht gesetzt.
	 */
	private static function field( array $fields, $key ) {
		return isset( $fields[ $key ] ) && is_scalar( $fields[ $key ] ) ? trim( (string) $fields[ $key ] ) : '';
	}
}
