<?php

/**
 * WP-CLI des Moduls `redirects` (SPEC-seo-toolkit-redirects.md, Abschnitt 8):
 * `wp seo-toolkit redirects list|add <quelle> <ziel> [--code=301]|delete <id>|test <pfad>`
 * und `wp seo-toolkit 404 list|clear`. Eigene Klassen mit __invoke, weil die
 * minifizierten Builds keine Doc-Kommentare behalten (Projektregel).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Cli_Redirects {

	/**
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		global $wpdb;
		$action = $args[0] ?? 'list';
		Wp360_Seo_Toolkit_Redirect_Store::ensure();
		$table = Wp360_Seo_Toolkit_Redirect_Store::table();
		switch ( $action ) {
			case 'list':
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
				$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC', $table ), ARRAY_A );
				$out  = array();
				foreach ( $rows as $row ) {
					$out[] = array(
						'id'      => (int) $row['id'],
						'source'  => $row['source'],
						'target'  => Wp360_Seo_Toolkit_Redirects_Tab::target_label( $row ),
						'code'    => (int) $row['status_code'],
						'hits'    => (int) $row['hits'],
						'enabled' => $row['enabled'] ? 'yes' : 'no',
						'origin'  => $row['origin'],
					);
				}
				WP_CLI\Utils\format_items( 'table', $out, array( 'id', 'source', 'target', 'code', 'hits', 'enabled', 'origin' ) );
				return;
			case 'add':
				if ( count( $args ) < 2 ) {
					WP_CLI::error( 'Use: wp seo-toolkit redirects add <source> [<target>] [--code=301]' );
				}
				$prepared = Wp360_Seo_Toolkit_Redirects_Tab::prepare(
					array(
						'source'  => (string) $args[1],
						'target'  => (string) ( $args[2] ?? '' ),
						'code'    => (int) ( $assoc_args['code'] ?? 301 ),
						'enabled' => 1,
					)
				);
				if ( $prepared['errors'] ) {
					WP_CLI::error( 'Rejected: ' . implode( ', ', $prepared['errors'] ) );
				}
				$id = Wp360_Seo_Toolkit_Redirects_Tab::store( $prepared );
				if ( ! $id ) {
					WP_CLI::error( 'Could not save the redirect.' );
				}
				foreach ( $prepared['warnings'] as $warning ) {
					WP_CLI::warning( $warning );
				}
				WP_CLI::success( 'Redirect #' . $id . ' added.' );
				return;
			case 'delete':
				$id = (int) ( $args[1] ?? 0 );
				if ( ! $id || ! Wp360_Seo_Toolkit_Redirect_Store::get( $id ) ) {
					WP_CLI::error( 'Unknown redirect.' );
				}
				Wp360_Seo_Toolkit_Redirect_Store::delete( array( $id ) );
				WP_CLI::success( 'Redirect #' . $id . ' deleted.' );
				return;
			case 'test':
				$parts = Wp360_Seo_Toolkit_Redirect_Matcher::parse_source( (string) ( $args[1] ?? '' ), home_url( '/' ) );
				if ( ! $parts ) {
					WP_CLI::error( 'Give a path of this website.' );
				}
				$rule = Wp360_Seo_Toolkit_Redirect_Handler::find( $parts['path'], $parts['query'] );
				if ( ! $rule ) {
					WP_CLI::log( 'No redirect takes effect.' );
					return;
				}
				WP_CLI::log( sprintf( 'Rule #%d: %d to %s', (int) $rule['id'], (int) $rule['status_code'], Wp360_Seo_Toolkit_Redirects_Tab::target_label( $rule ) ) );
				return;
		}
		WP_CLI::error( 'Use list, add, delete or test.' );
	}
}

class Wp360_Seo_Toolkit_Cli_404 {

	/**
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		global $wpdb;
		$action = $args[0] ?? 'list';
		Wp360_Seo_Toolkit_404_Monitor::ensure();
		if ( 'clear' === $action ) {
			Wp360_Seo_Toolkit_404_Monitor::clear();
			WP_CLI::success( '404 monitor cleared.' );
			return;
		}
		if ( 'list' !== $action ) {
			WP_CLI::error( 'Use list or clear.' );
		}
		$table = Wp360_Seo_Toolkit_404_Monitor::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- eigene Tabelle.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT path, hits, last_seen, referrer_host, is_bot, ignored FROM %i ORDER BY hits DESC, last_seen DESC', $table ), ARRAY_A );
		WP_CLI\Utils\format_items( 'table', $rows, array( 'path', 'hits', 'last_seen', 'referrer_host', 'is_bot', 'ignored' ) );
	}
}
