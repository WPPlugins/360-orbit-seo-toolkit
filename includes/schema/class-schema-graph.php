<?php

/**
 * JSON-LD-Graph (SPEC-seo-toolkit-schema.md, Abschnitt 3). Reine Logik.
 *
 * - Knoten mit derselben `@id` werden zusammengefuehrt (z. B. die Person der
 *   Website ist zugleich Autor des Beitrags); vorhandene Werte gewinnen,
 *   Listen wie `sameAs` werden vereinigt.
 * - Verweise (`{"@id": …}`) zeigen nur auf Knoten im selben Graph; andere
 *   werden entfernt, auch verschachtelt. Was danach leer ist, faellt weg.
 * - Leere Werte ("", null, leere Listen) werden weggelassen.
 * - Kodierung ohne Escapen von / und Unicode, `</` wird maskiert.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Schema_Graph {

	/**
	 * @param string $id Ziel.
	 * @return array{@id: string} Verweis.
	 */
	public static function ref( $id ) {
		return array( '@id' => (string) $id );
	}

	/**
	 * Kennung einer Person: Hash aus Benutzer-ID und Website-Adresse, nie E-Mail oder Login.
	 *
	 * @param string $home    Startadresse.
	 * @param int    $user_id Benutzer.
	 * @return string `{home}#/schema/person/{hash}`.
	 */
	public static function person_id( $home, $user_id ) {
		return $home . '#/schema/person/' . substr( hash( 'sha256', $home . '|' . (int) $user_id ), 0, 32 );
	}

	/**
	 * @param array<int, array> $nodes Knoten aller Pieces (nach deren Filtern).
	 * @return array{@context: string, @graph: array<int, array>}
	 */
	public static function build( array $nodes ) {
		$merged = array();
		$loose  = array();
		foreach ( $nodes as $node ) {
			$node = self::clean( $node );
			if ( ! is_array( $node ) || empty( $node['@type'] ) ) {
				continue;
			}
			$id = isset( $node['@id'] ) ? (string) $node['@id'] : '';
			if ( '' === $id ) {
				$loose[] = $node;
			} elseif ( isset( $merged[ $id ] ) ) {
				$merged[ $id ] = self::merge( $merged[ $id ], $node );
			} else {
				$merged[ $id ] = $node;
			}
		}
		$known = array_fill_keys( array_keys( $merged ), true );
		$graph = array();
		foreach ( array_merge( array_values( $merged ), $loose ) as $node ) {
			$node = self::clean( self::prune( $node, $known ) );
			if ( is_array( $node ) && ! empty( $node['@type'] ) ) {
				$graph[] = $node;
			}
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Zwei Knoten derselben `@id`: vorhandene Werte gewinnen, Listen vereinigen.
	 *
	 * @param array $a Bisher.
	 * @param array $b Neu.
	 * @return array
	 */
	private static function merge( array $a, array $b ) {
		foreach ( $b as $key => $value ) {
			if ( ! array_key_exists( $key, $a ) ) {
				$a[ $key ] = $value;
			} elseif ( is_array( $a[ $key ] ) && is_array( $value ) && self::is_list( $a[ $key ] ) && self::is_list( $value ) ) {
				$a[ $key ] = array_values( array_unique( array_merge( $a[ $key ], $value ), SORT_REGULAR ) );
			}
		}

		return $a;
	}

	/**
	 * @param array $value Wert.
	 * @return bool Liste mit Schluesseln 0..n-1.
	 */
	private static function is_list( array $value ) {
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Verweise auf unbekannte Knoten entfernen, rekursiv.
	 *
	 * @param mixed               $value Wert.
	 * @param array<string, true> $known Vorhandene `@id`.
	 * @return mixed null, wenn der Wert ein Verweis ins Leere ist.
	 */
	private static function prune( $value, array $known ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( 1 === count( $value ) && isset( $value['@id'] ) ) {
			return isset( $known[ (string) $value['@id'] ] ) ? $value : null;
		}
		$list = self::is_list( $value );
		foreach ( $value as $key => $item ) {
			$item = self::prune( $item, $known );
			if ( null === $item ) {
				unset( $value[ $key ] );
			} else {
				$value[ $key ] = $item;
			}
		}

		return $list ? array_values( $value ) : $value;
	}

	/**
	 * Leere Werte entfernen, rekursiv.
	 *
	 * @param mixed $value Wert.
	 * @return mixed null, wenn leer.
	 */
	private static function clean( $value ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
			return '' === $value ? null : $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$list = self::is_list( $value );
		foreach ( $value as $key => $item ) {
			$item = self::clean( $item );
			if ( null === $item ) {
				unset( $value[ $key ] );
			} else {
				$value[ $key ] = $item;
			}
		}
		if ( ! $value ) {
			return null;
		}

		return $list ? array_values( $value ) : $value;
	}

	/**
	 * @param array $graph Graph.
	 * @return string JSON fuer <script type="application/ld+json">.
	 */
	public static function encode( array $graph ) {
		// JSON_HEX_TAG: < und > als \u003C und \u003E, damit weder </script> noch <!-- oder <script das Skript-Element stoeren.
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;

		return (string) ( function_exists( 'wp_json_encode' ) ? wp_json_encode( $graph, $flags ) : json_encode( $graph, $flags ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Rueckfall ohne WordPress (Unit-Tests).
	}
}
