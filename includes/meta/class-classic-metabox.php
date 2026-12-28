<?php

/**
 * Metabox „SEO“ im klassischen Editor (SPEC-seo-toolkit-meta.md, Abschnitt 4).
 *
 * Dieselben Felder wie die Seitenleiste im Block-Editor, gespeichert ueber
 * update_post_meta(): Bereinigung und „leer wird geloescht“ laufen dadurch
 * durch dieselbe Anmeldung (Wp360_Seo_Toolkit_Fields) wie ueber REST.
 * `__back_compat_meta_box` blendet die Box im Block-Editor aus.
 *
 * Vorschau beim Laden aus PHP (Wp360_Seo_Toolkit_Editor::preview_data()),
 * danach live ueber denselben REST-Endpunkt wie die Seitenleiste
 * (assets/classic-meta.js, meldet jede Vorschau als Ereignis
 * `wp360st:classic-preview`).
 *
 * Andere Module haengen eigene Reiter an: Filter `wp360_st_classic_tabs`
 * (Kennung => Beschriftung) und Aktion `wp360_st_classic_panels` (Bereich mit
 * data-wp360-st-panel="Kennung"), z. B. die Analyse.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Classic_Metabox {

	const NONCE = 'wp360_st_classic_meta';

	const INPUT = 'wp360_st';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Robots-Feld aus dem Formular (Haken und Zahlen); bereinigt erst Fields.
	 *
	 * @param mixed $input Formularwerte.
	 * @return array
	 */
	public static function robots_from_input( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( Wp360_Seo_Toolkit_Robots::FLAGS as $flag ) {
			$out[ $flag ] = ! empty( $input[ $flag ] );
		}
		foreach ( array( 'max_snippet', 'max_video_preview' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ? (int) $input[ $key ] : -1;
		}
		$out['max_image_preview'] = isset( $input['max_image_preview'] ) && is_string( $input['max_image_preview'] ) ? $input['max_image_preview'] : '';

		return $out;
	}

	/**
	 * Werte fuer update_post_meta() aus dem Formular, je Feld ohne Praefix.
	 * Fehlende Textfelder gelten als leer (= Vorlage, wird geloescht).
	 *
	 * @param mixed $input Formularwerte (bereits ohne Slashes).
	 * @return array<string, mixed>
	 */
	public static function values_from_input( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( Wp360_Seo_Toolkit_Fields::POST_FIELDS as $name => $kind ) {
			if ( 'robots' === $kind ) {
				$out[ $name ] = self::robots_from_input( $input['robots'] ?? array() );
			} elseif ( 'flag' === $kind ) {
				$out[ $name ] = empty( $input[ $name ] ) ? 0 : 1;
			} elseif ( 'image' === $kind ) {
				$out[ $name ] = isset( $input[ $name ] ) && is_numeric( $input[ $name ] ) ? (int) $input[ $name ] : 0;
			} else {
				$out[ $name ] = isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '';
			}
		}

		return $out;
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * @param string  $post_type Inhaltstyp.
	 * @param WP_Post $post      Beitrag.
	 */
	public static function add( $post_type, $post = null ) {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! in_array( $post_type, Wp360_Seo_Toolkit_Editor::post_types( false ), true ) ) {
			return;
		}
		add_meta_box(
			'wp360-st-seo',
			__( 'SEO', '360-orbit-seo-toolkit' ),
			array( __CLASS__, 'render' ),
			$post_type,
			'normal',
			'high',
			array( '__back_compat_meta_box' => true )
		);
	}

	/** @param string $hook_suffix Bildschirm. */
	public static function enqueue( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) || ! in_array( (string) $screen->post_type, Wp360_Seo_Toolkit_Editor::post_types( false ), true ) ) {
			return;
		}
		self::enqueue_assets( true );
	}

	/**
	 * Gemeinsame Skripte fuer Metabox, Term- und Profilfelder.
	 *
	 * @param bool $preview Mit Vorschau (nur Metabox).
	 */
	public static function enqueue_assets( $preview ) {
		wp_enqueue_media();
		wp_enqueue_style( 'wp360-st-meta', WP360_ST_URL . 'assets/meta.css', array(), WP360_ST_VERSION );
		wp_enqueue_script( 'wp360-st-meta-preview', WP360_ST_URL . 'assets/meta-preview.js', array(), WP360_ST_VERSION, true );
		wp_enqueue_script( 'wp360-st-classic-meta', WP360_ST_URL . 'assets/classic-meta.js', array( 'wp360-st-meta-preview' ), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-classic-meta',
			'wp360StClassic',
			array(
				'preview'  => $preview,
				'restUrl'  => esc_url_raw( rest_url( Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/preview' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'limits'   => array(
					'title'             => 580,
					'description'       => 920,
					'descriptionMobile' => 680,
				),
				'strings'  => array(
					/* translators: 1: measured width in pixels, 2: guide value in pixels */
					'width'         => __( '%1$d of about %2$d px', '360-orbit-seo-toolkit' ),
					'tooLong'       => __( 'Probably cut off in search results.', '360-orbit-seo-toolkit' ),
					'noDescription' => __( 'No description: search engines pick a passage from the text.', '360-orbit-seo-toolkit' ),
					'previewFailed' => __( 'The preview could not be loaded.', '360-orbit-seo-toolkit' ),
					'seoTitle'      => __( 'SEO title', '360-orbit-seo-toolkit' ),
					'description'   => __( 'Meta description', '360-orbit-seo-toolkit' ),
					'chooseImage'   => __( 'Choose image', '360-orbit-seo-toolkit' ),
					'useImage'      => __( 'Use image', '360-orbit-seo-toolkit' ),
					'noImage'       => __( 'No image', '360-orbit-seo-toolkit' ),
				),
			)
		);
	}

	/** @param WP_Post $post Beitrag. */
	public static function render( $post ) {
		$values = array();
		foreach ( array_keys( Wp360_Seo_Toolkit_Fields::POST_FIELDS ) as $name ) {
			$values[ $name ] = get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . $name, true );
		}
		$robots  = Wp360_Seo_Toolkit_Robots::sanitize_field( $values['robots'] );
		$preview = Wp360_Seo_Toolkit_Editor::preview_data( $post, array(), $values );
		$url     = (string) get_permalink( $post );
		$own_x   = '' !== (string) $values['x_title'] || '' !== (string) $values['x_description'] || (int) $values['x_image'] > 0;

		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div class="wp360-st-classic" data-wp360-st-classic data-post="<?php echo esc_attr( (string) $post->ID ); ?>" data-url="<?php echo esc_attr( $url ); ?>">
			<div class="wp360-st-classic__tabs" role="tablist" hidden>
				<?php
				$tabs = array(
					'general'  => __( 'General', '360-orbit-seo-toolkit' ),
					'social'   => __( 'Social', '360-orbit-seo-toolkit' ),
					'advanced' => __( 'Advanced', '360-orbit-seo-toolkit' ),
				);
				/**
				 * Weitere Reiter der Metabox „SEO“ (Kennung => Beschriftung).
				 *
				 * @param array   $tabs Reiter.
				 * @param WP_Post $post Beitrag.
				 */
				$tabs = (array) apply_filters( 'wp360_st_classic_tabs', $tabs, $post );
				foreach ( $tabs as $tab => $label ) {
					printf( '<button type="button" class="button-link" role="tab" id="wp360-st-tab-%1$s" aria-controls="wp360-st-panel-%1$s" data-wp360-st-tab="%1$s">%2$s</button>', esc_attr( $tab ), esc_html( $label ) );
				}
				?>
			</div>

			<div class="wp360-st-classic__panel" role="tabpanel" id="wp360-st-panel-general" aria-labelledby="wp360-st-tab-general" data-wp360-st-panel="general">
				<h3 class="wp360-st-classic__heading"><?php esc_html_e( 'General', '360-orbit-seo-toolkit' ); ?></h3>
				<?php self::variables(); ?>
				<?php self::text( 'title', __( 'SEO title', '360-orbit-seo-toolkit' ), $values['title'], $preview['template_title'], array( 'data-wp360-st-placeholder' => 'template_title' ) ); ?>
				<?php self::text( 'description', __( 'Meta description', '360-orbit-seo-toolkit' ), $values['description'], $preview['template_description'], array( 'data-wp360-st-placeholder' => 'template_description' ), true, __( 'Empty uses the template from “Titles & Meta”. Shown in grey.', '360-orbit-seo-toolkit' ) ); ?>
				<?php self::snippet( $preview, $url, $values ); ?>
			</div>

			<div class="wp360-st-classic__panel" role="tabpanel" id="wp360-st-panel-social" aria-labelledby="wp360-st-tab-social" data-wp360-st-panel="social">
				<h3 class="wp360-st-classic__heading"><?php esc_html_e( 'Social', '360-orbit-seo-toolkit' ); ?></h3>
				<?php self::text( 'og_title', __( 'Title for social networks', '360-orbit-seo-toolkit' ), $values['og_title'], $preview['title'], array( 'data-wp360-st-placeholder' => 'title' ) ); ?>
				<?php self::text( 'og_description', __( 'Description for social networks', '360-orbit-seo-toolkit' ), $values['og_description'], $preview['description'], array( 'data-wp360-st-placeholder' => 'description' ), true, __( 'Empty uses the SEO title and the meta description.', '360-orbit-seo-toolkit' ) ); ?>
				<?php self::image_field( 'og_image', __( 'Image for social networks', '360-orbit-seo-toolkit' ), (int) $values['og_image'], __( 'Without an image: featured image, then the first image in the content, then the default image. Recommended 1200 × 630 px.', '360-orbit-seo-toolkit' ) ); ?>
				<?php self::card( 'facebook', __( 'Facebook and LinkedIn', '360-orbit-seo-toolkit' ), $preview['image'], $preview['og_title'], $preview['og_description'], $url ); ?>
				<details class="wp360-st-classic__x"<?php echo $own_x ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Own values for X', '360-orbit-seo-toolkit' ); ?></summary>
					<p class="description"><?php esc_html_e( 'Otherwise X uses the values for social networks.', '360-orbit-seo-toolkit' ); ?></p>
					<?php self::text( 'x_title', __( 'Title for X', '360-orbit-seo-toolkit' ), $values['x_title'], $preview['og_title'], array( 'data-wp360-st-placeholder' => 'og_title' ) ); ?>
					<?php self::text( 'x_description', __( 'Description for X', '360-orbit-seo-toolkit' ), $values['x_description'], $preview['og_description'], array( 'data-wp360-st-placeholder' => 'og_description' ), true ); ?>
					<?php self::image_field( 'x_image', __( 'Image for X', '360-orbit-seo-toolkit' ), (int) $values['x_image'] ); ?>
				</details>
				<?php self::card( 'x', __( 'X', '360-orbit-seo-toolkit' ), ! empty( $preview['x_image']['url'] ) ? $preview['x_image'] : $preview['image'], $preview['x_title'], $preview['x_description'], $url ); ?>
			</div>

			<div class="wp360-st-classic__panel" role="tabpanel" id="wp360-st-panel-advanced" aria-labelledby="wp360-st-tab-advanced" data-wp360-st-panel="advanced">
				<h3 class="wp360-st-classic__heading"><?php esc_html_e( 'Advanced', '360-orbit-seo-toolkit' ); ?></h3>
				<p class="wp360-st-classic__field">
					<label for="wp360-st-canonical"><?php esc_html_e( 'Canonical URL', '360-orbit-seo-toolkit' ); ?></label>
					<input type="url" class="widefat" id="wp360-st-canonical" name="<?php echo esc_attr( self::INPUT . '[canonical]' ); ?>" value="<?php echo esc_attr( (string) $values['canonical'] ); ?>" placeholder="<?php echo esc_attr( $url ); ?>" aria-describedby="wp360-st-canonical-help">
					<span class="description" id="wp360-st-canonical-help"><?php esc_html_e( 'Empty points to this page itself. Only set it if the content is mainly found at another address.', '360-orbit-seo-toolkit' ); ?></span>
				</p>
				<p class="wp360-st-classic__field">
					<label><input type="checkbox" name="<?php echo esc_attr( self::INPUT . '[sitemap_exclude]' ); ?>" value="1"<?php checked( (int) $values['sitemap_exclude'] > 0 ); ?>> <?php esc_html_e( 'Exclude from the sitemap', '360-orbit-seo-toolkit' ); ?></label>
					<span class="description"><?php esc_html_e( 'The page stays indexable, e.g. for thank-you pages.', '360-orbit-seo-toolkit' ); ?></span>
				</p>
				<fieldset class="wp360-st-robots">
					<legend><?php esc_html_e( 'Search engines', '360-orbit-seo-toolkit' ); ?></legend>
					<?php
					$labels = array(
						'noindex'      => __( 'Keep out of search results (noindex)', '360-orbit-seo-toolkit' ),
						'nofollow'     => __( 'Do not follow links (nofollow)', '360-orbit-seo-toolkit' ),
						'noarchive'    => __( 'No cached copy (noarchive)', '360-orbit-seo-toolkit' ),
						'nosnippet'    => __( 'No text snippet (nosnippet)', '360-orbit-seo-toolkit' ),
						'noimageindex' => __( 'Do not index images (noimageindex)', '360-orbit-seo-toolkit' ),
					);
					foreach ( Wp360_Seo_Toolkit_Robots::FLAGS as $flag ) {
						printf(
							'<label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
							esc_attr( self::INPUT . '[robots][' . $flag . ']' ),
							checked( ! empty( $robots[ $flag ] ), true, false ),
							esc_html( $labels[ $flag ] ?? $flag )
						);
					}
					?>
					<span class="description"><?php esc_html_e( '“Discourage search engines” and Staging Guard keep every page out of search results, whatever is set here.', '360-orbit-seo-toolkit' ); ?></span>
				</fieldset>
				<p class="wp360-st-classic__field">
					<label for="wp360-st-max-snippet"><?php esc_html_e( 'Maximum snippet length (characters, -1 = no limit)', '360-orbit-seo-toolkit' ); ?></label>
					<input type="number" class="small-text" min="-1" id="wp360-st-max-snippet" name="<?php echo esc_attr( self::INPUT . '[robots][max_snippet]' ); ?>" value="<?php echo esc_attr( (string) $robots['max_snippet'] ); ?>">
				</p>
				<p class="wp360-st-classic__field">
					<label for="wp360-st-max-image"><?php esc_html_e( 'Image preview size', '360-orbit-seo-toolkit' ); ?></label>
					<select id="wp360-st-max-image" name="<?php echo esc_attr( self::INPUT . '[robots][max_image_preview]' ); ?>">
						<?php
						foreach ( array(
							''         => __( 'Default (large)', '360-orbit-seo-toolkit' ),
							'large'    => __( 'Large', '360-orbit-seo-toolkit' ),
							'standard' => __( 'Standard', '360-orbit-seo-toolkit' ),
							'none'     => __( 'None', '360-orbit-seo-toolkit' ),
						) as $option => $label ) {
							printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option ), selected( $robots['max_image_preview'], $option, false ), esc_html( $label ) );
						}
						?>
					</select>
				</p>
				<p class="wp360-st-classic__field">
					<label for="wp360-st-max-video"><?php esc_html_e( 'Maximum video preview (seconds, -1 = no limit)', '360-orbit-seo-toolkit' ); ?></label>
					<input type="number" class="small-text" min="-1" id="wp360-st-max-video" name="<?php echo esc_attr( self::INPUT . '[robots][max_video_preview]' ); ?>" value="<?php echo esc_attr( (string) $robots['max_video_preview'] ); ?>">
				</p>
			</div>
			<?php
			/**
			 * Bereiche weiterer Reiter (siehe Filter `wp360_st_classic_tabs`).
			 *
			 * @param WP_Post $post Beitrag.
			 */
			do_action( 'wp360_st_classic_panels', $post );
			?>
		</div>
		<?php
	}

	/**
	 * Speichert die Felder; Bereinigung und Loeschen leerer Werte uebernimmt
	 * die Meta-Anmeldung (wie bei REST).
	 *
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::INPUT ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, Wp360_Seo_Toolkit_Editor::post_types( false ), true ) ) {
			return;
		}
		$values = self::values_from_input( Wp360_Seo_Toolkit_Settings::clean_input( wp_unslash( $_POST[ self::INPUT ] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		foreach ( $values as $name => $value ) {
			update_post_meta( $post_id, Wp360_Seo_Toolkit_Fields::PREFIX . $name, $value );
		}
	}

	/* ---------------------------------------------------------------- */
	/* Bausteine (auch fuer Term- und Profilfelder)                      */
	/* ---------------------------------------------------------------- */

	/** Auswahl der Variablen; fuegt in das zuletzt gewaehlte Textfeld ein. */
	public static function variables() {
		$names = array_diff( Wp360_Seo_Toolkit_Variables::NAMES, array( 'term', 'term_description', 'searchphrase' ) );
		?>
		<p class="wp360-st-classic__variables" hidden data-wp360-st-variables>
			<label for="wp360-st-variable"><?php esc_html_e( 'Insert variable', '360-orbit-seo-toolkit' ); ?></label>
			<select id="wp360-st-variable">
				<option value=""><?php esc_html_e( '— Choose —', '360-orbit-seo-toolkit' ); ?></option>
				<?php foreach ( $names as $name ) : ?>
					<option value="<?php echo esc_attr( '%' . $name . '%' ); ?>">%<?php echo esc_html( $name ); ?>%</option>
				<?php endforeach; ?>
			</select>
			<span class="description"><?php esc_html_e( 'Click a field first, then choose a variable.', '360-orbit-seo-toolkit' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Textfeld oder Textbereich.
	 *
	 * @param string $name        Feld ohne Praefix.
	 * @param string $label       Beschriftung.
	 * @param mixed  $value       Wert.
	 * @param string $placeholder Ergebnis der Vorlage.
	 * @param array  $attributes  Weitere Attribute.
	 * @param bool   $multiline   Textbereich.
	 * @param string $help        Hilfetext.
	 * @param string $input_name  Formularname (Standard: wp360_st[name]).
	 */
	public static function text( $name, $label, $value, $placeholder, array $attributes = array(), $multiline = false, $help = '', $input_name = '' ) {
		$id         = 'wp360-st-' . str_replace( '_', '-', $name );
		$input_name = '' !== $input_name ? $input_name : self::INPUT . '[' . $name . ']';
		$extra      = '';
		foreach ( $attributes as $key => $attribute ) {
			$extra .= sprintf( ' %s="%s"', esc_attr( $key ), esc_attr( (string) $attribute ) );
		}
		$describedby = '' !== $help ? sprintf( ' aria-describedby="%s-help"', esc_attr( $id ) ) : '';
		?>
		<p class="wp360-st-classic__field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php if ( $multiline ) : ?>
				<textarea class="widefat" rows="3" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $input_name ); ?>" placeholder="<?php echo esc_attr( (string) $placeholder ); ?>" data-wp360-st-input="<?php echo esc_attr( $name ); ?>"<?php echo $extra . $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben escaped. ?>><?php echo esc_textarea( (string) $value ); ?></textarea>
			<?php else : ?>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" placeholder="<?php echo esc_attr( (string) $placeholder ); ?>" data-wp360-st-input="<?php echo esc_attr( $name ); ?>"<?php echo $extra . $describedby; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oben escaped. ?>>
			<?php endif; ?>
			<?php if ( '' !== $help ) : ?>
				<span class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Bildauswahl aus der Mediathek.
	 *
	 * @param string $name       Feld ohne Praefix.
	 * @param string $label      Beschriftung.
	 * @param int    $id         Anhang-ID.
	 * @param string $help       Hilfetext.
	 * @param string $input_name Formularname (Standard: wp360_st[name]).
	 */
	public static function image_field( $name, $label, $id, $help = '', $input_name = '' ) {
		$input_name = '' !== $input_name ? $input_name : self::INPUT . '[' . $name . ']';
		$src        = $id > 0 ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		?>
		<div class="wp360-st-image" data-wp360-st-image>
			<p class="wp360-st-image__label"><?php echo esc_html( $label ); ?></p>
			<div data-wp360-st-image-preview><?php echo $src ? '<img src="' . esc_url( $src ) . '" alt="">' : ''; ?></div>
			<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( $id > 0 ? (string) $id : '' ); ?>" data-wp360-st-image-id data-wp360-st-input="<?php echo esc_attr( $name ); ?>">
			<p class="wp360-st-image__actions">
				<button type="button" class="button" data-wp360-st-image-choose data-title="<?php echo esc_attr( $label ); ?>"><?php esc_html_e( 'Choose image', '360-orbit-seo-toolkit' ); ?></button>
				<button type="button" class="button-link button-link-delete" data-wp360-st-image-remove<?php echo $id > 0 ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove image', '360-orbit-seo-toolkit' ); ?></button>
			</p>
			<?php if ( '' !== $help ) : ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Vorschau im Suchergebnis (beim Laden aus PHP, danach aus classic-meta.js).
	 *
	 * @param array  $preview Vorschau-Daten.
	 * @param string $url     Adresse.
	 * @param array  $values  Feldwerte.
	 */
	private static function snippet( array $preview, $url, array $values ) {
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? preg_replace( '/^www\./', '', (string) $parts['host'] ) : '';
		$path  = trim( (string) ( $parts['path'] ?? '' ), '/' );
		$crumb = $host . ( '' !== $path ? ' › ' . str_replace( '/', ' › ', rawurldecode( $path ) ) : '' );
		?>
		<div class="wp360-st-snippet-wrap" data-wp360-st-snippet-wrap>
			<div class="wp360-st-preview-head">
				<p class="wp360-st-preview-title"><?php esc_html_e( 'Search result preview', '360-orbit-seo-toolkit' ); ?></p>
				<div class="wp360-st-switch" role="group" aria-label="<?php esc_attr_e( 'Search result preview', '360-orbit-seo-toolkit' ); ?>" hidden data-wp360-st-modes>
					<button type="button" class="button button-small" aria-pressed="true" data-wp360-st-mode="desktop"><?php esc_html_e( 'Desktop', '360-orbit-seo-toolkit' ); ?></button>
					<button type="button" class="button button-small" aria-pressed="false" data-wp360-st-mode="mobile"><?php esc_html_e( 'Mobile', '360-orbit-seo-toolkit' ); ?></button>
				</div>
			</div>
			<div class="wp360-st-snippet is-desktop" aria-live="polite" data-wp360-st-snippet>
				<div class="wp360-st-snippet__site">
					<span class="wp360-st-snippet__name"><?php echo esc_html( $preview['site_name'] ); ?></span>
					<span class="wp360-st-snippet__url"><?php echo esc_html( $crumb ); ?></span>
				</div>
				<p class="wp360-st-snippet__title<?php echo '' === trim( (string) $values['title'] ) ? ' is-template' : ''; ?>" data-wp360-st-out="title"><?php echo esc_html( $preview['title'] ); ?></p>
				<p class="wp360-st-snippet__desc<?php echo '' === trim( (string) $values['description'] ) ? ' is-template' : ''; ?>" data-wp360-st-out="description"><?php echo esc_html( '' !== $preview['description'] ? $preview['description'] : __( 'No description: search engines pick a passage from the text.', '360-orbit-seo-toolkit' ) ); ?></p>
			</div>
			<div data-wp360-st-bars></div>
			<p class="description"><?php esc_html_e( 'Guide value: Google measures in pixels and changes the limits without notice.', '360-orbit-seo-toolkit' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Karte fuer soziale Netzwerke.
	 *
	 * @param string $variant     facebook oder x.
	 * @param string $label       Ueberschrift.
	 * @param array  $image       Bild.
	 * @param string $title       Titel.
	 * @param string $description Beschreibung.
	 * @param string $url         Adresse.
	 */
	private static function card( $variant, $label, $image, $title, $description, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		?>
		<div class="wp360-st-card is-<?php echo esc_attr( $variant ); ?>" data-wp360-st-card="<?php echo esc_attr( $variant ); ?>">
			<p class="wp360-st-preview-title"><?php echo esc_html( $label ); ?></p>
			<div class="wp360-st-card__box">
				<?php if ( ! empty( $image['url'] ) ) : ?>
					<img class="wp360-st-card__image" src="<?php echo esc_url( $image['url'] ); ?>" alt="" data-wp360-st-card-image>
				<?php else : ?>
					<div class="wp360-st-card__image is-empty" data-wp360-st-card-image><?php esc_html_e( 'No image', '360-orbit-seo-toolkit' ); ?></div>
				<?php endif; ?>
				<div class="wp360-st-card__text">
					<span class="wp360-st-card__host"><?php echo esc_html( preg_replace( '/^www\./', '', $host ) ); ?></span>
					<span class="wp360-st-card__title" data-wp360-st-card-title><?php echo esc_html( (string) $title ); ?></span>
					<span class="wp360-st-card__desc" data-wp360-st-card-desc><?php echo esc_html( (string) $description ); ?></span>
				</div>
			</div>
		</div>
		<?php
	}
}
