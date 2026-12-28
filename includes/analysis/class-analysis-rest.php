<?php

/**
 * REST-Endpunkt der Analyse (SPEC-seo-toolkit-analysis.md, Abschnitt 5):
 * `POST wp360-seo-toolkit/v1/analysis`.
 *
 * - Nur mit edit_post fuer den Beitrag und „SEO-Felder bearbeiten“
 *   (Erfolgskriterium 5: sonst 403).
 * - Ohne `store`: rechnet mit den ungespeicherten Werten des Editors, speichert nichts.
 * - Mit `store`: rechnet den gespeicherten Stand mit den Pixel-Ergebnissen
 *   des Editors und schreibt die Meta-Werte (das Panel ruft das nach dem Speichern).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analysis_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	public static function register_route() {
		$px = array(
			'type' => 'string',
			'enum' => array( '', 'good', 'improve', 'problem' ),
		);
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/analysis',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'analyze' ),
				'permission_callback' => array( __CLASS__, 'can_analyze' ),
				'args'                => array(
					'post'            => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'title'           => array( 'type' => 'string' ),
					'content'         => array( 'type' => 'string' ),
					'slug'            => array( 'type' => 'string' ),
					'seo_title'       => array( 'type' => 'string' ),
					'seo_description' => array( 'type' => 'string' ),
					'keywords'        => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'keyword'  => array( 'type' => 'string' ),
								'synonyms' => array( 'type' => 'string' ),
							),
						),
					),
					'title_px'        => $px,
					'desc_px'         => $px,
					'store'           => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return bool
	 */
	public static function can_analyze( $request ) {
		$post_id = (int) $request->get_param( 'post' );

		return $post_id > 0 && current_user_can( 'edit_post', $post_id ) && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function analyze( $request ) {
		$post = get_post( (int) $request->get_param( 'post' ) );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wp360_st_no_post', __( 'The post does not exist.', '360-orbit-seo-toolkit' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $post->post_type, Wp360_Seo_Toolkit_Analysis::post_types(), true ) ) {
			return new WP_Error( 'wp360_st_analysis_off', __( 'The analysis is switched off for this content type.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		$px = array(
			'title_px' => (string) $request->get_param( 'title_px' ),
			'desc_px'  => (string) $request->get_param( 'desc_px' ),
		);
		if ( $request->get_param( 'store' ) ) {
			return rest_ensure_response( Wp360_Seo_Toolkit_Analysis::present( Wp360_Seo_Toolkit_Analysis::store( $post, $px ) ) + array( 'stored' => true ) );
		}
		$edits = $px;
		foreach ( array( 'title', 'content', 'slug', 'seo_title', 'seo_description', 'keywords' ) as $param ) {
			$value = $request->get_param( $param );
			if ( null !== $value ) {
				$edits[ $param ] = $value;
			}
		}

		return rest_ensure_response( Wp360_Seo_Toolkit_Analysis::present( Wp360_Seo_Toolkit_Analysis::run( $post, $edits ) ) );
	}
}
