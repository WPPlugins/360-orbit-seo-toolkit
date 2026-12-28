<?php

/**
 * Plugin-Seite unter „360 WP Orbit“ mit Reiter-Geruest (SPEC-seo-toolkit-core.md, Abschnitt 9).
 *
 * Module melden ihre Reiter in ihrem init() mit register_tab() an. Ein
 * abgeschaltetes Modul ruft init() nicht auf, sein Reiter erscheint deshalb
 * nicht. `core` bringt mit: Uebersicht, Module, Rollen, Allgemein, in Free den
 * Reiter „Pro“, in Pro Export/Import und Lizenz.
 *
 * Gespeichert wird per fetch an admin-ajax.php (Wp360_Seo_Toolkit_Ajax).
 * Hinweise erscheinen nur auf dieser Seite, nie im uebrigen Backend.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Admin {

	/** Separatoren zur Auswahl im Reiter „Allgemein“. */
	const SEPARATORS = array( '–', '-', '|', '·', '•', '»', '/' );

	/**
	 * Angemeldete Reiter.
	 *
	 * @var array<string, array{label: string, render: callable, capability: string, tier: string, order: int}>
	 */
	private static $tabs = array();

	/** @var string Hook-Suffix der Seite. */
	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WP360_ST_FILE ), array( __CLASS__, 'action_links' ) );

		self::register_core_tabs();
	}

	/**
	 * Meldet einen Reiter an.
	 *
	 * @param string   $id         Kennung (Teil der Adresse, z. B. 'meta').
	 * @param string   $label      Beschriftung (uebersetzt wird bei der Ausgabe nicht mehr).
	 * @param callable $render     Gibt den Inhalt aus.
	 * @param string   $capability Noetiges Recht.
	 * @param string   $tier       'free' oder 'pro'.
	 * @param int      $order      Reihenfolge (aufsteigend).
	 */
	public static function register_tab( $id, $label, $render, $capability = Wp360_Seo_Toolkit_Roles::MANAGE, $tier = 'free', $order = 50 ) {
		$id = sanitize_key( $id );
		if ( '' === $id || ! is_callable( $render ) ) {
			return;
		}
		$entry = array(
			'label'      => (string) $label,
			'render'     => $render,
			'capability' => (string) $capability,
			'tier'       => 'free',
			'order'      => (int) $order,
		);
		if ( 'free' !== $tier ) {
			return;
		}
		self::$tabs[ $id ] = $entry;
	}

	/** @return array<int, string> Kennungen der angemeldeten Reiter in Reihenfolge. */
	public static function tab_ids() {
		$tabs = self::$tabs;
		uasort(
			$tabs,
			static function ( $a, $b ) {
				return $a['order'] <=> $b['order'];
			}
		);

		return array_keys( $tabs );
	}

	/** Reiter von `core`. Beschriftungen werden erst bei der Ausgabe uebersetzt (siehe label()). */
	private static function register_core_tabs() {
		self::register_tab( 'overview', 'overview', array( __CLASS__, 'render_overview' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 0 );
		self::register_tab( 'modules', 'modules', array( __CLASS__, 'render_modules' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 80 );
		self::register_tab( 'general', 'general', array( __CLASS__, 'render_general' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 85 );
		self::register_tab( 'roles', 'roles', array( 'Wp360_Seo_Toolkit_Roles', 'render_tab' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 90 );

		$show_pro_tab = true;
		if ( $show_pro_tab ) {
			self::register_tab( 'pro', 'pro', array( __CLASS__, 'render_pro_tab' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 99 );
		}
	}

	/**
	 * Beschriftung eines Reiters; die Reiter von `core` werden hier uebersetzt,
	 * weil die Anmeldung vor dem Laden der Textdomain laeuft.
	 *
	 * @param string $id    Kennung.
	 * @param string $label Angemeldete Beschriftung.
	 * @return string
	 */
	private static function label( $id, $label ) {
		$core = array(
			'overview' => __( 'Overview', '360-orbit-seo-toolkit' ),
			'wizard'   => __( 'Assistant', '360-orbit-seo-toolkit' ),
			'modules'  => __( 'Modules', '360-orbit-seo-toolkit' ),
			'general'  => __( 'General', '360-orbit-seo-toolkit' ),
			'roles'    => __( 'Roles', '360-orbit-seo-toolkit' ),
			'transfer' => __( 'Export/Import', '360-orbit-seo-toolkit' ),
			'license'  => __( 'License', '360-orbit-seo-toolkit' ),
			'pro'      => __( 'SEO Toolkit Pro', '360-orbit-seo-toolkit' ),
			'404'      => __( '404 monitor', '360-orbit-seo-toolkit' ),
			// Reiter von Pro (Schema-Vorlagen); nur die Beschriftung.
			'schema-templates' => __( 'Schema templates', '360-orbit-seo-toolkit' ),
			'orphans'          => __( 'Orphaned content', '360-orbit-seo-toolkit' ),
			'audit'            => __( 'Site audit', '360-orbit-seo-toolkit' ),
			'bulk'             => __( 'Bulk editing', '360-orbit-seo-toolkit' ),
			'woocommerce'      => __( 'WooCommerce', '360-orbit-seo-toolkit' ),
			'local'            => __( 'Local SEO', '360-orbit-seo-toolkit' ),
		);

		if ( $id !== $label ) {
			return $label;
		}
		if ( isset( $core[ $id ] ) ) {
			return $core[ $id ];
		}
		// Reiter eines Moduls mit der Modul-ID als Beschriftung: Name des Moduls.
		$modules = self::module_texts();

		return isset( $modules[ $id ] ) ? $modules[ $id ]['name'] : $label;
	}

	/**
	 * Name und Beschreibung der Module fuer die Reiter „Module“ und „Uebersicht“.
	 *
	 * @return array<string, array{name: string, description: string}>
	 */
	public static function module_texts() {
		return array(
			'meta'      => array(
				'name'        => __( 'Titles & meta', '360-orbit-seo-toolkit' ),
				'description' => __( 'Title, description, canonical, robots, Open Graph and X cards for every page.', '360-orbit-seo-toolkit' ),
			),
			'sitemaps'  => array(
				'name'        => __( 'Sitemaps', '360-orbit-seo-toolkit' ),
				'description' => __( 'XML sitemaps, robots.txt and llms.txt.', '360-orbit-seo-toolkit' ),
			),
			'schema'    => array(
				'name'        => __( 'Schema', '360-orbit-seo-toolkit' ),
				'description' => __( 'Structured data (JSON-LD) and breadcrumbs.', '360-orbit-seo-toolkit' ),
			),
			'redirects' => array(
				'name'        => __( 'Redirects', '360-orbit-seo-toolkit' ),
				'description' => __( 'Redirects, 404 monitor and automatic redirects when a URL changes.', '360-orbit-seo-toolkit' ),
			),
			'analysis'  => array(
				'name'        => __( 'Content analysis', '360-orbit-seo-toolkit' ),
				'description' => __( 'SEO and readability checks in the editor, for German and English.', '360-orbit-seo-toolkit' ),
			),
			'import'    => array(
				'name'        => __( 'Import', '360-orbit-seo-toolkit' ),
				'description' => __( 'Takes over titles, descriptions, schema and redirects from other SEO plugins.', '360-orbit-seo-toolkit' ),
			),
			'ai'        => array(
				'name'        => __( 'AI suggestions', '360-orbit-seo-toolkit' ),
				'description' => __( 'Suggestions for titles, descriptions and alt texts through the AI connections of WordPress (from WordPress 7.0).', '360-orbit-seo-toolkit' ),
			),
		);
	}

	public static function register_menu() {
		self::$hook = (string) add_submenu_page(
			Wp360_Seo_Toolkit_Orbit_Menu::SLUG,
			__( 'SEO Toolkit', '360-orbit-seo-toolkit' ),
			__( 'SEO Toolkit', '360-orbit-seo-toolkit' ),
			Wp360_Seo_Toolkit_Roles::MANAGE,
			Wp360_Seo_Toolkit_Plugin::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * @param string[] $links Bisherige Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			array_unshift( $links, '<a href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'overview' ) ) . '">' . esc_html__( 'Settings', '360-orbit-seo-toolkit' ) . '</a>' );
		}

		return $links;
	}

	/**
	 * @param string $hook_suffix Hook-Suffix des aktuellen Bildschirms.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'wp360-st-admin', WP360_ST_URL . 'assets/admin.css', array(), WP360_ST_VERSION );
		wp_enqueue_script( 'wp360-st-admin', WP360_ST_URL . 'assets/admin.js', array(), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-admin',
			'wp360StAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Wp360_Seo_Toolkit_Ajax::NONCE ),
				'strings' => array(
					'saving'     => __( 'Saving …', '360-orbit-seo-toolkit' ),
					'checking'   => __( 'Checking …', '360-orbit-seo-toolkit' ),
					'saved'      => __( 'Settings saved.', '360-orbit-seo-toolkit' ),
					'failed'     => __( 'The settings could not be saved. Please reload the page and try again.', '360-orbit-seo-toolkit' ),
					'chooseLogo' => __( 'Choose logo', '360-orbit-seo-toolkit' ),
					'useLogo'    => __( 'Use as logo', '360-orbit-seo-toolkit' ),
				),
			)
		);
		if ( in_array( self::current_tab(), array( 'general', 'wizard', 'meta' ), true ) ) {
			wp_enqueue_media();
		}
	}

	/** @return string Aktiver Reiter (nur angemeldete, fuer die der Benutzer das Recht hat). */
	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur lesende Auswahl des Reiters.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return isset( self::$tabs[ $tab ] ) && current_user_can( self::$tabs[ $tab ]['capability'] ) ? $tab : 'overview';
	}


	public static function render_page() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return;
		}
		$current = self::current_tab();
		$edition = 'Free';

		echo '<div class="wrap wp360-st-wrap"><div class="wp360-st-brand" style="display:flex;align-items:center;gap:10px;margin-bottom:4px">';
		echo '<img src="' . esc_url( WP360_ST_URL . 'assets/plugin-logo.svg' ) . '" alt="" width="38" height="34" style="flex-shrink:0">';
		echo '<h1 style="margin:0;padding:0;line-height:1.2">360 Orbit ' . esc_html__( 'SEO Toolkit', '360-orbit-seo-toolkit' ) . ' (' . esc_html( $edition ) . ')</h1></div><hr class="wp-header-end">';

		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'SEO Toolkit sections', '360-orbit-seo-toolkit' ) . '">';
		foreach ( self::tab_ids() as $id ) {
			$tab = self::$tabs[ $id ];
			if ( ! current_user_can( $tab['capability'] ) ) {
				continue;
			}
			$label = self::label( $id, $tab['label'] );
			echo '<a href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( $id ) ) . '" class="nav-tab' . ( $current === $id ? ' nav-tab-active' : '' ) . '"' . ( $current === $id ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		call_user_func( self::$tabs[ $current ]['render'] );

		echo '</div>';
	}


	/**
	 * Formularfuss mit Speicherknopf und Rueckmeldung.
	 *
	 * @param string $label Beschriftung des Knopfs.
	 */
	public static function render_submit( $label = '' ) {
		echo '<p class="submit">';
		submit_button( '' !== $label ? $label : __( 'Save changes', '360-orbit-seo-toolkit' ), 'primary', 'submit', false );
		echo '<span class="wp360-st-status" data-wp360-st-status role="status" aria-live="polite"></span></p>';
	}

	/* ---------------------------------------------------------------- */
	/* Reiter von core                                                   */
	/* ---------------------------------------------------------------- */

	/** Uebersicht: Konflikt, Statuspruefungen, Selbsttest, Module. */
	public static function render_overview() {
		$texts     = self::module_texts();
		$conflicts = Wp360_Seo_Toolkit_Conflicts::found();
		if ( $conflicts ) {
			echo '<div class="notice notice-warning inline"><p>' . wp_kses_post( Wp360_Seo_Toolkit_Conflicts::message( $conflicts ) ) . '</p></div>';
		}
		Wp360_Seo_Toolkit_Overview::render();

		/**
		 * Kaesten der Module in der Uebersicht (z. B. die haeufigsten 404).
		 */
		do_action( 'wp360_st_overview_boxes' );
		?>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Modules', '360-orbit-seo-toolkit' ); ?></h2>
			<ul class="wp360-st-modules">
				<?php foreach ( Wp360_Seo_Toolkit_Plugin::MODULES as $id => $module ) : ?>
					<?php
					$on     = Wp360_Seo_Toolkit_Plugin::is_enabled( $id );
					$silent = $on && ! Wp360_Seo_Toolkit_Plugin::may_output( $id );
					/**
					 * Kurzstatus eines Moduls fuer die Uebersicht (z. B. „12 Weiterleitungen“).
					 *
					 * @param string $status Text, leer = keiner.
					 * @param string $id     Modul-ID.
					 */
					$status = $on ? (string) apply_filters( 'wp360_st_module_status', '', $id ) : '';
					?>
					<li>
						<span class="wp360-st-pill <?php echo $on && ! $silent ? 'wp360-st-pill-on' : 'wp360-st-pill-off'; ?>"><?php echo $silent ? esc_html__( 'Silent', '360-orbit-seo-toolkit' ) : ( $on ? esc_html__( 'On', '360-orbit-seo-toolkit' ) : esc_html__( 'Off', '360-orbit-seo-toolkit' ) ); ?></span>
						<span><strong><?php echo esc_html( $texts[ $id ]['name'] ?? $id ); ?></strong>
						<span class="description"><?php echo esc_html( $texts[ $id ]['description'] ?? '' ); ?></span>
						<?php if ( '' !== $status ) : ?>
							<span class="description"><?php echo esc_html( $status ); ?></span>
						<?php endif; ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><a href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'modules' ) ); ?>"><?php esc_html_e( 'Switch modules on or off', '360-orbit-seo-toolkit' ); ?></a></p>
		</div>
		<?php
	}

	/** Module ein- und ausschalten. */
	public static function render_modules() {
		$texts     = self::module_texts();
		$conflicts = Wp360_Seo_Toolkit_Conflicts::found();
		$overrides = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'conflict_override' );
		?>
		<form class="wp360-st-box" data-wp360-st-form data-section="core" data-reload="1">
			<h2><?php esc_html_e( 'Modules', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'A switched-off module does nothing at all. Its settings are kept and apply again as soon as you switch it back on.', '360-orbit-seo-toolkit' ); ?></p>
			<ul class="wp360-st-modules">
				<?php foreach ( Wp360_Seo_Toolkit_Plugin::MODULES as $id => $module ) : ?>
					<?php $field = 'wp360-st-module-' . $id; ?>
					<li>
						<input type="hidden" name="values[modules][<?php echo esc_attr( $id ); ?>]" value="0">
						<input type="checkbox" id="<?php echo esc_attr( $field ); ?>" name="values[modules][<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( Wp360_Seo_Toolkit_Plugin::is_enabled( $id ) ); ?>>
						<label for="<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $texts[ $id ]['name'] ?? $id ); ?></strong>
						<span class="description"><?php echo esc_html( $texts[ $id ]['description'] ?? '' ); ?></span></label>
						<?php if ( $conflicts && in_array( $id, Wp360_Seo_Toolkit_Conflicts::OUTPUT_MODULES, true ) ) : ?>
							<?php $override_field = 'wp360-st-override-' . $id; ?>
							<span class="wp360-st-override">
								<input type="hidden" name="values[conflict_override][<?php echo esc_attr( $id ); ?>]" value="0">
								<input type="checkbox" id="<?php echo esc_attr( $override_field ); ?>" name="values[conflict_override][<?php echo esc_attr( $id ); ?>]" value="1" <?php checked( ! empty( $overrides[ $id ] ) ); ?>>
								<label for="<?php echo esc_attr( $override_field ); ?>">
									<?php
									/* translators: %s: names of other SEO plugins */
									echo esc_html( sprintf( __( 'Output despite %s', '360-orbit-seo-toolkit' ), implode( ', ', $conflicts ) ) );
									?>
								</label>
								<span class="description"><?php esc_html_e( 'For experts only: both plugins then output the same tags, which can confuse search engines.', '360-orbit-seo-toolkit' ); ?></span>
							</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php self::render_submit(); ?>
		</form>
		<?php
	}

	/** Allgemein: Website, Trennzeichen, Loeschen. */
	public static function render_general() {
		$core = (array) Wp360_Seo_Toolkit_Settings::get( 'core' );
		$site = (array) $core['site'];
		$logo = $site['logo_id'] ? wp_get_attachment_image( (int) $site['logo_id'], 'medium' ) : '';
		?>
		<form class="wp360-st-box" data-wp360-st-form data-section="core">
			<h2><?php esc_html_e( 'Website', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Search engines use this to show who is behind the website.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-site-type"><?php esc_html_e( 'The website represents', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<select id="wp360-st-site-type" name="values[site][type]" data-wp360-st-site-type>
							<option value="organization" <?php selected( $site['type'], 'organization' ); ?>><?php esc_html_e( 'A company or organization', '360-orbit-seo-toolkit' ); ?></option>
							<option value="person" <?php selected( $site['type'], 'person' ); ?>><?php esc_html_e( 'A person', '360-orbit-seo-toolkit' ); ?></option>
						</select>
					</td>
				</tr>
				<tr data-wp360-st-for="organization">
					<th scope="row"><label for="wp360-st-site-name"><?php esc_html_e( 'Name', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="wp360-st-site-name" name="values[site][name]" value="<?php echo esc_attr( $site['name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Empty: the name of the website is used.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<tr data-wp360-st-for="organization">
					<th scope="row"><label for="wp360-st-site-short"><?php esc_html_e( 'Short name', '360-orbit-seo-toolkit' ); ?></label></th>
					<td><input type="text" class="regular-text" id="wp360-st-site-short" name="values[site][short_name]" value="<?php echo esc_attr( $site['short_name'] ); ?>"></td>
				</tr>
				<tr data-wp360-st-for="organization">
					<th scope="row"><?php esc_html_e( 'Logo', '360-orbit-seo-toolkit' ); ?></th>
					<td data-wp360-st-media>
						<div class="wp360-st-logo-preview" data-wp360-st-logo-preview><?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() liefert sicheres HTML. ?></div>
						<input type="hidden" name="values[site][logo_id]" value="<?php echo esc_attr( (string) (int) $site['logo_id'] ); ?>" data-wp360-st-logo-id>
						<button type="button" class="button" data-wp360-st-logo-choose><?php esc_html_e( 'Choose logo', '360-orbit-seo-toolkit' ); ?></button>
						<button type="button" class="button-link" data-wp360-st-logo-remove <?php echo $site['logo_id'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove logo', '360-orbit-seo-toolkit' ); ?></button>
					</td>
				</tr>
				<tr data-wp360-st-for="person">
					<th scope="row"><label for="wp360-st-site-person"><?php esc_html_e( 'Person', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'              => 'values[site][person_id]',
								'id'                => 'wp360-st-site-person',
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
					<th scope="row"><label for="wp360-st-site-profiles"><?php esc_html_e( 'Social profiles', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<textarea class="large-text code" rows="4" id="wp360-st-site-profiles" name="values[site][profiles]" placeholder="https://www.linkedin.com/company/…"><?php echo esc_textarea( implode( "\n", (array) $site['profiles'] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One address per line, beginning with https://.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Separator', '360-orbit-seo-toolkit' ); ?></h2>
			<fieldset class="wp360-st-separators">
				<legend class="screen-reader-text"><?php esc_html_e( 'Separator between the parts of a title', '360-orbit-seo-toolkit' ); ?></legend>
				<?php foreach ( self::SEPARATORS as $index => $sep ) : ?>
					<label><input type="radio" name="values[separator]" value="<?php echo esc_attr( $sep ); ?>" <?php checked( $core['separator'], $sep ); ?>> <code><?php echo esc_html( $sep ); ?></code></label>
				<?php endforeach; ?>
				<?php /* translators: %sep% is a variable of the plugin, keep it as it is. */ ?>
				<p class="description"><?php esc_html_e( 'Used for %sep% in titles, for example “About us – Company”.', '360-orbit-seo-toolkit' ); ?></p>
			</fieldset>

			<h2><?php esc_html_e( 'Deleting the plugin', '360-orbit-seo-toolkit' ); ?></h2>
			<input type="hidden" name="values[remove_data_on_uninstall]" value="0">
			<label><input type="checkbox" name="values[remove_data_on_uninstall]" value="1" <?php checked( ! empty( $core['remove_data_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Remove all SEO data when the plugin is deleted', '360-orbit-seo-toolkit' ); ?></label>
			<p class="description"><?php esc_html_e( 'Off: SEO titles, descriptions and redirects stay in the database when you delete the plugin. On: they are deleted for good together with the plugin.', '360-orbit-seo-toolkit' ); ?></p>

			<?php self::render_submit(); ?>
		</form>
		<?php
	}

	/** Reiter „Pro“ in der Free-Fassung: was Pro ergaenzt. */
	public static function render_pro_tab() {
		?>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'SEO Toolkit Pro', '360-orbit-seo-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'Everything a website needs for search engines is in this free version. Pro saves agencies and larger websites time:', '360-orbit-seo-toolkit' ); ?></p>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Bulk editing of titles and descriptions, CSV export and import', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Schema types per post, templates and conditions', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Redirects with regular expressions, CSV import and groups', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Internal link suggestions, orphaned content and a site audit', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'News and video sitemaps', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Local SEO with locations and opening hours', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Extended product data for WooCommerce', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Export and import of the settings for several websites', '360-orbit-seo-toolkit' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::UPGRADE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', '360-orbit-seo-toolkit' ); ?></a></p>
		</div>
		<?php
	}
}
