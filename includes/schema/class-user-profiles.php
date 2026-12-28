<?php

/**
 * Profil-Adressen von Autoren fuer `sameAs` (SPEC-seo-toolkit-schema.md,
 * Abschnitte 2 und 6): LinkedIn, Instagram, Facebook, YouTube, Mastodon im
 * Benutzerprofil, gespeichert als Liste in `_wp360_st_profiles`. Die Website
 * kommt aus dem Feld „Website“ von WordPress, X aus dem X-Benutzernamen (`meta`).
 *
 * Bearbeiten darf, wer das Profil bearbeiten darf (`edit_user`, auch das
 * eigene): Es sind oeffentliche Links (entschieden in T20, 25.11.2026). Nicht
 * in der REST-API.
 *
 * clean() ist reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_User_Profiles {

	const META = '_wp360_st_profiles';

	const NONCE = 'wp360_st_profiles';

	/** Felder: Schluessel => Beschriftung (nicht uebersetzt, Markennamen). */
	const NETWORKS = array(
		'linkedin'  => 'LinkedIn',
		'instagram' => 'Instagram',
		'facebook'  => 'Facebook',
		'youtube'   => 'YouTube',
		'mastodon'  => 'Mastodon',
	);

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'edit_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'personal_options_update', array( __CLASS__, 'save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save' ) );
		add_filter( 'wp360_st_schema_person_profiles', array( __CLASS__, 'same_as' ), 10, 2 );
	}

	/**
	 * Adressen bereinigen: nur http(s), je Netzwerk eine. Reine Logik.
	 *
	 * @param array $input Netzwerk => Adresse.
	 * @return array<string, string>
	 */
	public static function clean( array $input ) {
		$out = array();
		foreach ( array_keys( self::NETWORKS ) as $key ) {
			$url = trim( is_scalar( $input[ $key ] ?? null ) ? (string) $input[ $key ] : '' );
			if ( '' !== $url && 1 === preg_match( '#^https?://[^\s/$.?\#][^\s<>"]*$#i', $url ) && strlen( $url ) <= 300 ) {
				$out[ $key ] = $url;
			}
		}

		return $out;
	}

	/**
	 * @param int $user_id Benutzer.
	 * @return array<string, string>
	 */
	public static function get( $user_id ) {
		$value = get_user_meta( (int) $user_id, self::META, true );

		return is_array( $value ) ? self::clean( $value ) : array();
	}

	/**
	 * Filter `wp360_st_schema_person_profiles`: Website, Netzwerke, X.
	 *
	 * @param array   $profiles Bisher.
	 * @param WP_User $user     Benutzer.
	 * @return array<int, string>
	 */
	public static function same_as( $profiles, $user ) {
		if ( ! $user instanceof WP_User ) {
			return (array) $profiles;
		}
		$urls = (array) $profiles;
		// Nur das Format pruefen: wp_http_validate_url() loest den Host per DNS auf (bei jedem Seitenaufruf).
		if ( 1 === preg_match( '#^https?://[^\s/$.?\#][^\s<>"]*$#i', (string) $user->user_url ) ) {
			$urls[] = (string) $user->user_url;
		}
		$urls = array_merge( $urls, array_values( self::get( $user->ID ) ) );
		$x    = (string) get_user_meta( $user->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'x_username', true );
		if ( '' !== $x ) {
			$urls[] = 'https://x.com/' . $x;
		}

		return array_values( array_unique( $urls ) );
	}

	/** @param WP_User $user Benutzer. */
	public static function render( $user ) {
		if ( ! $user instanceof WP_User || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$values = self::get( $user->ID );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<h2><?php esc_html_e( 'Profiles for search engines', '360-orbit-seo-toolkit' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Links to the profiles of this person. Search engines use them to connect the author with these profiles (sameAs). The website comes from the field “Website” above.', '360-orbit-seo-toolkit' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( self::NETWORKS as $key => $label ) : ?>
				<tr>
					<th scope="row"><label for="wp360-st-profile-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td><input type="url" class="regular-text code" id="wp360-st-profile-<?php echo esc_attr( $key ); ?>" name="wp360_st_profiles[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $values[ $key ] ?? '' ); ?>" placeholder="https://"></td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/** @param int $user_id Benutzer. */
	public static function save( $user_id ) {
		if ( ! current_user_can( 'edit_user', (int) $user_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) ) {
			return;
		}
		$input  = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST['wp360_st_profiles'] ) && is_array( $_POST['wp360_st_profiles'] ) ? wp_unslash( $_POST['wp360_st_profiles'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		$values = self::clean( (array) $input );
		if ( $values ) {
			update_user_meta( (int) $user_id, self::META, array_map( 'esc_url_raw', $values ) );
		} else {
			delete_user_meta( (int) $user_id, self::META );
		}
	}
}
