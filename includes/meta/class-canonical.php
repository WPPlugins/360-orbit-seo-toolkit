<?php

/**
 * Canonical-Adresse (SPEC-seo-toolkit-meta.md, Abschnitte 2 und 3).
 *
 * decide() und is_absolute() sind reine Logik. Regeln: nie bei noindex;
 * ein eingetragenes Feld gewinnt, wenn es eine absolute http(s)-Adresse ist;
 * Seite 2+ zeigt auf sich selbst; sonst die Adresse des Objekts.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Canonical {

	/**
	 * @param array $inputs {
	 *     @type bool   $noindex    Ergebnis der Robots-Entscheidung.
	 *     @type string $field      Feld `_wp360_st_canonical`.
	 *     @type string $object_url Adresse des Objekts (Seite 1).
	 *     @type int    $page       Aktuelle Seite (1 = erste).
	 *     @type string $paged_url  Adresse der aktuellen Seite bei Seite 2+.
	 * }
	 * @return string Leer = kein Canonical.
	 */
	public static function decide( array $inputs ) {
		if ( ! empty( $inputs['noindex'] ) ) {
			return '';
		}
		$field = isset( $inputs['field'] ) ? trim( (string) $inputs['field'] ) : '';
		if ( self::is_absolute( $field ) ) {
			return $field;
		}
		$page      = max( 1, (int) ( $inputs['page'] ?? 1 ) );
		$paged_url = isset( $inputs['paged_url'] ) ? (string) $inputs['paged_url'] : '';
		if ( $page > 1 && self::is_absolute( $paged_url ) ) {
			return $paged_url;
		}
		$url = isset( $inputs['object_url'] ) ? (string) $inputs['object_url'] : '';

		return self::is_absolute( $url ) ? $url : '';
	}

	/**
	 * Adresse von Seite 2+ eines Archivs aus seiner Adresse, ohne die Parameter der
	 * Anfrage (sonst stuende z. B. ?utm_source im Canonical). Reine Logik.
	 *
	 * @param string $url    Adresse von Seite 1.
	 * @param int    $page   Seite.
	 * @param bool   $pretty Permalinks mit Woertern (sonst ?paged=).
	 * @param string $base   Paginierungs-Basis, Standard 'page'.
	 * @param bool   $slash  Permalinks enden mit Schraegstrich.
	 * @return string
	 */
	public static function paged_url( $url, $page, $pretty = true, $base = 'page', $slash = true ) {
		$url  = (string) $url;
		$page = (int) $page;
		if ( '' === $url || $page < 2 ) {
			return $url;
		}
		$query = '';
		$pos   = strpos( $url, '?' );
		if ( false !== $pos ) {
			$query = substr( $url, $pos );
			$url   = substr( $url, 0, $pos );
		}
		if ( ! $pretty ) {
			return $url . ( '' !== $query ? $query . '&' : '?' ) . 'paged=' . $page;
		}

		return rtrim( $url, '/' ) . '/' . $base . '/' . $page . ( $slash ? '/' : '' ) . $query;
	}

	/**
	 * Absolute http(s)-Adresse mit Host, ohne Leerzeichen und spitze Klammern.
	 *
	 * @param string $url Adresse.
	 * @return bool
	 */
	public static function is_absolute( $url ) {
		return 1 === preg_match( '#^https?://[^/\s<>"\'?\#]+(?:[/?\#][^\s<>"\']*)?$#i', (string) $url );
	}

	/**
	 * Bereinigt das Feld: nur absolute Adressen, sonst leer (wird dann geloescht).
	 *
	 * @param mixed $value Eingabe.
	 * @return string
	 */
	public static function sanitize_field( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( ! self::is_absolute( $value ) ) {
			return '';
		}

		return function_exists( 'esc_url_raw' ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : $value;
	}
}
