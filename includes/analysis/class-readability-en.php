<?php

/**
 * Lesbarkeit Englisch (SPEC-seo-toolkit-analysis.md, Abschnitt 4). Reine Logik.
 *
 * - Flesch Reading Ease: 206,835 − 1,015·(Woerter je Satz) − 84,6·(Silben je Wort); gut ab 60.
 * - Passiv: Form von „be“ plus Partizip (-ed oder unregelmaessig) im selben Satz; hoechstens 10 %.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Readability_En {

	const PASSIVE_LIMIT = 10;

	const BE = array( 'am', 'is', 'are', 'was', 'were', 'be', 'been', 'being', "isn't", "aren't", "wasn't", "weren't" );

	const IRREGULAR = array( 'made', 'done', 'given', 'taken', 'seen', 'written', 'known', 'shown', 'built', 'sent', 'kept', 'held', 'found', 'told', 'paid', 'sold', 'brought', 'bought', 'thought', 'set', 'put', 'cut', 'read', 'left', 'lost', 'met', 'won', 'chosen', 'driven', 'eaten', 'fallen', 'forgotten', 'hidden', 'spoken', 'stolen', 'broken', 'frozen', 'grown', 'thrown', 'drawn', 'worn', 'torn', 'born', 'begun', 'run', 'sung', 'drunk', 'hung', 'led', 'fed', 'spent', 'lent', 'bent', 'meant', 'heard', 'said', 'laid', 'understood', 'stood', 'struck', 'taught', 'caught', 'fought', 'sought' );

	const TRANSITIONS = array( 'also', 'however', 'therefore', 'because', 'then', 'finally', 'first', 'second', 'third', 'for example', 'for instance', 'in addition', 'moreover', 'furthermore', 'besides', 'although', 'but', 'thus', 'hence', 'meanwhile', 'afterwards', 'later', 'next', 'as a result', 'in fact', 'instead', 'otherwise', 'similarly', 'likewise', 'consequently', 'in short', 'overall', 'especially', 'above all', 'that way', 'this way', 'so', 'too', 'as well', 'even though', 'unless', 'while', 'whereas', 'in conclusion' );

	/**
	 * @param array $stats   Kennzahlen.
	 * @param array $options Optionen.
	 * @return array<int, array{id: string, status: string, data: array}>
	 */
	public static function formula_checks( array $stats, array $options ) {
		$flesch = self::flesch( $stats );

		return array(
			array(
				'id'     => 'formula',
				'status' => $flesch >= 60 ? 'good' : ( $flesch >= 50 ? 'improve' : 'problem' ),
				'data'   => array(
					'name'   => 'flesch',
					'value'  => $flesch,
					'target' => 60,
				),
			),
		);
	}

	/**
	 * @param array $stats Kennzahlen.
	 * @return float
	 */
	public static function flesch( array $stats ) {
		return round( 206.835 - 1.015 * $stats['words_per_sentence'] - 84.6 * $stats['syllables_per_word'], 1 );
	}

	/**
	 * @param string $sentence Satz.
	 * @return bool
	 */
	public static function is_passive( $sentence ) {
		$words = preg_split( '/[^\p{L}\']+/u', strtolower( (string) $sentence ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $words as $index => $word ) {
			if ( ! in_array( $word, self::BE, true ) ) {
				continue;
			}
			// Partizip in den naechsten drei Woertern (Adverbien wie „not“, „often“ dazwischen).
			foreach ( array_slice( (array) $words, $index + 1, 3 ) as $next ) {
				if ( in_array( $next, self::IRREGULAR, true ) || ( strlen( $next ) > 4 && 'ed' === substr( $next, -2 ) && ! in_array( $next, array( 'need', 'feed', 'seed', 'speed', 'indeed', 'bed', 'red' ), true ) ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
