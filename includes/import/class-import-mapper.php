<?php

/**
 * Zuordnung neutral → Toolkit (SPEC-seo-toolkit-import.md, Abschnitte 3 und 6). Reine Logik.
 *
 * Jede Quelle liefert dieselben neutralen Formate; T28 haengt weitere Quellen daran.
 *
 * Objekt (Beitrag, Term, Benutzer), alle Schluessel optional:
 * - title, description, canonical, og_title, og_description, x_title, x_description: string
 * - og_image, x_image: array{id: int, url: string} (die Engine sucht vorher zur
 *   Adresse den Anhang; ohne ID wird das Bild nicht uebernommen, weil die
 *   Felder nur Anhang-IDs speichern)
 * - robots: array mit noindex, nofollow, noarchive, nosnippet, noimageindex (bool),
 *   max_snippet, max_video_preview (int), max_image_preview (string)
 * - force_index: bool (Quelle erzwingt Indexieren; das Toolkit kennt das nicht)
 * - keywords: array<int, array{keyword: string, synonyms: string}>
 * - primary_terms: array<string, int> Taxonomie => Term
 * - schema_page_type, schema_article_type: string
 *
 * Einstellungen: Pfad => Wert, Pfad = Abschnitt.Schluessel[.Unterschluessel …],
 * z. B. 'core.separator', 'meta.templates.post:post.title',
 * 'core.indexing.post_types.page'. Texte in 'meta.templates.*' werden uebersetzt.
 *
 * Weiterleitung: id (in der Quelle), source, match (exact, regex, contains,
 * start, end), target, code, enabled, case_sensitive, hits, last_hit.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Mapper {

	/** Felder je Objektart (Meta-Schluessel ohne Praefix). */
	const POST_FIELDS = array( 'title', 'description', 'canonical', 'robots', 'og_title', 'og_description', 'og_image', 'x_title', 'x_description', 'x_image' );

	const TERM_FIELDS = array( 'title', 'description', 'canonical', 'robots', 'og_image' );

	const USER_FIELDS = array( 'title', 'description', 'robots' );

	/** Textfelder mit Variablen. */
	const TEXT_FIELDS = array( 'title', 'description', 'og_title', 'og_description', 'x_title', 'x_description' );

	/** Pfade der Einstellungen, deren Wert ein Text mit Variablen ist (Anfang des Pfads). */
	const TEMPLATE_PATH = 'meta.templates.';

	/** Trennzeichen, die das Toolkit anbietet (Wp360_Seo_Toolkit_Admin::SEPARATORS). */
	const SEPARATORS = array( '–', '-', '|', '·', '•', '»', '/' );

	/**
	 * Objekt in Toolkit-Felder.
	 *
	 * @param string $type    post, term, user.
	 * @param array  $neutral Neutrales Objekt.
	 * @param string $source  Quelle (fuer die Variablen).
	 * @return array{fields: array<string, mixed>, notes: array<string, array<int, string>>, dropped: array<string, array<int, string>>}
	 *         fields: Meta-Schluessel => bereinigter Wert; notes: Feld => Hinweise
	 *         (force_index, image_missing, schema_unknown); dropped: Feld => entfernte Variablen.
	 */
	public static function object( $type, array $neutral, $source ) {
		$prefix  = Wp360_Seo_Toolkit_Fields::PREFIX;
		$allowed = 'post' === $type ? self::POST_FIELDS : ( 'term' === $type ? self::TERM_FIELDS : self::USER_FIELDS );
		$kinds   = Wp360_Seo_Toolkit_Fields::fields_for( $type );
		$fields  = array();
		$notes   = array();
		$dropped = array();

		foreach ( $allowed as $name ) {
			$key = $prefix . $name;
			if ( 'robots' === $name ) {
				$robots = self::robots( $neutral['robots'] ?? array() );
				if ( null !== $robots ) {
					$fields[ $key ] = $robots;
				}
				if ( ! empty( $neutral['force_index'] ) ) {
					$notes[ $key ][] = 'force_index';
				}
				continue;
			}
			if ( in_array( $name, array( 'og_image', 'x_image' ), true ) ) {
				$image = is_array( $neutral[ $name ] ?? null ) ? $neutral[ $name ] : array();
				$id    = (int) ( $image['id'] ?? 0 );
				if ( $id > 0 ) {
					$fields[ $key ] = $id;
				} elseif ( '' !== trim( (string) ( $image['url'] ?? '' ) ) ) {
					$notes[ $key ][] = 'image_missing';
				}
				continue;
			}
			$raw = $neutral[ $name ] ?? '';
			if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
				continue;
			}
			if ( in_array( $name, self::TEXT_FIELDS, true ) ) {
				$translated = Wp360_Seo_Toolkit_Import_Variables::translate( $source, $raw );
				$raw        = $translated['text'];
				if ( $translated['dropped'] ) {
					$dropped[ $key ] = $translated['dropped'];
				}
			}
			$value = Wp360_Seo_Toolkit_Fields::sanitize( $kinds[ $name ], $raw );
			if ( ! Wp360_Seo_Toolkit_Fields::is_empty( $kinds[ $name ], $value ) ) {
				$fields[ $key ] = $value;
			}
		}

		if ( 'post' === $type ) {
			$keywords = Wp360_Seo_Toolkit_Analysis::clean_keywords( $neutral['keywords'] ?? array() );
			if ( $keywords ) {
				$fields[ $prefix . Wp360_Seo_Toolkit_Analysis::KEYWORDS ] = $keywords;
			}
			foreach ( (array) ( $neutral['primary_terms'] ?? array() ) as $taxonomy => $term ) {
				if ( is_string( $taxonomy ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $taxonomy ) && (int) $term > 0 ) {
					$fields[ Wp360_Seo_Toolkit_Primary_Term::META . $taxonomy ] = (int) $term;
				}
			}
			foreach ( Wp360_Seo_Toolkit_Schema_Editor::FIELDS as $field ) {
				$value = trim( (string) ( $neutral[ $field ] ?? '' ) );
				if ( '' === $value ) {
					continue;
				}
				if ( in_array( $value, Wp360_Seo_Toolkit_Schema_Editor::choices( $field ), true ) ) {
					$fields[ $prefix . $field ] = $value;
				} else {
					$notes[ $prefix . $field ][] = 'schema_unknown:' . $value;
				}
			}
		}

		return array(
			'fields'  => $fields,
			'notes'   => $notes,
			'dropped' => $dropped,
		);
	}

	/**
	 * Robots der Quelle in das Feld des Toolkit; null, wenn alles auf Standard steht.
	 *
	 * @param mixed $robots Neutrale Robots.
	 * @return array|null
	 */
	public static function robots( $robots ) {
		if ( ! is_array( $robots ) || ! $robots ) {
			return null;
		}
		$field = Wp360_Seo_Toolkit_Robots::sanitize_field( $robots );

		return Wp360_Seo_Toolkit_Robots::is_empty_field( $field ) ? null : $field;
	}

	/**
	 * Modul, das ein Feld braucht (ohne gestartetes Modul wird es nicht uebernommen).
	 *
	 * @param string $meta_key Meta-Schluessel.
	 * @return string
	 */
	public static function module_of( $meta_key ) {
		$prefix = Wp360_Seo_Toolkit_Fields::PREFIX;
		if ( $prefix . Wp360_Seo_Toolkit_Analysis::KEYWORDS === $meta_key ) {
			return 'analysis';
		}
		if ( 0 === strpos( $meta_key, Wp360_Seo_Toolkit_Primary_Term::META ) || 0 === strpos( $meta_key, $prefix . 'schema_' ) ) {
			return 'schema';
		}

		return 'meta';
	}

	/**
	 * Einstellungen der Quelle in Toolkit-Werte.
	 *
	 * @param array  $neutral Pfad => Wert.
	 * @param string $source  Quelle.
	 * @return array<string, array{value: mixed, notes: array<int, string>, dropped: array<int, string>}>
	 *         Pfade mit value null werden nicht uebernommen (Hinweis in notes).
	 */
	public static function settings( array $neutral, $source ) {
		$out = array();
		foreach ( $neutral as $path => $value ) {
			$path  = (string) $path;
			$entry = array(
				'value'   => $value,
				'notes'   => array(),
				'dropped' => array(),
			);
			if ( 0 === strpos( $path, self::TEMPLATE_PATH ) ) {
				$translated       = Wp360_Seo_Toolkit_Import_Variables::translate( $source, $value );
				$entry['value']   = $translated['text'];
				$entry['dropped'] = $translated['dropped'];
				if ( '' === $entry['value'] ) {
					continue;
				}
			} elseif ( 'core.separator' === $path ) {
				$separator = html_entity_decode( trim( (string) $value ), ENT_QUOTES, 'UTF-8' );
				if ( ! in_array( $separator, self::SEPARATORS, true ) ) {
					$entry['value']   = null;
					$entry['notes'][] = 'separator_unknown:' . $separator;
				} else {
					$entry['value'] = $separator;
				}
			} elseif ( is_string( $value ) ) {
				$entry['value'] = trim( $value );
				if ( '' === $entry['value'] ) {
					continue;
				}
			}
			$out[ $path ] = $entry;
		}

		return $out;
	}

	/**
	 * Weiterleitung der Quelle. Exakte Regeln pruefen danach die Formulare von
	 * `redirects`; Regex und Platzhalter werden als Regex gespeichert;
	 * Redirect_Pattern_Rules::import_pattern() schaltet gueltige ein (Free seit 1.0.2).
	 *
	 * @param array $rule Neutrale Weiterleitung.
	 * @return array{kind: string, source: string, target: string, code: int, enabled: bool, case_sensitive: bool, hits: int, last_hit: string|null, note: string, error: string}
	 */
	public static function redirect( array $rule ) {
		$match  = (string) ( $rule['match'] ?? 'exact' );
		$source = trim( (string) ( $rule['source'] ?? '' ) );
		$code   = (int) ( $rule['code'] ?? 301 );
		$out    = array(
			'kind'           => 'exact',
			'source'         => $source,
			'target'         => trim( (string) ( $rule['target'] ?? '' ) ),
			'code'           => $code,
			'enabled'        => ! array_key_exists( 'enabled', $rule ) || (bool) $rule['enabled'],
			'case_sensitive' => ! empty( $rule['case_sensitive'] ),
			'hits'           => max( 0, (int) ( $rule['hits'] ?? 0 ) ),
			'last_hit'       => self::datetime( $rule['last_hit'] ?? null ),
			'note'           => '',
			'error'          => '',
		);
		if ( '' === $source ) {
			$out['error'] = 'source';
			return $out;
		}
		if ( ! in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::CODES, true ) ) {
			$out['error'] = 'code';
			return $out;
		}
		if ( 'exact' === $match ) {
			return $out;
		}

		$quoted = preg_quote( ltrim( $source, '/' ), '#' );
		switch ( $match ) {
			case 'contains':
				$pattern = $quoted;
				break;
			case 'start':
				$pattern = '^' . $quoted;
				break;
			case 'end':
				$pattern = $quoted . '$';
				break;
			case 'regex':
				$pattern = $source;
				break;
			default:
				// Quellen melden Unpassendes als Art:Wert (condition:login, logged:only_logged_in, action:random).
				$kind         = strstr( $match, ':', true );
				$out['error'] = in_array( $kind, array( 'condition', 'logged', 'action' ), true ) ? $kind : 'match';
				return $out;
		}
		$out['kind']    = 'regex';
		$out['source']  = $pattern;
		$out['enabled'] = false;
		$out['note']    = 'pattern';

		return $out;
	}

	/**
	 * @param mixed $value Zeitpunkt der Quelle.
	 * @return string|null MySQL-Datum oder null bei leer/ungueltig.
	 */
	public static function datetime( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		// Redirection schreibt 1970-01-01 fuer „nie benutzt“.
		if ( '' === $value || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) || (int) substr( $value, 0, 4 ) < 1971 ) {
			return null;
		}

		return $value;
	}

	/**
	 * Wert an einem Pfad in einem verschachtelten Array.
	 *
	 * @param array  $data Werte.
	 * @param string $path Pfad ohne Abschnitt (Schluessel.Unterschluessel).
	 * @return mixed null, wenn es den Pfad nicht gibt.
	 */
	public static function get_path( array $data, $path ) {
		foreach ( explode( '.', (string) $path ) as $part ) {
			if ( ! is_array( $data ) || ! array_key_exists( $part, $data ) ) {
				return null;
			}
			$data = $data[ $part ];
		}

		return $data;
	}

	/**
	 * Wert an einem Pfad setzen.
	 *
	 * @param array  $data  Werte.
	 * @param string $path  Pfad ohne Abschnitt.
	 * @param mixed  $value Wert; null entfernt den Schluessel.
	 * @return array
	 */
	public static function set_path( array $data, $path, $value ) {
		$parts = explode( '.', (string) $path );
		$last  = array_pop( $parts );
		$ref   = &$data;
		foreach ( $parts as $part ) {
			if ( ! isset( $ref[ $part ] ) || ! is_array( $ref[ $part ] ) ) {
				$ref[ $part ] = array();
			}
			$ref = &$ref[ $part ];
		}
		if ( null === $value ) {
			unset( $ref[ $last ] );
		} else {
			$ref[ $last ] = $value;
		}
		unset( $ref );

		return $data;
	}

	/**
	 * Ob eine Einstellung schon vom Nutzer belegt ist: Sie weicht vom Standard ab.
	 * Vorlagen gelten auch dann als frei, wenn sie der eingebauten Vorlage gleichen.
	 *
	 * @param mixed $current  Aktueller Wert (null = nicht gesetzt).
	 * @param mixed $default  Standardwert (null = keiner).
	 * @param mixed $builtin  Eingebaute Vorlage (nur bei Vorlagen), sonst null.
	 * @return bool
	 */
	public static function setting_taken( $current, $default, $builtin = null ) {
		if ( null === $current || '' === $current || array() === $current ) {
			return false;
		}
		if ( null !== $builtin && (string) $builtin === (string) $current ) {
			return false;
		}

		return $current !== $default;
	}

	/**
	 * Zelle fuer den CSV-Bericht: Werte, die mit = + - @ (oder Tab/CR) beginnen,
	 * bekommen ein Hochkomma (keine Formeln in Tabellenprogrammen).
	 *
	 * @param mixed $value Wert.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		if ( ! is_scalar( $value ) ) {
			$value = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Rueckfall ohne WordPress.
		}
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			$value = "'" . $value;
		}

		return $value;
	}
}

