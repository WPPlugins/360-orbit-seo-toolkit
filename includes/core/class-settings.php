<?php

/**
 * Einstellungsspeicher des SEO Toolkit (SPEC-seo-toolkit-core.md, Abschnitt 3).
 *
 * Eine Option `wp360_st_settings` mit einem Abschnitt je Modul (Schluessel =
 * Modul-ID) plus `core`. Jedes Modul meldet seinen Abschnitt mit
 * Standardwerten und Bereinigung an. Gelesen wird immer vollstaendig und
 * bereinigt; unbekannte Schluessel fallen weg. Abschnitte, die gerade nicht
 * angemeldet sind (abgeschaltetes Modul, Free nach Pro), bleiben beim
 * Speichern unangetastet.
 *
 * Die Methoden fill(), merge_into() und sanitize_core() sind reine Logik ohne
 * WordPress-Aufrufe und deshalb im Laravel-Testlauf pruefbar.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Settings {

	const OPTION = 'wp360_st_settings';

	/** Website-Arten fuer den Abschnitt `site`. */
	const SITE_TYPES = array( 'organization', 'person' );

	/** Art der Website aus dem Assistenten (type folgt daraus: person oder organization). */
	const SITE_KINDS = array( 'organization', 'person', 'shop', 'blog', 'local' );

	/**
	 * Angemeldete Abschnitte: ID => array( 'defaults' => array, 'sanitize' => callable|null ).
	 *
	 * @var array<string, array{defaults: array, sanitize: callable|null}>
	 */
	private static $sections = array();

	/** @var array|null Zwischenspeicher der bereinigten Werte fuer diesen Aufruf. */
	private static $cache = null;

	/**
	 * Meldet einen Abschnitt an.
	 *
	 * @param string        $id       Modul-ID (z. B. 'meta').
	 * @param array         $defaults Standardwerte, vollstaendig.
	 * @param callable|null $sanitize Erhaelt die gefuellten Werte, liefert bereinigte Werte.
	 */
	public static function register_section( $id, array $defaults, $sanitize = null ) {
		self::$sections[ $id ] = array(
			'defaults' => $defaults,
			'sanitize' => is_callable( $sanitize ) ? $sanitize : null,
		);
		self::$cache = null;
	}

	/** Meldet den eigenen Abschnitt `core` an (Module ein/aus, Website, Deinstallation). */
	public static function register_core() {
		self::register_section( 'core', self::core_defaults(), array( __CLASS__, 'sanitize_core' ) );
	}

	/** @return array Standardwerte des Abschnitts `core`. */
	public static function core_defaults() {
		return array(
			'modules'                  => array(),
			'site'                     => array(
				'type'       => 'organization',
				'kind'       => 'organization',
				'name'       => '',
				'short_name' => '',
				'logo_id'    => 0,
				'person_id'  => 0,
				'profiles'   => array(),
			),
			'separator'                => '–',
			// Indexierung aus dem Assistenten: post_types/taxonomies (Slug => bool), author_archive (bool).
			// Leer = noch nicht festgelegt; `meta` liest daraus seine Robots-Standards.
			'indexing'                 => array(),
			// Modul => trotz eines anderen SEO-Plugins ausgeben (Standard aus).
			'conflict_override'        => array(),
			// Beim Loeschen des Plugins auch SEO-Felder und Tabellen entfernen
			// (Standard aus, Entscheidung 24.11.2026).
			'remove_data_on_uninstall' => false,
		);
	}

	/**
	 * Bereinigung des Abschnitts `core` (reine Logik bis auf die Textbereinigung,
	 * die bei fehlendem WordPress auf strip_tags zurueckfaellt).
	 *
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize_core( array $values ) {
		$text = static function ( $v ) {
			$v = (string) $v;
			return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $v ) : trim( strip_tags( $v ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
		};

		$modules = array();
		foreach ( (array) $values['modules'] as $id => $on ) {
			if ( is_string( $id ) && 1 === preg_match( '/^[a-z][a-z0-9-]{0,30}$/', $id ) ) {
				$modules[ $id ] = (bool) $on;
			}
		}

		$overrides = array();
		foreach ( (array) $values['conflict_override'] as $id => $on ) {
			if ( in_array( $id, Wp360_Seo_Toolkit_Conflicts::OUTPUT_MODULES, true ) && $on ) {
				$overrides[ $id ] = true;
			}
		}

		$site     = is_array( $values['site'] ) ? $values['site'] : array();
		$profiles = array();
		foreach ( (array) ( $site['profiles'] ?? array() ) as $url ) {
			$url = trim( (string) $url );
			if ( 1 === preg_match( '#^https://[^\s<>"]+$#i', $url ) ) {
				$profiles[] = $url;
			}
		}

		return array(
			'modules'                  => $modules,
			'site'                     => array(
				'type'       => in_array( $site['type'] ?? '', self::SITE_TYPES, true ) ? $site['type'] : 'organization',
				'kind'       => in_array( $site['kind'] ?? '', self::SITE_KINDS, true ) ? $site['kind'] : 'organization',
				'name'       => $text( $site['name'] ?? '' ),
				'short_name' => $text( $site['short_name'] ?? '' ),
				'logo_id'    => max( 0, (int) ( $site['logo_id'] ?? 0 ) ),
				'person_id'  => max( 0, (int) ( $site['person_id'] ?? 0 ) ),
				'profiles'   => array_values( array_unique( array_slice( $profiles, 0, 20 ) ) ),
			),
			'separator'                => mb_substr( $text( $values['separator'] ), 0, 3 ) ?: '–',
			'indexing'                 => self::sanitize_indexing( $values['indexing'] ),
			'conflict_override'        => $overrides,
			'remove_data_on_uninstall' => (bool) $values['remove_data_on_uninstall'],
		);
	}

	/**
	 * Bereinigt die Indexierung aus dem Assistenten. Reine Logik.
	 *
	 * @param mixed $indexing Werte.
	 * @return array
	 */
	public static function sanitize_indexing( $indexing ) {
		if ( ! is_array( $indexing ) || ! $indexing ) {
			return array();
		}
		$out = array();
		foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
			$out[ $group ] = array();
			foreach ( (array) ( $indexing[ $group ] ?? array() ) as $slug => $on ) {
				if ( is_string( $slug ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) ) {
					$out[ $group ][ $slug ] = (bool) $on;
				}
			}
		}
		$out['author_archive'] = ! empty( $indexing['author_archive'] );

		return $out;
	}

	/**
	 * Fuellt Werte mit Standardwerten auf und verwirft unbekannte Schluessel,
	 * eine Ebene tief rekursiv fuer assoziative Untergruppen. Listen (numerische
	 * Arrays) und Werte, deren Standard ein leeres Array ist, werden unveraendert
	 * uebernommen. Reine Logik.
	 *
	 * @param array $defaults Standardwerte.
	 * @param mixed $values   Gespeicherte oder eingegebene Werte.
	 * @return array
	 */
	public static function fill( array $defaults, $values ) {
		$values = is_array( $values ) ? $values : array();
		$out    = array();
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $values ) ) {
				$out[ $key ] = $default;
				continue;
			}
			$value = $values[ $key ];
			// array_values() statt array_is_list(): Plugin Check verlangt dafuer sonst WordPress 6.5.
			if ( is_array( $default ) && array() !== $default && array_values( $default ) !== $default ) {
				$out[ $key ] = self::fill( $default, $value );
			} elseif ( is_array( $default ) ) {
				$out[ $key ] = is_array( $value ) ? $value : $default;
			} else {
				$out[ $key ] = is_array( $value ) ? $default : $value;
			}
		}

		return $out;
	}

	/**
	 * Fuehrt neue Werte eines Abschnitts in den gespeicherten Bestand ein und
	 * laesst alle anderen Abschnitte unberuehrt. Reine Logik.
	 *
	 * @param mixed  $stored  Gespeicherte Option.
	 * @param string $section Abschnitt.
	 * @param array  $values  Bereinigte Werte des Abschnitts.
	 * @return array
	 */
	public static function merge_into( $stored, $section, array $values ) {
		$stored             = is_array( $stored ) ? $stored : array();
		$stored[ $section ] = $values;

		return $stored;
	}

	/**
	 * Bereinigte Werte eines Abschnitts (oder ein einzelner Wert).
	 *
	 * @param string      $section Abschnitt.
	 * @param string|null $key     Optional ein Schluessel.
	 * @return mixed
	 */
	public static function get( $section, $key = null ) {
		$all    = self::all();
		$values = $all[ $section ] ?? array();
		if ( null === $key ) {
			return $values;
		}

		return $values[ $key ] ?? null;
	}

	/** @return array Alle angemeldeten Abschnitte, bereinigt. */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( self::$sections as $id => $section ) {
			$out[ $id ] = self::clean( $id, is_array( $stored ) ? ( $stored[ $id ] ?? array() ) : array() );
		}
		self::$cache = $out;

		return $out;
	}

	/**
	 * Gesendete Formularwerte gleich beim Empfang bereinigen: jeder Text ohne
	 * Tags und ungueltiges UTF-8, Zeilenumbrueche (Listen in Textfeldern) und
	 * Variablen wie %category% bleiben (Fields::keep_percent()). Form und
	 * erlaubte Werte prueft danach die Bereinigung des Abschnitts in save().
	 *
	 * @param mixed                   $values  Formularwerte (wp_unslash()).
	 * @param array<string, callable> $special Eigene Bereinigung fuer Schluessel der obersten Ebene
	 *                                         (z. B. ein ganzes eingefuegtes Meta-Tag der Verifizierung).
	 * @return array
	 */
	public static function clean_input( $values, array $special = array() ) {
		$out = array();
		foreach ( is_array( $values ) ? $values : array() as $key => $value ) {
			$key = is_int( $key ) ? $key : sanitize_text_field( (string) $key );
			if ( isset( $special[ $key ] ) ) {
				$out[ $key ] = map_deep( $value, $special[ $key ] );
			} elseif ( is_array( $value ) ) {
				$out[ $key ] = self::clean_input( $value );
			} else {
				$out[ $key ] = Wp360_Seo_Toolkit_Fields::keep_percent( 'sanitize_textarea_field', (string) $value );
			}
		}

		return $out;
	}

	/**
	 * Speichert einen Abschnitt bereinigt; andere Abschnitte bleiben erhalten.
	 *
	 * @param string $section Abschnitt.
	 * @param mixed  $input   Neue Werte.
	 * @return array Gespeicherte Werte.
	 */
	public static function save( $section, $input ) {
		if ( ! isset( self::$sections[ $section ] ) ) {
			return array();
		}
		$clean = self::clean( $section, $input );
		update_option( self::OPTION, self::merge_into( get_option( self::OPTION, array() ), $section, $clean ), true );
		self::$cache = null;

		return $clean;
	}

	/** Legt die Option mit Standardwerten an, falls es sie noch nicht gibt (Aktivierung). */
	public static function ensure_defaults() {
		if ( false !== get_option( self::OPTION, false ) ) {
			return;
		}
		$defaults = array();
		foreach ( self::$sections as $id => $section ) {
			$defaults[ $id ] = self::clean( $id, array() );
		}
		add_option( self::OPTION, $defaults, '', true );
		self::$cache = null;
	}

	/** Leert den Zwischenspeicher (Tests, nach Migrationen). */
	public static function reset_cache() {
		self::$cache = null;
	}

	/**
	 * @param string $id     Abschnitt.
	 * @param mixed  $values Werte.
	 * @return array
	 */
	private static function clean( $id, $values ) {
		$section = self::$sections[ $id ];
		$filled  = self::fill( $section['defaults'], $values );

		return $section['sanitize'] ? (array) call_user_func( $section['sanitize'], $filled ) : $filled;
	}
}
