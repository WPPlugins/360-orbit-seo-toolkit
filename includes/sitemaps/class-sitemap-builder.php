<?php

/**
 * XML der Sitemaps (SPEC-seo-toolkit-sitemaps.md, Abschnitte 3 und 4). Reine Logik.
 *
 * - Adressen: nur Zeichen ausserhalb von ASCII werden prozent-kodiert (Slugs
 *   von WordPress sind schon kodiert und werden nicht doppelt kodiert), danach
 *   XML-escaped.
 * - Kein `changefreq`/`priority` (Google wertet beides nicht aus).
 * - Aufteilen per Keyset: Teil n beginnt nach der letzten ID von Teil n-1.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemap_Builder {

	const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

	const IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';

	/** Hoechstens so viele Bilder je Adresse. */
	const MAX_IMAGES = 50;

	/**
	 * @param string $url Adresse.
	 * @return string Fuer <loc>: Nicht-ASCII prozent-kodiert, XML-escaped.
	 */
	public static function loc( $url ) {
		$url = (string) preg_replace_callback(
			'/[^\x00-\x7F]+/',
			static function ( $match ) {
				return rawurlencode( $match[0] );
			},
			trim( (string) $url )
		);
		$url = str_replace( ' ', '%20', $url );

		return htmlspecialchars( $url, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * @param string $gmt Datum in GMT (Y-m-d H:i:s).
	 * @return string W3C-Datum oder leer.
	 */
	public static function lastmod( $gmt ) {
		$gmt = trim( (string) $gmt );
		if ( '' === $gmt || 0 === strpos( $gmt, '0000-00-00' ) ) {
			return '';
		}
		$time = strtotime( $gmt . ' UTC' );

		return false === $time ? '' : gmdate( 'Y-m-d\TH:i:s+00:00', $time );
	}

	/**
	 * Juengstes Datum.
	 *
	 * @param array<int, string> $dates Daten in GMT.
	 * @return string
	 */
	public static function newest( array $dates ) {
		$newest = '';
		foreach ( $dates as $date ) {
			$date = (string) $date;
			if ( '' !== $date && 0 !== strpos( $date, '0000-00-00' ) && $date > $newest ) {
				$newest = $date;
			}
		}

		return $newest;
	}

	/**
	 * Startwerte fuer das Blaettern per Keyset.
	 *
	 * @param array<int, int> $ids  Aufsteigend sortierte IDs nach allen Ausschluessen.
	 * @param int             $size Eintraege je Teil-Sitemap.
	 * @return array<int, int> Teil (ab 1) => Start-ID (Eintraege mit ID > Start).
	 */
	public static function boundaries( array $ids, $size ) {
		$size   = max( 1, (int) $size );
		$ids    = array_values( $ids );
		$starts = array();
		for ( $i = 0, $page = 1; $i < count( $ids ); $i += $size, $page++ ) {
			$starts[ $page ] = 0 === $i ? 0 : (int) $ids[ $i - 1 ];
		}

		return $starts;
	}

	/**
	 * @param string $xsl Adresse des Stylesheets oder leer.
	 * @return string Kopf des Dokuments.
	 */
	private static function head( $xsl ) {
		$head = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		if ( '' !== $xsl ) {
			$head .= '<?xml-stylesheet type="text/xsl" href="' . htmlspecialchars( $xsl, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '"?>' . "\n";
		}

		return $head;
	}

	/**
	 * Index der Teil-Sitemaps.
	 *
	 * @param array<int, array{loc: string, lastmod?: string}> $items Teil-Sitemaps.
	 * @param string                                          $xsl   Stylesheet.
	 * @return string
	 */
	public static function index( array $items, $xsl = '' ) {
		$xml = self::head( $xsl ) . '<sitemapindex xmlns="' . self::NS . '">' . "\n";
		foreach ( $items as $item ) {
			$xml .= "\t<sitemap>\n\t\t<loc>" . self::loc( $item['loc'] ) . "</loc>\n";
			$lastmod = self::lastmod( $item['lastmod'] ?? '' );
			if ( '' !== $lastmod ) {
				$xml .= "\t\t<lastmod>" . $lastmod . "</lastmod>\n";
			}
			$xml .= "\t</sitemap>\n";
		}

		return $xml . "</sitemapindex>\n";
	}

	/**
	 * Teil-Sitemap.
	 *
	 * @param array<int, array{loc: string, lastmod?: string, images?: array<int, string>, extra?: string}> $items      Eintraege; `extra` ist fertiges, escaptes XML (z. B. news:news).
	 * @param string                                                                                         $xsl        Stylesheet.
	 * @param array<string, string>                                                                          $namespaces Weitere Namensraeume (Praefix => URI).
	 * @return string
	 */
	public static function urlset( array $items, $xsl = '', array $namespaces = array() ) {
		$extra = '';
		foreach ( $namespaces as $prefix => $uri ) {
			if ( 1 === preg_match( '/^[a-z]+$/', (string) $prefix ) && 'image' !== $prefix ) {
				$extra .= ' xmlns:' . $prefix . '="' . htmlspecialchars( (string) $uri, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '"';
			}
		}
		$xml = self::head( $xsl ) . '<urlset xmlns="' . self::NS . '" xmlns:image="' . self::IMAGE_NS . '"' . $extra . '>' . "\n";
		foreach ( $items as $item ) {
			$xml    .= "\t<url>\n\t\t<loc>" . self::loc( $item['loc'] ) . "</loc>\n";
			$lastmod = self::lastmod( $item['lastmod'] ?? '' );
			if ( '' !== $lastmod ) {
				$xml .= "\t\t<lastmod>" . $lastmod . "</lastmod>\n";
			}
			foreach ( array_slice( array_values( array_unique( (array) ( $item['images'] ?? array() ) ) ), 0, self::MAX_IMAGES ) as $image ) {
				$xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . self::loc( $image ) . "</image:loc>\n\t\t</image:image>\n";
			}
			$xml .= (string) ( $item['extra'] ?? '' );
			$xml .= "\t</url>\n";
		}

		return $xml . "</urlset>\n";
	}
}
