<?php

/**
 * Hinweis beim Papierkorb (SPEC-seo-toolkit-redirects.md, Abschnitt 2):
 * Wird etwas Veroeffentlichtes in den Papierkorb gelegt, zeigt die Liste
 * danach einen Hinweis mit „Weiterleitung anlegen“, „Als geloescht melden
 * (410)“ und „Nichts tun“. Nichts geschieht automatisch.
 *
 * Dazu die REST-Endpunkte fuer die Snackbar im Block-Editor nach einer
 * Adressaenderung (Slug_Watcher) mit „Rueckgaengig“.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Trash_Notice {

	const OPTION = 'wp360_st_trashed_';

	const GONE = 'wp360_st_trash_gone';

	public static function init() {
		add_action( 'wp_trash_post', array( __CLASS__, 'remember' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'admin_post_' . self::GONE, array( __CLASS__, 'handle_gone' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Gemerkte Inhalte (ein fehlender Transient ergibt eine leere Liste, nicht array( false )).
	 *
	 * @param string $key Transient.
	 * @return array<int, array{title: string, path: string}>
	 */
	private static function items( $key ) {
		$items = get_transient( $key );

		return is_array( $items ) ? array_filter( $items, 'is_array' ) : array();
	}

	/**
	 * Vor dem Papierkorb: Adresse eines veroeffentlichten Inhalts merken.
	 *
	 * @param int $post_id Beitrag.
	 */
	public static function remember( $post_id ) {
		$post = get_post( (int) $post_id );
		$type = $post instanceof WP_Post ? get_post_type_object( $post->post_type ) : null;
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! $type || ! $type->public || 'attachment' === $post->post_type ) {
			return;
		}
		$key   = self::OPTION . get_current_user_id();
		$items = self::items( $key );
		$items[ (int) $post_id ] = array(
			'title' => get_the_title( $post ),
			'path'  => Wp360_Seo_Toolkit_Redirect_Matcher::normalize( (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH ), (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ),
		);
		set_transient( $key, array_slice( $items, -20, null, true ), HOUR_IN_SECONDS );
	}

	/** Hinweis in der Liste nach dem Papierkorb. */
	public static function render() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return;
		}
		$key = self::OPTION . get_current_user_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige; „Nichts tun“ verwirft den Merker.
		if ( isset( $_GET['wp360_st_trash_dismiss'] ) ) {
			delete_transient( $key );
			return;
		}
		$items = self::items( $key );
		if ( ! $items ) {
			return;
		}
		echo '<div class="notice notice-info wp360-st-trash-notice"><p><strong>' . esc_html__( 'The address of the deleted content is now empty.', '360-orbit-seo-toolkit' ) . '</strong> ' . esc_html__( 'Search engines and links still point to it. What should happen there?', '360-orbit-seo-toolkit' ) . '</p><ul>';
		foreach ( $items as $id => $item ) {
			$redirect = add_query_arg( 'source', rawurlencode( (string) $item['path'] ), Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' ) );
			$gone     = wp_nonce_url( add_query_arg( array( 'action' => self::GONE, 'post' => (int) $id ), admin_url( 'admin-post.php' ) ), self::GONE . (int) $id );
			echo '<li><code>' . esc_html( (string) $item['path'] ) . '</code> (' . esc_html( (string) $item['title'] ) . '): ';
			echo '<a href="' . esc_url( $redirect ) . '">' . esc_html__( 'Create a redirect', '360-orbit-seo-toolkit' ) . '</a> · ';
			echo '<a href="' . esc_url( $gone ) . '">' . esc_html__( 'Report as deleted (410)', '360-orbit-seo-toolkit' ) . '</a></li>';
		}
		echo '</ul><p><a href="' . esc_url( add_query_arg( 'wp360_st_trash_dismiss', 1 ) ) . '">' . esc_html__( 'Do nothing', '360-orbit-seo-toolkit' ) . '</a></p></div>';
	}

	/** „Als geloescht melden“: Regel 410 fuer die gemerkte Adresse. */
	public static function handle_gone() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), 403 );
		}
		check_admin_referer( self::GONE . $id );
		$key   = self::OPTION . get_current_user_id();
		$items = self::items( $key );
		if ( isset( $items[ $id ] ) ) {
			$path = (string) $items[ $id ]['path'];
			Wp360_Seo_Toolkit_Redirect_Store::save(
				array(
					'source'         => $path,
					'source_hash'    => Wp360_Seo_Toolkit_Redirect_Matcher::key( $path ),
					'match_type'     => 'exact',
					'case_sensitive' => 0,
					'target_type'    => 'none',
					'target'         => '',
					'status_code'    => 410,
					'keep_query'     => 0,
					'enabled'        => 1,
					'origin'         => 'trash',
					'note'           => (string) $items[ $id ]['title'],
				)
			);
			unset( $items[ $id ] );
			set_transient( $key, $items, HOUR_IN_SECONDS );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php' ) );
		exit;
	}

	public static function routes() {
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/slug-notice/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( $request ) {
					$notice = Wp360_Seo_Toolkit_Slug_Watcher::take_notice( (int) $request['id'] );
					return rest_ensure_response( $notice ? $notice + array( 'can_undo' => current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) : null );
				},
				'permission_callback' => static function ( $request ) {
					return current_user_can( 'edit_post', (int) $request['id'] );
				},
			)
		);
		register_rest_route(
			Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
			'/redirects/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => static function ( $request ) {
					$rule = Wp360_Seo_Toolkit_Redirect_Store::get( (int) $request['id'] );
					if ( ! $rule || 'slug' !== $rule['origin'] ) {
						return new WP_Error( 'wp360_st_not_found', __( 'Redirect not found.', '360-orbit-seo-toolkit' ), array( 'status' => 404 ) );
					}
					Wp360_Seo_Toolkit_Redirect_Store::delete( array( (int) $request['id'] ) );
					return rest_ensure_response( array( 'deleted' => true ) );
				},
				'permission_callback' => static function () {
					return current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE );
				},
			)
		);
	}

	/** Snackbar nach Adressaenderung im Block-Editor. */
	public static function enqueue() {
		if ( ! Wp360_Seo_Toolkit_Slug_Watcher::enabled() ) {
			return;
		}
		wp_enqueue_script( 'wp360-st-slug-notice', WP360_ST_URL . 'assets/slug-notice.js', array( 'wp-data', 'wp-api-fetch', 'wp-notices', 'wp-editor' ), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-slug-notice',
			'wp360StSlugNotice',
			array(
				'path'    => '/' . Wp360_Seo_Toolkit_Editor::REST_NAMESPACE,
				'strings' => array(
					/* translators: %s: old address */
					'created'  => __( 'Redirect from %s created.', '360-orbit-seo-toolkit' ),
					/* translators: 1: old address, 2: number of further redirects for sub pages */
					'children' => __( 'Redirect from %1$s and %2$d sub pages created.', '360-orbit-seo-toolkit' ),
					'overflow' => __( 'More than 50 sub pages: create the remaining redirects by hand.', '360-orbit-seo-toolkit' ),
					'undo'     => __( 'Undo', '360-orbit-seo-toolkit' ),
					'undone'   => __( 'Redirect removed.', '360-orbit-seo-toolkit' ),
				),
			)
		);
	}
}
