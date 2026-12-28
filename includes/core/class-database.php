<?php

/**
 * Eigene Tabellen der Module (SPEC-seo-toolkit-core.md, Abschnitt 3).
 *
 * Die Module legen ihre Tabellen nicht selbst an, sondern ueber ensure():
 * dbDelta() mit Versionsmerker je Tabelle, Wiederholsperre nach einem
 * Fehlschlag. Die Liste der angelegten Tabellen dient uninstall.php, das sie
 * nur entfernt, wenn „Beim Loeschen alle SEO-Daten entfernen“ an ist.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Database {

	/** Option mit Tabellen-Kurzname => Schema-Version (ohne Autoload). */
	const VERSIONS_OPTION = 'wp360_st_db_versions';

	const RETRY_PREFIX = 'wp360_st_db_retry_';

	/**
	 * Voller Tabellenname zum Kurznamen.
	 *
	 * @param string $name Kurzname ohne Praefix, z. B. 'redirects'.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'wp360_st_' . $name;
	}

	/**
	 * Legt eine Tabelle an oder aktualisiert sie, wenn ihre Version veraltet ist.
	 *
	 * @param string $name    Kurzname ohne Praefix.
	 * @param string $version Schema-Version.
	 * @param string $columns Spalten- und Schluessel-Definition (ohne CREATE TABLE und Zeichensatz), im dbDelta-Format.
	 * @return bool Tabelle ist auf dem Stand.
	 */
	public static function ensure( $name, $version, $columns ) {
		$versions = get_option( self::VERSIONS_OPTION, array() );
		$versions = is_array( $versions ) ? $versions : array();
		if ( ( $versions[ $name ] ?? null ) === $version ) {
			return true;
		}
		if ( get_transient( self::RETRY_PREFIX . $name ) ) {
			return false;
		}

		global $wpdb;
		$table = self::table( $name );
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) {$wpdb->get_charset_collate()};" );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Pruefung der eigenen Tabelle.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			set_transient( self::RETRY_PREFIX . $name, 1, HOUR_IN_SECONDS );
			return false;
		}

		$versions[ $name ] = $version;
		update_option( self::VERSIONS_OPTION, $versions, false );

		return true;
	}

	/** @return array<int, string> Volle Namen aller angelegten Tabellen. */
	public static function tables() {
		$versions = get_option( self::VERSIONS_OPTION, array() );

		return array_map( array( __CLASS__, 'table' ), array_keys( is_array( $versions ) ? $versions : array() ) );
	}
}
