<?php

/**
 * Reiter „Titel & Meta“ (SPEC-seo-toolkit-meta.md, Abschnitt 2, Vorlagen).
 *
 * Ein Formular fuer zwei Abschnitte: Vorlagen, Bilder, Bereinigung und
 * Verifizierung liegen in `meta`, die Robots-Standards je Inhaltstyp,
 * Taxonomie und Autorenarchiv in `core.indexing` (eine Quelle mit dem
 * Assistenten). Gespeichert wird ueber eine eigene Aktion an admin-ajax.php.
 *
 * merge_meta() und merge_indexing() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Meta_Settings_Tab {

	const ACTION = 'wp360_st_save_meta';

	/** Dienste der Verifizierung: Schluessel => Name in der Oberflaeche. */
	const VERIFICATION_LABELS = array(
		'google'    => 'Google Search Console',
		'bing'      => 'Bing Webmaster Tools',
		'yandex'    => 'Yandex Webmaster',
		'pinterest' => 'Pinterest',
		'baidu'     => 'Baidu Webmaster Tools',
	);

	/** Schalter, die als 0/1 gesendet werden. */
	const SWITCHES = array( 'date_archive_noindex', 'empty_terms_noindex', 'attachment_redirect', 'remove_replytocom', 'feeds_noindex', 'comment_feeds_off' );

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'meta', 'meta', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 10 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Neue Werte fuer `meta` aus dem Formular. Vorlagen, die der eingebauten
	 * gleichen, werden nicht gespeichert (sonst gaelte eine spaetere Aenderung
	 * oder Uebersetzung der eingebauten Vorlage nicht mehr). Reine Logik.
	 *
	 * @param array $meta  Gespeicherte Werte.
	 * @param array $input Formular (values ohne indexing).
	 * @return array
	 */
	public static function merge_meta( array $meta, array $input ) {
		$templates = (array) ( $meta['templates'] ?? array() );
		foreach ( (array) ( $input['templates'] ?? array() ) as $key => $parts ) {
			$key = (string) $key;
			if ( ! Wp360_Seo_Toolkit_Meta::is_template_key( $key ) || ! is_array( $parts ) ) {
				continue;
			}
			$default = Wp360_Seo_Toolkit_Meta::default_template( $key );
			foreach ( array( 'title', 'description' ) as $part ) {
				if ( ! array_key_exists( $part, $parts ) || ! is_scalar( $parts[ $part ] ) ) {
					continue;
				}
				$value = trim( (string) $parts[ $part ] );
				if ( '' === $value || $value === $default[ $part ] ) {
					unset( $templates[ $key ][ $part ] );
				} else {
					$templates[ $key ][ $part ] = $value;
				}
			}
			if ( empty( $templates[ $key ] ) ) {
				unset( $templates[ $key ] );
			}
		}
		$meta['templates'] = $templates;

		foreach ( self::SWITCHES as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$meta[ $key ] = ! empty( $input[ $key ] ) && '0' !== $input[ $key ];
			}
		}
		foreach ( array( 'social_image', 'home_image' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$meta[ $key ] = (int) $input[ $key ];
			}
		}
		if ( array_key_exists( 'x_site', $input ) ) {
			$meta['x_site'] = (string) $input['x_site'];
		}
		if ( isset( $input['verification'] ) && is_array( $input['verification'] ) ) {
			$meta['verification'] = array_replace( (array) ( $meta['verification'] ?? array() ), $input['verification'] );
		}
		if ( isset( $input['editor_fields'] ) && is_array( $input['editor_fields'] ) ) {
			$editor = (array) ( $meta['editor_fields'] ?? array() );
			foreach ( $input['editor_fields'] as $type => $on ) {
				$editor[ (string) $type ] = ! empty( $on ) && '0' !== $on;
			}
			$meta['editor_fields'] = $editor;
		}

		return $meta;
	}

	/**
	 * Neue Indexierung fuer `core.indexing`. Gesendete Typen ersetzen die
	 * gespeicherten, nicht gesendete bleiben; ohne Festlegung gilt der
	 * Vorschlag ($current). Reine Logik.
	 *
	 * @param array $current Aktuelle Werte (gespeichert oder Vorschlag), Form von Setup_Wizard::indexing_values().
	 * @param array $input   Formular: post_types/taxonomies Slug => '1'|'0', author_archive '1'|'0'.
	 * @return array
	 */
	public static function merge_indexing( array $current, array $input ) {
		$out = array(
			'post_types'     => (array) ( $current['post_types'] ?? array() ),
			'taxonomies'     => (array) ( $current['taxonomies'] ?? array() ),
			'author_archive' => ! empty( $current['author_archive'] ),
		);
		foreach ( array( 'post_types', 'taxonomies' ) as $group ) {
			foreach ( (array) ( $input[ $group ] ?? array() ) as $slug => $on ) {
				$out[ $group ][ (string) $slug ] = '1' === (string) $on;
			}
		}
		if ( array_key_exists( 'author_archive', $input ) ) {
			$out['author_archive'] = '1' === (string) $input['author_archive'];
		}

		return $out;
	}

	public static function handle_save() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( Wp360_Seo_Toolkit_Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		// Verifizierung: verification_code() nimmt auch ein ganzes eingefuegtes Meta-Tag und behaelt nur den Code.
		$raw = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array(), array( 'verification' => array( 'Wp360_Seo_Toolkit_Meta', 'verification_code' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.

		if ( isset( $raw['indexing'] ) && is_array( $raw['indexing'] ) ) {
			$core             = (array) Wp360_Seo_Toolkit_Settings::get( 'core' );
			$core['indexing'] = self::merge_indexing( Wp360_Seo_Toolkit_Setup_Wizard::indexing_values(), $raw['indexing'] );
			Wp360_Seo_Toolkit_Settings::save( 'core', $core );
		}
		unset( $raw['indexing'] );
		Wp360_Seo_Toolkit_Settings::save( 'meta', self::merge_meta( (array) Wp360_Seo_Toolkit_Settings::get( 'meta' ), $raw ) );

		wp_send_json_success( array( 'message' => __( 'Settings saved.', '360-orbit-seo-toolkit' ) ) );
	}

	/* ---------------------------------------------------------------- */
	/* Ausgabe                                                           */
	/* ---------------------------------------------------------------- */

	public static function render() {
		$meta     = (array) Wp360_Seo_Toolkit_Settings::get( 'meta' );
		$indexing = Wp360_Seo_Toolkit_Setup_Wizard::indexing_values();
		$editor   = (array) ( $meta['editor_fields'] ?? array() );
		$types    = get_post_types( array( 'public' => true ), 'objects' );
		$taxes    = get_taxonomies( array( 'public' => true ), 'objects' );
		$sep      = (string) Wp360_Seo_Toolkit_Settings::get( 'core', 'separator' );
		unset( $types['attachment'] );
		?>
		<form class="wp360-st-box wp360-st-meta" data-wp360-st-form data-action="<?php echo esc_attr( self::ACTION ); ?>" data-section="meta">
			<p class="description"><?php esc_html_e( 'Templates apply to every page without its own SEO title or description. What you enter for a single post wins.', '360-orbit-seo-toolkit' ); ?></p>
			<?php self::render_variables(); ?>

			<h2><?php esc_html_e( 'General', '360-orbit-seo-toolkit' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Separator', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<code><?php echo esc_html( $sep ); ?></code>
						<a href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'general' ) ); ?>"><?php esc_html_e( 'Change in “General”', '360-orbit-seo-toolkit' ); ?></a>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Default image for social networks', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<?php self::render_image( 'social_image', (int) $meta['social_image'] ); ?>
						<p class="description"><?php esc_html_e( 'Used when a page has neither its own social image, a featured image nor an image in the content. Ideal size: 1200 × 630 pixels.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-x-site"><?php esc_html_e( 'X username of the website', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="wp360-st-x-site" name="values[x_site]" value="<?php echo esc_attr( '' !== $meta['x_site'] ? '@' . $meta['x_site'] : '' ); ?>" placeholder="@…" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Shown as twitter:site when a page is shared on X.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Front page', '360-orbit-seo-toolkit' ); ?></h2>
			<?php self::render_front_page( $meta ); ?>

			<h2><?php esc_html_e( 'Content types', '360-orbit-seo-toolkit' ); ?></h2>
			<?php foreach ( $types as $slug => $type ) : ?>
				<h3><?php echo esc_html( $type->labels->name ); ?> <code><?php echo esc_html( $slug ); ?></code></h3>
				<table class="form-table" role="presentation">
					<?php self::render_template_rows( 'post:' . $slug, $meta ); ?>
					<?php self::render_robots_row( 'post_types', $slug, ! empty( $indexing['post_types'][ $slug ] ) ); ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'SEO fields in the editor', '360-orbit-seo-toolkit' ); ?></th>
						<td>
							<input type="hidden" name="values[editor_fields][<?php echo esc_attr( $slug ); ?>]" value="0">
							<label><input type="checkbox" name="values[editor_fields][<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! isset( $editor[ $slug ] ) || $editor[ $slug ] ); ?>> <?php esc_html_e( 'Show', '360-orbit-seo-toolkit' ); ?></label>
						</td>
					</tr>
					<?php if ( 'post' !== $slug && $type->has_archive ) : ?>
						<?php self::render_template_rows( 'pta:' . $slug, $meta, __( 'Archive', '360-orbit-seo-toolkit' ) ); ?>
					<?php endif; ?>
				</table>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Taxonomies', '360-orbit-seo-toolkit' ); ?></h2>
			<?php foreach ( $taxes as $slug => $tax ) : ?>
				<h3><?php echo esc_html( $tax->labels->name ); ?> <code><?php echo esc_html( $slug ); ?></code></h3>
				<table class="form-table" role="presentation">
					<?php self::render_template_rows( 'tax:' . $slug, $meta ); ?>
					<?php self::render_robots_row( 'taxonomies', $slug, ! empty( $indexing['taxonomies'][ $slug ] ) ); ?>
				</table>
			<?php endforeach; ?>
			<p>
				<?php self::render_switch( 'empty_terms_noindex', $meta, __( 'Categories, tags and other terms without posts: noindex', '360-orbit-seo-toolkit' ) ); ?>
			</p>

			<h2><?php esc_html_e( 'Archives', '360-orbit-seo-toolkit' ); ?></h2>
			<h3><?php esc_html_e( 'Author archives', '360-orbit-seo-toolkit' ); ?></h3>
			<table class="form-table" role="presentation">
				<?php self::render_template_rows( 'author', $meta ); ?>
				<?php self::render_robots_row( 'author_archive', '', ! empty( $indexing['author_archive'] ) ); ?>
			</table>
			<h3><?php esc_html_e( 'Date archives', '360-orbit-seo-toolkit' ); ?></h3>
			<table class="form-table" role="presentation">
				<?php self::render_template_rows( 'date', $meta ); ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Search engines', '360-orbit-seo-toolkit' ); ?></th>
					<td><?php self::render_switch( 'date_archive_noindex', $meta, __( 'noindex (recommended, date archives repeat the posts)', '360-orbit-seo-toolkit' ) ); ?></td>
				</tr>
			</table>
			<h3><?php esc_html_e( 'Search results', '360-orbit-seo-toolkit' ); ?></h3>
			<table class="form-table" role="presentation">
				<?php self::render_template_rows( 'search', $meta, '', false ); ?>
			</table>
			<p class="description"><?php esc_html_e( 'Search results are always noindex.', '360-orbit-seo-toolkit' ); ?></p>
			<h3><?php esc_html_e( 'Page not found (404)', '360-orbit-seo-toolkit' ); ?></h3>
			<table class="form-table" role="presentation">
				<?php self::render_template_rows( '404', $meta, '', false ); ?>
			</table>

			<h2><?php esc_html_e( 'Pagination', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Page 2 and later of an archive stay indexable and point their canonical to themselves, as Google recommends. Use %page% in the title to tell the pages apart (“Page 2 of 5”).', '360-orbit-seo-toolkit' ); ?></p>

			<h2><?php esc_html_e( 'Attachment pages', '360-orbit-seo-toolkit' ); ?></h2>
			<?php self::render_attachments( $meta, ! empty( $indexing['post_types']['attachment'] ) ); ?>

			<h2><?php esc_html_e( 'Cleanup', '360-orbit-seo-toolkit' ); ?></h2>
			<p><?php self::render_switch( 'remove_replytocom', $meta, __( 'Remove ?replytocom from comment reply links (avoids duplicate addresses)', '360-orbit-seo-toolkit' ) ); ?></p>
			<p><?php self::render_switch( 'feeds_noindex', $meta, __( 'Feeds: send noindex in the header (X-Robots-Tag)', '360-orbit-seo-toolkit' ) ); ?></p>
			<p><?php self::render_switch( 'comment_feeds_off', $meta, __( 'Switch off comment feeds', '360-orbit-seo-toolkit' ) ); ?></p>

			<h2><?php esc_html_e( 'Verification', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Paste the code or the whole meta tag. It is only shown on the front page.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( self::VERIFICATION_LABELS as $service => $label ) : ?>
					<tr>
						<th scope="row"><label for="wp360-st-verify-<?php echo esc_attr( $service ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input type="text" class="regular-text code" id="wp360-st-verify-<?php echo esc_attr( $service ); ?>" name="values[verification][<?php echo esc_attr( $service ); ?>]" value="<?php echo esc_attr( (string) ( $meta['verification'][ $service ] ?? '' ) ); ?>" autocomplete="off"></td>
					</tr>
				<?php endforeach; ?>
			</table>

			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>
		<?php
	}

	/** Leiste der Variablen; ein Klick fuegt sie in das zuletzt gewaehlte Vorlagenfeld ein. */
	private static function render_variables() {
		$names = array_diff( Wp360_Seo_Toolkit_Variables::NAMES, array( 'sep' ) );
		array_unshift( $names, 'sep' );
		?>
		<div class="wp360-st-variables">
			<span id="wp360-st-variables-label"><?php esc_html_e( 'Insert variable:', '360-orbit-seo-toolkit' ); ?></span>
			<span role="group" aria-labelledby="wp360-st-variables-label">
				<?php foreach ( $names as $name ) : ?>
					<button type="button" class="button button-small" data-wp360-st-variable="<?php echo esc_attr( '%' . $name . '%' ); ?>">%<?php echo esc_html( $name ); ?>%</button>
				<?php endforeach; ?>
			</span>
			<?php /* translators: %cf_name% is a variable of the plugin, keep it as it is. */ ?>
			<p class="description"><?php esc_html_e( 'Click a field first, then a variable. Custom fields: %cf_name%. Empty variables are left out.', '360-orbit-seo-toolkit' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Zeilen fuer Titel- und Beschreibungsvorlage.
	 *
	 * @param string $key         Vorlagen-Schluessel.
	 * @param array  $meta        Werte von `meta`.
	 * @param string $prefix      Vorsatz der Beschriftung (z. B. „Archiv“).
	 * @param bool   $description Auch die Beschreibung anbieten.
	 */
	private static function render_template_rows( $key, array $meta, $prefix = '', $description = true ) {
		$template = Wp360_Seo_Toolkit_Meta::template( $key, (array) $meta['templates'] );
		$id       = 'wp360-st-tpl-' . sanitize_html_class( str_replace( ':', '-', $key ) );
		$label    = static function ( $text ) use ( $prefix ) {
			return '' !== $prefix ? $prefix . ': ' . $text : $text;
		};
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $label( __( 'Title', '360-orbit-seo-toolkit' ) ) ); ?></label></th>
			<td><input type="text" class="large-text" id="<?php echo esc_attr( $id ); ?>-title" name="values[templates][<?php echo esc_attr( $key ); ?>][title]" value="<?php echo esc_attr( $template['title'] ); ?>" data-wp360-st-template></td>
		</tr>
		<?php if ( $description ) : ?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-description"><?php echo esc_html( $label( __( 'Description', '360-orbit-seo-toolkit' ) ) ); ?></label></th>
				<td><textarea class="large-text" rows="2" id="<?php echo esc_attr( $id ); ?>-description" name="values[templates][<?php echo esc_attr( $key ); ?>][description]" data-wp360-st-template><?php echo esc_textarea( $template['description'] ); ?></textarea></td>
			</tr>
			<?php
		endif;
	}

	/**
	 * Zeile „In Suchmaschinen zeigen“ fuer `core.indexing`.
	 *
	 * @param string $group 'post_types', 'taxonomies' oder 'author_archive'.
	 * @param string $slug  Slug (leer bei author_archive).
	 * @param bool   $index Aktuell indexierbar.
	 */
	private static function render_robots_row( $group, $slug, $index ) {
		$name = 'author_archive' === $group ? 'values[indexing][author_archive]' : 'values[indexing][' . $group . '][' . $slug . ']';
		$id   = 'wp360-st-robots-' . sanitize_html_class( $group . '-' . $slug );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Search engines', '360-orbit-seo-toolkit' ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<option value="1" <?php selected( $index ); ?>><?php esc_html_e( 'Show in search results (index)', '360-orbit-seo-toolkit' ); ?></option>
					<option value="0" <?php selected( ! $index ); ?>><?php esc_html_e( 'Hide from search results (noindex)', '360-orbit-seo-toolkit' ); ?></option>
				</select>
			</td>
		</tr>
		<?php
	}

	/**
	 * Schalter mit verstecktem 0, damit „aus“ gesendet wird.
	 *
	 * @param string $key   Schluessel in `meta`.
	 * @param array  $meta  Werte.
	 * @param string $label Beschriftung.
	 */
	private static function render_switch( $key, array $meta, $label ) {
		?>
		<input type="hidden" name="values[<?php echo esc_attr( $key ); ?>]" value="0">
		<label><input type="checkbox" name="values[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $meta[ $key ] ) ); ?>> <?php echo esc_html( $label ); ?></label>
		<?php
	}

	/**
	 * Bildauswahl aus der Mediathek.
	 *
	 * @param string $key Schluessel in `meta`.
	 * @param int    $id  Anhang-ID.
	 */
	private static function render_image( $key, $id ) {
		$image = $id ? wp_get_attachment_image( $id, 'medium' ) : '';
		?>
		<div data-wp360-st-media>
			<div class="wp360-st-logo-preview" data-wp360-st-logo-preview><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() liefert sicheres HTML. ?></div>
			<input type="hidden" name="values[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) (int) $id ); ?>" data-wp360-st-logo-id>
			<button type="button" class="button" data-wp360-st-logo-choose data-title="<?php esc_attr_e( 'Choose image', '360-orbit-seo-toolkit' ); ?>" data-button="<?php esc_attr_e( 'Use this image', '360-orbit-seo-toolkit' ); ?>"><?php esc_html_e( 'Choose image', '360-orbit-seo-toolkit' ); ?></button>
			<button type="button" class="button-link" data-wp360-st-logo-remove <?php echo $image ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove image', '360-orbit-seo-toolkit' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Startseite: Vorlage und Bild, bei statischer Startseite Hinweis auf die Felder der Seite.
	 *
	 * @param array $meta Werte.
	 */
	private static function render_front_page( array $meta ) {
		$front = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;
		if ( $front instanceof WP_Post ) {
			$link = get_edit_post_link( $front->ID );
			echo '<p class="wp360-st-hint">';
			echo esc_html(
				sprintf(
					/* translators: %s: title of the page */
					__( 'The front page is the page “%s”. Its own SEO fields apply; empty fields use the template below.', '360-orbit-seo-toolkit' ),
					get_the_title( $front )
				)
			);
			if ( $link ) {
				echo ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit the front page', '360-orbit-seo-toolkit' ) . '</a>';
			}
			echo '</p>';
		}
		?>
		<table class="form-table" role="presentation">
			<?php self::render_template_rows( 'home', $meta ); ?>
			<?php if ( ! $front instanceof WP_Post ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Social image', '360-orbit-seo-toolkit' ); ?></th>
					<td><?php self::render_image( 'home_image', (int) $meta['home_image'] ); ?></td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Anhangseiten: Zustand der WordPress-Option, Weiterleitung oder noindex.
	 *
	 * @param array $meta  Werte.
	 * @param bool  $index Anhaenge sind indexierbar.
	 */
	private static function render_attachments( array $meta, $index ) {
		if ( ! Wp360_Seo_Toolkit_Archives::attachment_pages_enabled() ) {
			echo '<p class="description">' . esc_html__( 'WordPress shows no separate pages for media files on this website and links straight to the file. Nothing to do.', '360-orbit-seo-toolkit' ) . '</p>';
			return;
		}
		?>
		<p class="description"><?php esc_html_e( 'WordPress shows a separate page for every media file. Such pages rarely help in search results.', '360-orbit-seo-toolkit' ); ?></p>
		<p><?php self::render_switch( 'attachment_redirect', $meta, __( 'Redirect attachment pages to the file', '360-orbit-seo-toolkit' ) ); ?></p>
		<table class="form-table" role="presentation">
			<?php self::render_robots_row( 'post_types', 'attachment', $index ); ?>
		</table>
		<?php
	}
}
