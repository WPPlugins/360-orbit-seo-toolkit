<?php

/**
 * WP-CLI: `wp seo-toolkit status`, `wp seo-toolkit module list|enable|disable <id>`,
 * `wp seo-toolkit self-test`. Weitere Befehle tragen die Module selbst ein.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Cli {

	/**
	 * Zeigt die Statuspruefungen, aktive SEO-Plugins und die Module.
	 *
	 * ## EXAMPLES
	 *
	 *     wp seo-toolkit status
	 *
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function status( $args, $assoc_args ) {
		WP_CLI::log( 'SEO Toolkit ' . WP360_ST_VERSION . ' (' . Wp360_Seo_Toolkit_Plugin::tier() . ')' );
		$rows = array();
		foreach ( Wp360_Seo_Toolkit_Overview::items() as $item ) {
			$text   = Wp360_Seo_Toolkit_Overview::text( $item );
			$rows[] = array(
				'level'   => $item['level'],
				'check'   => $item['id'],
				'message' => $text['label'],
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'level', 'check', 'message' ) );
		$this->module( array( 'list' ), array() );
	}

	/**
	 * Listet Module oder schaltet eines ein oder aus.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : list, enable oder disable.
	 *
	 * [<id>]
	 * : Modul-ID (z. B. meta, sitemaps, redirects).
	 *
	 * ## EXAMPLES
	 *
	 *     wp seo-toolkit module list
	 *     wp seo-toolkit module disable redirects
	 *
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function module( $args, $assoc_args ) {
		$action = $args[0] ?? 'list';
		if ( 'list' === $action ) {
			$rows = array();
			foreach ( Wp360_Seo_Toolkit_Plugin::MODULES as $id => $module ) {
				$on     = Wp360_Seo_Toolkit_Plugin::is_enabled( $id );
				$rows[] = array(
					'module' => $id,
					'status' => $on ? 'on' : 'off',
					'output' => $on && ! Wp360_Seo_Toolkit_Plugin::may_output( $id ) ? 'silent' : '',
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'module', 'status', 'output' ) );
			return;
		}
		if ( ! in_array( $action, array( 'enable', 'disable' ), true ) ) {
			WP_CLI::error( 'Use list, enable or disable.' );
		}
		$id = $args[1] ?? '';
		if ( ! isset( Wp360_Seo_Toolkit_Plugin::MODULES[ $id ] ) ) {
			WP_CLI::error( 'Unknown module. Known: ' . implode( ', ', array_keys( Wp360_Seo_Toolkit_Plugin::MODULES ) ) );
		}
		$core                   = (array) Wp360_Seo_Toolkit_Settings::get( 'core' );
		$core['modules'][ $id ] = 'enable' === $action;
		Wp360_Seo_Toolkit_Settings::save( 'core', $core );
		WP_CLI::success( $id . ': ' . ( 'enable' === $action ? 'on' : 'off' ) );
	}
}

/**
 * `wp seo-toolkit self-test`: eigene Klasse, weil die minifizierten Builds
 * keine Doc-Kommentare (und damit kein @subcommand) behalten.
 */
class Wp360_Seo_Toolkit_Cli_Self_Test {

	/**
	 * Fuehrt den Selbsttest „doppelte Ausgabe“ aus.
	 *
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		$result = Wp360_Seo_Toolkit_Self_Test::run();
		$rows   = array();
		foreach ( $result['pages'] as $page ) {
			$rows[] = array_merge(
				array(
					'url'   => $page['url'],
					'error' => $page['error'] ?? '',
				),
				$page['counts'] ?? array()
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array_merge( array( 'url', 'error' ), array_keys( Wp360_Seo_Toolkit_Self_Test::ELEMENTS ) ) );
		$duplicates = Wp360_Seo_Toolkit_Self_Test::duplicates( $result );
		if ( $duplicates ) {
			WP_CLI::warning( 'Duplicate output found.' );
		} else {
			WP_CLI::success( 'No duplicate output.' );
		}
	}
}
