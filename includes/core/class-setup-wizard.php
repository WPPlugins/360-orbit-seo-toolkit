<?php

/**
 * Einrichtungsassistent (SPEC-seo-toolkit-core.md, Abschnitt 7). In Free.
 *
 * Fuenf Schritte in einem Formular: Website, Indexierung, Umstieg, Module,
 * Fertig. Gespeichert wird erst mit „Fertig“ (per fetch); Abbrechen aendert
 * nichts. Ein erneuter Aufruf ist mit den gespeicherten Werten vorausgefuellt.
 * Nach dem Speichern laeuft der Selbsttest, die Seite „Fertig“ zeigt sein
 * Ergebnis und eine Pruefliste.
 *
 * Hinweis bei der ersten Aktivierung nur in der Plugin-Liste und auf den
 * eigenen Seiten; nach Abschluss oder „Ausblenden“ nie wieder.
 *
 * suggest_indexing() und build_core() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Setup_Wizard {

	const ACTION = 'wp360_st_wizard';

	/** Merker fuer den Hinweis nach der ersten Aktivierung (ohne Autoload). */
	const NOTICE_OPTION = 'wp360_st_wizard_notice';

	/** Module, die Schritt 4 zur Wahl stellt. */
	const STEP_MODULES = array( 'meta', 'sitemaps', 'schema', 'redirects', 'analysis', 'import' );

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_wp360_st_wizard_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		Wp360_Seo_Toolkit_Admin::register_tab( 'wizard', 'wizard', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 5 );
	}

	/** Aktivierung: Hinweis einplanen, solange der Assistent nie abgeschlossen wurde. */
	public static function on_activate() {
		if ( ! get_option( Wp360_Seo_Toolkit_Overview::WIZARD_OPTION ) && false === get_option( self::NOTICE_OPTION, false ) ) {
			add_option( self::NOTICE_OPTION, 1, '', false );
		}
	}

	/**
	 * Vorschlag fuer Schritt 2. Reine Logik.
	 *
	 * @param array<string, array{public?: bool}> $post_types Inhaltstypen: Slug => Angaben.
	 * @param array<string, array{count?: int}>   $taxonomies Taxonomien: Slug => Anzahl Terms.
	 * @param int                                 $authors    Anzahl Autorinnen und Autoren mit Beitraegen.
	 * @return array{post_types: array<string, bool>, taxonomies: array<string, bool>, author_archive: bool}
	 */
	public static function suggest_indexing( array $post_types, array $taxonomies, $authors ) {
		$out = array(
			'post_types'     => array(),
			'taxonomies'     => array(),
			'author_archive' => (int) $authors > 1,
		);
		foreach ( array_keys( $post_types ) as $slug ) {
			$out['post_types'][ $slug ] = 'attachment' !== $slug;
		}
		foreach ( $taxonomies as $slug => $info ) {
			$out['taxonomies'][ $slug ] = 'post_format' !== $slug && (int) ( $info['count'] ?? 0 ) > 0;
		}

		return $out;
	}

	/**
	 * Neue Werte des Abschnitts `core` aus dem Formular. Reine Logik.
	 *
	 * @param array $core  Aktuelle Werte.
	 * @param array $input Formular (site, indexing, modules).
	 * @return array
	 */
	public static function build_core( array $core, array $input ) {
		$site = isset( $input['site'] ) && is_array( $input['site'] ) ? $input['site'] : array();
		if ( isset( $site['kind'] ) ) {
			$site['type'] = 'person' === $site['kind'] ? 'person' : 'organization';
		}
		$core['site'] = array_replace( (array) ( $core['site'] ?? array() ), $site );

		if ( isset( $input['indexing'] ) && is_array( $input['indexing'] ) ) {
			$core['indexing'] = $input['indexing'];
		}
		$modules = isset( $input['modules'] ) && is_array( $input['modules'] ) ? $input['modules'] : array();
		foreach ( self::STEP_MODULES as $id ) {
			if ( array_key_exists( $id, $modules ) ) {
				$core['modules'][ $id ] = (bool) $modules[ $id ];
			}
		}

		return $core;
	}

	/** @return array Vorschlag fuer diese Website. */
	private static function suggestion() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $type ) {
			$types[ $slug ] = array( 'public' => true );
		}
		$taxes = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $slug => $tax ) {
			$taxes[ $slug ] = array( 'count' => (int) wp_count_terms( array( 'taxonomy' => $slug, 'hide_empty' => true ) ) );
		}
		$authors = count(
			get_users(
				array(
					'has_published_posts' => true,
					'fields'              => 'ID',
					'number'              => 2,
				)
			)
		);

		return self::suggest_indexing( $types, $taxes, $authors );
	}

	/**
	 * Werte fuer Schritt 2 und den Reiter „Titel & Meta“: gespeichert, sonst
	 * Vorschlag (neue Typen mit Vorschlag ergaenzt).
	 *
	 * @return array{post_types: array<string, bool>, taxonomies: array<string, bool>, author_archive: bool}
	 */
	public static function indexing_values() {
		$saved   = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'indexing' );
		$suggest = self::suggestion();
		if ( ! $saved ) {
			return $suggest;
		}

		return array(
			'post_types'     => array_replace( $suggest['post_types'], array_intersect_key( (array) ( $saved['post_types'] ?? array() ), $suggest['post_types'] ) ),
			'taxonomies'     => array_replace( $suggest['taxonomies'], array_intersect_key( (array) ( $saved['taxonomies'] ?? array() ), $suggest['taxonomies'] ) ),
			'author_archive' => ! empty( $saved['author_archive'] ),
		);
	}

	/** @return array<int, array{name: string, active: bool}> Installierte andere SEO-Plugins (auch deaktivierte). */
	private static function installed_seo_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = array_keys( get_plugins() );
		$active    = Wp360_Seo_Toolkit_Conflicts::active_basenames();
		$out       = array();
		foreach ( Wp360_Seo_Toolkit_Conflicts::PLUGINS as $name => $basenames ) {
			if ( array_intersect( $basenames, $installed ) ) {
				$out[] = array(
					'name'   => $name,
					'active' => (bool) array_intersect( $basenames, $active ),
				);
			}
		}

		return $out;
	}

	/* ---------------------------------------------------------------- */
	/* Hinweis nach der Aktivierung                                      */
	/* ---------------------------------------------------------------- */

	public static function notice() {
		if ( ! get_option( self::NOTICE_OPTION ) || get_option( Wp360_Seo_Toolkit_Overview::WIZARD_OPTION ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$own    = $screen && false !== strpos( (string) $screen->id, Wp360_Seo_Toolkit_Plugin::PAGE_SLUG );
		if ( ! $screen || ( 'plugins' !== $screen->id && ! $own ) ) {
			return;
		}
		// Im Assistenten selbst nicht.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( $own && isset( $_GET['tab'] ) && 'wizard' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=wp360_st_wizard_dismiss' ), 'wp360_st_wizard_dismiss' );
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'SEO Toolkit is active.', '360-orbit-seo-toolkit' ) . '</strong> ' . esc_html__( 'The setup assistant takes a few minutes and sets the basics correctly: who is behind the website, what search engines should index, which modules you need.', '360-orbit-seo-toolkit' ) . '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'wizard' ) ) . '">' . esc_html__( 'Start the assistant', '360-orbit-seo-toolkit' ) . '</a> ';
		echo '<a class="button-link" href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Hide this notice', '360-orbit-seo-toolkit' ) . '</a></p></div>';
	}

	public static function handle_dismiss() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp360_st_wizard_dismiss' );
		update_option( self::NOTICE_OPTION, 0, false );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}

	/* ---------------------------------------------------------------- */
	/* Speichern                                                         */
	/* ---------------------------------------------------------------- */

	public static function handle_save() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( Wp360_Seo_Toolkit_Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}

		$raw   = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		$input = Wp360_Seo_Toolkit_Ajax::prepare( 'core', $raw );
		Wp360_Seo_Toolkit_Settings::save( 'core', self::build_core( (array) Wp360_Seo_Toolkit_Settings::get( 'core' ), $input ) );

		update_option( Wp360_Seo_Toolkit_Overview::WIZARD_OPTION, 1, false );
		update_option( self::NOTICE_OPTION, 0, false );
		Wp360_Seo_Toolkit_Self_Test::run();

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved.', '360-orbit-seo-toolkit' ),
				'redirect' => Wp360_Seo_Toolkit_Plugin::tab_url( 'wizard', array( 'step' => 'done' ) ),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Ausgabe                                                           */
	/* ---------------------------------------------------------------- */

	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( isset( $_GET['step'] ) && 'done' === sanitize_key( wp_unslash( $_GET['step'] ) ) ) {
			self::render_done();
			return;
		}

		$core     = (array) Wp360_Seo_Toolkit_Settings::get( 'core' );
		$site     = (array) $core['site'];
		$indexing = self::indexing_values();
		$texts    = Wp360_Seo_Toolkit_Admin::module_texts();
		$steps    = array(
			1 => __( 'Website', '360-orbit-seo-toolkit' ),
			2 => __( 'Indexing', '360-orbit-seo-toolkit' ),
			3 => __( 'Switching', '360-orbit-seo-toolkit' ),
			4 => __( 'Modules', '360-orbit-seo-toolkit' ),
			5 => __( 'Done', '360-orbit-seo-toolkit' ),
		);
		$kinds    = array(
			'organization' => __( 'Company or organization', '360-orbit-seo-toolkit' ),
			'shop'         => __( 'Online shop', '360-orbit-seo-toolkit' ),
			'local'        => __( 'Local business', '360-orbit-seo-toolkit' ),
			'blog'         => __( 'Blog or magazine', '360-orbit-seo-toolkit' ),
			'person'       => __( 'Person', '360-orbit-seo-toolkit' ),
		);
		$seo      = self::installed_seo_plugins();
		$found    = array();
		if ( class_exists( 'Wp360_Seo_Toolkit_Import' ) && in_array( 'import', Wp360_Seo_Toolkit_Plugin::started(), true ) ) {
			foreach ( Wp360_Seo_Toolkit_Import::detected() as $entry ) {
				$found[ $entry['name'] ] = Wp360_Seo_Toolkit_Import::summary( $entry['counts'] );
			}
		}
		?>
		<form class="wp360-st-box wp360-st-wizard" data-wp360-st-form data-wp360-st-wizard data-action="<?php echo esc_attr( self::ACTION ); ?>" data-section="core">
			<ol class="wp360-st-steps" aria-label="<?php esc_attr_e( 'Steps of the assistant', '360-orbit-seo-toolkit' ); ?>">
				<?php foreach ( $steps as $number => $label ) : ?>
					<li data-wp360-st-step-label="<?php echo esc_attr( (string) $number ); ?>"><span class="wp360-st-step-number"><?php echo esc_html( (string) $number ); ?></span> <?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ol>

			<fieldset data-wp360-st-step="1">
				<legend><h2 tabindex="-1"><?php esc_html_e( 'Who is behind the website?', '360-orbit-seo-toolkit' ); ?></h2></legend>
				<p class="description"><?php esc_html_e( 'Search engines show this in the results and in the knowledge panel.', '360-orbit-seo-toolkit' ); ?></p>
				<div class="wp360-st-choices">
					<?php foreach ( $kinds as $kind => $label ) : ?>
						<label><input type="radio" name="values[site][kind]" value="<?php echo esc_attr( $kind ); ?>" data-wp360-st-kind <?php checked( $site['kind'], $kind ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</div>
				<p class="wp360-st-hint" data-wp360-st-kind-hint="local" hidden><?php esc_html_e( 'Locations, opening hours and the LocalBusiness schema come with Local SEO in SEO Toolkit Pro (tab “Local SEO”). Without it the website is marked as an organization.', '360-orbit-seo-toolkit' ); ?></p>
				<table class="form-table" role="presentation">
					<tr data-wp360-st-for-kind="org">
						<th scope="row"><label for="wp360-st-w-name"><?php esc_html_e( 'Name', '360-orbit-seo-toolkit' ); ?></label></th>
						<td><input type="text" class="regular-text" id="wp360-st-w-name" name="values[site][name]" value="<?php echo esc_attr( $site['name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></td>
					</tr>
					<tr data-wp360-st-for-kind="org">
						<th scope="row"><?php esc_html_e( 'Logo', '360-orbit-seo-toolkit' ); ?></th>
						<td data-wp360-st-media>
							<div class="wp360-st-logo-preview" data-wp360-st-logo-preview><?php echo $site['logo_id'] ? wp_get_attachment_image( (int) $site['logo_id'], 'medium' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sicheres HTML aus WordPress. ?></div>
							<input type="hidden" name="values[site][logo_id]" value="<?php echo esc_attr( (string) (int) $site['logo_id'] ); ?>" data-wp360-st-logo-id>
							<button type="button" class="button" data-wp360-st-logo-choose><?php esc_html_e( 'Choose logo', '360-orbit-seo-toolkit' ); ?></button>
							<button type="button" class="button-link" data-wp360-st-logo-remove <?php echo $site['logo_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove logo', '360-orbit-seo-toolkit' ); ?></button>
						</td>
					</tr>
					<tr data-wp360-st-for-kind="person">
						<th scope="row"><label for="wp360-st-w-person"><?php esc_html_e( 'Person', '360-orbit-seo-toolkit' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_users(
								array(
									'name'              => 'values[site][person_id]',
									'id'                => 'wp360-st-w-person',
									'selected'          => (int) $site['person_id'],
									'show_option_none'  => __( '— Select —', '360-orbit-seo-toolkit' ),
									'option_none_value' => 0,
									'capability'        => array( 'edit_posts' ),
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wp360-st-w-profiles"><?php esc_html_e( 'Social profiles', '360-orbit-seo-toolkit' ); ?></label></th>
						<td>
							<textarea class="large-text code" rows="3" id="wp360-st-w-profiles" name="values[site][profiles]" placeholder="https://www.linkedin.com/company/…"><?php echo esc_textarea( implode( "\n", (array) $site['profiles'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One address per line, beginning with https://.', '360-orbit-seo-toolkit' ); ?></p>
						</td>
					</tr>
				</table>
			</fieldset>

			<fieldset data-wp360-st-step="2">
				<legend><h2 tabindex="-1"><?php esc_html_e( 'What should search engines show?', '360-orbit-seo-toolkit' ); ?></h2></legend>
				<p class="description"><?php esc_html_e( 'Ticked content may appear in search results. The suggestion leaves out attachment pages, post formats and empty taxonomies.', '360-orbit-seo-toolkit' ); ?></p>
				<h3><?php esc_html_e( 'Content types', '360-orbit-seo-toolkit' ); ?></h3>
				<div class="wp360-st-choices">
					<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $type ) : ?>
						<input type="hidden" name="values[indexing][post_types][<?php echo esc_attr( $slug ); ?>]" value="0">
						<label><input type="checkbox" name="values[indexing][post_types][<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $indexing['post_types'][ $slug ] ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label>
					<?php endforeach; ?>
				</div>
				<h3><?php esc_html_e( 'Taxonomies', '360-orbit-seo-toolkit' ); ?></h3>
				<div class="wp360-st-choices">
					<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $slug => $tax ) : ?>
						<input type="hidden" name="values[indexing][taxonomies][<?php echo esc_attr( $slug ); ?>]" value="0">
						<label><input type="checkbox" name="values[indexing][taxonomies][<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $indexing['taxonomies'][ $slug ] ) ); ?>> <?php echo esc_html( $tax->labels->name ); ?></label>
					<?php endforeach; ?>
				</div>
				<h3><?php esc_html_e( 'Archives', '360-orbit-seo-toolkit' ); ?></h3>
				<input type="hidden" name="values[indexing][author_archive]" value="0">
				<label><input type="checkbox" name="values[indexing][author_archive]" value="1" <?php checked( ! empty( $indexing['author_archive'] ) ); ?>> <?php esc_html_e( 'Author archives', '360-orbit-seo-toolkit' ); ?></label>
				<p class="description"><?php esc_html_e( 'With only one author, the author archive shows the same posts as the blog and is better left out.', '360-orbit-seo-toolkit' ); ?></p>
			</fieldset>

			<fieldset data-wp360-st-step="3">
				<legend><h2 tabindex="-1"><?php esc_html_e( 'Switching from another SEO plugin', '360-orbit-seo-toolkit' ); ?></h2></legend>
				<?php if ( $seo ) : ?>
					<p><?php esc_html_e( 'These SEO plugins are installed. Their titles, descriptions, schema and redirects can be taken over:', '360-orbit-seo-toolkit' ); ?></p>
					<ul class="ul-disc">
						<?php foreach ( $seo as $plugin ) : ?>
							<li><?php echo esc_html( $plugin['name'] ); ?> <?php echo $plugin['active'] ? '<strong>(' . esc_html__( 'active', '360-orbit-seo-toolkit' ) . ')</strong>' : '(' . esc_html__( 'inactive', '360-orbit-seo-toolkit' ) . ')'; ?><?php echo isset( $found[ $plugin['name'] ] ) ? ': ' . esc_html( $found[ $plugin['name'] ] ) : ''; ?></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( array_filter( wp_list_pluck( $seo, 'active' ) ) ) : ?>
						<p class="wp360-st-hint"><?php esc_html_e( 'While another SEO plugin is active, SEO Toolkit outputs nothing on the website, so nothing appears twice. Take over the data first, then deactivate the other plugin.', '360-orbit-seo-toolkit' ); ?></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'The import itself follows after the assistant, under “Import”. Nothing is taken over before you start it.', '360-orbit-seo-toolkit' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'No other SEO plugin is installed. Nothing to take over.', '360-orbit-seo-toolkit' ); ?></p>
				<?php endif; ?>
			</fieldset>

			<fieldset data-wp360-st-step="4">
				<legend><h2 tabindex="-1"><?php esc_html_e( 'Which modules do you need?', '360-orbit-seo-toolkit' ); ?></h2></legend>
				<ul class="wp360-st-modules">
					<?php foreach ( self::STEP_MODULES as $id ) : ?>
						<?php $field = 'wp360-st-w-module-' . $id; ?>
						<li>
							<input type="hidden" name="values[modules][<?php echo esc_attr( $id ); ?>]" value="0">
							<input type="checkbox" id="<?php echo esc_attr( $field ); ?>" name="values[modules][<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( Wp360_Seo_Toolkit_Plugin::is_enabled( $id ) ); ?>>
							<label for="<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $texts[ $id ]['name'] ); ?></strong>
							<span class="description"><?php echo esc_html( $texts[ $id ]['description'] ); ?></span></label>
						</li>
					<?php endforeach; ?>
				</ul>
				<h3><?php esc_html_e( 'Off until you switch them on', '360-orbit-seo-toolkit' ); ?></h3>
				<ul class="wp360-st-modules">
					<li>
						<span class="wp360-st-pill wp360-st-pill-off"><?php esc_html_e( 'Off', '360-orbit-seo-toolkit' ); ?></span>
						<span><strong><?php esc_html_e( 'IndexNow', '360-orbit-seo-toolkit' ); ?></strong>
						<span class="description"><?php esc_html_e( 'Tells Bing, Yandex and other search engines right away when a page changes. Sends the address of the page to these search engines. Switch it on later under “Sitemaps”.', '360-orbit-seo-toolkit' ); ?></span></span>
					</li>
					<li>
						<span class="wp360-st-pill wp360-st-pill-off"><?php esc_html_e( 'Off', '360-orbit-seo-toolkit' ); ?></span>
						<span><strong><?php esc_html_e( 'AI suggestions', '360-orbit-seo-toolkit' ); ?></strong>
						<span class="description"><?php esc_html_e( 'Suggests titles, descriptions and alt texts with your own API key. Sends the text of the post to the AI provider you choose, only when you ask for a suggestion.', '360-orbit-seo-toolkit' ); ?></span></span>
					</li>
				</ul>
			</fieldset>

			<div class="wp360-st-wizard-nav">
				<button type="button" class="button" data-wp360-st-back hidden><?php esc_html_e( 'Back', '360-orbit-seo-toolkit' ); ?></button>
				<button type="button" class="button button-primary" data-wp360-st-next hidden><?php esc_html_e( 'Next', '360-orbit-seo-toolkit' ); ?></button>
				<button type="submit" class="button button-primary" data-wp360-st-finish><?php esc_html_e( 'Finish and save', '360-orbit-seo-toolkit' ); ?></button>
				<a class="wp360-st-cancel" href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'overview' ) ); ?>"><?php esc_html_e( 'Cancel without saving', '360-orbit-seo-toolkit' ); ?></a>
				<span class="wp360-st-status" data-wp360-st-status role="status" aria-live="polite"></span>
			</div>
		</form>
		<?php
	}

	/** Schritt 5: Selbsttest und Pruefliste. */
	private static function render_done() {
		$last       = Wp360_Seo_Toolkit_Self_Test::last();
		$duplicates = Wp360_Seo_Toolkit_Self_Test::duplicates( $last );
		$names      = Wp360_Seo_Toolkit_Overview::element_names();
		$public     = '0' !== (string) get_option( 'blog_public', '1' );
		?>
		<div class="wp360-st-box wp360-st-wizard">
			<h2><?php esc_html_e( 'Done: the basics are set.', '360-orbit-seo-toolkit' ); ?></h2>
			<h3><?php esc_html_e( 'Self-test: duplicate output', '360-orbit-seo-toolkit' ); ?></h3>
			<?php if ( ! $last ) : ?>
				<p><?php esc_html_e( 'The self-test could not run. Start it later in the overview.', '360-orbit-seo-toolkit' ); ?></p>
			<?php elseif ( $duplicates ) : ?>
				<p><?php esc_html_e( 'These elements appear more than once. Usually the theme or a page builder outputs them as well; switch that off there.', '360-orbit-seo-toolkit' ); ?></p>
				<ul class="ul-disc">
					<?php foreach ( $duplicates as $url => $elements ) : ?>
						<li><code><?php echo esc_html( wp_make_link_relative( $url ) ?: '/' ); ?></code>: <?php echo esc_html( implode( ', ', array_map( static fn ( $e ) => $names[ $e ] ?? $e, $elements ) ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing is output twice.', '360-orbit-seo-toolkit' ); ?></p>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Checklist', '360-orbit-seo-toolkit' ); ?></h3>
			<ul class="ul-disc">
				<li>
					<?php if ( $public ) : ?>
						<?php esc_html_e( '“Discourage search engines from indexing this site” is off. Good.', '360-orbit-seo-toolkit' ); ?>
					<?php else : ?>
						<strong><?php esc_html_e( '“Discourage search engines from indexing this site” is on.', '360-orbit-seo-toolkit' ); ?></strong>
						<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Switch it off on the live website', '360-orbit-seo-toolkit' ); ?></a>
					<?php endif; ?>
				</li>
				<li>
					<?php esc_html_e( 'Submit the sitemap in the Google Search Console:', '360-orbit-seo-toolkit' ); ?>
					<code><?php echo esc_html( home_url( '/sitemap_index.xml' ) ); ?></code>
					<a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Search Console', '360-orbit-seo-toolkit' ); ?></a>
				</li>
			</ul>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'overview' ) ); ?>"><?php esc_html_e( 'To the overview', '360-orbit-seo-toolkit' ); ?></a>
				<a class="button" href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'wizard' ) ); ?>"><?php esc_html_e( 'Run the assistant again', '360-orbit-seo-toolkit' ); ?></a>
			</p>
		</div>
		<?php
	}
}
