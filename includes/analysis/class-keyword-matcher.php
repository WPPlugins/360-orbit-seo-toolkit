<?php

/**
 * Keyword-Erkennung (SPEC-seo-toolkit-analysis.md, Abschnitt 3). Reine Logik.
 *
 * - Gross-/Kleinschreibung egal; Umlaute und ß vereinheitlicht (ä = ae = a,
 *   ß = ss), damit auch Slugs mit „ue“ oder „u“ passen; Satzzeichen und
 *   Bindestriche ignoriert („SEO-Toolkit“ = „SEO Toolkit“).
 * - Wortformen ohne Stemming-Bibliothek: Deutsch -e, -en, -er, -es, -s, -n;
 *   Englisch -s, -es, -ed, -ing.
 * - Mehrwortige Keywords: alle Woerter in beliebiger Reihenfolge innerhalb
 *   eines Satzes; die exakte Reihenfolge wird zusaetzlich gemeldet.
 * - Komposita: ein Wort als Teil eines laengeren („Maschine“ in
 *   „Kaffeemaschine“) zaehlt nur, wenn $compounds wahr ist (Text und Dichte,
 *   nicht Titel, Slug, Beschreibung).
 * - Synonyme zaehlen wie das Keyword (der Aufrufer prueft sie einzeln).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Keyword_Matcher {

	const SUFFIXES = array(
		'de' => array( 'en', 'er', 'es', 'e', 's', 'n' ),
		'en' => array( 'ing', 'es', 'ed', 's' ),
	);

	/** Mindestlaenge eines Wortteils in Komposita. */
	const COMPOUND_MIN = 4;

	/**
	 * Text vereinheitlichen: klein, Umlaute zu Grundvokalen, ß zu ss, nur
	 * Buchstaben, Ziffern und Leerzeichen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		$text = strtr(
			$text,
			array(
				'ä'  => 'a',
				'ö'  => 'o',
				'ü'  => 'u',
				'ß'  => 'ss',
				'ae' => 'a',
				'oe' => 'o',
				'ue' => 'u',
				'é'  => 'e',
				'è'  => 'e',
				'à'  => 'a',
				'ç'  => 'c',
			)
		);
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );

		return trim( $text );
	}

	/**
	 * @param string $text Text.
	 * @return array<int, string> Woerter (vereinheitlicht).
	 */
	public static function words( $text ) {
		$text = self::normalize( $text );

		return '' === $text ? array() : explode( ' ', $text );
	}

	/**
	 * Stamm eines Wortes (eine Endung ab, Mindestlaenge 3).
	 *
	 * @param string $word     Wort (vereinheitlicht).
	 * @param string $language de oder en.
	 * @return string
	 */
	public static function stem( $word, $language = 'de' ) {
		foreach ( self::SUFFIXES[ 'en' === $language ? 'en' : 'de' ] as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $word ) - $len >= 3 && substr( $word, -$len ) === $suffix ) {
				return substr( $word, 0, -$len );
			}
		}

		return $word;
	}

	/**
	 * Wort und alle Staemme nach je einer Endung (Mindestlaenge 3); im
	 * Englischen auch ohne stummes e am Ende („bake“ → „bak“ wie „baking“).
	 *
	 * @param string $word     Wort (vereinheitlicht).
	 * @param string $language Sprache.
	 * @return array<int, string>
	 */
	public static function stems( $word, $language = 'de' ) {
		$out = array( $word );
		foreach ( self::SUFFIXES[ 'en' === $language ? 'en' : 'de' ] as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $word ) - $len >= 3 && substr( $word, -$len ) === $suffix ) {
				$out[] = substr( $word, 0, -$len );
			}
		}
		if ( 'en' === $language && strlen( $word ) >= 4 && 'e' === substr( $word, -1 ) ) {
			$out[] = substr( $word, 0, -1 );
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Passt ein Wort des Textes zu einem Wort des Keywords?
	 *
	 * @param string $token     Wort des Textes.
	 * @param string $word      Wort des Keywords.
	 * @param string $language  Sprache.
	 * @param bool   $compounds Als Wortteil zaehlen.
	 * @return bool
	 */
	public static function word_matches( $token, $word, $language = 'de', $compounds = false ) {
		if ( $token === $word ) {
			return true;
		}
		// Alle moeglichen Staemme beider Woerter vergleichen („recipes“ → recip/recipe, „baking“ → bak = „bake“ ohne stummes e).
		if ( array_intersect( self::stems( $token, $language ), self::stems( $word, $language ) ) ) {
			return true;
		}
		$word_stem = self::stem( $word, $language );
		if ( $compounds && strlen( $word_stem ) >= self::COMPOUND_MIN && strlen( $token ) > strlen( $word_stem ) ) {
			return false !== strpos( $token, $word_stem );
		}

		return false;
	}

	/**
	 * Vorkommen eines Keywords in einem Text, satzweise.
	 *
	 * @param string             $keyword   Keyword.
	 * @param array<int, string> $sentences Saetze.
	 * @param string             $language  Sprache.
	 * @param bool               $compounds Wortteile zaehlen.
	 * @return array{count: int, exact: int, first: int} count: Treffer; exact: davon in genauer Reihenfolge;
	 *         first: Wortposition des ersten Treffers im ganzen Text (-1 = keiner).
	 */
	public static function find( $keyword, array $sentences, $language = 'de', $compounds = false ) {
		$out  = array(
			'count' => 0,
			'exact' => 0,
			'first' => -1,
		);
		$want = self::words( $keyword );
		if ( ! $want ) {
			return $out;
		}
		$offset = 0;
		foreach ( $sentences as $sentence ) {
			$tokens = self::words( $sentence );
			if ( 1 === count( $want ) ) {
				foreach ( $tokens as $index => $token ) {
					if ( self::word_matches( $token, $want[0], $language, $compounds ) ) {
						++$out['count'];
						++$out['exact'];
						if ( $out['first'] < 0 ) {
							$out['first'] = $offset + $index;
						}
					}
				}
			} else {
				$positions = array();
				foreach ( $want as $word ) {
					$found = null;
					foreach ( $tokens as $index => $token ) {
						if ( self::word_matches( $token, $word, $language, $compounds ) ) {
							$found = $index;
							break;
						}
					}
					if ( null === $found ) {
						$positions = null;
						break;
					}
					$positions[] = $found;
				}
				if ( null !== $positions ) {
					++$out['count'];
					if ( self::in_order( $tokens, $want, $language, $compounds ) ) {
						++$out['exact'];
					}
					if ( $out['first'] < 0 ) {
						$out['first'] = $offset + min( $positions );
					}
				}
			}
			$offset += count( $tokens );
		}

		return $out;
	}

	/**
	 * Stehen die Woerter direkt hintereinander in dieser Reihenfolge?
	 *
	 * @param array<int, string> $tokens    Woerter des Satzes.
	 * @param array<int, string> $want      Woerter des Keywords.
	 * @param string             $language  Sprache.
	 * @param bool               $compounds Wortteile zaehlen.
	 * @return bool
	 */
	private static function in_order( array $tokens, array $want, $language, $compounds ) {
		$n = count( $want );
		for ( $i = 0; $i + $n <= count( $tokens ); $i++ ) {
			$ok = true;
			for ( $j = 0; $j < $n; $j++ ) {
				if ( ! self::word_matches( $tokens[ $i + $j ], $want[ $j ], $language, $compounds ) ) {
					$ok = false;
					break;
				}
			}
			if ( $ok ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Steht das Keyword (oder ein Synonym) in einem kurzen Feld (Titel, Slug,
	 * Beschreibung, Ueberschrift, Alt-Text)? Ohne Wortteile.
	 *
	 * @param array<int, string> $keywords Keyword und Synonyme.
	 * @param string             $text     Feld.
	 * @param string             $language Sprache.
	 * @return array{found: bool, position: int} position: Wort, an dem der Treffer beginnt (-1 = keiner).
	 */
	public static function in_field( array $keywords, $text, $language = 'de' ) {
		$best = -1;
		foreach ( $keywords as $keyword ) {
			$hit = self::find( (string) $keyword, array( (string) $text ), $language, false );
			if ( $hit['count'] > 0 && ( $best < 0 || $hit['first'] < $best ) ) {
				$best = $hit['first'];
			}
		}

		return array(
			'found'    => $best >= 0,
			'position' => $best,
		);
	}
}
