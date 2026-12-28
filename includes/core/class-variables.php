<?php

/**
 * Variablen in Titel- und Beschreibungs-Vorlagen (SPEC-seo-toolkit-core.md, Abschnitt 4).
 *
 * Reine Logik ohne WordPress-Aufrufe. Den Kontext (Variable => Wert) baut
 * Wp360_Seo_Toolkit_Variables_Context aus dem aktuellen Objekt.
 *
 * Regeln:
 * 1. Unbekannte Variablen und leere Werte werden entfernt.
 * 2. Danach werden doppelte Trennzeichen und Leerzeichen zusammengezogen und
 *    Trennzeichen am Anfang und Ende entfernt („ – Firma“ wird „Firma“).
 * 3. Die Ersetzung escaped nicht (das geschieht bei der Ausgabe); Werte werden
 *    aber von HTML und Shortcodes befreit.
 * 4. Keine Rekursion: Ein Wert, der selbst `%title%` enthaelt, bleibt so stehen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Variables {

	/** Alle eingebauten Variablen (ohne `cf_…`), fuer Hilfetexte und Tests. */
	const NAMES = array(
		'title',
		'sitename',
		'sitedesc',
		'sep',
		'excerpt',
		'category',
		'tag',
		'term',
		'term_description',
		'pt_single',
		'pt_plural',
		'author',
		'date',
		'modified',
		'currentyear',
		'currentmonth',
		'page',
		'searchphrase',
	);

	/** Laenge des Ersatz-Auszugs aus dem Inhalt. */
	const EXCERPT_LENGTH = 160;

	/**
	 * Ersetzt die Variablen einer Vorlage.
	 *
	 * @param string $template Vorlage, z. B. '%title% %sep% %sitename%'.
	 * @param array  $context  Variable => Wert. Zusaetzlich 'cf' als Array
	 *                         (Schluessel => Wert) oder callable( $key ): mixed.
	 * @return string
	 */
	public static function replace( $template, array $context ) {
		$template = (string) $template;
		if ( '' === $template ) {
			return '';
		}

		// Ein einziger Durchlauf: Ersetzte Werte werden nie erneut untersucht (Regel 4).
		$out = preg_replace_callback(
			'/%([a-z][a-z_]*|cf_[A-Za-z0-9_-]+)%/',
			static function ( $match ) use ( $context ) {
				return self::value( $match[1], $context );
			},
			$template
		);

		return self::tidy( (string) $out, (string) ( $context['sep'] ?? '' ) );
	}

	/**
	 * Bereinigter Wert einer Variable, leer wenn unbekannt.
	 *
	 * @param string $name    Variable ohne Prozentzeichen.
	 * @param array  $context Kontext.
	 * @return string
	 */
	private static function value( $name, array $context ) {
		if ( 0 === strpos( $name, 'cf_' ) ) {
			return self::custom_field( substr( $name, 3 ), $context['cf'] ?? array() );
		}
		if ( 'cf' === $name || ! array_key_exists( $name, $context ) ) {
			return '';
		}
		$value = $context[ $name ];
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return 'sep' === $name ? trim( (string) $value ) : self::clean( (string) $value );
	}

	/**
	 * Eigenes Feld: nur oeffentliche Schluessel (kein fuehrender Unterstrich), nur Text.
	 *
	 * @param string         $key    Meta-Schluessel.
	 * @param array|callable $source Werte oder Abfrage.
	 * @return string
	 */
	private static function custom_field( $key, $source ) {
		if ( '' === $key || '_' === $key[0] ) {
			return '';
		}
		if ( is_callable( $source ) ) {
			$value = call_user_func( $source, $key );
		} elseif ( is_array( $source ) ) {
			$value = $source[ $key ] ?? '';
		} else {
			$value = '';
		}

		return is_scalar( $value ) && ! is_bool( $value ) ? self::clean( (string) $value ) : '';
	}

	/**
	 * Entfernt HTML, Shortcodes und ueberzaehlige Leerzeichen. Reine Logik.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) $text;
		// Shortcodes samt Inhalt bei umschliessenden ([x]…[/x]), sonst nur das Tag.
		$text = (string) preg_replace( '/\[([a-zA-Z][\w-]*)[^\]]*\].*?\[\/\1\]/s', ' ', $text );
		$text = (string) preg_replace( '/\[\/?[a-zA-Z][\w-]*[^\]]*\]/', ' ', $text );
		$text = (string) preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $text );
		// Vor Zeilenumbruechen und schliessenden Blockelementen ein Leerzeichen, sonst kleben Texte
		// zusammen (FAQ-Block: </summary>, Spalten: </div>, Tabellen: </td>); Inline-Tags nicht („Haus<b>tuer</b>“).
		$text = (string) preg_replace( '#<br\b|</(p|li|h[1-6]|div|summary|details|td|th|tr|dt|dd|blockquote|figcaption|pre|section|article|header|footer|aside|table|ul|ol|dl|figure)\s*>#i', ' $0', $text );
		$text = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Ersatz-Auszug: die ersten 160 Zeichen des bereinigten Inhalts, an einer
	 * Wortgrenze gekuerzt. Reine Logik.
	 *
	 * @param string $content Inhalt (HTML erlaubt).
	 * @param int    $length  Hoechstlaenge in Zeichen.
	 * @return string
	 */
	public static function excerpt_from( $content, $length = self::EXCERPT_LENGTH ) {
		$text = self::clean( $content );
		if ( mb_strlen( $text ) <= $length ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $length + 1 );
		$space = mb_strrpos( $cut, ' ' );
		$cut   = false !== $space && $space > $length / 2 ? mb_substr( $cut, 0, $space ) : mb_substr( $text, 0, $length );

		return rtrim( $cut, " \t,;:-–—" );
	}

	/**
	 * „Seite 2 von 5“, leer auf Seite 1. Reine Logik.
	 *
	 * @param int    $current Aktuelle Seite.
	 * @param int    $total   Seitenzahl (0 = unbekannt).
	 * @param string $format  Uebersetztes Format mit %1$d und %2$d.
	 * @return string
	 */
	public static function page_label( $current, $total, $format = 'Page %1$d of %2$d' ) {
		$current = (int) $current;
		$total   = (int) $total;
		if ( $current < 2 ) {
			return '';
		}

		return sprintf( $format, $current, max( $current, $total ) );
	}

	/**
	 * Zieht Leerzeichen und Trennzeichen zusammen und entfernt sie am Rand. Reine Logik.
	 *
	 * @param string $text Ersetzter Text.
	 * @param string $sep  Trennzeichen.
	 * @return string
	 */
	public static function tidy( $text, $sep ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		$sep  = trim( (string) $sep );
		if ( '' === $sep || '' === $text ) {
			return $text;
		}
		$q    = preg_quote( $sep, '/' );
		$text = (string) preg_replace( '/(?:\s*' . $q . '\s*){2,}/u', ' ' . $sep . ' ', $text );
		$text = (string) preg_replace( '/^(?:\s*' . $q . '\s*)+|(?:\s*' . $q . '\s*)+$/u', '', $text );

		return trim( $text );
	}
}
