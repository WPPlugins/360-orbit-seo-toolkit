<?php

/**
 * REST-Routen des Moduls `ai` (SPEC-seo-toolkit-ai.md, Abschnitte 3, 5 und 8).
 *
 * - POST `ai/suggest`: Vorschlaege fuer ein Feld eines Beitrags (Titel,
 *   Beschreibung, Social-Texte) oder den Alt-Text eines Bildes. Nimmt den
 *   aktuellen, auch ungespeicherten Inhalt aus dem Editor. Speichert nichts.
 * - POST `ai/test`: Verbindung ueber den AI Client von WordPress pruefen.
 *
 * Nur auf Klick; Recht `wp360_st_use_ai` plus `edit_post` bzw. `upload_files`.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ai_Rest {

	/** Bildtypen fuer Alt-Texte. */
	const IMAGE_TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );

	/** Hoechstens so gross darf die gesendete Bilddatei sein (Bytes). */
	const MAX_IMAGE_BYTES = 5242880;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/ai/suggest',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'suggest' ),
				'permission_callback' => array( __CLASS__, 'can_suggest' ),
				'args'                => array(
					'field'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( Wp360_Seo_Toolkit_Ai_Prompt::FIELDS ),
					),
					'post'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'title'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'content' => array(
						'type'    => 'string',
						'default' => '',
					),
					'keyword' => array(
						'type'    => 'string',
						'default' => '',
					),
					'confirm' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/ai/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => static function () {
					return current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE );
				},
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return bool|WP_Error
	 */
	public static function can_suggest( $request ) {
		if ( ! Wp360_Seo_Toolkit_Ai::user_can() ) {
			return new WP_Error( 'rest_forbidden', __( 'You may not use AI suggestions.', '360-orbit-seo-toolkit' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$id = (int) $request->get_param( 'post' );
		if ( 'alt' === $request->get_param( 'field' ) ) {
			return $id > 0 && current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $id );
		}

		return $id > 0 && current_user_can( 'edit_post', $id ) && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function suggest( $request ) {
		if ( ! Wp360_Seo_Toolkit_Ai_Client::supported() ) {
			return new WP_Error( 'wp360_st_ai_unsupported', __( 'AI suggestions need WordPress 7.0 or later.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		if ( ! Wp360_Seo_Toolkit_Ai::ready() ) {
			return new WP_Error( 'wp360_st_ai_off', __( 'AI suggestions are switched off or no AI provider is connected under Settings → Connectors.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		$field = (string) $request->get_param( 'field' );
		$post  = get_post( (int) $request->get_param( 'post' ) );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'wp360_st_ai_post', __( 'The post does not exist.', '360-orbit-seo-toolkit' ), array( 'status' => 404 ) );
		}

		$ctx = 'alt' === $field ? self::image_context( $post, (string) $request->get_param( 'title' ) ) : self::post_context( $post, $request );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		$protected = 'alt' !== $field && ( 'private' === $post->post_status || '' !== (string) $post->post_password );
		if ( $protected && ! $request->get_param( 'confirm' ) ) {
			return new WP_Error( 'wp360_st_ai_confirm', __( 'This post is private or password protected. Its content will be sent to your AI provider. Continue?', '360-orbit-seo-toolkit' ), array( 'status' => 409 ) );
		}

		$hourly = true;
		$wait = $hourly ? Wp360_Seo_Toolkit_Ai::consume( get_current_user_id() ) : 0;
		if ( $wait > 0 ) {
			/* translators: %s: number of minutes */
			return new WP_Error( 'wp360_st_ai_limit', sprintf( _n( 'You have reached the hourly limit for AI suggestions. Try again in %s minute.', 'You have reached the hourly limit for AI suggestions. Try again in %s minutes.', (int) ceil( $wait / 60 ), '360-orbit-seo-toolkit' ), number_format_i18n( (int) ceil( $wait / 60 ) ) ), array( 'status' => 429 ) );
		}

		$prompt = Wp360_Seo_Toolkit_Ai_Prompt::build( $field, $ctx );
		$result = Wp360_Seo_Toolkit_Ai_Client::suggest( $prompt );
		Wp360_Seo_Toolkit_Ai::record( ! is_wp_error( $result ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 502 ) );
			return $result;
		}

		return rest_ensure_response(
			array(
				'field'       => $field,
				'suggestions' => $result,
				'max'         => Wp360_Seo_Toolkit_Ai_Prompt::FIELDS[ $field ]['max'],
			)
		);
	}

	/**
	 * Verbindung pruefen (Mini-Anfrage ueber den AI Client; zaehlt nicht zur Stundengrenze).
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test() {
		if ( ! Wp360_Seo_Toolkit_Ai_Client::supported() ) {
			return new WP_Error( 'wp360_st_ai_unsupported', __( 'AI suggestions need WordPress 7.0 or later.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		if ( array() === Wp360_Seo_Toolkit_Ai_Client::connected() ) {
			return new WP_Error( 'wp360_st_ai_off', __( 'No AI provider is connected under Settings → Connectors.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		$prompt = Wp360_Seo_Toolkit_Ai_Prompt::build(
			'title',
			array(
				'title'   => 'Connection test',
				'content' => 'This is a short connection test of a WordPress SEO plugin. Suggest titles for a page about testing a connection.',
				'locale'  => get_locale(),
				'site'    => get_bloginfo( 'name' ),
			)
		);
		$result = Wp360_Seo_Toolkit_Ai_Client::suggest( $prompt );
		Wp360_Seo_Toolkit_Ai::record( ! is_wp_error( $result ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 502 ) );
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'        => true,
				'providers' => Wp360_Seo_Toolkit_Ai_Client::connected(),
				'sample'    => $result[0],
			)
		);
	}

	/**
	 * Kontext eines Beitrags: aktueller Titel, Inhalt (auch ungespeichert), Keyword, Sprache.
	 *
	 * @param WP_Post         $post    Beitrag.
	 * @param WP_REST_Request $request Anfrage.
	 * @return array
	 */
	private static function post_context( WP_Post $post, $request ) {
		$title   = trim( (string) $request->get_param( 'title' ) );
		$content = (string) $request->get_param( 'content' );
		$keyword = trim( sanitize_text_field( (string) $request->get_param( 'keyword' ) ) );
		if ( '' === $keyword && class_exists( 'Wp360_Seo_Toolkit_Analysis' ) ) {
			$stored  = Wp360_Seo_Toolkit_Analysis::stored_keywords( $post->ID );
			$keyword = $stored ? (string) $stored[0]['keyword'] : '';
		}
		$html = class_exists( 'Wp360_Seo_Toolkit_Analysis' )
			? Wp360_Seo_Toolkit_Analysis::render_content( $post, '' !== trim( $content ) ? $content : null )
			: do_blocks( '' !== trim( $content ) ? $content : (string) $post->post_content );
		$type = get_post_type_object( $post->post_type );

		return array(
			'title'     => sanitize_text_field( '' !== $title ? $title : (string) $post->post_title ),
			'content'   => Wp360_Seo_Toolkit_Ai_Prompt::plain( $html ),
			'keyword'   => $keyword,
			'site'      => get_bloginfo( 'name' ),
			'locale'    => self::locale( $post->ID ),
			'post_type' => $type ? (string) $type->labels->singular_name : '',
		);
	}

	/**
	 * Kontext eines Bildes: Datei als Base64 aus der lokalen Datei (Groesse `large`), Dateiname, Seite.
	 *
	 * @param WP_Post $attachment Anhang.
	 * @param string  $page_title Titel des Beitrags, in dem das Bild steht (optional).
	 * @return array|WP_Error
	 */
	private static function image_context( WP_Post $attachment, $page_title ) {
		if ( 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment ) ) {
			return new WP_Error( 'wp360_st_ai_image', __( 'This file is not an image.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		$file = self::image_file( $attachment->ID );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei der Mediathek.
		$data = file_get_contents( $file['path'] );
		if ( false === $data ) {
			return new WP_Error( 'wp360_st_ai_image', __( 'The image file could not be read.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}

		return array(
			'title'    => sanitize_text_field( $page_title ),
			'filename' => wp_basename( (string) get_attached_file( $attachment->ID ) ),
			'site'     => get_bloginfo( 'name' ),
			'locale'   => self::locale( $attachment->ID ),
			'image'    => array(
				'mime' => $file['mime'],
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Bild fuer die KI-Schnittstelle.
				'data' => base64_encode( $data ),
			),
		);
	}

	/**
	 * Lokale Bilddatei in der Groesse `large`, sonst das Original.
	 *
	 * @param int $id Anhang.
	 * @return array{path: string, mime: string}|WP_Error
	 */
	public static function image_file( $id ) {
		$original = (string) get_attached_file( $id );
		$meta     = wp_get_attachment_metadata( $id );
		$path     = $original;
		$mime     = (string) get_post_mime_type( $id );
		if ( is_array( $meta ) && ! empty( $meta['sizes']['large']['file'] ) ) {
			$large = path_join( dirname( $original ), (string) $meta['sizes']['large']['file'] );
			if ( is_readable( $large ) ) {
				$path = $large;
				$mime = (string) ( $meta['sizes']['large']['mime-type'] ?? $mime );
			}
		}
		if ( '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'wp360_st_ai_image', __( 'The image file is not stored on this server (for example because it was moved to cloud storage).', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( $mime, self::IMAGE_TYPES, true ) ) {
			return new WP_Error( 'wp360_st_ai_image', __( 'Only JPEG, PNG, WebP and GIF images can be described.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}
		if ( (int) filesize( $path ) > self::MAX_IMAGE_BYTES ) {
			return new WP_Error( 'wp360_st_ai_image', __( 'The image is larger than 5 MB.', '360-orbit-seo-toolkit' ), array( 'status' => 400 ) );
		}

		return array(
			'path' => $path,
			'mime' => $mime,
		);
	}

	/**
	 * Sprache eines Beitrags (Polylang, WPML, sonst Website).
	 *
	 * @param int $id Beitrag.
	 * @return string Locale.
	 */
	private static function locale( $id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$locale = pll_get_post_language( $id, 'locale' );
			if ( is_string( $locale ) && '' !== $locale ) {
				return $locale;
			}
		}
		$wpml = apply_filters( 'wpml_post_language_details', null, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Haken von WPML.
		if ( is_array( $wpml ) && ! empty( $wpml['locale'] ) ) {
			return (string) $wpml['locale'];
		}

		return get_locale();
	}
}
