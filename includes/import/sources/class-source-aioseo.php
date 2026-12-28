<?php

/**
 * Importquelle All in One SEO (ab 4.x, dazu Altdaten aus 3.x).
 *
 * Speicherorte (Code von AIOSEO 5.0.5.1 auf der Testseite; Pro-Tabellen nach
 * dem Importer von Rank Math 1.0.282, ohne Pro-Installation nicht geprueft):
 * - Beitraege: Tabelle `{prefix}aioseo_posts` (title, description,
 *   canonical_url; leer bzw. NULL = Vorlage des Inhaltstyps). Robots nur mit
 *   `robots_default` = 0 (sonst gelten die Regeln des Inhaltstyps);
 *   max_snippet/-videopreview -1 bzw. NULL = nicht gesetzt. Keywords in
 *   `keyphrases` (JSON focus/additional mit synonyms), ab 5.0 auch
 *   `focus_keyword` und `additional_keywords` (Vorrang). Bilder nur mit
 *   `*_image_type` = custom_image als Adresse `*_image_custom_url`. X-Felder
 *   nur ohne `twitter_use_og`. `primary_term` JSON Taxonomie => Term.
 *   Seiten-/Artikeltyp in `schema.graphs[]` (graphName WebPage/Article,
 *   properties.type).
 * - Terms: Pro-Tabelle `{prefix}aioseo_terms` mit denselben Spalten.
 * - Autoren: keine SEO-Felder.
 * - Einstellungen: `aioseo_options` und `aioseo_options_dynamic` als JSON;
 *   fehlende Schluessel = Standard (DEFAULTS).
 * - Weiterleitungen: Pro-Tabelle `{prefix}aioseo_redirects` (source_url,
 *   target_url, type, ignore_case, enabled, source_url_match regex).
 * - 3.x: Post-Meta `_aioseop_*` (title im Titelformat des Inhaltstyps, 'on'
 *   fuer noindex/nofollow, `_aioseop_opengraph_settings` serialisiert) und
 *   Option `aioseop_options`. Gelesen nur, wenn der Beitrag keine Zeile in
 *   `aioseo_posts` mit Werten hat.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Aioseo extends Wp360_Seo_Toolkit_Import_Source {

	const POSTS = 'aioseo_posts';

	const TERMS = 'aioseo_terms';

	const REDIRECTS = 'aioseo_redirects';

	/** Post-Meta von 3.x. */
	const LEGACY_KEYS = array( '_aioseop_title', '_aioseop_description', '_aioseop_custom_link', '_aioseop_noindex', '_aioseop_nofollow', '_aioseop_opengraph_settings' );

	/** Standards von AIOSEO fuer die gelesenen Einstellungen (Options.php, DynamicOptions.php). */
	const DEFAULTS = array(
		'searchAppearance.global.separator'                 => '-',
		'searchAppearance.global.siteTitle'                 => '#site_title #separator_sa #tagline',
		'searchAppearance.global.metaDescription'           => '#tagline',
		'searchAppearance.global.schema.siteRepresents'     => 'organization',
		'searchAppearance.archives.author.show'             => true,
		'searchAppearance.archives.author.title'            => '#author_name #separator_sa #site_title',
		'searchAppearance.archives.author.metaDescription'  => '#author_bio',
		'searchAppearance.archives.date.show'               => true,
		'searchAppearance.archives.date.title'              => '#archive_date #separator_sa #site_title',
		'searchAppearance.archives.search.title'            => '',
	);

	public function slug() {
		return 'aioseo';
	}

	public function name() {
		return 'All in One SEO';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['All in One SEO'];
	}

	public function detect() {
		$redirects = 0;
		if ( $this->table_exists( self::REDIRECTS ) ) {
			global $wpdb;
			$table = $wpdb->prefix . self::REDIRECTS;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
			$redirects = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		}

		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => (int) $this->term_ids( 0, 0 ),
			'users'     => 0,
			'settings'  => ( is_string( get_option( 'aioseo_options' ) ) || is_array( get_option( 'aioseop_options' ) ) ) ? 1 : 0,
			'redirects' => $redirects,
		);
	}

	/**
	 * Beitraege mit Werten in der Tabelle (Spalten aus allen Versionen ab 4.0) oder in den
	 * Meta von 3.x (Keyset ueber beide).
	 *
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl; 0 = zaehlen.
	 * @return array<int, int>|int
	 */
	public function post_ids( $after, $limit ) {
		global $wpdb;
		$keys     = self::LEGACY_KEYS;
		$empty    = self::EMPTY_VALUES;
		$legacy   = array_merge( array( (int) $after ), $keys, $empty );
		$current  = array( (int) $after, '%"keyphrase":"_%', '%:%', '%"graphs":[{%' );
		$has_rows = $this->table_exists( self::POSTS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fremde Tabellen, nur lesend; Werte als Array.
		if ( ! $limit ) {
			if ( $has_rows ) {
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( ( SELECT r.post_id AS id FROM {$wpdb->prefix}aioseo_posts r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE r.post_id > %d AND ( (r.title IS NOT NULL AND r.title <> '') OR (r.description IS NOT NULL AND r.description <> '') OR (r.canonical_url IS NOT NULL AND r.canonical_url <> '') OR (r.og_title IS NOT NULL AND r.og_title <> '') OR (r.og_description IS NOT NULL AND r.og_description <> '') OR (r.twitter_title IS NOT NULL AND r.twitter_title <> '') OR (r.twitter_description IS NOT NULL AND r.twitter_description <> '') OR r.robots_default = 0 OR r.keyphrases LIKE %s OR (r.og_image_type = 'custom_image' AND r.og_image_custom_url <> '') OR r.primary_term LIKE %s OR r.schema LIKE %s ) ) UNION ( SELECT m.post_id AS id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE m.post_id > %d AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") ) ) x", array_merge( $current, $legacy ) ) );
			}

			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.post_id) FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE m.post_id > %d AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ")", $legacy ) );
		}
		// Jede Abfrage filtert und begrenzt selbst: Die ersten n gueltigen IDs aus beiden liegen
		// dann sicher in den ersten n jeder Abfrage.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE m.post_id > %d AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") ORDER BY m.post_id ASC LIMIT %d", array_merge( $legacy, array( (int) $limit ) ) ) );
		if ( $has_rows ) {
			$ids = array_merge( $ids, (array) $wpdb->get_col( $wpdb->prepare( "SELECT r.post_id FROM {$wpdb->prefix}aioseo_posts r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE r.post_id > %d AND ( (r.title IS NOT NULL AND r.title <> '') OR (r.description IS NOT NULL AND r.description <> '') OR (r.canonical_url IS NOT NULL AND r.canonical_url <> '') OR (r.og_title IS NOT NULL AND r.og_title <> '') OR (r.og_description IS NOT NULL AND r.og_description <> '') OR (r.twitter_title IS NOT NULL AND r.twitter_title <> '') OR (r.twitter_description IS NOT NULL AND r.twitter_description <> '') OR r.robots_default = 0 OR r.keyphrases LIKE %s OR (r.og_image_type = 'custom_image' AND r.og_image_custom_url <> '') OR r.primary_term LIKE %s OR r.schema LIKE %s ) ORDER BY r.post_id ASC LIMIT %d", array_merge( $current, array( (int) $limit ) ) ) ) );
		}
		// phpcs:enable
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );

		return array_slice( $ids, 0, (int) $limit );
	}

	/**
	 * @param string $table Tabelle ohne Prefix.
	 * @param string $key   Spalte der ID.
	 * @param int    $id    Objekt.
	 * @return array Zeile oder leer.
	 */
	private function row( $table, $key, $id ) {
		if ( ! $this->table_exists( $table ) ) {
			return array();
		}
		global $wpdb;
		$name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, feste Namen.
		return (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d', $name, $key, (int) $id ), ARRAY_A );
	}

	public function read_post( $id ) {
		$neutral = self::object_from_row( $this->row( self::POSTS, 'post_id', $id ) );
		if ( self::has_values( $neutral ) ) {
			return $neutral;
		}
		$post    = get_post( (int) $id );
		$options = get_option( 'aioseop_options' );

		return self::post_from_legacy( $this->meta_map( 'post', $id ), $post ? $post->post_type : 'post', is_array( $options ) ? $options : array() );
	}

	public function term_ids( $after, $limit ) {
		if ( ! $this->table_exists( self::TERMS ) ) {
			return $limit ? array() : 0;
		}
		global $wpdb;
		if ( ! $limit ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, feste Namen.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}aioseo_terms r WHERE r.term_id > %d AND ( (r.title IS NOT NULL AND r.title <> '') OR (r.description IS NOT NULL AND r.description <> '') OR (r.canonical_url IS NOT NULL AND r.canonical_url <> '') OR (r.og_title IS NOT NULL AND r.og_title <> '') OR (r.og_description IS NOT NULL AND r.og_description <> '') OR (r.og_image_custom_url IS NOT NULL AND r.og_image_custom_url <> '') OR r.robots_default = 0 )", (int) $after ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, feste Namen.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT r.term_id FROM {$wpdb->prefix}aioseo_terms r WHERE r.term_id > %d AND ( (r.title IS NOT NULL AND r.title <> '') OR (r.description IS NOT NULL AND r.description <> '') OR (r.canonical_url IS NOT NULL AND r.canonical_url <> '') OR (r.og_title IS NOT NULL AND r.og_title <> '') OR (r.og_description IS NOT NULL AND r.og_description <> '') OR (r.og_image_custom_url IS NOT NULL AND r.og_image_custom_url <> '') OR r.robots_default = 0 ) ORDER BY r.term_id ASC LIMIT %d", (int) $after, (int) $limit ) ) );
	}

	public function read_term( $id ) {
		$neutral = self::object_from_row( $this->row( self::TERMS, 'term_id', $id ) );

		return array_intersect_key( $neutral, array_flip( array( 'title', 'description', 'canonical', 'robots', 'force_index', 'og_image' ) ) );
	}

	public function user_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_user( $id ) {
		return array();
	}

	public function read_settings() {
		$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
		$dynamic = json_decode( (string) get_option( 'aioseo_options_dynamic', '' ), true );
		if ( ! is_array( $options ) ) {
			$legacy = get_option( 'aioseop_options' );

			return is_array( $legacy ) ? self::settings_from_legacy( $legacy ) : array();
		}
		$images = array();
		foreach ( array( 'searchAppearance.global.schema.organizationLogo', 'social.facebook.general.defaultImagePosts' ) as $path ) {
			$url = Wp360_Seo_Toolkit_Import_Mapper::get_path( $options, $path );
			if ( is_string( $url ) && '' !== trim( $url ) ) {
				$images[ $url ] = (int) attachment_url_to_postid( $url );
			}
		}

		return self::settings_from_options( $options, is_array( $dynamic ) ? $dynamic : array(), 'page' === get_option( 'show_on_front' ), $images );
	}

	public function read_redirects( $after, $limit ) {
		if ( ! $this->table_exists( self::REDIRECTS ) ) {
			return array(
				'rules' => array(),
				'last'  => (int) $after,
				'done'  => true,
			);
		}
		global $wpdb;
		$table = $wpdb->prefix . self::REDIRECTS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d", $table, (int) $after, (int) $limit ), ARRAY_A );
		$out  = array();
		$last = (int) $after;
		foreach ( $rows as $row ) {
			$last  = (int) $row['id'];
			$out[] = self::redirect_from_row( $row );
		}

		return array(
			'rules' => $out,
			'last'  => $last,
			'done'  => count( $rows ) < (int) $limit,
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * @param array $neutral Neutrales Objekt.
	 * @return bool Mindestens ein Wert.
	 */
	public static function has_values( array $neutral ) {
		foreach ( $neutral as $value ) {
			if ( is_array( $value ) ? (bool) array_filter( $value ) : ( '' !== (string) $value && false !== $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param mixed $value JSON oder Array.
	 * @return array
	 */
	private static function json( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		$data = is_string( $value ) && '' !== $value ? json_decode( $value, true ) : null;

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Zeile aus `aioseo_posts` bzw. `aioseo_terms`.
	 *
	 * @param array $row Zeile.
	 * @return array Neutrales Objekt.
	 */
	public static function object_from_row( array $row ) {
		if ( ! $row ) {
			return array();
		}
		$get = static fn ( $key ) => is_scalar( $row[ $key ] ?? null ) ? trim( (string) $row[ $key ] ) : '';

		$robots = array();
		if ( '0' === $get( 'robots_default' ) ) {
			foreach ( array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ) as $flag ) {
				if ( '1' === $get( 'robots_' . $flag ) ) {
					$robots[ $flag ] = true;
				}
			}
			foreach ( array(
				'robots_max_snippet'      => 'max_snippet',
				'robots_max_videopreview' => 'max_video_preview',
			) as $from => $to ) {
				if ( is_numeric( $get( $from ) ) && -1 !== (int) $get( $from ) ) {
					$robots[ $to ] = (int) $get( $from );
				}
			}
			if ( in_array( $get( 'robots_max_imagepreview' ), array( 'none', 'standard' ), true ) ) {
				$robots['max_image_preview'] = $get( 'robots_max_imagepreview' );
			}
		}

		$neutral = array(
			'title'          => $get( 'title' ),
			'description'    => $get( 'description' ),
			'canonical'      => $get( 'canonical_url' ),
			'robots'         => $robots,
			'og_title'       => $get( 'og_title' ),
			'og_description' => $get( 'og_description' ),
			'og_image'       => 'custom_image' === $get( 'og_image_type' ) ? self::image( 0, $get( 'og_image_custom_url' ) ) : null,
			'keywords'       => self::keywords( $row ),
			'primary_terms'  => array(),
		);
		if ( '1' !== $get( 'twitter_use_og' ) ) {
			$neutral['x_title']       = $get( 'twitter_title' );
			$neutral['x_description'] = $get( 'twitter_description' );
			$neutral['x_image']       = 'custom_image' === $get( 'twitter_image_type' ) ? self::image( 0, $get( 'twitter_image_custom_url' ) ) : null;
		}
		foreach ( self::json( $row['primary_term'] ?? '' ) as $taxonomy => $term ) {
			if ( is_string( $taxonomy ) && is_numeric( $term ) && (int) $term > 0 ) {
				$neutral['primary_terms'][ $taxonomy ] = (int) $term;
			}
		}
		$schema = self::json( $row['schema'] ?? '' );
		foreach ( is_array( $schema['graphs'] ?? null ) ? $schema['graphs'] : array() as $graph ) {
			$name = is_array( $graph ) ? (string) ( $graph['graphName'] ?? '' ) : '';
			$type = is_array( $graph['properties'] ?? null ) ? (string) ( $graph['properties']['type'] ?? '' ) : '';
			if ( 'Article' === $name && '' !== $type && empty( $neutral['schema_article_type'] ) ) {
				$neutral['schema_article_type'] = $type;
			} elseif ( 'WebPage' === $name && '' !== $type && empty( $neutral['schema_page_type'] ) ) {
				$neutral['schema_page_type'] = $type;
			}
		}

		return $neutral;
	}

	/**
	 * Keywords: ab 5.0 eigene Spalten, sonst `keyphrases`.
	 *
	 * @param array $row Zeile.
	 * @return array<int, array{keyword: string, synonyms: string}>
	 */
	public static function keywords( array $row ) {
		$phrases = self::json( $row['keyphrases'] ?? '' );
		$focus   = is_array( $phrases['focus'] ?? null ) ? $phrases['focus'] : array();
		$main    = trim( (string) ( $row['focus_keyword'] ?? '' ) );
		$main    = '' !== $main ? $main : trim( (string) ( $focus['keyphrase'] ?? '' ) );
		$out     = array();
		if ( '' !== $main ) {
			$out[] = array(
				'keyword'  => $main,
				'synonyms' => is_string( $focus['synonyms'] ?? null ) ? $focus['synonyms'] : '',
			);
		}
		$extra = self::json( $row['additional_keywords'] ?? '' );
		if ( $extra ) {
			foreach ( $extra as $item ) {
				$word = is_array( $item ) ? trim( (string) ( $item['word'] ?? '' ) ) : '';
				if ( '' !== $word ) {
					$out[] = array(
						'keyword'  => $word,
						'synonyms' => '',
					);
				}
			}
		} else {
			foreach ( is_array( $phrases['additional'] ?? null ) ? $phrases['additional'] : array() as $item ) {
				$word = is_array( $item ) ? trim( (string) ( $item['keyphrase'] ?? '' ) ) : '';
				if ( '' !== $word ) {
					$out[] = array(
						'keyword'  => $word,
						'synonyms' => is_string( $item['synonyms'] ?? null ) ? $item['synonyms'] : '',
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Beitrag aus den Meta von 3.x.
	 *
	 * @param array<string, mixed> $meta      Post-Meta (entpackt).
	 * @param string               $post_type Inhaltstyp (fuer das Titelformat).
	 * @param array                $options   Option `aioseop_options`.
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_legacy( array $meta, $post_type, array $options ) {
		$get   = static fn ( $key ) => is_scalar( $meta[ $key ] ?? null ) ? trim( (string) $meta[ $key ] ) : '';
		$title = $get( '_aioseop_title' );
		if ( '' !== $title ) {
			// 3.x setzt den eigenen Titel in das Titelformat des Inhaltstyps ein.
			$format = (string) ( $options[ 'aiosp_' . $post_type . '_title_format' ] ?? ( 'page' === $post_type ? '%page_title% | %site_title%' : '%post_title% | %site_title%' ) );
			$title  = trim( str_replace( array( '%post_title%', '%page_title%' ), $title, $format ) );
		}
		$og     = is_array( $meta['_aioseop_opengraph_settings'] ?? null ) ? $meta['_aioseop_opengraph_settings'] : array();
		$robots = array();
		foreach ( array(
			'_aioseop_noindex'  => 'noindex',
			'_aioseop_nofollow' => 'nofollow',
		) as $key => $flag ) {
			if ( 'on' === $get( $key ) ) {
				$robots[ $flag ] = true;
			}
		}

		return array(
			'title'          => $title,
			'description'    => $get( '_aioseop_description' ),
			'canonical'      => $get( '_aioseop_custom_link' ),
			'robots'         => $robots,
			'og_title'       => trim( (string) ( $og['aioseop_opengraph_settings_title'] ?? '' ) ),
			'og_description' => trim( (string) ( $og['aioseop_opengraph_settings_desc'] ?? '' ) ),
			'og_image'       => self::image( 0, (string) ( $og['aioseop_opengraph_settings_image'] ?? '' ) ),
		);
	}

	/**
	 * Ob ein Inhaltstyp, eine Taxonomie oder ein Archiv noindex ist (Robots.php).
	 *
	 * @param array $entry  Einstellungen (show, advanced.robotsMeta).
	 * @param array $global Globale Robots (globalRobotsMeta).
	 * @return bool
	 */
	public static function entry_noindex( array $entry, array $global ) {
		if ( array_key_exists( 'show', $entry ) && ! $entry['show'] ) {
			return true;
		}
		$meta = is_array( $entry['advanced']['robotsMeta'] ?? null ) ? $entry['advanced']['robotsMeta'] : array( 'default' => true );
		if ( ! array_key_exists( 'default', $meta ) || $meta['default'] ) {
			return empty( $global['default'] ) && ! empty( $global['noindex'] );
		}

		return ! empty( $meta['noindex'] );
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * @param array $options    `aioseo_options` (entpackt).
	 * @param array $dynamic    `aioseo_options_dynamic` (entpackt).
	 * @param bool  $front_page Statische Startseite (dann kommt ihr Titel aus dem Beitrag).
	 * @param array $images     Adresse => Anhang-ID.
	 * @return array<string, mixed>
	 */
	public static function settings_from_options( array $options, array $dynamic, $front_page = false, array $images = array() ) {
		$get = static function ( $path ) use ( $options ) {
			$value = Wp360_Seo_Toolkit_Import_Mapper::get_path( $options, $path );

			return null === $value ? ( self::DEFAULTS[ $path ] ?? null ) : $value;
		};
		$str    = static fn ( $value ) => is_string( $value ) ? $value : '';
		$out    = array();
		$global = (array) ( $get( 'searchAppearance.advanced.globalRobotsMeta' ) ?? array() );

		$separator             = html_entity_decode( trim( $str( $get( 'searchAppearance.global.separator' ) ) ), ENT_QUOTES, 'UTF-8' );
		$out['core.separator'] = '' !== $separator ? $separator : '-';
		if ( ! $front_page ) {
			$out['meta.templates.home.title']       = $str( $get( 'searchAppearance.global.siteTitle' ) );
			$out['meta.templates.home.description'] = $str( $get( 'searchAppearance.global.metaDescription' ) );
		}

		foreach ( array(
			'postTypes'  => array( 'post', 'post_types' ),
			'taxonomies' => array( 'tax', 'taxonomies' ),
			'archives'   => array( 'pta', '' ),
		) as $key => $target ) {
			$list = Wp360_Seo_Toolkit_Import_Mapper::get_path( $dynamic, 'searchAppearance.' . $key );
			foreach ( is_array( $list ) ? $list : array() as $slug => $entry ) {
				$slug = '_aioseo_type' === $slug ? 'type' : (string) $slug;
				if ( 1 !== preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) || ! is_array( $entry ) ) {
					continue;
				}
				foreach ( array(
					'title'           => 'title',
					'metaDescription' => 'description',
				) as $from => $to ) {
					if ( '' !== trim( $str( $entry[ $from ] ?? '' ) ) ) {
						$out[ 'meta.templates.' . $target[0] . ':' . $slug . '.' . $to ] = $entry[ $from ];
					}
				}
				if ( '' !== $target[1] ) {
					$out[ 'core.indexing.' . $target[1] . '.' . $slug ] = ! self::entry_noindex( $entry, $global );
				}
				if ( 'postTypes' === $key && 'attachment' === $slug && isset( $entry['redirectAttachmentUrls'] ) ) {
					if ( 'attachment' === $entry['redirectAttachmentUrls'] ) {
						$out['meta.attachment_redirect'] = true;
					} elseif ( 'disabled' === $entry['redirectAttachmentUrls'] ) {
						$out['meta.attachment_redirect'] = false;
					}
				}
			}
		}

		foreach ( array( 'author', 'date', 'search' ) as $archive ) {
			$base = 'searchAppearance.archives.' . $archive;
			foreach ( array(
				'title'           => 'title',
				'metaDescription' => 'description',
			) as $from => $to ) {
				if ( '' !== trim( $str( $get( $base . '.' . $from ) ) ) ) {
					$out[ 'meta.templates.' . $archive . '.' . $to ] = $get( $base . '.' . $from );
				}
			}
		}
		$author = (array) ( Wp360_Seo_Toolkit_Import_Mapper::get_path( $options, 'searchAppearance.archives.author' ) ?? array() );
		$date   = (array) ( Wp360_Seo_Toolkit_Import_Mapper::get_path( $options, 'searchAppearance.archives.date' ) ?? array() );
		$out['core.indexing.author_archive'] = ! self::entry_noindex( $author, $global );
		$out['meta.date_archive_noindex']    = self::entry_noindex( $date, $global );
		if ( null !== $get( 'searchAppearance.advanced.noIndexEmptyCat' ) ) {
			$out['meta.empty_terms_noindex'] = (bool) $get( 'searchAppearance.advanced.noIndexEmptyCat' );
		}

		$person                = 'person' === $get( 'searchAppearance.global.schema.siteRepresents' );
		$out['core.site.type'] = $person ? 'person' : 'organization';
		$out['core.site.kind'] = $person ? 'person' : 'organization';
		$name                  = trim( $str( $get( 'searchAppearance.global.schema.organizationName' ) ) );
		// Eine Variable (Standard #site_title) ist kein Name.
		if ( ! $person && '' !== $name && false === strpos( $name, '#' ) ) {
			$out['core.site.name'] = $name;
		}
		$logo = $str( $get( 'searchAppearance.global.schema.organizationLogo' ) );
		if ( ! $person && (int) ( $images[ $logo ] ?? 0 ) > 0 ) {
			$out['core.site.logo_id'] = (int) $images[ $logo ];
		}
		if ( $person && is_numeric( $get( 'searchAppearance.global.schema.person' ) ) && (int) $get( 'searchAppearance.global.schema.person' ) > 0 ) {
			$out['core.site.person_id'] = (int) $get( 'searchAppearance.global.schema.person' );
		}

		$profiles = array();
		$handle   = '';
		foreach ( (array) ( $get( 'social.profiles.urls' ) ?? array() ) as $network => $url ) {
			$url = self::profile_url( $url );
			if ( '' === $url ) {
				continue;
			}
			if ( 'twitterUrl' === $network ) {
				$handle = self::x_handle( $url );
			}
			$profiles[] = $url;
		}
		foreach ( preg_split( '/\s+/', $str( $get( 'social.profiles.additionalUrls' ) ) ) ?: array() as $url ) {
			$url = self::profile_url( $url );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}
		$image = $str( $get( 'social.facebook.general.defaultImagePosts' ) );
		if ( (int) ( $images[ $image ] ?? 0 ) > 0 ) {
			$out['meta.social_image'] = (int) $images[ $image ];
		}
		foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest' ) as $service ) {
			$code = trim( $str( $get( 'webmasterTools.' . $service ) ) );
			if ( '' !== $code ) {
				$out[ 'meta.verification.' . $service ] = $code;
			}
		}
		foreach ( array(
			'separator'        => 'separator',
			'homepageLabel'    => 'home_label',
			'breadcrumbPrefix' => 'prefix',
		) as $from => $to ) {
			$value = trim( html_entity_decode( $str( $get( 'breadcrumbs.' . $from ) ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $value ) {
				$out[ 'schema.breadcrumbs.' . $to ] = $value;
			}
		}
		if ( null !== $get( 'breadcrumbs.showBlogHome' ) ) {
			$out['schema.breadcrumbs.show_blog'] = (bool) $get( 'breadcrumbs.showBlogHome' );
		}

		return $out;
	}

	/**
	 * Einstellungen aus 3.x (Option `aioseop_options`).
	 *
	 * @param array $options Option.
	 * @return array<string, mixed> Vorlagen mit den Variablen von 3.x (`%makro%`, uebersetzt unter der Quelle aioseo).
	 */
	public static function settings_from_legacy( array $options ) {
		$str = static fn ( $value ) => is_string( $value ) ? trim( $value ) : '';
		$out = array( 'core.separator' => '|' );
		foreach ( array(
			'aiosp_home_title'       => 'home.title',
			'aiosp_home_description' => 'home.description',
		) as $from => $to ) {
			if ( '' !== $str( $options[ $from ] ?? '' ) ) {
				$out[ 'meta.templates.' . $to ] = $str( $options[ $from ] );
			}
		}
		foreach ( array(
			'post'   => 'post:post',
			'page'   => 'post:page',
			'author' => 'author',
			'date'   => 'date',
			'search' => 'search',
		) as $from => $to ) {
			if ( '' !== $str( $options[ 'aiosp_' . $from . '_title_format' ] ?? '' ) ) {
				$out[ 'meta.templates.' . $to . '.title' ] = $str( $options[ 'aiosp_' . $from . '_title_format' ] );
			}
		}
		$noindex = $options['aiosp_cpostnoindex'] ?? array();
		foreach ( is_array( $noindex ) ? $noindex : explode( ',', (string) $noindex ) as $type ) {
			$type = trim( (string) $type );
			if ( 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $type ) ) {
				$out[ 'core.indexing.post_types.' . $type ] = false;
			}
		}
		foreach ( array(
			'aiosp_category_noindex' => 'category',
			'aiosp_tags_noindex'     => 'post_tag',
		) as $key => $taxonomy ) {
			if ( isset( $options[ $key ] ) ) {
				$out[ 'core.indexing.taxonomies.' . $taxonomy ] = empty( $options[ $key ] );
			}
		}
		$out['core.indexing.author_archive'] = empty( $options['aiosp_archive_author_noindex'] );
		if ( isset( $options['aiosp_archive_date_noindex'] ) ) {
			$out['meta.date_archive_noindex'] = ! empty( $options['aiosp_archive_date_noindex'] );
		}
		$person                = 'person' === $str( $options['aiosp_schema_site_represents'] ?? '' );
		$out['core.site.type'] = $person ? 'person' : 'organization';
		$out['core.site.kind'] = $person ? 'person' : 'organization';
		if ( ! $person && '' !== $str( $options['aiosp_schema_organization_name'] ?? '' ) ) {
			$out['core.site.name'] = $str( $options['aiosp_schema_organization_name'] );
		}
		$profiles = array();
		foreach ( preg_split( '/\s+/', $str( $options['aiosp_schema_social_profile_links'] ?? '' ) ) ?: array() as $url ) {
			$url = self::profile_url( $url );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}
		foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest' ) as $service ) {
			if ( '' !== $str( $options[ 'aiosp_' . $service . '_verify' ] ?? '' ) ) {
				$out[ 'meta.verification.' . $service ] = $str( $options[ 'aiosp_' . $service . '_verify' ] );
			}
		}

		return $out;
	}

	/**
	 * @param array $row Zeile aus `aioseo_redirects`.
	 * @return array Neutrale Weiterleitung.
	 */
	public static function redirect_from_row( array $row ) {
		$regex = 'regex' === ( $row['source_url_match'] ?? '' ) || ! empty( $row['regex'] );

		return array(
			'id'             => (int) ( $row['id'] ?? 0 ),
			'source'         => (string) ( $row['source_url'] ?? '' ),
			'match'          => $regex ? 'regex' : 'exact',
			'target'         => (string) ( $row['target_url'] ?? '' ),
			'code'           => (int) ( $row['type'] ?? 301 ),
			'enabled'        => ! empty( $row['enabled'] ),
			'case_sensitive' => isset( $row['ignore_case'] ) && empty( $row['ignore_case'] ),
		);
	}
}
