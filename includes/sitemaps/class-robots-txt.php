<?php

/**
 * Virtuelle robots.txt (SPEC-seo-toolkit-sitemaps.md, Abschnitt 5).
 *
 * - Ergaenzt die Ausgabe des Kerns (Filter `robots_txt`, Prioritaet 10) um
 *   eigene Zeilen aus dem Textfeld, Sperren fuer KI-Crawler und die
 *   `Sitemap:`-Zeile. Die Zeilen des Kerns bleiben.
 * - Staging Guard ersetzt mit Prioritaet 99 den ganzen Text durch seine
 *   Sperre. Abweichung von Abschnitt 5 (entschieden in T17, 25.11.2026):
 *   Mit Prioritaet 999 wird danach nur die `Sitemap:`-Zeile wieder angehaengt,
 *   wenn sie fehlt; die Sperre bleibt unangetastet (Erfolgskriterium 4).
 * - Eine echte Datei `robots.txt` liefert der Webserver selbst aus; das
 *   Plugin erkennt sie und schreibt sie nie.
 *
 * check(), extend() und crawler_lines() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Robots_Txt {

	/** KI-Crawler, die einzeln gesperrt werden koennen (Standard: alle erlaubt). */
	const AI_CRAWLERS = array( 'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'PerplexityBot', 'CCBot', 'Bytespider', 'Applebot-Extended', 'meta-externalagent' );

	/** Bekannte Anweisungen (klein geschrieben => Schreibweise in der Ausgabe). */
	const DIRECTIVES = array(
		'user-agent'  => 'User-agent',
		'allow'       => 'Allow',
		'disallow'    => 'Disallow',
		'crawl-delay' => 'Crawl-delay',
		'sitemap'     => 'Sitemap',
	);

	/** Hoechstlaenge des Textfelds. */
	const MAX_LENGTH = 5000;

	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 10, 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'ensure_sitemap' ), 999, 2 );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Prueft das Textfeld Zeile fuer Zeile. Reine Logik.
	 *
	 * @param string $text Eigene Zeilen.
	 * @return array{lines: array<int, string>, issues: array<int, array{line: int, code: string, text: string}>}
	 *         `lines`: gueltige Zeilen in einheitlicher Schreibweise (Kommentare und Leerzeilen bleiben);
	 *         `issues`: `unknown` (Zeile wird nicht ausgegeben), `no_agent` (Regel ohne User-agent davor),
	 *         `block_all` (Disallow: / fuer *), `crawl_delay` (keine Zahl).
	 */
	public static function check( $text ) {
		$out    = array(
			'lines'  => array(),
			'issues' => array(),
		);
		$agents = array();
		$fresh  = false;
		foreach ( preg_split( '/\R/', (string) $text ) ?: array() as $index => $raw ) {
			$number = $index + 1;
			$line   = trim( $raw );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				$out['lines'][] = $line;
				continue;
			}
			if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $match ) || ! isset( self::DIRECTIVES[ strtolower( $match[1] ) ] ) ) {
				$out['issues'][] = array(
					'line' => $number,
					'code' => 'unknown',
					'text' => $line,
				);
				continue;
			}
			$key   = strtolower( $match[1] );
			$value = trim( $match[2] );
			if ( 'user-agent' === $key ) {
				$agents = $fresh ? array_merge( $agents, array( $value ) ) : array( $value );
				$fresh  = true;
			} elseif ( 'sitemap' !== $key ) {
				$fresh = false;
				if ( ! $agents ) {
					$out['issues'][] = array(
						'line' => $number,
						'code' => 'no_agent',
						'text' => $line,
					);
				}
				if ( 'disallow' === $key && '/' === $value && in_array( '*', $agents, true ) ) {
					$out['issues'][] = array(
						'line' => $number,
						'code' => 'block_all',
						'text' => $line,
					);
				}
				if ( 'crawl-delay' === $key && ! is_numeric( $value ) ) {
					$out['issues'][] = array(
						'line' => $number,
						'code' => 'crawl_delay',
						'text' => $line,
					);
				}
			}
			$out['lines'][] = self::DIRECTIVES[ $key ] . ': ' . $value;
		}
		// Leerzeilen am Rand entfernen.
		while ( $out['lines'] && '' === end( $out['lines'] ) ) {
			array_pop( $out['lines'] );
		}
		while ( $out['lines'] && '' === reset( $out['lines'] ) ) {
			array_shift( $out['lines'] );
		}

		return $out;
	}

	/**
	 * Sperren fuer KI-Crawler. Reine Logik.
	 *
	 * @param array<string, bool> $blocked Crawler => gesperrt.
	 * @return array<int, string> Zeilen (Gruppen durch Leerzeile getrennt).
	 */
	public static function crawler_lines( array $blocked ) {
		$lines = array();
		foreach ( self::AI_CRAWLERS as $bot ) {
			if ( ! empty( $blocked[ $bot ] ) ) {
				$lines[] = 'User-agent: ' . $bot;
			}
		}
		if ( $lines ) {
			$lines[] = 'Disallow: /';
		}

		return $lines;
	}

	/**
	 * Haengt eigene Zeilen, KI-Sperren und die Sitemap an die Ausgabe des Kerns. Reine Logik.
	 *
	 * @param string              $output  Bisherige Ausgabe.
	 * @param string              $text    Eigene Zeilen (Textfeld).
	 * @param array<string, bool> $blocked KI-Crawler => gesperrt.
	 * @param string              $sitemap Adresse des Sitemap-Index oder leer.
	 * @return string
	 */
	public static function extend( $output, $text, array $blocked, $sitemap ) {
		$output = rtrim( (string) $output, "\r\n" );
		$groups = array();
		$own    = self::check( $text )['lines'];
		if ( $own ) {
			$groups[] = implode( "\n", $own );
		}
		$bots = self::crawler_lines( $blocked );
		if ( $bots ) {
			$groups[] = implode( "\n", $bots );
		}
		if ( '' !== $sitemap && ! self::has_sitemap( $output, $sitemap ) ) {
			$groups[] = 'Sitemap: ' . $sitemap;
		}
		foreach ( $groups as $group ) {
			$output .= ( '' === $output ? '' : "\n\n" ) . $group;
		}

		return $output . "\n";
	}

	/**
	 * @param string $output  robots.txt.
	 * @param string $sitemap Adresse.
	 * @return bool Die Zeile `Sitemap: <Adresse>` steht schon darin.
	 */
	public static function has_sitemap( $output, $sitemap ) {
		return 1 === preg_match( '/^\s*sitemap\s*:\s*' . preg_quote( (string) $sitemap, '/' ) . '\s*$/mi', (string) $output );
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	/**
	 * @param string $output Ausgabe des Kerns.
	 * @param bool   $public Website oeffentlich.
	 * @return string
	 */
	public static function filter( $output, $public ) {
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps' );

		return self::extend( $output, (string) ( $settings['robots_lines'] ?? '' ), (array) ( $settings['ai_crawlers'] ?? array() ), Wp360_Seo_Toolkit_Sitemaps::index_url() );
	}

	/**
	 * Nach Staging Guard (99): nur die Sitemap-Zeile wieder anhaengen.
	 *
	 * @param string $output Ausgabe.
	 * @param bool   $public Website oeffentlich.
	 * @return string
	 */
	public static function ensure_sitemap( $output, $public ) {
		$sitemap = Wp360_Seo_Toolkit_Sitemaps::index_url();
		if ( self::has_sitemap( $output, $sitemap ) ) {
			return $output;
		}

		return rtrim( (string) $output, "\r\n" ) . "\n\nSitemap: " . $sitemap . "\n";
	}

	/**
	 * Ergebnis der virtuellen robots.txt, wie WordPress sie ausliefert (fuer die Vorschau).
	 *
	 * @return string
	 */
	public static function preview() {
		$output  = "User-agent: *\n";
		$output .= 'Disallow: ' . wp_parse_url( admin_url(), PHP_URL_PATH ) . "\n";
		$output .= 'Allow: ' . wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH ) . "\n";

		/** Dieselbe Kette wie do_robots() im Kern. */
		return (string) apply_filters( 'robots_txt', $output, (bool) get_option( 'blog_public' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter des Kerns.
	}

	/**
	 * Echte Datei im Wurzelverzeichnis der Website.
	 *
	 * @param string $name Dateiname (robots.txt, llms.txt).
	 * @return string Pfad oder leer.
	 */
	public static function real_file( $name ) {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path = trailingslashit( get_home_path() ) . $name;

		return is_file( $path ) ? $path : '';
	}
}
