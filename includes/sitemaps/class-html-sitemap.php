<?php

/**
 * HTML-Sitemap fuer Besucher (SPEC-seo-toolkit-sitemaps.md, Abschnitt 2):
 * Block `wp360-seo-toolkit/sitemap` und Shortcode `[wp360_sitemap]`.
 *
 * - Seiten hierarchisch, Beitraege nach Kategorie, weitere Inhaltstypen als
 *   Liste der neuesten; hoechstens 500 Eintraege insgesamt.
 * - Dieselben Ausschluesse wie die XML-Sitemap (noindex-Merker, „Aus der
 *   Sitemap ausschliessen“, Passwort, Inhaltstyp/Taxonomie noindex).
 * - Shortcode und Block sind immer angemeldet, auch bei Konflikt (z. B.
 *   Yoast) und Notausschalter; dann geben sie nichts aus. Sonst stuende der
 *   rohe Shortcode auf der Seite (entschieden in T17, 25.11.2026).
 * - Ergebnis im Zwischenspeicher der Sitemaps (gleiche Version).
 *
 * parse_types() und tree() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Html_Sitemap {

	const SHORTCODE = 'wp360_sitemap';

	const BLOCK = 'wp360-seo-toolkit/sitemap';

	/** Hoechstens so viele Eintraege. */
	const MAX = 500;

	/** Standard: Seiten und Beitraege. */
	const DEFAULT_TYPES = 'page,post';

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * @param mixed $value Kommagetrennte Inhaltstypen.
	 * @return array<int, string> Bereinigte Slugs ohne Dopplung.
	 */
	public static function parse_types( $value ) {
		$out = array();
		foreach ( explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $slug ) {
			$slug = strtolower( trim( $slug ) );
			if ( 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) && ! in_array( $slug, $out, true ) ) {
				$out[] = $slug;
			}
		}

		return $out;
	}

	/**
	 * Baum aus Eltern-Verweisen. Eintraege, deren Eltern fehlen (ausgeschlossen),
	 * stehen auf der obersten Ebene. Reine Logik.
	 *
	 * @param array<int, int> $parents ID => Eltern-ID in Reihenfolge der Ausgabe.
	 * @return array<int, array<int, int>> Eltern-ID (0 = oben) => Kinder.
	 */
	public static function tree( array $parents ) {
		$tree = array();
		foreach ( $parents as $id => $parent ) {
			$parent            = isset( $parents[ $parent ] ) && $parent !== $id ? (int) $parent : 0;
			$tree[ $parent ][] = (int) $id;
		}

		return $tree;
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'wp360-st-html-sitemap-block', WP360_ST_URL . 'assets/html-sitemap-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), WP360_ST_VERSION, true );
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array(
					'value' => $type->name,
					'label' => $type->labels->name,
				);
			}
		}
		wp_localize_script(
			'wp360-st-html-sitemap-block',
			'wp360StHtmlSitemap',
			array(
				'name'    => self::BLOCK,
				'types'   => $types,
				'default' => self::DEFAULT_TYPES,
				'strings' => array(
					'title'       => __( 'Sitemap (SEO Toolkit)', '360-orbit-seo-toolkit' ),
					'description' => __( 'Lists pages, posts by category and other content types for visitors.', '360-orbit-seo-toolkit' ),
					'contents'    => __( 'Contents', '360-orbit-seo-toolkit' ),
				),
			)
		);
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'editor_script'   => 'wp360-st-html-sitemap-block',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'types' => array(
						'type'    => 'string',
						'default' => self::DEFAULT_TYPES,
					),
				),
				'supports'        => array(
					'html'  => false,
					'align' => array( 'wide', 'full' ),
				),
			)
		);
	}

	/**
	 * @param array|string $atts Attribute.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'types' => self::DEFAULT_TYPES ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );

		return self::render( self::parse_types( $atts['types'] ) );
	}

	/**
	 * @param array $attributes Block-Attribute.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$html = self::render( self::parse_types( $attributes['types'] ?? self::DEFAULT_TYPES ) );
		if ( '' === $html ) {
			return '';
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * @param array<int, string> $types Inhaltstypen in Reihenfolge der Ausgabe.
	 * @return string HTML (zwischengespeichert), leer bei Konflikt oder Notausschalter.
	 */
	public static function render( array $types ) {
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' ) ) {
			return '';
		}
		$key    = 'html-' . implode( ',', $types );
		$cached = Wp360_Seo_Toolkit_Sitemap_Cache::get( $key );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$left = self::MAX;
		$html = '';
		foreach ( $types as $type ) {
			if ( $left <= 0 ) {
				break;
			}
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->public || 'attachment' === $type || Wp360_Seo_Toolkit_Robots::post_type_noindex( $type ) ) {
				continue;
			}
			if ( is_post_type_hierarchical( $type ) ) {
				$part = self::hierarchical( $type, $left );
			} elseif ( 'post' === $type && ! Wp360_Seo_Toolkit_Robots::taxonomy_noindex( 'category' ) ) {
				$part = self::by_category( $left );
			} else {
				$part = self::flat_list( $type, $left );
			}
			if ( '' !== $part ) {
				$html .= '<h2>' . esc_html( $object->labels->name ) . '</h2>' . $part;
			}
		}
		$html = '' !== $html ? '<nav class="wp360-st-html-sitemap" aria-label="' . esc_attr__( 'Sitemap', '360-orbit-seo-toolkit' ) . '">' . $html . '</nav>' : '';
		Wp360_Seo_Toolkit_Sitemap_Cache::set( $key, $html );

		return $html;
	}

	/**
	 * Beitraege eines Typs nach allen Ausschluessen.
	 *
	 * @param string $type  Inhaltstyp.
	 * @param int    $limit Hoechstzahl.
	 * @param array  $args  Weitere Argumente.
	 * @return array<int, WP_Post>
	 */
	private static function posts( $type, $limit, array $args = array() ) {
		$front = Wp360_Seo_Toolkit_Sitemap_Query::front_page_id();

		return get_posts(
			array_merge(
				array(
					'post_type'        => $type,
					'post_status'      => 'publish',
					'has_password'     => false,
					'numberposts'      => max( 1, (int) $limit ),
					'no_found_rows'    => true,
					'suppress_filters' => false,
					'exclude'          => $front ? array( $front ) : array(),
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- einmal je Erzeugen, Ergebnis im Zwischenspeicher.
					'meta_query'       => array(
						'relation' => 'AND',
						array(
							'key'     => Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => Wp360_Seo_Toolkit_Fields::PREFIX . 'sitemap_exclude',
							'compare' => 'NOT EXISTS',
						),
					),
				),
				$args
			)
		);
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return string Link.
	 */
	private static function link( WP_Post $post ) {
		$title = get_the_title( $post );

		return '<a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( '' !== $title ? $title : __( '(no title)', '360-orbit-seo-toolkit' ) ) . '</a>';
	}

	/**
	 * @param string $type  Hierarchischer Inhaltstyp.
	 * @param int    $left  Restliche Eintraege (wird verringert).
	 * @return string
	 */
	private static function hierarchical( $type, &$left ) {
		$posts = self::posts(
			$type,
			$left,
			array(
				'orderby' => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
		$byid    = array();
		$parents = array();
		foreach ( $posts as $post ) {
			$byid[ $post->ID ]    = $post;
			$parents[ $post->ID ] = (int) $post->post_parent;
		}
		$left -= count( $posts );
		$tree  = self::tree( $parents );
		$list  = static function ( $parent ) use ( &$list, $tree, $byid ) {
			if ( empty( $tree[ $parent ] ) ) {
				return '';
			}
			$out = '<ul>';
			foreach ( $tree[ $parent ] as $id ) {
				$out .= '<li>' . self::link( $byid[ $id ] ) . $list( $id ) . '</li>';
			}

			return $out . '</ul>';
		};

		return $list( 0 );
	}

	/**
	 * @param int $left Restliche Eintraege (wird verringert).
	 * @return string Beitraege nach Kategorie.
	 */
	private static function by_category( &$left ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'orderby'    => 'name',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- einmal je Erzeugen, Ergebnis im Zwischenspeicher.
				'meta_query' => array(
					array(
						'key'     => Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$html = '';
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $left <= 0 ) {
				break;
			}
			$posts = self::posts(
				'post',
				$left,
				array(
					'category__in' => array( (int) $term->term_id ),
					'orderby'      => 'date',
					'order'        => 'DESC',
				)
			);
			if ( ! $posts ) {
				continue;
			}
			$left -= count( $posts );
			$link  = get_term_link( $term );
			$html .= '<h3>' . ( is_string( $link ) ? '<a href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>' : esc_html( $term->name ) ) . '</h3><ul>';
			foreach ( $posts as $post ) {
				$html .= '<li>' . self::link( $post ) . '</li>';
			}
			$html .= '</ul>';
		}

		return $html;
	}

	/**
	 * @param string $type Inhaltstyp.
	 * @param int    $left Restliche Eintraege (wird verringert).
	 * @return string Neueste zuerst.
	 */
	private static function flat_list( $type, &$left ) {
		$posts = self::posts(
			$type,
			$left,
			array(
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);
		if ( ! $posts ) {
			return '';
		}
		$left -= count( $posts );
		$html  = '<ul>';
		foreach ( $posts as $post ) {
			$html .= '<li>' . self::link( $post ) . '</li>';
		}

		return $html . '</ul>';
	}
}
