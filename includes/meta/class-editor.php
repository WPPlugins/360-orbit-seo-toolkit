<?php

/**
 * Seitenleiste „SEO“ im Block-Editor (SPEC-seo-toolkit-meta.md, Abschnitt 4).
 *
 * - Nur fuer Benutzer mit `wp360_st_edit_meta` und nur fuer Inhaltstypen, bei
 *   denen „SEO-Felder im Editor“ an ist (`meta.editor_fields`, fehlt = ja).
 * - Der REST-Controller zeigt `meta` nur bei `custom-fields`-Unterstuetzung;
 *   die wird fuer genau diese Inhaltstypen ergaenzt.
 * - Die Vorschau rechnet Vorlage und Variablen in PHP (eine Umsetzung mit der
 *   Ausgabe auf der Website) ueber `POST wp360-seo-toolkit/v1/preview`.
 * - Auch im Konfliktmodus erreichbar (Erfolgskriterium 7), daher nicht hinter
 *   Wp360_Seo_Toolkit_Plugin::may_output().
 *
 * Erweiterung fuer andere Module: JavaScript-Filter `wp360St.editorPanels`
 * (siehe DOCS.md, „Für Entwickler“).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Editor {

	const REST_NAMESPACE = 'wp360-seo-toolkit/v1';

	/** Felder, die die Vorschau aus dem Editor annimmt (Art laut Fields). */
	const PREVIEW_FIELDS = array( 'title', 'description', 'og_title', 'og_description', 'og_image', 'x_title', 'x_description', 'x_image' );

	public static function init() {
		// Vor Fields::register() (99), damit der Controller das Schema mit `meta` baut.
		add_action( 'init', array( __CLASS__, 'add_custom_fields_support' ), 98 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Ob ein Inhaltstyp die SEO-Felder im Editor zeigt.
	 *
	 * @param string $post_type     Inhaltstyp.
	 * @param array  $editor_fields Einstellung `meta.editor_fields`.
	 * @return bool
	 */
	public static function shows_fields( $post_type, array $editor_fields ) {
		if ( 'attachment' === $post_type ) {
			return false;
		}

		return ! array_key_exists( $post_type, $editor_fields ) || false !== $editor_fields[ $post_type ];
	}

	/**
	 * Feldwerte der Vorschau, bereinigt wie beim Speichern.
	 *
	 * @param mixed $input Feldwerte aus dem Editor.
	 * @return array<string, mixed>
	 */
	public static function preview_fields( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( self::PREVIEW_FIELDS as $name ) {
			$out[ $name ] = Wp360_Seo_Toolkit_Fields::sanitize( Wp360_Seo_Toolkit_Fields::POST_FIELDS[ $name ], $input[ $name ] ?? '' );
		}

		return $out;
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * Inhaltstypen mit SEO-Feldern im Editor.
	 *
	 * @param bool $rest_only Nur Typen mit REST (Block-Editor); false auch fuer die Metabox im klassischen Editor.
	 * @return array<int, string>
	 */
	public static function post_types( $rest_only = true ) {
		$editor_fields = (array) Wp360_Seo_Toolkit_Settings::get( 'meta', 'editor_fields' );
		$types         = array();
		$args          = $rest_only ? array(
			'public'       => true,
			'show_in_rest' => true,
		) : array( 'public' => true );
		foreach ( get_post_types( $args ) as $post_type ) {
			if ( self::shows_fields( $post_type, $editor_fields ) ) {
				$types[] = $post_type;
			}
		}

		return $types;
	}

	/** Ohne `custom-fields` fehlt `meta` in der REST-Antwort, die Seitenleiste koennte nicht speichern. */
	public static function add_custom_fields_support() {
		foreach ( self::post_types() as $post_type ) {
			if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
				add_post_type_support( $post_type, 'custom-fields' );
			}
		}
	}

	public static function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => array( __CLASS__, 'can_preview' ),
				'args'                => array(
					'post'     => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'title'    => array( 'type' => 'string' ),
					'excerpt'  => array( 'type' => 'string' ),
					'content'  => array( 'type' => 'string' ),
					'image'    => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'fields'   => array( 'type' => 'object' ),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return bool
	 */
	public static function can_preview( $request ) {
		$post_id = (int) $request->get_param( 'post' );

		return $post_id > 0 && current_user_can( 'edit_post', $post_id ) && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * Ergebnis der Vorlage und der Felder mit den ungespeicherten Werten des Editors.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( $request ) {
		$post = get_post( (int) $request->get_param( 'post' ) );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wp360_st_no_post', __( 'The post does not exist.', '360-orbit-seo-toolkit' ), array( 'status' => 404 ) );
		}
		$edits = array();
		foreach ( array( 'title', 'excerpt', 'content' ) as $param ) {
			$value = $request->get_param( $param );
			if ( is_string( $value ) ) {
				$edits[ $param ] = $value;
			}
		}
		$image = $request->get_param( 'image' );

		return rest_ensure_response( self::preview_data( $post, $edits, $request->get_param( 'fields' ), null === $image ? null : (int) $image ) );
	}

	/**
	 * Vorschau eines Beitrags; gemeinsam fuer die Seitenleiste (REST) und die
	 * Metabox des klassischen Editors (Anzeige beim Laden).
	 *
	 * @param WP_Post  $post      Beitrag.
	 * @param array    $edits     Ungespeicherte Werte: title, excerpt, content.
	 * @param mixed    $fields    SEO-Felder ohne Praefix (werden bereinigt).
	 * @param int|null $thumbnail Beitragsbild im Editor (null = gespeichertes).
	 * @return array
	 */
	public static function preview_data( WP_Post $post, array $edits, $fields, $thumbnail = null ) {
		$draft = clone $post;
		foreach ( array(
			'title'   => 'post_title',
			'excerpt' => 'post_excerpt',
			'content' => 'post_content',
		) as $key => $property ) {
			if ( isset( $edits[ $key ] ) && is_string( $edits[ $key ] ) ) {
				$draft->$property = $edits[ $key ];
			}
		}

		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		$template = Wp360_Seo_Toolkit_Meta::template( $is_front ? 'home' : 'post:' . $post->post_type );
		$context  = Wp360_Seo_Toolkit_Variables_Context::for_post( $draft );
		$fields   = self::preview_fields( $fields );
		$values   = Wp360_Seo_Toolkit_Meta_Resolver::resolve( $fields, $template, $context );
		$defaults = Wp360_Seo_Toolkit_Meta_Resolver::resolve( array(), $template, $context );

		return array(
			'title'                => $values['title'],
			'description'          => $values['description'],
			'og_title'             => $values['og_title'],
			'og_description'       => $values['og_description'],
			'x_title'              => $values['x_title'],
			'x_description'        => $values['x_description'],
			'template_title'       => $defaults['title'],
			'template_description' => $defaults['description'],
			'image'                => self::image( $draft, $fields, $thumbnail ),
			'x_image'              => $fields['x_image'] ? Wp360_Seo_Toolkit_Social::image( $fields['x_image'] ) : array(),
			'site_name'            => (string) Wp360_Seo_Toolkit_Variables_Context::base()['sitename'],
		);
	}

	/**
	 * Bild fuer soziale Netzwerke wie auf der Website, aber mit den Werten des Editors:
	 * Feld → Beitragsbild → erstes Bild im Inhalt → Standardbild.
	 *
	 * @param WP_Post  $draft     Beitrag mit ungespeichertem Inhalt.
	 * @param array    $fields    Bereinigte Felder.
	 * @param int|null $thumbnail Beitragsbild im Editor (null = gespeichertes).
	 * @return array
	 */
	private static function image( WP_Post $draft, array $fields, $thumbnail ) {
		$ids = array(
			(int) $fields['og_image'],
			null === $thumbnail ? (int) get_post_thumbnail_id( $draft ) : (int) $thumbnail,
			Wp360_Seo_Toolkit_Social::first_image_id( $draft->post_content ),
			Wp360_Seo_Toolkit_Social::default_image_id(),
		);
		foreach ( $ids as $id ) {
			$image = $id > 0 ? Wp360_Seo_Toolkit_Social::image( $id ) : array();
			if ( $image ) {
				return $image;
			}
		}

		return array();
	}

	/** Laedt die Seitenleiste fuer berechtigte Benutzer und passende Inhaltstypen. */
	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) ) {
			return;
		}
		if ( ! in_array( (string) $screen->post_type, self::post_types(), true ) ) {
			return;
		}

		wp_enqueue_style( 'wp360-st-meta', WP360_ST_URL . 'assets/meta.css', array( 'wp-components' ), WP360_ST_VERSION );
		wp_enqueue_script( 'wp360-st-meta-preview', WP360_ST_URL . 'assets/meta-preview.js', array(), WP360_ST_VERSION, true );
		wp_enqueue_script(
			'wp360-st-editor-sidebar',
			WP360_ST_URL . 'assets/editor-sidebar.js',
			array( 'wp360-st-meta-preview', 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-data', 'wp-components', 'wp-element', 'wp-hooks', 'wp-api-fetch', 'wp-block-editor', 'wp-compose' ),
			WP360_ST_VERSION,
			true
		);
		wp_localize_script( 'wp360-st-editor-sidebar', 'wp360StEditor', self::config( (string) $screen->post_type ) );
	}

	/**
	 * @param string $post_type Inhaltstyp.
	 * @return array Daten und Texte fuer die Seitenleiste.
	 */
	private static function config( $post_type ) {
		$names = array_values( array_diff( Wp360_Seo_Toolkit_Variables::NAMES, array( 'term', 'term_description', 'searchphrase' ) ) );
		/**
		 * Weitere Variablen im Menue „Variable einfuegen“ (z. B. %wc_price% bei Produkten).
		 *
		 * @param array<int, string> $names     Variablen ohne Prozentzeichen.
		 * @param string             $post_type Inhaltstyp.
		 */
		$names = array_values( (array) apply_filters( 'wp360_st_editor_variables', $names, $post_type ) );

		return array(
			'previewPath' => '/' . self::REST_NAMESPACE . '/preview',
			'prefix'      => Wp360_Seo_Toolkit_Fields::PREFIX,
			'postType'    => $post_type,
			'variables'   => $names,
			'xSite'       => (string) Wp360_Seo_Toolkit_Settings::get( 'meta', 'x_site' ),
			'limits'      => array(
				'title'              => 580,
				'description'        => 920,
				'descriptionMobile'  => 680,
			),
			'strings'     => array(
				'sidebar'          => __( 'SEO', '360-orbit-seo-toolkit' ),
				'menuItem'         => __( 'SEO (360 Orbit)', '360-orbit-seo-toolkit' ),
				'tabGeneral'       => __( 'General', '360-orbit-seo-toolkit' ),
				'tabSocial'        => __( 'Social', '360-orbit-seo-toolkit' ),
				'tabAdvanced'      => __( 'Advanced', '360-orbit-seo-toolkit' ),
				'seoTitle'         => __( 'SEO title', '360-orbit-seo-toolkit' ),
				'description'      => __( 'Meta description', '360-orbit-seo-toolkit' ),
				'emptyUsesTpl'     => __( 'Empty uses the template from “Titles & Meta”. Shown in grey.', '360-orbit-seo-toolkit' ),
				'insertVariable'   => __( 'Insert variable', '360-orbit-seo-toolkit' ),
				'preview'          => __( 'Search result preview', '360-orbit-seo-toolkit' ),
				'desktop'          => __( 'Desktop', '360-orbit-seo-toolkit' ),
				'mobile'           => __( 'Mobile', '360-orbit-seo-toolkit' ),
				/* translators: 1: measured width in pixels, 2: guide value in pixels */
				'width'            => __( '%1$d of about %2$d px', '360-orbit-seo-toolkit' ),
				'guide'            => __( 'Guide value: Google measures in pixels and changes the limits without notice.', '360-orbit-seo-toolkit' ),
				'tooLong'          => __( 'Probably cut off in search results.', '360-orbit-seo-toolkit' ),
				'noDescription'    => __( 'No description: search engines pick a passage from the text.', '360-orbit-seo-toolkit' ),
				'previewFailed'    => __( 'The preview could not be loaded.', '360-orbit-seo-toolkit' ),
				'ogTitle'          => __( 'Title for social networks', '360-orbit-seo-toolkit' ),
				'ogDescription'    => __( 'Description for social networks', '360-orbit-seo-toolkit' ),
				'ogEmpty'          => __( 'Empty uses the SEO title and the meta description.', '360-orbit-seo-toolkit' ),
				'image'            => __( 'Image for social networks', '360-orbit-seo-toolkit' ),
				'imageHint'        => __( 'Without an image: featured image, then the first image in the content, then the default image. Recommended 1200 × 630 px.', '360-orbit-seo-toolkit' ),
				'chooseImage'      => __( 'Choose image', '360-orbit-seo-toolkit' ),
				'replaceImage'     => __( 'Replace image', '360-orbit-seo-toolkit' ),
				'removeImage'      => __( 'Remove image', '360-orbit-seo-toolkit' ),
				'facebook'         => __( 'Facebook and LinkedIn', '360-orbit-seo-toolkit' ),
				'x'                => __( 'X', '360-orbit-seo-toolkit' ),
				'ownX'             => __( 'Own values for X', '360-orbit-seo-toolkit' ),
				'ownXHint'         => __( 'Otherwise X uses the values for social networks.', '360-orbit-seo-toolkit' ),
				'xTitle'           => __( 'Title for X', '360-orbit-seo-toolkit' ),
				'xDescription'     => __( 'Description for X', '360-orbit-seo-toolkit' ),
				'xImage'           => __( 'Image for X', '360-orbit-seo-toolkit' ),
				'noImage'          => __( 'No image', '360-orbit-seo-toolkit' ),
				'canonical'        => __( 'Canonical URL', '360-orbit-seo-toolkit' ),
				'canonicalHint'    => __( 'Empty points to this page itself. Only set it if the content is mainly found at another address.', '360-orbit-seo-toolkit' ),
				'sitemapExclude'   => __( 'Exclude from the sitemap', '360-orbit-seo-toolkit' ),
				'sitemapHint'      => __( 'The page stays indexable, e.g. for thank-you pages.', '360-orbit-seo-toolkit' ),
				'robots'           => __( 'Search engines', '360-orbit-seo-toolkit' ),
				'noindex'          => __( 'Keep out of search results (noindex)', '360-orbit-seo-toolkit' ),
				'nofollow'         => __( 'Do not follow links (nofollow)', '360-orbit-seo-toolkit' ),
				'noarchive'        => __( 'No cached copy (noarchive)', '360-orbit-seo-toolkit' ),
				'nosnippet'        => __( 'No text snippet (nosnippet)', '360-orbit-seo-toolkit' ),
				'noimageindex'     => __( 'Do not index images (noimageindex)', '360-orbit-seo-toolkit' ),
				'maxSnippet'       => __( 'Maximum snippet length (characters, -1 = no limit)', '360-orbit-seo-toolkit' ),
				'maxImagePreview'  => __( 'Image preview size', '360-orbit-seo-toolkit' ),
				'maxVideoPreview'  => __( 'Maximum video preview (seconds, -1 = no limit)', '360-orbit-seo-toolkit' ),
				'previewDefault'   => __( 'Default (large)', '360-orbit-seo-toolkit' ),
				'previewNone'      => __( 'None', '360-orbit-seo-toolkit' ),
				'previewStandard'  => __( 'Standard', '360-orbit-seo-toolkit' ),
				'previewLarge'     => __( 'Large', '360-orbit-seo-toolkit' ),
				'robotsHint'       => __( '“Discourage search engines” and Staging Guard keep every page out of search results, whatever is set here.', '360-orbit-seo-toolkit' ),
			),
		);
	}
}
