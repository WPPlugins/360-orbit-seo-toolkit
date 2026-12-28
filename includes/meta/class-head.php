<?php

/**
 * Ausgabe im <head> (SPEC-seo-toolkit-meta.md, Abschnitte 2 und 3): Titel,
 * Beschreibung, Canonical, Robots, Open Graph, X, Verifizierung.
 *
 * init() laeuft nur, wenn Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ) true ist.
 * Alle Werte einer Seite berechnet current() einmal je Aufruf; Titel-Filter,
 * Robots-Filter und wp_head lesen dasselbe Ergebnis. tags() ist reine Logik,
 * render() escaped.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Head {

	/** @var array|null Werte der aktuellen Seite. */
	private static $data = null;

	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 10 );
		// Nach Staging Guard (99) und allen anderen: nie index neben noindex.
		add_filter( 'wp_robots', array( __CLASS__, 'merge_robots' ), 999 );
		add_action( 'wp_head', array( __CLASS__, 'output' ), 1 );
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * @param string $title Titel bisher.
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( ! self::on_page() ) {
			return $title;
		}
		$data = self::current();

		return '' !== $data['title'] ? $data['title'] : $title;
	}

	/**
	 * Eigene Robots-Anweisungen; fremde Schluessel bleiben stehen.
	 *
	 * @param array $robots Schluessel => true|string.
	 * @return array
	 */
	public static function robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : array();
		if ( ! self::on_page() ) {
			return $robots;
		}
		$decision = self::current()['robots'];
		foreach ( $decision['directives'] as $key => $value ) {
			$robots[ $key ] = $value;
		}
		if ( $decision['index'] ) {
			$robots['index'] = true;
		}
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}

		return $robots;
	}

	/**
	 * @param array $robots Schluessel => true|string.
	 * @return array
	 */
	public static function merge_robots( $robots ) {
		return is_array( $robots ) ? Wp360_Seo_Toolkit_Robots::merge( $robots ) : $robots;
	}

	/** wp_head, Prioritaet 1. */
	public static function output() {
		if ( ! self::on_page() ) {
			return;
		}
		echo self::render( self::tags( self::current() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escaped.
	}

	/**
	 * Fakt `front_noindex` der Uebersicht: Waere die Startseite noindex?
	 *
	 * @param bool|null $value Bisher.
	 * @return bool|null
	 */
	public static function front_noindex( $value ) {
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ) ) {
			return $value;
		}
		$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		$decision = $front instanceof WP_Post ? Wp360_Seo_Toolkit_Robots::for_post( $front ) : Wp360_Seo_Toolkit_Robots::decide( self::base_inputs() );

		return ! $decision['index'];
	}

	/**
	 * Tags aus den Werten einer Seite. Reine Logik.
	 *
	 * @param array $data Ergebnis von current().
	 * @return array<int, array{0: string, 1: array<string, string>}> Element => Attribute (Attribut 'href' oder Inhalt mit URL siehe URL_KEYS).
	 */
	public static function tags( array $data ) {
		$tags = array();
		if ( '' !== (string) ( $data['description'] ?? '' ) ) {
			$tags[] = array(
				'meta',
				array(
					'name'    => 'description',
					'content' => (string) $data['description'],
				),
			);
		}
		if ( '' !== (string) ( $data['canonical'] ?? '' ) ) {
			$tags[] = array(
				'link',
				array(
					'rel'  => 'canonical',
					'href' => (string) $data['canonical'],
				),
			);
		}
		foreach ( (array) ( $data['og'] ?? array() ) as $pair ) {
			$tags[] = array(
				'meta',
				array(
					'property' => $pair[0],
					'content'  => $pair[1],
				),
			);
		}
		foreach ( (array) ( $data['x'] ?? array() ) as $pair ) {
			$tags[] = array(
				'meta',
				array(
					'name'    => $pair[0],
					'content' => $pair[1],
				),
			);
		}
		foreach ( (array) ( $data['verification'] ?? array() ) as $name => $code ) {
			if ( '' !== (string) $code ) {
				$tags[] = array(
					'meta',
					array(
						'name'    => (string) $name,
						'content' => (string) $code,
					),
				);
			}
		}

		return $tags;
	}

	/** Inhalte, die Adressen sind und mit esc_url() escaped werden. */
	const URL_KEYS = array( 'canonical', 'og:url', 'og:image', 'twitter:image' );

	/**
	 * @param array $tags Ergebnis von tags().
	 * @return string HTML.
	 */
	public static function render( array $tags ) {
		$html = '';
		foreach ( $tags as $tag ) {
			list( $element, $attrs ) = $tag;
			$key   = $attrs['rel'] ?? $attrs['property'] ?? $attrs['name'] ?? '';
			$parts = array();
			foreach ( $attrs as $name => $value ) {
				$is_url  = 'href' === $name || ( 'content' === $name && in_array( $key, self::URL_KEYS, true ) );
				$parts[] = $name . '="' . ( $is_url ? esc_url( $value ) : esc_attr( $value ) ) . '"';
			}
			$html .= '<' . $element . ' ' . implode( ' ', $parts ) . " />\n";
		}

		return $html;
	}

	/**
	 * Werte der aktuellen Seite, einmal berechnet.
	 *
	 * @return array{key: string, title: string, description: string, canonical: string, url: string, image: array, robots: array, og: array, x: array, verification: array}
	 */
	public static function current() {
		if ( null === self::$data ) {
			self::$data = self::build();
		}

		return self::$data;
	}

	/** Leert den Zwischenspeicher (Probe, mehrere Abfragen in einem Aufruf). */
	public static function reset() {
		self::$data = null;
	}

	/** @return bool Frontend-Seite der Hauptabfrage (nicht Backend, Login, REST vor wp). */
	private static function on_page() {
		return ! is_admin() && did_action( 'wp' ) && ! is_feed() && ! is_robots();
	}

	/** @return array Eingaben fuer Wp360_Seo_Toolkit_Robots::decide(), die jede Seite hat. */
	private static function base_inputs() {
		return array(
			'blog_public'   => (bool) get_option( 'blog_public' ),
			'staging_guard' => Wp360_Seo_Toolkit_Robots::staging_guard_active(),
		);
	}

	/**
	 * Felder eines Objekts.
	 *
	 * @param string $type 'post', 'term' oder 'user'.
	 * @param int    $id   Objekt-ID.
	 * @return array<string, mixed>
	 */
	private static function fields( $type, $id ) {
		$out = array();
		foreach ( array_keys( Wp360_Seo_Toolkit_Fields::fields_for( $type ) ) as $name ) {
			$out[ $name ] = get_metadata( $type, (int) $id, Wp360_Seo_Toolkit_Fields::PREFIX . $name, true );
		}

		return $out;
	}

	/** @return array Werte der aktuellen Seite. */
	private static function build() {
		$base    = self::base_inputs();
		$paged   = max( 1, (int) get_query_var( 'paged' ) );
		$object  = get_queried_object();
		$key     = '';
		$fields  = array();
		$robots  = null;
		$url     = '';
		$page    = $paged;
		$image   = array();
		$x_image = array();
		$type    = 'website';
		$article = array();
		$creator = '';

		if ( is_search() ) {
			$key    = 'search';
			$robots = Wp360_Seo_Toolkit_Robots::decide( $base + array( 'search' => true ) );
		} elseif ( is_404() ) {
			$key    = '404';
			$robots = Wp360_Seo_Toolkit_Robots::decide( $base + array( 'not_found' => true ) );
		} elseif ( $object instanceof WP_Post ) {
			$fields   = self::fields( 'post', $object->ID );
			$is_front = is_front_page() && 'page' === get_option( 'show_on_front' );
			$key      = $is_front ? 'home' : 'post:' . $object->post_type;
			$robots   = Wp360_Seo_Toolkit_Robots::for_post( $object );
			$image    = Wp360_Seo_Toolkit_Social::image_for_post( $object );
			$x_image  = Wp360_Seo_Toolkit_Social::image_for_post( $object, 'x_image' );
			if ( is_home() ) {
				// Seite fuer Beitraege: ein Archiv mit Paginierung.
				$url = (string) get_permalink( $object );
			} else {
				// Enthaelt die Seitenzahl von <!--nextpage--> und Kommentarseiten.
				$url  = (string) wp_get_canonical_url( $object );
				$page = 1;
			}
			if ( ! $is_front && ! is_home() ) {
				$type    = 'article';
				$article = self::article( $object );
				$creator = (string) get_user_meta( (int) $object->post_author, Wp360_Seo_Toolkit_Fields::PREFIX . 'x_username', true );
			}
		} elseif ( $object instanceof WP_Term ) {
			$fields = self::fields( 'term', $object->term_id );
			$key    = 'tax:' . $object->taxonomy;
			$robots = Wp360_Seo_Toolkit_Robots::for_term( $object );
			$link   = get_term_link( $object );
			$url    = is_string( $link ) ? $link : '';
			$image  = Wp360_Seo_Toolkit_Social::image_for_term( $object );
		} elseif ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			$post_type = is_array( $post_type ) ? (string) reset( $post_type ) : (string) $post_type;
			$key       = 'pta:' . $post_type;
			$robots    = Wp360_Seo_Toolkit_Robots::decide( $base + array( 'rule_noindex' => Wp360_Seo_Toolkit_Robots::post_type_noindex( $post_type ) ) );
			$url       = (string) get_post_type_archive_link( $post_type );
			$image     = Wp360_Seo_Toolkit_Social::image_default();
		} elseif ( is_author() && $object instanceof WP_User ) {
			$fields = self::fields( 'user', $object->ID );
			$key    = 'author';
			$robots = Wp360_Seo_Toolkit_Robots::decide(
				$base + array(
					'field'        => $fields['robots'] ?? array(),
					'rule_noindex' => Wp360_Seo_Toolkit_Robots::author_noindex(),
				)
			);
			$url    = (string) get_author_posts_url( $object->ID );
			$image  = Wp360_Seo_Toolkit_Social::image_default();
		} elseif ( is_date() ) {
			$key    = 'date';
			$robots = Wp360_Seo_Toolkit_Robots::decide( $base + array( 'rule_noindex' => Wp360_Seo_Toolkit_Robots::date_noindex() ) );
			$url    = self::date_url();
			$image  = Wp360_Seo_Toolkit_Social::image_default();
		} elseif ( is_home() ) {
			$key   = 'home';
			$url   = home_url( '/' );
			$image = Wp360_Seo_Toolkit_Social::image_for_home();
		}
		if ( null === $robots ) {
			$robots = Wp360_Seo_Toolkit_Robots::decide( $base );
		}

		return self::assemble(
			array(
				'key'       => $key,
				'fields'    => $fields,
				'robots'    => $robots,
				'url'       => $url,
				'page'      => $page,
				'paged_url' => self::paged_url( $url, $page ),
				'image'     => $image,
				'x_image'   => $x_image,
				'type'      => $type,
				'article'   => $article,
				'creator'   => $creator,
				'context'   => '' !== $key ? Wp360_Seo_Toolkit_Variables_Context::current() : array(),
				'front'     => is_front_page(),
			)
		);
	}

	/**
	 * Werte eines Beitrags oder Begriffs ausserhalb der Hauptabfrage (REST-Feld
	 * `wp360_seo`, Admin-Leiste im Backend); immer Seite 1.
	 *
	 * @param WP_Post|WP_Term $object Objekt.
	 * @return array|null Wie current(), null bei anderen Objekten.
	 */
	public static function for_object( $object ) {
		if ( $object instanceof WP_Post ) {
			$static   = 'page' === get_option( 'show_on_front' );
			$is_front = $static && (int) get_option( 'page_on_front' ) === (int) $object->ID;
			$is_posts = $static && (int) get_option( 'page_for_posts' ) === (int) $object->ID;
			$article  = ! $is_front && ! $is_posts;
			$url      = $is_posts ? '' : (string) wp_get_canonical_url( $object );

			return self::assemble(
				array(
					'key'       => $is_front ? 'home' : 'post:' . $object->post_type,
					'fields'    => self::fields( 'post', $object->ID ),
					'robots'    => Wp360_Seo_Toolkit_Robots::for_post( $object ),
					'url'       => '' !== $url ? $url : (string) get_permalink( $object ),
					'page'      => 1,
					'paged_url' => '',
					'image'     => Wp360_Seo_Toolkit_Social::image_for_post( $object ),
					'x_image'   => Wp360_Seo_Toolkit_Social::image_for_post( $object, 'x_image' ),
					'type'      => $article ? 'article' : 'website',
					'article'   => $article ? self::article( $object ) : array(),
					'creator'   => $article ? (string) get_user_meta( (int) $object->post_author, Wp360_Seo_Toolkit_Fields::PREFIX . 'x_username', true ) : '',
					'context'   => Wp360_Seo_Toolkit_Variables_Context::for_post( $object ),
					'front'     => $is_front,
				)
			);
		}
		if ( $object instanceof WP_Term ) {
			$link = get_term_link( $object );

			return self::assemble(
				array(
					'key'       => 'tax:' . $object->taxonomy,
					'fields'    => self::fields( 'term', $object->term_id ),
					'robots'    => Wp360_Seo_Toolkit_Robots::for_term( $object ),
					'url'       => is_string( $link ) ? $link : '',
					'page'      => 1,
					'paged_url' => '',
					'image'     => Wp360_Seo_Toolkit_Social::image_for_term( $object ),
					'x_image'   => array(),
					'type'      => 'website',
					'article'   => array(),
					'creator'   => '',
					'context'   => Wp360_Seo_Toolkit_Variables_Context::for_term( $object ),
					'front'     => false,
				)
			);
		}

		return null;
	}

	/**
	 * Gemeinsamer Teil: Canonical, Titel und Beschreibung, Open Graph, X, Verifizierung.
	 *
	 * @param array $p Eingaben (siehe build() und for_object()).
	 * @return array
	 */
	private static function assemble( array $p ) {
		$robots  = $p['robots'];
		$fields  = $p['fields'];
		$url     = $p['url'];
		$key     = $p['key'];
		$image   = $p['image'];
		$x_image = $p['x_image'];
		$canonical = Wp360_Seo_Toolkit_Canonical::decide(
			array(
				'noindex'    => ! $robots['index'],
				'field'      => $fields['canonical'] ?? '',
				'object_url' => $url,
				'page'       => $p['page'],
				'paged_url'  => $p['paged_url'],
			)
		);

		$values = array(
			'title'          => '',
			'description'    => '',
			'og_title'       => '',
			'og_description' => '',
			'x_title'        => '',
			'x_description'  => '',
		);
		if ( '' !== $key ) {
			$values = Wp360_Seo_Toolkit_Meta_Resolver::resolve( $fields, Wp360_Seo_Toolkit_Meta::template( $key ), $p['context'] );
		}

		$context   = Wp360_Seo_Toolkit_Variables_Context::base();
		$og_url    = '' !== $canonical ? $canonical : $url;
		$og_image  = (string) ( $image['url'] ?? '' );
		$og        = Wp360_Seo_Toolkit_Social::og_tags(
			array(
				'locale'      => get_locale(),
				'type'        => $p['type'],
				'title'       => $values['og_title'],
				'description' => $values['og_description'],
				'url'         => $og_url,
				'site_name'   => $context['sitename'],
				'image'       => $image,
				'article'     => $p['article'],
			)
		);
		$x = Wp360_Seo_Toolkit_Social::x_tags(
			array(
				'site'           => (string) Wp360_Seo_Toolkit_Settings::get( 'meta', 'x_site' ),
				'creator'        => $p['creator'],
				'title'          => $values['x_title'],
				'description'    => $values['x_description'],
				'image'          => ! empty( $x_image['url'] ) ? (string) $x_image['url'] : $og_image,
				'og_title'       => $values['og_title'],
				'og_description' => $values['og_description'],
				'og_image'       => $og_image,
			)
		);

		$verification = array();
		if ( $p['front'] ) {
			$codes = (array) Wp360_Seo_Toolkit_Settings::get( 'meta', 'verification' );
			foreach ( Wp360_Seo_Toolkit_Meta::VERIFICATION as $service => $name ) {
				$verification[ $name ] = (string) ( $codes[ $service ] ?? '' );
			}
		}

		return array(
			'key'          => $key,
			'title'        => $values['title'],
			'description'  => $values['description'],
			'canonical'    => $canonical,
			// Adresse des Objekts (auch bei noindex, wo das Canonical fehlt) und Hauptbild, fuer `schema`.
			'url'          => '' !== (string) $p['paged_url'] ? (string) $p['paged_url'] : (string) $url,
			'image'        => (array) $image,
			'robots'       => $robots,
			'og'           => $og,
			'x'            => $x,
			'verification' => $verification,
		);
	}

	/** @return string Adresse des aktuellen Datumsarchivs (Jahr, Monat oder Tag). */
	private static function date_url() {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );
		$m     = (string) get_query_var( 'm' );
		if ( ! $year && strlen( $m ) >= 4 ) {
			$year  = (int) substr( $m, 0, 4 );
			$month = (int) substr( $m, 4, 2 );
			$day   = (int) substr( $m, 6, 2 );
		}
		if ( ! $year ) {
			return '';
		}
		if ( $day ) {
			return (string) get_day_link( $year, $month, $day );
		}

		return $month ? (string) get_month_link( $year, $month ) : (string) get_year_link( $year );
	}

	/**
	 * Seite 2+ eines Archivs nach den Permalink-Einstellungen.
	 *
	 * @param string $url  Adresse von Seite 1.
	 * @param int    $page Seite.
	 * @return string
	 */
	private static function paged_url( $url, $page ) {
		global $wp_rewrite;

		$structure = (string) get_option( 'permalink_structure' );

		return Wp360_Seo_Toolkit_Canonical::paged_url( $url, $page, '' !== $structure, $wp_rewrite ? $wp_rewrite->pagination_base : 'page', '/' === substr( $structure, -1 ) );
	}

	/**
	 * article:* fuer Open Graph.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array{published: string, modified: string, section: string, tags: array<int, string>}
	 */
	private static function article( WP_Post $post ) {
		$section    = '';
		$categories = 'post' === $post->post_type ? get_the_category( $post->ID ) : array();
		if ( ! empty( $categories ) ) {
			// Hauptkategorie aus `schema` (Filter), sonst die erste.
			$primary = apply_filters( 'wp360_st_primary_term', $categories[0], $post, 'category' );
			$section = $primary instanceof WP_Term ? $primary->name : $categories[0]->name;
		}
		$tags = get_the_tags( $post->ID );

		return array(
			'published' => (string) get_post_time( 'c', true, $post ),
			'modified'  => (string) get_post_modified_time( 'c', true, $post ),
			'section'   => $section,
			'tags'      => is_array( $tags ) ? wp_list_pluck( $tags, 'name' ) : array(),
		);
	}
}
