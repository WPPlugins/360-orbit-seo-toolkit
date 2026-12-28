<?php

/**
 * Versionierter Zwischenspeicher der Sitemaps (SPEC-seo-toolkit-sitemaps.md,
 * Abschnitt 4).
 *
 * Fertiges XML je Teil-Sitemap als Transient (bzw. im Objekt-Cache) fuer
 * 24 Stunden. Der Schluessel enthaelt `wp360_st_sitemap_version`; jede
 * Aenderung zaehlt die Version hoch, alle Teile werden dadurch auf einmal
 * ungueltig. Danach feuert einmal je Aufruf (in `shutdown`) die Aktion
 * `wp360_st_sitemap_invalidated` mit den Sitemap-Adressen; Speed Optimizer
 * und WP Rocket werden direkt geleert.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemap_Cache {

	const VERSION_OPTION = 'wp360_st_sitemap_version';

	const PREFIX = 'wp360_st_sm_';

	const TTL = DAY_IN_SECONDS;

	/** Meta-Schluessel, deren Aenderung die Sitemap betrifft. */
	const META_KEYS = array( '_wp360_st_noindex', '_wp360_st_sitemap_exclude', '_wp360_st_auto_noindex', '_wp360_st_canonical', '_wp360_st_robots', '_thumbnail_id', '_wp360_st_videos' );

	/** Optionen von WordPress, die Adressen oder Regeln aendern. */
	const OPTIONS = array( 'blogname', 'blogdescription', 'permalink_structure', 'category_base', 'tag_base', 'show_on_front', 'page_on_front', 'page_for_posts', 'wp_attachment_pages_enabled', 'home', 'siteurl', 'wp360_st_settings' );

	/** @var bool Version in diesem Aufruf schon hochgezaehlt. */
	private static $bumped = false;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'bump' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump' ) );
		}
		foreach ( array( 'post', 'term', 'user' ) as $type ) {
			foreach ( array( 'added', 'updated', 'deleted' ) as $action ) {
				add_action( "{$action}_{$type}_meta", array( __CLASS__, 'on_meta' ), 10, 3 );
			}
		}
		foreach ( self::OPTIONS as $option ) {
			add_action( "update_option_{$option}", array( __CLASS__, 'bump' ) );
		}
		add_action( 'profile_update', array( __CLASS__, 'bump' ) );
		add_action( 'deleted_user', array( __CLASS__, 'bump' ) );
	}

	/**
	 * @param string $key Teil (z. B. index, post-1, plan-post).
	 * @return mixed|false
	 */
	public static function get( $key ) {
		return get_transient( self::key( $key ) );
	}

	/**
	 * @param string $key   Teil.
	 * @param mixed  $value Wert.
	 */
	public static function set( $key, $value ) {
		set_transient( self::key( $key ), $value, self::TTL );
	}

	/** @return int Aktuelle Version. */
	public static function version() {
		return (int) get_option( self::VERSION_OPTION, 0 );
	}

	/**
	 * @param string $key Teil.
	 * @return string Transient-Name (hoechstens 172 Zeichen).
	 */
	private static function key( $key ) {
		return self::PREFIX . md5( self::version() . '|' . get_locale() . '|' . $key );
	}

	/** Alle Teile ungueltig machen (einmal je Aufruf). */
	public static function bump() {
		if ( self::$bumped ) {
			return;
		}
		self::$bumped = true;
		update_option( self::VERSION_OPTION, self::version() + 1, false );
		add_action( 'shutdown', array( __CLASS__, 'notify' ) );
	}

	/**
	 * @param int     $post_id Beitrag.
	 * @param WP_Post $post    Beitrag.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post || 'auto-draft' === $post->post_status ) {
			return;
		}
		// Entwuerfe stehen nicht in der Sitemap; erst der Statuswechsel zaehlt.
		if ( 'publish' === $post->post_status || 'inherit' === $post->post_status ) {
			self::bump();
		}
	}

	/**
	 * @param string  $new  Neuer Status.
	 * @param string  $old  Alter Status.
	 * @param WP_Post $post Beitrag.
	 */
	public static function on_transition( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) ) {
			self::bump();
		}
	}

	/**
	 * @param mixed  $meta_ids  IDs.
	 * @param int    $object_id Objekt.
	 * @param string $meta_key  Schluessel.
	 */
	public static function on_meta( $meta_ids, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::META_KEYS, true ) ) {
			self::bump();
		}
	}

	/** Seiten-Caches leeren und andere informieren (shutdown). */
	public static function notify() {
		$urls = Wp360_Seo_Toolkit_Sitemaps::urls();

		/**
		 * Die Sitemaps haben sich geaendert. Fuer Seiten-Caches und CDNs, die
		 * XML zwischenspeichern.
		 *
		 * @param array<int, string> $urls Adressen der Sitemaps.
		 */
		do_action( 'wp360_st_sitemap_invalidated', $urls );

		if ( class_exists( 'Wp360_Speed_Optimizer_Page_Cache' ) && method_exists( 'Wp360_Speed_Optimizer_Page_Cache', 'purge_url' ) ) {
			foreach ( $urls as $url ) {
				Wp360_Speed_Optimizer_Page_Cache::purge_url( $url, false );
			}
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}
	}
}
