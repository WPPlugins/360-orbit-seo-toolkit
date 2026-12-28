<?php

/**
 * Sichtbare Breadcrumbs (SPEC-seo-toolkit-schema.md, Abschnitt 4): Block
 * `wp360-seo-toolkit/breadcrumbs`, Shortcode `[wp360_breadcrumbs]`,
 * Funktion wp360_st_breadcrumbs() und der Ersatz fuer yoast_breadcrumb().
 *
 * - Block und Shortcode sind immer angemeldet; bei Konflikt oder
 *   Notausschalter geben sie nichts aus (kein roher Shortcode auf der Seite).
 * - yoast_breadcrumb() wird nur bereitgestellt, wenn Yoast nicht aktiv ist
 *   (geprueft ueber die aktiven Plugins, nicht ueber may_output(): mit
 *   „Trotz Yoast ausgeben“ waere may_output() wahr), die Ausgabe erlaubt und
 *   der Schalter an ist. Erst an `plugins_loaded`: Yoast laedt nach diesem
 *   Plugin und deklariert seine Funktion nur, wenn es sie noch nicht gibt.
 * - Im Editor (Vorschau per REST) gilt der bearbeitete Beitrag.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Breadcrumbs_Output {

	const SHORTCODE = 'wp360_breadcrumbs';

	const BLOCK = 'wp360-seo-toolkit/breadcrumbs';

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_provide_yoast_breadcrumb' ), 20 );
	}

	/** @return bool Yoast SEO (oder Premium) ist aktiv, auch netzweit. */
	public static function yoast_active() {
		return in_array( 'Yoast SEO', Wp360_Seo_Toolkit_Conflicts::found(), true );
	}

	public static function maybe_provide_yoast_breadcrumb() {
		if ( self::yoast_active() || function_exists( 'yoast_breadcrumb' ) || ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ) || ! Wp360_Seo_Toolkit_Settings::get( 'schema', 'compat' ) ) {
			return;
		}
		require_once __DIR__ . '/compat-yoast-breadcrumb.php';
	}

	/**
	 * @param array|string $atts separator, show_current (yes/no), prefix.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$args = array();
		foreach ( array( 'separator', 'prefix' ) as $key ) {
			if ( is_array( $atts ) && isset( $atts[ $key ] ) ) {
				$args[ $key ] = (string) $atts[ $key ];
			}
		}
		if ( is_array( $atts ) && isset( $atts['show_current'] ) ) {
			$args['show_current'] = ! in_array( strtolower( (string) $atts['show_current'] ), array( '0', 'no', 'false', 'nein' ), true );
		}

		return Wp360_Seo_Toolkit_Breadcrumbs::kses( Wp360_Seo_Toolkit_Breadcrumbs::render( $args ) );
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_style( 'wp360-st-breadcrumbs', WP360_ST_URL . 'assets/breadcrumbs.css', array(), WP360_ST_VERSION );
		wp_register_script( 'wp360-st-breadcrumbs-block', WP360_ST_URL . 'assets/breadcrumbs-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-breadcrumbs-block',
			'wp360StBreadcrumbs',
			array(
				'name'    => self::BLOCK,
				'strings' => array(
					'title'       => __( 'Breadcrumbs (SEO Toolkit)', '360-orbit-seo-toolkit' ),
					'description' => __( 'Shows the path to the current page, for example Home › Category › Post.', '360-orbit-seo-toolkit' ),
				),
			)
		);
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'editor_script'   => 'wp360-st-breadcrumbs-block',
				// Nur auf Seiten mit dem Block (und im Editor).
				'style'           => 'wp360-st-breadcrumbs',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'uses_context'    => array( 'postId', 'postType' ),
				'supports'        => array(
					'html'       => false,
					'align'      => array( 'wide', 'full' ),
					'typography' => array( 'fontSize' => true ),
					'color'      => array(
						'text'       => true,
						'background' => false,
						'link'       => true,
					),
				),
			)
		);
	}

	/**
	 * @param array         $attributes Attribute.
	 * @param string        $content    Inhalt.
	 * @param WP_Block|null $block      Block mit Kontext.
	 * @return string
	 */
	public static function render_block( $attributes, $content = '', $block = null ) {
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ) ) {
			return '';
		}
		$html = '';
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
			// Vorschau im Editor: keine Hauptabfrage, der bearbeitete Beitrag gilt.
			$post = get_post( (int) $block->context['postId'] );
			if ( $post instanceof WP_Post ) {
				$settings = Wp360_Seo_Toolkit_Breadcrumbs::settings();
				$html     = Wp360_Seo_Toolkit_Breadcrumbs::html(
					Wp360_Seo_Toolkit_Breadcrumbs::path( Wp360_Seo_Toolkit_Breadcrumbs::facts_for_post( $post ) ),
					array(
						'separator'    => (string) ( $settings['separator'] ?? '›' ),
						'show_current' => ! empty( $settings['show_current'] ),
						'prefix'       => (string) ( $settings['prefix'] ?? '' ),
					)
				);
			}
		} else {
			$html = Wp360_Seo_Toolkit_Breadcrumbs::render();
		}
		if ( '' === $html ) {
			return '';
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . Wp360_Seo_Toolkit_Breadcrumbs::kses( $html ) . '</div>';
	}
}

/**
 * Breadcrumbs der aktuellen Seite ausgeben (fuer Themes).
 *
 * @param array $args separator, show_current, prefix, class; echo (Standard true).
 * @return string HTML (leer, wenn ausgegeben oder stumm).
 */
function wp360_st_breadcrumbs( $args = array() ) {
	$args = is_array( $args ) ? $args : array();
	$echo = ! array_key_exists( 'echo', $args ) || ! empty( $args['echo'] );
	unset( $args['echo'] );
	$html = Wp360_Seo_Toolkit_Breadcrumbs::render( $args );
	if ( $echo ) {
		echo wp_kses( $html, Wp360_Seo_Toolkit_Breadcrumbs::allowed_html() );
		return '';
	}

	return Wp360_Seo_Toolkit_Breadcrumbs::kses( $html );
}
