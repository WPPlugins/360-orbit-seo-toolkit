<?php

/**
 * Silben zaehlen, heuristisch (SPEC-seo-toolkit-analysis.md, Abschnitt 5).
 * Reine Logik, keine Silbentrennungs-Bibliothek.
 *
 * - Deutsch: Vokalgruppen; die Diphthonge ei, ai, ie, au, eu, aeu und
 *   Doppelvokale (aa, ee, oo) zaehlen je als eine Silbe.
 * - Englisch: Vokalgruppen (y als Vokal), stummes -e am Ende abgezogen
 *   (nicht bei -le nach Konsonant), -es/-ed nach den meisten Konsonanten
 *   stumm; mindestens eine Silbe.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Syllables {

	/**
	 * @param string $word     Wort.
	 * @param string $language de oder en.
	 * @return int Mindestens 1 bei Woertern mit Buchstaben.
	 */
	public static function count( $word, $language = 'de' ) {
		$word = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $word, 'UTF-8' ) : strtolower( (string) $word );
		$word = (string) preg_replace( '/[^\p{L}]/u', '', $word );
		if ( '' === $word ) {
			return 0;
		}

		return 'en' === $language ? self::english( $word ) : self::german( $word );
	}

	/**
	 * @param string $word Wort (klein).
	 * @return int
	 */
	private static function german( $word ) {
		$count = (int) preg_match_all( '/äu|ei|ai|ey|ie|au|eu|aa|ee|oo|[aeiouyäöü]/u', $word );

		return max( 1, $count );
	}

	/**
	 * @param string $word Wort (klein).
	 * @return int
	 */
	private static function english( $word ) {
		if ( strlen( $word ) <= 3 ) {
			return 1;
		}
		$base = $word;
		// Stumme Endungen: -es, -ed (nicht nach t/d bzw. s/x/z/ch/sh), stummes -e (nicht -le nach Konsonant).
		if ( preg_match( '/[^aeiouy]ed$/', $base ) && ! preg_match( '/[td]ed$/', $base ) ) {
			$base = substr( $base, 0, -2 );
		} elseif ( preg_match( '/[^aeiouy]es$/', $base ) && ! preg_match( '/(s|x|z|ch|sh|ce|ge)es$/', $base ) ) {
			$base = substr( $base, 0, -2 );
		} elseif ( preg_match( '/[^aeiouy]e$/', $base ) && ! preg_match( '/[^aeiouy]le$/', $base ) ) {
			$base = substr( $base, 0, -1 );
		}
		$count = (int) preg_match_all( '/[aeiouy]+/', $base );
		// Zwei Silben in „ia“ und „io“ (radio, piano), nicht in -tion, -sion, -cial; „eo“ nicht (people).
		$count += (int) preg_match_all( '/(?<![cts])(ia|io)/', $base );

		return max( 1, $count );
	}
}
