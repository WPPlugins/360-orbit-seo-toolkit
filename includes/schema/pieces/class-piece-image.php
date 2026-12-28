<?php

/**
 * ImageObject (Hauptbild `#primaryimage`, Logo `#logo`) mit Breite, Hoehe
 * und Bildunterschrift (SPEC-seo-toolkit-schema.md, Abschnitt 2). Reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Piece_Image {

	/**
	 * @param string $id       `@id`.
	 * @param array  $image    url, width, height, caption.
	 * @param string $name     Ersatz fuer die Bildunterschrift (z. B. Name der Organisation).
	 * @param string $language Sprache.
	 * @return array
	 */
	public static function node( $id, array $image, $name = '', $language = '' ) {
		$caption = (string) ( $image['caption'] ?? '' );

		return array(
			'@type'      => 'ImageObject',
			'@id'        => (string) $id,
			'url'        => (string) ( $image['url'] ?? '' ),
			'contentUrl' => (string) ( $image['url'] ?? '' ),
			'width'      => ! empty( $image['width'] ) ? (int) $image['width'] : null,
			'height'     => ! empty( $image['height'] ) ? (int) $image['height'] : null,
			'caption'    => '' !== $caption ? $caption : (string) $name,
			'inLanguage' => (string) $language,
		);
	}
}
