<?php

/**
 * Bericht eines Importlaufs (SPEC-seo-toolkit-import.md, Abschnitt 4, Schritt 5):
 * Zaehlung je Bereich und Status, Klartext der Hinweise, CSV zum Herunterladen.
 *
 * Die CSV schreibt jede Zelle durch Mapper::csv_cell() (keine Formeln in
 * Tabellenprogrammen) und liest das Protokoll in Paketen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Report {

	const CSV_ACTION = 'wp360_st_import_csv';

	public static function init() {
		add_action( 'admin_post_' . self::CSV_ACTION, array( __CLASS__, 'handle_csv' ) );
	}

	/** @return array<string, string> Bereich => Beschriftung. */
	public static function area_labels() {
		return array(
			'settings'  => __( 'Settings', '360-orbit-seo-toolkit' ),
			'posts'     => __( 'Posts and pages', '360-orbit-seo-toolkit' ),
			'terms'     => __( 'Categories and tags', '360-orbit-seo-toolkit' ),
			'users'     => __( 'Authors', '360-orbit-seo-toolkit' ),
			'redirects' => __( 'Redirects', '360-orbit-seo-toolkit' ),
		);
	}

	/**
	 * @param bool $dry Probelauf.
	 * @return array<string, string> Status => Beschriftung.
	 */
	public static function status_labels( $dry = false ) {
		return array(
			'imported'       => $dry ? __( 'Would be taken over', '360-orbit-seo-toolkit' ) : __( 'Taken over', '360-orbit-seo-toolkit' ),
			'skipped'        => __( 'Skipped (already set)', '360-orbit-seo-toolkit' ),
			'untranslatable' => __( 'Variables removed', '360-orbit-seo-toolkit' ),
			'error'          => __( 'Errors', '360-orbit-seo-toolkit' ),
			'info'           => __( 'Notes', '360-orbit-seo-toolkit' ),
		);
	}

	/**
	 * Klartext eines Hinweises aus dem Protokoll. Hinweise sind Codes
	 * (Code[:Wert], mehrere durch Leerzeichen); bei Weiterleitungen
	 * „Codes: Quelle → Ziel“.
	 *
	 * @param string $detail Hinweis.
	 * @return string
	 */
	public static function explain( $detail ) {
		$detail = (string) $detail;
		$rule   = '';
		if ( preg_match( '/^([a-z_,]+): (.+)$/s', $detail, $match ) ) {
			$detail = str_replace( ',', ' ', $match[1] );
			$rule   = $match[2];
		}
		if ( 1 !== preg_match( '/^[a-z_]+(?::\S*)?(?: [a-z_]+(?::\S*)?)*$/', $detail ) ) {
			return trim( $detail . ( '' !== $rule ? ' ' . $rule : '' ) );
		}
		$texts = array(
			'taken'          => __( 'SEO Toolkit already has a value here. Tick “Overwrite existing values” to replace it.', '360-orbit-seo-toolkit' ),
			'force_index'    => __( 'The other plugin forced this page to be indexed. SEO Toolkit has no such setting; the page follows the rule of its content type.', '360-orbit-seo-toolkit' ),
			'image_missing'  => __( 'The image is not in the media library, so it was not taken over. Choose it again in the editor.', '360-orbit-seo-toolkit' ),
			'duplicate'      => __( 'The same redirect already exists.', '360-orbit-seo-toolkit' ),
			'source'         => __( 'The old address is empty or not an address of this website.', '360-orbit-seo-toolkit' ),
			'target'         => __( 'The target is not a valid address.', '360-orbit-seo-toolkit' ),
			'code'           => __( 'The status code is not supported.', '360-orbit-seo-toolkit' ),
			'match'          => __( 'This kind of comparison is not supported.', '360-orbit-seo-toolkit' ),
			'condition'      => __( 'Only redirects for an address are taken over. Conditions such as login, referrer or browser are not supported.', '360-orbit-seo-toolkit' ),
			'logged'         => __( 'Redirects only for logged-in or only for logged-out visitors are not supported.', '360-orbit-seo-toolkit' ),
			'action'         => __( 'Only redirects to an address or with status 410 or 451 are taken over.', '360-orbit-seo-toolkit' ),
			'reserved'       => __( 'This address cannot be redirected (dashboard, login, REST API, sitemaps).', '360-orbit-seo-toolkit' ),
			'loop'           => __( 'The target is the same as the source (endless loop).', '360-orbit-seo-toolkit' ),
			'reverse'        => __( 'There is already a redirect in the opposite direction (endless loop).', '360-orbit-seo-toolkit' ),
			'write'          => __( 'Could not be saved.', '360-orbit-seo-toolkit' ),
		);
		$out   = array();
		foreach ( explode( ' ', $detail ) as $part ) {
			list( $code, $value ) = array_pad( explode( ':', $part, 2 ), 2, '' );
			if ( isset( $texts[ $code ] ) ) {
				$out[] = $texts[ $code ];
			} elseif ( 'schema_unknown' === $code ) {
				/* translators: %s: schema type */
				$out[] = sprintf( __( 'Schema type %s is not available in SEO Toolkit.', '360-orbit-seo-toolkit' ), $value );
			} elseif ( 'separator_unknown' === $code ) {
				/* translators: %s: separator character */
				$out[] = sprintf( __( 'Separator %s is not available in SEO Toolkit. Choose one under “General”.', '360-orbit-seo-toolkit' ), $value );
			} elseif ( 'module_off' === $code ) {
				/* translators: %s: module ID */
				$out[] = sprintf( __( 'Module “%s” is switched off.', '360-orbit-seo-toolkit' ), $value );
			} elseif ( 'not_analysed' === $code ) {
				/* translators: %s: content type */
				$out[] = sprintf( __( 'The content analysis is switched off for %s.', '360-orbit-seo-toolkit' ), $value );
			} elseif ( 'taxonomy' === $code ) {
				/* translators: %s: taxonomy */
				$out[] = sprintf( __( 'Taxonomy %s does not belong to this content type.', '360-orbit-seo-toolkit' ), $value );
			} else {
				$out[] = $part;
			}
		}

		return trim( implode( ' ', $out ) . ( '' !== $rule ? ' ' . $rule : '' ) );
	}

	/**
	 * Lesbare Bezeichnung eines Objekts.
	 *
	 * @param array $row Protokollzeile.
	 * @return string
	 */
	public static function object_label( array $row ) {
		$id = (int) $row['object_id'];
		switch ( $row['object_type'] ) {
			case 'post':
				return $id ? get_the_title( $id ) : '';
			case 'term':
				$term = $id ? get_term( $id ) : null;
				return $term instanceof WP_Term ? $term->name : '';
			case 'user':
				$user = $id ? get_userdata( $id ) : false;
				return $user ? $user->display_name : '';
		}

		return '';
	}

	public static function handle_csv() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );
		$run = isset( $_GET['run'] ) ? sanitize_key( wp_unslash( $_GET['run'] ) ) : '';
		if ( '' === $run ) {
			wp_die( esc_html__( 'Unknown import run.', '360-orbit-seo-toolkit' ), '', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="seo-toolkit-import-' . $run . '.csv"' );
		self::write_csv( $run, fopen( 'php://output', 'w' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Ausgabe der Datei.
		exit;
	}

	/**
	 * CSV eines Laufs schreiben.
	 *
	 * @param string   $run    Lauf.
	 * @param resource $handle Ziel.
	 */
	public static function write_csv( $run, $handle ) {
		$areas    = self::area_labels();
		$statuses = self::status_labels();
		fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM fuer Tabellenprogramme.
		fputcsv( $handle, array( __( 'Area', '360-orbit-seo-toolkit' ), __( 'Object', '360-orbit-seo-toolkit' ), 'ID', __( 'Field', '360-orbit-seo-toolkit' ), __( 'Result', '360-orbit-seo-toolkit' ), __( 'Details', '360-orbit-seo-toolkit' ) ), ';', '"', '\\' );
		$after = 0;
		do {
			$rows = Wp360_Seo_Toolkit_Import_Log::rows( $run, $after, 500 );
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				$field = (string) $row['field'];
				fputcsv(
					$handle,
					array_map(
						array( 'Wp360_Seo_Toolkit_Import_Mapper', 'csv_cell' ),
						array(
							$areas[ $row['area'] ] ?? $row['area'],
							self::object_label( $row ),
							(int) $row['object_id'] ? (int) $row['object_id'] : '',
							(string) preg_replace( '/^_wp360_st_/', '', $field ),
							$statuses[ $row['status'] ] ?? $row['status'],
							'imported' === $row['status'] || 'untranslatable' === $row['status'] ? (string) $row['detail'] : self::explain( (string) $row['detail'] ),
						)
					),
					';',
					'"',
					'\\'
				);
			}
		} while ( count( $rows ) === 500 );
	}
}
