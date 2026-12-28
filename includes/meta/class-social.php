<?php

/**
 * Open Graph und X/Twitter Cards (SPEC-seo-toolkit-meta.md, Abschnitt 2).
 *
 * pick_size(), og_tags() und x_tags() sind reine Logik. Bildwahl: Feld →
 * Beitragsbild → erstes Bild im Inhalt → Standardbild aus den Einstellungen.
 * Verwendet wird die vorhandene Bildgroesse, die 1200 × 630 am naechsten kommt
 * und mindestens 600 px breit ist; es wird keine neue Bildgroesse angemeldet.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Social {

	/** Zielgroesse fuer soziale Netzwerke. */
	const TARGET_WIDTH  = 1200;
	const TARGET_HEIGHT = 630;

	/** Mindestbreite einer brauchbaren Groesse. */
	const MIN_WIDTH = 600;

	/**
	 * Waehlt die Bildgroesse: unter allen mindestens 600 px breiten die mit dem
	 * kleinsten Abstand zu 1200 × 630; gibt es keine, die breiteste. Reine Logik.
	 *
	 * @param array<string, array{width: int, height: int}> $sizes Name => Masse.
	 * @return string Name der Groesse, leer ohne Groessen.
	 */
	public static function pick_size( array $sizes ) {
		$best          = '';
		$best_distance = PHP_INT_MAX;
		$widest        = '';
		$widest_width  = -1;
		foreach ( $sizes as $name => $size ) {
			$width  = (int) ( $size['width'] ?? 0 );
			$height = (int) ( $size['height'] ?? 0 );
			if ( $width <= 0 || $height <= 0 ) {
				continue;
			}
			if ( $width > $widest_width ) {
				$widest       = (string) $name;
				$widest_width = $width;
			}
			if ( $width < self::MIN_WIDTH ) {
				continue;
			}
			$distance = abs( $width - self::TARGET_WIDTH ) + abs( $height - self::TARGET_HEIGHT );
			if ( $distance < $best_distance ) {
				$best          = (string) $name;
				$best_distance = $distance;
			}
		}

		return '' !== $best ? $best : $widest;
	}

	/**
	 * Erste Anhang-ID eines Bildes im Inhalt (Klasse `wp-image-<ID>` des Block-
	 * und des klassischen Editors). Reine Logik.
	 *
	 * @param string $content Inhalt.
	 * @return int 0 = keines.
	 */
	public static function first_image_id( $content ) {
		return preg_match( '/<img\b[^>]*\bclass=(["\'])[^"\']*\bwp-image-(\d+)\b/i', (string) $content, $match ) ? (int) $match[2] : 0;
	}

	/**
	 * Open-Graph-Tags. Reine Logik.
	 *
	 * @param array $data {
	 *     @type string $locale, $type, $title, $description, $url, $site_name
	 *     @type array  $image     url, width, height, alt, type (leer = kein Bild)
	 *     @type array  $article   published, modified, section, tags (nur bei type article)
	 * }
	 * @return array<int, array{0: string, 1: string}> Paare property => content, leere entfallen.
	 */
	public static function og_tags( array $data ) {
		$tags = array();
		$add  = static function ( $property, $value ) use ( &$tags ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' !== $value ) {
				$tags[] = array( $property, $value );
			}
		};

		$add( 'og:locale', $data['locale'] ?? '' );
		$add( 'og:type', $data['type'] ?? 'website' );
		$add( 'og:title', $data['title'] ?? '' );
		$add( 'og:description', $data['description'] ?? '' );
		$add( 'og:url', $data['url'] ?? '' );
		$add( 'og:site_name', $data['site_name'] ?? '' );

		$image = isset( $data['image'] ) && is_array( $data['image'] ) ? $data['image'] : array();
		if ( ! empty( $image['url'] ) ) {
			$add( 'og:image', $image['url'] );
			if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
				$add( 'og:image:width', (int) $image['width'] );
				$add( 'og:image:height', (int) $image['height'] );
			}
			$add( 'og:image:alt', $image['alt'] ?? '' );
			$add( 'og:image:type', $image['type'] ?? '' );
		}

		if ( 'article' === ( $data['type'] ?? '' ) && isset( $data['article'] ) && is_array( $data['article'] ) ) {
			$article = $data['article'];
			$add( 'article:published_time', $article['published'] ?? '' );
			$add( 'article:modified_time', $article['modified'] ?? '' );
			$add( 'article:section', $article['section'] ?? '' );
			foreach ( (array) ( $article['tags'] ?? array() ) as $tag ) {
				$add( 'article:tag', $tag );
			}
		}

		return $tags;
	}

	/**
	 * X/Twitter-Tags. Titel, Beschreibung und Bild nur, wenn sie von Open Graph
	 * abweichen (X liest sonst Open Graph). Reine Logik.
	 *
	 * @param array $data {
	 *     @type string $site, $creator   Benutzernamen (mit oder ohne @)
	 *     @type string $title, $description, $image          Werte fuer X
	 *     @type string $og_title, $og_description, $og_image  Werte aus Open Graph
	 * }
	 * @return array<int, array{0: string, 1: string}> Paare name => content.
	 */
	public static function x_tags( array $data ) {
		$tags  = array();
		$image = (string) ( $data['image'] ?? '' );
		$tags[] = array( 'twitter:card', '' !== $image ? 'summary_large_image' : 'summary' );
		foreach ( array( 'site', 'creator' ) as $key ) {
			$handle = self::handle( $data[ $key ] ?? '' );
			if ( '' !== $handle ) {
				$tags[] = array( 'twitter:' . $key, '@' . $handle );
			}
		}
		foreach ( array( 'title', 'description', 'image' ) as $key ) {
			$value = trim( (string) ( $data[ $key ] ?? '' ) );
			if ( '' !== $value && $value !== trim( (string) ( $data[ 'og_' . $key ] ?? '' ) ) ) {
				$tags[] = array( 'twitter:' . $key, $value );
			}
		}

		return $tags;
	}

	/**
	 * Benutzername ohne @ und ohne Adresse davor, nur erlaubte Zeichen. Reine Logik.
	 *
	 * @param mixed $value Eingabe, z. B. „@firma“ oder „https://x.com/firma“.
	 * @return string
	 */
	public static function handle( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		$value = (string) preg_replace( '#^https?://(?:www\.)?(?:x|twitter)\.com/#i', '', $value );
		$value = ltrim( $value, '@' );

		return 1 === preg_match( '/^[A-Za-z0-9_]{1,15}$/', $value ) ? $value : '';
	}

	/* ---------------------------------------------------------------- */
	/* Adapter (braucht WordPress)                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Bild eines Beitrags: Feld → Beitragsbild → erstes Bild im Inhalt → Standardbild.
	 *
	 * @param WP_Post $post  Beitrag.
	 * @param string  $field Feld (og_image oder x_image).
	 * @return array Siehe image().
	 */
	public static function image_for_post( WP_Post $post, $field = 'og_image' ) {
		$ids = array(
			(int) get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . $field, true ),
		);
		if ( 'x_image' === $field ) {
			return $ids[0] ? self::image( $ids[0] ) : array();
		}
		$ids[] = 'attachment' === $post->post_type && wp_attachment_is_image( $post ) ? $post->ID : 0;
		$ids[] = (int) get_post_thumbnail_id( $post );
		$ids[] = self::first_image_id( $post->post_content );
		$ids[] = self::default_image_id();

		return self::first_image( $ids );
	}

	/**
	 * Bild eines Terms: Feld → Standardbild.
	 *
	 * @param WP_Term $term Term.
	 * @return array Siehe image().
	 */
	public static function image_for_term( WP_Term $term ) {
		return self::first_image( array( (int) get_term_meta( $term->term_id, Wp360_Seo_Toolkit_Fields::PREFIX . 'og_image', true ), self::default_image_id() ) );
	}

	/** @return array Bild der Startseite mit Beitraegen: Einstellung → Standardbild. */
	public static function image_for_home() {
		return self::first_image( array( (int) Wp360_Seo_Toolkit_Settings::get( 'meta', 'home_image' ), self::default_image_id() ) );
	}

	/** @return array Standardbild (Archive ohne eigenes Bild). */
	public static function image_default() {
		return self::first_image( array( self::default_image_id() ) );
	}

	/** @return int Standardbild aus den Einstellungen. */
	public static function default_image_id() {
		return (int) Wp360_Seo_Toolkit_Settings::get( 'meta', 'social_image' );
	}

	/**
	 * @param array<int, int> $ids Kandidaten in Reihenfolge.
	 * @return array Erstes brauchbare Bild.
	 */
	private static function first_image( array $ids ) {
		foreach ( $ids as $id ) {
			if ( $id > 0 ) {
				$image = self::image( $id );
				if ( $image ) {
					return $image;
				}
			}
		}

		return array();
	}

	/**
	 * Daten eines Anhangs in der passenden vorhandenen Groesse.
	 *
	 * @param int $id Anhang-ID.
	 * @return array{url?: string, width?: int, height?: int, alt?: string, type?: string} Leer, wenn kein Bild.
	 */
	public static function image( $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return array();
		}
		$meta  = wp_get_attachment_metadata( $id );
		$sizes = array();
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['width'] ) ) {
				$sizes['full'] = array(
					'width'  => (int) $meta['width'],
					'height' => (int) $meta['height'],
				);
			}
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
				$sizes[ $name ] = array(
					'width'  => (int) ( $size['width'] ?? 0 ),
					'height' => (int) ( $size['height'] ?? 0 ),
				);
			}
		}
		$name = self::pick_size( $sizes );
		$src  = wp_get_attachment_image_src( $id, '' !== $name ? $name : 'full' );
		if ( ! $src || empty( $src[0] ) ) {
			return array();
		}
		$type = get_post_mime_type( $id );

		return array(
			'id'     => $id,
			'url'    => (string) $src[0],
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ),
			'type'   => is_string( $type ) ? $type : '',
		);
	}
}
