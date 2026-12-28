<?php

/**
 * Ausfuehrung der Weiterleitungen (SPEC-seo-toolkit-redirects.md, Abschnitt 4).
 *
 * - `parse_request` mit Prioritaet 20 (nach rest_api_loaded an 10), vor der
 *   Hauptabfrage; nur GET und HEAD im Frontend; nie Backend, Login, REST,
 *   AJAX, Cron, XML-RPC, WP-CLI, Sitemaps/llms.txt/IndexNow-Schluessel und der
 *   Basis-Pfad des Shortlink Service.
 * - Pfad aus REQUEST_URI ohne den Pfad der Website (Unterordner).
 * - 301/302/307/308 ueber wp_safe_redirect(); ein fremdes Ziel wird nur fuer
 *   diesen Aufruf freigegeben; nur http/https.
 * - 410/451 (und Ziel geloescht): Anfrage wird zum 404 (Template des Themes),
 *   Status danach ersetzt, noindex. gone() meldet das dem 404-Monitor (T23).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirect_Handler {

	const BY = '360 Orbit SEO Toolkit';

	/** @var int 410/451 in diesem Aufruf (0 = keiner). */
	private static $gone = 0;

	/** @var string Fuer diesen Aufruf freigegebener fremder Host. */
	private static $host = '';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'handle' ), 20 );
	}

	/** @return int 410/451, wenn eine Regel in diesem Aufruf „geloescht“ gemeldet hat. */
	public static function gone() {
		return self::$gone;
	}

	/** @return array<int, string> Anfaenge, die nie umgeleitet werden (ausser den festen). */
	public static function reserved_prefixes() {
		$prefixes = array();
		if ( has_filter( 'wp360_sl_base_path' ) || class_exists( 'Wp360_Shortlink_Service_Redirect' ) ) {
			$prefixes[] = '/' . trim( (string) apply_filters( 'wp360_sl_base_path', 'shortlinks' ), '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter des Shortlink Service.
		}

		return $prefixes;
	}

	/** @return array<int, string> Ausdruecke der eigenen Sitemap-Regeln. */
	public static function reserved_patterns() {
		return array_keys( Wp360_Seo_Toolkit_Sitemaps::rules() );
	}

	/**
	 * Darf diese Anfrage umgeleitet werden?
	 *
	 * @param WP $wp Anfrage.
	 * @return bool
	 */
	private static function applies( $wp ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}

		return ! isset( $wp->query_vars['rest_route'] );
	}

	/** @return array{path: string, query: array<string, string>} Anfrage relativ zur Website. */
	public static function request() {
		// esc_url_raw() laesst Prozent-Kodierungen und UTF-8 stehen (Umlaut-Pfade), entfernt Leer- und Steuerzeichen, < > " und Zeilenumbrueche.
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$uri   = '' === $uri ? '/' : $uri;
		$parts = explode( '?', $uri, 2 );

		return array(
			'path'  => Wp360_Seo_Toolkit_Redirect_Matcher::normalize( $parts[0], (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ),
			'query' => Wp360_Seo_Toolkit_Redirect_Matcher::query( $parts[1] ?? '' ),
		);
	}

	/**
	 * Regel fuer eine Anfrage (auch fuer „Testen“ im Reiter).
	 *
	 * @param string                $path  Normalisierter Pfad.
	 * @param array<string, string> $query Query.
	 * @return array|null
	 */
	public static function find( $path, array $query ) {
		if ( Wp360_Seo_Toolkit_Redirect_Matcher::reserved( $path, self::reserved_prefixes(), self::reserved_patterns() ) ) {
			return null;
		}

		$counts = Wp360_Seo_Toolkit_Redirect_Store::counts();
		$rule   = $counts['exact'] > 0 ? Wp360_Seo_Toolkit_Redirect_Matcher::pick( Wp360_Seo_Toolkit_Redirect_Store::candidates( Wp360_Seo_Toolkit_Redirect_Matcher::key( $path ) ), $path, $query ) : null;
		// Exakte Regeln zuerst, dann Platzhalter und Regex (Liste mit Autoload, keine Abfrage).
		if ( ! $rule && $counts['regex'] > 0 ) {
			$rule = Wp360_Seo_Toolkit_Redirect_Pattern_Rules::find( $path );
		}

		return $rule;
	}

	/**
	 * Zieladresse einer Regel; leer, wenn ein Beitrag/Begriff als Ziel fehlt.
	 *
	 * @param array $rule Regel.
	 * @return string
	 */
	public static function target( array $rule ) {
		switch ( $rule['target_type'] ) {
			case 'post':
				$post = get_post( (int) $rule['target'] );
				return $post instanceof WP_Post && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
			case 'term':
				$term = get_term( (int) $rule['target'] );
				$link = $term instanceof WP_Term ? get_term_link( $term ) : '';
				return is_string( $link ) ? $link : '';
			case 'url':
				$target = (string) $rule['target'];
				return 0 === strpos( $target, '/' ) ? home_url( $target ) : $target;
		}

		return '';
	}

	/** @param WP $wp Anfrage. */
	public static function handle( $wp ) {
		if ( ! self::applies( $wp ) ) {
			return;
		}
		$request = self::request();
		$rule    = self::find( $request['path'], $request['query'] );
		if ( ! $rule ) {
			return;
		}
		if ( Wp360_Seo_Toolkit_Settings::get( 'redirects', 'count_hits' ) ) {
			Wp360_Seo_Toolkit_Redirect_Store::hit( (int) $rule['id'] );
		}
		$code   = (int) $rule['status_code'];
		$target = in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::GONE, true ) ? '' : self::target( $rule );
		if ( '' === $target || ! preg_match( '#^https?://#i', $target ) ) {
			self::gone_response( $wp, in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::GONE, true ) ? $code : 410 );
			return;
		}
		$url  = Wp360_Seo_Toolkit_Redirect_Matcher::target_url( $target, $request['query'], ! empty( $rule['keep_query'] ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' !== $host && strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) !== $host ) {
			self::$host = $host;
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_host' ) );
		}
		wp_safe_redirect( $url, $code, self::BY );
		exit;
	}

	/**
	 * @param array $hosts Erlaubte Hosts.
	 * @return array
	 */
	public static function allow_host( $hosts ) {
		$hosts[] = self::$host;

		return $hosts;
	}

	/**
	 * Anfrage als 410/451 beantworten: 404-Template des Themes mit passendem Status.
	 *
	 * @param WP  $wp   Anfrage.
	 * @param int $code 410 oder 451.
	 */
	private static function gone_response( $wp, $code ) {
		self::$gone       = (int) $code;
		$wp->query_vars   = array( 'error' => '404' );
		$wp->matched_rule = '';
		add_action( 'template_redirect', array( __CLASS__, 'gone_status' ), 0 );
		add_filter( 'wp_robots', 'wp_robots_no_robots', 1000 );
	}

	/** Status nach handle_404() ersetzen, noindex auch ohne `meta`. */
	public static function gone_status() {
		if ( self::$gone && ! headers_sent() ) {
			status_header( self::$gone );
			header( 'X-Robots-Tag: noindex', true );
			header( 'X-Redirect-By: ' . self::BY, true );
		}
	}
}
