<?php

/**
 * Protokoll der Importlaeufe (SPEC-seo-toolkit-import.md, Abschnitt 5).
 *
 * - Eine Zeile je Feld und Lauf (eindeutig ueber Lauf, Objektart, Objekt,
 *   Feld): Ein fortgesetztes Paket findet die schon bearbeiteten Felder und
 *   ueberspringt sie, statt den eben uebernommenen Wert als „vorherigen“ zu
 *   protokollieren oder als „belegt“ zu zaehlen.
 * - Probelauf und Import schreiben dieselben Zeilen; daraus kommen Zaehlung
 *   und Bericht. Rueckgaengig liest nur die Zeilen `imported` des letzten Imports.
 * - Status: imported (beim Probelauf: wuerde uebernommen), skipped (Feld schon
 *   belegt, Duplikat), untranslatable (Variablen entfernt), error, info.
 * - Zeilen aelter als 30 Tage werden geloescht.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Log {

	const TABLE = 'import_log';

	const VERSION = '1';

	/** Aufbewahrung in Tagen. */
	const KEEP_DAYS = 30;

	const STATUSES = array( 'imported', 'skipped', 'untranslatable', 'error', 'info' );

	/** Interner Status: Kopie eines Einstellungs-Abschnitts vor dem Import (nicht im Bericht). */
	const BACKUP = 'backup';

	/** @return bool Tabelle auf dem Stand. */
	public static function ensure() {
		return Wp360_Seo_Toolkit_Database::ensure(
			self::TABLE,
			self::VERSION,
			"id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
run_id varchar(16) NOT NULL DEFAULT '',
area varchar(10) NOT NULL DEFAULT '',
object_type varchar(10) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
field varchar(150) NOT NULL DEFAULT '',
status varchar(15) NOT NULL DEFAULT '',
had_value tinyint(1) NOT NULL DEFAULT 0,
previous longtext NULL,
detail text NULL,
ref_id bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY entry (run_id,object_type,object_id,field),
KEY run_status (run_id,status),
KEY created_at (created_at)"
		);
	}

	/** @return string Voller Tabellenname. */
	public static function table() {
		return Wp360_Seo_Toolkit_Database::table( self::TABLE );
	}

	/**
	 * Felder eines Objekts, die dieser Lauf schon bearbeitet hat.
	 *
	 * @param string $run_id Lauf.
	 * @param string $type   Objektart.
	 * @param int    $id     Objekt.
	 * @return array<string, string> Feld => Status.
	 */
	public static function done_fields( $run_id, $type, $id ) {
		global $wpdb;
		$table = self::table();
		$out   = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT field, status FROM %i WHERE run_id = %s AND object_type = %s AND object_id = %d", $table, $run_id, $type, (int) $id ) ) as $row ) {
			$out[ (string) $row->field ] = (string) $row->status;
		}

		return $out;
	}

	/**
	 * Status einer vorhandenen Zeile nachtragen (Schreiben fehlgeschlagen, ID der angelegten Weiterleitung).
	 *
	 * @param string $run_id Lauf.
	 * @param string $type   Objektart.
	 * @param int    $id     Objekt.
	 * @param string $field  Feld.
	 * @param string $status Status.
	 * @param string $detail Hinweis.
	 * @param int    $ref_id Verweis (Weiterleitung).
	 */
	public static function mark( $run_id, $type, $id, $field, $status, $detail = '', $ref_id = 0 ) {
		global $wpdb;
		$data = array(
			'status' => (string) $status,
			'detail' => mb_substr( (string) $detail, 0, 2000 ),
			'ref_id' => (int) $ref_id,
		);
		if ( $ref_id ) {
			// Zeitpunkt nach dem Anlegen: Rueckgaengig erkennt eine seither bearbeitete Regel an updated_at.
			$data['created_at'] = current_time( 'mysql', true );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->update(
			self::table(),
			$data,
			array(
				'run_id'      => (string) $run_id,
				'object_type' => (string) $type,
				'object_id'   => (int) $id,
				'field'       => (string) $field,
			)
		);
	}

	/**
	 * Zeile eintragen (eine schon vorhandene bleibt, wie sie ist).
	 *
	 * @param array $row run_id, area, object_type, object_id, field, status, had_value, previous, detail, ref_id.
	 */
	public static function add( array $row ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (run_id, area, object_type, object_id, field, status, had_value, previous, detail, ref_id, created_at) VALUES (%s, %s, %s, %d, %s, %s, %d, %s, %s, %d, %s)',
				$table,
				(string) $row['run_id'],
				(string) $row['area'],
				(string) $row['object_type'],
				(int) ( $row['object_id'] ?? 0 ),
				mb_substr( (string) $row['field'], 0, 150 ),
				(string) $row['status'],
				! empty( $row['had_value'] ) ? 1 : 0,
				(string) ( $row['previous'] ?? '' ),
				mb_substr( (string) ( $row['detail'] ?? '' ), 0, 2000 ),
				(int) ( $row['ref_id'] ?? 0 ),
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Zaehlung je Bereich und Status.
	 *
	 * @param string $run_id Lauf.
	 * @return array<string, array<string, int>>
	 */
	public static function counts( $run_id ) {
		global $wpdb;
		$table = self::table();
		$out   = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT area, status, COUNT(*) AS n FROM %i WHERE run_id = %s GROUP BY area, status", $table, $run_id ) ) as $row ) {
			$out[ (string) $row->area ][ (string) $row->status ] = (int) $row->n;
		}

		return $out;
	}

	/**
	 * Zeilen eines Laufs ab einer ID.
	 *
	 * @param string      $run_id Lauf.
	 * @param int         $after  Letzte Zeile.
	 * @param int         $limit  Anzahl.
	 * @param string|null $status Nur dieser Status.
	 * @return array<int, array>
	 */
	public static function rows( $run_id, $after, $limit, $status = null ) {
		global $wpdb;
		$table = self::table();
		if ( null === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE run_id = %s AND id > %d ORDER BY id ASC LIMIT %d", $table, $run_id, (int) $after, (int) $limit ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE run_id = %s AND status = %s AND id > %d ORDER BY id ASC LIMIT %d", $table, $run_id, $status, (int) $after, (int) $limit ), ARRAY_A );
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Alle Zeilen loeschen, ausser denen der genannten Laeufe.
	 *
	 * @param array<int, string> $keep Laeufe, die bleiben.
	 */
	public static function delete_except( array $keep ) {
		global $wpdb;
		$table = self::table();
		$keep  = array_values( array_filter( array_map( 'strval', $keep ) ) );
		if ( ! $keep ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, fester Name.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je Lauf.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE run_id NOT IN (" . implode( ',', array_fill( 0, count( $keep ), '%s' ) ) . ")", array_merge( array( $table ), $keep ) ) );
	}

	/** Zeilen aelter als 30 Tage loeschen. */
	public static function cleanup() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at < %s", $table, gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Vorheriger Wert fuer das Protokoll.
	 *
	 * @param mixed $value Wert.
	 * @return string
	 */
	public static function pack( $value ) {
		return serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- eigenes Protokoll, wird ohne Klassen gelesen.
	}

	/**
	 * @param string $packed Gespeicherter Wert.
	 * @return mixed
	 */
	public static function unpack( $packed ) {
		return @unserialize( (string) $packed, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- eigenes Protokoll, ohne Klassen.
	}
}
