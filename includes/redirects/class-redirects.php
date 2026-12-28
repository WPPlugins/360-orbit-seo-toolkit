<?php

/**
 * Modul `redirects` (SPEC-seo-toolkit-redirects.md).
 *
 * - Ohne eingeschaltete Regeln (Zaehler mit Autoload, keine Abfrage) haengt
 *   sich das Modul gar nicht in den Request.
 * - Stumm bei Konflikt und Notausschalter (`WP360_ST_DISABLE` ueber
 *   may_output(), zusaetzlich `WP360_ST_DISABLE_REDIRECTS`). Reiter und
 *   Verwaltung bleiben nutzbar.
 * - Plugin Redirection ist kein SEO-Plugin (kein Konflikt): nur ein Hinweis im Reiter.
 * - Regeln bei Adressaenderung und der Hinweis beim Papierkorb sind Daten,
 *   keine Ausgabe: Sie laufen auch bei Konflikt (abschaltbar).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirects {

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'redirects', self::defaults(), array( __CLASS__, 'sanitize' ) );
		Wp360_Seo_Toolkit_Slug_Watcher::init();
		Wp360_Seo_Toolkit_Trash_Notice::init();
		Wp360_Seo_Toolkit_Redirect_Pattern_Rules::init();
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Redirects_Tab::init();
			Wp360_Seo_Toolkit_404_Tab::init();
			// Tabellen und Zaehler nur im Backend sicherstellen (Database::ensure() kostet eine Abfrage).
			add_action( 'admin_init', array( __CLASS__, 'ensure' ) );
			add_action( 'wp360_st_overview_boxes', array( 'Wp360_Seo_Toolkit_404_Monitor', 'overview_box' ) );
			add_filter( 'wp360_st_module_status', array( __CLASS__, 'status' ), 10, 2 );
		}
		if ( ! self::active() ) {
			return;
		}
		// Arbeitet nur auf 404-Seiten (keine Abfrage auf anderen Seiten).
		Wp360_Seo_Toolkit_404_Monitor::init();
		$counts = Wp360_Seo_Toolkit_Redirect_Store::counts();
		if ( $counts['exact'] + $counts['regex'] > 0 ) {
			Wp360_Seo_Toolkit_Redirect_Handler::init();
		}
	}

	/** @return bool Weiterleitungen werden ausgefuehrt (keine Notausschalter, kein Konflikt). */
	public static function active() {
		return ! ( defined( 'WP360_ST_DISABLE_REDIRECTS' ) && WP360_ST_DISABLE_REDIRECTS ) && Wp360_Seo_Toolkit_Plugin::may_output( 'redirects' );
	}

	public static function ensure() {
		if ( false === get_option( Wp360_Seo_Toolkit_Redirect_Store::COUNTS_OPTION ) ) {
			Wp360_Seo_Toolkit_Redirect_Store::install();
		} else {
			Wp360_Seo_Toolkit_Redirect_Store::ensure();
		}
		Wp360_Seo_Toolkit_404_Monitor::ensure();
	}

	/**
	 * Kurzstatus in der Uebersicht.
	 *
	 * @param string $status Bisher.
	 * @param string $id     Modul.
	 * @return string
	 */
	public static function status( $status, $id ) {
		if ( 'redirects' !== $id ) {
			return $status;
		}
		$counts = Wp360_Seo_Toolkit_Redirect_Store::counts();
		$active = $counts['exact'] + $counts['regex'];

		/* translators: %s: number of active redirects */
		return sprintf( _n( '%s active redirect', '%s active redirects', $active, '360-orbit-seo-toolkit' ), number_format_i18n( $active ) );
	}

	/** @return array Standardwerte. */
	public static function defaults() {
		return array(
			// Aufrufe je Regel zaehlen (eine kleine Abfrage nur bei Treffern).
			'count_hits' => true,
			// Bei Adressaenderung automatisch eine 301 anlegen.
			'auto_slug'   => true,
			// 404-Monitor und typische Bot-Proben ausblenden.
			'monitor'     => true,
			'hide_probes' => true,
			// 404-Monitor: Aufbewahrung in Tagen (0 = ohne Grenze) und Ausschlussliste (P2).
			'retention'   => 0,
			'exclude'     => '',
		);
	}

	/**
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$out = array(
			'count_hits'  => (bool) ( $values['count_hits'] ?? true ),
			'auto_slug'   => (bool) ( $values['auto_slug'] ?? true ),
			'monitor'     => (bool) ( $values['monitor'] ?? true ),
			'hide_probes' => (bool) ( $values['hide_probes'] ?? true ),
			'retention'   => min( 3650, max( 0, (int) ( $values['retention'] ?? 0 ) ) ),
			'exclude'     => is_string( $values['exclude'] ?? null ) ? sanitize_textarea_field( $values['exclude'] ) : '',
		);

		return $out;
	}

	/** @return bool Plugin Redirection ist aktiv. */
	public static function redirection_active() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( 'redirection/redirection.php', $active, true ) ) {
			return true;
		}

		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )['redirection/redirection.php'] );
	}
}
