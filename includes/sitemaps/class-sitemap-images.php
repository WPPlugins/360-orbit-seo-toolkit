<?php

/**
 * Bilder je Adresse (SPEC-seo-toolkit-sitemaps.md, Abschnitt 4): Beitragsbild
 * und Bilder aus dem Inhalt, nur aus der Mediathek oder von der eigenen
 * Domain, hoechstens 50 je Adresse.
 *
 * from_content() ist reine Logik; for_posts() laedt die Anhaenge einer
 * Teil-Sitemap auf einmal.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemap_Images {

	/**
	 * Bilder im Inhalt: IDs der Mediathek (Block-Klasse `wp-image-<ID>`) und
	 * Adressen der eigenen Domain aus `src` (ohne `data:`, ohne `srcset`).
	 *
	 * @param string $content Inhalt.
	 * @param string $home    Startadresse der Website (fuer Host und relative Pfade).
	 * @return array{ids: array<int, int>, urls: array<int, string>}
	 */
	public static function from_content( $content, $home ) {
		$content = (string) $content;
		$out     = array(
			'ids'  => array(),
			'urls' => array(),
		);
		if ( false === stripos( $content, '<img' ) ) {
			return $out;
		}
		$host   = strtolower( (string) self::url_part( $home, PHP_URL_HOST ) );
		$scheme = (string) self::url_part( $home, PHP_URL_SCHEME );
		$scheme = '' !== $scheme ? $scheme : 'https';

		preg_match_all( '/<img\b[^>]*>/i', $content, $tags );
		foreach ( $tags[0] as $tag ) {
			if ( preg_match( '/\bwp-image-(\d+)\b/', $tag, $id ) ) {
				$out['ids'][] = (int) $id[1];
				continue;
			}
			if ( ! preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $src ) ) {
				continue;
			}
			$url = html_entity_decode( trim( $src[2] ), ENT_QUOTES, 'UTF-8' );
			if ( '' === $url || 0 === stripos( $url, 'data:' ) ) {
				continue;
			}
			if ( 0 === strpos( $url, '//' ) ) {
				$url = $scheme . ':' . $url;
			} elseif ( 0 === strpos( $url, '/' ) ) {
				$url = $scheme . '://' . $host . $url;
			} elseif ( ! preg_match( '#^https?://#i', $url ) ) {
				continue;
			}
			if ( strtolower( (string) self::url_part( $url, PHP_URL_HOST ) ) === $host ) {
				$out['urls'][] = $url;
			}
		}
		$out['ids']  = array_values( array_unique( array_filter( $out['ids'] ) ) );
		$out['urls'] = array_values( array_unique( $out['urls'] ) );

		return $out;
	}

	/**
	 * @param string $url       Adresse.
	 * @param int    $component PHP_URL_*.
	 * @return string
	 */
	private static function url_part( $url, $component ) {
		// Reine Logik soll auch ohne WordPress laufen (Unit-Tests).
		$value = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url, $component ) : parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Rueckfall ohne WordPress.

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Bilder fuer mehrere Beitraege.
	 *
	 * @param array<int, WP_Post> $posts Beitraege (Meta-Cache geladen).
	 * @return array<int, array<int, string>> Beitrag-ID => Bildadressen.
	 */
	public static function for_posts( array $posts ) {
		$home  = home_url( '/' );
		$found = array();
		$ids   = array();
		foreach ( $posts as $post ) {
			$thumb  = (int) get_post_thumbnail_id( $post );
			$images = self::from_content( $post->post_content, $home );
			$list   = array_merge( $thumb ? array( $thumb ) : array(), $images['ids'] );
			$found[ $post->ID ] = array(
				'ids'  => $list,
				'urls' => $images['urls'],
			);
			$ids = array_merge( $ids, $list );
		}
		if ( $ids ) {
			// Anhaenge samt Meta in einer Abfrage, nicht je Bild.
			_prime_post_caches( array_values( array_unique( $ids ) ), false, true );
		}

		$out = array();
		foreach ( $found as $post_id => $data ) {
			$urls = array();
			foreach ( $data['ids'] as $id ) {
				$url = wp_attachment_is_image( $id ) ? wp_get_attachment_url( $id ) : false;
				if ( $url ) {
					$urls[] = $url;
				}
			}
			$out[ $post_id ] = array_slice( array_values( array_unique( array_merge( $urls, $data['urls'] ) ) ), 0, Wp360_Seo_Toolkit_Sitemap_Builder::MAX_IMAGES );
		}

		return $out;
	}
}
