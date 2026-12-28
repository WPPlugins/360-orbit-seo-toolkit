<?php

/**
 * Automatische Weiterleitungen bei Adressaenderung (SPEC-seo-toolkit-redirects.md,
 * Abschnitt 5).
 *
 * - Beitraege: `pre_post_update` merkt sich die alte Adresse (und die der
 *   Unterseiten, hoechstens 50), `post_updated` vergleicht mit der neuen.
 *   Begriffe: `edit_terms` vorher, `edited_terms` danach.
 * - Neue Regel: alter Pfad → Objekt (Typ und ID), 301, Herkunft „slug“; das
 *   Ziel folgt dem Objekt, spaetere Aenderungen bauen also keine Kette.
 * - Regeln mit dem alten Pfad als Ziel zeigen danach auf das Objekt.
 * - Zurueck auf einen frueheren Pfad: Die Regel mit diesem Pfad als Quelle
 *   wuerde auf sich selbst zeigen und wird entfernt.
 * - Nur fuer veroeffentlichte, oeffentliche Inhalte; nicht fuer Entwuerfe,
 *   geplante Beitraege, Revisionen, automatische Zwischenspeicherungen.
 * - Auch bei Konflikt (es sind Daten, keine Ausgabe); abschaltbar.
 * - Meldung an den Editor ueber notice() (Snackbar mit „Rueckgaengig“).
 *
 * plan() ist reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Slug_Watcher {

	/** Hoechstens so viele Unterseiten je Aenderung. */
	const CHILD_LIMIT = 50;

	const NOTICE = 'wp360_st_slug_notice_';

	/** @var array<int, array<int, string>> Beitrag => (ID => alter Pfad), vor dem Speichern. */
	private static $before = array();

	/** @var array<int, string> Begriff => alter Pfad. */
	private static $term_before = array();

	public static function init() {
		add_action( 'pre_post_update', array( __CLASS__, 'remember_post' ), 10, 2 );
		add_action( 'post_updated', array( __CLASS__, 'compare_post' ), 10, 3 );
		add_action( 'edit_terms', array( __CLASS__, 'remember_term' ), 10, 2 );
		add_action( 'edited_terms', array( __CLASS__, 'compare_term' ), 10, 2 );
	}

	/** @return bool Eingeschaltet (Einstellung). */
	public static function enabled() {
		return (bool) Wp360_Seo_Toolkit_Settings::get( 'redirects', 'auto_slug' );
	}

	/**
	 * Welche Regeln entstehen. Reine Logik.
	 *
	 * @param array<int, string> $old   Objekt-ID => alter Pfad (das Objekt zuerst, dann Unterseiten).
	 * @param array<int, string> $new   Objekt-ID => neuer Pfad.
	 * @param int                $limit Hoechstzahl der Regeln.
	 * @return array{create: array<int, array{source: string, id: int}>, remove: array<int, string>, overflow: bool}
	 *         create: alter Pfad → Objekt; remove: Quellen, die jetzt auf sich selbst zeigen wuerden (zurueckgeaendert).
	 */
	public static function plan( array $old, array $new, $limit = self::CHILD_LIMIT ) {
		$out = array(
			'create'   => array(),
			'remove'   => array(),
			'overflow' => false,
		);
		foreach ( $old as $id => $path ) {
			$path = (string) $path;
			$now  = (string) ( $new[ $id ] ?? '' );
			if ( '' === $path || '' === $now || '/' === $path || strtolower( $path ) === strtolower( $now ) ) {
				continue;
			}
			if ( count( $out['create'] ) >= $limit + 1 ) {
				$out['overflow'] = true;
				break;
			}
			$out['create'][] = array(
				'source' => $path,
				'id'     => (int) $id,
			);
			$out['remove'][] = $now;
		}
		$out['remove'] = array_values( array_unique( $out['remove'] ) );

		return $out;
	}

	/**
	 * @param string $url Adresse.
	 * @return string Normalisierter Pfad relativ zur Website.
	 */
	private static function path( $url ) {
		return Wp360_Seo_Toolkit_Redirect_Matcher::normalize( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return bool Veroeffentlicht, oeffentlicher Inhaltstyp, kein Anhang.
	 */
	private static function watched( WP_Post $post ) {
		$type = get_post_type_object( $post->post_type );

		return 'publish' === $post->post_status && $type && $type->public && 'attachment' !== $post->post_type && ! wp_is_post_revision( $post ) && ! wp_is_post_autosave( $post );
	}

	/**
	 * Alte Adressen merken (Beitrag und Unterseiten).
	 *
	 * @param int   $post_id Beitrag.
	 * @param array $data    Neue Daten.
	 */
	public static function remember_post( $post_id, $data ) {
		$post = get_post( (int) $post_id );
		if ( ! self::enabled() || ! $post instanceof WP_Post || ! self::watched( $post ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$paths = array( (int) $post_id => self::path( get_permalink( $post ) ) );
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$children = get_posts(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'publish',
					'posts_per_page' => self::CHILD_LIMIT + 1,
					'post_parent__in' => array( (int) $post_id ),
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
			$queue    = array_map( 'intval', $children );
			while ( $queue && count( $paths ) <= self::CHILD_LIMIT + 1 ) {
				$child           = array_shift( $queue );
				$paths[ $child ] = self::path( get_permalink( $child ) );
				$queue           = array_merge(
					$queue,
					array_map(
						'intval',
						get_posts(
							array(
								'post_type'      => $post->post_type,
								'post_status'    => 'publish',
								'posts_per_page' => self::CHILD_LIMIT + 1,
								'post_parent'    => $child,
								'fields'         => 'ids',
							)
						)
					)
				);
			}
		}
		self::$before[ (int) $post_id ] = $paths;
	}

	/**
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $after   Neu.
	 * @param WP_Post $before  Alt.
	 */
	public static function compare_post( $post_id, $after, $before ) {
		$old = self::$before[ (int) $post_id ] ?? array();
		unset( self::$before[ (int) $post_id ] );
		if ( ! $old || ! $after instanceof WP_Post || ! self::watched( $after ) ) {
			return;
		}
		$new = array();
		foreach ( array_keys( $old ) as $id ) {
			clean_post_cache( (int) $id );
			$new[ $id ] = self::path( get_permalink( (int) $id ) );
		}
		$plan = self::plan( $old, $new );
		$made = self::apply( $plan, 'post' );
		if ( $made ) {
			set_transient(
				self::NOTICE . get_current_user_id() . '_' . (int) $post_id,
				array(
					'id'       => $made[0],
					'source'   => $plan['create'][0]['source'],
					'count'    => count( $made ),
					'overflow' => $plan['overflow'],
				),
				10 * MINUTE_IN_SECONDS
			);
		}
	}

	/**
	 * @param int    $term_id  Begriff.
	 * @param string $taxonomy Taxonomie.
	 */
	public static function remember_term( $term_id, $taxonomy ) {
		$tax = get_taxonomy( (string) $taxonomy );
		if ( ! self::enabled() || ! $tax || ! $tax->public ) {
			return;
		}
		$link = get_term_link( (int) $term_id, (string) $taxonomy );
		if ( is_string( $link ) ) {
			self::$term_before[ (int) $term_id ] = self::path( $link );
		}
	}

	/**
	 * @param int    $term_id  Begriff.
	 * @param string $taxonomy Taxonomie.
	 */
	public static function compare_term( $term_id, $taxonomy ) {
		$old = self::$term_before[ (int) $term_id ] ?? '';
		unset( self::$term_before[ (int) $term_id ] );
		if ( '' === $old ) {
			return;
		}
		clean_term_cache( (int) $term_id, (string) $taxonomy );
		$link = get_term_link( (int) $term_id, (string) $taxonomy );
		if ( is_string( $link ) ) {
			self::apply( self::plan( array( (int) $term_id => $old ), array( (int) $term_id => self::path( $link ) ) ), 'term' );
		}
	}

	/**
	 * Plan umsetzen.
	 *
	 * @param array  $plan Ergebnis von plan().
	 * @param string $type post oder term.
	 * @return array<int, int> IDs der angelegten Regeln.
	 */
	private static function apply( array $plan, $type ) {
		if ( ! $plan['create'] ) {
			return array();
		}
		global $wpdb;
		Wp360_Seo_Toolkit_Redirect_Store::ensure();
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		// Zurueckgeaendert: Regeln mit der neuen Adresse als Quelle wuerden auf sich selbst zeigen.
		foreach ( $plan['remove'] as $path ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE source_hash = %s AND source = %s", $table, Wp360_Seo_Toolkit_Redirect_Matcher::key( $path ), $path ) );
			Wp360_Seo_Toolkit_Redirect_Store::delete( array_map( 'intval', (array) $ids ) );
		}
		$made = array();
		foreach ( $plan['create'] as $rule ) {
			$data = array(
				'source'         => $rule['source'],
				'source_hash'    => Wp360_Seo_Toolkit_Redirect_Matcher::key( $rule['source'] ),
				'match_type'     => 'exact',
				'case_sensitive' => 0,
				'target_type'    => $type,
				'target'         => (string) $rule['id'],
				'status_code'    => 301,
				'keep_query'     => 1,
				'enabled'        => 1,
				'origin'         => 'slug',
				'note'           => '',
			);
			// Gleiche Quelle schon vorhanden: auf das Objekt umstellen statt doppelt anlegen.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source_hash = %s AND source = %s LIMIT 1", $table, $data['source_hash'], $data['source'] ) );
			$id       = Wp360_Seo_Toolkit_Redirect_Store::save( $data, $existing );
			if ( $id ) {
				$made[] = $id;
			}
			// Keine Ketten: Regeln, die auf den alten Pfad zeigten, zeigen jetzt auf das Objekt.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET target_type = %s, target = %s, updated_at = %s WHERE target_type = 'url' AND target = %s", $table, $type, (string) $rule['id'], current_time( 'mysql', true ), $rule['source'] ) );
		}

		return $made;
	}

	/**
	 * Meldung fuer den Editor abholen (einmal).
	 *
	 * @param int $post_id Beitrag.
	 * @return array|null id, source, count, overflow.
	 */
	public static function take_notice( $post_id ) {
		$key    = self::NOTICE . get_current_user_id() . '_' . (int) $post_id;
		$notice = get_transient( $key );
		delete_transient( $key );

		return is_array( $notice ) ? $notice : null;
	}
}
