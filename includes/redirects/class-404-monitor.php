<?php

/**
 * 404-Monitor (SPEC-seo-toolkit-redirects.md, Abschnitt 6).
 *
 * - Protokolliert am Ende von `template_redirect`, wenn is_404() und keine
 *   Regel getroffen hat (auch keine 410/451); nur GET, nur mit erlaubter
 *   Ausgabe (nicht bei Konflikt oder Notausschalter).
 * - Gespeichert: normalisierter Pfad **ohne Query**, Zaehler, erster und
 *   letzter Aufruf, nur der Host des Verweises, Bot ja/nein. Nie IP-Adresse
 *   oder vollstaendiger User-Agent.
 * - Typische Bot-Proben (/.env, /.git/, wp-config.php.bak …) werden nicht
 *   protokolliert (Standard an).
 * - Hoechstens 60 neue Eintraege pro Minute; Grenze 5.000, in Free und Pro gleich (darueber fallen die
 *   am laengsten nicht gesehenen mit wenigen Aufrufen weg).
 * - Die Tabelle legen Aktivieren und das Backend an; fehlt sie, wird nichts
 *   protokolliert (kein ensure() im Frontend).
 *
 * is_probe(), is_bot() und referrer_host() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_404_Monitor {

	const TABLE = '404';

	const VERSION = '1';

	/** Hoechstens so viele Eintraege (Free und Pro gleich, WP.org-Richtlinie 5). */
	const LIMIT = 5000;

	/** Hoechstens so viele neue Eintraege pro Minute. */
	const PER_MINUTE = 60;

	const RATE = 'wp360_st_404_rate';

	/** Typische Proben von Bots (Anfang des Pfads oder Endung, klein geschrieben). */
	const PROBES = array(
		'#/\.(env|git|svn|hg|aws|ssh|docker|vscode|idea|ds_store|htaccess|htpasswd)(/|$|\.)#',
		'#(^|/)(wp-config|config|configuration|settings|database|db|backup|dump)\.(php|inc|ya?ml|json)?\.?(bak|old|orig|save|swp|txt|~|zip|tar|gz|sql)$#',
		'#\.(sql|bak|old|swp|tar|tgz|gz|rar|7z)$#',
		'#(^|/)(phpmyadmin|pma|myadmin|adminer|mysql|dbadmin|cgi-bin|server-status|actuator|solr|jenkins|manager/html)(/|$|\.php)#',
		'#(^|/)(xmlrpc|wp-cron|eval-stdin|shell|cmd|wso|alfa|c99|r57|phpinfo|info)\.php#',
		'#(^|/)vendor/phpunit/#',
		'#(^|/)(\.well-known/security\.txt-bogus|owa/|autodiscover/autodiscover\.xml|remote/login|boaform/|hnap1)#',
		'#(^|/)wp-(content|includes|admin)/.*\.(php|sql|bak|zip)$#',
	);

	/** @return int Hoechstens so viele Eintraege. */
	public static function limit() {
		return self::LIMIT;
	}

	public static function init() {
		if ( ! empty( Wp360_Seo_Toolkit_Settings::get( 'redirects', 'monitor' ) ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_log' ), PHP_INT_MAX );
		}
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Typische Probe eines Bots?
	 *
	 * @param string $path Normalisierter Pfad.
	 * @return bool
	 */
	public static function is_probe( $path ) {
		$path = strtolower( (string) $path );
		foreach ( self::PROBES as $pattern ) {
			if ( preg_match( $pattern, $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Einfache Bot-Erkennung am User-Agent.
	 *
	 * @param string $agent User-Agent.
	 * @return bool
	 */
	public static function is_bot( $agent ) {
		$agent = (string) $agent;

		return '' === trim( $agent ) || 1 === preg_match( '/bot|crawl|spider|slurp|scan|curl|wget|python|httpclient|java\/|go-http|libwww|headless|semrush|ahrefs|mj12|dotbot|petal|bytespider|gptbot|claude|perplexity|facebookexternalhit/i', $agent );
	}

	/**
	 * Nur der Host des Verweises, nie die volle Adresse.
	 *
	 * @param string $referrer Verweis.
	 * @return string
	 */
	public static function referrer_host( $referrer ) {
		$host = parse_url( (string) $referrer, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- reine Logik ohne WordPress.

		// Nur Zeichen eines Hostnamens (auch IDN in Punycode); alles andere faellt weg.
		return is_string( $host ) ? substr( (string) preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $host ) ), 0, 255 ) : '';
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	/** @return bool Tabelle auf dem Stand (nur Backend, Aktivieren). */
	public static function ensure() {
		return Wp360_Seo_Toolkit_Database::ensure(
			self::TABLE,
			self::VERSION,
			"id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
path varchar(2000) NOT NULL DEFAULT '',
path_hash char(32) NOT NULL DEFAULT '',
hits bigint(20) unsigned NOT NULL DEFAULT 1,
first_seen datetime NOT NULL,
last_seen datetime NOT NULL,
referrer_host varchar(255) NOT NULL DEFAULT '',
is_bot tinyint(1) NOT NULL DEFAULT 0,
ignored tinyint(1) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY path_hash (path_hash),
KEY last_seen (last_seen)"
		);
	}

	/** @return string Voller Tabellenname. */
	public static function table() {
		return Wp360_Seo_Toolkit_Database::table( self::TABLE );
	}

	public static function maybe_log() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! is_404() || 'GET' !== $method || Wp360_Seo_Toolkit_Redirect_Handler::gone() || is_admin() || wp_doing_ajax() ) {
			return;
		}
		$request = Wp360_Seo_Toolkit_Redirect_Handler::request();
		if ( '/' === $request['path'] || Wp360_Seo_Toolkit_Redirect_Matcher::reserved( $request['path'], Wp360_Seo_Toolkit_Redirect_Handler::reserved_prefixes() ) ) {
			return;
		}
		if ( Wp360_Seo_Toolkit_Settings::get( 'redirects', 'hide_probes' ) && self::is_probe( $request['path'] ) ) {
			return;
		}
		$agent    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ), array( 'http', 'https' ) ) : '';
		self::log( $request['path'], self::referrer_host( $referrer ), self::is_bot( $agent ) );
	}

	/**
	 * Eintrag anlegen oder Zaehler erhoehen.
	 *
	 * @param string $path   Normalisierter Pfad (ohne Query).
	 * @param string $host   Host des Verweises.
	 * @param bool   $is_bot Bot.
	 */
	public static function log( $path, $host, $is_bot ) {
		global $wpdb;
		$table = self::table();
		$hash  = Wp360_Seo_Toolkit_Redirect_Matcher::key( $path );
		$now   = current_time( 'mysql', true );
		$wpdb->suppress_errors( true );
		// Bekannter Pfad: nur zaehlen (zaehlt nicht gegen die Grenze pro Minute).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_seen = %s, referrer_host = IF(%s = '', referrer_host, %s) WHERE path_hash = %s", $table, $now, $host, $host, $hash ) );
		if ( false === $updated || $updated > 0 ) {
			$wpdb->suppress_errors( false );
			return;
		}
		$rate = get_transient( self::RATE );
		$rate = is_array( $rate ) && ( $rate['minute'] ?? '' ) === gmdate( 'YmdHi' ) ? $rate : array(
			'minute' => gmdate( 'YmdHi' ),
			'count'  => 0,
		);
		if ( $rate['count'] >= self::PER_MINUTE ) {
			$wpdb->suppress_errors( false );
			return;
		}
		++$rate['count'];
		set_transient( self::RATE, $rate, 2 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (path, path_hash, hits, first_seen, last_seen, referrer_host, is_bot) VALUES (%s, %s, 1, %s, %s, %s, %d) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)", $table, mb_substr( $path, 0, 2000 ), $hash, $now, $now, $host, $is_bot ? 1 : 0 ) );
		self::prune();
		$wpdb->suppress_errors( false );
	}

	/** Ueber der Grenze: die am laengsten nicht gesehenen mit wenigen Aufrufen entfernen. */
	public static function prune() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$over  = $count - self::limit();
		if ( $over <= 0 ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i ORDER BY (hits > 3) ASC, last_seen ASC, hits ASC LIMIT %d", $table, $over ) );
		self::delete( array_map( 'intval', (array) $ids ) );
	}

	/** @param array<int, int> $ids Eintraege. */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je ID.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", array_merge( array( $table ), $ids ) ) );
	}

	/**
	 * Eintrag zu einem Pfad entfernen (eine Regel greift jetzt).
	 *
	 * @param string $path Normalisierter Pfad.
	 */
	public static function forget( $path ) {
		global $wpdb;
		$table = self::table();
		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE path_hash = %s", $table, Wp360_Seo_Toolkit_Redirect_Matcher::key( $path ) ) );
		$wpdb->suppress_errors( false );
	}

	/**
	 * @param array<int, int> $ids     Eintraege.
	 * @param bool            $ignored Ignorieren an/aus.
	 */
	public static function set_ignored( array $ids, $ignored ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle, Platzhalter je ID.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET ignored = %d WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ")", array_merge( array( $table, $ignored ? 1 : 0 ), $ids ) ) );
	}

	/** Alle Eintraege loeschen. */
	public static function clear() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	}

	/**
	 * Die haeufigsten 404 der letzten Tage (ohne ignorierte und Bots).
	 *
	 * @param int $limit Anzahl.
	 * @param int $days  Tage.
	 * @return array<int, array>
	 */
	public static function top( $limit = 5, $days = 7 ) {
		global $wpdb;
		$table = self::table();
		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ignored = 0 AND is_bot = 0 AND last_seen >= %s ORDER BY hits DESC, last_seen DESC LIMIT %d", $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), (int) $limit ), ARRAY_A );
		$wpdb->suppress_errors( false );

		return is_array( $rows ) ? $rows : array();
	}

	/** Kasten „Haeufigste 404“ in der Uebersicht. */
	public static function overview_box() {
		if ( empty( Wp360_Seo_Toolkit_Settings::get( 'redirects', 'monitor' ) ) ) {
			return;
		}
		$rows = self::top();
		?>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Most frequent 404 errors (last 7 days)', '360-orbit-seo-toolkit' ); ?></h2>
			<?php if ( ! $rows ) : ?>
				<p class="description"><?php esc_html_e( 'No page not found errors from visitors in the last 7 days.', '360-orbit-seo-toolkit' ); ?></p>
			<?php else : ?>
				<ol>
					<?php foreach ( $rows as $row ) : ?>
						<li>
							<code><?php echo esc_html( (string) $row['path'] ); ?></code>
							<?php
							/* translators: %s: number of hits */
							echo esc_html( sprintf( _n( '%s hit', '%s hits', (int) $row['hits'], '360-orbit-seo-toolkit' ), number_format_i18n( (int) $row['hits'] ) ) );
							?>
							· <a href="<?php echo esc_url( add_query_arg( 'source', rawurlencode( (string) $row['path'] ), Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' ) ) ); ?>"><?php esc_html_e( 'Redirect', '360-orbit-seo-toolkit' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( '404' ) ); ?>"><?php esc_html_e( 'All 404 errors', '360-orbit-seo-toolkit' ); ?></a></p>
		</div>
		<?php
	}
}
