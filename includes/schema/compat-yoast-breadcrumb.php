<?php

/**
 * Ersatz fuer yoast_breadcrumb() (SPEC-seo-toolkit-schema.md, Abschnitt 4):
 * Viele Themes rufen die Funktion von Yoast auf. Geladen nur ueber
 * Wp360_Seo_Toolkit_Breadcrumbs_Output::maybe_provide_yoast_breadcrumb(),
 * also nur ohne aktives Yoast.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'yoast_breadcrumb' ) ) {
	/**
	 * Gleiche Unterschrift wie bei Yoast.
	 *
	 * @param string $before  Vor den Breadcrumbs.
	 * @param string $after   Nach den Breadcrumbs.
	 * @param bool   $display Ausgeben (true) oder zurueckgeben (false).
	 * @return string
	 */
	function yoast_breadcrumb( $before = '', $after = '', $display = true ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- bewusst der Name von Yoast, damit Themes ohne Aenderung Breadcrumbs zeigen; nur ohne aktives Yoast deklariert.
		$html = Wp360_Seo_Toolkit_Breadcrumbs::render();
		if ( '' === $html ) {
			return '';
		}
		// $before/$after kommen wie bei Yoast vom Theme (meist ein Wrapper-Tag); erlaubt ist, was in Beitraegen erlaubt ist.
		if ( $display ) {
			echo wp_kses_post( (string) $before ) . wp_kses( $html, Wp360_Seo_Toolkit_Breadcrumbs::allowed_html() ) . wp_kses_post( (string) $after );
			return '';
		}

		return wp_kses_post( (string) $before ) . Wp360_Seo_Toolkit_Breadcrumbs::kses( $html ) . wp_kses_post( (string) $after );
	}
}
