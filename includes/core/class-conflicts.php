<?php

/**
 * Erkennung anderer SEO-Plugins (SPEC-seo-toolkit-core.md, Abschnitt 6).
 *
 * Laeuft ein anderes SEO-Plugin, bleiben alle Module mit Ausgabe auf der
 * Website stumm (auch Weiterleitungen), ausser fuer ein Modul ist „Trotz …
 * ausgeben“ eingeschaltet. Backend, Analyse und Import bleiben nutzbar.
 *
 * Gelesen wird bei jedem Aufruf aus `active_plugins` (Autoload, ohne eigene
 * Abfrage). Nach dem Deaktivieren des anderen Plugins gilt deshalb ab dem
 * naechsten Aufruf wieder die normale Ausgabe.
 *
 * detect() und silences() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Conflicts {

	/**
	 * Erkannte Plugins: Name => Hauptdateien (Free und Pro). Bestaetigt in den
	 * Spikes T1/T2; AIOSEO Pro, SEOPress Pro, Yoast Premium und Squirrly aus der
	 * Dokumentation der Hersteller.
	 */
	const PLUGINS = array(
		'Yoast SEO'         => array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ),
		'Rank Math'         => array( 'seo-by-rank-math/rank-math.php' ),
		'All in One SEO'    => array( 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ),
		'SEOPress'          => array( 'wp-seopress/seopress.php', 'wp-seopress-pro/seopress-pro.php' ),
		'The SEO Framework' => array( 'autodescription/autodescription.php' ),
		'Slim SEO'          => array( 'slim-seo/slim-seo.php' ),
		'Squirrly SEO'      => array( 'squirrly-seo/squirrly.php' ),
	);

	/** Module mit Ausgabe auf der Website. */
	const OUTPUT_MODULES = array( 'meta', 'sitemaps', 'schema', 'redirects' );

	/** Merker: Hinweis in der Plugin-Liste fuer diese Kombination schon gezeigt. */
	const NOTICE_OPTION = 'wp360_st_conflict_notice';

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'plugin_list_notice' ) );
	}

	/**
	 * Aktive SEO-Plugins aus einer Liste aktiver Hauptdateien. Reine Logik.
	 *
	 * @param array<int, string> $active Aktive Hauptdateien.
	 * @return array<int, string> Namen in fester Reihenfolge.
	 */
	public static function detect( array $active ) {
		$found = array();
		foreach ( self::PLUGINS as $name => $basenames ) {
			if ( array_intersect( $basenames, $active ) ) {
				$found[] = $name;
			}
		}

		return $found;
	}

	/**
	 * Bleibt ein Modul wegen eines Konflikts stumm? Reine Logik.
	 *
	 * @param string             $module    Modul-ID.
	 * @param array<int, string> $conflicts Erkannte Plugins.
	 * @param array              $overrides Modul => „trotzdem ausgeben“.
	 * @return bool
	 */
	public static function silences( $module, array $conflicts, array $overrides ) {
		if ( ! $conflicts || ! in_array( $module, self::OUTPUT_MODULES, true ) ) {
			return false;
		}

		return empty( $overrides[ $module ] );
	}

	/** @return array<int, string> Aktive Hauptdateien dieser Website, im Netzwerk auch netzwerkweit aktive. */
	public static function active_basenames() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		return array_values( array_filter( $active, 'is_string' ) );
	}

	/** @return array<int, string> Gerade aktive andere SEO-Plugins. */
	public static function found() {
		return self::detect( self::active_basenames() );
	}

	/**
	 * Ob ein Modul gerade wegen eines Konflikts stumm ist.
	 *
	 * @param string $module Modul-ID.
	 * @return bool
	 */
	public static function is_silenced( $module ) {
		return self::silences( $module, self::found(), (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'conflict_override' ) );
	}

	/**
	 * Hinweis mit Import-Angebot, einmal je Kombination in der Plugin-Liste.
	 * Auf den eigenen Seiten zeigt ihn die Uebersicht; sonst nirgends.
	 */
	public static function plugin_list_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return;
		}
		$found = self::found();
		if ( ! $found ) {
			return;
		}
		$signature = implode( '|', $found );
		if ( get_option( self::NOTICE_OPTION ) === $signature ) {
			return;
		}
		update_option( self::NOTICE_OPTION, $signature, false );

		echo '<div class="notice notice-warning is-dismissible"><p>' . wp_kses_post( self::message( $found ) ) . '</p></div>';
	}

	/**
	 * Text des Hinweises.
	 *
	 * @param array<int, string> $found Erkannte Plugins.
	 * @return string HTML.
	 */
	public static function message( array $found ) {
		return sprintf(
			/* translators: 1: names of the other SEO plugins, 2: link to the import */
			esc_html__( 'SEO Toolkit stays silent on your website while %1$s is active, so nothing is output twice. Settings, analysis and import keep working. %2$s', '360-orbit-seo-toolkit' ),
			'<strong>' . esc_html( implode( ', ', $found ) ) . '</strong>',
			'<a href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'import' ) ) . '">' . esc_html__( 'Take over the data now', '360-orbit-seo-toolkit' ) . '</a>'
		);
	}
}
