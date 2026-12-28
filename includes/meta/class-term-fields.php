<?php

/**
 * SEO-Felder auf der Bearbeitungsseite von Kategorien, Schlagwoertern und
 * anderen oeffentlichen Taxonomien (SPEC-seo-toolkit-meta.md, Abschnitt 4):
 * Titel, Beschreibung, Canonical, noindex, Social-Bild.
 *
 * Nur mit `wp360_st_edit_meta` und dem Recht, den Begriff zu bearbeiten.
 * Gespeichert ueber update_term_meta(), also mit derselben Bereinigung wie
 * ueber REST. Das Robots-Feld behaelt weitere Anweisungen (z. B. aus einem
 * Import), nur noindex wird hier umgeschaltet.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Term_Fields {

	const NONCE = 'wp360_st_term_meta';

	public static function init() {
		// Nach Fields::register() (99): Taxonomien anderer Plugins sind dann angemeldet.
		add_action( 'init', array( __CLASS__, 'register' ), 100 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Haken je oeffentlicher Taxonomie. */
	public static function register() {
		foreach ( get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		) as $taxonomy ) {
			add_action( "{$taxonomy}_edit_form_fields", array( __CLASS__, 'render' ), 20, 2 );
			add_action( "edited_{$taxonomy}", array( __CLASS__, 'save' ), 10, 1 );
		}
	}

	/** @param string $hook_suffix Bildschirm. */
	public static function enqueue( $hook_suffix ) {
		if ( 'term.php' === $hook_suffix && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) ) {
			Wp360_Seo_Toolkit_Classic_Metabox::enqueue_assets( false );
		}
	}

	/**
	 * Robots-Feld mit umgeschaltetem noindex; uebrige Anweisungen bleiben. Reine Logik.
	 *
	 * @param mixed $current Gespeicherter Wert.
	 * @param bool  $noindex noindex angehakt.
	 * @return array
	 */
	public static function robots_with_noindex( $current, $noindex ) {
		$robots            = Wp360_Seo_Toolkit_Robots::sanitize_field( $current );
		$robots['noindex'] = (bool) $noindex;

		return $robots;
	}

	/**
	 * @param WP_Term $term     Begriff.
	 * @param string  $taxonomy Taxonomie.
	 */
	public static function render( $term, $taxonomy ) {
		if ( ! $term instanceof WP_Term || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! current_user_can( 'edit_term', $term->term_id ) ) {
			return;
		}
		$get      = static function ( $name ) use ( $term ) {
			return get_term_meta( $term->term_id, Wp360_Seo_Toolkit_Fields::PREFIX . $name, true );
		};
		$template = Wp360_Seo_Toolkit_Meta::template( 'tax:' . $taxonomy );
		$context  = Wp360_Seo_Toolkit_Variables_Context::for_term( $term );
		$robots   = Wp360_Seo_Toolkit_Robots::sanitize_field( $get( 'robots' ) );
		$link     = get_term_link( $term );
		?>
		<tr class="wp360-st-term-heading">
			<th scope="row" colspan="2"><h2><?php esc_html_e( 'SEO', '360-orbit-seo-toolkit' ); ?></h2><?php wp_nonce_field( self::NONCE, self::NONCE ); ?></th>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wp360-st-term-title"><?php esc_html_e( 'SEO title', '360-orbit-seo-toolkit' ); ?></label></th>
			<td>
				<input type="text" id="wp360-st-term-title" name="wp360_st[title]" value="<?php echo esc_attr( (string) $get( 'title' ) ); ?>" placeholder="<?php echo esc_attr( Wp360_Seo_Toolkit_Meta_Resolver::title( $template['title'], $context ) ); ?>" data-wp360-st-input="title">
				<p class="description"><?php esc_html_e( 'Empty uses the template from “Titles & Meta”. Shown in grey.', '360-orbit-seo-toolkit' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wp360-st-term-description"><?php esc_html_e( 'Meta description', '360-orbit-seo-toolkit' ); ?></label></th>
			<td>
				<textarea id="wp360-st-term-description" name="wp360_st[description]" rows="3" placeholder="<?php echo esc_attr( Wp360_Seo_Toolkit_Meta_Resolver::description( $template['description'], $context ) ); ?>" data-wp360-st-input="description"><?php echo esc_textarea( (string) $get( 'description' ) ); ?></textarea>
				<?php Wp360_Seo_Toolkit_Classic_Metabox::variables(); ?>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wp360-st-term-canonical"><?php esc_html_e( 'Canonical URL', '360-orbit-seo-toolkit' ); ?></label></th>
			<td>
				<input type="url" id="wp360-st-term-canonical" name="wp360_st[canonical]" value="<?php echo esc_attr( (string) $get( 'canonical' ) ); ?>" placeholder="<?php echo esc_attr( is_string( $link ) ? $link : '' ); ?>">
				<p class="description"><?php esc_html_e( 'Empty points to this page itself. Only set it if the content is mainly found at another address.', '360-orbit-seo-toolkit' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Search engines', '360-orbit-seo-toolkit' ); ?></th>
			<td>
				<label><input type="checkbox" name="wp360_st[noindex]" value="1"<?php checked( ! empty( $robots['noindex'] ) ); ?>> <?php esc_html_e( 'Keep out of search results (noindex)', '360-orbit-seo-toolkit' ); ?></label>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Image for social networks', '360-orbit-seo-toolkit' ); ?></th>
			<td>
				<?php Wp360_Seo_Toolkit_Classic_Metabox::image_field( 'og_image', __( 'Image for social networks', '360-orbit-seo-toolkit' ), (int) $get( 'og_image' ), __( 'Without an image the default image from “Titles & Meta” is used.', '360-orbit-seo-toolkit' ) ); ?>
			</td>
		</tr>
		<?php
	}

	/** @param int $term_id Begriff. */
	public static function save( $term_id ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST['wp360_st'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$input = Wp360_Seo_Toolkit_Settings::clean_input( wp_unslash( $_POST['wp360_st'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		foreach ( array( 'title', 'description', 'canonical' ) as $name ) {
			update_term_meta( $term_id, Wp360_Seo_Toolkit_Fields::PREFIX . $name, isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '' );
		}
		update_term_meta( $term_id, Wp360_Seo_Toolkit_Fields::PREFIX . 'og_image', isset( $input['og_image'] ) && is_numeric( $input['og_image'] ) ? (int) $input['og_image'] : 0 );
		$key = Wp360_Seo_Toolkit_Fields::PREFIX . 'robots';
		update_term_meta( $term_id, $key, self::robots_with_noindex( get_term_meta( $term_id, $key, true ), ! empty( $input['noindex'] ) ) );
	}
}
