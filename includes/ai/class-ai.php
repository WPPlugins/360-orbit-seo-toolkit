<?php

/**
 * Modul `ai` (SPEC-seo-toolkit-ai.md): Vorschlaege fuer Titel, Beschreibung,
 * Social-Texte und Alt-Texte ueber den AI Client von WordPress (ab 7.0).
 *
 * - Standardmaessig aus (Einstellung `ai.enabled`); ohne eingerichtete
 *   Verbindung unter Einstellungen → Verbindungen geht nichts hinaus, und
 *   nichts laeuft ohne Klick (kein Speichern, Import, Cron).
 * - Das Toolkit speichert keinen Schluessel und spricht keinen Anbieter
 *   selbst an (Entscheidung 27.11.2026).
 * - Recht `wp360_st_use_ai` (Administrator, Redakteur), Grenze je Benutzer und Stunde.
 * - Protokoll nur als Zaehler je Monat, ohne Inhalt.
 *
 * sanitize(), rate_next() und stats_add() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ai {

	const STATS_OPTION = 'wp360_st_ai_stats';

	const RATE_TRANSIENT = 'wp360_st_ai_rate_';

	/** Hoechste einstellbare Grenze je Stunde. */
	const MAX_LIMIT = 500;

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'ai', self::defaults(), array( __CLASS__, 'sanitize' ) );
		Wp360_Seo_Toolkit_Ai_Rest::init();
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Ai_Tab::init();
			add_filter( 'wp360_st_module_status', array( __CLASS__, 'status' ), 10, 2 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
			add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
			add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue_editor' ) );
		}
	}

	/** Knoepfe nur, wenn eingeschaltet, verbunden und der Benutzer darf. */
	private static function show_buttons() {
		return self::user_can() && self::ready();
	}

	/** Seitenleiste, Bild-Block, Mediathek-Dialog. */
	public static function enqueue_editor() {
		if ( ! self::show_buttons() ) {
			return;
		}
		self::enqueue_script();
	}

	/**
	 * Klassischer Editor, Mediathek, Anhang bearbeiten und Reiter „KI“.
	 *
	 * @param string $hook Seite.
	 */
	public static function enqueue_admin( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		$tab = isset( $_GET['page'], $_GET['tab'] ) && Wp360_Seo_Toolkit_Plugin::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'ai' === $tab && current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			self::enqueue_script();
			return;
		}
		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'upload.php' ), true ) && self::show_buttons() ) {
			self::enqueue_script();
		}
	}

	private static function enqueue_script() {
		if ( wp_script_is( 'wp360-st-ai', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'wp360-st-ai', WP360_ST_URL . 'assets/ai.css', array(), WP360_ST_VERSION );
		wp_enqueue_script( 'wp360-st-ai', WP360_ST_URL . 'assets/ai.js', array( 'wp-api-fetch', 'wp-hooks', 'wp-element', 'wp-components', 'wp-data', 'wp-compose', 'wp-i18n' ), WP360_ST_VERSION, true );
		$fields = array();
		foreach ( Wp360_Seo_Toolkit_Ai_Prompt::FIELDS as $field => $spec ) {
			$fields[ $field ] = array(
				'max'   => $spec['max'],
				'min'   => $spec['min'],
				'count' => $spec['count'],
			);
		}
		wp_localize_script(
			'wp360-st-ai',
			'wp360StAi',
			array(
				'suggest' => '/' . Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/ai/suggest',
				'test'    => '/' . Wp360_Seo_Toolkit_Editor::REST_NAMESPACE . '/ai/test',
				'buttons' => self::show_buttons(),
				'fields'  => $fields,
				'strings' => array(
					'suggest'    => __( 'Suggest', '360-orbit-seo-toolkit' ),
					'suggestAlt' => __( 'Suggest alt text', '360-orbit-seo-toolkit' ),
					'working'    => __( 'Asking the AI …', '360-orbit-seo-toolkit' ),
					'pick'       => __( 'Click a suggestion to use it:', '360-orbit-seo-toolkit' ),
					'use'        => __( 'Use', '360-orbit-seo-toolkit' ),
					'discard'    => __( 'Discard', '360-orbit-seo-toolkit' ),
					/* translators: %d: number of characters */
					'chars'      => __( '%d characters', '360-orbit-seo-toolkit' ),
					'send'       => __( 'Send anyway', '360-orbit-seo-toolkit' ),
					'failed'     => __( 'The suggestion failed.', '360-orbit-seo-toolkit' ),
					'saveFirst'  => __( 'Save the image first.', '360-orbit-seo-toolkit' ),
					'panel'      => __( 'AI suggestion', '360-orbit-seo-toolkit' ),
					'testing'    => __( 'Testing …', '360-orbit-seo-toolkit' ),
					/* translators: %s: sample suggestion returned by the AI */
					'testOk'     => __( 'The connection works. Sample: %s', '360-orbit-seo-toolkit' ),
				),
			)
		);
	}

	/** @return array Standardwerte des Abschnitts `ai`. */
	public static function defaults() {
		return array(
			'enabled'      => false,
			'hourly_limit' => 30,
		);
	}

	/**
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		return array(
			'enabled'      => (bool) $values['enabled'],
			'hourly_limit' => max( 0, min( self::MAX_LIMIT, (int) $values['hourly_limit'] ) ),
		);
	}

	/** @return bool Eingeschaltet und mindestens eine Verbindung eingerichtet. */
	public static function ready() {
		return (bool) Wp360_Seo_Toolkit_Settings::get( 'ai', 'enabled' ) && array() !== Wp360_Seo_Toolkit_Ai_Client::connected();
	}

	/** @return bool Der aktuelle Benutzer darf KI-Vorschlaege abrufen. */
	public static function user_can() {
		return current_user_can( Wp360_Seo_Toolkit_Roles::USE_AI );
	}

	/** @return string Adresse der Seite „Verbindungen“ von WordPress. */
	public static function connectors_url() {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * Naechster Zustand der Stundengrenze. Reine Logik.
	 *
	 * @param mixed $state Gespeichert: array( start, count ) oder nichts.
	 * @param int   $limit Grenze je Stunde (0 = keine Grenze).
	 * @param int   $now   Zeitstempel.
	 * @return array{allowed: bool, state: array{start: int, count: int}, retry: int}
	 */
	public static function rate_next( $state, $limit, $now ) {
		$start = is_array( $state ) ? (int) ( $state['start'] ?? 0 ) : 0;
		$count = is_array( $state ) ? (int) ( $state['count'] ?? 0 ) : 0;
		if ( ! is_array( $state ) || $now - $start >= HOUR_IN_SECONDS || $start > $now ) {
			$start = $now;
			$count = 0;
		}
		$allowed = $limit <= 0 || $count < $limit;

		return array(
			'allowed' => $allowed,
			'state'   => array(
				'start' => $start,
				'count' => $allowed ? $count + 1 : $count,
			),
			'retry'   => $allowed ? 0 : max( 1, $start + HOUR_IN_SECONDS - $now ),
		);
	}

	/**
	 * Einen Vorschlag gegen die Stundengrenze buchen.
	 *
	 * @param int $user_id Benutzer.
	 * @return int 0 = erlaubt, sonst Sekunden bis zum naechsten erlaubten Vorschlag.
	 */
	public static function consume( $user_id ) {
		$key  = self::RATE_TRANSIENT . (int) $user_id;
		$next = self::rate_next( get_transient( $key ), (int) Wp360_Seo_Toolkit_Settings::get( 'ai', 'hourly_limit' ), time() );
		if ( $next['allowed'] ) {
			set_transient( $key, $next['state'], HOUR_IN_SECONDS );
		}

		return $next['retry'];
	}

	/**
	 * Zaehler je Monat fortschreiben, hoechstens 12 Monate. Reine Logik.
	 *
	 * @param mixed  $stats Gespeichert: Monat => array( requests, errors ).
	 * @param string $month z. B. 2026-11.
	 * @param bool   $ok    Erfolgreich.
	 * @return array<string, array{requests: int, errors: int}>
	 */
	public static function stats_add( $stats, $month, $ok ) {
		$stats = is_array( $stats ) ? $stats : array();
		$row   = isset( $stats[ $month ] ) && is_array( $stats[ $month ] ) ? $stats[ $month ] : array();
		$row   = array(
			'requests' => (int) ( $row['requests'] ?? 0 ) + 1,
			'errors'   => (int) ( $row['errors'] ?? 0 ) + ( $ok ? 0 : 1 ),
		);
		$stats[ $month ] = $row;
		krsort( $stats );

		return array_slice( $stats, 0, 12, true );
	}

	/** @param bool $ok Erfolgreich. */
	public static function record( $ok ) {
		update_option( self::STATS_OPTION, self::stats_add( get_option( self::STATS_OPTION, array() ), gmdate( 'Y-m' ), (bool) $ok ), false );
	}

	/** @return array{requests: int, errors: int} Zaehler des laufenden Monats. */
	public static function month_stats() {
		$stats = get_option( self::STATS_OPTION, array() );
		$row   = is_array( $stats ) && isset( $stats[ gmdate( 'Y-m' ) ] ) ? (array) $stats[ gmdate( 'Y-m' ) ] : array();

		return array(
			'requests' => (int) ( $row['requests'] ?? 0 ),
			'errors'   => (int) ( $row['errors'] ?? 0 ),
		);
	}

	/**
	 * Kurzstatus in der Uebersicht.
	 *
	 * @param string $status Bisher.
	 * @param string $id     Modul.
	 * @return string
	 */
	public static function status( $status, $id ) {
		if ( 'ai' !== $id ) {
			return $status;
		}
		if ( ! Wp360_Seo_Toolkit_Ai_Client::supported() ) {
			return __( 'Needs WordPress 7.0 or later', '360-orbit-seo-toolkit' );
		}
		if ( ! self::ready() ) {
			return __( 'Not set up (switch on and connect an AI provider under Settings → Connectors)', '360-orbit-seo-toolkit' );
		}
		$month = self::month_stats();

		/* translators: 1: names of the connected AI providers, 2: number of suggestions this month */
		return sprintf( _n( '%1$s, %2$s suggestion this month', '%1$s, %2$s suggestions this month', $month['requests'], '360-orbit-seo-toolkit' ), implode( ', ', Wp360_Seo_Toolkit_Ai_Client::connected() ), number_format_i18n( $month['requests'] ) );
	}
}
