<?php

/**
 * Editor des Moduls `schema` (SPEC-seo-toolkit-schema.md, Abschnitt 6):
 * Panel „Schema“ in der Seitenleiste von `meta` (Seitentyp, Artikel-Typ,
 * Vorschau des Graphen) und Panel „Hauptkategorie“ in den
 * Dokument-Einstellungen.
 *
 * - Meta `_wp360_st_schema_page_type` und `_wp360_st_schema_article_type`:
 *   REST nur mit dem Recht „SEO-Felder bearbeiten“; leere Wahl loescht.
 * - Vorschau per REST (GET wp360-seo-toolkit/v1/schema/<id>) zeigt den
 *   gespeicherten Stand; braucht edit_post und „SEO-Felder bearbeiten“.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Schema_Editor {

	/** Meta-Felder: Name ohne Praefix => erlaubte Werte. */
	const FIELDS = array( 'schema_page_type', 'schema_article_type' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ), 20 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'delete_empty' ), 10, 4 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'delete_empty' ), 10, 4 );
	}

	/**
	 * Erlaubte Werte eines Feldes. Reine Logik.
	 *
	 * @param string $field Feld ohne Praefix.
	 * @return array<int, string>
	 */
	public static function choices( $field ) {
		if ( 'schema_page_type' === $field ) {
			return array_values( array_diff( Wp360_Seo_Toolkit_Piece_Webpage::TYPES, array( 'CollectionPage', 'ProfilePage', 'SearchResultsPage' ) ) );
		}

		return array_merge( Wp360_Seo_Toolkit_Piece_Article::TYPES, array( 'none' ) );
	}

	public static function register_meta() {
		foreach ( self::FIELDS as $field ) {
			register_post_meta(
				'',
				Wp360_Seo_Toolkit_Fields::PREFIX . $field,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						return in_array( $value, self::choices( $field ), true ) ? $value : '';
					},
					'auth_callback'     => array( 'Wp360_Seo_Toolkit_Primary_Term', 'can_edit' ),
				)
			);
		}
	}

	/**
	 * Leere Wahl (Standard) loescht das Feld.
	 *
	 * @param null|bool $check     Kurzschluss.
	 * @param int       $object_id Beitrag.
	 * @param string    $meta_key  Schluessel.
	 * @param mixed     $value     Wert.
	 * @return null|bool
	 */
	public static function delete_empty( $check, $object_id, $meta_key, $value ) {
		$fields = array_map(
			static function ( $field ) {
				return Wp360_Seo_Toolkit_Fields::PREFIX . $field;
			},
			self::FIELDS
		);
		if ( ! in_array( (string) $meta_key, $fields, true ) || '' !== (string) $value ) {
			return $check;
		}
		delete_post_meta( (int) $object_id, $meta_key );

		return true;
	}

	public static function register_route() {
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/schema/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => static function ( $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] ) && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META );
				},
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wp360_st_not_found', __( 'Post not found.', '360-orbit-seo-toolkit' ), array( 'status' => 404 ) );
		}
		$graph = Wp360_Seo_Toolkit_Schema::graph( Wp360_Seo_Toolkit_Schema::context_for_post( $post ) );

		return rest_ensure_response(
			array(
				'json'   => (string) wp_json_encode( $graph, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'silent' => ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ),
				'url'    => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			)
		);
	}

	/** Skript fuer beide Panels (nur mit dem Recht „SEO-Felder bearbeiten“). */
	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) ) {
			return;
		}
		$type     = (string) $screen->post_type;
		$taxes    = array();
		$crumbtax = Wp360_Seo_Toolkit_Breadcrumbs::taxonomy_for( $type );
		foreach ( get_object_taxonomies( $type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->hierarchical && $taxonomy->show_in_rest ) {
				$taxes[] = array(
					'slug'     => $taxonomy->name,
					'restBase' => $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name,
					'label'    => $taxonomy->labels->singular_name,
					'main'     => $taxonomy->name === $crumbtax,
				);
			}
		}
		$deps = array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-data', 'wp-core-data', 'wp-components', 'wp-element', 'wp-hooks', 'wp-api-fetch' );
		if ( wp_script_is( 'wp360-st-editor-sidebar', 'enqueued' ) ) {
			$deps[] = 'wp360-st-editor-sidebar';
		}
		wp_enqueue_script( 'wp360-st-schema-editor', WP360_ST_URL . 'assets/schema-editor.js', $deps, WP360_ST_VERSION, true );
		$article_default = Wp360_Seo_Toolkit_Schema::article_type( new WP_Post( (object) array( 'ID' => 0, 'post_type' => $type ) ) );
		wp_localize_script(
			'wp360-st-schema-editor',
			'wp360StSchema',
			array(
				'previewPath'    => '/' . Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/schema/',
				'metaPrefix'     => Wp360_Seo_Toolkit_Primary_Term::META,
				'taxonomies'     => $taxes,
				'pageTypes'      => self::choices( 'schema_page_type' ),
				'articleTypes'   => self::choices( 'schema_article_type' ),
				'pageDefault'    => (string) Wp360_Seo_Toolkit_Settings::get( 'schema', 'page_type' ),
				'articleDefault' => $article_default,
				'strings'        => array(
					'schema'        => __( 'Schema', '360-orbit-seo-toolkit' ),
					'pageType'      => __( 'Page type', '360-orbit-seo-toolkit' ),
					'articleType'   => __( 'Article type', '360-orbit-seo-toolkit' ),
					/* translators: %s: default type such as WebPage */
					'default'       => __( 'Default (%s)', '360-orbit-seo-toolkit' ),
					'none'          => __( 'None', '360-orbit-seo-toolkit' ),
					'faqHint'       => __( 'FAQPage needs at least one question in the block “FAQ (SEO Toolkit)”; without questions the page stays WebPage.', '360-orbit-seo-toolkit' ),
					'preview'       => __( 'Show structured data', '360-orbit-seo-toolkit' ),
					'previewNote'   => __( 'Shows the saved state. Save first to see your changes.', '360-orbit-seo-toolkit' ),
					'silent'        => __( 'SEO Toolkit outputs nothing on the website at the moment (another SEO plugin or WP360_ST_DISABLE).', '360-orbit-seo-toolkit' ),
					'richResults'   => __( 'Rich Results Test', '360-orbit-seo-toolkit' ),
					'validator'     => __( 'Schema.org validator', '360-orbit-seo-toolkit' ),
					'primary'       => __( 'Main category', '360-orbit-seo-toolkit' ),
					/* translators: %s: taxonomy name such as Category */
					'primaryFor'    => __( 'Main %s', '360-orbit-seo-toolkit' ),
					/* translators: %category% is a variable of the plugin, keep it as it is. */
					'primaryHelp'   => __( 'Used in breadcrumbs, structured data and the variable %category%. The address of the post stays the same.', '360-orbit-seo-toolkit' ),
					'firstAssigned' => __( 'First assigned', '360-orbit-seo-toolkit' ),
					'failed'        => __( 'The preview could not be loaded.', '360-orbit-seo-toolkit' ),
				),
			)
		);
	}
}
