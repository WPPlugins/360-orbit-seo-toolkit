<?php

/**
 * WP-CLI des Moduls `import` (SPEC-seo-toolkit-import.md, Abschnitt 6):
 *
 *   wp seo-toolkit import detect
 *   wp seo-toolkit import run <quelle> [--dry-run] [--overwrite] [--only=posts,terms,users,settings,redirects]
 *   wp seo-toolkit import undo
 *
 * Eigene Klasse mit __invoke, Argumente im Code geprueft (die minifizierten
 * Builds verlieren Doc-Kommentare, Projektregel). Ein abgebrochener Lauf wird
 * mit `run` und derselben Quelle fortgesetzt.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Cli_Import {

	const USAGE = 'Usage: wp seo-toolkit import detect | run <source> [--dry-run] [--overwrite] [--only=posts,terms,users,settings,redirects] | undo';

	/**
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! class_exists( 'Wp360_Seo_Toolkit_Import' ) || ! in_array( 'import', Wp360_Seo_Toolkit_Plugin::started(), true ) ) {
			WP_CLI::error( 'The module "import" is switched off.' );
		}
		Wp360_Seo_Toolkit_Import_Log::ensure();
		$action = $args[0] ?? '';
		if ( 'detect' === $action ) {
			$this->detect();
		} elseif ( 'run' === $action ) {
			$this->run( (string) ( $args[1] ?? '' ), $assoc_args );
		} elseif ( 'undo' === $action ) {
			$this->undo();
		} else {
			WP_CLI::error( self::USAGE );
		}
	}

	private function detect() {
		$rows = array();
		foreach ( Wp360_Seo_Toolkit_Import::detected() as $slug => $entry ) {
			$rows[] = array_merge(
				array(
					'source' => $slug,
					'name'   => $entry['name'],
					'active' => $entry['active'] ? 'yes' : 'no',
				),
				$entry['counts']
			);
		}
		if ( ! $rows ) {
			WP_CLI::log( 'No data from another SEO plugin found.' );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'source', 'name', 'active', 'settings', 'posts', 'terms', 'users', 'redirects' ) );
	}

	/**
	 * @param string $source     Quelle.
	 * @param array  $assoc_args Optionen.
	 */
	private function run( $source, array $assoc_args ) {
		$sources = Wp360_Seo_Toolkit_Import::sources();
		if ( ! isset( $sources[ $source ] ) ) {
			WP_CLI::error( 'Unknown source. Available: ' . implode( ', ', array_keys( $sources ) ) );
		}
		$dry       = ! empty( $assoc_args['dry-run'] );
		$overwrite = ! empty( $assoc_args['overwrite'] );
		$areas     = isset( $assoc_args['only'] ) ? Wp360_Seo_Toolkit_Import::clean_areas( (string) $assoc_args['only'] ) : Wp360_Seo_Toolkit_Import::clean_areas( array() );
		if ( isset( $assoc_args['only'] ) && count( $areas ) !== count( array_filter( explode( ',', (string) $assoc_args['only'] ) ) ) ) {
			WP_CLI::error( 'Unknown area in --only. Allowed: ' . implode( ',', Wp360_Seo_Toolkit_Import_Source::AREAS ) );
		}

		$state = Wp360_Seo_Toolkit_Import::state();
		if ( $state && empty( $state['done'] ) && $state['source'] === $source && (bool) $state['dry'] === $dry && (bool) $state['overwrite'] === $overwrite && $state['areas'] === $areas ) {
			WP_CLI::log( 'Continuing the interrupted run ' . $state['id'] . '.' );
		} else {
			$state = Wp360_Seo_Toolkit_Import::start(
				$source,
				array(
					'dry'       => $dry,
					'overwrite' => $overwrite,
					'areas'     => $areas,
				)
			);
			if ( is_wp_error( $state ) ) {
				WP_CLI::error( $state->get_error_message() );
			}
		}
		while ( empty( $state['done'] ) ) {
			$state = Wp360_Seo_Toolkit_Import::step();
			if ( is_wp_error( $state ) ) {
				WP_CLI::error( $state->get_error_message() );
			}
			WP_CLI::log( sprintf( '%d %%', Wp360_Seo_Toolkit_Import::progress( $state ) ) );
		}

		$counts = Wp360_Seo_Toolkit_Import_Log::counts( $state['id'] );
		$rows   = array();
		foreach ( $state['areas'] as $area ) {
			$row = array( 'area' => $area );
			foreach ( Wp360_Seo_Toolkit_Import_Log::STATUSES as $status ) {
				$row[ $status ] = (int) ( $counts[ $area ][ $status ] ?? 0 );
			}
			$rows[] = $row;
		}
		WP_CLI\Utils\format_items( 'table', $rows, array_merge( array( 'area' ), Wp360_Seo_Toolkit_Import_Log::STATUSES ) );
		WP_CLI::success( ( $dry ? 'Dry run' : 'Import' ) . ' finished: run ' . $state['id'] . ( $dry ? ' (nothing changed).' : '. Deactivate the old plugin, then run: wp seo-toolkit self-test' ) );
	}

	private function undo() {
		do {
			$result = Wp360_Seo_Toolkit_Import::undo_step();
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
		} while ( ! $result['done'] );
		WP_CLI::success( sprintf( 'Undone: %d values restored, %d edited redirects kept.', $result['restored'], $result['kept'] ) );
	}
}
