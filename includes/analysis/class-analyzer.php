<?php

/**
 * SEO-Pruefungen (SPEC-seo-toolkit-analysis.md, Abschnitt 3). Reine Logik:
 * eine Umsetzung fuer Editor (REST), Listen, Audit und Tests.
 *
 * Jede Pruefung liefert ein Ergebnis (good, improve, problem, info), ein
 * Gewicht fuer die Ampel und Werte fuer den erklaerenden Satz (texts()).
 * Bewusst nicht enthalten: Pruefungen ohne belegten Nutzen.
 *
 * Ampel: Punkte = gewichteter Anteil (good 1, improve 0,5, problem 0);
 * gruen ab 80 und ohne „problem“ bei Titel oder Beschreibung, rot unter 50,
 * sonst gelb. Keyword-Dichte ist ein Richtwert und wird nie „problem“.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analyzer {

	/** Gewichte der Pruefungen fuer die Ampel (0 = nur Info). */
	const WEIGHTS = array(
		'kw_title'        => 3,
		'kw_description'  => 2,
		'kw_slug'         => 2,
		'kw_intro'        => 2,
		'kw_headings'     => 1,
		'kw_density'      => 1,
		'kw_alt'          => 1,
		'length'          => 2,
		'internal_links'  => 1,
		'external_links'  => 0,
		'images'          => 1,
		'title_length'    => 1,
		'desc_length'     => 1,
		'kw_duplicate'    => 2,
		'kw_missing'      => 3,
		'indexable'       => 0,
	);

	/** Pruefungen, deren „problem“ gruen ausschliesst. */
	const CRITICAL = array( 'kw_title', 'kw_description', 'kw_missing' );

	/**
	 * @param array $input {
	 *     @type string $title        SEO-Titel (aufgeloest).
	 *     @type string $description  Beschreibung (aufgeloest).
	 *     @type string $slug         Slug.
	 *     @type string $html         Inhalt als HTML (Shortcodes und Bloecke aufgeloest).
	 *     @type array  $keywords     Liste aus array( 'keyword' => …, 'synonyms' => array( … ) ); das erste ist das Haupt-Keyword.
	 *     @type string $language     de, en oder andere.
	 *     @type int    $min_words    Mindestlaenge (0 = keine).
	 *     @type string $home         Startadresse (interne Links).
	 *     @type string $title_px     Ergebnis der Pixel-Messung aus meta: good, improve, problem oder leer.
	 *     @type string $desc_px      Ebenso fuer die Beschreibung.
	 *     @type array  $duplicate    Andere Beitraege mit demselben Haupt-Keyword (id, title, url); leer = keiner.
	 *     @type bool   $indexable    Beitrag ist indexierbar.
	 * }
	 * @return array{score: int, light: string, checks: array<int, array{id: string, status: string, weight: int, data: array}>, keywords: array<int, array>, words: int, truncated: bool}
	 */
	public static function analyze( array $input ) {
		$input    = array_merge(
			array(
				'title'       => '',
				'description' => '',
				'slug'        => '',
				'html'        => '',
				'keywords'    => array(),
				'language'    => 'de',
				'min_words'   => 300,
				'home'        => '',
				'title_px'    => '',
				'desc_px'     => '',
				'duplicate'   => array(),
				'indexable'   => true,
			),
			$input
		);
		$language = 'en' === $input['language'] ? 'en' : 'de';
		$parsed   = Wp360_Seo_Toolkit_Text_Parser::parse( (string) $input['html'], (string) $input['home'] );
		$keywords = self::keywords( (array) $input['keywords'] );
		$checks   = array();
		$add      = static function ( $id, $status, array $data = array() ) use ( &$checks ) {
			$checks[] = array(
				'id'     => $id,
				'status' => $status,
				'weight' => self::WEIGHTS[ $id ] ?? 0,
				'data'   => $data,
			);
		};

		if ( ! $input['indexable'] ) {
			$add( 'indexable', 'info' );
		}
		$per_keyword = array();
		if ( ! $keywords ) {
			$add( 'kw_missing', 'problem' );
		} else {
			foreach ( $keywords as $index => $keyword ) {
				$per_keyword[] = self::keyword_checks( $keyword, $parsed, $input, $language, 0 === $index );
			}
			foreach ( $per_keyword[0]['checks'] as $check ) {
				$checks[] = $check;
			}
			if ( $input['duplicate'] ) {
				$add( 'kw_duplicate', 'problem', array( 'posts' => array_values( (array) $input['duplicate'] ) ) );
			}
		}

		// Laenge, Links, Bilder, Pixel aus meta (unabhaengig vom Keyword).
		$min = max( 0, (int) $input['min_words'] );
		if ( $min > 0 ) {
			$add(
				'length',
				$parsed['words'] >= $min ? 'good' : ( $parsed['words'] >= $min / 2 ? 'improve' : 'problem' ),
				array(
					'words' => $parsed['words'],
					'min'   => $min,
				)
			);
		}
		$internal = count( array_filter( $parsed['links'], static fn ( $l ) => $l['internal'] ) );
		$external = count( $parsed['links'] ) - $internal;
		$add( 'internal_links', $internal > 0 ? 'good' : 'improve', array( 'count' => $internal ) );
		$add( 'external_links', $external > 0 ? 'good' : 'info', array( 'count' => $external ) );
		$missing_alt = count( array_filter( $parsed['images'], static fn ( $i ) => '' === $i['alt'] ) );
		$add(
			'images',
			! $parsed['images'] ? 'improve' : ( $missing_alt ? 'improve' : 'good' ),
			array(
				'count'       => count( $parsed['images'] ),
				'missing_alt' => $missing_alt,
			)
		);
		foreach ( array(
			'title_px' => 'title_length',
			'desc_px'  => 'desc_length',
		) as $key => $id ) {
			if ( in_array( $input[ $key ], array( 'good', 'improve', 'problem' ), true ) ) {
				$add( $id, $input[ $key ] );
			}
		}

		$score = self::score( $checks );

		return array(
			'score'     => $score,
			'light'     => self::light( $score, $checks ),
			'checks'    => $checks,
			'keywords'  => array_map(
				static function ( $result ) {
					return array(
						'keyword' => $result['keyword'],
						'checks'  => $result['checks'],
					);
				},
				$per_keyword
			),
			'words'     => $parsed['words'],
			'truncated' => $parsed['truncated'],
		);
	}

	/**
	 * Keywords bereinigen.
	 *
	 * @param array $keywords Eingabe.
	 * @return array<int, array{keyword: string, synonyms: array<int, string>}>
	 */
	public static function keywords( array $keywords ) {
		$out = array();
		foreach ( $keywords as $item ) {
			$keyword = trim( (string) ( is_array( $item ) ? ( $item['keyword'] ?? '' ) : $item ) );
			if ( '' === $keyword ) {
				continue;
			}
			$synonyms = is_array( $item ) ? ( $item['synonyms'] ?? array() ) : array();
			if ( is_string( $synonyms ) ) {
				$synonyms = explode( ',', $synonyms );
			}
			$out[] = array(
				'keyword'  => $keyword,
				'synonyms' => array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $synonyms ) ) ) ),
			);
		}

		return $out;
	}

	/**
	 * Pruefungen fuer ein Keyword. Das Haupt-Keyword bekommt alle, weitere nur die Kernpruefungen.
	 *
	 * @param array  $keyword  keyword, synonyms.
	 * @param array  $parsed   Ergebnis von Text_Parser::parse().
	 * @param array  $input    Eingabe.
	 * @param string $language de oder en.
	 * @param bool   $primary  Haupt-Keyword.
	 * @return array{keyword: string, checks: array<int, array>}
	 */
	private static function keyword_checks( array $keyword, array $parsed, array $input, $language, $primary ) {
		$terms  = array_merge( array( $keyword['keyword'] ), $keyword['synonyms'] );
		$checks = array();
		$add    = static function ( $id, $status, array $data = array() ) use ( &$checks, $keyword ) {
			$checks[] = array(
				'id'     => $id,
				'status' => $status,
				'weight' => self::WEIGHTS[ $id ] ?? 0,
				'data'   => array_merge( array( 'keyword' => $keyword['keyword'] ), $data ),
			);
		};

		$title = Wp360_Seo_Toolkit_Keyword_Matcher::in_field( $terms, (string) $input['title'], $language );
		$add( 'kw_title', ! $title['found'] ? 'problem' : ( $title['position'] <= 2 ? 'good' : 'improve' ), array( 'position' => $title['position'] ) );
		$desc = Wp360_Seo_Toolkit_Keyword_Matcher::in_field( $terms, (string) $input['description'], $language );
		$add( 'kw_description', $desc['found'] ? 'good' : 'problem' );
		$slug = Wp360_Seo_Toolkit_Keyword_Matcher::in_field( $terms, str_replace( array( '-', '_', '/' ), ' ', rawurldecode( (string) $input['slug'] ) ), $language );
		$add( 'kw_slug', $slug['found'] ? 'good' : 'improve' );

		// Text: Saetze, mit Wortteilen (Komposita zaehlen fuer Text und Dichte).
		$sentences = Wp360_Seo_Toolkit_Text_Parser::sentences( (string) $parsed['text'] );
		$hits      = array(
			'count' => 0,
			'exact' => 0,
			'first' => -1,
		);
		foreach ( $terms as $term ) {
			$found           = Wp360_Seo_Toolkit_Keyword_Matcher::find( $term, $sentences, $language, true );
			$hits['count']  += $found['count'];
			$hits['exact']  += $found['exact'];
			$hits['first']   = $found['first'] >= 0 && ( $hits['first'] < 0 || $found['first'] < $hits['first'] ) ? $found['first'] : $hits['first'];
		}
		$words = max( 1, (int) $parsed['words'] );
		// Am Anfang: in den ersten 10 % des Textes oder im ersten Absatz.
		$first_paragraph = isset( $parsed['paragraphs'][0] ) ? Wp360_Seo_Toolkit_Text_Parser::count_words( $parsed['paragraphs'][0] ) : 0;
		$intro           = $hits['first'] >= 0 && ( $hits['first'] < max( 1, (int) ceil( $words * 0.1 ) ) || $hits['first'] < $first_paragraph );
		$add( 'kw_intro', $intro ? 'good' : 'improve' );
		if ( ! $intro && isset( $parsed['paragraphs'][0] ) ) {
			// Fundstelle: der erste Absatz (dorthin gehoert das Keyword).
			$checks[ count( $checks ) - 1 ]['spots'] = Wp360_Seo_Toolkit_Readability::spots( array( $parsed['paragraphs'][0] ) );
		}

		if ( ! $primary ) {
			return array(
				'keyword' => $keyword['keyword'],
				'checks'  => $checks,
			);
		}

		$sub = array_filter( $parsed['headings'], static fn ( $h ) => in_array( (int) $h['level'], array( 2, 3 ), true ) );
		if ( $sub ) {
			$in_heading = false;
			foreach ( $sub as $heading ) {
				if ( Wp360_Seo_Toolkit_Keyword_Matcher::in_field( $terms, $heading['text'], $language )['found'] ) {
					$in_heading = true;
					break;
				}
			}
			$add( 'kw_headings', $in_heading ? 'good' : 'improve' );
		}
		$keyword_words = max( 1, count( Wp360_Seo_Toolkit_Keyword_Matcher::words( $keyword['keyword'] ) ) );
		$density       = round( 100 * $hits['count'] * $keyword_words / $words, 2 );
		$add(
			'kw_density',
			$density >= 0.5 && $density <= 3 ? 'good' : 'improve',
			array(
				'density' => $density,
				'count'   => $hits['count'],
				'exact'   => $hits['exact'],
			)
		);
		if ( $parsed['images'] ) {
			$alt = false;
			foreach ( $parsed['images'] as $image ) {
				if ( Wp360_Seo_Toolkit_Keyword_Matcher::in_field( $terms, $image['alt'], $language )['found'] ) {
					$alt = true;
					break;
				}
			}
			$add( 'kw_alt', $alt ? 'good' : 'improve' );
		}

		return array(
			'keyword' => $keyword['keyword'],
			'checks'  => $checks,
		);
	}

	/**
	 * @param array<int, array> $checks Pruefungen.
	 * @return int 0-100.
	 */
	public static function score( array $checks ) {
		$points = array(
			'good'    => 1.0,
			'improve' => 0.5,
			'problem' => 0.0,
		);
		$sum    = 0.0;
		$total  = 0.0;
		foreach ( $checks as $check ) {
			if ( $check['weight'] > 0 && isset( $points[ $check['status'] ] ) ) {
				$sum   += $check['weight'] * $points[ $check['status'] ];
				$total += $check['weight'];
			}
		}

		return $total > 0 ? (int) round( 100 * $sum / $total ) : 0;
	}

	/**
	 * @param int               $score  Punkte.
	 * @param array<int, array> $checks Pruefungen.
	 * @return string green, yellow oder red.
	 */
	public static function light( $score, array $checks ) {
		$critical = false;
		foreach ( $checks as $check ) {
			if ( 'problem' === $check['status'] && in_array( $check['id'], self::CRITICAL, true ) ) {
				$critical = true;
			}
		}
		if ( $score < 50 ) {
			return 'red';
		}

		return $score >= 80 && ! $critical ? 'green' : 'yellow';
	}

	/**
	 * Erklaerender Satz je Pruefung und Ergebnis (nur unter WordPress aufrufen).
	 *
	 * @param array $check Pruefung.
	 * @return string
	 */
	public static function text( array $check ) {
		$d    = (array) ( $check['data'] ?? array() );
		$good = in_array( $check['status'], array( 'good', 'info' ), true ) && 'external_links' !== $check['id'] && 'indexable' !== $check['id'];
		switch ( $check['id'] ) {
			case 'kw_title':
				return 'good' === $check['status'] ? ( __( 'The keyword is at the beginning of the SEO title. Search results show the title first, so this helps people recognise the topic.', '360-orbit-seo-toolkit' ) )
					: ( 'improve' === $check['status'] ? ( __( 'The keyword is in the SEO title, but not at the beginning. Words at the beginning catch the eye first in search results.', '360-orbit-seo-toolkit' ) )
					: ( __( 'The keyword is missing from the SEO title. The title is the strongest signal of what the page is about.', '360-orbit-seo-toolkit' ) ) );
			case 'kw_description':
				return $good ? ( __( 'The keyword is in the description. Search engines often highlight it in the result.', '360-orbit-seo-toolkit' ) )
					: ( __( 'The keyword is missing from the description. Searchers see the description below the title and decide whether to click.', '360-orbit-seo-toolkit' ) );
			case 'kw_slug':
				return $good ? ( __( 'The keyword is in the address of the page.', '360-orbit-seo-toolkit' ) )
					: ( __( 'The keyword is not in the address. A short address with the keyword tells people and search engines what to expect. Change it only for new pages; SEO Toolkit creates a redirect for older ones.', '360-orbit-seo-toolkit' ) );
			case 'kw_intro':
				return $good ? ( __( 'The keyword appears at the beginning of the text, so readers see right away that they are in the right place.', '360-orbit-seo-toolkit' ) )
					: ( __( 'The keyword does not appear in the first paragraph. Name the topic early, so readers know they are in the right place.', '360-orbit-seo-toolkit' ) );
			case 'kw_headings':
				return $good ? ( __( 'The keyword appears in a subheading.', '360-orbit-seo-toolkit' ) )
					: ( __( 'No subheading (H2/H3) contains the keyword. Subheadings structure the text for readers and search engines.', '360-orbit-seo-toolkit' ) );
			case 'kw_density':
				/* translators: 1: keyword density in percent, 2: number of occurrences */
				return sprintf( $good ? __( 'Keyword density %1$s %% (found: %2$d). That is within the guide value of 0.5 to 3 %%.', '360-orbit-seo-toolkit' ) : __( 'Keyword density %1$s %% (found: %2$d). Guide value: 0.5 to 3 %%. Write naturally; this is only a rough guide.', '360-orbit-seo-toolkit' ), self::number( (float) ( $d['density'] ?? 0 ) ), (int) ( $d['count'] ?? 0 ) );
			case 'kw_alt':
				return $good ? ( __( 'At least one image has the keyword in its alternative text.', '360-orbit-seo-toolkit' ) )
					: ( __( 'No image has the keyword in its alternative text. Alternative texts describe images for blind people and for image search.', '360-orbit-seo-toolkit' ) );
			case 'length':
				/* translators: 1: number of words, 2: minimum number of words */
				return sprintf( $good ? __( 'The text has %1$d words (minimum %2$d).', '360-orbit-seo-toolkit' ) : __( 'The text has %1$d words; %2$d are recommended for this content type. Longer texts can answer a question more completely.', '360-orbit-seo-toolkit' ), (int) ( $d['words'] ?? 0 ), (int) ( $d['min'] ?? 0 ) );
			case 'internal_links':
				$links = (int) ( $d['count'] ?? 0 );
				/* translators: %d: number of links */
				return $good ? sprintf( _n( '%d link to other pages of this website.', '%d links to other pages of this website.', $links, '360-orbit-seo-toolkit' ), $links )
					: ( __( 'No link to other pages of this website. Internal links help readers move on and search engines find related pages.', '360-orbit-seo-toolkit' ) );
			case 'external_links':
				return 'good' === $check['status'] ? ( __( 'The text links to other websites.', '360-orbit-seo-toolkit' ) ) : ( __( 'The text does not link to other websites. That is fine; sources can make a text more credible.', '360-orbit-seo-toolkit' ) );
			case 'images':
				if ( 0 === (int) ( $d['count'] ?? 0 ) ) {
					return ( __( 'The text has no image. Images make texts easier to take in and can be found in image search.', '360-orbit-seo-toolkit' ) );
				}
				/* translators: %d: number of images without alternative text */
				return $good ? ( __( 'All images have an alternative text.', '360-orbit-seo-toolkit' ) ) : sprintf( _n( '%d image has no alternative text.', '%d images have no alternative text.', (int) $d['missing_alt'], '360-orbit-seo-toolkit' ), (int) $d['missing_alt'] );
			case 'title_length':
				return $good ? ( __( 'The SEO title fits into the search result.', '360-orbit-seo-toolkit' ) ) : ( __( 'The SEO title is too short or will be cut off in the search result (see the preview).', '360-orbit-seo-toolkit' ) );
			case 'desc_length':
				return $good ? ( __( 'The description fits into the search result.', '360-orbit-seo-toolkit' ) ) : ( __( 'The description is too short or will be cut off in the search result (see the preview).', '360-orbit-seo-toolkit' ) );
			case 'kw_duplicate':
				return ( __( 'Another post already uses this main keyword. Two pages on the same topic compete with each other; consider merging them or choosing a different focus.', '360-orbit-seo-toolkit' ) );
			case 'kw_missing':
				return ( __( 'No keyword yet. Enter the term people search for to find this page.', '360-orbit-seo-toolkit' ) );
			case 'indexable':
				return ( __( 'This page is set to noindex, so the analysis has no effect in search engines.', '360-orbit-seo-toolkit' ) );
		}

		return '';
	}

	/**
	 * @param float $value Zahl.
	 * @return string Mit Dezimalkomma, wenn WordPress laeuft.
	 */
	private static function number( $value ) {
		return function_exists( 'number_format_i18n' ) ? number_format_i18n( $value, 1 ) : number_format( $value, 1 );
	}
}
