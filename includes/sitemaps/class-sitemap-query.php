<?php

/**
 * Abfragen der Sitemaps (SPEC-seo-toolkit-sitemaps.md, Abschnitt 3).
 *
 * Eine Seite steht nur in der Sitemap, wenn dieselbe Entscheidung wie fuers
 * Robots-Tag (Wp360_Seo_Toolkit_Robots) sie indexierbar nennt, sie
 * veroeffentlicht und ohne Passwort ist, ihr Canonical nicht auf eine andere
 * Adresse zeigt und sie nicht einzeln ausgeschlossen ist.
 *
 * Beitraege: Ausschluss per LEFT JOIN … IS NULL auf die Merker
 * `_wp360_st_noindex` und `_wp360_st_sitemap_exclude`, Blaettern per Keyset
 * (Spike T1). Die Startseite steht als erster Eintrag in der Sitemap der Seiten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemap_Query {

	/** @return int Eintraege je Teil-Sitemap (Einstellung, 100 bis 10.000). */
	public static function size() {
		return max( 100, min( 10000, (int) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'max_entries' ) ) );
	}

	/**
	 * Inhaltstypen in der Sitemap: oeffentlich, indexierbar, nicht abgeschaltet.
	 * Anhaenge nur, wenn WordPress Anhangseiten zeigt und `meta` sie nicht weiterleitet.
	 *
	 * @return array<int, string>
	 */
	public static function post_types() {
		$switches = (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'post_types' );
		$types    = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( false === ( $switches[ $type ] ?? true ) || Wp360_Seo_Toolkit_Robots::post_type_noindex( $type ) ) {
				continue;
			}
			if ( 'attachment' === $type && ( '1' !== (string) get_option( 'wp_attachment_pages_enabled', '1' ) || Wp360_Seo_Toolkit_Settings::get( 'meta', 'attachment_redirect' ) ) ) {
				continue;
			}
			$types[] = $type;
		}

		return $types;
	}

	/** @return array<int, string> Taxonomien in der Sitemap. */
	public static function taxonomies() {
		$switches = (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'taxonomies' );
		$out      = array();
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( false !== ( $switches[ $taxonomy ] ?? true ) && ! Wp360_Seo_Toolkit_Robots::taxonomy_noindex( $taxonomy ) ) {
				$out[] = $taxonomy;
			}
		}

		return $out;
	}

	/** @return bool Autoren in der Sitemap. */
	public static function authors_enabled() {
		return (bool) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'authors' ) && ! Wp360_Seo_Toolkit_Robots::author_noindex();
	}

	/** @return int Statische Startseite (0 bei Beitraegen auf der Startseite). */
	public static function front_page_id() {
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	/* ---------------------------------------------------------------- */
	/* Beitraege                                                        */
	/* ---------------------------------------------------------------- */

	/**
	 * Alle IDs eines Inhaltstyps nach den Merkern, aufsteigend, mit Datum.
	 *
	 * @param string $type Inhaltstyp.
	 * @return array<int, string> ID => juengstes Datum (GMT).
	 */
	public static function post_rows( $type ) {
		global $wpdb;
		$status = 'attachment' === $type ? 'inherit' : 'publish';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ergebnis liegt im Zwischenspeicher der Sitemap.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_modified_gmt, p.post_date_gmt FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s
				WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = '' AND n.post_id IS NULL AND x.post_id IS NULL AND a.post_id IS NULL
				ORDER BY p.ID ASC",
				Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
				Wp360_Seo_Toolkit_Fields::PREFIX . 'sitemap_exclude',
				Wp360_Seo_Toolkit_Robots::AUTO_NOINDEX,
				$type,
				$status
			)
		);
		$out   = array();
		$front = self::front_page_id();
		foreach ( (array) $rows as $row ) {
			if ( (int) $row->ID === $front ) {
				continue;
			}
			$out[ (int) $row->ID ] = Wp360_Seo_Toolkit_Sitemap_Builder::newest( array( $row->post_modified_gmt, $row->post_date_gmt ) );
		}

		return $out;
	}

	/**
	 * Eintraege einer Teil-Sitemap fuer Beitraege.
	 *
	 * @param string $type   Inhaltstyp.
	 * @param int    $after  Start-ID (Eintraege mit groesserer ID).
	 * @param int    $limit  Anzahl.
	 * @param bool   $images Bilder ausgeben.
	 * @return array<int, array{loc: string, lastmod: string, images: array<int, string>}>
	 */
	public static function post_items( $type, $after, $limit, $images ) {
		global $wpdb;
		$status = 'attachment' === $type ? 'inherit' : 'publish';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ergebnis liegt im Zwischenspeicher der Sitemap.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s
				WHERE p.post_type = %s AND p.post_status = %s AND p.post_password = '' AND n.post_id IS NULL AND x.post_id IS NULL AND a.post_id IS NULL AND p.ID > %d
				ORDER BY p.ID ASC LIMIT %d",
				Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
				Wp360_Seo_Toolkit_Fields::PREFIX . 'sitemap_exclude',
				Wp360_Seo_Toolkit_Robots::AUTO_NOINDEX,
				$type,
				$status,
				(int) $after,
				(int) $limit
			)
		);
		$ids   = array_map( 'intval', (array) $ids );
		$front = self::front_page_id();
		$ids   = array_values( array_diff( $ids, array( $front ) ) );
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, true, true );
		$posts = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof WP_Post ) {
				$posts[ $id ] = $post;
			}
		}
		$pictures = $images ? Wp360_Seo_Toolkit_Sitemap_Images::for_posts( $posts ) : array();

		$items = array();
		foreach ( $posts as $id => $post ) {
			$url = 'attachment' === $type ? (string) get_attachment_link( $post ) : (string) get_permalink( $post );
			if ( '' === $url || self::canonical_elsewhere( get_post_meta( $id, Wp360_Seo_Toolkit_Fields::PREFIX . 'canonical', true ), $url ) ) {
				continue;
			}
			$items[] = array(
				'loc'     => $url,
				'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( array( $post->post_modified_gmt, $post->post_date_gmt ) ),
				'images'  => $pictures[ $id ] ?? array(),
			);
		}

		return $items;
	}

	/**
	 * Eintrag der Startseite (erster Eintrag der Sitemap der Seiten).
	 *
	 * @param bool $images Bilder ausgeben.
	 * @return array|null
	 */
	public static function home_item( $images ) {
		$front = self::front_page_id();
		if ( $front ) {
			$post = get_post( $front );
			if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
				return null;
			}
			if ( ! Wp360_Seo_Toolkit_Robots::for_post( $post )['index'] || (int) get_post_meta( $front, Wp360_Seo_Toolkit_Fields::PREFIX . 'sitemap_exclude', true ) ) {
				return null;
			}
			$pictures = $images ? Wp360_Seo_Toolkit_Sitemap_Images::for_posts( array( $front => $post ) ) : array();

			return array(
				'loc'     => home_url( '/' ),
				'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( array( $post->post_modified_gmt, $post->post_date_gmt ) ),
				'images'  => $pictures[ $front ] ?? array(),
			);
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ergebnis liegt im Zwischenspeicher der Sitemap.
		$newest = (string) $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" );

		return array(
			'loc'     => home_url( '/' ),
			'lastmod' => $newest,
			'images'  => array(),
		);
	}

	/* ---------------------------------------------------------------- */
	/* Begriffe und Autoren                                             */
	/* ---------------------------------------------------------------- */

	/**
	 * IDs der Begriffe mit veroeffentlichten Inhalten, ohne noindex-Merker.
	 *
	 * @param string $taxonomy Taxonomie.
	 * @return array<int, int>
	 */
	public static function term_ids( $taxonomy ) {
		$ids = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'fields'     => 'ids',
				'orderby'    => 'term_id',
				'order'      => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- einmal je Erzeugen, Ergebnis im Zwischenspeicher.
				'meta_query' => array(
					array(
						'key'     => Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * @param string          $taxonomy Taxonomie.
	 * @param array<int, int> $ids      Begriffe dieser Teil-Sitemap.
	 * @return array<int, array{loc: string, lastmod: string}>
	 */
	public static function term_items( $taxonomy, array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		global $wpdb;
		update_termmeta_cache( $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Platzhalter je ID; Ergebnis im Zwischenspeicher.
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, MAX(p.post_modified_gmt) AS modified FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND p.post_status = 'publish' AND tt.term_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") GROUP BY tt.term_id", array_merge( array( $taxonomy ), $ids ) ) );
		$lastmod = array();
		foreach ( (array) $rows as $row ) {
			$lastmod[ (int) $row->term_id ] = (string) $row->modified;
		}
		$items = array();
		foreach ( $ids as $id ) {
			$term = get_term( $id, $taxonomy );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$link = get_term_link( $term );
			if ( ! is_string( $link ) || self::canonical_elsewhere( get_term_meta( $id, Wp360_Seo_Toolkit_Fields::PREFIX . 'canonical', true ), $link ) ) {
				continue;
			}
			$items[] = array(
				'loc'     => $link,
				'lastmod' => $lastmod[ $id ] ?? '',
			);
		}

		return $items;
	}

	/**
	 * Autoren mit veroeffentlichten Beitraegen, ohne eigenes noindex.
	 *
	 * @return array<int, string> Benutzer-ID => juengster Beitrag (GMT), aufsteigend nach ID.
	 */
	public static function author_rows() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Ergebnis liegt im Zwischenspeicher der Sitemap.
		$rows = $wpdb->get_results( "SELECT post_author, MAX(post_modified_gmt) AS modified FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_password = '' GROUP BY post_author ORDER BY post_author ASC" );
		$ids  = array_map(
			static function ( $row ) {
				return (int) $row->post_author;
			},
			(array) $rows
		);
		if ( $ids ) {
			cache_users( $ids );
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$id     = (int) $row->post_author;
			$robots = get_user_meta( $id, Wp360_Seo_Toolkit_Fields::PREFIX . 'robots', true );
			if ( $id > 0 && empty( $robots['noindex'] ) ) {
				$out[ $id ] = (string) $row->modified;
			}
		}

		return $out;
	}

	/**
	 * @param array<int, string> $rows Benutzer-ID => Datum.
	 * @return array<int, array{loc: string, lastmod: string}>
	 */
	public static function author_items( array $rows ) {
		$items = array();
		foreach ( $rows as $id => $modified ) {
			$items[] = array(
				'loc'     => get_author_posts_url( (int) $id ),
				'lastmod' => $modified,
			);
		}

		return $items;
	}

	/**
	 * Ob ein eingetragenes Canonical auf eine andere Adresse zeigt. Reine Logik.
	 *
	 * @param mixed  $canonical Feld.
	 * @param string $url       Adresse der Seite.
	 * @return bool
	 */
	public static function canonical_elsewhere( $canonical, $url ) {
		$canonical = is_string( $canonical ) ? trim( $canonical ) : '';
		if ( '' === $canonical ) {
			return false;
		}

		return rtrim( strtolower( $canonical ), '/' ) !== rtrim( strtolower( (string) $url ), '/' );
	}
}
