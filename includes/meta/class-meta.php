<?php

/**
 * Modul `meta`: Titel, Beschreibung, Canonical, Robots, Open Graph
 * (SPEC-seo-toolkit-meta.md).
 *
 * init() meldet den Einstellungsabschnitt und die Felder an. Die Felder bleiben
 * auch im Konfliktmodus bearbeitbar; Haken fuer die Ausgabe auf der Website
 * (Head, Archives) nur nach Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ).
 *
 * Robots-Standards fuer Inhaltstypen, Taxonomien und Autorenarchiv liegen in
 * `core.indexing` (Assistent); hier nur, was dort nicht steht.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Meta {

	/** Archive mit eigener Vorlage (ohne Slug). */
	const ARCHIVES = array( 'home', 'author', 'date', 'search', '404' );

	/** Verifizierungs-Tags: Dienst => Name des Meta-Tags. */
	const VERIFICATION = array(
		'google'    => 'google-site-verification',
		'bing'      => 'msvalidate.01',
		'yandex'    => 'yandex-verification',
		'pinterest' => 'p:domain_verify',
		'baidu'     => 'baidu-site-verification',
	);

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_section( 'meta', self::defaults(), array( __CLASS__, 'sanitize' ) );
		Wp360_Seo_Toolkit_Fields::init();
		Wp360_Seo_Toolkit_Editor::init();
		add_filter( 'wp360_st_front_noindex', array( 'Wp360_Seo_Toolkit_Head', 'front_noindex' ) );
		add_filter( 'wp360_st_no_title_tag', array( __CLASS__, 'no_title_tag' ) );
		// Formulare im Backend; ihre Speicher-Haken pruefen eigene Nonces.
		Wp360_Seo_Toolkit_Classic_Metabox::init();
		Wp360_Seo_Toolkit_Term_Fields::init();
		Wp360_Seo_Toolkit_User_Fields::init();
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Meta_Settings_Tab::init();
		}
		if ( Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ) ) {
			Wp360_Seo_Toolkit_Head::init();
			Wp360_Seo_Toolkit_Archives::init();
			Wp360_Seo_Toolkit_Admin_Bar::init();
			Wp360_Seo_Toolkit_Rest::init();
		}
	}

	/**
	 * Fakt fuer die Uebersicht: Das Theme meldet `title-tag` nicht an, der Titel
	 * kann dann nicht gesetzt werden. Block-Themes haben die Unterstuetzung immer.
	 *
	 * @return bool
	 */
	public static function no_title_tag() {
		return ! current_theme_supports( 'title-tag' ) && ! wp_is_block_theme();
	}

	/**
	 * Standardwerte des Abschnitts. Vorlagen fehlen absichtlich (leer = eingebaute
	 * Vorlage, siehe default_template()), damit neue Inhaltstypen sofort eine haben.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Schluessel => array( 'title' => …, 'description' => … ); Schluessel siehe template_key().
			'templates'            => array(),
			'date_archive_noindex' => true,
			'empty_terms_noindex'  => true,
			// Anhang-IDs: Standardbild fuer soziale Netzwerke, Bild der Startseite mit Beitraegen.
			'social_image'         => 0,
			'home_image'           => 0,
			// X-Benutzername der Website (twitter:site), ohne @.
			'x_site'               => '',
			// Anhangseiten auf die Datei weiterleiten (nur wenn WordPress sie zeigt), sonst noindex.
			'attachment_redirect'  => true,
			'remove_replytocom'    => true,
			'feeds_noindex'        => true,
			'comment_feeds_off'    => false,
			// Codes der Verifizierungs-Tags, nur auf der Startseite.
			'verification'         => array_fill_keys( array_keys( self::VERIFICATION ), '' ),
			// Inhaltstyp => SEO-Felder im Editor zeigen (fehlt = ja).
			'editor_fields'        => array(),
		);
	}

	/**
	 * Bereinigung. Reine Logik bis auf die Textbereinigung.
	 *
	 * @param array $values Gefuellte Werte.
	 * @return array
	 */
	public static function sanitize( array $values ) {
		$templates = array();
		foreach ( (array) $values['templates'] as $key => $template ) {
			// PHP macht aus dem Schluessel '404' eine Zahl.
			$key = (string) $key;
			if ( ! self::is_template_key( $key ) || ! is_array( $template ) ) {
				continue;
			}
			$clean = array();
			foreach ( array( 'title', 'description' ) as $part ) {
				if ( isset( $template[ $part ] ) && is_scalar( $template[ $part ] ) ) {
					$clean[ $part ] = Wp360_Seo_Toolkit_Fields::sanitize( 'title' === $part ? 'text' : 'textarea', $template[ $part ] );
				}
			}
			if ( $clean ) {
				$templates[ $key ] = $clean;
			}
		}

		$editor_fields = array();
		foreach ( (array) $values['editor_fields'] as $type => $on ) {
			if ( is_string( $type ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $type ) ) {
				$editor_fields[ $type ] = (bool) $on;
			}
		}

		$verification = array();
		foreach ( array_keys( self::VERIFICATION ) as $service ) {
			$verification[ $service ] = self::verification_code( $values['verification'][ $service ] ?? '' );
		}

		return array(
			'templates'            => $templates,
			'date_archive_noindex' => (bool) $values['date_archive_noindex'],
			'empty_terms_noindex'  => (bool) $values['empty_terms_noindex'],
			'social_image'         => max( 0, (int) $values['social_image'] ),
			'home_image'           => max( 0, (int) $values['home_image'] ),
			'x_site'               => Wp360_Seo_Toolkit_Social::handle( $values['x_site'] ),
			'attachment_redirect'  => (bool) $values['attachment_redirect'],
			'remove_replytocom'    => (bool) $values['remove_replytocom'],
			'feeds_noindex'        => (bool) $values['feeds_noindex'],
			'comment_feeds_off'    => (bool) $values['comment_feeds_off'],
			'verification'         => $verification,
			'editor_fields'        => $editor_fields,
		);
	}

	/**
	 * Code eines Verifizierungs-Tags. Nimmt auch das ganze eingefuegte Meta-Tag
	 * und holt den Wert aus `content`. Reine Logik.
	 *
	 * @param mixed $value Eingabe.
	 * @return string Nur Buchstaben, Ziffern und - _ = . : ; sonst leer.
	 */
	public static function verification_code( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( preg_match( '/\bcontent\s*=\s*(["\'])(.*?)\1/i', $value, $match ) ) {
			$value = trim( $match[2] );
		}

		return 1 === preg_match( '/^[A-Za-z0-9_\-=.:]{1,128}$/', $value ) ? $value : '';
	}

	/**
	 * Gueltige Vorlagen-Schluessel: post:<typ>, tax:<taxonomie>, pta:<typ> (Archiv
	 * des Inhaltstyps) oder ein Archiv aus ARCHIVES.
	 *
	 * @param string $key Schluessel.
	 * @return bool
	 */
	public static function is_template_key( $key ) {
		return in_array( $key, self::ARCHIVES, true ) || 1 === preg_match( '/^(post|tax|pta):[a-z0-9_-]{1,32}$/', (string) $key );
	}

	/**
	 * Eingebaute Vorlage laut Spec (Abschnitt 2, Standardvorlagen).
	 *
	 * @param string $key Vorlagen-Schluessel.
	 * @return array{title: string, description: string}
	 */
	public static function default_template( $key ) {
		$group = strstr( (string) $key, ':', true );
		if ( false === $group ) {
			$group = (string) $key;
		}
		switch ( $group ) {
			case 'post':
				return array(
					'title'       => '%title% %sep% %sitename%',
					'description' => '%excerpt%',
				);
			case 'tax':
				return array(
					'title'       => '%term% %page% %sep% %sitename%',
					'description' => '%term_description%',
				);
			case 'pta':
				return array(
					'title'       => '%pt_plural% %page% %sep% %sitename%',
					'description' => '',
				);
			case 'author':
				return array(
					'title'       => '%author% %page% %sep% %sitename%',
					'description' => '',
				);
			case 'date':
				return array(
					'title'       => '%date% %page% %sep% %sitename%',
					'description' => '',
				);
			case 'search':
				/* translators: %s: the search phrase variable, keep it as it is */
				$label = defined( 'WPINC' ) ? __( 'Search for “%s”', '360-orbit-seo-toolkit' ) : 'Search for “%s”';
				return array(
					'title'       => sprintf( $label, '%searchphrase%' ) . ' %page% %sep% %sitename%',
					'description' => '',
				);
			case '404':
				$label = defined( 'WPINC' ) ? __( 'Page not found', '360-orbit-seo-toolkit' ) : 'Page not found';
				return array(
					'title'       => $label . ' %sep% %sitename%',
					'description' => '',
				);
			case 'home':
				return array(
					'title'       => '%sitename% %sep% %sitedesc%',
					'description' => '%sitedesc%',
				);
		}

		return array(
			'title'       => '',
			'description' => '',
		);
	}

	/**
	 * Vorlage aus den Einstellungen, leere Teile aus der eingebauten Vorlage.
	 *
	 * @param string     $key   Vorlagen-Schluessel.
	 * @param array|null $saved Gespeicherte Vorlagen (null = aus den Einstellungen).
	 * @return array{title: string, description: string}
	 */
	public static function template( $key, $saved = null ) {
		$key = (string) $key;
		if ( null === $saved ) {
			$saved = (array) Wp360_Seo_Toolkit_Settings::get( 'meta', 'templates' );
		}
		$template = self::default_template( $key );
		foreach ( array( 'title', 'description' ) as $part ) {
			if ( isset( $saved[ $key ][ $part ] ) && '' !== trim( (string) $saved[ $key ][ $part ] ) ) {
				$template[ $part ] = (string) $saved[ $key ][ $part ];
			}
		}

		return $template;
	}
}
