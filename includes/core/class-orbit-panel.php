<?php

/**
 * Kasten „SEO“ fuer die Uebersicht „360 WP Orbit“ (und auf Wunsch das
 * Dashboard): die Statuspruefungen der Uebersicht in Kurzform.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Orbit_Panel {

	public static function init() {
		add_filter( 'wp360_orbit_panels', array( __CLASS__, 'register' ) );
	}

	/**
	 * @param array<string, array> $panels Kaesten.
	 * @return array<string, array>
	 */
	public static function register( $panels ) {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return $panels;
		}
		$panels['seo'] = array(
			'title'    => __( 'SEO', '360-orbit-seo-toolkit' ),
			'render'   => array( __CLASS__, 'render' ),
			'priority' => 20,
		);

		return $panels;
	}

	public static function render() {
		// Kurzform: nur Fehler und Warnungen, sonst „Keine Probleme gefunden“.
		$items = array_values(
			array_filter(
				Wp360_Seo_Toolkit_Overview::items(),
				static fn ( $item ) => in_array( $item['level'], array( 'error', 'warn', 'ok' ), true )
			)
		);
		Wp360_Seo_Toolkit_Overview::render_items( $items );
		echo '<p style="margin:0"><a href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'overview' ) ) . '">' . esc_html__( 'Open SEO Toolkit', '360-orbit-seo-toolkit' ) . '</a></p>';
	}
}
