<?php

/**
 * Modul `schema`: ein JSON-LD-Graph je Seite (SPEC-seo-toolkit-schema.md).
 *
 * - context() liest WordPress (Head::current() aus `meta`, Einstellung
 *   `core.site`, Bilder); die Pieces sind reine Funktionen ueber diesen
 *   Kontext. Reihenfolge: Pieces, Filter je Piece, Graph (Zusammenfuehren,
 *   Verweispruefung), Filter fuer den ganzen Graph.
 * - Ausgabe an `wp_head` mit Prioritaet 2, auf allen oeffentlichen Seiten
 *   ausser 404, auch auf noindex-Seiten; nur nach may_output( 'schema' ).
 * - WooCommerce: dessen WebSite und BreadcrumbList entfernt (beides steht im
 *   eigenen Graph); das Product bleibt bis zum Modul `woocommerce`.
 * - Hauptkategorie und Breadcrumbs (eigene Klassen) wirken auch, wenn der
 *   Graph stumm ist; ihre sichtbare Ausgabe fragt may_output() selbst.
 * - Autorenbilder nur von der eigenen Website: Gravatar-Adressen enthalten
 *   einen Hash der E-Mail-Adresse und werden nicht ausgegeben.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Schema {

	/** Pieces in Reihenfolge: Schluessel (fuer den Filter) => Klasse. */
	const PIECES = array(
		'organization' => 'Wp360_Seo_Toolkit_Piece_Organization',
		'person'       => 'Wp360_Seo_Toolkit_Piece_Person',
		'website'      => 'Wp360_Seo_Toolkit_Piece_Website',
		'webpage'      => 'Wp360_Seo_Toolkit_Piece_Webpage',
		'article'      => 'Wp360_Seo_Toolkit_Piece_Article',
		'breadcrumb'   => 'Wp360_Seo_Toolkit_Piece_Breadcrumb',
		'faq'          => 'Wp360_Seo_Toolkit_Piece_Faq',
	);

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'schema', self::defaults(), array( __CLASS__, 'sanitize' ) );
		Wp360_Seo_Toolkit_Primary_Term::init();
		// Immer angemeldet, damit bei Konflikt kein roher Shortcode auf der Seite steht.
		Wp360_Seo_Toolkit_Breadcrumbs_Output::init();
		// Inhalt der Redaktion: immer angemeldet, sichtbar auch bei Konflikt.
		Wp360_Seo_Toolkit_Faq::init();
		Wp360_Seo_Toolkit_User_Profiles::init();
		Wp360_Seo_Toolkit_Schema_Editor::init();
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Schema_Settings_Tab::init();
		}
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'output' ), 2 );
		add_action( 'wp', array( __CLASS__, 'woocommerce' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Einstellungen                                                    */
	/* ---------------------------------------------------------------- */

	/** @return array Standardwerte (Oberflaeche folgt mit dem Reiter „Schema“). */
	public static function defaults() {
		return array(
			// Inhaltstyp => Article, BlogPosting, NewsArticle oder none (fehlt: post = Article, sonst none).
			'article_types' => array(),
			// Seitentyp fuer Seiten ohne eigene Wahl.
			'page_type'     => 'WebPage',
			'breadcrumbs'   => array(
				'separator'    => '›',
				'home_label'   => '',
				'show_current' => true,
				'prefix'       => '',
				// Beitragsseite (statische Startseite) im Pfad von Beitraegen.
				'show_blog'    => true,
				// Inhaltstyp => Taxonomie oder none (fehlt: category, product_cat, erste hierarchische).
				'taxonomies'   => array(),
			),
			// yoast_breadcrumb() bereitstellen, wenn Yoast nicht aktiv ist.
			'compat'        => true,
			// Pro: Vorlagen fuer Schema-Typen; unter Free unveraendert aufbewahrt.
			'templates'     => array(),
		);
	}

	/**
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$types = array();
		foreach ( (array) ( $values['article_types'] ?? array() ) as $slug => $type ) {
			if ( is_string( $slug ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) && ( 'none' === $type || in_array( $type, Wp360_Seo_Toolkit_Piece_Article::TYPES, true ) ) ) {
				$types[ $slug ] = $type;
			}
		}
		$page   = (string) ( $values['page_type'] ?? 'WebPage' );
		$crumbs = (array) ( $values['breadcrumbs'] ?? array() );
		$text   = static function ( $value, $max ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			$value = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress.

			return mb_substr( $value, 0, $max );
		};
		$taxes  = array();
		foreach ( (array) ( $crumbs['taxonomies'] ?? array() ) as $type => $taxonomy ) {
			if ( is_string( $type ) && is_string( $taxonomy ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $type ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $taxonomy ) ) {
				$taxes[ $type ] = $taxonomy;
			}
		}
		$separator = $text( $crumbs['separator'] ?? '›', 10 );
		$templates = is_array( $values['templates'] ?? null ) ? $values['templates'] : array();

		return array(
			'article_types' => $types,
			'page_type'     => in_array( $page, Wp360_Seo_Toolkit_Piece_Webpage::TYPES, true ) && 'FAQPage' !== $page ? $page : 'WebPage',
			'breadcrumbs'   => array(
				'separator'    => '' !== $separator ? $separator : '›',
				'home_label'   => $text( $crumbs['home_label'] ?? '', 60 ),
				'show_current' => (bool) ( $crumbs['show_current'] ?? true ),
				'prefix'       => $text( $crumbs['prefix'] ?? '', 60 ),
				'show_blog'    => (bool) ( $crumbs['show_blog'] ?? true ),
				'taxonomies'   => $taxes,
			),
			'compat'        => (bool) ( $values['compat'] ?? true ),
			'templates'     => $templates,
		);
	}

	/**
	 * Artikel-Typ eines Beitrags: Feld am Beitrag, sonst Einstellung je Inhaltstyp.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return string Typ oder none.
	 */
	public static function article_type( WP_Post $post ) {
		$own = (string) get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'schema_article_type', true );
		if ( 'none' === $own || in_array( $own, Wp360_Seo_Toolkit_Piece_Article::TYPES, true ) ) {
			return $own;
		}
		$types = (array) Wp360_Seo_Toolkit_Settings::get( 'schema', 'article_types' );

		return $types[ $post->post_type ] ?? ( 'post' === $post->post_type ? 'Article' : 'none' );
	}

	/* ---------------------------------------------------------------- */
	/* Kontext                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * @param string $gmt Datum (GMT).
	 * @return string ISO 8601 oder leer.
	 */
	private static function date( $gmt ) {
		$gmt = (string) $gmt;

		return '' === $gmt || 0 === strpos( $gmt, '0000' ) ? '' : gmdate( 'c', (int) strtotime( $gmt . ' UTC' ) );
	}

	/**
	 * @param array $image Ergebnis von Social::image().
	 * @return array url, width, height, caption.
	 */
	private static function image( array $image ) {
		if ( empty( $image['url'] ) ) {
			return array();
		}

		return array(
			'url'     => (string) $image['url'],
			'width'   => (int) ( $image['width'] ?? 0 ),
			'height'  => (int) ( $image['height'] ?? 0 ),
			'caption' => ! empty( $image['id'] ) ? (string) wp_get_attachment_caption( (int) $image['id'] ) : '',
		);
	}

	/**
	 * Person aus einem Benutzer.
	 *
	 * @param WP_User $user Benutzer.
	 * @param string  $home Startadresse.
	 * @return array id, name, url, image, description, same_as.
	 */
	public static function person( WP_User $user, $home ) {
		$avatar = (string) get_avatar_url( $user->ID, array( 'size' => 256 ) );
		// Gravatar-Adressen enthalten einen Hash der E-Mail-Adresse.
		if ( '' !== $avatar && preg_match( '#^https?://([a-z0-9-]+\.)*gravatar\.com/#i', $avatar ) ) {
			$avatar = '';
		}

		/**
		 * Profil-Adressen eines Autors fuer `sameAs` (Website, Profilfelder, X).
		 *
		 * @param array<int, string> $profiles Adressen.
		 * @param WP_User            $user     Benutzer.
		 */
		$profiles = (array) apply_filters( 'wp360_st_schema_person_profiles', array(), $user );

		return array(
			'id'          => Wp360_Seo_Toolkit_Schema_Graph::person_id( $home, $user->ID ),
			'name'        => (string) $user->display_name,
			'url'         => (string) get_author_posts_url( $user->ID ),
			'image'       => $avatar,
			'description' => (string) get_the_author_meta( 'description', $user->ID ),
			'same_as'     => array_values( array_filter( $profiles, 'is_string' ) ),
		);
	}

	/**
	 * Teil des Kontexts, der fuer jede Seite gleich ist (Website, Herausgeber).
	 *
	 * @return array
	 */
	private static function site_context() {
		$home = home_url( '/' );
		$site = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'site' );
		$base = Wp360_Seo_Toolkit_Variables_Context::base();
		$logo = (int) ( $site['logo_id'] ?? 0 );
		if ( ! $logo ) {
			$logo = (int) get_theme_mod( 'custom_logo' );
		}
		$kind   = 'person' === ( $site['type'] ?? '' ) ? 'person' : 'organization';
		$person = null;
		if ( 'person' === $kind && ! empty( $site['person_id'] ) ) {
			$user = get_userdata( (int) $site['person_id'] );
			if ( $user instanceof WP_User ) {
				$person = self::person( $user, $home );
			}
		}

		return array(
			'home'     => $home,
			'language' => (string) get_bloginfo( 'language' ),
			'timezone' => (string) wp_timezone_string(),
			'site'     => array(
				'kind'           => $kind,
				'name'           => (string) $base['sitename'],
				'alternate_name' => (string) ( $site['short_name'] ?? '' ),
				'description'    => (string) get_bloginfo( 'description' ),
				'logo'           => $logo ? self::image( Wp360_Seo_Toolkit_Social::image( $logo ) ) : array(),
				'same_as'        => array_values( (array) ( $site['profiles'] ?? array() ) ),
				'person'         => $person,
			),
			'page'     => array(),
			'article'  => null,
		);
	}

	/**
	 * Werte aus `meta` (Head::current() oder Head::for_object()) als Seite.
	 *
	 * @param array $head  Werte aus Head.
	 * @param bool  $front Startseite.
	 * @return array
	 */
	private static function page_from_head( array $head, $front ) {
		return array(
			'type'        => 'WebPage',
			'url'         => (string) ( $head['url'] ?? '' ),
			'name'        => (string) ( $head['title'] ?? '' ),
			'description' => (string) ( $head['description'] ?? '' ),
			'image'       => self::image( (array) ( $head['image'] ?? array() ) ),
			'front'       => (bool) $front,
		);
	}

	/**
	 * Beitragsteil des Kontexts: Seitentyp, FAQ, Daten, Artikel.
	 *
	 * @param array   $ctx   Kontext.
	 * @param WP_Post $post  Beitrag.
	 * @param bool    $front Statische Startseite.
	 * @return array
	 */
	private static function post_context( array $ctx, WP_Post $post, $front ) {
		$own                      = (string) get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'schema_page_type', true );
		$ctx['page']['type']      = in_array( $own, Wp360_Seo_Toolkit_Piece_Webpage::TYPES, true ) ? $own : (string) Wp360_Seo_Toolkit_Settings::get( 'schema', 'page_type' );
		$ctx['faq']               = Wp360_Seo_Toolkit_Faq::for_post( $post );
		$ctx['page']['published'] = self::date( $post->post_date_gmt );
		$ctx['page']['modified']  = self::date( $post->post_modified_gmt );
		// Fuer Erweiterungen (Pro-Typen, Vorlagen): Beitrag, Titel ohne Website-Namen, Autor.
		$ctx['post_id']            = (int) $post->ID;
		$ctx['page']['post_title'] = html_entity_decode( (string) get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$writer                    = get_userdata( (int) $post->post_author );
		$ctx['page']['author']     = $writer instanceof WP_User ? (string) $writer->display_name : '';
		$type                     = self::article_type( $post );
		if ( 'none' !== $type && ! $front ) {
			$author         = get_userdata( (int) $post->post_author );
			$section        = Wp360_Seo_Toolkit_Breadcrumbs::taxonomy_for( $post->post_type );
			$primary        = '' !== $section ? Wp360_Seo_Toolkit_Primary_Term::get( $post, $section ) : null;
			$ctx['article'] = array(
				'type'       => $type,
				'headline'   => (string) get_the_title( $post ),
				'published'  => self::date( $post->post_date_gmt ),
				'modified'   => self::date( $post->post_modified_gmt ),
				'section'    => $primary instanceof WP_Term ? array( (string) $primary->name ) : array(),
				'word_count' => Wp360_Seo_Toolkit_Piece_Article::word_count( $post->post_content ),
				'author'     => $author instanceof WP_User ? self::person( $author, $ctx['home'] ) : null,
			);
		}

		return $ctx;
	}

	/**
	 * Kontext eines Beitrags ausserhalb der Hauptabfrage (Vorschau im Editor);
	 * gespeicherter Stand.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array
	 */
	public static function context_for_post( WP_Post $post ) {
		$front       = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		$ctx         = self::site_context();
		$head        = (array) Wp360_Seo_Toolkit_Head::for_object( $post );
		$ctx['page'] = self::page_from_head( $head, $front );
		if ( $front ) {
			$ctx['page']['url'] = $ctx['home'];
		}
		$ctx               = self::post_context( $ctx, $post, $front );
		$ctx['breadcrumb'] = Wp360_Seo_Toolkit_Breadcrumbs::path( Wp360_Seo_Toolkit_Breadcrumbs::facts_for_post( $post, (string) $ctx['page']['url'] ) );

		/** Dokumentiert in context(). */
		return (array) apply_filters( 'wp360_st_schema_context', $ctx );
	}

	/** @return array Kontext der aktuellen Seite (Hauptabfrage) fuer die Pieces. */
	public static function context() {
		$ctx         = self::site_context();
		$ctx['page'] = self::page_from_head( Wp360_Seo_Toolkit_Head::current(), is_front_page() );

		$object = get_queried_object();
		if ( is_search() ) {
			$ctx['page']['type'] = 'SearchResultsPage';
			$ctx['page']['url']  = (string) get_search_link();
		} elseif ( is_author() ) {
			$ctx['page']['type'] = 'ProfilePage';
		} elseif ( is_home() || is_archive() ) {
			// Blog-Startseite, Beitragsseite und Archive.
			$ctx['page']['type'] = 'CollectionPage';
		} elseif ( $object instanceof WP_Post ) {
			$ctx = self::post_context( $ctx, $object, is_front_page() );
		}

		$ctx['breadcrumb'] = Wp360_Seo_Toolkit_Breadcrumbs::current();

		/**
		 * Kontext fuer die Pieces anpassen (z. B. eigene Werte).
		 *
		 * @param array $ctx Kontext.
		 */
		return (array) apply_filters( 'wp360_st_schema_context', $ctx );
	}

	/* ---------------------------------------------------------------- */
	/* Graph und Ausgabe                                                */
	/* ---------------------------------------------------------------- */

	/**
	 * @param array $ctx Kontext.
	 * @return array Graph.
	 */
	public static function graph( array $ctx ) {
		$nodes = array();
		foreach ( self::PIECES as $key => $class ) {
			$piece = call_user_func( array( $class, 'nodes' ), $ctx );

			/**
			 * Knoten eines Pieces aendern oder entfernen (z. B. wp360_st_schema_piece_article).
			 *
			 * @param array<int, array> $piece Knoten.
			 * @param array             $ctx   Kontext.
			 */
			$piece = apply_filters( "wp360_st_schema_piece_{$key}", $piece, $ctx );
			foreach ( (array) $piece as $node ) {
				$nodes[] = $node;
			}
		}

		/**
		 * Weitere Knoten (andere Module, Pro, eigene Erweiterungen); sie laufen durch dieselbe Pruefung.
		 *
		 * @param array<int, array> $extra Knoten.
		 * @param array             $ctx   Kontext.
		 */
		foreach ( (array) apply_filters( 'wp360_st_schema_nodes', array(), $ctx ) as $node ) {
			$nodes[] = $node;
		}
		$graph = Wp360_Seo_Toolkit_Schema_Graph::build( $nodes );

		/**
		 * Der fertige Graph (nach Zusammenfuehren und Verweispruefung).
		 *
		 * @param array $graph Graph mit @context und @graph.
		 * @param array $ctx   Kontext.
		 */
		$filtered = apply_filters( 'wp360_st_schema_graph', $graph, $ctx );

		return is_array( $filtered ) ? $filtered : $graph;
	}

	/** @return bool Seite mit Schema (Frontend, nicht 404, Feed, Einbettung, robots.txt). */
	private static function applies() {
		return ! is_admin() && did_action( 'wp' ) && ! is_404() && ! is_feed() && ! is_embed() && ! is_robots();
	}

	public static function output() {
		if ( ! self::applies() ) {
			return;
		}
		$graph = self::graph( self::context() );
		if ( empty( $graph['@graph'] ) ) {
			return;
		}
		echo "<script type=\"application/ld+json\" class=\"wp360-st-schema\">" . Wp360_Seo_Toolkit_Schema_Graph::encode( $graph ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON, in encode() maskiert.
	}

	/** WooCommerce: dessen WebSite und BreadcrumbList entfernen; unser Graph hat beide. */
	public static function woocommerce() {
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || empty( WC()->structured_data ) ) {
			return;
		}
		remove_action( 'woocommerce_before_main_content', array( WC()->structured_data, 'generate_website_data' ), 30 );
		remove_action( 'woocommerce_breadcrumb', array( WC()->structured_data, 'generate_breadcrumblist_data' ), 10 );
	}
}
