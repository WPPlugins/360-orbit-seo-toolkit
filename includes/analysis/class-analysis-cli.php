<?php

/**
 * WP-CLI des Moduls `analysis` (SPEC-seo-toolkit-analysis.md, Abschnitt 7):
 * `wp seo-toolkit analysis run [--post_type=<typ>] [--ids=<1,2,3>]`
 * rechnet die gespeicherten Ergebnisse neu (ohne Pixel-Pruefungen, die nur
 * der Editor misst). Eigene Klasse mit __invoke, weil die minifizierten
 * Builds keine Doc-Kommentare behalten (Projektregel).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Cli_Analysis {

	/** Beitraege je Paket. */
	const BATCH = 100;

	/**
	 * @param array $args       Argumente.
	 * @param array $assoc_args Optionen.
	 */
	public function __invoke( $args, $assoc_args ) {
		$action = $args[0] ?? '';
		if ( 'run' !== $action ) {
			WP_CLI::error( 'Usage: wp seo-toolkit analysis run [--post_type=<type>] [--ids=<1,2,3>]' );
		}
		if ( ! class_exists( 'Wp360_Seo_Toolkit_Analysis' ) || ! Wp360_Seo_Toolkit_Plugin::is_enabled( 'analysis' ) ) {
			WP_CLI::error( 'The module "analysis" is switched off.' );
		}
		$types = Wp360_Seo_Toolkit_Analysis::post_types();
		if ( isset( $assoc_args['post_type'] ) ) {
			$wanted = array_map( 'sanitize_key', explode( ',', (string) $assoc_args['post_type'] ) );
			$off    = array_diff( $wanted, $types );
			if ( $off ) {
				WP_CLI::error( sprintf( 'No analysis for: %s', implode( ', ', $off ) ) );
			}
			$types = $wanted;
		}
		$query = array(
			'post_type'              => $types,
			'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'posts_per_page'         => self::BATCH,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( isset( $assoc_args['ids'] ) ) {
			$query['post__in'] = array_filter( array_map( 'absint', explode( ',', (string) $assoc_args['ids'] ) ) );
		}

		$counts = array(
			'green'  => 0,
			'yellow' => 0,
			'red'    => 0,
		);
		$done   = 0;
		$page   = 1;
		do {
			$ids = get_posts( $query + array( 'paged' => $page ) );
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( ! $post instanceof WP_Post ) {
					continue;
				}
				$result = Wp360_Seo_Toolkit_Analysis::store( $post );
				$light  = (string) $result['seo']['light'];
				if ( isset( $counts[ $light ] ) ) {
					++$counts[ $light ];
				}
				++$done;
			}
			++$page;
			// Speicher der Objekt-Caches zwischen den Paketen freigeben.
			wp_cache_flush_runtime();
		} while ( count( $ids ) === self::BATCH );

		WP_CLI::success( sprintf( '%d analysed (SEO: %d green, %d yellow, %d red).', $done, $counts['green'], $counts['yellow'], $counts['red'] ) );
	}
}
