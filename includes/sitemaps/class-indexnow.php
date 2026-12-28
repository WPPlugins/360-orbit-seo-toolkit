<?php

/**
 * IndexNow (SPEC-seo-toolkit-sitemaps.md, Abschnitt 7): meldet neue,
 * geaenderte und geloeschte Adressen an api.indexnow.org.
 *
 * - Standardmaessig aus. Schluessel (32 Zeichen) wird beim Einschalten
 *   erzeugt und unter /<schluessel>.txt ausgeliefert.
 * - Beitraege und Begriffe werden im Aufruf vorgemerkt und erst in `shutdown`
 *   entschieden (der Block-Editor speichert SEO-Felder nach dem Statuswechsel;
 *   ein gleichzeitig gesetztes noindex zaehlt so schon). Gesendet wird gemeinsam
 *   nach fastcgi_finish_request() (wie die CSP-Weiterleitung von Header
 *   Security); dieselbe Adresse hoechstens einmal in 10 Minuten.
 * - Nie bei Konflikt (das Modul haengt sich dann gar nicht ein), bei
 *   `blog_public = 0`, aktivem Staging Guard, Umgebung ausser `production`,
 *   fuer noindex-Seiten, bei Autosave und Revisionen.
 * - Protokoll der letzten 20 Uebermittlungen (Option ohne Autoload).
 *
 * allowed(), due() und payload() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Indexnow {

	const ENDPOINT = 'https://api.indexnow.org/indexnow';

	/** Gesendete Adressen: md5 => Zeit (Drosselung). */
	const SENT_OPTION = 'wp360_st_indexnow_sent';

	/** Protokoll der letzten Uebermittlungen. */
	const LOG_OPTION = 'wp360_st_indexnow_log';

	/** Sekunden, in denen dieselbe Adresse nicht erneut gesendet wird. */
	const WINDOW = 600;

	const LOG_SIZE = 20;

	/** IndexNow erlaubt bis 10.000 Adressen je Aufruf. */
	const MAX_URLS = 10000;

	/** @var array<string, array> Vorgemerkt: Schluessel => array( type, id, taxonomy ) oder array( 'url', Adresse ). */
	private static $queue = array();

	/** @var bool Senden an `shutdown` schon angemeldet. */
	private static $scheduled = false;

	public static function init() {
		if ( ! self::enabled() ) {
			return;
		}
		// Feuert bei jedem Speichern, auch ohne Statuswechsel (Aktualisieren).
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 20, 3 );
		add_action( 'created_term', array( __CLASS__, 'on_term' ), 20, 3 );
		add_action( 'edited_term', array( __CLASS__, 'on_term' ), 20, 3 );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Darf ueberhaupt gesendet werden? Reine Logik.
	 *
	 * @param array{enabled: bool, key: string, blog_public: bool, staging_guard: bool, environment: string} $facts Lage.
	 * @return bool
	 */
	public static function allowed( array $facts ) {
		return ! empty( $facts['enabled'] )
			&& 1 === preg_match( '/^[a-f0-9]{32}$/', (string) ( $facts['key'] ?? '' ) )
			&& ! empty( $facts['blog_public'] )
			&& empty( $facts['staging_guard'] )
			&& 'production' === ( $facts['environment'] ?? '' );
	}

	/**
	 * Faellige Adressen und neuer Stand der Drosselung. Reine Logik.
	 *
	 * @param array<int, string> $urls Gesammelte Adressen.
	 * @param array<string, int> $sent md5 der Adresse => Zeit der letzten Meldung.
	 * @param int                $now  Jetzt.
	 * @return array{urls: array<int, string>, sent: array<string, int>}
	 */
	public static function due( array $urls, array $sent, $now ) {
		$keep = array();
		foreach ( $sent as $hash => $time ) {
			if ( (int) $time > $now - self::WINDOW ) {
				$keep[ (string) $hash ] = (int) $time;
			}
		}
		$out = array();
		foreach ( array_values( array_unique( $urls ) ) as $url ) {
			$hash = md5( $url );
			if ( isset( $keep[ $hash ] ) || count( $out ) >= self::MAX_URLS ) {
				continue;
			}
			$out[]         = $url;
			$keep[ $hash ] = (int) $now;
		}

		return array(
			'urls' => $out,
			'sent' => $keep,
		);
	}

	/**
	 * JSON-Nutzlast nach indexnow.org. Nur Adressen der eigenen Domain. Reine Logik.
	 *
	 * @param string             $home         Startadresse.
	 * @param string             $key          Schluessel.
	 * @param string             $key_location Adresse der Schluesseldatei.
	 * @param array<int, string> $urls         Adressen.
	 * @return array{host: string, key: string, keyLocation: string, urlList: array<int, string>}
	 */
	public static function payload( $home, $key, $key_location, array $urls ) {
		$host = strtolower( (string) parse_url( (string) $home, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
		$list = array();
		foreach ( $urls as $url ) {
			if ( strtolower( (string) parse_url( (string) $url, PHP_URL_HOST ) ) === $host ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.
				$list[] = (string) $url;
			}
		}

		return array(
			'host'        => $host,
			'key'         => (string) $key,
			'keyLocation' => (string) $key_location,
			'urlList'     => array_values( array_unique( $list ) ),
		);
	}

	/** @return string Neuer Schluessel (32 Zeichen hex). */
	public static function new_key() {
		return bin2hex( random_bytes( 16 ) );
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	/** @return bool In den Einstellungen eingeschaltet. */
	public static function enabled() {
		return (bool) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'indexnow' );
	}

	/** @return string Schluessel oder leer. */
	public static function key() {
		return (string) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'indexnow_key' );
	}

	/** @return string Adresse der Schluesseldatei. */
	public static function key_url() {
		$key = self::key();
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			return home_url( '/' . $key . '.txt' );
		}

		return add_query_arg(
			array(
				Wp360_Seo_Toolkit_Sitemaps::QUERY_VAR => 'indexnow',
				Wp360_Seo_Toolkit_Sitemaps::PAGE_VAR  => $key,
			),
			home_url( '/' )
		);
	}

	/** @return array Lage fuer allowed(). */
	public static function facts() {
		$facts = array(
			'enabled'       => self::enabled(),
			'key'           => self::key(),
			'blog_public'   => '0' !== (string) get_option( 'blog_public', '1' ),
			'staging_guard' => Wp360_Seo_Toolkit_Robots::staging_guard_active(),
			'environment'   => wp_get_environment_type(),
		);

		/**
		 * Lage fuer IndexNow anpassen, z. B. eine Testumgebung als `production` melden.
		 *
		 * @param array $facts enabled, key, blog_public, staging_guard, environment.
		 */
		$filtered = apply_filters( 'wp360_st_indexnow_facts', $facts );

		return is_array( $filtered ) ? array_merge( $facts, $filtered ) : $facts;
	}

	/**
	 * Fuer diesen Aufruf vormerken.
	 *
	 * @param string $key  Eindeutiger Schluessel.
	 * @param array  $item array( 'post', ID ), array( 'term', ID, Taxonomie ) oder array( 'url', Adresse ).
	 */
	private static function queue( $key, array $item ) {
		self::$queue[ $key ] = $item;
		if ( ! self::$scheduled ) {
			self::$scheduled = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 20 );
		}
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return bool Oeffentlicher Inhaltstyp und indexierbar (dieselbe Entscheidung wie das Robots-Tag).
	 */
	private static function indexable( WP_Post $post ) {
		$type = get_post_type_object( $post->post_type );
		if ( ! $type || ! $type->public || 'attachment' === $post->post_type ) {
			return false;
		}

		return ! empty( Wp360_Seo_Toolkit_Robots::for_post( $post )['index'] );
	}

	/**
	 * Veroeffentlichen, Aktualisieren und Papierkorb (vorher veroeffentlicht).
	 *
	 * @param string  $new  Neuer Status.
	 * @param string  $old  Alter Status.
	 * @param WP_Post $post Beitrag.
	 */
	public static function on_transition( $new, $old, $post ) {
		if ( ! $post instanceof WP_Post || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::queue( 'post:' . $post->ID, array( 'post', (int) $post->ID ) );
		} elseif ( 'trash' === $new && 'publish' === $old ) {
			// Stand vor dem Papierkorb: Der Beitrag traegt jetzt den Slug __trashed.
			$before              = clone $post;
			$before->post_status = 'publish';
			$before->post_name   = (string) get_post_meta( $post->ID, '_wp_desired_post_slug', true );
			if ( '' !== $before->post_name && self::indexable( $before ) ) {
				unset( self::$queue[ 'post:' . $post->ID ] );
				self::queue( 'trash:' . $post->ID, array( 'url', (string) get_permalink( $before ) ) );
			}
		}
	}

	/**
	 * @param int    $term_id  Begriff.
	 * @param int    $tt_id    Term-Taxonomie.
	 * @param string $taxonomy Taxonomie.
	 */
	public static function on_term( $term_id, $tt_id, $taxonomy = '' ) {
		self::queue( 'term:' . (int) $term_id, array( 'term', (int) $term_id, (string) $taxonomy ) );
	}

	/**
	 * Vorgemerktes in Adressen aufloesen; erst jetzt wird entschieden.
	 *
	 * @param array<string, array> $queue Vorgemerkt.
	 * @return array<int, string>
	 */
	private static function resolve( array $queue ) {
		$urls = array();
		foreach ( $queue as $item ) {
			if ( 'url' === $item[0] ) {
				$urls[] = (string) $item[1];
			} elseif ( 'post' === $item[0] ) {
				$post = get_post( (int) $item[1] );
				if ( $post instanceof WP_Post && 'publish' === $post->post_status && self::indexable( $post ) ) {
					$urls[] = (string) get_permalink( $post );
				}
			} elseif ( 'term' === $item[0] ) {
				$term = get_term( (int) $item[1], (string) $item[2] );
				$tax  = get_taxonomy( (string) $item[2] );
				if ( $term instanceof WP_Term && $tax && $tax->public && ! empty( Wp360_Seo_Toolkit_Robots::for_term( $term )['index'] ) ) {
					$link = get_term_link( $term );
					if ( is_string( $link ) ) {
						$urls[] = $link;
					}
				}
			}
		}

		return array_values( array_filter( $urls ) );
	}

	/** Vorgemerktes senden (shutdown). */
	public static function flush() {
		$queue       = self::$queue;
		self::$queue = array();
		if ( $queue && self::allowed( self::facts() ) ) {
			self::submit( self::resolve( $queue ) );
		}
	}

	/**
	 * Adressen senden, wenn erlaubt und nicht gedrosselt.
	 *
	 * @param array<int, string> $urls     Adressen.
	 * @param bool               $throttle Drosselung anwenden (WP-CLI: nein).
	 * @return array{sent: int, status: int|string}|null null, wenn nichts gesendet wurde.
	 */
	public static function submit( array $urls, $throttle = true ) {
		if ( ! self::allowed( self::facts() ) ) {
			return null;
		}
		$sent = (array) get_option( self::SENT_OPTION, array() );
		$due  = self::due( $urls, $throttle ? $sent : array(), time() );
		$data = self::payload( home_url( '/' ), self::key(), self::key_url(), $due['urls'] );
		if ( ! $data['urlList'] ) {
			return null;
		}
		update_option( self::SENT_OPTION, $throttle ? $due['sent'] : array_merge( $sent, $due['sent'] ), false );
		if ( function_exists( 'fastcgi_finish_request' ) && doing_action( 'shutdown' ) ) {
			fastcgi_finish_request();
		}
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $data ),
			)
		);
		$status   = is_wp_error( $response ) ? $response->get_error_message() : (int) wp_remote_retrieve_response_code( $response );
		self::log( count( $data['urlList'] ), $status );

		return array(
			'sent'   => count( $data['urlList'] ),
			'status' => $status,
		);
	}

	/**
	 * @param int        $count  Anzahl Adressen.
	 * @param int|string $status HTTP-Status oder Fehler.
	 */
	private static function log( $count, $status ) {
		$log = (array) get_option( self::LOG_OPTION, array() );
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'count'  => (int) $count,
				'status' => is_int( $status ) ? $status : substr( (string) $status, 0, 200 ),
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/** @return array<int, array{time: int, count: int, status: int|string}> Protokoll, neueste zuerst. */
	public static function entries() {
		return array_values( array_filter( (array) get_option( self::LOG_OPTION, array() ), 'is_array' ) );
	}

	/**
	 * @param string $requested Angefragter Schluessel.
	 * @return string|null Schluessel oder null (404).
	 */
	public static function serve_key( $requested ) {
		$key = self::key();

		return self::enabled() && '' !== $key && hash_equals( $key, (string) $requested ) ? $key : null;
	}
}
