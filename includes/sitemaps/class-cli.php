<?php

/**
 * WP-CLI des Moduls `sitemaps` (SPEC-seo-toolkit-sitemaps.md, Abschnitt 9):
 * `wp seo-toolkit sitemap list|rebuild` und `wp seo-toolkit indexnow submit <url>`.
 * Eigene Klassen mit __invoke, weil die minifizierten Builds keine
 * Doc-Kommentare behalten (Projektregel).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Cli_Sitemap {

	/**
	 * `list`: Teil-Sitemaps mit Zahl der Eintraege. `rebuild`: alle Sitemaps ungueltig machen.
	 *
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		$action = $args[0] ?? 'list';
		if ( 'rebuild' === $action ) {
			Wp360_Seo_Toolkit_Sitemap_Cache::bump();
			WP_CLI::success( 'Sitemaps will be rebuilt on the next request (version ' . Wp360_Seo_Toolkit_Sitemap_Cache::version() . ').' );
			return;
		}
		if ( 'list' !== $action ) {
			WP_CLI::error( 'Use list or rebuild.' );
		}
		WP_CLI::log( Wp360_Seo_Toolkit_Sitemaps::index_url() );
		if ( Wp360_Seo_Toolkit_Sitemaps::site_noindex() ) {
			WP_CLI::warning( 'Search engines are kept away from this website; the index is empty.' );
			return;
		}
		$rows = array();
		foreach ( Wp360_Seo_Toolkit_Sitemaps::parts() as $part ) {
			$rows[] = array(
				'sitemap' => $part['url'],
				'entries' => null === $part['count'] ? '' : $part['count'],
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'sitemap', 'entries' ) );
	}
}

class Wp360_Seo_Toolkit_Cli_Indexnow {

	/**
	 * `submit <url>…`: Adressen sofort an IndexNow senden (ohne Drosselung).
	 *
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( 'submit' !== ( $args[0] ?? '' ) || count( $args ) < 2 ) {
			WP_CLI::error( 'Use: wp seo-toolkit indexnow submit <url> [<url>...]' );
		}
		if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' ) ) {
			WP_CLI::error( 'SEO Toolkit outputs nothing at the moment (another SEO plugin or WP360_ST_DISABLE).' );
		}
		$facts = Wp360_Seo_Toolkit_Indexnow::facts();
		if ( ! Wp360_Seo_Toolkit_Indexnow::allowed( $facts ) ) {
			WP_CLI::error( 'IndexNow does not send: switched off, no key, search engines kept away, Staging Guard or environment "' . $facts['environment'] . '" is not production.' );
		}
		$result = Wp360_Seo_Toolkit_Indexnow::submit( array_slice( $args, 1 ), false );
		if ( null === $result ) {
			WP_CLI::error( 'No address of this website given.' );
		}
		if ( is_int( $result['status'] ) && $result['status'] >= 200 && $result['status'] < 300 ) {
			WP_CLI::success( $result['sent'] . ' address(es) sent, HTTP ' . $result['status'] . '.' );
		} else {
			WP_CLI::error( 'IndexNow answered: ' . $result['status'] );
		}
	}
}
