<?php

/**
 * Importquelle Rank Math.
 *
 * Speicherorte (Spike T2 und Code von Rank Math 1.0.282 auf der Testseite):
 * - Beitraege, Terms und Benutzer: Meta `rank_math_*` (gleiche Schluessel);
 *   Robots als Liste (`index` = erzwungen indexieren), erweiterte Robots als
 *   Array mit `max-snippet`, `max-video-preview`, `max-image-preview`;
 *   X-Felder nur, wenn `rank_math_twitter_use_facebook` nicht 'on' ist
 *   (fehlt = 'on'); Hauptkategorie `rank_math_primary_{taxonomie}`;
 *   Schema als `rank_math_schema_{Typ}` (Array mit @type), aelter
 *   `rank_math_rich_snippet` = 'article' mit `rank_math_snippet_article_type`.
 * - Einstellungen: `rank-math-options-titles`, `rank-math-options-general`.
 * - Weiterleitungen: Tabelle `{prefix}rank_math_redirections` (nur mit
 *   eingeschaltetem Modul „Weiterleitungen“): sources (serialisiert, Liste
 *   aus pattern, comparison exact/contains/start/end/regex, ignore 'case'),
 *   url_to, header_code, hits, status active/inactive/trashed, last_accessed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Rank_Math extends Wp360_Seo_Toolkit_Import_Source {

	const PREFIX = 'rank_math_';

	/** Meta, die ein Objekt zum Kandidaten machen (ohne Prefix). */
	const POST_KEYS = array( 'title', 'description', 'canonical_url', 'robots', 'advanced_robots', 'facebook_title', 'facebook_description', 'facebook_image', 'facebook_image_id', 'twitter_title', 'twitter_description', 'twitter_image', 'twitter_image_id', 'focus_keyword', 'rich_snippet' );

	const TERM_KEYS = array( 'title', 'description', 'canonical_url', 'robots', 'facebook_image', 'facebook_image_id' );

	const USER_KEYS = array( 'title', 'description', 'robots' );

	const TABLE = 'rank_math_redirections';

	public function slug() {
		return 'rank-math';
	}

	public function name() {
		return 'Rank Math';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['Rank Math'];
	}

	public function detect() {
		$redirects = 0;
		if ( $this->table_exists( self::TABLE ) ) {
			global $wpdb;
			$table = $wpdb->prefix . self::TABLE;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
			$redirects = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status <> 'trashed'", $table ) );
		}

		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => (int) $this->term_ids( 0, 0 ),
			'users'     => (int) $this->user_ids( 0, 0 ),
			'settings'  => is_array( get_option( 'rank-math-options-titles' ) ) ? 1 : 0,
			'redirects' => $redirects,
		);
	}

	/**
	 * @param array $keys Schluessel ohne Prefix.
	 * @return array
	 */
	private static function keys( array $keys ) {
		return array_map( static fn ( $key ) => self::PREFIX . $key, $keys );
	}

	public function post_ids( $after, $limit ) {
		return $this->meta_objects( 'post', self::keys( self::POST_KEYS ), array( self::PREFIX . 'primary_', self::PREFIX . 'schema_' ), $after, $limit );
	}

	public function read_post( $id ) {
		return self::post_from_meta( $this->meta_map( 'post', $id ) );
	}

	public function term_ids( $after, $limit ) {
		return $this->meta_objects( 'term', self::keys( self::TERM_KEYS ), array(), $after, $limit );
	}

	public function read_term( $id ) {
		return self::term_from_meta( $this->meta_map( 'term', $id ) );
	}

	public function user_ids( $after, $limit ) {
		return $this->meta_objects( 'user', self::keys( self::USER_KEYS ), array(), $after, $limit );
	}

	public function read_user( $id ) {
		return self::user_from_meta( $this->meta_map( 'user', $id ) );
	}

	public function read_settings() {
		return self::settings_from_options( get_option( 'rank-math-options-titles' ), get_option( 'rank-math-options-general' ) );
	}

	public function read_redirects( $after, $limit ) {
		if ( ! $this->table_exists( self::TABLE ) ) {
			return array(
				'rules' => array(),
				'last'  => (int) $after,
				'done'  => true,
			);
		}
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, sources, url_to, header_code, hits, status, last_accessed FROM %i WHERE id > %d AND status <> 'trashed' ORDER BY id ASC LIMIT %d", $table, (int) $after, (int) $limit ), ARRAY_A );
		$out  = array();
		$last = (int) $after;
		foreach ( (array) $rows as $row ) {
			$last = (int) $row['id'];
			foreach ( self::redirects_from_row( $row ) as $rule ) {
				$out[] = $rule;
			}
		}

		return array(
			'rules' => $out,
			'last'  => $last,
			'done'  => count( (array) $rows ) < (int) $limit,
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * @param array<string, mixed> $meta Meta, Schluessel => Wert (entpackt).
	 * @return array Neutrales Objekt (gemeinsame Felder von Beitrag, Term, Benutzer).
	 */
	private static function common( array $meta ) {
		$get    = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';
		$list   = self::robots_from_list( self::unpack( $meta[ self::PREFIX . 'robots' ] ?? array() ) );
		$robots = $list['robots'];
		$adv    = self::unpack( $meta[ self::PREFIX . 'advanced_robots' ] ?? array() );
		if ( is_array( $adv ) ) {
			foreach ( array(
				'max-snippet'       => 'max_snippet',
				'max-video-preview' => 'max_video_preview',
			) as $from => $to ) {
				if ( isset( $adv[ $from ] ) && is_numeric( $adv[ $from ] ) && -1 !== (int) $adv[ $from ] ) {
					$robots[ $to ] = (int) $adv[ $from ];
				}
			}
			// Rank Math setzt standardmaessig „large“; das ist auch der Standard des Toolkit.
			if ( isset( $adv['max-image-preview'] ) && in_array( $adv['max-image-preview'], array( 'none', 'standard' ), true ) ) {
				$robots['max_image_preview'] = $adv['max-image-preview'];
			}
		}

		return array(
			'title'       => $get( 'title' ),
			'description' => $get( 'description' ),
			'canonical'   => $get( 'canonical_url' ),
			'robots'      => $robots,
			'force_index' => $list['force_index'],
			'og_image'    => self::image( $get( 'facebook_image_id' ), $get( 'facebook_image' ) ),
		);
	}

	/**
	 * @param array<string, mixed> $meta Post-Meta.
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_meta( array $meta ) {
		$get     = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';
		$neutral = array_merge(
			self::common( $meta ),
			array(
				'og_title'       => $get( 'facebook_title' ),
				'og_description' => $get( 'facebook_description' ),
				'keywords'       => array(),
				'primary_terms'  => array(),
			)
		);
		// Fehlt der Schalter, nutzt Rank Math die Facebook-Werte auch fuer X.
		if ( 'off' === $get( 'twitter_use_facebook' ) ) {
			$neutral['x_title']       = $get( 'twitter_title' );
			$neutral['x_description'] = $get( 'twitter_description' );
			$neutral['x_image']       = self::image( $get( 'twitter_image_id' ), $get( 'twitter_image' ) );
		}
		foreach ( explode( ',', $get( 'focus_keyword' ) ) as $keyword ) {
			if ( '' !== trim( $keyword ) ) {
				$neutral['keywords'][] = array(
					'keyword'  => trim( $keyword ),
					'synonyms' => '',
				);
			}
		}
		foreach ( $meta as $key => $value ) {
			$key = (string) $key;
			if ( preg_match( '/^rank_math_primary_([a-z0-9_-]+)$/', $key, $match ) && is_numeric( $value ) && (int) $value > 0 ) {
				$neutral['primary_terms'][ $match[1] ] = (int) $value;
			} elseif ( 0 === strpos( $key, self::PREFIX . 'schema_' ) && empty( $neutral['schema_article_type'] ) ) {
				$schema = self::unpack( $value );
				$type   = is_array( $schema ) ? ( $schema['@type'] ?? '' ) : '';
				if ( is_string( $type ) && in_array( $type, Wp360_Seo_Toolkit_Piece_Article::TYPES, true ) ) {
					$neutral['schema_article_type'] = $type;
				}
			}
		}
		if ( empty( $neutral['schema_article_type'] ) && 'article' === $get( 'rich_snippet' ) ) {
			$legacy = $get( 'snippet_article_type' );
			if ( in_array( $legacy, Wp360_Seo_Toolkit_Piece_Article::TYPES, true ) ) {
				$neutral['schema_article_type'] = $legacy;
			}
		}

		return $neutral;
	}

	/**
	 * @param array<string, mixed> $meta Term-Meta.
	 * @return array Neutrales Objekt.
	 */
	public static function term_from_meta( array $meta ) {
		return self::common( $meta );
	}

	/**
	 * @param array<string, mixed> $meta User-Meta.
	 * @return array Neutrales Objekt.
	 */
	public static function user_from_meta( array $meta ) {
		$common = self::common( $meta );

		return array(
			'title'       => $common['title'],
			'description' => $common['description'],
			'robots'      => $common['robots'],
		);
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * @param mixed $titles  Option `rank-math-options-titles`.
	 * @param mixed $general Option `rank-math-options-general`.
	 * @return array<string, mixed>
	 */
	public static function settings_from_options( $titles, $general ) {
		$titles  = is_array( $titles ) ? $titles : array();
		$general = is_array( $general ) ? $general : array();
		$out     = array();
		if ( ! $titles ) {
			return $out;
		}
		$on     = static fn ( $value ) => 'on' === $value || true === $value || '1' === $value;
		$global = self::robots_from_list( self::unpack( $titles['robots_global'] ?? array() ) )['robots'];

		if ( is_string( $titles['title_separator'] ?? null ) && '' !== trim( $titles['title_separator'] ) ) {
			$out['core.separator'] = trim( $titles['title_separator'] );
		}

		$fixed = array(
			'homepage_title'             => 'home.title',
			'homepage_description'       => 'home.description',
			'author_archive_title'       => 'author.title',
			'author_archive_description' => 'author.description',
			'date_archive_title'         => 'date.title',
			'date_archive_description'   => 'date.description',
			'search_title'               => 'search.title',
			'404_title'                  => '404.title',
		);
		foreach ( $fixed as $from => $to ) {
			if ( is_string( $titles[ $from ] ?? null ) ) {
				$out[ 'meta.templates.' . $to ] = $titles[ $from ];
			}
		}

		foreach ( $titles as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			if ( preg_match( '/^pt_([a-z0-9_-]{1,32})_archive_(title|description)$/', $key, $match ) && is_string( $value ) ) {
				$out[ 'meta.templates.pta:' . $match[1] . '.' . $match[2] ] = $value;
			} elseif ( preg_match( '/^(pt|tax)_([a-z0-9_-]{1,32})_(title|description)$/', $key, $match ) && is_string( $value ) && false === strpos( $match[2], '_archive' ) ) {
				$out[ 'meta.templates.' . ( 'pt' === $match[1] ? 'post' : 'tax' ) . ':' . $match[2] . '.' . $match[3] ] = $value;
			} elseif ( preg_match( '/^(pt|tax)_([a-z0-9_-]{1,32})_robots$/', $key, $match ) && 1 !== preg_match( '/_(custom|advanced)$/', $match[2] ) ) {
				$custom  = $on( $titles[ $match[1] . '_' . $match[2] . '_custom_robots' ] ?? 'off' );
				$robots  = $custom ? self::robots_from_list( self::unpack( $value ) )['robots'] : $global;
				$group   = 'pt' === $match[1] ? 'post_types' : 'taxonomies';
				$out[ 'core.indexing.' . $group . '.' . $match[2] ] = empty( $robots['noindex'] );
			}
		}

		if ( isset( $titles['author_robots'] ) || isset( $titles['disable_author_archives'] ) ) {
			$robots                              = $on( $titles['author_custom_robots'] ?? 'off' ) ? self::robots_from_list( self::unpack( $titles['author_robots'] ?? array() ) )['robots'] : $global;
			$out['core.indexing.author_archive'] = empty( $robots['noindex'] ) && ! $on( $titles['disable_author_archives'] ?? 'off' );
		}
		if ( isset( $titles['date_archive_robots'] ) || isset( $titles['disable_date_archives'] ) ) {
			$robots                           = self::robots_from_list( self::unpack( $titles['date_archive_robots'] ?? array() ) )['robots'];
			$out['meta.date_archive_noindex'] = ! empty( $robots['noindex'] ) || $on( $titles['disable_date_archives'] ?? 'off' );
		}
		if ( isset( $titles['noindex_empty_taxonomies'] ) ) {
			$out['meta.empty_terms_noindex'] = $on( $titles['noindex_empty_taxonomies'] );
		}

		if ( isset( $titles['knowledgegraph_type'] ) ) {
			$person                = 'person' === $titles['knowledgegraph_type'];
			$out['core.site.type'] = $person ? 'person' : 'organization';
			$out['core.site.kind'] = $person ? 'person' : 'organization';
		}
		if ( is_string( $titles['knowledgegraph_name'] ?? null ) && '' !== trim( $titles['knowledgegraph_name'] ) ) {
			$out['core.site.name'] = $titles['knowledgegraph_name'];
		}
		if ( (int) ( $titles['knowledgegraph_logo_id'] ?? 0 ) > 0 ) {
			$out['core.site.logo_id'] = (int) $titles['knowledgegraph_logo_id'];
		}
		if ( (int) ( $titles['open_graph_image_id'] ?? 0 ) > 0 ) {
			$out['meta.social_image'] = (int) $titles['open_graph_image_id'];
		}

		$profiles = array();
		$facebook = self::profile_url( $titles['social_url_facebook'] ?? '' );
		if ( '' !== $facebook ) {
			$profiles[] = $facebook;
		}
		foreach ( preg_split( '/\s+/', (string) ( $titles['social_additional_profiles'] ?? '' ) ) ?: array() as $url ) {
			$url = self::profile_url( $url );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		$handle = ltrim( trim( (string) ( $titles['twitter_author_names'] ?? '' ) ), '@' );
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
			$profiles[]         = 'https://x.com/' . $handle;
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}

		foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest' ) as $service ) {
			$code = $general[ $service . '_verify' ] ?? '';
			if ( is_string( $code ) && '' !== trim( $code ) ) {
				$out[ 'meta.verification.' . $service ] = trim( $code );
			}
		}
		foreach ( array(
			'breadcrumbs_separator'  => 'separator',
			'breadcrumbs_home_label' => 'home_label',
			'breadcrumbs_prefix'     => 'prefix',
		) as $from => $to ) {
			if ( is_string( $general[ $from ] ?? null ) && '' !== trim( $general[ $from ] ) ) {
				$out[ 'schema.breadcrumbs.' . $to ] = html_entity_decode( $general[ $from ], ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( isset( $general['breadcrumbs_blog_page'] ) ) {
			$out['schema.breadcrumbs.show_blog'] = $on( $general['breadcrumbs_blog_page'] );
		}
		if ( isset( $general['attachment_redirect_urls'] ) ) {
			$out['meta.attachment_redirect'] = $on( $general['attachment_redirect_urls'] );
		}

		return $out;
	}

	/**
	 * Eine Zeile der Tabelle; jede Quelle der Zeile wird eine eigene Regel.
	 *
	 * @param array $row Zeile.
	 * @return array<int, array> Neutrale Weiterleitungen.
	 */
	public static function redirects_from_row( array $row ) {
		$sources = self::unpack( $row['sources'] ?? array() );
		$out     = array();
		foreach ( is_array( $sources ) ? array_values( $sources ) : array() as $index => $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$out[] = array(
				// Mehrere Quellen je Zeile: eindeutige Nummer fuer das Protokoll.
				'id'             => (int) $row['id'],
				'part'           => (int) $index,
				'source'         => (string) ( $source['pattern'] ?? '' ),
				'match'          => (string) ( $source['comparison'] ?? 'exact' ),
				'case_sensitive' => false,
				'target'         => (string) ( $row['url_to'] ?? '' ),
				'code'           => (int) ( $row['header_code'] ?? 301 ),
				'enabled'        => 'active' === ( $row['status'] ?? 'active' ),
				'hits'           => (int) ( $row['hits'] ?? 0 ),
				'last_hit'       => (string) ( $row['last_accessed'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * @param mixed $value Wert, ggf. serialisiert.
	 * @return mixed
	 */
	private static function unpack( $value ) {
		if ( is_string( $value ) && 1 === preg_match( '/^[aOs]:\d+:/', $value ) ) {
			$data = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- fremde Daten, ohne Klassen.

			return false === $data ? $value : $data;
		}

		return $value;
	}
}
