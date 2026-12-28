<?php

/**
 * Selbsttest „doppelte Ausgabe“ (SPEC-seo-toolkit-core.md, Abschnitt 6).
 *
 * Ruft die Startseite und den neuesten Beitrag ueber die WordPress-HTTP-API
 * ab (Loopback, ohne Anmeldung, also so wie eine Suchmaschine) und zaehlt
 * <title>, meta description, canonical, og:title und JSON-LD-Bloecke. Mehr als
 * ein Treffer: Warnung. So fallen auch Themes und Page-Builder mit eigener
 * SEO-Ausgabe auf. Zusaetzlich merkt er sich, ob der <head> noch Ballast von
 * WordPress enthaelt (Versionsangabe, RSD, WLW, Shortlink, Emoji-Skript).
 *
 * Das Ergebnis wird gespeichert, nicht bei jedem Aufruf neu ermittelt.
 * analyze() ist reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Self_Test {

	const RESULT_OPTION = 'wp360_st_self_test';

	/** Gezaehlte Elemente: Kennung => Muster. */
	const ELEMENTS = array(
		'title'       => '/<title[\s>]/i',
		'description' => '/<meta\b[^>]*\bname\s*=\s*(["\']?)description\1[\s\/>]/i',
		'canonical'   => '/<link\b[^>]*\brel\s*=\s*(["\']?)canonical\1[\s\/>]/i',
		'og_title'    => '/<meta\b[^>]*\bproperty\s*=\s*(["\']?)og:title\1[\s\/>]/i',
		'json_ld'     => '/<script\b[^>]*\btype\s*=\s*(["\']?)application\/ld\+json\1[\s>]/i',
	);

	/** Ballast im <head>, den der Speed Optimizer entfernen kann. */
	const HEAD_EXTRAS = array(
		'generator'   => '/<meta\b[^>]*\bname\s*=\s*(["\']?)generator\1[^>]*content\s*=\s*["\']?WordPress/i',
		'rsd'         => '/<link\b[^>]*\brel\s*=\s*(["\']?)EditURI\1/i',
		'wlwmanifest' => '/<link\b[^>]*\brel\s*=\s*(["\']?)wlwmanifest\1/i',
		'shortlink'   => '/<link\b[^>]*\brel\s*=\s*(["\']?)shortlink\1/i',
		'emoji'       => '/wp-emoji-release|_wpemojiSettings|wp-emoji\b/i',
	);

	/**
	 * Wertet eine Seite aus. Reine Logik.
	 *
	 * Gezaehlt wird im <head>, damit <title> in einem SVG im Inhalt nicht
	 * mitzaehlt; JSON-LD zaehlt im ganzen Dokument (steht oft im Body).
	 *
	 * @param string $html Quelltext.
	 * @return array{counts: array<string, int>, duplicates: array<int, string>, extras: array<int, string>}
	 */
	public static function analyze( $html ) {
		$html = (string) $html;
		// Kommentare ignorieren (auskommentierte Tags zaehlen nicht).
		$html = (string) preg_replace( '/<!--.*?-->/s', '', $html );
		$end  = stripos( $html, '</head>' );
		$head = false === $end ? $html : substr( $html, 0, $end );

		$counts = array();
		foreach ( self::ELEMENTS as $id => $pattern ) {
			$counts[ $id ] = (int) preg_match_all( $pattern, 'json_ld' === $id ? $html : $head );
		}
		$extras = array();
		foreach ( self::HEAD_EXTRAS as $id => $pattern ) {
			if ( preg_match( $pattern, $head ) ) {
				$extras[] = $id;
			}
		}

		return array(
			'counts'     => $counts,
			'duplicates' => array_keys( array_filter( $counts, static fn ( $n ) => $n > 1 ) ),
			'extras'     => $extras,
		);
	}

	/** @return array<int, string> Adressen fuer den Test: Startseite und neuester oeffentlicher Beitrag. */
	public static function urls() {
		$urls  = array( home_url( '/' ) );
		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		if ( $posts ) {
			$urls[] = (string) get_permalink( $posts[0] );
		}

		return $urls;
	}

	/**
	 * Fuehrt den Test aus und speichert das Ergebnis.
	 *
	 * @return array Gespeichertes Ergebnis.
	 */
	public static function run() {
		$pages = array();
		foreach ( self::urls() as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 3,
					// Wie der Website-Zustand von WordPress: Loopback ohne Zertifikatspruefung (lokale Zertifikate).
					'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( is_wp_error( $response ) || $code >= 400 ) {
				$pages[] = array(
					'url'   => $url,
					'error' => is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code,
				);
				continue;
			}
			$pages[] = array_merge( array( 'url' => $url ), self::analyze( wp_remote_retrieve_body( $response ) ) );
		}

		$result = array(
			'time'  => time(),
			'pages' => $pages,
		);
		update_option( self::RESULT_OPTION, $result, false );

		return $result;
	}

	/** @return array|null Letztes Ergebnis. */
	public static function last() {
		$result = get_option( self::RESULT_OPTION, null );

		return is_array( $result ) && isset( $result['pages'] ) ? $result : null;
	}

	/**
	 * Doppelte Elemente aus einem Ergebnis, je Adresse. Reine Logik.
	 *
	 * @param array|null $result Ergebnis.
	 * @return array<string, array<int, string>> Adresse => doppelte Elemente.
	 */
	public static function duplicates( $result ) {
		$out = array();
		foreach ( (array) ( $result['pages'] ?? array() ) as $page ) {
			if ( ! empty( $page['duplicates'] ) ) {
				$out[ (string) $page['url'] ] = (array) $page['duplicates'];
			}
		}

		return $out;
	}

	/**
	 * Ballast im <head> der Startseite. Reine Logik.
	 *
	 * @param array|null $result Ergebnis.
	 * @return array<int, string>
	 */
	public static function extras( $result ) {
		$first = $result['pages'][0] ?? array();

		return (array) ( $first['extras'] ?? array() );
	}
}
