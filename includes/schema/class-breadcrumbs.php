<?php

/**
 * Breadcrumbs (SPEC-seo-toolkit-schema.md, Abschnitt 4).
 *
 * Ein Pfad je Seite, daraus die sichtbare Ausgabe (Block, Shortcode,
 * wp360_st_breadcrumbs(), Ersatz fuer yoast_breadcrumb()) und das
 * BreadcrumbList-Schema. Startseite → (Beitragsseite) → Archiv des
 * Inhaltstyps → Hauptbegriff mit Eltern → Eltern-Seiten → aktuelle Seite.
 *
 * path(), html() und list_node() sind reine Logik; facts_*() lesen WordPress.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Breadcrumbs {

	/** @var array|null Pfad der aktuellen Seite. */
	private static $current = null;

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Pfad aus Bausteinen. Reine Logik.
	 *
	 * @param array{home: array, blog?: array, archive?: array, terms?: array, ancestors?: array, current?: array} $facts
	 *        Jeder Eintrag array( 'name' => …, 'url' => … ); terms und ancestors von oben nach unten.
	 * @return array<int, array{name: string, url: string}>
	 */
	public static function path( array $facts ) {
		$crumbs = array();
		$add    = static function ( $crumb ) use ( &$crumbs ) {
			$name = trim( (string) ( $crumb['name'] ?? '' ) );
			$url  = (string) ( $crumb['url'] ?? '' );
			if ( '' === $name ) {
				return;
			}
			// Keine Wiederholung derselben Adresse (z. B. Beitragsseite = Startseite).
			foreach ( $crumbs as $have ) {
				if ( '' !== $url && $have['url'] === $url ) {
					return;
				}
			}
			$crumbs[] = array(
				'name' => $name,
				'url'  => $url,
			);
		};
		$add( $facts['home'] ?? array() );
		foreach ( array( 'blog', 'archive' ) as $key ) {
			if ( ! empty( $facts[ $key ] ) ) {
				$add( $facts[ $key ] );
			}
		}
		foreach ( array( 'terms', 'ancestors' ) as $key ) {
			foreach ( (array) ( $facts[ $key ] ?? array() ) as $crumb ) {
				$add( $crumb );
			}
		}
		if ( ! empty( $facts['current'] ) ) {
			$add( $facts['current'] );
		}

		return $crumbs;
	}

	/**
	 * Sichtbare Ausgabe. Reine Logik (Escaping ohne WordPress moeglich).
	 *
	 * @param array<int, array{name: string, url: string}> $crumbs Pfad.
	 * @param array{separator?: string, show_current?: bool, prefix?: string, class?: string} $opts Darstellung.
	 * @return string `<nav aria-label="Breadcrumb"><ol>…</ol></nav>`, leer ohne Pfad.
	 */
	public static function html( array $crumbs, array $opts = array() ) {
		$esc  = static function ( $text ) {
			return function_exists( 'esc_html' ) ? esc_html( (string) $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
		};
		// Adressen mit esc_url(): nur erlaubte Protokolle (kein javascript: aus einem Filter).
		$url  = static function ( $link ) {
			return function_exists( 'esc_url' ) ? esc_url( (string) $link ) : htmlspecialchars( (string) $link, ENT_QUOTES, 'UTF-8' );
		};
		$last = count( $crumbs ) - 1;
		$show_current = ! array_key_exists( 'show_current', $opts ) || ! empty( $opts['show_current'] );
		// Nur die Startseite (oder nur die aktuelle Seite, die nicht gezeigt wird): nichts ausgeben.
		if ( $last < 1 ) {
			return '';
		}
		$separator    = (string) ( $opts['separator'] ?? '›' );
		$items        = array();
		foreach ( $crumbs as $index => $crumb ) {
			$is_last = $index === $last;
			if ( $is_last && ! $show_current ) {
				break;
			}
			if ( $is_last ) {
				$items[] = '<li aria-current="page"><span>' . $esc( $crumb['name'] ) . '</span></li>';
			} elseif ( '' !== $crumb['url'] ) {
				$items[] = '<li><a href="' . $url( $crumb['url'] ) . '">' . $esc( $crumb['name'] ) . '</a></li>';
			} else {
				$items[] = '<li><span>' . $esc( $crumb['name'] ) . '</span></li>';
			}
		}
		$sep    = '<li class="wp360-st-breadcrumbs__sep" aria-hidden="true">' . $esc( $separator ) . '</li>';
		$prefix = trim( (string) ( $opts['prefix'] ?? '' ) );
		$class  = trim( 'wp360-st-breadcrumbs ' . (string) ( $opts['class'] ?? '' ) );

		return '<nav class="' . $esc( $class ) . '" aria-label="Breadcrumb">'
			. ( '' !== $prefix ? '<span class="wp360-st-breadcrumbs__prefix">' . $esc( $prefix ) . '</span> ' : '' )
			. '<ol>' . implode( $sep, $items ) . '</ol></nav>';
	}

	/**
	 * Erlaubtes Markup der Breadcrumbs fuer wp_kses() (Ausgabe in Shortcode,
	 * Block, wp360_st_breadcrumbs() und yoast_breadcrumb()).
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html() {
		return array(
			'nav'  => array(
				'class'      => true,
				'aria-label' => true,
			),
			'ol'   => array(),
			'li'   => array(
				'class'        => true,
				'aria-hidden'  => true,
				'aria-current' => true,
			),
			'a'    => array( 'href' => true ),
			'span' => array( 'class' => true ),
		);
	}

	/**
	 * Breadcrumbs fuer die Ausgabe: wp_kses() mit allowed_html().
	 *
	 * @param string $html Ergebnis von html() bzw. render().
	 * @return string
	 */
	public static function kses( $html ) {
		return wp_kses( (string) $html, self::allowed_html() );
	}

	/**
	 * BreadcrumbList-Knoten; die aktuelle Seite steht immer darin. Reine Logik.
	 *
	 * @param array<int, array{name: string, url: string}> $crumbs Pfad.
	 * @param string                                       $url    Adresse der Seite.
	 * @return array|null null bei weniger als zwei Eintraegen (z. B. Startseite).
	 */
	public static function list_node( array $crumbs, $url ) {
		if ( count( $crumbs ) < 2 || '' === (string) $url ) {
			return null;
		}
		$items = array();
		foreach ( array_values( $crumbs ) as $index => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'name'     => (string) $crumb['name'],
			);
			if ( '' !== (string) $crumb['url'] ) {
				$item['item'] = (string) $crumb['url'];
			}
			$items[] = $item;
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	/** @return array Einstellungen `schema.breadcrumbs`. */
	public static function settings() {
		return (array) Wp360_Seo_Toolkit_Settings::get( 'schema', 'breadcrumbs' );
	}

	/** @return array Startseite als Baustein. */
	private static function home() {
		$label = trim( (string) ( self::settings()['home_label'] ?? '' ) );

		return array(
			'name' => '' !== $label ? $label : __( 'Home', '360-orbit-seo-toolkit' ),
			'url'  => home_url( '/' ),
		);
	}

	/**
	 * Taxonomie fuer den Pfad eines Inhaltstyps: Einstellung, sonst category
	 * (Beitraege), product_cat (Produkte) oder die erste hierarchische.
	 *
	 * @param string $type Inhaltstyp.
	 * @return string Leer = keine.
	 */
	public static function taxonomy_for( $type ) {
		$chosen = (array) ( self::settings()['taxonomies'] ?? array() );
		if ( isset( $chosen[ $type ] ) ) {
			return 'none' === $chosen[ $type ] ? '' : (string) $chosen[ $type ];
		}
		foreach ( array( 'post' => 'category', 'product' => 'product_cat' ) as $post_type => $taxonomy ) {
			if ( $type === $post_type && taxonomy_exists( $taxonomy ) ) {
				return $taxonomy;
			}
		}
		foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->hierarchical ) {
				return $taxonomy->name;
			}
		}

		return '';
	}

	/**
	 * Begriff mit seinen Eltern, von oben nach unten.
	 *
	 * @param WP_Term $term Begriff.
	 * @return array<int, array{name: string, url: string}>
	 */
	private static function term_chain( WP_Term $term ) {
		$chain = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $id ) {
			$parent = get_term( (int) $id, $term->taxonomy );
			if ( $parent instanceof WP_Term ) {
				$link    = get_term_link( $parent );
				$chain[] = array(
					'name' => $parent->name,
					'url'  => is_string( $link ) ? $link : '',
				);
			}
		}
		$link    = get_term_link( $term );
		$chain[] = array(
			'name' => $term->name,
			'url'  => is_string( $link ) ? $link : '',
		);

		return $chain;
	}

	/**
	 * @param string $type Inhaltstyp.
	 * @return array Archiv des Inhaltstyps (WooCommerce: Shop-Seite) oder leer.
	 */
	private static function archive( $type ) {
		if ( 'post' === $type || 'page' === $type ) {
			return array();
		}
		$object = get_post_type_object( $type );
		$link   = get_post_type_archive_link( $type );
		if ( ! $object || ! $link ) {
			return array();
		}
		$name = $object->labels->name;
		if ( 'product' === $type && function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'shop' ) > 0 ) {
			$name = get_the_title( wc_get_page_id( 'shop' ) );
		}

		return array(
			'name' => $name,
			'url'  => $link,
		);
	}

	/** @return array Beitragsseite (statische Startseite) fuer Beitraege, wenn eingeschaltet. */
	private static function blog() {
		$page = (int) get_option( 'page_for_posts' );
		if ( 'page' !== get_option( 'show_on_front' ) || ! $page || empty( self::settings()['show_blog'] ) ) {
			return array();
		}

		return array(
			'name' => get_the_title( $page ),
			'url'  => (string) get_permalink( $page ),
		);
	}

	/**
	 * Bausteine fuer einen Beitrag oder eine Seite.
	 *
	 * @param WP_Post $post Beitrag.
	 * @param string  $url  Adresse der Seite (fuer den letzten Eintrag).
	 * @return array
	 */
	public static function facts_for_post( WP_Post $post, $url = '' ) {
		$facts = array( 'home' => self::home() );
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return $facts;
		}
		if ( 'post' === $post->post_type ) {
			$facts['blog'] = self::blog();
		}
		$facts['archive'] = self::archive( $post->post_type );
		$taxonomy         = self::taxonomy_for( $post->post_type );
		if ( '' !== $taxonomy ) {
			$term = Wp360_Seo_Toolkit_Primary_Term::get( $post, $taxonomy );
			if ( $term instanceof WP_Term ) {
				$facts['terms'] = self::term_chain( $term );
			}
		}
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$facts['ancestors'] = array();
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
				$facts['ancestors'][] = array(
					'name' => get_the_title( (int) $id ),
					'url'  => (string) get_permalink( (int) $id ),
				);
			}
		}
		$facts['current'] = array(
			'name' => get_the_title( $post ),
			'url'  => '' !== $url ? $url : (string) get_permalink( $post ),
		);

		return $facts;
	}

	/** @return array Bausteine der aktuellen Seite (Hauptabfrage). */
	public static function facts_for_current() {
		$object = get_queried_object();
		$facts  = array( 'home' => self::home() );
		if ( is_front_page() ) {
			return $facts;
		}
		if ( is_home() && $object instanceof WP_Post ) {
			// Beitragsseite bei statischer Startseite (die Blog-Startseite ist is_front_page()).
			$facts['current'] = array(
				'name' => get_the_title( $object ),
				'url'  => (string) get_permalink( $object ),
			);
		} elseif ( is_singular() && $object instanceof WP_Post ) {
			return self::facts_for_post( $object, (string) wp_get_canonical_url( $object ) );
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			$taxonomy = get_taxonomy( $object->taxonomy );
			$types    = $taxonomy ? (array) $taxonomy->object_type : array();
			if ( 1 === count( $types ) ) {
				if ( 'post' === $types[0] ) {
					$facts['blog'] = self::blog();
				}
				$facts['archive'] = self::archive( $types[0] );
			}
			$chain            = self::term_chain( $object );
			$facts['current'] = array_pop( $chain );
			$facts['terms']   = $chain;
		} elseif ( is_post_type_archive() ) {
			$facts['current'] = self::archive( (string) get_query_var( 'post_type' ) );
		} elseif ( is_author() && $object instanceof WP_User ) {
			$facts['current'] = array(
				'name' => $object->display_name,
				'url'  => (string) get_author_posts_url( $object->ID ),
			);
		} elseif ( is_date() ) {
			$year             = (int) get_query_var( 'year' );
			$month            = (int) get_query_var( 'monthnum' );
			$day              = (int) get_query_var( 'day' );
			$facts['terms']   = array();
			$facts['terms'][] = array(
				'name' => (string) $year,
				'url'  => (string) get_year_link( $year ),
			);
			if ( $month ) {
				$facts['terms'][] = array(
					'name' => (string) wp_date( 'F', (int) mktime( 0, 0, 0, $month, 1, $year ) ),
					'url'  => (string) get_month_link( $year, $month ),
				);
			}
			if ( $day ) {
				$facts['terms'][] = array(
					'name' => (string) $day,
					'url'  => (string) get_day_link( $year, $month, $day ),
				);
			}
			$facts['current'] = array_pop( $facts['terms'] );
		} elseif ( is_search() ) {
			$facts['current'] = array(
				/* translators: %s: search term */
				'name' => sprintf( __( 'Search for “%s”', '360-orbit-seo-toolkit' ), get_search_query( false ) ),
				'url'  => (string) get_search_link(),
			);
		} elseif ( is_404() ) {
			$facts['current'] = array(
				'name' => __( 'Page not found', '360-orbit-seo-toolkit' ),
				'url'  => '',
			);
		}

		return $facts;
	}

	/** @return array<int, array{name: string, url: string}> Pfad der aktuellen Seite (einmal je Aufruf). */
	public static function current() {
		if ( null === self::$current ) {
			$facts = self::facts_for_current();

			/**
			 * Pfad der Breadcrumbs (fuer sichtbare Ausgabe und Schema).
			 *
			 * @param array<int, array{name: string, url: string}> $path  Pfad.
			 * @param array                                         $facts Bausteine.
			 */
			self::$current = (array) apply_filters( 'wp360_st_breadcrumbs', self::path( $facts ), $facts );
		}

		return self::$current;
	}

	/**
	 * Sichtbare Breadcrumbs der aktuellen Seite (leer bei Konflikt oder Notausschalter).
	 *
	 * @param array $args separator, show_current, prefix, class (ueberschreiben die Einstellungen).
	 * @return string
	 */
	public static function render( array $args = array() ) {
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ) ) {
			return '';
		}
		$settings = self::settings();
		// Nur laden, wenn Breadcrumbs auf der Seite stehen (Shortcode, Funktion, yoast_breadcrumb()).
		if ( wp_style_is( 'wp360-st-breadcrumbs', 'registered' ) ) {
			wp_enqueue_style( 'wp360-st-breadcrumbs' );
		}

		return self::html(
			self::current(),
			array_merge(
				array(
					'separator'    => (string) ( $settings['separator'] ?? '›' ),
					'show_current' => ! empty( $settings['show_current'] ),
					'prefix'       => (string) ( $settings['prefix'] ?? '' ),
				),
				$args
			)
		);
	}
}
