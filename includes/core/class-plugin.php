<?php

/**
 * Verdrahtung des SEO Toolkit: Module ein/aus, Aktivierung, Notausschalter
 * (SPEC-seo-toolkit-core.md, Abschnitte 2 und 11).
 *
 * Alle Dateien bindet die Hauptdatei ein (Pro-Dateien nur im Pro-Block, damit
 * `plugin:build` sie als Pro-only erkennt). Ob ein Modul wirkt, entscheidet
 * init(): Ein abgeschaltetes oder (in Free) ein Pro-Modul ruft sein init()
 * nicht auf und registriert damit keinen einzigen Haken.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Plugin {

	/**
	 * Module laut Modulkarte (SPEC-seo-toolkit.md, Abschnitt 0): ID => Klasse,
	 * Stufe und Standard. Klassen, die es (noch) nicht gibt, werden uebersprungen.
	 *
	 * @var array<string, array{class: string, tier: string, default: bool}>
	 */
	const MODULES = array(
		'meta'      => array(
			'class'   => 'Wp360_Seo_Toolkit_Meta',
			'tier'    => 'free',
			'default' => true,
		),
		'sitemaps'  => array(
			'class'   => 'Wp360_Seo_Toolkit_Sitemaps',
			'tier'    => 'free',
			'default' => true,
		),
		'schema'    => array(
			'class'   => 'Wp360_Seo_Toolkit_Schema',
			'tier'    => 'free',
			'default' => true,
		),
		'redirects' => array(
			'class'   => 'Wp360_Seo_Toolkit_Redirects',
			'tier'    => 'free',
			'default' => true,
		),
		'analysis'  => array(
			'class'   => 'Wp360_Seo_Toolkit_Analysis',
			'tier'    => 'free',
			'default' => true,
		),
		'import'    => array(
			'class'   => 'Wp360_Seo_Toolkit_Import',
			'tier'    => 'free',
			'default' => true,
		),
		// Ein, aber ohne Einschalten im Reiter und eigenen Schluessel geht nichts hinaus.
		'ai'        => array(
			'class'   => 'Wp360_Seo_Toolkit_Ai',
			'tier'    => 'free',
			'default' => true,
		),
	);

	/** Seite unter „360 WP Orbit“. */
	const PAGE_SLUG = 'wp360-seo-toolkit';

	/** Ziel aller Upsell-Links, fest (nicht ueber den Lizenzserver, der lokal abweicht). */
	const UPGRADE_URL = 'https://360wporbit.com/plugins/360-orbit-seo-toolkit';

	/** @var array<int, string> Module, deren init() in diesem Aufruf lief. */
	private static $started = array();

	public static function init() {
		Wp360_Seo_Toolkit_Settings::register_core();
		Wp360_Seo_Toolkit_Migrations::init();
		Wp360_Seo_Toolkit_Roles::init();
		// Backend bleibt auch mit Notausschalter bedienbar; Module melden ihre Reiter in init() an.
		if ( is_admin() ) {
			Wp360_Seo_Toolkit_Admin::init();
			Wp360_Seo_Toolkit_Ajax::init();
			Wp360_Seo_Toolkit_Conflicts::init();
			Wp360_Seo_Toolkit_Overview::init();
			Wp360_Seo_Toolkit_Setup_Wizard::init();
		}
		Wp360_Seo_Toolkit_Orbit_Panel::init();
		// Rewrite-Regeln der Sitemaps mit dem Zustand des Moduls abgleichen (auch wenn es aus ist).
		add_action( 'wp_loaded', array( 'Wp360_Seo_Toolkit_Sitemaps', 'sync_rewrite_rules' ) );

		// Auch mit Notausschalter oder Konflikt starten die Module (Backend,
		// Analyse, Import bleiben nutzbar); ihre Ausgabe fragt may_output().
		foreach ( self::MODULES as $id => $module ) {
			if ( self::is_enabled( $id ) && class_exists( $module['class'] ) ) {
				call_user_func( array( $module['class'], 'init' ) );
				self::$started[] = $id;
			}
		}
	}

	/** Aktivierungs-Hook: Einstellungen anlegen, Rechte vergeben, Migrationen ausfuehren. */
	public static function activate() {
		Wp360_Seo_Toolkit_Settings::register_core();
		Wp360_Seo_Toolkit_Settings::ensure_defaults();
		Wp360_Seo_Toolkit_Roles::seed_defaults();
		Wp360_Seo_Toolkit_Setup_Wizard::on_activate();
		Wp360_Seo_Toolkit_Migrations::run();
		// Tabelle der Weiterleitungen und Zaehler (Autoload; nach Neuinstallation mit erhaltenen Regeln neu gezaehlt).
		if ( class_exists( 'Wp360_Seo_Toolkit_Redirect_Store' ) ) {
			Wp360_Seo_Toolkit_Redirect_Store::install();
		}
	}

	/** Deaktivierungs-Hook: gespeicherte Rewrite-Regeln verwerfen (eigene Sitemap-Regeln). */
	public static function deactivate() {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Ob ein Modul eingeschaltet ist (Einstellung oder Standard) und zur Stufe passt.
	 *
	 * @param string $id Modul-ID.
	 * @return bool
	 */
	public static function is_enabled( $id ) {
		if ( ! isset( self::MODULES[ $id ] ) ) {
			return false;
		}

		return self::decide(
			self::MODULES[ $id ],
			(array) Wp360_Seo_Toolkit_Settings::get( 'core', 'modules' ),
			$id,
			self::tier()
		);
	}

	/**
	 * Entscheidung ein/aus. Reine Logik.
	 *
	 * @param array  $module   Eintrag aus MODULES.
	 * @param array  $settings Gespeicherte Schalter (ID => bool).
	 * @param string $id       Modul-ID.
	 * @param string $tier     'free' oder 'pro'.
	 * @return bool
	 */
	public static function decide( array $module, array $settings, $id, $tier ) {

		return array_key_exists( $id, $settings ) ? (bool) $settings[ $id ] : (bool) $module['default'];
	}

	/** @return array<int, string> Module, die in diesem Aufruf gestartet wurden. */
	public static function started() {
		return self::$started;
	}

	/** @return string 'free' oder 'pro'. */
	public static function tier() {
		return 'free';
	}


	/**
	 * Adresse eines Reiters der Plugin-Seite.
	 *
	 * @param string $tab  Reiter.
	 * @param array  $args Weitere Parameter.
	 * @return string
	 */
	public static function tab_url( $tab, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Darf ein Modul auf der Website ausgeben (Meta-Tags, Sitemap, Schema,
	 * Weiterleitungen)? Nein mit Notausschalter und, fuer Module mit Ausgabe,
	 * solange ein anderes SEO-Plugin laeuft (ausser „Trotz … ausgeben“).
	 * Jedes Modul fragt das, bevor es Frontend-Haken einhaengt.
	 *
	 * @param string $module Modul-ID.
	 * @return bool
	 */
	public static function may_output( $module ) {
		if ( ! in_array( $module, Wp360_Seo_Toolkit_Conflicts::OUTPUT_MODULES, true ) ) {
			return true;
		}

		return ! self::is_disabled() && ! Wp360_Seo_Toolkit_Conflicts::is_silenced( $module );
	}

	/**
	 * Notausschalter: `define( 'WP360_ST_DISABLE', true );` in der wp-config.php
	 * schaltet jede Ausgabe und jede Weiterleitung ab; das Backend bleibt bedienbar.
	 *
	 * @return bool
	 */
	public static function is_disabled() {
		return defined( 'WP360_ST_DISABLE' ) && WP360_ST_DISABLE;
	}
}
