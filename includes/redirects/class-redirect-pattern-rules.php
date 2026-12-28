<?php

/**
 * Platzhalter- und Regex-Weiterleitungen (Free seit 1.0.2, vorher Pro).
 *
 * Hoechstens 200 eingeschaltete Muster-Regeln. Die vorbereitete Liste liegt mit
 * Autoload in `wp360_st_redirect_patterns` (rules + failed) und wird bei jeder
 * Aenderung aus Redirect_Store::refresh_counts() neu geschrieben; das Frontend
 * liest nur diese Liste (keine Abfrage). Fehlgeschlagene Regeln (Laufzeitgrenze,
 * Fehler) werden nur beim ersten Mal markiert (ein Schreiben). Pro ergaenzt nur
 * die Gruppen: Regeln ausgeschalteter Gruppen fallen aus Zaehlern und Liste.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirect_Pattern_Rules {

	const PATTERNS = 'wp360_st_redirect_patterns';

	public static function init() {
		if ( is_admin() ) {
			add_action( 'wp360_st_redirect_form_fields', array( __CLASS__, 'render_fields' ), 5 );
		}
	}

	/* ---------------------------------------------------------------- */
	/* Zaehler und Muster-Liste                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * Zaehler mit Muster-Regeln, Muster-Liste neu schreiben.
	 *
	 * @param array $counts Zaehler aus der Tabelle (nur exakt).
	 * @return array{exact: int, regex: int}
	 */
	public static function counts( array $counts ) {
		global $wpdb;
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		$exact = (int) ( $counts['exact'] ?? 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type, case_sensitive, target_type, target, status_code, keep_query FROM %i WHERE enabled = 1 AND match_type IN ('prefix','regex') ORDER BY id ASC LIMIT %d", $table, Wp360_Seo_Toolkit_Redirect_Patterns::MAX ), ARRAY_A );
		$old    = get_option( self::PATTERNS );
		$failed = is_array( $old ) ? (array) ( $old['failed'] ?? array() ) : array();
		$before = array();
		foreach ( is_array( $old ) ? (array) ( $old['rules'] ?? array() ) : array() as $rule ) {
			$before[ (int) $rule['id'] ] = (string) $rule['regex'];
		}
		$rules = array();
		$keep  = array();
		foreach ( $rows as $row ) {
			$regex = Wp360_Seo_Toolkit_Redirect_Patterns::compile( $row['match_type'], $row['source'], ! empty( $row['case_sensitive'] ) );
			if ( '' === $regex ) {
				continue;
			}
			$id      = (int) $row['id'];
			$rules[] = array(
				'id'          => $id,
				'regex'       => $regex,
				'target_type' => (string) $row['target_type'],
				'target'      => (string) $row['target'],
				'status_code' => (int) $row['status_code'],
				'keep_query'  => (int) $row['keep_query'],
			);
			// Markierung bleibt nur, solange der Ausdruck gleich ist.
			if ( isset( $failed[ $id ] ) && ( $before[ $id ] ?? '' ) === $regex ) {
				$keep[ $id ] = $failed[ $id ];
			}
		}
		if ( $rules || $keep ) {
			update_option(
				self::PATTERNS,
				array(
					'rules'  => $rules,
					'failed' => $keep,
				),
				true
			);
		} else {
			delete_option( self::PATTERNS );
		}

		return array(
			'exact' => $exact,
			'regex' => count( $rules ),
		);
	}

	/**
	 * Muster-Regel fuer eine Anfrage (Frontend, ohne Abfrage).
	 *
	 * @param string $path Normalisierter Pfad.
	 * @return array|null Regel mit eingesetztem Ziel.
	 */
	public static function find( $path ) {
		$option = get_option( self::PATTERNS );
		if ( ! is_array( $option ) || empty( $option['rules'] ) ) {
			return null;
		}
		$result = Wp360_Seo_Toolkit_Redirect_Patterns::find( (array) $option['rules'], $path );
		$new    = array_diff( $result['failed'], array_keys( (array) ( $option['failed'] ?? array() ) ) );
		if ( $new ) {
			foreach ( $new as $id ) {
				$option['failed'][ (int) $id ] = time();
			}
			update_option( self::PATTERNS, $option, true );
		}

		return $result['rule'];
	}

	/**
	 * Seiten-Caches ganz leeren (Muster und Gruppen betreffen viele Adressen;
	 * eine einzelne Adresse wie bei exakten Regeln reicht nicht).
	 */
	public static function purge_all() {
		if ( class_exists( 'Wp360_Speed_Optimizer_Page_Cache' ) && method_exists( 'Wp360_Speed_Optimizer_Page_Cache', 'flush_all' ) ) {
			Wp360_Speed_Optimizer_Page_Cache::flush_all();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		/** Weiterleitungen fuer viele Adressen haben sich geaendert (fuer andere Seiten-Caches). */
		do_action( 'wp360_st_redirects_changed_all' );
	}

	/** @return array<int, int> IDs mit Fehler oder Zeitueberschreitung => Zeitpunkt. */
	public static function failed() {
		$option = get_option( self::PATTERNS );

		return is_array( $option ) ? array_map( 'intval', (array) ( $option['failed'] ?? array() ) ) : array();
	}

	/**
	 * Darf das Einschalten weiterer Muster-Regeln sein (Grenze 200)?
	 *
	 * @param array<int, int> $ids Regeln.
	 * @return array<int, int> IDs, die eingeschaltet werden duerfen.
	 */
	public static function allow_enable( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return $ids;
		}
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je ID.
		$patterns = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE enabled = 0 AND match_type <> 'exact' AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") ORDER BY id ASC", array_merge( array( $table ), $ids ) ) ) );
		if ( ! $patterns ) {
			return $ids;
		}
		$room = max( 0, Wp360_Seo_Toolkit_Redirect_Patterns::MAX - self::enabled_patterns() );

		return array_values( array_diff( $ids, array_slice( $patterns, $room ) ) );
	}

	/** @return int Eingeschaltete Muster-Regeln. */
	public static function enabled_patterns() {
		global $wpdb;
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE enabled = 1 AND match_type <> 'exact'", $table ) );
	}

	/* ---------------------------------------------------------------- */
	/* Pruefen und Speichern                                            */
	/* ---------------------------------------------------------------- */

	/**
	 * Zusaetzliche Texte fuer den Reiter.
	 *
	 * @param array<string, string> $messages Texte.
	 * @return array<string, string>
	 */
	public static function messages( array $messages ) {
		return array_merge(
			$messages,
			array(
				'pattern'       => __( 'The regular expression is not valid. Write it without delimiters, for example ^/old/(.*)$', '360-orbit-seo-toolkit' ),
				'pattern_limit' => __( 'At most 200 active pattern and regex redirects. Deactivate one first or save this one as inactive.', '360-orbit-seo-toolkit' ),
				'pattern_loop'  => __( 'The target would be matched by the same rule again. That would be an endless loop.', '360-orbit-seo-toolkit' ),
				'pattern_risky' => __( 'This regular expression can become very slow with some addresses. It is stopped after 20 ms and then marked in the list; better write it more precisely.', '360-orbit-seo-toolkit' ),
			)
		);
	}

	/**
	 * Platzhalter- oder Regex-Regel pruefen (Formular, CSV, WP-CLI, Import).
	 *
	 * @param array $in Eingabe wie Redirects_Tab::prepare() plus match_type.
	 * @param int   $id Eigene ID oder 0.
	 * @return array{errors: array<int, string>, warnings: array<int, string>, data: array, source_path: string}
	 */
	public static function prepare( array $in, $id = 0 ) {
		$type    = in_array( $in['match_type'] ?? '', Wp360_Seo_Toolkit_Redirect_Patterns::TYPES, true ) ? $in['match_type'] : 'regex';
		$code    = (int) ( $in['code'] ?? 301 );
		$case    = ! empty( $in['case_sensitive'] );
		$enabled = ! empty( $in['enabled'] );
		$errors  = array();
		$fail    = static fn ( array $errors ) => array(
			'errors'      => $errors,
			'warnings'    => array(),
			'data'        => array(),
			'source_path' => '',
		);
		$raw = trim( (string) ( $in['source'] ?? '' ) );
		if ( 'prefix' === $type ) {
			$parts  = Wp360_Seo_Toolkit_Redirect_Matcher::parse_source( sanitize_text_field( rtrim( $raw, '*' ) ), home_url( '/' ) );
			$source = $parts ? $parts['path'] : '';
			if ( '' === $source || '/' === $source ) {
				$errors[] = 'source';
			} elseif ( Wp360_Seo_Toolkit_Redirect_Matcher::reserved( $source, Wp360_Seo_Toolkit_Redirect_Handler::reserved_prefixes(), Wp360_Seo_Toolkit_Redirect_Handler::reserved_patterns() ) ) {
				$errors[] = 'reserved';
			}
		} else {
			// Regex nicht wie Text bereinigen (\d, <, > …); nur Steuerzeichen raus.
			$source = mb_substr( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $raw ), 0, 2000 );
			if ( '' === $source ) {
				$errors[] = 'source';
			}
		}
		$regex = '' === $source ? '' : Wp360_Seo_Toolkit_Redirect_Patterns::compile( $type, $source, $case );
		if ( ! $errors && '' === $regex ) {
			$errors[] = 'pattern';
		}
		if ( ! in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::CODES, true ) ) {
			$errors[] = 'code';
		}
		$gone   = in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::GONE, true );
		$target = '';
		if ( ! $gone ) {
			$target = trim( sanitize_text_field( (string) ( $in['target'] ?? '' ) ) );
			if ( preg_match( '#^https?://#i', $target ) ) {
				$target = esc_url_raw( $target, array( 'http', 'https' ) );
			} elseif ( 0 !== strpos( $target, '/' ) || 0 === strpos( $target, '//' ) ) {
				$target = '';
			}
			if ( '' === $target ) {
				$errors[] = 'target';
			}
		}
		if ( ! $errors && ! $gone && Wp360_Seo_Toolkit_Redirect_Patterns::loops( $regex, $target ) ) {
			$errors[] = 'pattern_loop';
		}
		if ( ! $errors && $enabled ) {
			$old = $id ? Wp360_Seo_Toolkit_Redirect_Store::get( (int) $id ) : null;
			$was = $old && ! empty( $old['enabled'] ) && 'exact' !== $old['match_type'];
			if ( ! $was && self::enabled_patterns() >= Wp360_Seo_Toolkit_Redirect_Patterns::MAX ) {
				$errors[] = 'pattern_limit';
			}
		}
		if ( $errors ) {
			return $fail( array_values( array_unique( $errors ) ) );
		}
		$warnings = array();
		if ( 'regex' === $type && Wp360_Seo_Toolkit_Redirect_Patterns::risky( $regex ) ) {
			$warnings[] = 'pattern_risky';
		}
		if ( in_array( $code, array( 301, 308 ), true ) ) {
			$warnings[] = 'permanent';
		}

		return array(
			'errors'      => array(),
			'warnings'    => $warnings,
			'source_path' => '',
			'data'        => array(
				'source'         => $source,
				'source_hash'    => md5( $source ),
				'match_type'     => $type,
				'case_sensitive' => $case ? 1 : 0,
				'target_type'    => $gone ? 'none' : 'url',
				'target'         => mb_substr( $target, 0, 2000 ),
				'status_code'    => $code,
				'keep_query'     => ! empty( $in['keep_query'] ) ? 1 : 0,
				'enabled'        => $enabled ? 1 : 0,
				'origin'         => $id ? ( (string) ( Wp360_Seo_Toolkit_Redirect_Store::get( (int) $id )['origin'] ?? 'manual' ) ) : (string) ( $in['origin'] ?? 'manual' ),
				'note'           => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 500 ),
			),
		);
	}

	/**
	 * Vorschau der Treffer (Formular-Knopf „Vorschau“): Pfade aus dem 404-Monitor
	 * und Quellen exakter Regeln.
	 *
	 * @param array $in Eingabe.
	 * @return array{errors: array<int, string>, count: int, examples: array<int, array>}
	 */
	public static function preview( array $in ) {
		global $wpdb;
		$prepared = self::prepare( array_merge( $in, array( 'enabled' => 0 ) ) );
		if ( $prepared['errors'] ) {
			return array(
				'errors'   => $prepared['errors'],
				'count'    => 0,
				'examples' => array(),
			);
		}
		$data  = $prepared['data'];
		$regex = Wp360_Seo_Toolkit_Redirect_Patterns::compile( $data['match_type'], $data['source'], ! empty( $data['case_sensitive'] ) );
		$wpdb->suppress_errors( true );
		$monitor = Wp360_Seo_Toolkit_404_Monitor::table();
		$rules   = Wp360_Seo_Toolkit_Redirect_Store::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabellen.
		$paths = array_merge(
			(array) $wpdb->get_col( $wpdb->prepare( 'SELECT path FROM %i ORDER BY hits DESC LIMIT 5000', $monitor ) ),
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT source FROM %i WHERE match_type = 'exact' ORDER BY id DESC LIMIT 5000", $rules ) )
		);
		// phpcs:enable
		$wpdb->suppress_errors( false );
		$paths = array_values( array_unique( array_map( static fn ( $p ) => explode( '?', (string) $p, 2 )[0], $paths ) ) );

		return array( 'errors' => array() ) + Wp360_Seo_Toolkit_Redirect_Patterns::preview( $regex, 'none' === $data['target_type'] ? '' : $data['target'], $paths );
	}

	/**
	 * Hinweis mit der Vorschau.
	 *
	 * @param array $preview Ergebnis von preview().
	 * @return array<int, string>
	 */
	public static function preview_messages( array $preview ) {
		if ( ! $preview['count'] ) {
			return array( __( 'Preview: none of the recorded 404 addresses and sources of exact redirects match.', '360-orbit-seo-toolkit' ) );
		}
		/* translators: %d: number of addresses */
		$out = array( sprintf( _n( 'Preview: %d known address matches, for example:', 'Preview: %d known addresses match, for example:', $preview['count'], '360-orbit-seo-toolkit' ), $preview['count'] ) );
		foreach ( $preview['examples'] as $example ) {
			$out[] = $example['path'] . ' → ' . ( '' !== $example['target'] ? $example['target'] : '410' );
		}

		return $out;
	}

	/**
	 * Gibt es die Regel schon (gleiche Art, gleiche Quelle)?
	 *
	 * @param array $data Spalten.
	 * @return bool
	 */
	public static function exists( array $data ) {
		global $wpdb;
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT source FROM %i WHERE source_hash = %s AND match_type = %s", $table, (string) $data['source_hash'], (string) $data['match_type'] ) );
		foreach ( $rows as $source ) {
			if ( 0 === strcasecmp( (string) $source, (string) $data['source'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Importierte Muster-Regel (andere SEO-Plugins): einschalten, wenn sie in der
	 * Quelle an war, der Ausdruck gueltig ist und die Grenze es erlaubt.
	 *
	 * @param array $data    Spalten.
	 * @param bool  $enabled War in der Quelle an.
	 * @return array Spalten.
	 */
	public static function import_pattern( array $data, $enabled ) {
		if ( $enabled && '' !== Wp360_Seo_Toolkit_Redirect_Patterns::compile( 'regex', $data['source'], ! empty( $data['case_sensitive'] ) ) && self::enabled_patterns() < Wp360_Seo_Toolkit_Redirect_Patterns::MAX ) {
			$data['enabled'] = 1;
		}

		return $data;
	}

	/* ---------------------------------------------------------------- */
	/* Oberflaeche                                                      */
	/* ---------------------------------------------------------------- */

	/** @param array $form Formularwerte. */
	public static function render_fields( array $form ) {
		$type = (string) ( $form['match_type'] ?? 'exact' );
		?>
		<tr>
			<th scope="row"><label for="wp360-st-redirect-match"><?php esc_html_e( 'Kind of match', '360-orbit-seo-toolkit' ); ?></label></th>
			<td>
				<select id="wp360-st-redirect-match" name="redirect[match_type]">
					<option value="exact" <?php selected( $type, 'exact' ); ?>><?php esc_html_e( 'Exact address', '360-orbit-seo-toolkit' ); ?></option>
					<option value="prefix" <?php selected( $type, 'prefix' ); ?>><?php esc_html_e( 'Address and everything below (/old/*)', '360-orbit-seo-toolkit' ); ?></option>
					<option value="regex" <?php selected( $type, 'regex' ); ?>><?php esc_html_e( 'Regular expression', '360-orbit-seo-toolkit' ); ?></option>
				</select>
				<?php submit_button( __( 'Preview matches', '360-orbit-seo-toolkit' ), 'secondary', 'preview', false ); ?>
				<p class="description"><?php esc_html_e( 'Below an address: /old/* to /new/$1 sends /old/a/b to /new/a/b. Regular expression without delimiters, checked against the path with leading slash, for example ^/blog/(\d+)/(.*)$ to /news/$2. $1 to $9 insert the parts in brackets. At most 200 active pattern rules; each request checks them within 20 ms.', '360-orbit-seo-toolkit' ); ?></p>
			</td>
		</tr>
		<?php
	}
}
