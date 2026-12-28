<?php

/**
 * Vorschlaege ueber den AI Client von WordPress (ab 7.0, `wp_ai_client_prompt()`;
 * SPEC-seo-toolkit-ai.md, Abschnitt 4, entschieden 27.11.2026).
 *
 * Das Toolkit spricht keinen KI-Anbieter selbst an und verwaltet keine
 * Schluessel: Anbieter und Schluessel richtet der Betreiber einmal unter
 * Einstellungen → Verbindungen ein (Anbieter-Plugins wie „AI Provider for
 * Anthropic“). connected() liest nur, ob dort ein Schluessel hinterlegt ist,
 * ohne Aufruf nach aussen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ai_Client {

	/** Platz fuer die Antwort (inklusive Denken bei Modellen, die das nicht abschalten). */
	const MAX_TOKENS = 4096;

	/** @return bool WordPress bringt den AI Client mit und laesst KI zu. */
	public static function supported() {
		return function_exists( 'wp_ai_client_prompt' ) && ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() );
	}

	/**
	 * Eingerichtete Verbindungen (KI-Anbieter mit aktivem Plugin und Schluessel).
	 *
	 * @return array<int, string> Namen, z. B. array( 'Anthropic' ).
	 */
	public static function connected() {
		if ( ! self::supported() || ! function_exists( 'wp_get_connectors' ) ) {
			return array();
		}
		$names = array();
		foreach ( (array) wp_get_connectors() as $id => $connector ) {
			if ( ! is_array( $connector ) || 'ai_provider' !== ( $connector['type'] ?? '' ) ) {
				continue;
			}
			$active = $connector['plugin']['is_active'] ?? null;
			if ( is_callable( $active ) && ! call_user_func( $active ) ) {
				continue;
			}
			$auth = (array) ( $connector['authentication'] ?? array() );
			if ( 'api_key' === ( $auth['method'] ?? '' ) && ! self::has_key( $auth ) ) {
				continue;
			}
			$names[] = (string) ( $connector['name'] ?? $id );
		}

		return $names;
	}

	/**
	 * Ob fuer eine Verbindung ein Schluessel hinterlegt ist (Option, Konstante oder Umgebung).
	 *
	 * @param array $auth Angaben `authentication` der Verbindung.
	 * @return bool
	 */
	private static function has_key( array $auth ) {
		$constant = (string) ( $auth['constant_name'] ?? '' );
		if ( '' !== $constant && defined( $constant ) && '' !== trim( (string) constant( $constant ) ) ) {
			return true;
		}
		$env = (string) ( $auth['env_var_name'] ?? '' );
		if ( '' !== $env && '' !== trim( (string) getenv( $env ) ) ) {
			return true;
		}
		$setting = (string) ( $auth['setting_name'] ?? '' );

		return '' !== $setting && '' !== trim( (string) get_option( $setting, '' ) );
	}

	/**
	 * Vorschlaege holen.
	 *
	 * @param array $prompt Ergebnis von Ai_Prompt::build().
	 * @return array<int, string>|WP_Error
	 */
	public static function suggest( array $prompt ) {
		if ( ! self::supported() ) {
			return new WP_Error( 'wp360_st_ai_unsupported', __( 'AI suggestions need WordPress 7.0 or later.', '360-orbit-seo-toolkit' ) );
		}
		$builder = wp_ai_client_prompt( (string) $prompt['user'] )
			->using_system_instruction( (string) $prompt['system'] )
			->using_max_tokens( self::MAX_TOKENS )
			->as_json_response( $prompt['schema'] );
		if ( ! empty( $prompt['image'] ) ) {
			$builder = $builder->with_file( 'data:' . $prompt['image']['mime'] . ';base64,' . $prompt['image']['data'], $prompt['image']['mime'] );
		}
		$text = $builder->generate_text();
		if ( is_wp_error( $text ) ) {
			/* translators: %s: error message of WordPress or the AI provider */
			return new WP_Error( 'wp360_st_ai_failed', sprintf( __( 'The AI provider reports: %s', '360-orbit-seo-toolkit' ), self::short( $text->get_error_message() ) ) );
		}
		$list = Wp360_Seo_Toolkit_Ai_Prompt::decode( (string) $text );
		if ( null === $list ) {
			return new WP_Error( 'wp360_st_ai_json', __( 'The answer of the AI provider could not be read. Please try again.', '360-orbit-seo-toolkit' ) );
		}
		$clean = Wp360_Seo_Toolkit_Ai_Prompt::clean( $list, (string) $prompt['field'], (int) $prompt['count'] );
		if ( ! $clean ) {
			return new WP_Error( 'wp360_st_ai_empty', __( 'The AI provider returned no suggestion. Please try again.', '360-orbit-seo-toolkit' ) );
		}

		return $clean;
	}

	/**
	 * Meldung kuerzen. Reine Logik.
	 *
	 * @param string $message Meldung.
	 * @return string Hoechstens 300 Zeichen, ohne Zeilenumbrueche.
	 */
	public static function short( $message ) {
		$message = trim( (string) preg_replace( '/\s+/', ' ', (string) $message ) );
		if ( '' === $message ) {
			return 'Unknown error.';
		}

		return mb_strlen( $message ) > 300 ? mb_substr( $message, 0, 299 ) . '…' : $message;
	}
}
