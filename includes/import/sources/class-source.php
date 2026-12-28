<?php

/**
 * Gemeinsame Schnittstelle der Importquellen (SPEC-seo-toolkit-import.md, Abschnitt 6).
 *
 * - Fremde Daten werden nur gelesen: vorbereitete Abfragen, fremde Tabellen
 *   erst nach `SHOW TABLES LIKE`.
 * - Blaettern per Keyset (ID groesser als die letzte), nie per Offset: Ein
 *   abgebrochener Lauf setzt an der letzten ID fort, auch wenn inzwischen
 *   Objekte dazugekommen sind.
 * - Die Umwandlung in das neutrale Format (Wp360_Seo_Toolkit_Import_Mapper)
 *   steht in statischen Methoden der Quelle ohne WordPress (*_from_*), damit
 *   die Unit-Tests sie mit den Fixtures pruefen koennen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Wp360_Seo_Toolkit_Import_Source {

	/** Bereiche in der Reihenfolge des Imports. */
	const AREAS = array( 'settings', 'posts', 'terms', 'users', 'redirects' );

	/** Werte, die in den Quellen „nicht gesetzt“ bedeuten (fuer die Zaehlung). */
	const EMPTY_VALUES = array( '', '0', 'a:0:{}', '[]', 'default' );

	/** @return string Kennung (yoast, rank-math). */
	abstract public function slug();

	/** @return string Name des Plugins. */
	abstract public function name();

	/** @return array<int, string> Hauptdateien des Plugins (fuer „aktiv“). */
	abstract public function basenames();

	/** @return array{posts: int, terms: int, users: int, settings: int, redirects: int} */
	abstract public function detect();

	/**
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl.
	 * @return array<int, int>
	 */
	abstract public function post_ids( $after, $limit );

	/**
	 * @param int $id Beitrag.
	 * @return array Neutrales Objekt.
	 */
	abstract public function read_post( $id );

	/**
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl.
	 * @return array<int, int>
	 */
	abstract public function term_ids( $after, $limit );

	/**
	 * @param int $id Term.
	 * @return array Neutrales Objekt.
	 */
	abstract public function read_term( $id );

	/**
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl.
	 * @return array<int, int>
	 */
	abstract public function user_ids( $after, $limit );

	/**
	 * @param int $id Benutzer.
	 * @return array Neutrales Objekt.
	 */
	abstract public function read_user( $id );

	/** @return array Einstellungen, Pfad => Wert. */
	abstract public function read_settings();

	/**
	 * @param int $after Letzte ID der Quelle.
	 * @param int $limit Anzahl Eintraege der Quelle.
	 * @return array{rules: array<int, array>, last: int, done: bool} Neutrale Weiterleitungen
	 *         mit 'id' (und 'part', wenn ein Eintrag mehrere Quellen hat), letzte gelesene ID,
	 *         keine weiteren Eintraege.
	 */
	abstract public function read_redirects( $after, $limit );

	/** @return bool Das Plugin ist gerade aktiv. */
	public function active() {
		return (bool) array_intersect( $this->basenames(), Wp360_Seo_Toolkit_Conflicts::active_basenames() );
	}

	/**
	 * IDs bzw. Anzahl der Objekte mit mindestens einem gesetzten Schluessel.
	 *
	 * @param string $type     post, term, user.
	 * @param array  $keys     Schluessel.
	 * @param array  $prefixes Anfaenge von Schluesseln (z. B. Hauptkategorie je Taxonomie).
	 * @param int    $after    Letzte ID.
	 * @param int    $limit    Anzahl; 0 = zaehlen.
	 * @return array<int, int>|int
	 */
	protected function meta_objects( $type, array $keys, array $prefixes, $after, $limit ) {
		global $wpdb;
		$tables = array(
			'post' => array( $wpdb->postmeta, 'post_id' ),
			'term' => array( $wpdb->termmeta, 'term_id' ),
			'user' => array( $wpdb->usermeta, 'user_id' ),
		);
		list( $table, $column ) = $tables[ $type ];

		$keys  = array_values( $keys );
		$likes = array();
		foreach ( $prefixes as $prefix ) {
			$likes[] = $wpdb->esc_like( $prefix ) . '%';
		}
		if ( ! $keys && ! $likes ) {
			return $limit ? array() : 0;
		}
		// Beide Listen brauchen mindestens einen Wert; die leere bekommt einen aus der anderen.
		$likes = $likes ? $likes : array( $wpdb->esc_like( $keys[0] ) );
		$keys  = $keys ? $keys : $likes;
		$empty = self::EMPTY_VALUES;
		$args  = array_merge( array( $column, $table ), $keys, $likes, $empty, array( $column, (int) $after ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Kerntabellen, nur lesend.
		if ( ! $limit ) {
			if ( 'post' === $type ) {
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.%i) FROM %i m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE ( m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") OR " . implode( ' OR ', array_fill( 0, count( $likes ), 'm.meta_key LIKE %s' ) ) . " ) AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") AND m.%i > %d", $args ) );
			}

			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.%i) FROM %i m WHERE ( m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") OR " . implode( ' OR ', array_fill( 0, count( $likes ), 'm.meta_key LIKE %s' ) ) . " ) AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") AND m.%i > %d", $args ) );
		}
		$args = array_merge( $args, array( $column, (int) $limit ) );
		if ( 'post' === $type ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.%i FROM %i m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type NOT IN ('revision', 'nav_menu_item', 'customize_changeset') AND p.post_status NOT IN ('auto-draft', 'trash') WHERE ( m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") OR " . implode( ' OR ', array_fill( 0, count( $likes ), 'm.meta_key LIKE %s' ) ) . " ) AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") AND m.%i > %d ORDER BY m.%i ASC LIMIT %d", $args ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.%i FROM %i m WHERE ( m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ") OR " . implode( ' OR ', array_fill( 0, count( $likes ), 'm.meta_key LIKE %s' ) ) . " ) AND m.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $empty ), '%s' ) ) . ") AND m.%i > %d ORDER BY m.%i ASC LIMIT %d", $args ) );
		}
		// phpcs:enable

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Alle Meta-Werte eines Objekts, je Schluessel der erste, entpackt.
	 *
	 * @param string $type post, term, user.
	 * @param int    $id   Objekt.
	 * @return array<string, mixed>
	 */
	protected function meta_map( $type, $id ) {
		$out = array();
		foreach ( (array) get_metadata( $type, (int) $id ) as $key => $values ) {
			$out[ (string) $key ] = maybe_unserialize( is_array( $values ) ? ( $values[0] ?? '' ) : $values );
		}

		return $out;
	}

	/**
	 * @param string $name Tabelle ohne Praefix.
	 * @return bool
	 */
	protected function table_exists( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existenz einer fremden Tabelle.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Teil einer Liste nach ID (fuer Quellen, deren Daten in einer Option stehen).
	 *
	 * @param array<int, int> $ids   IDs.
	 * @param int             $after Letzte ID.
	 * @param int             $limit Anzahl.
	 * @return array<int, int>
	 */
	public static function slice_after( array $ids, $after, $limit ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn ( $id ) => $id > (int) $after ) ) );
		sort( $ids );

		return array_slice( $ids, 0, max( 1, (int) $limit ) );
	}

	/**
	 * Robots aus einer Liste von Direktiven (Rank Math, Yoast „erweitert“).
	 *
	 * @param mixed $list Liste oder kommagetrennter Text.
	 * @return array{robots: array<string, bool>, force_index: bool}
	 */
	public static function robots_from_list( $list ) {
		$list   = is_array( $list ) ? $list : explode( ',', (string) $list );
		$list   = array_map( static fn ( $item ) => strtolower( trim( (string) $item ) ), $list );
		$robots = array();
		foreach ( Wp360_Seo_Toolkit_Robots::FLAGS as $flag ) {
			if ( in_array( $flag, $list, true ) ) {
				$robots[ $flag ] = true;
			}
		}

		return array(
			'robots'      => $robots,
			'force_index' => in_array( 'index', $list, true ) && empty( $robots['noindex'] ),
		);
	}

	/**
	 * Bild als neutraler Wert.
	 *
	 * @param mixed $id  Anhang-ID.
	 * @param mixed $url Adresse.
	 * @return array{id: int, url: string}|null
	 */
	public static function image( $id, $url ) {
		$id  = is_numeric( $id ) ? (int) $id : 0;
		$url = is_string( $url ) ? trim( $url ) : '';

		return ( $id > 0 || '' !== $url ) ? array(
			'id'  => max( 0, $id ),
			'url' => $url,
		) : null;
	}

	/**
	 * Adresse eines Profils, nur https.
	 *
	 * @param mixed $url Adresse.
	 * @return string
	 */
	public static function profile_url( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';

		return 1 === preg_match( '#^https://[^\s<>"]+$#i', $url ) ? $url : '';
	}

	/**
	 * X-Benutzername aus Name oder Adresse.
	 *
	 * @param string $value Eingabe.
	 * @return string
	 */
	public static function x_handle( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '#^https?://(?:www\.)?(?:twitter|x)\.com/@?([A-Za-z0-9_]{1,15})#i', $value, $match ) ) {
			return $match[1];
		}
		$value = ltrim( $value, '@' );

		return 1 === preg_match( '/^[A-Za-z0-9_]{1,15}$/', $value ) ? $value : '';
	}
}
