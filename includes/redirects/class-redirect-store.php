<?php

/**
 * Tabelle der Weiterleitungen (SPEC-seo-toolkit-redirects.md, Abschnitt 7).
 *
 * - ensure() (Database::ensure() liest eine Option ohne Autoload) nur im
 *   Backend, beim Schreiben und beim Aktivieren, nie im Frontend.
 * - Zaehler `wp360_st_redirect_counts` (exakt/regex) mit Autoload, existiert
 *   immer (eine fehlende Option kostet sonst eine Abfrage je Aufruf); nach
 *   jedem Schreiben aus der Tabelle neu gezaehlt. Eigene Option, nicht in
 *   `wp360_st_settings` (deren Aenderung macht die Sitemaps ungueltig).
 * - Nach Anlegen/Aendern wird die Quelle aus Seiten-Caches (Speed Optimizer,
 *   WP Rocket) entfernt, sonst liefert der Cache die alte Seite statt der
 *   Weiterleitung.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirect_Store {

	const TABLE = 'redirects';

	const VERSION = '1';

	const COUNTS_OPTION = 'wp360_st_redirect_counts';

	/** Herkunft einer Regel. */
	const ORIGINS = array( 'manual', 'slug', '404', 'import', 'trash' );

	/** @var bool Viele Regeln am Stueck: Zaehler und Caches erst am Ende (bulk()). */
	private static $bulk = false;

	/**
	 * Viele Regeln am Stueck schreiben (CSV-Import): Zaehler und Seiten-Caches
	 * werden je Zeile uebersprungen und beim Ausschalten einmal erneuert.
	 *
	 * @param bool $on An oder aus.
	 */
	public static function bulk( $on ) {
		$was        = self::$bulk;
		self::$bulk = (bool) $on;
		if ( $was && ! $on ) {
			self::refresh_counts();
		}
	}

	/** @return bool Tabelle auf dem Stand. */
	public static function ensure() {
		return Wp360_Seo_Toolkit_Database::ensure(
			self::TABLE,
			self::VERSION,
			"id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
source varchar(2000) NOT NULL DEFAULT '',
source_hash char(32) NOT NULL DEFAULT '',
match_type varchar(10) NOT NULL DEFAULT 'exact',
case_sensitive tinyint(1) NOT NULL DEFAULT 0,
target_type varchar(10) NOT NULL DEFAULT 'url',
target varchar(2000) NOT NULL DEFAULT '',
status_code smallint(5) unsigned NOT NULL DEFAULT 301,
keep_query tinyint(1) NOT NULL DEFAULT 0,
group_id bigint(20) unsigned NULL DEFAULT NULL,
enabled tinyint(1) NOT NULL DEFAULT 1,
origin varchar(20) NOT NULL DEFAULT 'manual',
note varchar(500) NOT NULL DEFAULT '',
hits bigint(20) unsigned NOT NULL DEFAULT 0,
last_hit datetime NULL DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY source_hash (source_hash),
KEY enabled (enabled)"
		);
	}

	/** @return string Voller Tabellenname. */
	public static function table() {
		return Wp360_Seo_Toolkit_Database::table( self::TABLE );
	}

	/** Aktivieren: Tabelle anlegen, Zaehler aus der Tabelle (z. B. nach Neuinstallation mit erhaltenen Regeln). */
	public static function install() {
		self::ensure();
		self::refresh_counts();
		Wp360_Seo_Toolkit_404_Monitor::ensure();
	}

	/** @return array{exact: int, regex: int} Zaehler (Autoload, ohne Abfrage im Frontend). */
	public static function counts() {
		$counts = get_option( self::COUNTS_OPTION );

		return array(
			'exact' => (int) ( is_array( $counts ) ? ( $counts['exact'] ?? 0 ) : 0 ),
			'regex' => (int) ( is_array( $counts ) ? ( $counts['regex'] ?? 0 ) : 0 ),
		);
	}

	/** Zaehler aus der Tabelle neu bestimmen (nur eingeschaltete Regeln). */
	public static function refresh_counts() {
		global $wpdb;
		$counts = array(
			'exact' => 0,
			'regex' => 0,
		);
		$table  = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, fester Name.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT match_type, COUNT(*) AS n FROM %i WHERE enabled = 1 GROUP BY match_type', $table ) ) as $row ) {
				if ( 'exact' === $row->match_type ) {
					$counts['exact'] += (int) $row->n;
				}
			}
			// Muster-Liste neu schreiben (Free seit 1.0.2); Pro nimmt ausgeschaltete Gruppen heraus.
			$counts = Wp360_Seo_Toolkit_Redirect_Pattern_Rules::counts( $counts );
		}
		update_option( self::COUNTS_OPTION, $counts, true );
	}

	/**
	 * Kandidaten zum Index-Schluessel (eine indizierte Abfrage).
	 *
	 * @param string $hash Matcher::key().
	 * @return array<int, array>
	 */
	public static function candidates( $hash ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, eine Abfrage je Aufruf.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE source_hash = %s AND enabled = 1 AND match_type = 'exact'", $table, $hash ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param int $id Regel.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Regeln, die fuer die Pruefung beim Speichern zaehlen: Quelle gleich dem
	 * Ziel oder Ziel gleich der Quelle der neuen Regel.
	 *
	 * @param string $source_path Normalisierte Quelle (Pfad).
	 * @param string $target_path Normalisiertes internes Ziel oder leer.
	 * @param int    $exclude     Eigene ID.
	 * @return array<int, array{source_path: string, target_path: string}>
	 */
	public static function related( $source_path, $target_path, $exclude = 0 ) {
		global $wpdb;
		$table  = self::table();
		$hashes = array( Wp360_Seo_Toolkit_Redirect_Matcher::key( $source_path ) );
		if ( '' !== $target_path ) {
			$hashes[] = Wp360_Seo_Toolkit_Redirect_Matcher::key( $target_path );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target_type, target FROM %i WHERE id <> %d AND enabled = 1 AND ( source_hash IN (%s, %s) OR ( target_type = 'url' AND target = %s ) )", $table, (int) $exclude, $hashes[0], $hashes[1] ?? $hashes[0], $source_path ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'source_path' => explode( '?', (string) $row['source'], 2 )[0],
				'target_path' => 'url' === $row['target_type'] && 0 === strpos( (string) $row['target'], '/' ) ? explode( '?', (string) $row['target'], 2 )[0] : '',
			);
		}

		return $out;
	}

	/**
	 * Regel anlegen oder aendern.
	 *
	 * @param array $data Bereinigte Spalten.
	 * @param int   $id   0 = neu.
	 * @return int ID oder 0.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		self::ensure();
		$now  = current_time( 'mysql', true );
		$data = array_merge( $data, array( 'updated_at' => $now ) );
		if ( $id ) {
			$old = self::get( $id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$ok = false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
			if ( $old ) {
				self::purge( (string) $old['source'] );
			}
		} else {
			$data['created_at'] = $now;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$ok = false !== $wpdb->insert( self::table(), $data );
			$id = $ok ? (int) $wpdb->insert_id : 0;
		}
		if ( self::$bulk ) {
			return $ok ? (int) $id : 0;
		}
		self::refresh_counts();
		if ( $ok && isset( $data['source'] ) ) {
			self::purge( (string) $data['source'] );
		}
		if ( $ok && 'exact' !== ( $data['match_type'] ?? 'exact' ) ) {
			Wp360_Seo_Toolkit_Redirect_Pattern_Rules::purge_all();
		}

		return $ok ? (int) $id : 0;
	}

	/**
	 * @param array<int, int> $ids     Regeln.
	 * @param bool            $enabled An oder aus.
	 */
	public static function set_enabled( array $ids, $enabled ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		// Muster-Regeln nur bis zur Grenze von 200 eingeschalteten.
		$ids = $enabled ? Wp360_Seo_Toolkit_Redirect_Pattern_Rules::allow_enable( $ids ) : $ids;
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je ID, Bedingung fest.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET enabled = %d, updated_at = %s WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", array_merge( array( $table, $enabled ? 1 : 0, current_time( 'mysql', true ) ), $ids ) ) );
		self::refresh_counts();
		foreach ( $ids as $id ) {
			$row = self::get( $id );
			if ( $row ) {
				self::purge( (string) $row['source'] );
			}
		}
	}

	/** @param array<int, int> $ids Regeln. */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je ID.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", array_merge( array( $table ), $ids ) ) );
		self::refresh_counts();
	}

	/**
	 * Treffer zaehlen (eine kleine Abfrage nur bei Treffern).
	 *
	 * @param int $id Regel.
	 */
	public static function hit( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d", $table, current_time( 'mysql', true ), (int) $id ) );
	}

	/**
	 * Quelle aus Seiten-Caches entfernen.
	 *
	 * @param string $source Gespeicherte Quelle (Pfad, ggf. mit Query).
	 */
	public static function purge( $source ) {
		$url = home_url( explode( '?', (string) $source, 2 )[0] );
		if ( class_exists( 'Wp360_Speed_Optimizer_Page_Cache' ) && method_exists( 'Wp360_Speed_Optimizer_Page_Cache', 'purge_url' ) ) {
			Wp360_Speed_Optimizer_Page_Cache::purge_url( $url, false );
			Wp360_Speed_Optimizer_Page_Cache::purge_url( trailingslashit( $url ), false );
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( array( $url, trailingslashit( $url ) ) );
		}

		/**
		 * Eine Weiterleitung fuer diese Adresse wurde angelegt oder geaendert (fuer andere Seiten-Caches).
		 *
		 * @param string $url Adresse der Quelle.
		 */
		do_action( 'wp360_st_redirect_changed', $url );
	}
}
