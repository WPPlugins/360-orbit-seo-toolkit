<?php

/**
 * Platzhalter- und Regex-Regeln (Free seit 1.0.2) (SPEC-seo-toolkit-redirects.md, Abschnitte 2
 * und 3, Erfolgskriterium 8). Reine Logik.
 *
 * - Platzhalter (match_type `prefix`): Quelle `/alt` trifft `/alt` und alles
 *   darunter; `$1` ist der Rest ohne fuehrenden Schraegstrich.
 * - Regex (match_type `regex`): Ausdruck ohne Begrenzer. Geprueft wird gegen den
 *   normalisierten Pfad mit fuehrendem Schraegstrich, dann ohne (Rank Math,
 *   Yoast, Slim SEO schreiben ohne) und mit Schraegstrich am Ende. So greifen
 *   importierte Regeln aller Plugins ohne Umschreiben.
 * - Laufzeitgrenze 20 ms fuer alle Regeln zusammen; pcre.backtrack_limit wird
 *   je Abgleich gesenkt (gilt auch fuer JIT als match_limit), ein Fehler
 *   ueberspringt die Regel fuer den Rest des Aufrufs und wird gemeldet.
 * - Ziel mit `$1` … `$9` bzw. `${1}`; ein Ziel, das wieder auf die Anfrage
 *   zeigt, wird uebersprungen (keine Schleife).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirect_Patterns {

	/** Hoechstens so viele Platzhalter-/Regex-Regeln. */
	const MAX = 200;

	/** Laufzeitgrenze fuer alle Regeln zusammen (Sekunden). */
	const BUDGET = 0.02;

	/** Gesenkte Grenze je Abgleich (Standard von PHP: 1.000.000). */
	const BACKTRACK = 100000;

	/** Art einer Regel. */
	const TYPES = array( 'prefix', 'regex' );

	/**
	 * Vollstaendiger Ausdruck mit Begrenzer.
	 *
	 * @param string $type           prefix oder regex.
	 * @param string $source         Quelle (prefix: normalisierter Pfad; regex: Ausdruck).
	 * @param bool   $case_sensitive Gross-/Kleinschreibung beachten.
	 * @return string Leer, wenn ungueltig.
	 */
	public static function compile( $type, $source, $case_sensitive = false ) {
		$source = (string) $source;
		if ( 'prefix' === $type ) {
			$path  = '/' . trim( $source, '/' );
			$regex = '#^' . preg_quote( '/' === $path ? '' : $path, '#' ) . '(?:/(.*))?$#u';
		} elseif ( 'regex' === $type && '' !== trim( $source ) ) {
			$regex = '#' . str_replace( '#', '\#', $source ) . '#u';
		} else {
			return '';
		}
		$regex .= $case_sensitive ? '' : 'i';

		return self::valid( $regex ) ? $regex : '';
	}

	/**
	 * @param string $regex Ausdruck mit Begrenzer.
	 * @return bool Laesst sich uebersetzen.
	 */
	public static function valid( $regex ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- ungueltige Ausdruecke duerfen nicht warnen.
		return false !== @preg_match( (string) $regex, '' );
	}

	/**
	 * Pfade, gegen die geprueft wird.
	 *
	 * @param string $path Normalisierter Pfad.
	 * @return array<int, string>
	 */
	public static function subjects( $path ) {
		$path = (string) $path;
		if ( '/' === $path ) {
			return array( '/', '' );
		}

		return array( $path, ltrim( $path, '/' ), $path . '/' );
	}

	/**
	 * Ein Ausdruck gegen einen Pfad, mit gesenkter Backtracking-Grenze.
	 *
	 * @param string $regex   Ausdruck.
	 * @param string $path    Normalisierter Pfad.
	 * @param array  $matches Treffer (Ausgabe).
	 * @return bool|null true Treffer, false keiner, null Fehler (Grenze, ungueltig).
	 */
	public static function test( $regex, $path, &$matches = array() ) {
		$limit = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', (string) self::BACKTRACK ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- nur fuer diesen Abgleich, danach zurueck.
		$result = false;
		foreach ( self::subjects( $path ) as $subject ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fehler werden ueber den Rueckgabewert behandelt.
			$found = @preg_match( (string) $regex, $subject, $matches );
			if ( false === $found || PREG_NO_ERROR !== preg_last_error() ) {
				$result = null;
				break;
			}
			if ( 1 === $found ) {
				$result = true;
				break;
			}
		}
		ini_set( 'pcre.backtrack_limit', false === $limit ? '1000000' : (string) $limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Rueckstellen.
		if ( true !== $result ) {
			$matches = array();
		}

		return $result;
	}

	/**
	 * Ziel mit eingesetzten Treffern.
	 *
	 * @param string $target  Ziel mit $1 … $9.
	 * @param array  $matches Treffer.
	 * @return string
	 */
	public static function target( $target, array $matches ) {
		$out = (string) preg_replace_callback(
			'/\$(?:\{(\d)\}|(\d))/',
			static function ( $m ) use ( $matches ) {
				$index = (int) ( '' !== $m[1] ? $m[1] : $m[2] );
				return isset( $matches[ $index ] ) ? (string) $matches[ $index ] : '';
			},
			(string) $target
		);
		// Interner Pfad: doppelte Schraegstriche (z. B. /neu/ + /x) zusammenziehen, Schema bleibt.
		if ( 0 === strpos( $out, '/' ) ) {
			$parts    = explode( '?', $out, 2 );
			$parts[0] = (string) preg_replace( '#/{2,}#', '/', $parts[0] );
			$out      = implode( '?', $parts );
		}

		return $out;
	}

	/**
	 * Erste passende Regel in fester Reihenfolge, innerhalb der Laufzeitgrenze.
	 *
	 * @param array<int, array> $rules Regeln mit id, regex, target_type, target, status_code, keep_query.
	 * @param string            $path  Normalisierter Pfad der Anfrage.
	 * @param float             $budget Laufzeitgrenze in Sekunden.
	 * @return array{rule: array|null, failed: array<int, int>, stopped: bool} failed = IDs mit Fehler; stopped = Grenze erreicht.
	 */
	public static function find( array $rules, $path, $budget = self::BUDGET ) {
		$out   = array(
			'rule'    => null,
			'failed'  => array(),
			'stopped' => false,
		);
		// Kaputtes UTF-8 im Pfad liesse jeden Ausdruck (Flag u) fehlschlagen: dann keine Muster, nichts markieren.
		if ( 1 !== preg_match( '//u', (string) $path ) ) {
			return $out;
		}
		$start = microtime( true );
		foreach ( $rules as $rule ) {
			if ( microtime( true ) - $start > $budget ) {
				$out['stopped'] = true;
				break;
			}
			$before  = microtime( true );
			$matches = array();
			$found   = self::test( (string) $rule['regex'], $path, $matches );
			// Ein einzelner Ausdruck, der die ganze Grenze verbraucht, gilt als fehlgeschlagen.
			if ( null === $found || microtime( true ) - $before > $budget ) {
				$out['failed'][] = (int) $rule['id'];
				continue;
			}
			if ( ! $found ) {
				continue;
			}
			$target = 'none' === ( $rule['target_type'] ?? '' ) ? '' : self::target( (string) $rule['target'], $matches );
			if ( '' !== $target && 0 === strpos( $target, '/' ) && self::same_path( $target, $path ) ) {
				continue;
			}
			$rule['target'] = $target;
			$out['rule']    = $rule;
			break;
		}

		return $out;
	}

	/**
	 * @param string $target Internes Ziel.
	 * @param string $path   Normalisierter Pfad.
	 * @return bool Ziel zeigt auf denselben Pfad.
	 */
	private static function same_path( $target, $path ) {
		$lower = function_exists( 'mb_strtolower' ) ? 'mb_strtolower' : 'strtolower';

		return $lower( Wp360_Seo_Toolkit_Redirect_Matcher::normalize( explode( '?', (string) $target, 2 )[0] ) ) === $lower( (string) $path );
	}

	/**
	 * Wuerde das Ziel selbst wieder getroffen (Schleife wie ^/(.*)$ → /neu/$1)?
	 *
	 * @param string $regex  Ausdruck.
	 * @param string $target Ziel mit $1 ….
	 * @return bool
	 */
	public static function loops( $regex, $target ) {
		if ( 0 !== strpos( (string) $target, '/' ) ) {
			return false;
		}
		$sample = self::target( (string) preg_replace( '/\$(?:\{\d\}|\d)/', 'wp360-loop-probe', (string) $target ), array() );
		$path   = Wp360_Seo_Toolkit_Redirect_Matcher::normalize( explode( '?', $sample, 2 )[0] );

		return true === self::test( $regex, $path );
	}

	/**
	 * Neigt der Ausdruck zu katastrophalem Backtracking (Warnung beim Speichern)?
	 *
	 * @param string $regex Ausdruck.
	 * @return bool
	 */
	public static function risky( $regex ) {
		// Verschachtelte Wiederholung wie (a+)+ oder (\w*)* ist das typische Muster.
		if ( preg_match( '/\((?:[^()\\\\]|\\\\.)*[+*](?:[^()\\\\]|\\\\.)*\)[+*{]/', (string) $regex ) ) {
			return true;
		}
		foreach ( array( '/' . str_repeat( 'a', 40 ) . '!', '/' . str_repeat( 'a/', 30 ) . '!', '/' . str_repeat( '1', 40 ) . 'x', '/' . str_repeat( 'a-', 25 ) . '!' ) as $sample ) {
			$start = microtime( true );
			if ( null === self::test( $regex, $sample ) || microtime( true ) - $start > 0.005 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Trifft der Ausdruck welche Pfade (Vorschau beim Speichern)?
	 *
	 * @param string             $regex  Ausdruck.
	 * @param string             $target Ziel.
	 * @param array<int, string> $paths  Pfade (z. B. aus dem 404-Monitor).
	 * @param int                $limit  Hoechstens so viele Beispiele.
	 * @return array{count: int, examples: array<int, array{path: string, target: string}>}
	 */
	public static function preview( $regex, $target, array $paths, $limit = 10 ) {
		$out   = array(
			'count'    => 0,
			'examples' => array(),
		);
		$start = microtime( true );
		foreach ( $paths as $path ) {
			if ( microtime( true ) - $start > 0.5 ) {
				break;
			}
			$matches = array();
			if ( true !== self::test( $regex, (string) $path, $matches ) ) {
				continue;
			}
			++$out['count'];
			if ( count( $out['examples'] ) < $limit ) {
				$out['examples'][] = array(
					'path'   => (string) $path,
					'target' => self::target( (string) $target, $matches ),
				);
			}
		}

		return $out;
	}
}
