<?php

/**
 * Importquelle Redirection (nur Weiterleitungen; kein SEO-Plugin, kein Konflikt).
 *
 * Speicherort (Code von Redirection 5.10.1 auf der Testseite): Tabelle
 * `{prefix}redirection_items`. Quelle steht in `url` (nicht `match_url`, das
 * klein geschrieben und kodiert ist), `regex` 0/1, `status` enabled/disabled
 * (Gruppen schalten ihre Eintraege mit um, die Gruppe selbst prueft
 * Redirection beim Aufruf nicht), `action_type` url/error/random/pass/nothing,
 * `action_code`, `action_data` bei match_type url ein einfacher Text (Ziel),
 * sonst serialisiert; `last_count`, `last_access` (1970-01-01 = nie).
 * Schalter in `match_data` (JSON, source.flag_*), fehlende aus der Option
 * `redirection_options` bzw. deren Standard; `flag_case` = true heisst
 * Gross-/Kleinschreibung IGNORIEREN.
 * Uebernommen werden nur Bedingungen „URL“ (match_type url); Anmeldung,
 * Referrer, Browser usw. kennt das Toolkit nicht (Fehler im Bericht).
 * Eintraege in Apache- und Nginx-Gruppen greifen bei Redirection trotzdem in
 * WordPress und werden ebenso uebernommen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Redirection extends Wp360_Seo_Toolkit_Import_Source {

	const TABLE = 'redirection_items';

	const OPTION = 'redirection_options';

	/** Standards der Schalter (url-flags.php). */
	const FLAGS = array(
		'flag_query'    => 'exact',
		'flag_case'     => false,
		'flag_trailing' => false,
		'flag_regex'    => false,
	);

	public function slug() {
		return 'redirection';
	}

	public function name() {
		return 'Redirection';
	}

	public function basenames() {
		return array( 'redirection/redirection.php' );
	}

	public function detect() {
		$counts = array_fill_keys( self::AREAS, 0 );
		if ( $this->table_exists( self::TABLE ) ) {
			global $wpdb;
			$table = $wpdb->prefix . self::TABLE;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
			$counts['redirects'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		}

		return $counts;
	}

	public function post_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_post( $id ) {
		return array();
	}

	public function term_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_term( $id ) {
		return array();
	}

	public function user_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_user( $id ) {
		return array();
	}

	public function read_settings() {
		return array();
	}

	public function read_redirects( $after, $limit ) {
		if ( ! $this->table_exists( self::TABLE ) ) {
			return array(
				'rules' => array(),
				'last'  => (int) $after,
				'done'  => true,
			);
		}
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fremde Tabelle, nur lesend, fester Name.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, match_data, regex, status, action_type, action_code, action_data, match_type, last_count, last_access FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d", $table, (int) $after, (int) $limit ), ARRAY_A );
		$flags = self::default_flags( get_option( self::OPTION, null ) );
		$out   = array();
		$last  = (int) $after;
		foreach ( $rows as $row ) {
			$last  = (int) $row['id'];
			$out[] = self::redirect_from_row( $row, $flags );
		}

		return array(
			'rules' => $out,
			'last'  => $last,
			'done'  => count( $rows ) < (int) $limit,
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Geltende Standards der Schalter.
	 *
	 * @param mixed $option Option `redirection_options` (null = gibt es nicht).
	 * @return array
	 */
	public static function default_flags( $option ) {
		// Ohne gespeicherte Option (neue Installation) ignoriert Redirection Gross-/Kleinschreibung und Schlussstrich.
		if ( ! is_array( $option ) ) {
			return array_merge(
				self::FLAGS,
				array(
					'flag_case'     => true,
					'flag_trailing' => true,
				)
			);
		}

		return array_merge( self::FLAGS, array_intersect_key( $option, self::FLAGS ) );
	}

	/**
	 * @param array $row   Zeile aus `redirection_items`.
	 * @param array $flags Geltende Standards der Schalter.
	 * @return array Neutrale Weiterleitung.
	 */
	public static function redirect_from_row( array $row, array $flags ) {
		$data   = json_decode( (string) ( $row['match_data'] ?? '' ), true );
		$source = is_array( $data['source'] ?? null ) ? $data['source'] : array();
		$flags  = array_merge( $flags, array( 'flag_regex' => ! empty( $row['regex'] ) ), array_intersect_key( $source, self::FLAGS ) );
		$action = (string) ( $row['action_type'] ?? 'url' );
		$code   = (int) ( $row['action_code'] ?? 301 );
		$type   = (string) ( $row['match_type'] ?? 'url' );

		if ( 'url' !== $type ) {
			// Bedingungen wie Anmeldung oder Referrer kennt das Toolkit nicht.
			$match = 'condition:' . $type;
		} elseif ( ! in_array( $action, array( 'url', 'error' ), true ) ) {
			$match = 'action:' . $action;
		} else {
			$match = ! empty( $flags['flag_regex'] ) ? 'regex' : 'exact';
		}

		return array(
			'id'             => (int) ( $row['id'] ?? 0 ),
			'source'         => (string) ( $row['url'] ?? '' ),
			'match'          => $match,
			'target'         => 'url' === $action && 'url' === $type ? trim( (string) ( $row['action_data'] ?? '' ) ) : '',
			'code'           => $code,
			'enabled'        => 'disabled' !== ( $row['status'] ?? 'enabled' ),
			'case_sensitive' => empty( $flags['flag_case'] ),
			'hits'           => (int) ( $row['last_count'] ?? 0 ),
			'last_hit'       => (string) ( $row['last_access'] ?? '' ),
		);
	}
}
