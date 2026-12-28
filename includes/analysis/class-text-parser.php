<?php

/**
 * Zerlegt HTML in Text, Absaetze, Ueberschriften, Links und Bilder
 * (SPEC-seo-toolkit-analysis.md, Abschnitt 5). Reine Logik mit DOMDocument,
 * keine Bibliothek. Shortcodes und dynamische Bloecke loest der Aufrufer
 * vorher auf (do_blocks(), do_shortcode()).
 *
 * Grenze: Texte ueber 50.000 Woerter werden nach 50.000 Woertern abgeschnitten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Text_Parser {

	const MAX_WORDS = 50000;

	/** Elemente, die einen eigenen Absatz bilden. */
	const BLOCKS = array( 'p', 'li', 'blockquote', 'td', 'th', 'dd', 'dt', 'figcaption', 'pre', 'summary', 'div' );

	/**
	 * @param string $html HTML des Inhalts.
	 * @param string $home Startadresse (fuer interne Links).
	 * @return array{text: string, paragraphs: array<int, string>, headings: array<int, array{level: int, text: string}>, blocks: array<int, array{type: string, text: string}>, links: array<int, array{href: string, internal: bool, text: string}>, images: array<int, array{src: string, alt: string}>, words: int, truncated: bool}
	 *         blocks: Absaetze und Ueberschriften in Reihenfolge (fuer die Lesbarkeit).
	 */
	public static function parse( $html, $home = '' ) {
		$out = array(
			'text'       => '',
			'paragraphs' => array(),
			'headings'   => array(),
			'blocks'     => array(),
			'links'      => array(),
			'images'     => array(),
			'words'      => 0,
			'truncated'  => false,
		);
		$html = trim( (string) preg_replace( '/<!--.*?-->/s', '', (string) $html ) );
		if ( '' === $html ) {
			return $out;
		}
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		foreach ( array( 'script', 'style', 'noscript', 'template' ) as $tag ) {
			foreach ( iterator_to_array( $doc->getElementsByTagName( $tag ) ) as $node ) {
				$node->parentNode->removeChild( $node );
			}
		}
		$home_host = strtolower( (string) parse_url( (string) $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.

		foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( (string) $a->getAttribute( 'href' ) );
			if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '#^(mailto|tel|javascript):#i', $href ) ) {
				continue;
			}
			$host             = strtolower( (string) parse_url( $href, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
			$out['links'][] = array(
				'href'     => $href,
				'internal' => '' === $host || $host === $home_host,
				'text'     => self::flat( $a->textContent ),
			);
		}
		foreach ( $doc->getElementsByTagName( 'img' ) as $img ) {
			$out['images'][] = array(
				'src' => (string) $img->getAttribute( 'src' ),
				'alt' => self::flat( (string) $img->getAttribute( 'alt' ) ),
			);
		}
		$xpath = new DOMXPath( $doc );
		foreach ( $xpath->query( '//h1|//h2|//h3|//h4|//h5|//h6' ) as $h ) {
			$text = self::flat( $h->textContent );
			if ( '' !== $text ) {
				$out['headings'][] = array(
					'level' => (int) substr( $h->nodeName, 1 ),
					'text'  => $text,
				);
			}
		}

		// Absaetze und Ueberschriften in Reihenfolge; Bloecke ohne eigene Bloecke darin.
		$parts = array();
		$walk  = static function ( DOMNode $node ) use ( &$walk, &$parts ) {
			foreach ( $node->childNodes as $child ) {
				if ( ! $child instanceof DOMElement ) {
					continue;
				}
				$name = strtolower( $child->nodeName );
				if ( preg_match( '/^h[1-6]$/', $name ) ) {
					$parts[] = array(
						'type' => 'heading',
						'text' => self::flat( $child->textContent ),
					);
					continue;
				}
				if ( in_array( $name, self::BLOCKS, true ) && ! self::has_block_child( $child ) ) {
					$parts[] = array(
						'type' => 'paragraph',
						'text' => self::flat( $child->textContent ),
					);
					continue;
				}
				$walk( $child );
			}
		};
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( $body ) {
			$walk( $body );
			// Text direkt im body (ohne Absatz-Tags) als eigener Absatz.
			$loose = '';
			foreach ( $body->childNodes as $child ) {
				if ( XML_TEXT_NODE === $child->nodeType ) {
					$loose .= ' ' . $child->textContent;
				}
			}
			if ( '' !== self::flat( $loose ) ) {
				array_unshift(
					$parts,
					array(
						'type' => 'paragraph',
						'text' => self::flat( $loose ),
					)
				);
			}
		}
		$words = 0;
		$texts = array();
		foreach ( $parts as $part ) {
			if ( '' === $part['text'] ) {
				continue;
			}
			$count = self::count_words( $part['text'] );
			if ( $words + $count > self::MAX_WORDS ) {
				$out['truncated'] = true;
				break;
			}
			$words          += $count;
			$texts[]         = $part['text'];
			$out['blocks'][] = $part;
			if ( 'paragraph' === $part['type'] ) {
				$out['paragraphs'][] = $part['text'];
			}
		}
		$out['text']  = implode( "\n", $texts );
		$out['words'] = $words;

		return $out;
	}

	/**
	 * @param DOMElement $element Element.
	 * @return bool Enthaelt selbst Absatz-Bloecke.
	 */
	private static function has_block_child( DOMElement $element ) {
		foreach ( $element->getElementsByTagName( '*' ) as $inner ) {
			$name = strtolower( $inner->nodeName );
			if ( in_array( $name, self::BLOCKS, true ) || preg_match( '/^h[1-6]$/', $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $text Text.
	 * @return string Eine Zeile ohne doppelte Leerzeichen.
	 */
	public static function flat( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * @param string $text Text.
	 * @return int Woerter (Buchstaben- oder Ziffernfolgen, Bindestrich-Woerter als eines).
	 */
	public static function count_words( $text ) {
		return (int) preg_match_all( '/[\p{L}\p{N}]+(?:[\'’\-\x{2010}\x{2011}][\p{L}\p{N}]+)*/u', (string) $text );
	}

	/**
	 * Saetze eines Textes (Punkt, Frage- und Ausrufezeichen, Zeilenende).
	 *
	 * @param string $text Text.
	 * @return array<int, string>
	 */
	public static function sentences( $text ) {
		// Abkuerzungen schuetzen, sonst endet ein Satz bei „z. B.“ oder „Nr. 5“.
		$mask  = "\u{E001}";
		$text  = (string) preg_replace_callback(
			'/\b(z\. ?B|d\. ?h|u\. ?a|u\. ?U|bzw|ca|Dr|Nr|etc|usw|vgl|ggf|inkl|evtl|Prof|Hr|Fr|St|S|Abs|Art|e\. ?g|i\. ?e|Mr|Mrs|Ms|vs|approx)\./u',
			static function ( $match ) use ( $mask ) {
				return str_replace( '.', $mask, $match[0] );
			},
			(string) $text
		);
		$parts = preg_split( '/(?<=[.!?…])\s+(?=[\p{Lu}\p{N}„"«(])|\n+/u', $text );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( str_replace( $mask, '.', (string) $part ) );
			if ( '' !== $part && self::count_words( $part ) > 0 ) {
				$out[] = $part;
			}
		}

		return $out;
	}
}
