<?php

/**
 * Speichern der Reiter per fetch an admin-ajax.php (SPEC-seo-toolkit-core.md, Abschnitt 9).
 *
 * Ein Formular sendet `section` und `values[...]`. Gespeichert wird nur ein
 * angemeldeter Abschnitt, nur mit Nonce und dem Recht `wp360_st_manage`, und
 * immer durch die Bereinigung des Abschnitts (Wp360_Seo_Toolkit_Settings::save()).
 * Ein Formular darf nur einen Teil eines Abschnitts senden; die uebrigen
 * Schluessel bleiben, wie sie sind.
 *
 * prepare() und merge() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ajax {

	const NONCE = 'wp360_st_save';

	const ACTION = 'wp360_st_save';

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Formularwerte in die Form des Abschnitts bringen (Textfelder mit einer
	 * Adresse je Zeile werden zu Listen). Reine Logik.
	 *
	 * @param string $section Abschnitt.
	 * @param mixed  $values  Formularwerte.
	 * @return array
	 */
	public static function prepare( $section, $values ) {
		$values = is_array( $values ) ? $values : array();
		if ( 'core' === $section && isset( $values['site'] ) && is_array( $values['site'] ) && isset( $values['site']['profiles'] ) && is_string( $values['site']['profiles'] ) ) {
			$values['site']['profiles'] = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $values['site']['profiles'] ) ?: array() ) ) );
		}

		/**
		 * Module bringen ihre Formularwerte hier in Form.
		 *
		 * @param array  $values  Formularwerte.
		 * @param string $section Abschnitt.
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'wp360_st_save_input', $values, $section ) : $values;
	}

	/**
	 * Gesendete Schluessel ersetzen die gespeicherten, alle anderen bleiben. Reine Logik.
	 *
	 * @param array $current Gespeicherte Werte des Abschnitts.
	 * @param array $input   Gesendete Werte.
	 * @return array
	 */
	public static function merge( array $current, array $input ) {
		return array_replace( $current, $input );
	}

	public static function handle_save() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}

		$section  = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$sections = Wp360_Seo_Toolkit_Settings::all();
		if ( ! isset( $sections[ $section ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown settings section.', '360-orbit-seo-toolkit' ) ), 400 );
		}

		$input  = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		$values = self::merge( $sections[ $section ], self::prepare( $section, $input ) );
		Wp360_Seo_Toolkit_Settings::save( $section, $values );

		wp_send_json_success( array( 'message' => __( 'Settings saved.', '360-orbit-seo-toolkit' ) ) );
	}
}
