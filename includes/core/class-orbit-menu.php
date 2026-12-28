<?php
/**
 * Gemeinsames "360 WP Orbit"-Elternmenue. Diese Klasse ist bis auf Praefix und Textdomain
 * in allen Plugins der Suite gleich (unabhaengig aktivierbare Plugins ohne gemeinsame
 * Laufzeit-Bibliothek koennen sich sonst kein Menue teilen). Das zuerst geladene Plugin
 * registriert die Top-Level-Seite "wp360-orbit"; jedes weitere haengt seine eigene(n)
 * Seite(n) nur noch als Unterpunkt ein (siehe register_menu() in class-admin-page.php und
 * class-license-client.php).
 *
 * Die Uebersicht zeichnet immer das zuerst geladene Plugin, deshalb meldet sich jedes
 * Plugin selbst an: ueber den gemeinsamen (nicht plugin-praefigierten) Filter
 * 'wp360_orbit_plugins' (siehe register_self()). So taucht ein neues Plugin der Suite in
 * der Uebersicht jedes anderen auf, ohne dass dort etwas ergaenzt werden muss. Die feste
 * Liste PLUGINS ist nur der Bestand fuer aeltere Versionen, die sich noch nicht selbst
 * anmelden; sie wird NICHT mehr erweitert. Angezeigt werden nur aktive Plugins.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Orbit_Menu {

	const SLUG = 'wp360-orbit';

	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyODEgMTIzIj48cGF0aCBmaWxsPSJibGFjayIgZmlsbC1ydWxlPSJldmVub2RkIiBkPSJNMzIuMzQ4LDEyMC41ODAgQzIwLjUyOSwxMTcuNzEzIDkuOTk5LDExMC40MzAgNC45ODgsMTAxLjY1NSBMMi4wNzEsOTYuNTQ4IEwxMi41NjcsODkuNzc0IEMxOC4zNDAsODYuMDQ4IDIzLjM4Nyw4My4wMTcgMjMuNzgyLDgzLjAzOCBDMjQuMTc3LDgzLjA1OSAyNS43MjEsODQuODQxIDI3LjIxMiw4Ni45OTggQzMxLjYxNyw5My4zNjggNDEuMzEzLDk3LjEwMiA0OS40NzQsOTUuNTcxIEM1MS40MzcsOTUuMjAzIDU0LjU5NCw5My41MzkgNTYuNDkwLDkxLjg3NCBDNjAuNzMxLDg4LjE1MSA2MS44NDUsODMuNTM1IDU5LjU2OCw3OS4xMzEgQzU2Ljg0Niw3My44NjcgNTMuNzE2LDcyLjU1NiA0Mi41NDYsNzIuMDAwIEwzMi41MDAsNzEuNTAwIEwzMi4yMTgsNjAuMzcxIEwzMS45MzcsNDkuMjQxIEw0MS40NTYsNDguODI1IEM0OS4wMzksNDguNDkzIDUxLjUzOCw0Ny45OTMgNTMuNzM4LDQ2LjM2NCBDNTcuODkzLDQzLjI4OSA1OS4xMzgsNDAuMDgzIDU3LjkwNywzNS42MjcgQzU1LjAxNywyNS4xNjAgMzguMTc2LDI1LjQyMSAyOC41NDQsMzYuMDgzIEwyNC45NjEsNDAuMDQ4IEwxNy4xODMsMzMuNzc0IEMxMi45MDUsMzAuMzIzIDguMzAxLDI2Ljc2NCA2Ljk1MiwyNS44NjUgTDQuNTAwLDI0LjIzMCBMNy42MDgsMjAuMzY1IEMxMi4wMjMsMTQuODc0IDIxLjg4NCw4LjQzOSAyOS43NjAsNS45MDkgQzM0LjQzNSw0LjQwNyA0MC4wNzcsMy41OTMgNDguMTc0LDMuMjUxIEM1OC4wODEsMi44MzMgNjAuODgwLDMuMDczIDY2LjY3NCw0LjgzOCBDODAuMTYwLDguOTQ1IDg4LjA2OCwxNi41OTMgOTAuMDc5LDI3LjQ3MiBDOTEuMjA0LDMzLjU1NSA5MC4xMzksNDEuODk2IDg3LjYxNSw0Ni43NzcgQzg1Ljk5OSw0OS45MDIgNzcuNjM0LDU4LjAwMCA3Ni4wMjIsNTguMDAwIEM3My45NTYsNTguMDAwIDc1LjA3Nyw1OS44MDMgNzcuNTI1LDYwLjQxNyBDNzguOTE0LDYwLjc2NiA4MS43ODEsNjIuNjE0IDgzLjg5Niw2NC41MjUgQzg2LjAxMiw2Ni40MzYgODcuOTc1LDY4LjAwMCA4OC4yNjAsNjguMDAwIEM4OC41NDUsNjguMDAwIDg5LjA1Miw2Ni41MzcgODkuMzg5LDY0Ljc1MCBDOTAuNTQ3LDU4LjU5MSA5Ni4xMTIsNDguNjA4IDExMC43ODUsMjYuMzcyIEwxMjUuNTAwLDQuMDcxIEwxNDQuMzA5LDQuMDM2IEMxNTkuMDc5LDQuMDA4IDE2Mi45NjUsNC4yNjggMTYyLjQwMyw1LjI1MCBDMTYyLjAxMCw1LjkzOCAxNTkuNTgwLDkuNDI1IDE1Ny4wMDIsMTMuMDAwIEMxNDUuNzAyLDI4LjY3MiAxMzguMDAwLDM5Ljk0MyAxMzguMDAwLDQwLjgwOCBDMTM4LjAwMCw0MS4zMjIgMTQxLjQ4OCw0MS45NjIgMTQ1Ljc1MCw0Mi4yMjkgQzE1Ni4yNjQsNDIuODg4IDE2My40NTgsNDYuMjEyIDE3MC45NTQsNTMuODcyIEwxNzYuNzMxLDU5Ljc3NiBMMTc3LjM4Niw1MS45MjkgQzE3OS44NDEsMjIuNDkwIDE5Ni45MTksNC42NDggMjI0Ljc2OSwyLjQyNyBDMjQ2LjEzMywwLjcyMyAyNjQuOTk0LDExLjAzOCAyNzQuMDI3LDI5LjM2NiBDMjc5LjA0NywzOS41NTIgMjgwLjk2NSw0OC41NzMgMjgwLjk2NSw2Mi4wMDAgQzI4MC45NjUsODEuMzgyIDI3NS44NzUsOTYuMDMyIDI2NS4yNzgsMTA3LjE1MyBDMjU1LjU5MSwxMTcuMzE4IDI0My44MzAsMTIyLjAwOCAyMjguMDY4LDEyMS45ODggQzIxMS45NDEsMTIxLjk2OCAyMDIuMDMxLDExOC4yMjIgMTkyLjUwMCwxMDguNTQ0IEMxODkuMjAwLDEwNS4xOTMgMTg1LjQxMSwxMDAuMTAwIDE4NC4wNzksOTcuMjI2IEMxODIuNzQ4LDk0LjM1MiAxODEuMzkxLDkyLjAwMCAxODEuMDY0LDkyLjAwMCBDMTgwLjczNyw5Mi4wMDAgMTc5LjY4MCw5NC4yMjQgMTc4LjcxNCw5Ni45NDIgQzE3Ni4yNTcsMTAzLjg2MCAxNjguMzI2LDExMi4yMjIgMTYwLjYyNiwxMTYuMDEyIEMxNTEuNzQ0LDEyMC4zODUgMTQ0Ljc4OSwxMjEuOTc1IDEzNC40NzgsMTIxLjk4OCBDMTE4LjAwOCwxMjIuMDEwIDEwNC41NjQsMTE2LjM3MiA5Ni4zNTUsMTA2LjAwMCBDOTMuOTYwLDEwMi45NzUgOTIuMDAxLDk5LjkzOCA5Mi4wMDEsOTkuMjUwIEM5MS45OTksOTYuNzc1IDkwLjQ1Miw5OC4wODQgODguMDY5LDEwMi41NzUgQzgzLjc0NywxMTAuNzIzIDc0LjA2NiwxMTcuMjUzIDYxLjU0MCwxMjAuNDcwIEM1NC40NDgsMTIyLjI5MSAzOS42MzEsMTIyLjM0NyAzMi4zNDgsMTIwLjU4MCBaIE0xNDMuMzkwLDkzLjE5OSBDMTUyLjgwOCw4Ny42ODIgMTUzLjE3Niw3NS4zMzEgMTQ0LjEwMiw2OS4yNzAgQzE0MS41MjgsNjcuNTUwIDEzOS4yNzQsNjcuMDAwIDEzNC44MDIsNjcuMDAwIEMxMjguMzM4LDY3LjAwMCAxMjQuODE5LDY4LjM5OSAxMjEuMDAwLDcyLjQ4NiBDMTE4LjkxOCw3NC43MTQgMTE4LjUwMCw3Ni4xNDggMTE4LjUwMCw4MS4wNjEgQzExOC41MDAsODYuMzE3IDExOC44MzYsODcuMjk4IDEyMS41NzgsOTAuMDM5IEMxMjcuNDcwLDk1LjkzMSAxMzYuNDk0LDk3LjIzOSAxNDMuMzkwLDkzLjE5OSBaIE0yMzYuMzg2LDkzLjE1MSBDMjQzLjU0OSw4OS4wNTQgMjQ3Ljc1OSw3NC4zNjIgMjQ2LjY1Niw1Ny4zMTMgQzI0NS42NTAsNDEuNzY2IDI0MC41NDAsMzEuNjU0IDIzMi4zMTksMjguOTQwIEMyMjUuMzc1LDI2LjY0OSAyMTcuOTE4LDMxLjExMyAyMTQuMTgyLDM5Ljc5OSBDMjA5LjQ5Nyw1MC42OTAgMjA5LjQ1Myw3My4yMDggMjE0LjA5Niw4NC4wMDEgQzIxOC43MDgsOTQuNzIyIDIyNy40MDEsOTguMjkwIDIzNi4zODYsOTMuMTUxIFoiLz48L3N2Zz4=';

	/**
	 * @var array<string, array{name: string, basename: string, page: string, version_constant: string}>
	 */
	const PLUGINS = array(
		'360-orbit-media-cleaner' => array(
			'name'             => '360 Orbit Media Cleaner',
			'basename'         => '360-orbit-media-cleaner/360-orbit-media-cleaner.php',
			'page'             => 'wp360-media-cleaner',
			'version_constant' => 'WP360_MC_VERSION',
		),
		'360-orbit-nocookie-analytics' => array(
			'name'             => '360 Orbit NoCookie Analytics',
			'basename'         => '360-orbit-nocookie-analytics/360-orbit-nocookie-analytics.php',
			'page'             => 'wp360-nca-stats',
			'version_constant' => 'WP360_NCA_VERSION',
		),
		'360-orbit-header-security' => array(
			'name'             => '360 Orbit Header Security',
			'basename'         => '360-orbit-header-security/360-orbit-header-security.php',
			'page'             => 'wp360-header-security',
			'version_constant' => 'WP360_HS_VERSION',
		),
		'360-orbit-speed-optimizer' => array(
			'name'             => '360 Orbit Speed Optimizer',
			'basename'         => '360-orbit-speed-optimizer/360-orbit-speed-optimizer.php',
			'page'             => 'wp360-speed-optimizer',
			'version_constant' => 'WP360_SO_VERSION',
		),
		'360-orbit-login-guard' => array(
			'name'             => '360 Orbit Login Guard',
			'basename'         => '360-orbit-login-guard/360-orbit-login-guard.php',
			'page'             => 'wp360-login-guard',
			'version_constant' => 'WP360_LG_VERSION',
		),
		'360-orbit-security-digest' => array(
			'name'             => '360 Orbit Security Digest',
			'basename'         => '360-orbit-security-digest/360-orbit-security-digest.php',
			'page'             => 'wp360-security-digest',
			'version_constant' => 'WP360_SD_VERSION',
		),
		'360-orbit-privacy-toolkit' => array(
			'name'             => '360 Orbit Privacy Toolkit',
			'basename'         => '360-orbit-privacy-toolkit/360-orbit-privacy-toolkit.php',
			'page'             => 'wp360-privacy-toolkit',
			'version_constant' => 'WP360_PT_VERSION',
		),
		'360-orbit-database-cleaner' => array(
			'name'             => '360 Orbit Database Cleaner',
			'basename'         => '360-orbit-database-cleaner/360-orbit-database-cleaner.php',
			'page'             => 'wp360-database-cleaner',
			'version_constant' => 'WP360_DC_VERSION',
		),
		'360-orbit-shortlink-service' => array(
			'name'             => '360 Orbit Shortlink Service',
			'basename'         => '360-orbit-shortlink-service/360-orbit-shortlink-service.php',
			'page'             => 'wp360-shortlink-service',
			'version_constant' => 'WP360_SL_VERSION',
		),
		'360-orbit-maintenance-mode' => array(
			'name'             => '360 Orbit Maintenance Mode',
			'basename'         => '360-orbit-maintenance-mode/360-orbit-maintenance-mode.php',
			'page'             => 'wp360-maintenance-mode',
			'version_constant' => 'WP360_MM_VERSION',
		),
		'360-orbit-staging-guard' => array(
			'name'             => '360 Orbit Staging Guard',
			'basename'         => '360-orbit-staging-guard/360-orbit-staging-guard.php',
			'page'             => 'wp360-staging-guard',
			'version_constant' => 'WP360_SG_VERSION',
		),
	);

	/**
	 * Kurzbeschreibungen der Suite-Plugins (uebersetzbar, deshalb keine Konstante).
	 *
	 * @return array<string, string>
	 */
	private static function descriptions() {
		return array(
			'360-orbit-media-cleaner' => __( 'Finds unused media files and outdated image sizes.', '360-orbit-seo-toolkit' ),
			'360-orbit-nocookie-analytics' => __( 'Cookieless website statistics.', '360-orbit-seo-toolkit' ),
			'360-orbit-header-security' => __( 'HTTP security headers with guided setup.', '360-orbit-seo-toolkit' ),
			'360-orbit-speed-optimizer' => __( 'Caching, compression and cleanup via .htaccess.', '360-orbit-seo-toolkit' ),
			'360-orbit-login-guard' => __( 'Protects the login area from brute-force attacks.', '360-orbit-seo-toolkit' ),
			'360-orbit-security-digest' => __( 'A weekly digest email instead of constant update notices.', '360-orbit-seo-toolkit' ),
			'360-orbit-privacy-toolkit' => __( 'Anonymizes comment IPs and helps with the privacy policy.', '360-orbit-seo-toolkit' ),
			'360-orbit-database-cleaner' => __( 'Relieves the database: autoloaded options, expired transients and old revisions.', '360-orbit-seo-toolkit' ),
			'360-orbit-shortlink-service' => __( 'Short, permanent links whose target you can change at any time.', '360-orbit-seo-toolkit' ),
			'360-orbit-maintenance-mode' => __( 'Maintenance and coming-soon page with the right HTTP status and access exceptions.', '360-orbit-seo-toolkit' ),
			'360-orbit-staging-guard' => __( 'Keeps a staging copy from sending mails, calling services or being indexed.', '360-orbit-seo-toolkit' ),
		);
	}

	/**
	 * Meldet dieses Plugin an der Uebersicht an (Filter 'wp360_orbit_plugins').
	 *
	 * @param mixed $plugins Bisher angemeldete Plugins: Slug => Eintrag.
	 * @return array
	 */
	public static function register_self( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			$plugins = array();
		}
		$plugins['360-orbit-seo-toolkit'] = array(
			'name'             => '360 Orbit SEO Toolkit',
			'basename'         => '360-orbit-seo-toolkit/360-orbit-seo-toolkit.php',
			'page'             => 'wp360-seo-toolkit',
			'version_constant' => 'WP360_ST_VERSION',
			'description'      => __( 'Titles, sitemaps, schema, redirects and content analysis without ads in your dashboard.', '360-orbit-seo-toolkit' ),
		);

		return $plugins;
	}

	/**
	 * Alle Plugins der Suite fuer die Uebersicht: der feste Bestand und alle, die sich
	 * per Filter angemeldet haben (deren Angaben gehen vor).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function all_plugins() {
		$plugins    = self::PLUGINS;
		$registered = apply_filters( 'wp360_orbit_plugins', array() );
		if ( ! is_array( $registered ) ) {
			return $plugins;
		}
		foreach ( $registered as $slug => $entry ) {
			$clean = self::clean_entry( $slug, $entry );
			if ( null === $clean ) {
				continue;
			}
			$plugins[ $slug ] = isset( $plugins[ $slug ] ) ? array_merge( $plugins[ $slug ], $clean ) : $clean;
		}

		return $plugins;
	}

	/**
	 * Prueft einen angemeldeten Eintrag. Ein Plugin darf sich nur unter seinem eigenen
	 * Ordner anmelden, der Rest sind Namen und Seitenkennung.
	 *
	 * @param mixed $slug  Schluessel (Ordnername des Plugins).
	 * @param mixed $entry Angaben des Plugins.
	 * @return array<string, string>|null Bereinigter Eintrag oder null.
	 */
	public static function clean_entry( $slug, $entry ) {
		if ( ! is_string( $slug ) || 1 !== preg_match( '/^360-orbit-[a-z0-9-]+$/', $slug ) || ! is_array( $entry ) ) {
			return null;
		}
		$text = static function ( $value, $max ) {
			return is_string( $value ) ? trim( substr( preg_replace( '/[\x00-\x1F\x7F<>]/', '', $value ), 0, $max ) ) : '';
		};
		$name     = $text( isset( $entry['name'] ) ? $entry['name'] : '', 80 );
		$page     = isset( $entry['page'] ) && is_string( $entry['page'] ) ? $entry['page'] : '';
		$constant = isset( $entry['version_constant'] ) && is_string( $entry['version_constant'] ) ? $entry['version_constant'] : '';
		if ( '' === $name || $slug . '/' . $slug . '.php' !== ( isset( $entry['basename'] ) ? $entry['basename'] : '' ) || 1 !== preg_match( '/^[a-z0-9_-]{1,64}$/', $page ) || 1 !== preg_match( '/^[A-Z][A-Z0-9_]{0,63}$/', $constant ) ) {
			return null;
		}
		$clean = array(
			'name'             => $name,
			'basename'         => $slug . '/' . $slug . '.php',
			'page'             => $page,
			'version_constant' => $constant,
		);
		$description = $text( isset( $entry['description'] ) ? $entry['description'] : '', 300 );
		if ( '' !== $description ) {
			$clean['description'] = $description;
		}

		return $clean;
	}
	/**
	 * WordPress-Version, bis zu der ein Plugin der Suite getestet ist ("Tested up to" aus
	 * seiner readme.txt). Leer, wenn die Datei oder die Angabe fehlt.
	 *
	 * @param string $folder Ordner des Plugins (Free oder Pro).
	 * @return string
	 */
	public static function tested_up_to( $folder ) {
		static $cache = array();
		if ( ! is_string( $folder ) || 1 !== preg_match( '/^360-orbit-[a-z0-9-]+$/', $folder ) ) {
			return '';
		}
		if ( ! isset( $cache[ $folder ] ) ) {
			$cache[ $folder ] = '';
			$readme           = WP_PLUGIN_DIR . '/' . $folder . '/readme.txt';
			if ( is_readable( $readme ) ) {
				$data = get_file_data( $readme, array( 'tested' => 'Tested up to' ) );
				if ( 1 === preg_match( '/^\d+\.\d+(?:\.\d+)?$/', $data['tested'] ) ) {
					$cache[ $folder ] = $data['tested'];
				}
			}
		}

		return $cache[ $folder ];
	}

	/**
	 * Zeile "Getestet bis WordPress x" in der Plugin-Liste, nur fuer dieses Plugin (Free und Pro).
	 *
	 * @param mixed  $meta Bisherige Angaben der Zeile.
	 * @param string $file Basename des Plugins.
	 * @return mixed
	 */
	public static function tested_row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || ! in_array( $file, array( '360-orbit-seo-toolkit/360-orbit-seo-toolkit.php', '360-orbit-seo-toolkit-pro/360-orbit-seo-toolkit-pro.php' ), true ) ) {
			return $meta;
		}
		$tested = self::tested_up_to( dirname( $file ) );
		if ( '' !== $tested ) {
			/* translators: %s: WordPress version number */
			$meta[] = esc_html( sprintf( __( 'Tested up to WordPress %s', '360-orbit-seo-toolkit' ), $tested ) );
		}

		return $meta;
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_parent' ), 5 );
		add_filter( 'wp360_orbit_plugins', array( __CLASS__, 'register_self' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'tested_row_meta' ), 10, 2 );
		add_action( 'admin_post_wp360_orbit_dashboard', array( __CLASS__, 'save_dashboard' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widgets' ) );
	}


	public static function register_parent() {
		global $admin_page_hooks;

		if ( isset( $admin_page_hooks[ self::SLUG ] ) ) {
			return;
		}

		add_menu_page(
			'360 WP Orbit',
			'360 WP Orbit',
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render_overview' ),
			self::ICON,
			58
		);

		// Denselben Slug wie add_menu_page als erste Unterseite registrieren --
		// sonst legt WP dort automatisch einen Duplikat-Eintrag "360 WP Orbit"
		// an, statt ihn wie hier in "Uebersicht" umzubenennen.
		add_submenu_page(
			self::SLUG,
			__( '360 WP Orbit – Overview', '360-orbit-seo-toolkit' ),
			__( 'Overview', '360-orbit-seo-toolkit' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render_overview' )
		);
	}

	/** Option: Kaesten, die zusaetzlich auf dem WordPress-Dashboard stehen. */
	const DASHBOARD_OPTION = 'wp360_orbit_dashboard';

	/** Kennungen der Kaesten, die es beim letzten Speichern der Auswahl gab; spaeter dazugekommene erscheinen auf dem Dashboard. */
	const DASHBOARD_SEEN_OPTION = 'wp360_orbit_dashboard_seen';

	/**
	 * Kaesten der aktiven Plugins fuer die Uebersicht. Jedes Plugin meldet sie
	 * ueber den gemeinsamen Filter `wp360_orbit_panels` an:
	 * Kennung => array( 'title' => Text, 'render' => Callback, 'priority' => Zahl ).
	 * Gleiche Kennung = derselbe Kasten (z. B. "security" von drei Plugins).
	 *
	 * @return array<string,array{title:string,render:callable,priority:int}>
	 */
	public static function panels() {
		$panels = array();
		foreach ( (array) apply_filters( 'wp360_orbit_panels', array() ) as $id => $panel ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) || ! is_array( $panel ) || empty( $panel['title'] ) || ! is_callable( $panel['render'] ?? null ) ) {
				continue;
			}
			$panels[ $id ] = array(
				'title'    => (string) $panel['title'],
				'render'   => $panel['render'],
				'priority' => (int) ( $panel['priority'] ?? 50 ),
			);
		}
		uasort(
			$panels,
			function ( $a, $b ) {
				return $a['priority'] <=> $b['priority'];
			}
		);

		return $panels;
	}

	/** @return string[] Kennungen der Kaesten auf dem WordPress-Dashboard (standardmaessig alle). */
	public static function dashboard_panels() {
		$all  = array_keys( self::panels() );
		$seen = get_option( self::DASHBOARD_SEEN_OPTION );
		// Noch nie gespeichert (auch nach dem frueheren Standard „aus“): alle Kaesten.
		if ( ! is_array( $seen ) ) {
			return $all;
		}
		$ids = get_option( self::DASHBOARD_OPTION, array() );
		$ids = is_array( $ids ) ? array_filter( $ids, 'is_string' ) : array();

		return array_values( array_unique( array_merge( array_intersect( $all, $ids ), array_diff( $all, $seen ) ) ) );
	}

	/** Speichert, welche Kaesten auf dem WordPress-Dashboard stehen. */
	public static function save_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp360_orbit_dashboard' );
		$wanted = isset( $_POST['panels'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['panels'] ) ) : array();
		update_option( self::DASHBOARD_OPTION, array_values( array_intersect( $wanted, array_keys( self::panels() ) ) ), false );
		update_option( self::DASHBOARD_SEEN_OPTION, array_keys( self::panels() ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&wp360_dashboard_saved=1' ) );
		exit;
	}

	/** Gewaehlte Kaesten als Widgets auf dem WordPress-Dashboard, nur fuer Administratoren. */
	public static function dashboard_widgets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$panels = self::panels();
		foreach ( self::dashboard_panels() as $id ) {
			if ( isset( $panels[ $id ] ) ) {
				wp_add_dashboard_widget( 'wp360_orbit_' . $id, esc_html( $panels[ $id ]['title'] ), $panels[ $id ]['render'] );
			}
		}
	}

	/** Kaesten oben auf der Uebersicht, darunter die Wahl fuer das WordPress-Dashboard. */
	private static function render_panels() {
		$panels = self::panels();
		if ( ! $panels ) {
			return;
		}
		$on_dashboard = self::dashboard_panels();
		?>
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(380px,1fr));gap:16px;max-width:1200px;margin:16px 0">
			<?php foreach ( $panels as $panel ) { ?>
				<div class="card" style="max-width:none;margin:0;padding:12px 16px">
					<h2 style="margin-top:0"><?php echo esc_html( $panel['title'] ); ?></h2>
					<?php call_user_func( $panel['render'] ); ?>
				</div>
			<?php } ?>
		</div>
		<?php if ( isset( $_GET['wp360_dashboard_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur eine Meldung. ?>
			<div class="notice notice-success inline" style="max-width:1200px"><p><?php esc_html_e( 'Saved.', '360-orbit-seo-toolkit' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 24px">
			<input type="hidden" name="action" value="wp360_orbit_dashboard">
			<?php wp_nonce_field( 'wp360_orbit_dashboard' ); ?>
			<strong><?php esc_html_e( 'Also show on the WordPress dashboard:', '360-orbit-seo-toolkit' ); ?></strong>
			<?php foreach ( $panels as $id => $panel ) { ?>
				<label style="margin-left:12px"><input type="checkbox" name="panels[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $on_dashboard, true ) ); ?>> <?php echo esc_html( $panel['title'] ); ?></label>
			<?php } ?>
			<button type="submit" class="button" style="margin-left:12px"><?php esc_html_e( 'Save', '360-orbit-seo-toolkit' ); ?></button>
		</form>
		<?php
	}

	public static function render_overview() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$descriptions = self::descriptions();
		?>
		<div class="wrap">
			<h1>360 WP Orbit</h1>
			<p><?php esc_html_e( 'Small tools for everyday WordPress work — an overview of all installed plugins of the suite.', '360-orbit-seo-toolkit' ); ?></p>
			<?php self::render_panels(); ?>
			<h2><?php esc_html_e( 'Plugins and settings', '360-orbit-seo-toolkit' ); ?></h2>
			<table class="widefat striped" style="max-width:1200px">
				<tbody>
					<?php foreach ( self::all_plugins() as $slug => $plugin ) : ?>
						<?php
						// Free und Pro sind getrennte Plugin-Ordner ("{slug}" bzw. "{slug}-pro",
						// siehe BuildProPlugin) -- welche der beiden Varianten aktiv ist,
						// steuert sowohl den Aktiv-Status als auch das Free/Pro-Kuerzel unten.
						// Seiten-Slug und Versionskonstante sind bei beiden Varianten gleich.
						$free_active = is_plugin_active( $plugin['basename'] );
						$pro_active  = is_plugin_active( $slug . '-pro/' . $slug . '-pro.php' );
						$active      = $free_active || $pro_active;
						// Nur installierte und aktive Plugins der Suite anzeigen -- keine
						// Hinweise auf weitere Produkte (WordPress.org-Richtlinie 11:
						// keine Werbung im Dashboard).
						if ( ! $active ) {
							continue;
						}
						?>
						<tr>
							<td>
								<strong><?php echo esc_html( $plugin['name'] ); ?></strong>
								<?php if ( $active ) : ?>
									<span class="button button-small" style="pointer-events:none;vertical-align:2px;min-height:0;line-height:1.6;padding:0 6px"><?php echo $pro_active ? 'Pro' : 'Free'; ?></span>
								<?php endif; ?>
								<?php if ( $active && defined( $plugin['version_constant'] ) ) : ?>
									<span style="color:#787c82"> · <?php /* translators: %s: plugin version number */ echo esc_html( sprintf( __( 'Version %s', '360-orbit-seo-toolkit' ), constant( $plugin['version_constant'] ) ) ); ?></span>
								<?php endif; ?>
								<?php $tested = $active ? self::tested_up_to( $pro_active ? $slug . '-pro' : $slug ) : ''; ?>
								<?php if ( '' !== $tested ) : ?>
									<span style="color:#787c82"> · <?php /* translators: %s: WordPress version number */ echo esc_html( sprintf( __( 'Tested up to WordPress %s', '360-orbit-seo-toolkit' ), $tested ) ); ?></span>
								<?php endif; ?>
								<br><span class="description"><?php echo esc_html( isset( $plugin['description'] ) ? $plugin['description'] : ( $descriptions[ $slug ] ?? '' ) ); ?></span>
								<?php if ( $active ) : ?>
									<?php
									// Gesundheitscheck (README "Suite-übergreifend"): jedes aktive
									// Plugin traegt ueber diesen EINEN gemeinsamen (nicht
									// plugin-praefigierten) Filter optional 1-2 Kurzzeilen bei --
									// rein lesend, nichts wird hier ausgeloest.
									$health = array_filter( (array) apply_filters( 'wp360_orbit_health', array(), $slug ) );
									if ( $health ) :
										?>
										<br><span class="description" style="color:#787c82"><?php echo esc_html( implode( ' · ', $health ) ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td style="text-align:right;white-space:nowrap">
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $plugin['page'] ) ); ?>"><?php esc_html_e( 'Open settings', '360-orbit-seo-toolkit' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
