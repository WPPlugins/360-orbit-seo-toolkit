<?php

/**
 * Migrationen des Einstellungs- und Datenstands (SPEC-seo-toolkit-core.md, Abschnitt 3).
 *
 * Schritte laufen nur im Backend (admin_init) und in WP-CLI, nie im Frontend.
 * Ein Schritt, der false liefert, wird nicht abgehakt; danach sperrt eine
 * Wiederholsperre fuer eine Stunde, dann folgt der naechste Versuch (wie
 * Prefix_Migration in den Geschwister-Plugins).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Migrations {

	const VERSION_OPTION = 'wp360_st_migration_version';

	const RETRY_TRANSIENT = 'wp360_st_migration_retry';

	/** Aktueller Stand; jeder Schritt in steps() hat eine hoehere Nummer. */
	const TARGET = 2;

	/**
	 * Schritte: Nummer => Methode dieser Klasse. Schritt 1 legt nur den Stand fest.
	 *
	 * @return array<int, string>
	 */
	public static function steps() {
		return array(
			1 => 'step_1_initial',
			2 => 'step_2_ai_capability',
		);
	}

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ) );
	}

	public static function maybe_run() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::TARGET || get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}
		self::run();
	}

	/**
	 * Fuehrt alle offenen Schritte aus.
	 *
	 * @return bool Alle Schritte erfolgreich.
	 */
	public static function run() {
		$current = (int) get_option( self::VERSION_OPTION, 0 );
		foreach ( self::pending( $current, self::steps() ) as $number => $method ) {
			if ( false === call_user_func( array( __CLASS__, $method ) ) ) {
				set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
				return false;
			}
			update_option( self::VERSION_OPTION, $number, true );
			Wp360_Seo_Toolkit_Settings::reset_cache();
		}

		return true;
	}

	/**
	 * Offene Schritte in aufsteigender Reihenfolge. Reine Logik.
	 *
	 * @param int                $current Erledigter Stand.
	 * @param array<int, string> $steps   Alle Schritte.
	 * @return array<int, string>
	 */
	public static function pending( $current, array $steps ) {
		ksort( $steps );

		return array_filter( $steps, static fn ( $number ) => $number > $current, ARRAY_FILTER_USE_KEY );
	}

	/** @return bool */
	private static function step_1_initial() {
		Wp360_Seo_Toolkit_Settings::ensure_defaults();

		return true;
	}

	/**
	 * 1.1: neues Recht `wp360_st_use_ai` fuer die Standardrollen (bei einer
	 * Neuinstallation vergibt es schon seed_defaults()).
	 *
	 * @return bool
	 */
	private static function step_2_ai_capability() {
		foreach ( Wp360_Seo_Toolkit_Roles::DEFAULTS[ Wp360_Seo_Toolkit_Roles::USE_AI ] as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				$role->add_cap( Wp360_Seo_Toolkit_Roles::USE_AI );
			}
		}

		return true;
	}
}
