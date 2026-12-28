<?php

/**
 * Lesbarkeit (SPEC-seo-toolkit-analysis.md, Abschnitt 4). Reine Logik.
 *
 * Gemeinsame Pruefungen: Satzlaenge, Absatzlaenge, Passiv, Satzanfaenge,
 * Zwischenueberschriften, Uebergangswoerter; die Formel und die Wortlisten
 * liefern die Sprachklassen (Readability_De, Readability_En).
 *
 * Fundstellen (`spots`): Pruefungen, die nicht „gut“ sind, nennen die
 * betroffenen Saetze bzw. Absaetze als Text (hoechstens SPOTS, je 300
 * Zeichen), damit der Editor die Stelle markieren kann (T28a).
 *
 * Ampel: gewichteter Anteil wie bei den SEO-Pruefungen; gruen ab 80, sonst
 * gelb. Rot nur unter 50 **und** wenn Satzlaenge oder Passiv ein Problem
 * sind: Die Formel allein macht nie rot, weil sie lange Woerter (deutsche
 * Komposita) als schwer wertet (entschieden 24.11.2026).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Readability {

	/** Gewichte fuer die Ampel (0 = nur Info). */
	const WEIGHTS = array(
		'formula'          => 2,
		'formula_second'   => 0,
		'sentence_length'  => 3,
		'paragraph_length' => 1,
		'passive'          => 2,
		'sentence_starts'  => 1,
		'subheadings'      => 1,
		'transitions'      => 1,
	);

	/** Saetze ueber so vielen Woertern gelten als lang. */
	const LONG_SENTENCE = 20;

	/** Absaetze ueber so vielen Woertern gelten als lang. */
	const LONG_PARAGRAPH = 150;

	/** Hoechstens so viele Woerter ohne Zwischenueberschrift. */
	const SUBHEADING_GAP = 300;

	/** Hoechstens so viele Fundstellen je Pruefung. */
	const SPOTS = 30;

	/**
	 * @param string $html     Inhalt (HTML).
	 * @param string $language de, en oder andere.
	 * @param array  $options  target_grade (Wiener Sachtextformel, Standard 10).
	 * @return array{available: bool, score: int, light: string, checks: array<int, array>, values: array}
	 */
	public static function analyze( $html, $language = 'de', array $options = array() ) {
		$class = array(
			'de' => 'Wp360_Seo_Toolkit_Readability_De',
			'en' => 'Wp360_Seo_Toolkit_Readability_En',
		)[ (string) $language ] ?? '';
		if ( '' === $class ) {
			return array(
				'available' => false,
				'score'     => 0,
				'light'     => '',
				'checks'    => array(),
				'values'    => array(),
			);
		}
		$parsed    = Wp360_Seo_Toolkit_Text_Parser::parse( (string) $html );
		$sentences = array();
		foreach ( $parsed['paragraphs'] as $paragraph ) {
			foreach ( Wp360_Seo_Toolkit_Text_Parser::sentences( $paragraph ) as $sentence ) {
				$sentences[] = $sentence;
			}
		}
		$stats  = self::stats( $sentences, (string) $language );
		$checks = array();
		$add    = static function ( $id, $status, array $data = array(), array $spots = array() ) use ( &$checks ) {
			$checks[] = array(
				'id'     => $id,
				'status' => $status,
				'weight' => self::WEIGHTS[ $id ] ?? 0,
				'data'   => $data,
				'spots'  => 'good' === $status ? array() : self::spots( $spots ),
			);
		};
		if ( ! $sentences ) {
			return array(
				'available' => true,
				'score'     => 0,
				'light'     => '',
				'checks'    => array(),
				'values'    => $stats,
			);
		}

		foreach ( call_user_func( array( $class, 'formula_checks' ), $stats, $options ) as $check ) {
			$add( $check['id'], $check['status'], $check['data'] );
		}

		$long = array();
		foreach ( $sentences as $sentence ) {
			if ( Wp360_Seo_Toolkit_Text_Parser::count_words( $sentence ) > self::LONG_SENTENCE ) {
				$long[] = $sentence;
			}
		}
		$long_pct = round( 100 * count( $long ) / count( $sentences ), 1 );
		$add( 'sentence_length', $long_pct <= 25 ? 'good' : ( $long_pct <= 35 ? 'improve' : 'problem' ), array( 'percent' => $long_pct ), $long );

		$long_paragraphs = array();
		foreach ( $parsed['paragraphs'] as $paragraph ) {
			if ( Wp360_Seo_Toolkit_Text_Parser::count_words( $paragraph ) > self::LONG_PARAGRAPH ) {
				$long_paragraphs[] = $paragraph;
			}
		}
		$add( 'paragraph_length', ! $long_paragraphs ? 'good' : 'improve', array( 'count' => count( $long_paragraphs ) ), $long_paragraphs );

		$passive = array();
		foreach ( $sentences as $sentence ) {
			if ( call_user_func( array( $class, 'is_passive' ), $sentence ) ) {
				$passive[] = $sentence;
			}
		}
		$passive_pct = round( 100 * count( $passive ) / count( $sentences ), 1 );
		$limit       = (float) constant( $class . '::PASSIVE_LIMIT' );
		$add( 'passive', $passive_pct <= $limit ? 'good' : ( $passive_pct <= $limit + 10 ? 'improve' : 'problem' ), array( 'percent' => $passive_pct, 'limit' => $limit ), $passive );

		$run = self::longest_start_run( $sentences );
		$add(
			'sentence_starts',
			$run['length'] < 3 ? 'good' : 'improve',
			array(
				'length' => $run['length'],
				'word'   => $run['word'],
			),
			array_slice( $sentences, $run['start'], $run['length'] )
		);

		if ( $parsed['words'] > self::SUBHEADING_GAP ) {
			$gap = self::longest_gap_block( $parsed['blocks'] );
			$add( 'subheadings', $gap['words'] <= self::SUBHEADING_GAP ? 'good' : 'improve', array( 'words' => $gap['words'] ), '' !== $gap['first'] ? array( $gap['first'] ) : array() );
		}

		$transitions = 0;
		foreach ( $sentences as $sentence ) {
			if ( self::has_transition( $sentence, (array) constant( $class . '::TRANSITIONS' ) ) ) {
				++$transitions;
			}
		}
		$transition_pct = round( 100 * $transitions / count( $sentences ), 1 );
		$add( 'transitions', $transition_pct >= 20 ? 'good' : 'improve', array( 'percent' => $transition_pct ) );

		$score = Wp360_Seo_Toolkit_Analyzer::score( $checks );

		return array(
			'available' => true,
			'score'     => $score,
			'light'     => self::light( $score, $checks ),
			'checks'    => $checks,
			'values'    => $stats + array(
				'long_sentences' => $long_pct,
				'passive'        => $passive_pct,
				'transitions'    => $transition_pct,
			),
		);
	}

	/**
	 * Kennzahlen fuer die Formeln.
	 *
	 * @param array<int, string> $sentences Saetze.
	 * @param string             $language  Sprache.
	 * @return array{sentences: int, words: int, syllables: int, words_per_sentence: float, syllables_per_word: float, percent_three_syllables: float, percent_long_words: float, percent_one_syllable: float}
	 */
	public static function stats( array $sentences, $language ) {
		$words     = 0;
		$syllables = 0;
		$three     = 0;
		$one       = 0;
		$long      = 0;
		foreach ( $sentences as $sentence ) {
			preg_match_all( '/[\p{L}\p{N}]+(?:[\'’\-\x{2010}\x{2011}][\p{L}\p{N}]+)*/u', $sentence, $matches );
			foreach ( $matches[0] as $word ) {
				if ( ! preg_match( '/\p{L}/u', $word ) ) {
					continue;
				}
				++$words;
				$count      = Wp360_Seo_Toolkit_Syllables::count( $word, $language );
				$syllables += $count;
				$three     += $count >= 3 ? 1 : 0;
				$one       += 1 === $count ? 1 : 0;
				$long      += ( function_exists( 'mb_strlen' ) ? mb_strlen( (string) preg_replace( '/[^\p{L}]/u', '', $word ) ) : strlen( $word ) ) > 6 ? 1 : 0;
			}
		}
		$n = max( 1, $words );

		return array(
			'sentences'               => count( $sentences ),
			'words'                   => $words,
			'syllables'               => $syllables,
			'words_per_sentence'      => round( $words / max( 1, count( $sentences ) ), 2 ),
			'syllables_per_word'      => round( $syllables / $n, 3 ),
			'percent_three_syllables' => round( 100 * $three / $n, 2 ),
			'percent_long_words'      => round( 100 * $long / $n, 2 ),
			'percent_one_syllable'    => round( 100 * $one / $n, 2 ),
		);
	}

	/**
	 * Laengste Folge von Saetzen mit demselben ersten Wort.
	 *
	 * @param array<int, string> $sentences Saetze.
	 * @return array{length: int, word: string, start: int} start = Index des ersten Satzes der Folge.
	 */
	public static function longest_start_run( array $sentences ) {
		$best = array(
			'length' => 0,
			'word'   => '',
			'start'  => 0,
		);
		$prev = '';
		$run  = 0;
		foreach ( array_values( $sentences ) as $index => $sentence ) {
			$words = Wp360_Seo_Toolkit_Keyword_Matcher::words( $sentence );
			$first = $words[0] ?? '';
			$run   = '' !== $first && $first === $prev ? $run + 1 : 1;
			$prev  = $first;
			if ( $run > $best['length'] ) {
				$best = array(
					'length' => $run,
					'word'   => $first,
					'start'  => $index - $run + 1,
				);
			}
		}

		return $best;
	}

	/**
	 * Laengste Strecke in Woertern ohne Zwischenueberschrift.
	 *
	 * @param array<int, array{type: string, text: string}> $blocks Bloecke in Reihenfolge.
	 * @return int
	 */
	public static function longest_gap( array $blocks ) {
		return self::longest_gap_block( $blocks )['words'];
	}

	/**
	 * Laengste Strecke ohne Zwischenueberschrift mit ihrem ersten Absatz.
	 *
	 * @param array<int, array{type: string, text: string}> $blocks Bloecke in Reihenfolge.
	 * @return array{words: int, first: string}
	 */
	public static function longest_gap_block( array $blocks ) {
		$best  = array(
			'words' => 0,
			'first' => '',
		);
		$run   = 0;
		$first = '';
		foreach ( $blocks as $block ) {
			if ( 'heading' === $block['type'] ) {
				$run   = 0;
				$first = '';
				continue;
			}
			$first = '' === $first ? (string) $block['text'] : $first;
			$run  += Wp360_Seo_Toolkit_Text_Parser::count_words( $block['text'] );
			if ( $run > $best['words'] ) {
				$best = array(
					'words' => $run,
					'first' => $first,
				);
			}
		}

		return $best;
	}

	/**
	 * Fundstellen begrenzen: hoechstens SPOTS, je hoechstens 300 Zeichen, ohne doppelte.
	 *
	 * @param array<int, string> $texts Saetze oder Absaetze.
	 * @return array<int, string>
	 */
	public static function spots( array $texts ) {
		$out = array();
		foreach ( $texts as $text ) {
			$text = trim( (string) $text );
			if ( '' === $text ) {
				continue;
			}
			$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 300 ) : substr( $text, 0, 300 );
			if ( ! in_array( $text, $out, true ) ) {
				$out[] = $text;
			}
			if ( count( $out ) >= self::SPOTS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @param string             $sentence Satz.
	 * @param array<int, string> $words    Uebergangswoerter (auch Wortgruppen).
	 * @return bool
	 */
	public static function has_transition( $sentence, array $words ) {
		$text = ' ' . implode( ' ', Wp360_Seo_Toolkit_Keyword_Matcher::words( $sentence ) ) . ' ';
		foreach ( $words as $word ) {
			$needle = ' ' . implode( ' ', Wp360_Seo_Toolkit_Keyword_Matcher::words( $word ) ) . ' ';
			if ( false !== strpos( $text, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Erklaerender Satz je Pruefung und Ergebnis (nur unter WordPress aufrufen).
	 *
	 * @param array $check Pruefung.
	 * @return string
	 */
	public static function text( array $check ) {
		$d    = (array) ( $check['data'] ?? array() );
		$good = 'good' === $check['status'];
		$num  = static function ( $value ) {
			return number_format_i18n( (float) $value, 1 );
		};
		switch ( $check['id'] ) {
			case 'formula':
				if ( 'flesch' === ( $d['name'] ?? '' ) ) {
					/* translators: %s: Flesch Reading Ease score */
					return sprintf( $good ? __( 'Flesch Reading Ease %s: easy to read (from 60).', '360-orbit-seo-toolkit' ) : __( 'Flesch Reading Ease %s: hard to read (60 or more is good). Shorter sentences and simpler words help.', '360-orbit-seo-toolkit' ), $num( $d['value'] ?? 0 ) );
				}
				$grade  = $num( $d['value'] ?? 0 );
				$target = $num( $d['target'] ?? 10 );
				/* translators: 1: school grade from the Vienna formula, 2: target grade */
				return sprintf( $good ? __( 'Vienna readability formula: school grade %1$s (target up to %2$s). The formula was developed for German non-fiction.', '360-orbit-seo-toolkit' ) : __( 'Vienna readability formula: school grade %1$s (target up to %2$s). Long words raise the grade; compound nouns in technical texts are often fine. On its own, this never turns the light red.', '360-orbit-seo-toolkit' ), $grade, $target );
			case 'formula_second':
				/* translators: %s: Flesch score after Amstad */
				return sprintf( __( 'Flesch score for German (Amstad): %s. From 50 the text counts as fairly easy; shown for comparison only.', '360-orbit-seo-toolkit' ), $num( $d['value'] ?? 0 ) );
			case 'sentence_length':
				/* translators: %s: percentage of sentences with more than 20 words */
				return sprintf( $good ? __( '%s %% of the sentences have more than 20 words (up to 25 %% is good).', '360-orbit-seo-toolkit' ) : __( '%s %% of the sentences have more than 20 words; aim for at most 25 %%. Long sentences are harder to follow, especially on phones.', '360-orbit-seo-toolkit' ), $num( $d['percent'] ?? 0 ) );
			case 'paragraph_length':
				/* translators: %d: number of paragraphs with more than 150 words */
				return $good ? __( 'No paragraph is longer than 150 words.', '360-orbit-seo-toolkit' ) : sprintf( _n( '%d paragraph has more than 150 words. Short paragraphs make it easier to scan the text.', '%d paragraphs have more than 150 words. Short paragraphs make it easier to scan the text.', (int) $d['count'], '360-orbit-seo-toolkit' ), (int) $d['count'] );
			case 'passive':
				/* translators: 1: percentage of passive sentences, 2: limit in percent */
				return sprintf( $good ? __( '%1$s %% of the sentences are passive (up to %2$s %% is good).', '360-orbit-seo-toolkit' ) : __( '%1$s %% of the sentences are passive (aim for at most %2$s %%). Active sentences say who does what and are easier to read.', '360-orbit-seo-toolkit' ), $num( $d['percent'] ?? 0 ), $num( $d['limit'] ?? 15 ) );
			case 'sentence_starts':
				/* translators: 1: number of sentences, 2: first word */
				return $good ? __( 'The sentences start with varied words.', '360-orbit-seo-toolkit' ) : sprintf( __( '%1$d sentences in a row start with “%2$s”. Varied beginnings make the text livelier.', '360-orbit-seo-toolkit' ), (int) $d['length'], (string) $d['word'] );
			case 'subheadings':
				/* translators: %d: number of words without a subheading */
				return sprintf( $good ? __( 'Subheadings divide the text into readable sections (longest section: %d words).', '360-orbit-seo-toolkit' ) : __( 'A section has %d words without a subheading. Subheadings at least every 300 words help readers find their way.', '360-orbit-seo-toolkit' ), (int) ( $d['words'] ?? 0 ) );
			case 'transitions':
				/* translators: %s: percentage of sentences with transition words */
				return sprintf( $good ? __( '%s %% of the sentences contain transition words (from 20 %% is good).', '360-orbit-seo-toolkit' ) : __( '%s %% of the sentences contain transition words such as “therefore” or “for example”; aim for 20 %%. They connect the ideas of the text.', '360-orbit-seo-toolkit' ), $num( $d['percent'] ?? 0 ) );
		}

		return '';
	}

	/**
	 * Ampel: die Formel allein macht nie rot.
	 *
	 * @param int               $score  Punkte.
	 * @param array<int, array> $checks Pruefungen.
	 * @return string green, yellow oder red.
	 */
	public static function light( $score, array $checks ) {
		$hard = false;
		foreach ( $checks as $check ) {
			if ( 'problem' === $check['status'] && in_array( $check['id'], array( 'sentence_length', 'passive' ), true ) ) {
				$hard = true;
			}
		}
		if ( $score >= 80 ) {
			return 'green';
		}

		return $score < 50 && $hard ? 'red' : 'yellow';
	}
}
