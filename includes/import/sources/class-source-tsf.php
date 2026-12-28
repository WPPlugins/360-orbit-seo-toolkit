<?php

/**
 * Importquelle The SEO Framework (TSF).
 *
 * Speicherorte (Code von TSF 5.2.1 auf der Testseite):
 * - Beitraege: Post-Meta `_genesis_title`, `_genesis_description`,
 *   `_genesis_canonical_uri`, `_genesis_noindex|nofollow|noarchive` (1 =
 *   erzwungen, -1 = erzwungen indexieren/folgen, 0 bzw. fehlt = Regel),
 *   `_open_graph_*`, `_twitter_*`, `_social_image_url|_id`,
 *   `_tsf_title_no_blogname` (1 = ohne Website-Namen), `redirect`,
 *   Hauptkategorie `_primary_term_{taxonomie}`. Leere Werte loescht TSF.
 * - Terms und Autoren: ein Array in `autodescription-term-settings` bzw.
 *   `autodescription-user-settings` (doctitle, description, canonical,
 *   noindex …, title_no_blog_name, social_image_*), auch mit leeren Werten.
 * - Einstellungen: `autodescription-site-settings`, NICHT mit den Standards
 *   gemischt (fehlende Schluessel = Standard, siehe DEFAULTS).
 * - Keine Variablen: TSF haengt an eigene Titel den Website-Namen mit dem
 *   Trennzeichen an (links oder rechts), ausser bei `_tsf_title_no_blogname`
 *   oder `title_rem_additions`. Der Import schreibt das als Variablen aus,
 *   damit der Titel gleich bleibt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Tsf extends Wp360_Seo_Toolkit_Import_Source {

	const OPTION = 'autodescription-site-settings';

	const TERM_META = 'autodescription-term-settings';

	const USER_META = 'autodescription-user-settings';

	/** Post-Meta, die einen Beitrag zum Kandidaten machen. */
	const POST_KEYS = array( '_genesis_title', '_genesis_description', '_genesis_canonical_uri', '_genesis_noindex', '_genesis_nofollow', '_genesis_noarchive', '_open_graph_title', '_open_graph_description', '_twitter_title', '_twitter_description', '_social_image_url', '_social_image_id', 'redirect' );

	/** Standards von TSF fuer die gelesenen Schluessel (setup.class.php). */
	const DEFAULTS = array(
		'site_title'             => '',
		'title_separator'        => 'hyphen',
		'title_location'         => 'right',
		'title_rem_additions'    => 0,
		'title_rem_prefixes'     => 0,
		'homepage_title'         => '',
		'homepage_description'   => '',
		'homepage_tagline'       => 1,
		'homepage_title_tagline' => '',
		'home_title_location'    => 'right',
		'author_noindex'         => 0,
		'date_noindex'           => 1,
		'noindex_post_types'     => array( 'attachment' => 1 ),
		'noindex_taxonomies'     => array( 'post_format' => 1 ),
		'knowledge_type'         => 'organization',
		'knowledge_logo'         => 1,
		'knowledge_name'         => '',
		'knowledge_logo_id'      => 0,
		'twitter_site'           => '',
		'social_image_fb_id'     => 0,
	);

	/** Trennzeichen-Kennungen von TSF => Zeichen. */
	const SEPARATORS = array(
		'hyphen' => '-',
		'pipe'   => '|',
		'ndash'  => '–',
		'mdash'  => '—',
		'bull'   => '•',
		'middot' => '·',
		'lsaquo' => '‹',
		'rsaquo' => '›',
		'frasl'  => '⁄',
		'laquo'  => '«',
		'raquo'  => '»',
		'le'     => '≤',
		'ge'     => '≥',
		'lt'     => '<',
		'gt'     => '>',
	);

	/** Profile im Wissensgraphen. */
	const PROFILES = array( 'knowledge_facebook', 'knowledge_twitter', 'knowledge_instagram', 'knowledge_youtube', 'knowledge_linkedin', 'knowledge_pinterest', 'knowledge_tiktok', 'knowledge_soundcloud', 'knowledge_tumblr' );

	public function slug() {
		return 'tsf';
	}

	public function name() {
		return 'The SEO Framework';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['The SEO Framework'];
	}

	public function detect() {
		// Die Schluessel _genesis_* und redirect teilt TSF mit Genesis und anderen; ohne die Option kein TSF.
		if ( ! is_array( get_option( self::OPTION ) ) ) {
			return array_fill_keys( self::AREAS, 0 );
		}

		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => $this->count_arrays( 'term', self::TERM_META ),
			'users'     => $this->count_arrays( 'user', self::USER_META ),
			'settings'  => is_array( get_option( self::OPTION ) ) ? 1 : 0,
			'redirects' => $this->redirect_posts( 0, 0 ),
		);
	}

	/** @return array Einstellungen von TSF mit Standards. */
	private function site() {
		return self::site_from_option( get_option( self::OPTION ) );
	}

	/**
	 * Objekte, deren Array mindestens einen Wert traegt (TSF speichert auch leere).
	 *
	 * @param string $type post, term, user.
	 * @param string $key  Meta-Schluessel.
	 * @return int
	 */
	private function count_arrays( $type, $key ) {
		global $wpdb;
		$table = 'term' === $type ? $wpdb->termmeta : $wpdb->usermeta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kerntabellen, nur lesend.
		$values = (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM %i WHERE meta_key = %s", $table, $key ) );
		$count  = 0;
		foreach ( $values as $value ) {
			$neutral = self::archive_from_data( (array) maybe_unserialize( $value ), self::DEFAULTS );
			if ( array_filter( $neutral ) ) {
				++$count;
			}
		}

		return $count;
	}

	public function post_ids( $after, $limit ) {
		return $this->meta_objects( 'post', self::POST_KEYS, array( '_primary_term_' ), $after, $limit );
	}

	public function read_post( $id ) {
		return self::post_from_meta( $this->meta_map( 'post', $id ), $this->site() );
	}

	public function term_ids( $after, $limit ) {
		return $this->meta_objects( 'term', array( self::TERM_META ), array(), $after, $limit );
	}

	public function read_term( $id ) {
		return self::archive_from_data( (array) get_term_meta( (int) $id, self::TERM_META, true ), $this->site() );
	}

	public function user_ids( $after, $limit ) {
		return $this->meta_objects( 'user', array( self::USER_META ), array(), $after, $limit );
	}

	public function read_user( $id ) {
		$neutral = self::archive_from_data( (array) get_user_meta( (int) $id, self::USER_META, true ), $this->site() );

		return array(
			'title'       => $neutral['title'],
			'description' => $neutral['description'],
			'robots'      => $neutral['robots'],
		);
	}

	public function read_settings() {
		$option = get_option( self::OPTION );
		if ( ! is_array( $option ) ) {
			return array();
		}
		$post_types = array_values( get_post_types( array( 'public' => true ) ) );
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			$taxonomies[ $taxonomy->name ] = (string) $taxonomy->labels->singular_name;
		}

		return self::settings_from_option( $option, $post_types, $taxonomies );
	}

	/**
	 * Beitraege mit Weiterleitung (Meta `redirect`).
	 *
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl; 0 = zaehlen.
	 * @return array<int, int>|int
	 */
	private function redirect_posts( $after, $limit ) {
		return $this->meta_objects( 'post', array( 'redirect' ), array(), $after, $limit );
	}

	public function read_redirects( $after, $limit ) {
		$ids = $this->redirect_posts( (int) $after, (int) $limit );
		$out = array();
		foreach ( $ids as $id ) {
			$rule = self::redirect_from_post( (string) wp_make_link_relative( (string) get_permalink( $id ) ), (string) get_post_meta( $id, 'redirect', true ), $id );
			if ( $rule ) {
				$out[] = $rule;
			}
		}

		return array(
			'rules' => $out,
			'last'  => $ids ? (int) end( $ids ) : (int) $after,
			'done'  => count( $ids ) < (int) $limit,
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Einstellungen von TSF mit Standards fuer fehlende Schluessel.
	 *
	 * @param mixed $option Option `autodescription-site-settings`.
	 * @return array
	 */
	public static function site_from_option( $option ) {
		return array_merge( self::DEFAULTS, is_array( $option ) ? $option : array() );
	}

	/**
	 * Titel so, wie TSF ihn ausgibt: mit Website-Namen und Trennzeichen.
	 *
	 * @param string $title     Eigener Titel.
	 * @param bool   $no_brand  Ohne Website-Namen (Schalter des Objekts).
	 * @param array  $site      Einstellungen mit Standards.
	 * @return string
	 */
	public static function branded( $title, $no_brand, array $site ) {
		$title = trim( (string) $title );
		if ( '' === $title || $no_brand || ! empty( $site['title_rem_additions'] ) ) {
			return $title;
		}
		$name = trim( (string) $site['site_title'] );
		$name = '' !== $name ? $name : '%sitename%';

		return 'left' === $site['title_location'] ? $name . ' %sep% ' . $title : $title . ' %sep% ' . $name;
	}

	/**
	 * Robots aus den Werten -1/0/1.
	 *
	 * @param mixed $noindex   noindex.
	 * @param mixed $nofollow  nofollow.
	 * @param mixed $noarchive noarchive.
	 * @return array{robots: array<string, bool>, force_index: bool}
	 */
	public static function robots( $noindex, $nofollow, $noarchive ) {
		$robots = array();
		foreach ( array(
			'noindex'   => $noindex,
			'nofollow'  => $nofollow,
			'noarchive' => $noarchive,
		) as $flag => $value ) {
			if ( 1 === (int) $value ) {
				$robots[ $flag ] = true;
			}
		}

		return array(
			'robots'      => $robots,
			'force_index' => -1 === (int) $noindex,
		);
	}

	/**
	 * @param array<string, mixed> $meta Post-Meta.
	 * @param array                $site Einstellungen mit Standards.
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_meta( array $meta, array $site ) {
		$get    = static fn ( $key ) => is_scalar( $meta[ $key ] ?? null ) ? trim( (string) $meta[ $key ] ) : '';
		$robots = self::robots( $get( '_genesis_noindex' ), $get( '_genesis_nofollow' ), $get( '_genesis_noarchive' ) );

		$neutral = array(
			'title'          => self::branded( $get( '_genesis_title' ), '1' === $get( '_tsf_title_no_blogname' ), $site ),
			'description'    => $get( '_genesis_description' ),
			'canonical'      => $get( '_genesis_canonical_uri' ),
			'robots'         => $robots['robots'],
			'force_index'    => $robots['force_index'],
			'og_title'       => $get( '_open_graph_title' ),
			'og_description' => $get( '_open_graph_description' ),
			'og_image'       => self::image( $get( '_social_image_id' ), $get( '_social_image_url' ) ),
			'x_title'        => $get( '_twitter_title' ),
			'x_description'  => $get( '_twitter_description' ),
			'primary_terms'  => array(),
		);
		foreach ( $meta as $key => $value ) {
			if ( preg_match( '/^_primary_term_([a-z0-9_-]+)$/', (string) $key, $match ) && is_numeric( $value ) && (int) $value > 0 ) {
				$neutral['primary_terms'][ $match[1] ] = (int) $value;
			}
		}

		return $neutral;
	}

	/**
	 * Term oder Autor (gleiches Array).
	 *
	 * @param array $data Werte aus `autodescription-term-settings` bzw. `-user-settings`.
	 * @param array $site Einstellungen mit Standards.
	 * @return array Neutrales Objekt.
	 */
	public static function archive_from_data( array $data, array $site ) {
		$get    = static fn ( $key ) => is_scalar( $data[ $key ] ?? null ) ? trim( (string) $data[ $key ] ) : '';
		$robots = self::robots( $get( 'noindex' ), $get( 'nofollow' ), $get( 'noarchive' ) );

		return array(
			'title'       => self::branded( $get( 'doctitle' ), '1' === $get( 'title_no_blog_name' ), $site ),
			'description' => $get( 'description' ),
			'canonical'   => $get( 'canonical' ),
			'robots'      => $robots['robots'],
			'force_index' => $robots['force_index'],
			'og_image'    => self::image( $get( 'social_image_id' ), $get( 'social_image_url' ) ),
		);
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * Ohne eigene Titel erzeugt TSF Beitragstitel mit Website-Namen und Archivtitel
	 * mit Praefix („Kategorie: …“, title_rem_prefixes aus); beides wird zu Vorlagen
	 * je Inhaltstyp und Taxonomie.
	 *
	 * @param array                 $option     Option `autodescription-site-settings`.
	 * @param array<int, string>    $post_types Oeffentliche Inhaltstypen.
	 * @param array<string, string> $taxonomies Oeffentliche Taxonomien => Bezeichnung (Einzahl).
	 * @return array<string, mixed>
	 */
	public static function settings_from_option( array $option, array $post_types = array(), array $taxonomies = array() ) {
		$site = self::site_from_option( $option );
		$out  = array();

		$out['core.separator'] = self::SEPARATORS[ (string) $site['title_separator'] ] ?? '-';
		foreach ( $post_types as $type ) {
			if ( 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', (string) $type ) && 'attachment' !== $type ) {
				$out[ 'meta.templates.post:' . $type . '.title' ] = self::branded( '%title%', false, $site );
			}
		}
		foreach ( $taxonomies as $taxonomy => $label ) {
			if ( 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', (string) $taxonomy ) && 'post_format' !== $taxonomy ) {
				$term = empty( $site['title_rem_prefixes'] ) && '' !== trim( (string) $label ) ? trim( (string) $label ) . ': %term%' : '%term%';
				$out[ 'meta.templates.tax:' . $taxonomy . '.title' ] = self::branded( $term . ' %page%', false, $site );
			}
		}

		$home = trim( (string) $site['homepage_title'] );
		if ( '' !== $home ) {
			$tagline = trim( (string) $site['homepage_title_tagline'] );
			$tagline = '' !== $tagline ? $tagline : '%sitedesc%';
			if ( ! empty( $site['homepage_tagline'] ) ) {
				$home = 'left' === $site['home_title_location'] ? $tagline . ' %sep% ' . $home : $home . ' %sep% ' . $tagline;
			}
			$out['meta.templates.home.title'] = $home;
		}
		if ( '' !== trim( (string) $site['homepage_description'] ) ) {
			$out['meta.templates.home.description'] = (string) $site['homepage_description'];
		}

		foreach ( array(
			'noindex_post_types' => 'post_types',
			'noindex_taxonomies' => 'taxonomies',
		) as $key => $group ) {
			$list = is_array( $site[ $key ] ) ? $site[ $key ] : array();
			// Anhaenge und Beitragsformate stehen im Toolkit ohne Festlegung auf noindex.
			$list = array_merge( array( 'post_types' === $group ? 'attachment' : 'post_format' => 0 ), $list );
			foreach ( $list as $slug => $on ) {
				if ( is_string( $slug ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) ) {
					$out[ 'core.indexing.' . $group . '.' . $slug ] = empty( $on );
				}
			}
		}
		$out['core.indexing.author_archive'] = empty( $site['author_noindex'] );
		$out['meta.date_archive_noindex']    = ! empty( $site['date_noindex'] );

		$person                = 'person' === $site['knowledge_type'];
		$out['core.site.type'] = $person ? 'person' : 'organization';
		$out['core.site.kind'] = $person ? 'person' : 'organization';
		if ( '' !== trim( (string) $site['knowledge_name'] ) ) {
			$out['core.site.name'] = (string) $site['knowledge_name'];
		}
		if ( ! empty( $site['knowledge_logo'] ) && (int) $site['knowledge_logo_id'] > 0 ) {
			$out['core.site.logo_id'] = (int) $site['knowledge_logo_id'];
		}
		$profiles = array();
		foreach ( self::PROFILES as $key ) {
			$url = self::profile_url( $site[ $key ] ?? '' );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		$handle = ltrim( trim( (string) $site['twitter_site'] ), '@' );
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
			$profiles[]         = 'https://x.com/' . $handle;
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}
		if ( (int) $site['social_image_fb_id'] > 0 ) {
			$out['meta.social_image'] = (int) $site['social_image_fb_id'];
		}
		foreach ( array(
			'google'    => 'google_verification',
			'bing'      => 'bing_verification',
			'yandex'    => 'yandex_verification',
			'baidu'     => 'baidu_verification',
			'pinterest' => 'pint_verification',
		) as $service => $key ) {
			$code = $site[ $key ] ?? '';
			if ( is_string( $code ) && '' !== trim( $code ) ) {
				$out[ 'meta.verification.' . $service ] = trim( $code );
			}
		}

		return $out;
	}

	/**
	 * Weiterleitung eines Beitrags („Beitragsadresse → Ziel“, 301 wie TSF).
	 *
	 * @param string $path   Pfad des Beitrags.
	 * @param string $target Ziel aus `redirect`.
	 * @param int    $id     Beitrag.
	 * @return array|null Neutrale Weiterleitung.
	 */
	public static function redirect_from_post( $path, $target, $id ) {
		$path   = trim( (string) $path );
		$target = trim( (string) $target );
		if ( '' === $path || '' === $target || '/' === $path ) {
			return null;
		}

		return array(
			'id'     => (int) $id,
			'source' => $path,
			'match'  => 'exact',
			'target' => $target,
			'code'   => 301,
		);
	}
}
