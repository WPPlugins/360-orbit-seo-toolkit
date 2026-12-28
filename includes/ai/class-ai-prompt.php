<?php

/**
 * Auftrag an die KI und Saeubern der Antwort (SPEC-seo-toolkit-ai.md, Abschnitte 3 und 6).
 *
 * Gleich fuer alle Anbieter: Systemtext, Nutzertext, optional ein Bild und
 * das JSON-Schema der Antwort. Reine Logik bis auf den Rueckfall der
 * Textbereinigung ohne WordPress.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ai_Prompt {

	/** Felder mit Laengengrenze in Zeichen und Anzahl Vorschlaege. */
	const FIELDS = array(
		'title'          => array(
			'max'   => 60,
			'min'   => 0,
			'count' => 3,
		),
		'description'    => array(
			'max'   => 155,
			'min'   => 120,
			'count' => 3,
		),
		'og_title'       => array(
			'max'   => 70,
			'min'   => 0,
			'count' => 3,
		),
		'og_description' => array(
			'max'   => 200,
			'min'   => 0,
			'count' => 3,
		),
		'alt'            => array(
			'max'   => 125,
			'min'   => 0,
			'count' => 1,
		),
	);

	/** Hoechstens so viele Woerter Inhalt gehen hinaus. */
	const MAX_WORDS = 6000;

	/** Sprachen nach den ersten zwei Buchstaben der Locale (Name fuer den Auftrag). */
	const LANGUAGES = array(
		'de' => 'German',
		'en' => 'English',
		'fr' => 'French',
		'it' => 'Italian',
		'es' => 'Spanish',
		'pt' => 'Portuguese',
		'nl' => 'Dutch',
		'pl' => 'Polish',
		'cs' => 'Czech',
		'sk' => 'Slovak',
		'sl' => 'Slovenian',
		'hr' => 'Croatian',
		'hu' => 'Hungarian',
		'da' => 'Danish',
		'sv' => 'Swedish',
		'nb' => 'Norwegian',
		'fi' => 'Finnish',
		'tr' => 'Turkish',
		'el' => 'Greek',
		'ro' => 'Romanian',
	);

	/**
	 * @param string $field Feld.
	 * @return bool
	 */
	public static function is_field( $field ) {
		return isset( self::FIELDS[ (string) $field ] );
	}

	/**
	 * Sprache fuer den Auftrag.
	 *
	 * @param string $locale z. B. de_AT.
	 * @return string z. B. "German (de_AT)".
	 */
	public static function language( $locale ) {
		$locale = preg_replace( '/[^A-Za-z_-]/', '', (string) $locale );
		$code   = strtolower( substr( $locale, 0, 2 ) );
		$name   = self::LANGUAGES[ $code ] ?? 'the language of the content';

		return '' !== $locale ? $name . ' (' . $locale . ')' : $name;
	}

	/**
	 * Inhalt als reiner Text, auf MAX_WORDS gekuerzt.
	 *
	 * @param string $html Gerenderter Inhalt.
	 * @return string
	 */
	public static function plain( $html ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<(br|/p|/h[1-6]|/li|/div)\b[^>]*>#i', "\n", (string) $html );
		$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $html ) : strip_tags( (string) $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text ) );
		$text = (string) preg_replace( '/\s*\n\s*/', "\n", $text );
		$words = preg_split( '/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( is_array( $words ) && count( $words ) > self::MAX_WORDS * 2 ) {
			$text = rtrim( implode( '', array_slice( $words, 0, self::MAX_WORDS * 2 - 1 ) ) ) . ' …';
		}

		return $text;
	}

	/**
	 * JSON-Schema der Antwort (fuer alle Anbieter gleich).
	 *
	 * @return array
	 */
	public static function schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'suggestions' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'             => array( 'suggestions' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Baut den Auftrag.
	 *
	 * @param string $field Feld (FIELDS).
	 * @param array  $ctx   title, content (reiner Text), keyword, site, locale, post_type; fuer alt: filename, image (mime, data);
	 *                      count (optional, 1 bis Vorgabe des Felds, Massenbearbeitung: 1).
	 * @return array{system: string, user: string, image: array|null, schema: array, field: string, count: int}
	 */
	public static function build( $field, array $ctx ) {
		$spec     = self::FIELDS[ $field ] ?? self::FIELDS['title'];
		$count    = isset( $ctx['count'] ) ? max( 1, min( (int) $spec['count'], (int) $ctx['count'] ) ) : (int) $spec['count'];
		$language = self::language( (string) ( $ctx['locale'] ?? '' ) );
		$site     = trim( (string) ( $ctx['site'] ?? '' ) );

		$rules = array(
			'Write in ' . $language . '.',
			'Do not invent facts, prices, dates or claims that are not in the content.',
			'No quotation marks around the text, no emojis, no hashtags, no clickbait, no ALL CAPS.',
			'Return JSON only, matching the schema: {"suggestions": [...]} with exactly ' . $count . ' ' . ( 1 === $count ? 'string' : 'different strings' ) . '.',
		);
		switch ( $field ) {
			case 'title':
				$task    = 'Suggest SEO titles (the <title> shown in search results) for this page.';
				$rules[] = 'Each title at most ' . $spec['max'] . ' characters including spaces. Do not add the website name; it is appended automatically.';
				break;
			case 'description':
				$task    = 'Suggest meta descriptions (the snippet text shown in search results) for this page.';
				$rules[] = 'Each description between ' . $spec['min'] . ' and ' . $spec['max'] . ' characters including spaces, one or two complete sentences that make people want to click.';
				break;
			case 'og_title':
				$task    = 'Suggest titles for sharing this page on social networks (Open Graph title).';
				$rules[] = 'Each title at most ' . $spec['max'] . ' characters including spaces, natural and inviting.';
				break;
			case 'og_description':
				$task    = 'Suggest descriptions for sharing this page on social networks (Open Graph description).';
				$rules[] = 'Each description at most ' . $spec['max'] . ' characters including spaces.';
				break;
			default:
				$task    = 'Write the alternative text (alt attribute) for this image.';
				$rules[] = 'One factual sentence of at most ' . $spec['max'] . ' characters that describes what the image shows for people who cannot see it. Do not start with "Image of" or "Picture of".';
				break;
		}
		$keyword = trim( (string) ( $ctx['keyword'] ?? '' ) );
		if ( '' !== $keyword && 'alt' !== $field ) {
			$rules[] = 'Use the focus keyword "' . $keyword . '" naturally, preferably near the beginning.';
		}

		$system = 'You help a website editor with search engine optimisation. ' . $task . "\nRules:\n- " . implode( "\n- ", $rules );

		$parts = array();
		if ( '' !== $site ) {
			$parts[] = 'Website: ' . $site;
		}
		if ( 'alt' === $field ) {
			if ( '' !== (string) ( $ctx['filename'] ?? '' ) ) {
				$parts[] = 'File name: ' . $ctx['filename'];
			}
			if ( '' !== trim( (string) ( $ctx['title'] ?? '' ) ) ) {
				$parts[] = 'Used on the page: ' . trim( (string) $ctx['title'] );
			}
		} else {
			if ( '' !== (string) ( $ctx['post_type'] ?? '' ) ) {
				$parts[] = 'Content type: ' . $ctx['post_type'];
			}
			$parts[] = 'Page title: ' . trim( (string) ( $ctx['title'] ?? '' ) );
			if ( '' !== $keyword ) {
				$parts[] = 'Focus keyword: ' . $keyword;
			}
			$parts[] = "Content:\n" . trim( (string) ( $ctx['content'] ?? '' ) );
		}

		$image = null;
		if ( 'alt' === $field && ! empty( $ctx['image']['data'] ) ) {
			$image = array(
				'mime' => (string) $ctx['image']['mime'],
				'data' => (string) $ctx['image']['data'],
			);
		}

		return array(
			'system' => $system,
			'user'   => implode( "\n\n", $parts ),
			'image'  => $image,
			'schema' => self::schema(),
			'field'  => (string) $field,
			'count'  => $count,
		);
	}

	/**
	 * Antwort saeubern: nur Text, ohne Anfuehrungszeichen, Laenge hart begrenzt.
	 *
	 * @param mixed  $suggestions Liste aus der Antwort.
	 * @param string $field       Feld.
	 * @param int    $count       Hoechstens so viele (0 = Vorgabe des Felds).
	 * @return array<int, string>
	 */
	public static function clean( $suggestions, $field, $count = 0 ) {
		$spec  = self::FIELDS[ $field ] ?? self::FIELDS['title'];
		$spec['count'] = $count > 0 ? min( (int) $spec['count'], (int) $count ) : (int) $spec['count'];
		$limit = (int) ceil( $spec['max'] * 1.15 );
		$out   = array();
		foreach ( (array) $suggestions as $text ) {
			if ( ! is_string( $text ) ) {
				continue;
			}
			$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
			$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
			$text = trim( $text, " \"'„“”‚‘’«»‹›" );
			if ( '' === $text ) {
				continue;
			}
			if ( mb_strlen( $text ) > $limit ) {
				$cut  = mb_substr( $text, 0, $limit );
				$pos  = mb_strrpos( $cut, ' ' );
				$text = rtrim( false !== $pos && $pos > $limit / 2 ? mb_substr( $cut, 0, $pos ) : $cut, ' ,;:-–' ) . '…';
			}
			if ( ! in_array( $text, $out, true ) ) {
				$out[] = $text;
			}
			if ( count( $out ) >= $spec['count'] ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * JSON-Text einer Antwort in die Liste der Vorschlaege. Duldet Code-Zaeune.
	 *
	 * @param string $text Antworttext.
	 * @return array<int, string>|null Null bei kaputtem JSON.
	 */
	public static function decode( $text ) {
		$text = trim( (string) $text );
		if ( 1 === preg_match( '/^```(?:json)?\s*(.*?)\s*```$/s', $text, $m ) ) {
			$text = $m[1];
		}
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) || ! isset( $data['suggestions'] ) || ! is_array( $data['suggestions'] ) ) {
			return null;
		}

		return array_values( array_filter( $data['suggestions'], 'is_string' ) );
	}
}
