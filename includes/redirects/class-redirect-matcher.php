<?php

/**
 * Abgleich der Weiterleitungen (SPEC-seo-toolkit-redirects.md, Abschnitt 3). Reine Logik.
 *
 * - Normalisierung: Pfad relativ zur Website (Unterordner), Prozent-Kodierung
 *   dekodiert, Unicode vereinheitlicht (NFC), doppelte Schraegstriche
 *   zusammengezogen, Schraegstrich am Ende ignoriert. Gross-/Kleinschreibung
 *   ignoriert, ausser die Regel verlangt sie.
 * - Index ueber den Hash des klein geschriebenen Pfads ohne Query; Regeln
 *   mit Query oder Gross-/Kleinschreibung werden danach in PHP verglichen.
 * - Query einer Regel: ihre Parameter muessen in der Anfrage vorkommen
 *   (weitere Parameter der Anfrage sind erlaubt, Reihenfolge egal;
 *   entschieden in T21, 25.11.2026).
 * - Reihenfolge mehrerer Kandidaten: mit Query vor ohne, Gross-/Kleinschreibung
 *   beachtend vor ignorierend, dann kleinste ID.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirect_Matcher {

	/** Erlaubte Statuscodes. */
	const CODES = array( 301, 302, 307, 308, 410, 451 );

	/** Codes ohne Ziel. */
	const GONE = array( 410, 451 );

	/** Pfade, die nie umgeleitet werden (Anfang des Pfads, klein geschrieben). */
	const RESERVED_PREFIXES = array( '/wp-admin', '/wp-login.php', '/wp-json', '/wp-cron.php', '/xmlrpc.php', '/robots.txt' );

	/**
	 * Pfad normalisieren (ohne Query).
	 *
	 * @param string $path      Pfad (dekodiert oder kodiert).
	 * @param string $home_path Pfad der Website (z. B. /blog/ bei Unterordner).
	 * @return string Beginnt mit /, ohne / am Ende (ausser /).
	 */
	public static function normalize( $path, $home_path = '/' ) {
		$path = rawurldecode( (string) $path );
		if ( class_exists( 'Normalizer' ) ) {
			$normal = Normalizer::normalize( $path, Normalizer::FORM_C );
			$path   = is_string( $normal ) ? $normal : $path;
		}
		$path = '/' . ltrim( (string) preg_replace( '#/+#', '/', str_replace( '\\', '/', $path ) ), '/' );
		$home = '/' . trim( rawurldecode( (string) $home_path ), '/' );
		if ( '/' !== $home && ( 0 === stripos( $path . '/', $home . '/' ) ) ) {
			$path = '/' . ltrim( (string) substr( $path, strlen( $home ) ), '/' );
		}
		$path = '/' === $path ? '/' : rtrim( $path, '/' );

		return '' === $path ? '/' : $path;
	}

	/**
	 * Query als sortiertes Array.
	 *
	 * @param string $query Query ohne ?.
	 * @return array<string, string>
	 */
	public static function query( $query ) {
		$out = array();
		parse_str( (string) $query, $out );
		$flat = array();
		foreach ( $out as $key => $value ) {
			$flat[ (string) $key ] = is_array( $value ) ? implode( ',', array_map( 'strval', $value ) ) : (string) $value;
		}
		ksort( $flat );

		return $flat;
	}

	/**
	 * Eingabe (Pfad oder Adresse der eigenen Website) in Pfad und Query zerlegen.
	 *
	 * @param string $input Eingabe.
	 * @param string $home  Startadresse der Website.
	 * @return array{path: string, query: array<string, string>}|null null bei fremder Domain oder leer.
	 */
	public static function parse_source( $input, $home ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return null;
		}
		$home_parts = parse_url( (string) $home ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
		if ( preg_match( '#^(https?:)?//#i', $input ) ) {
			$parts = parse_url( $input ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
			if ( ! is_array( $parts ) || strtolower( (string) ( $parts['host'] ?? '' ) ) !== strtolower( (string) ( $home_parts['host'] ?? '' ) ) ) {
				return null;
			}
		} else {
			$parts = parse_url( '/' . ltrim( $input, '/' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
			if ( ! is_array( $parts ) ) {
				return null;
			}
		}

		return array(
			'path'  => self::normalize( (string) ( $parts['path'] ?? '/' ), (string) ( $home_parts['path'] ?? '/' ) ),
			'query' => self::query( (string) ( $parts['query'] ?? '' ) ),
		);
	}

	/**
	 * Gespeicherte Quelle: Pfad plus sortierte Query.
	 *
	 * @param string                $path  Normalisierter Pfad.
	 * @param array<string, string> $query Query.
	 * @return string
	 */
	public static function source_string( $path, array $query ) {
		ksort( $query );

		return $query ? $path . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : $path;
	}

	/**
	 * Index-Schluessel: Hash des klein geschriebenen Pfads ohne Query.
	 *
	 * @param string $path Normalisierter Pfad.
	 * @return string
	 */
	public static function key( $path ) {
		return md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $path, 'UTF-8' ) : strtolower( (string) $path ) );
	}

	/**
	 * @param array<string, string> $rule    Query der Regel.
	 * @param array<string, string> $request Query der Anfrage.
	 * @return bool Alle Parameter der Regel stehen mit gleichem Wert in der Anfrage.
	 */
	public static function query_matches( array $rule, array $request ) {
		foreach ( $rule as $key => $value ) {
			if ( ! array_key_exists( $key, $request ) || (string) $request[ $key ] !== (string) $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Passende Regel unter den Kandidaten (gleicher Index-Schluessel).
	 *
	 * @param array<int, array>     $rules Zeilen mit id, source, case_sensitive, enabled.
	 * @param string                $path  Normalisierter Pfad der Anfrage.
	 * @param array<string, string> $query Query der Anfrage.
	 * @return array|null
	 */
	public static function pick( array $rules, $path, array $query ) {
		$lower = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';
		$hits  = array();
		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			$parts       = explode( '?', (string) $rule['source'], 2 );
			$rule_path   = $parts[0];
			$rule_query  = self::query( $parts[1] ?? '' );
			$same        = ! empty( $rule['case_sensitive'] ) ? $rule_path === $path : $lower( $rule_path ) === $lower( $path );
			if ( $same && self::query_matches( $rule_query, $query ) ) {
				$rule['_rank'] = array( $rule_query ? 0 : 1, ! empty( $rule['case_sensitive'] ) ? 0 : 1, (int) $rule['id'] );
				$hits[]        = $rule;
			}
		}
		if ( ! $hits ) {
			return null;
		}
		usort(
			$hits,
			static function ( $a, $b ) {
				return $a['_rank'] <=> $b['_rank'];
			}
		);
		unset( $hits[0]['_rank'] );

		return $hits[0];
	}

	/**
	 * Darf dieser Pfad nie umgeleitet werden (Backend, Login, REST, Sitemaps, Kurzlinks …)?
	 *
	 * @param string             $path     Normalisierter Pfad.
	 * @param array<int, string> $prefixes Weitere Anfaenge (z. B. /shortlinks).
	 * @param array<int, string> $patterns Regulaere Ausdruecke ohne fuehrenden / (Rewrite-Regeln der Sitemaps).
	 * @return bool
	 */
	public static function reserved( $path, array $prefixes = array(), array $patterns = array() ) {
		$lower = strtolower( (string) $path );
		foreach ( array_merge( self::RESERVED_PREFIXES, $prefixes ) as $prefix ) {
			$prefix = '/' . trim( strtolower( (string) $prefix ), '/' );
			if ( '/' !== $prefix && ( $lower === $prefix || 0 === strpos( $lower, $prefix . '/' ) ) ) {
				return true;
			}
		}
		$relative = ltrim( (string) $path, '/' );
		foreach ( $patterns as $pattern ) {
			if ( @preg_match( '#' . str_replace( '#', '\#', (string) $pattern ) . '#i', $relative ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- fremde Ausdruecke duerfen nicht warnen.
				return true;
			}
		}

		return false;
	}

	/**
	 * Zieladresse mit weitergegebener Query.
	 *
	 * @param string                $target     Zieladresse.
	 * @param array<string, string> $query      Query der Anfrage.
	 * @param bool                  $keep_query Query weitergeben.
	 * @return string
	 */
	public static function target_url( $target, array $query, $keep_query ) {
		$target = (string) $target;
		if ( ! $keep_query || ! $query ) {
			return $target;
		}
		$hash = '';
		if ( false !== strpos( $target, '#' ) ) {
			list( $target, $hash ) = explode( '#', $target, 2 );
			$hash                  = '#' . $hash;
		}
		$parts  = explode( '?', $target, 2 );
		$merged = array_merge( $query, self::query( $parts[1] ?? '' ) );

		return $parts[0] . '?' . http_build_query( $merged, '', '&', PHP_QUERY_RFC3986 ) . $hash;
	}

	/**
	 * Pruefung beim Speichern.
	 *
	 * @param array $rule   source_path, target_path (interne Ziele, sonst leer), code.
	 * @param array $others Andere Regeln mit source_path und target_path (normalisiert, ohne die eigene).
	 * @return array{errors: array<int, string>, warnings: array<int, string>} Codes: loop, reverse, code; chain_out, chain_in.
	 */
	public static function check( array $rule, array $others ) {
		$out    = array(
			'errors'   => array(),
			'warnings' => array(),
		);
		$lower  = static function ( $value ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value, 'UTF-8' ) : strtolower( (string) $value );
		};
		$source = $lower( $rule['source_path'] ?? '' );
		$target = $lower( $rule['target_path'] ?? '' );
		if ( ! in_array( (int) ( $rule['code'] ?? 0 ), self::CODES, true ) ) {
			$out['errors'][] = 'code';
		}
		if ( '' !== $target && $target === $source ) {
			$out['errors'][] = 'loop';
		}
		foreach ( $others as $other ) {
			$other_source = $lower( $other['source_path'] ?? '' );
			$other_target = $lower( $other['target_path'] ?? '' );
			if ( '' !== $target && $other_source === $target ) {
				if ( $other_target === $source ) {
					$out['errors'][] = 'reverse';
				} elseif ( ! in_array( 'chain_out', $out['warnings'], true ) ) {
					$out['warnings'][] = 'chain_out';
				}
			}
			if ( '' !== $other_target && $other_target === $source && $other_source !== $target && ! in_array( 'chain_in', $out['warnings'], true ) ) {
				$out['warnings'][] = 'chain_in';
			}
		}
		$out['errors'] = array_values( array_unique( $out['errors'] ) );

		return $out;
	}
}
