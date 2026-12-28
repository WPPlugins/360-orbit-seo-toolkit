<?php

/**
 * Lesbarkeit Deutsch (SPEC-seo-toolkit-analysis.md, Abschnitt 4). Reine Logik.
 *
 * - Wiener Sachtextformel, erste Formel (Bamberger/Vanecek):
 *   0,1935·MS + 0,1672·SL + 0,1297·IW − 0,0327·ES − 0,875
 *   (MS = % Woerter mit drei und mehr Silben, SL = mittlere Satzlaenge,
 *   IW = % Woerter mit mehr als sechs Buchstaben, ES = % einsilbige Woerter).
 *   Ergebnis: Schulstufe; gut bis zum Zielwert (Standard 10).
 * - Flesch nach Amstad: 180 − SL − 58,5·(Silben je Wort); Zweitwert, nicht ampelwirksam.
 * - Passiv: eine Form von „werden“ plus Partizip II im selben Satz; Futur
 *   („wird kommen“) bleibt als bekannter Fehlalarm bestehen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Readability_De {

	/** Hoechstens so viel Prozent Passivsaetze. */
	const PASSIVE_LIMIT = 15;

	/** Formen von „werden“. */
	const WERDEN = array( 'werde', 'wirst', 'wird', 'werden', 'werdet', 'wurde', 'wurdest', 'wurden', 'wurdet', 'wuerde', 'wuerden', 'wuerdest', 'worden', 'geworden' );

	/** Uebergangswoerter (auch Wortgruppen). */
	const TRANSITIONS = array( 'deshalb', 'daher', 'darum', 'deswegen', 'folglich', 'somit', 'also', 'außerdem', 'zudem', 'zusätzlich', 'ebenfalls', 'ferner', 'darüber hinaus', 'zum beispiel', 'beispielsweise', 'insbesondere', 'vor allem', 'nämlich', 'zuerst', 'zunächst', 'erstens', 'zweitens', 'drittens', 'dann', 'danach', 'anschließend', 'schließlich', 'zum schluss', 'zuletzt', 'endlich', 'jedoch', 'aber', 'doch', 'trotzdem', 'dennoch', 'allerdings', 'hingegen', 'dagegen', 'stattdessen', 'im gegensatz', 'einerseits', 'andererseits', 'weil', 'denn', 'damit', 'sodass', 'zusammenfassend', 'kurz gesagt', 'gleichzeitig', 'währenddessen', 'inzwischen', 'später', 'vorher', 'zwischendurch', 'ebenso', 'genauso', 'sondern auch', 'sobald', 'nachdem', 'bevor', 'obwohl', 'dabei' );

	/** Untrennbare Vorsilben fuer das Partizip II ohne „ge“. */
	const PREFIXES = 'be|er|ver|zer|ent|emp|miss|über|unter|hinter|wider|voll';

	/**
	 * Pruefungen der Formel.
	 *
	 * @param array $stats   Readability::stats().
	 * @param array $options target_grade.
	 * @return array<int, array{id: string, status: string, data: array}>
	 */
	public static function formula_checks( array $stats, array $options ) {
		$target = (float) ( $options['target_grade'] ?? 10 );
		$wstf   = self::wiener( $stats );
		$amstad = self::amstad( $stats );

		return array(
			array(
				'id'     => 'formula',
				'status' => $wstf <= $target ? 'good' : ( $wstf <= $target + 2 ? 'improve' : 'problem' ),
				'data'   => array(
					'name'   => 'wstf',
					'value'  => $wstf,
					'target' => $target,
				),
			),
			array(
				'id'     => 'formula_second',
				'status' => 'info',
				'data'   => array(
					'name'  => 'amstad',
					'value' => $amstad,
				),
			),
		);
	}

	/**
	 * @param array $stats Kennzahlen.
	 * @return float Schulstufe (eine Nachkommastelle).
	 */
	public static function wiener( array $stats ) {
		return round( 0.1935 * $stats['percent_three_syllables'] + 0.1672 * $stats['words_per_sentence'] + 0.1297 * $stats['percent_long_words'] - 0.0327 * $stats['percent_one_syllable'] - 0.875, 1 );
	}

	/**
	 * @param array $stats Kennzahlen.
	 * @return float Flesch nach Amstad (0 bis 100, nicht begrenzt).
	 */
	public static function amstad( array $stats ) {
		return round( 180 - $stats['words_per_sentence'] - 58.5 * $stats['syllables_per_word'], 1 );
	}

	/**
	 * Passiv: Form von „werden“ und Partizip II im selben Satz.
	 *
	 * @param string $sentence Satz.
	 * @return bool
	 */
	public static function is_passive( $sentence ) {
		$lower  = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $sentence, 'UTF-8' ) : strtolower( (string) $sentence );
		$tokens = preg_split( '/[^\p{L}]+/u', str_replace( array( 'ü' ), array( 'ue' ), $lower ), -1, PREG_SPLIT_NO_EMPTY );
		$has    = false;
		foreach ( (array) $tokens as $token ) {
			if ( in_array( $token, self::WERDEN, true ) ) {
				$has = true;
				break;
			}
		}
		if ( ! $has ) {
			return false;
		}
		$words = preg_split( '/[^\p{L}]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $words as $word ) {
			if ( in_array( str_replace( 'ü', 'ue', $word ), self::WERDEN, true ) || in_array( $word, array( 'gegen', 'genug', 'gestern', 'gerade', 'gern', 'gesamt', 'gesetz', 'geben', 'gehen' ), true ) ) {
				continue;
			}
			// ge…t / ge…en, auch mit trennbarer Vorsilbe (an-ge-…, auf-ge-…), oder untrennbare Vorsilbe mit -t/-en.
			if ( preg_match( '/^(?:ab|an|auf|aus|bei|dar|ein|fest|frei|her|hin|mit|nach|vor|weg|zu|zurück|zusammen)?ge\p{L}{2,}(?:t|en)$/u', $word )
				|| preg_match( '/^(?:' . self::PREFIXES . ')\p{L}{3,}(?:t|en)$/u', $word ) && ! preg_match( '/(?:ung|heit|keit|schaft)en$/u', $word ) ) {
				return true;
			}
		}

		return false;
	}
}
