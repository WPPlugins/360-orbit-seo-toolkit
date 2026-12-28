<?php

/**
 * Analyse im klassischen Editor (SPEC-seo-toolkit-analysis.md, Abschnitt 7;
 * T28a): Reiter „Analyse“ in der Metabox „SEO“ (Haken aus
 * Wp360_Seo_Toolkit_Classic_Metabox), Keywords mit Synonymen, Ampeln und
 * Pruefungen live ueber denselben REST-Endpunkt wie der Block-Editor
 * (assets/classic-analysis.js), „Im Text zeigen“ in TinyMCE und im Textmodus.
 *
 * - Pixel-Pruefungen gibt es hier nicht (misst nur der Block-Editor, Spec).
 * - Keywords werden mit dem Beitrag gespeichert (save_post, eigene Nonce);
 *   die Analyse danach rechnet wp_after_insert_post (Wp360_Seo_Toolkit_Analysis).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analysis_Classic {

	const NONCE = 'wp360_st_classic_analysis';

	const INPUT = 'wp360_st_analysis';

	public static function init() {
		add_filter( 'wp360_st_classic_tabs', array( __CLASS__, 'tab' ), 10, 2 );
		add_action( 'wp360_st_classic_panels', array( __CLASS__, 'render' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/**
	 * @param WP_Post|null $post Beitrag.
	 * @return bool Analyse fuer diesen Beitrag und Benutzer.
	 */
	private static function applies( $post ) {
		return $post instanceof WP_Post && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) && in_array( $post->post_type, Wp360_Seo_Toolkit_Analysis::post_types(), true );
	}

	/**
	 * Keywords aus dem Formular. Reine Logik.
	 *
	 * @param mixed $input Formularwerte (Liste aus keyword, synonyms).
	 * @return array<int, array{keyword: string, synonyms: string}>
	 */
	public static function keywords_from_input( $input ) {
		$rows = array();
		foreach ( is_array( $input ) ? $input : array() as $row ) {
			if ( is_array( $row ) ) {
				$rows[] = array(
					'keyword'  => is_scalar( $row['keyword'] ?? null ) ? (string) $row['keyword'] : '',
					'synonyms' => is_scalar( $row['synonyms'] ?? null ) ? (string) $row['synonyms'] : '',
				);
			}
		}

		return Wp360_Seo_Toolkit_Analysis::clean_keywords( $rows );
	}

	/**
	 * @param array   $tabs Reiter.
	 * @param WP_Post $post Beitrag.
	 * @return array
	 */
	public static function tab( $tabs, $post ) {
		if ( self::applies( $post ) ) {
			$tabs['analysis'] = __( 'Analysis', '360-orbit-seo-toolkit' );
		}

		return $tabs;
	}

	/** @param WP_Post $post Beitrag. */
	public static function render( $post ) {
		if ( ! self::applies( $post ) ) {
			return;
		}
		$keywords = Wp360_Seo_Toolkit_Analysis::stored_keywords( $post->ID );
		$rows     = $keywords ? $keywords : array(
			array(
				'keyword'  => '',
				'synonyms' => '',
			),
		);
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div class="wp360-st-classic__panel" role="tabpanel" id="wp360-st-panel-analysis" aria-labelledby="wp360-st-tab-analysis" data-wp360-st-panel="analysis" data-wp360-st-own-panel data-wp360-st-analysis>
			<h3 class="wp360-st-classic__heading"><?php esc_html_e( 'Analysis', '360-orbit-seo-toolkit' ); ?></h3>
			<div class="wp360-st-classic-keywords" data-wp360-st-keywords>
				<?php foreach ( $rows as $index => $row ) : ?>
					<?php self::keyword_row( $index, $row ); ?>
				<?php endforeach; ?>
			</div>
			<template data-wp360-st-keyword-template><?php self::keyword_row( '__i__', array( 'keyword' => '', 'synonyms' => '' ) ); ?></template>
			<p><button type="button" class="button" data-wp360-st-keyword-add hidden><?php esc_html_e( 'Add keyword', '360-orbit-seo-toolkit' ); ?></button></p>
			<div class="wp360-st-classic-analysis" data-wp360-st-analysis-result aria-live="polite">
				<p class="description"><?php esc_html_e( 'The analysis runs while you write (needs JavaScript). Without JavaScript, the lights appear in the list of posts after saving.', '360-orbit-seo-toolkit' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Eine Zeile Keyword mit Synonymen.
	 *
	 * @param int|string $index Nummer ('__i__' in der Vorlage).
	 * @param array      $row   keyword, synonyms.
	 */
	private static function keyword_row( $index, array $row ) {
		$first = 0 === $index;
		$id    = 'wp360-st-kw-' . $index;
		$name  = self::INPUT . '[keywords][' . $index . ']';
		?>
		<div class="wp360-st-classic-keyword" data-wp360-st-keyword>
			<p class="wp360-st-classic__field">
				<label for="<?php echo esc_attr( $id ); ?>" data-wp360-st-keyword-label><?php echo esc_html( $first ? __( 'Main keyword', '360-orbit-seo-toolkit' ) : __( 'Keyword', '360-orbit-seo-toolkit' ) ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name . '[keyword]' ); ?>" value="<?php echo esc_attr( (string) $row['keyword'] ); ?>" maxlength="100" data-wp360-st-keyword-field="keyword">
				<?php if ( $first ) : ?>
					<span class="description"><?php esc_html_e( 'The term people search for to find this page.', '360-orbit-seo-toolkit' ); ?></span>
				<?php endif; ?>
			</p>
			<p class="wp360-st-classic__field">
				<label for="<?php echo esc_attr( $id . '-syn' ); ?>"><?php esc_html_e( 'Synonyms', '360-orbit-seo-toolkit' ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id . '-syn' ); ?>" name="<?php echo esc_attr( $name . '[synonyms]' ); ?>" value="<?php echo esc_attr( (string) $row['synonyms'] ); ?>" data-wp360-st-keyword-field="synonyms">
				<?php if ( $first ) : ?>
					<span class="description"><?php esc_html_e( 'Separated by commas; they count like the keyword.', '360-orbit-seo-toolkit' ); ?></span>
				<?php endif; ?>
			</p>
			<p><button type="button" class="button-link button-link-delete" data-wp360-st-keyword-remove hidden><?php esc_html_e( 'Remove', '360-orbit-seo-toolkit' ); ?></button></p>
		</div>
		<?php
	}

	/**
	 * Keywords mit dem Beitrag speichern (Bereinigung durch die Meta-Anmeldung).
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! self::applies( $post ) ) {
			return;
		}
		$input    = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST[ self::INPUT ]['keywords'] ) ? wp_unslash( $_POST[ self::INPUT ]['keywords'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		$keywords = self::keywords_from_input( $input );
		if ( $keywords ) {
			update_post_meta( $post_id, Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Analysis::KEYWORDS, $keywords );
		} else {
			delete_post_meta( $post_id, Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Analysis::KEYWORDS );
		}
	}

	/** @param string $hook_suffix Bildschirm. */
	public static function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! in_array( (string) $screen->post_type, Wp360_Seo_Toolkit_Analysis::post_types(), true ) ) {
			return;
		}
		wp_enqueue_style( 'wp360-st-meta', WP360_ST_URL . 'assets/meta.css', array(), WP360_ST_VERSION );
		wp_enqueue_script( 'wp360-st-analysis-locate', WP360_ST_URL . 'assets/analysis-locate.js', array(), WP360_ST_VERSION, true );
		wp_enqueue_script( 'wp360-st-classic-analysis', WP360_ST_URL . 'assets/classic-analysis.js', array( 'wp360-st-analysis-locate' ), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-classic-analysis',
			'wp360StClassicAnalysis',
			array(
				'restUrl'   => esc_url_raw( rest_url( Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/analysis' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'strings'   => Wp360_Seo_Toolkit_Analysis::strings(),
			)
		);
	}
}
