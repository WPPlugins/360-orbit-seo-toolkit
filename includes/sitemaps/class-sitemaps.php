<?php

/**
 * Modul `sitemaps`: XML-Sitemaps unter /sitemap_index.xml
 * (SPEC-seo-toolkit-sitemaps.md).
 *
 * - init() meldet den Einstellungsabschnitt und den Zwischenspeicher an;
 *   Routen, Ausgabe und das Abschalten der WordPress-Sitemap nur nach
 *   Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' ). Bei Konflikt (z. B.
 *   Yoast) bleibt alles unangetastet.
 * - Ausgabe an `parse_request`, vor der Hauptabfrage; danach exit.
 * - Rewrite-Regeln gleicht sync_rewrite_rules() (aus core, `wp_loaded`) mit
 *   dem Zustand des Moduls ab (an/aus, Konflikt, Notausschalter) und mit der
 *   ganzen Liste rules(): Eine neue Regel einer neuen Version wird so auch
 *   ohne Neuaktivieren gespeichert.
 * - Dazu robots.txt, llms.txt und die IndexNow-Schluesseldatei (Routen hier),
 *   IndexNow und die HTML-Sitemap (eigene Klassen).
 * - Weite noindex-Lage (Suchmaschinen abgehalten, Staging Guard) wird je
 *   Anfrage geprueft, nicht zwischengespeichert: Index leer, Teile 404.
 * - Weitere Sitemaps (Pro: News, Video) ueber den Filter
 *   `wp360_st_sitemap_providers` mit `kind` = custom, `pages` und `items`.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemaps {

	const QUERY_VAR = 'wp360_st_sitemap';

	const PAGE_VAR = 'wp360_st_sitemap_page';

	/** Schluessel der Index-Regel in `rewrite_rules`. */
	const INDEX_RULE = '^sitemap_index\.xml$';

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'sitemaps', self::defaults(), array( __CLASS__, 'sanitize' ) );
		Wp360_Seo_Toolkit_Sitemap_Cache::init();
		// Immer angemeldet, damit bei Konflikt kein roher Shortcode auf der Seite steht.
		Wp360_Seo_Toolkit_Html_Sitemap::init();
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Sitemaps_Settings_Tab::init();
		}
		add_filter( 'wp360_st_real_files', array( __CLASS__, 'real_files' ) );
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' ) ) {
			return;
		}
		Wp360_Seo_Toolkit_Robots_Txt::init();
		Wp360_Seo_Toolkit_Indexnow::init();
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'handle' ), 1 );
		add_filter( 'wp_sitemaps_enabled', '__return_false' );
	}

	/* ---------------------------------------------------------------- */
	/* Einstellungen                                                    */
	/* ---------------------------------------------------------------- */

	/** @return array Standardwerte des Abschnitts (Oberflaeche folgt im Reiter „Sitemaps“). */
	public static function defaults() {
		return array(
			// Inhaltstyp/Taxonomie => in der Sitemap (fehlt = ja, sofern indexierbar).
			'post_types'  => array(),
			'taxonomies'  => array(),
			'authors'     => true,
			'images'          => true,
			'max_entries'     => 1000,
			// robots.txt: eigene Zeilen, KI-Crawler => gesperrt (fehlt = erlaubt).
			'robots_lines'    => '',
			'ai_crawlers'     => array(),
			// llms.txt: an, Einleitung, weitere Inhaltstypen => aufnehmen.
			'llms'            => true,
			'llms_intro'      => '',
			'llms_post_types' => array(),
			// IndexNow: standardmaessig aus, Schluessel beim Einschalten erzeugt.
			'indexnow'        => false,
			'indexnow_key'    => '',
			// News- und Video-Sitemap (P3): an/aus, Inhaltstypen (Liste), Kategorien (IDs, leer = alle), Name der Publikation.
			'news'            => false,
			'news_post_types' => array( 'post' ),
			'news_terms'      => array(),
			'news_name'       => '',
			'video'           => false,
			'video_oembed'    => false,
		);
	}

	/**
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$switches = static function ( $list ) {
			$out = array();
			foreach ( (array) $list as $slug => $on ) {
				if ( is_string( $slug ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) ) {
					$out[ $slug ] = (bool) $on;
				}
			}
			return $out;
		};

		return array(
			'post_types'  => $switches( $values['post_types'] ?? array() ),
			'taxonomies'  => $switches( $values['taxonomies'] ?? array() ),
			'authors'     => (bool) ( $values['authors'] ?? true ),
			'images'      => (bool) ( $values['images'] ?? true ),
			'max_entries'     => max( 100, min( 10000, (int) ( $values['max_entries'] ?? 1000 ) ) ),
			'robots_lines'    => self::text( $values['robots_lines'] ?? '', Wp360_Seo_Toolkit_Robots_Txt::MAX_LENGTH ),
			'ai_crawlers'     => self::crawlers( $values['ai_crawlers'] ?? array() ),
			'llms'            => (bool) ( $values['llms'] ?? true ),
			'llms_intro'      => self::text( $values['llms_intro'] ?? '', 2000 ),
			'llms_post_types' => $switches( $values['llms_post_types'] ?? array() ),
			'indexnow'        => (bool) ( $values['indexnow'] ?? false ),
			'indexnow_key'    => is_string( $values['indexnow_key'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $values['indexnow_key'] ) ? $values['indexnow_key'] : '',
			'news'            => (bool) ( $values['news'] ?? false ),
			'news_post_types' => array_values( array_filter( array_map( 'strval', (array) ( $values['news_post_types'] ?? array() ) ), static fn ( $slug ) => 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) ) ),
			'news_terms'      => array_values( array_unique( array_filter( array_map( 'intval', (array) ( $values['news_terms'] ?? array() ) ) ) ) ),
			'news_name'       => self::text( $values['news_name'] ?? '', 200 ),
			'video'           => (bool) ( $values['video'] ?? false ),
			'video_oembed'    => (bool) ( $values['video_oembed'] ?? false ),
		);
	}

	/**
	 * @param mixed $value Crawler => gesperrt.
	 * @return array<string, bool> Nur bekannte Crawler.
	 */
	private static function crawlers( $value ) {
		$out = array();
		foreach ( (array) $value as $bot => $on ) {
			if ( in_array( (string) $bot, Wp360_Seo_Toolkit_Robots_Txt::AI_CRAWLERS, true ) && is_scalar( $on ) ) {
				$out[ (string) $bot ] = ! empty( $on ) && '0' !== (string) $on;
			}
		}

		return $out;
	}

	/**
	 * Mehrzeiliger Text ohne HTML, Zeilenenden einheitlich.
	 *
	 * @param mixed $value Wert.
	 * @param int   $max   Hoechstlaenge.
	 * @return string
	 */
	private static function text( $value, $max ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
		$value = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $value ) : trim( strip_tags( $value ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/* ---------------------------------------------------------------- */
	/* Routen                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Eigene Rewrite-Regeln. Alte Adressen zuerst, sonst faengt die allgemeine
	 * Regel „sitemap-index“ nicht ab.
	 *
	 * @return array<string, string> Ausdruck => Ziel.
	 */
	public static function rules() {
		return array(
			'^sitemap\.xml$'                       => 'index.php?' . self::QUERY_VAR . '=redirect',
			'^sitemap-index\.xml$'                 => 'index.php?' . self::QUERY_VAR . '=redirect',
			self::INDEX_RULE                       => 'index.php?' . self::QUERY_VAR . '=index',
			'^sitemap\.xsl$'                       => 'index.php?' . self::QUERY_VAR . '=xsl',
			'^llms\.txt$'                          => 'index.php?' . self::QUERY_VAR . '=llms',
			'^([a-f0-9]{32})\.txt$'                => 'index.php?' . self::QUERY_VAR . '=indexnow&' . self::PAGE_VAR . '=$matches[1]',
			'^([a-z0-9_-]+)-sitemap([0-9]*)\.xml$' => 'index.php?' . self::QUERY_VAR . '=$matches[1]&' . self::PAGE_VAR . '=$matches[2]',
		);
	}

	public static function add_rewrite_rules() {
		foreach ( self::rules() as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * @param array $vars Abfragevariablen.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::PAGE_VAR;

		return $vars;
	}

	/**
	 * Gleicht die gespeicherten Rewrite-Regeln mit dem Zustand des Moduls ab
	 * (Aktivieren, Modul an/aus, Konflikt kommt/geht). Haengt in core an
	 * `wp_loaded`, laeuft also auch, wenn das Modul aus ist.
	 */
	public static function sync_rewrite_rules() {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return;
		}
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) ) {
			return;
		}
		// Yoast meldet dieselben Ausdruecke an; zaehlen nur unsere Regeln.
		$want = Wp360_Seo_Toolkit_Plugin::is_enabled( 'sitemaps' ) && Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' );
		if ( self::rules_state( $rules, self::rules() ) !== ( $want ? 'all' : 'none' ) ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Stehen unsere Regeln in den gespeicherten? Reine Logik.
	 *
	 * @param array<string, string> $stored Gespeicherte Regeln.
	 * @param array<string, string> $ours   Unsere Regeln.
	 * @return string all, none oder some.
	 */
	public static function rules_state( array $stored, array $ours ) {
		$found = 0;
		foreach ( $ours as $regex => $query ) {
			if ( isset( $stored[ $regex ] ) && (string) $stored[ $regex ] === $query ) {
				++$found;
			}
		}
		if ( count( $ours ) === $found ) {
			return 'all';
		}

		return 0 === $found ? 'none' : 'some';
	}

	/* ---------------------------------------------------------------- */
	/* Adressen                                                         */
	/* ---------------------------------------------------------------- */

	/** @return bool Schoene Permalinks. */
	private static function pretty() {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/** @return string Adresse des Index. */
	public static function index_url() {
		return self::pretty() ? home_url( '/sitemap_index.xml' ) : add_query_arg( self::QUERY_VAR, 'index', home_url( '/' ) );
	}

	/**
	 * @param string $name Teil-Sitemap.
	 * @param int    $page Seite ab 1.
	 * @return string
	 */
	public static function url( $name, $page = 1 ) {
		if ( self::pretty() ) {
			return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? (int) $page : '' ) . '.xml' );
		}
		$args = array( self::QUERY_VAR => $name );
		if ( $page > 1 ) {
			$args[ self::PAGE_VAR ] = (int) $page;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/** @return string Adresse des Stylesheets (gleiche Domain). */
	public static function xsl_url() {
		return self::pretty() ? home_url( '/sitemap.xsl' ) : add_query_arg( self::QUERY_VAR, 'xsl', home_url( '/' ) );
	}

	/** @return array<int, string> Index, erste Seite jeder Teil-Sitemap und llms.txt (fuer Seiten-Caches). */
	public static function urls() {
		$urls = array( self::index_url() );
		foreach ( array_keys( self::providers() ) as $name ) {
			$urls[] = self::url( $name );
		}
		if ( self::pretty() ) {
			$urls[] = home_url( '/llms.txt' );
		}

		return $urls;
	}

	/* ---------------------------------------------------------------- */
	/* Inhalt                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Teil-Sitemaps: Name => Art (post, term, author oder custom mit `pages`/`items`).
	 *
	 * @return array<string, array>
	 */
	public static function providers() {
		$providers = array();
		foreach ( Wp360_Seo_Toolkit_Sitemap_Query::post_types() as $type ) {
			$providers[ $type ] = array(
				'kind'   => 'post',
				'object' => $type,
			);
		}
		foreach ( Wp360_Seo_Toolkit_Sitemap_Query::taxonomies() as $taxonomy ) {
			if ( ! isset( $providers[ $taxonomy ] ) ) {
				$providers[ $taxonomy ] = array(
					'kind'   => 'term',
					'object' => $taxonomy,
				);
			}
		}
		if ( Wp360_Seo_Toolkit_Sitemap_Query::authors_enabled() && ! isset( $providers['author'] ) ) {
			$providers['author'] = array( 'kind' => 'author' );
		}

		/**
		 * Teil-Sitemaps ergaenzen (z. B. Pro: News, Video). Eigene Eintraege:
		 * array( 'kind' => 'custom', 'pages' => callable(): array<int, string> (Seite => lastmod GMT),
		 * 'items' => callable( int $page ): array ). Namen: [a-z0-9_-].
		 *
		 * @param array<string, array> $providers Name => Art.
		 */
		$filtered = apply_filters( 'wp360_st_sitemap_providers', $providers );

		return is_array( $filtered ) ? $filtered : $providers;
	}

	/** @return string Teil-Sitemap mit der Startseite (Seiten, sonst Beitraege). */
	private static function home_provider( array $providers ) {
		foreach ( array( 'page', 'post' ) as $name ) {
			if ( isset( $providers[ $name ] ) && 'post' === $providers[ $name ]['kind'] ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Seiten einer Teil-Sitemap, zwischengespeichert.
	 *
	 * @param string $name     Name.
	 * @param array  $provider Art.
	 * @param bool   $home     Mit Startseite als erstem Eintrag.
	 * @return array<int, array{lastmod: string, count?: int, start?: int, ids?: array}> Seite (ab 1) => Daten.
	 *         `count` ist eine Obergrenze: Canonical auf eine andere Adresse faellt erst beim Erzeugen heraus.
	 */
	private static function plan( $name, array $provider, $home ) {
		$key    = 'plan-' . $name . self::cache_suffix( $provider );
		$cached = Wp360_Seo_Toolkit_Sitemap_Cache::get( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$size = Wp360_Seo_Toolkit_Sitemap_Query::size();
		$plan = array();
		switch ( $provider['kind'] ) {
			case 'post':
				$rows   = Wp360_Seo_Toolkit_Sitemap_Query::post_rows( $provider['object'] );
				$ids    = array_keys( $rows );
				$starts = Wp360_Seo_Toolkit_Sitemap_Builder::boundaries( $ids, $size );
				$chunks = array_chunk( $rows, $size, true );
				foreach ( $starts as $page => $start ) {
					$plan[ $page ] = array(
						'start'   => $start,
						'count'   => count( $chunks[ $page - 1 ] ),
						'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( $chunks[ $page - 1 ] ),
					);
				}
				if ( $home ) {
					$item = Wp360_Seo_Toolkit_Sitemap_Query::home_item( false );
					if ( $item ) {
						$plan[1] = array(
							'start'   => $plan[1]['start'] ?? 0,
							'count'   => ( $plan[1]['count'] ?? 0 ) + 1,
							'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( array( $plan[1]['lastmod'] ?? '', $item['lastmod'] ) ),
							'home'    => true,
						);
					}
				}
				break;
			case 'term':
				foreach ( array_chunk( Wp360_Seo_Toolkit_Sitemap_Query::term_ids( $provider['object'] ), $size ) as $index => $ids ) {
					$items             = Wp360_Seo_Toolkit_Sitemap_Query::term_items( $provider['object'], $ids );
					$plan[ $index + 1 ] = array(
						'ids'     => $ids,
						'count'   => count( $ids ),
						'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( wp_list_pluck( $items, 'lastmod' ) ),
					);
				}
				break;
			case 'author':
				foreach ( array_chunk( Wp360_Seo_Toolkit_Sitemap_Query::author_rows(), $size, true ) as $index => $rows ) {
					$plan[ $index + 1 ] = array(
						'ids'     => array_keys( $rows ),
						'count'   => count( $rows ),
						'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( $rows ),
					);
				}
				break;
			case 'custom':
				if ( isset( $provider['pages'] ) && is_callable( $provider['pages'] ) ) {
					foreach ( (array) call_user_func( $provider['pages'] ) as $page => $lastmod ) {
						$plan[ (int) $page ] = array( 'lastmod' => (string) $lastmod );
					}
				}
				break;
		}
		Wp360_Seo_Toolkit_Sitemap_Cache::set( $key, $plan );

		return $plan;
	}

	/**
	 * Zusatz zum Schluessel im Zwischenspeicher: eine eigene Sitemap, die sich mit
	 * der Zeit aendert (News: 48 Stunden), gibt `cache_key` an (z. B. die Stunde).
	 *
	 * @param array $provider Art.
	 * @return string
	 */
	private static function cache_suffix( array $provider ) {
		$suffix = isset( $provider['cache_key'] ) ? preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $provider['cache_key'] ) ) : '';

		return '' !== $suffix ? '-' . $suffix : '';
	}

	/**
	 * Eintraege einer Seite.
	 *
	 * @param string $name     Name.
	 * @param array  $provider Art.
	 * @param int    $page     Seite.
	 * @param array  $data     Daten der Seite aus plan().
	 * @return array
	 */
	private static function items( $name, array $provider, $page, array $data ) {
		$images = (bool) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'images' );
		switch ( $provider['kind'] ) {
			case 'post':
				$items = Wp360_Seo_Toolkit_Sitemap_Query::post_items( $provider['object'], (int) ( $data['start'] ?? 0 ), Wp360_Seo_Toolkit_Sitemap_Query::size(), $images );
				if ( ! empty( $data['home'] ) ) {
					$home = Wp360_Seo_Toolkit_Sitemap_Query::home_item( $images );
					if ( $home ) {
						array_unshift( $items, $home );
					}
				}
				return $items;
			case 'term':
				return Wp360_Seo_Toolkit_Sitemap_Query::term_items( $provider['object'], (array) ( $data['ids'] ?? array() ) );
			case 'author':
				$rows = array();
				foreach ( (array) ( $data['ids'] ?? array() ) as $id ) {
					$rows[ (int) $id ] = '';
				}
				$dates = Wp360_Seo_Toolkit_Sitemap_Query::author_rows();
				return Wp360_Seo_Toolkit_Sitemap_Query::author_items( array_intersect_key( $dates, $rows ) );
			case 'custom':
				return isset( $provider['items'] ) && is_callable( $provider['items'] ) ? (array) call_user_func( $provider['items'], $page ) : array();
		}

		return array();
	}

	/**
	 * Alle Teil-Sitemaps mit Seite und Zahl der Eintraege (Reiter „Sitemaps“).
	 *
	 * @return array<int, array{name: string, page: int, url: string, count: int|null}>
	 */
	public static function parts() {
		$providers = self::providers();
		$home      = self::home_provider( $providers );
		$out       = array();
		foreach ( $providers as $name => $provider ) {
			foreach ( self::plan( $name, (array) $provider, $name === $home ) as $page => $data ) {
				$out[] = array(
					'name'  => (string) $name,
					'page'  => (int) $page,
					'url'   => self::url( $name, (int) $page ),
					'count' => isset( $data['count'] ) ? (int) $data['count'] : null,
				);
			}
		}

		return $out;
	}

	/** @return bool Die ganze Website ist noindex (Suchmaschinen abgehalten, Staging Guard). */
	public static function site_noindex() {
		$decision = Wp360_Seo_Toolkit_Robots::decide(
			array(
				'blog_public'   => (bool) get_option( 'blog_public' ),
				'staging_guard' => Wp360_Seo_Toolkit_Robots::staging_guard_active(),
			)
		);

		return ! $decision['index'];
	}

	/**
	 * Index-XML (zwischengespeichert).
	 *
	 * @return array{xml: string, lastmod: string}
	 */
	public static function index_document() {
		$providers = self::providers();
		$suffix    = '';
		foreach ( $providers as $provider ) {
			$suffix .= self::cache_suffix( (array) $provider );
		}
		$cached = Wp360_Seo_Toolkit_Sitemap_Cache::get( 'index' . $suffix );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$home      = self::home_provider( $providers );
		$entries   = array();
		foreach ( $providers as $name => $provider ) {
			foreach ( self::plan( $name, (array) $provider, $name === $home ) as $page => $data ) {
				$entries[] = array(
					'loc'     => self::url( $name, (int) $page ),
					'lastmod' => (string) $data['lastmod'],
				);
			}
		}
		$document = array(
			'xml'     => Wp360_Seo_Toolkit_Sitemap_Builder::index( $entries, self::xsl_url() ),
			'lastmod' => Wp360_Seo_Toolkit_Sitemap_Builder::newest( wp_list_pluck( $entries, 'lastmod' ) ),
		);
		Wp360_Seo_Toolkit_Sitemap_Cache::set( 'index' . $suffix, $document );

		return $document;
	}

	/**
	 * XML einer Teil-Sitemap (zwischengespeichert), null wenn es sie nicht gibt.
	 *
	 * @param string $name Name.
	 * @param int    $page Seite ab 1.
	 * @return array{xml: string, lastmod: string}|null
	 */
	public static function sitemap_document( $name, $page ) {
		$providers = self::providers();
		if ( ! isset( $providers[ $name ] ) ) {
			return null;
		}
		$key    = 'part-' . $name . '-' . $page . self::cache_suffix( (array) $providers[ $name ] );
		$cached = Wp360_Seo_Toolkit_Sitemap_Cache::get( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$plan = self::plan( $name, (array) $providers[ $name ], $name === self::home_provider( $providers ) );
		if ( ! isset( $plan[ $page ] ) ) {
			return null;
		}
		$document = array(
			'xml'     => Wp360_Seo_Toolkit_Sitemap_Builder::urlset( self::items( $name, (array) $providers[ $name ], $page, $plan[ $page ] ), self::xsl_url(), (array) ( $providers[ $name ]['namespaces'] ?? array() ) ),
			'lastmod' => (string) $plan[ $page ]['lastmod'],
		);
		Wp360_Seo_Toolkit_Sitemap_Cache::set( $key, $document );

		return $document;
	}

	/* ---------------------------------------------------------------- */
	/* Ausgabe                                                          */
	/* ---------------------------------------------------------------- */

	/** @param WP $wp Anfrage. */
	public static function handle( $wp ) {
		$vars = (array) $wp->query_vars;
		// Sitemap von WordPress (/wp-sitemap*.xml): auf den Index weiterleiten.
		if ( isset( $vars['sitemap'] ) && ! isset( $vars[ self::QUERY_VAR ] ) ) {
			self::redirect();
		}
		if ( ! isset( $vars[ self::QUERY_VAR ] ) ) {
			return;
		}
		$what = sanitize_key( (string) $vars[ self::QUERY_VAR ] );
		if ( 'indexnow' === $what ) {
			$key = Wp360_Seo_Toolkit_Indexnow::serve_key( (string) ( $vars[ self::PAGE_VAR ] ?? '' ) );
			if ( null === $key ) {
				self::not_found();
			}
			self::send( $key, '', 'text/plain' );
		}
		$page = max( 1, (int) ( $vars[ self::PAGE_VAR ] ?? 1 ) );

		if ( 'redirect' === $what ) {
			self::redirect();
		}
		if ( 'xsl' === $what ) {
			self::send( self::stylesheet(), '', 'text/xsl' );
		}
		if ( 'llms' === $what ) {
			if ( ! Wp360_Seo_Toolkit_Llms_Txt::enabled() || self::site_noindex() ) {
				self::not_found();
			}
			self::send( Wp360_Seo_Toolkit_Llms_Txt::text(), '', 'text/plain' );
		}
		if ( 'index' === $what ) {
			if ( self::site_noindex() ) {
				self::send( Wp360_Seo_Toolkit_Sitemap_Builder::index( array(), self::xsl_url() ), '' );
			}
			$document = self::index_document();
			self::send( $document['xml'], $document['lastmod'] );
		}
		$document = self::site_noindex() ? null : self::sitemap_document( $what, $page );
		if ( null === $document ) {
			self::not_found();
		}
		self::send( $document['xml'], $document['lastmod'] );
	}

	/**
	 * Echte Dateien im Wurzelverzeichnis fuer die Uebersicht (Filter `wp360_st_real_files`).
	 *
	 * @param array $files Bisher gefunden.
	 * @return array<int, array{file: string, sitemap: string}>
	 */
	public static function real_files( $files ) {
		$files = (array) $files;
		foreach ( array( 'robots.txt', 'llms.txt' ) as $name ) {
			if ( '' !== Wp360_Seo_Toolkit_Robots_Txt::real_file( $name ) ) {
				$files[] = array(
					'file'    => $name,
					'sitemap' => self::index_url(),
				);
			}
		}

		return $files;
	}

	/** 301 auf den Index. */
	private static function redirect() {
		wp_safe_redirect( self::index_url(), 301, '360 Orbit SEO Toolkit' );
		exit;
	}

	/** @return string XSL mit uebersetzten Texten. */
	private static function stylesheet() {
		return Wp360_Seo_Toolkit_Sitemap_Stylesheet::xsl(
			array(
				'lang'    => str_replace( '_', '-', get_locale() ),
				'title'   => __( 'XML sitemap', '360-orbit-seo-toolkit' ),
				'index'   => __( 'Number of sitemaps:', '360-orbit-seo-toolkit' ),
				'urls'    => __( 'Number of addresses:', '360-orbit-seo-toolkit' ),
				'sitemap' => __( 'Sitemap', '360-orbit-seo-toolkit' ),
				'url'     => __( 'Address', '360-orbit-seo-toolkit' ),
				'images'  => __( 'Images', '360-orbit-seo-toolkit' ),
				'lastmod' => __( 'Last modified', '360-orbit-seo-toolkit' ),
				'note'    => __( 'This sitemap is meant for search engines. It lists only pages that may appear in search results.', '360-orbit-seo-toolkit' ),
			)
		);
	}

	/**
	 * @param string $body    Inhalt.
	 * @param string $lastmod Juengstes Datum (GMT) fuer Last-Modified.
	 * @param string $type    Inhaltstyp.
	 */
	private static function send( $body, $lastmod, $type = 'application/xml' ) {
		status_header( 200 );
		header( 'Content-Type: ' . $type . '; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		$time = '' !== $lastmod ? strtotime( $lastmod . ' UTC' ) : false;
		if ( $time ) {
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $time ) . ' GMT' );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, im Builder escaped.
		exit;
	}

	/** Unbekannte Teil-Sitemap oder Seite. */
	private static function not_found() {
		status_header( 404 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo esc_html__( 'This sitemap does not exist.', '360-orbit-seo-toolkit' );
		exit;
	}
}
