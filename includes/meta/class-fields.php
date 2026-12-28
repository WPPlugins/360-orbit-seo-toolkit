<?php

/**
 * SEO-Felder an Beitraegen, Terms und Benutzern (SPEC-seo-toolkit-meta.md, Abschnitt 4).
 *
 * - Geschuetzte Meta-Schluessel mit `_wp360_st_` (nicht in „Eigene Felder“,
 *   vom Loeschen in uninstall.php erfasst).
 * - Leer wird geloescht, nicht leer gespeichert: Die Kurzschluss-Filter
 *   `add_/update_{typ}_metadata` laufen nach sanitize_meta() und sehen den
 *   bereinigten Wert.
 * - Merker fuer schnelle Abfragen der Sitemap: `_wp360_st_noindex` folgt dem
 *   Robots-Feld (nur intern, nicht ueber REST schreibbar);
 *   `_wp360_st_sitemap_exclude` ist 1 oder fehlt.
 * - Speichern nur mit `wp360_st_edit_meta` (Benutzer: `wp360_st_manage`);
 *   in REST nur im Kontext `edit` und nur fuer Berechtigte sichtbar.
 *
 * Hinweis fuer T13: Der REST-Controller zeigt `meta` nur bei Inhaltstypen mit
 * `custom-fields`-Unterstuetzung (WordPress 7.2 geprueft).
 *
 * sanitize() und is_empty() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Fields {

	const PREFIX = '_wp360_st_';

	/** Interner Merker: noindex angehakt (Beitraege und Terms). */
	const NOINDEX_FLAG = 'noindex';

	/** Felder je Objektart: Name => Art. */
	const POST_FIELDS = array(
		'title'           => 'text',
		'description'     => 'textarea',
		'canonical'       => 'url',
		'robots'          => 'robots',
		'og_title'        => 'text',
		'og_description'  => 'textarea',
		'og_image'        => 'image',
		'x_title'         => 'text',
		'x_description'   => 'textarea',
		'x_image'         => 'image',
		'sitemap_exclude' => 'flag',
	);

	const TERM_FIELDS = array(
		'title'       => 'text',
		'description' => 'textarea',
		'canonical'   => 'url',
		'robots'      => 'robots',
		'og_image'    => 'image',
	);

	const USER_FIELDS = array(
		'title'       => 'text',
		'description' => 'textarea',
		'robots'      => 'robots',
		'x_username'  => 'handle',
	);

	public static function init() {
		// Spaet, damit Inhaltstypen und Taxonomien anderer Plugins schon angemeldet sind.
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
		foreach ( array( 'post', 'term', 'user' ) as $type ) {
			add_filter( "add_{$type}_metadata", array( __CLASS__, 'short_circuit_add' ), 10, 4 );
			add_filter( "update_{$type}_metadata", array( __CLASS__, 'short_circuit_update' ), 10, 4 );
			add_action( "deleted_{$type}_meta", array( __CLASS__, 'after_delete' ), 10, 3 );
		}
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Bereinigt einen Wert nach seiner Art.
	 *
	 * @param string $kind  text, textarea, url, robots, image, flag, handle.
	 * @param mixed  $value Eingabe.
	 * @return mixed
	 */
	public static function sanitize( $kind, $value ) {
		switch ( $kind ) {
			case 'robots':
				return Wp360_Seo_Toolkit_Robots::sanitize_field( $value );
			case 'url':
				return Wp360_Seo_Toolkit_Canonical::sanitize_field( $value );
			case 'image':
				return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
			case 'flag':
				return ( ! empty( $value ) && 'false' !== $value ) ? 1 : 0;
			case 'handle':
				// Auch eine eingefuegte Profil-Adresse (x.com/name, twitter.com/name).
				$handle = (string) preg_replace( '#^https?://(?:www\.)?(?:x|twitter)\.com/#i', '', trim( is_scalar( $value ) ? (string) $value : '' ) );
				$handle = ltrim( rtrim( $handle, '/' ), '@' );
				return 1 === preg_match( '/^[A-Za-z0-9_]{1,15}$/', $handle ) ? $handle : '';
			case 'textarea':
				$text = is_scalar( $value ) ? (string) $value : '';
				$text = function_exists( 'sanitize_textarea_field' ) ? self::keep_percent( 'sanitize_textarea_field', $text ) : trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
				return mb_substr( trim( $text ), 0, 1000 );
			default:
				$text = is_scalar( $value ) ? (string) $value : '';
				$text = function_exists( 'sanitize_text_field' ) ? self::keep_percent( 'sanitize_text_field', $text ) : trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Rueckfall ohne WordPress (Unit-Tests).
				return mb_substr( trim( $text ), 0, 300 );
		}
	}

	/**
	 * Ruft eine Bereinigung von WordPress auf, ohne Variablen zu zerstoeren:
	 * sanitize_text_field() entfernt Prozent-Kodierungen wie „%ca“ und machte aus
	 * „%category%“ sonst „tegory%“ (ebenso %date% und %cf_…%).
	 *
	 * @param callable $sanitize Bereinigung von WordPress.
	 * @param string   $text     Text.
	 * @return string
	 */
	public static function keep_percent( $sanitize, $text ) {
		// Zeichen aus dem privaten Bereich von Unicode, das sanitize_text_field() stehen laesst.
		$mask = "\u{E000}";

		return str_replace( $mask, '%', (string) call_user_func( $sanitize, str_replace( '%', $mask, (string) $text ) ) );
	}

	/**
	 * Ob ein bereinigter Wert als „leer“ gilt (dann loeschen statt speichern).
	 *
	 * @param string $kind  Art.
	 * @param mixed  $value Bereinigter Wert.
	 * @return bool
	 */
	public static function is_empty( $kind, $value ) {
		switch ( $kind ) {
			case 'robots':
				return Wp360_Seo_Toolkit_Robots::is_empty_field( $value );
			case 'image':
			case 'flag':
				return 0 === (int) $value;
			default:
				return '' === trim( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * Art eines eigenen Schluessels fuer eine Objektart, null bei fremden Schluesseln.
	 *
	 * @param string $type     post, term, user.
	 * @param string $meta_key Schluessel.
	 * @return string|null
	 */
	public static function kind_of( $type, $meta_key ) {
		if ( ! is_string( $meta_key ) || 0 !== strpos( $meta_key, self::PREFIX ) ) {
			return null;
		}
		$name = substr( $meta_key, strlen( self::PREFIX ) );
		if ( self::NOINDEX_FLAG === $name && in_array( $type, array( 'post', 'term' ), true ) ) {
			return 'flag';
		}
		$fields = self::fields_for( $type );

		return $fields[ $name ] ?? null;
	}

	/**
	 * @param string $type post, term, user.
	 * @return array<string, string>
	 */
	public static function fields_for( $type ) {
		if ( 'post' === $type ) {
			return self::POST_FIELDS;
		}
		if ( 'term' === $type ) {
			return self::TERM_FIELDS;
		}

		return 'user' === $type ? self::USER_FIELDS : array();
	}

	/**
	 * REST-Schema eines Felds.
	 *
	 * @param string $kind Art.
	 * @return array
	 */
	public static function schema( $kind ) {
		if ( 'robots' === $kind ) {
			$properties = array();
			foreach ( Wp360_Seo_Toolkit_Robots::FLAGS as $flag ) {
				$properties[ $flag ] = array( 'type' => 'boolean' );
			}
			$properties['max_snippet']       = array( 'type' => 'integer' );
			$properties['max_image_preview'] = array(
				'type' => 'string',
				'enum' => Wp360_Seo_Toolkit_Robots::IMAGE_PREVIEW,
			);
			$properties['max_video_preview'] = array( 'type' => 'integer' );

			return array(
				'type'                 => 'object',
				'context'              => array( 'edit' ),
				'properties'           => $properties,
				'additionalProperties' => false,
			);
		}

		return array(
			'type'    => self::meta_type( $kind ),
			'context' => array( 'edit' ),
		);
	}

	/**
	 * @param string $kind Art.
	 * @return string Typ fuer register_meta().
	 */
	public static function meta_type( $kind ) {
		if ( 'robots' === $kind ) {
			return 'object';
		}

		return in_array( $kind, array( 'image', 'flag' ), true ) ? 'integer' : 'string';
	}

	/**
	 * @param string $kind Art.
	 * @return mixed Standardwert beim Lesen.
	 */
	public static function default_value( $kind ) {
		if ( 'robots' === $kind ) {
			return Wp360_Seo_Toolkit_Robots::empty_field();
		}

		return 'string' === self::meta_type( $kind ) ? '' : 0;
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	/** Meldet die Felder fuer alle oeffentlichen Inhaltstypen, Taxonomien und Benutzer an. */
	public static function register() {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			foreach ( self::POST_FIELDS as $name => $kind ) {
				register_post_meta( $post_type, self::PREFIX . $name, self::args( $kind, array( __CLASS__, 'can_edit_post' ) ) );
			}
			register_post_meta( $post_type, self::PREFIX . self::NOINDEX_FLAG, self::flag_args() );
			add_filter( "rest_prepare_{$post_type}", array( __CLASS__, 'hide_in_rest' ), 10, 1 );
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			foreach ( self::TERM_FIELDS as $name => $kind ) {
				register_term_meta( $taxonomy, self::PREFIX . $name, self::args( $kind, array( __CLASS__, 'can_edit_term' ) ) );
			}
			register_term_meta( $taxonomy, self::PREFIX . self::NOINDEX_FLAG, self::flag_args() );
			add_filter( "rest_prepare_{$taxonomy}", array( __CLASS__, 'hide_in_rest' ), 10, 1 );
		}
		foreach ( self::USER_FIELDS as $name => $kind ) {
			register_meta( 'user', self::PREFIX . $name, self::args( $kind, array( __CLASS__, 'can_edit_user' ) ) );
		}
		add_filter( 'rest_prepare_user', array( __CLASS__, 'hide_user_in_rest' ), 10, 1 );
	}

	/**
	 * @param string   $kind Art.
	 * @param callable $auth Rechtepruefung.
	 * @return array
	 */
	private static function args( $kind, $auth ) {
		return array(
			'type'              => self::meta_type( $kind ),
			'single'            => true,
			'default'           => self::default_value( $kind ),
			'show_in_rest'      => array( 'schema' => self::schema( $kind ) ),
			'sanitize_callback' => static function ( $value ) use ( $kind ) {
				return self::sanitize( $kind, $value );
			},
			'auth_callback'     => $auth,
		);
	}

	/** @return array Interner Merker: nicht in REST, nicht ueber Meta-Rechte schreibbar. */
	private static function flag_args() {
		return array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => false,
			'sanitize_callback' => static function ( $value ) {
				return self::sanitize( 'flag', $value );
			},
			'auth_callback'     => '__return_false',
		);
	}

	/**
	 * auth_callback fuer Beitraege.
	 *
	 * @param bool   $allowed   Vorgabe.
	 * @param string $meta_key  Schluessel.
	 * @param int    $object_id Beitrag.
	 * @param int    $user_id   Benutzer.
	 * @return bool
	 */
	public static function can_edit_post( $allowed, $meta_key, $object_id, $user_id ) {
		return user_can( $user_id, 'edit_post', $object_id ) && user_can( $user_id, Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * auth_callback fuer Terms.
	 *
	 * @param bool   $allowed   Vorgabe.
	 * @param string $meta_key  Schluessel.
	 * @param int    $object_id Term.
	 * @param int    $user_id   Benutzer.
	 * @return bool
	 */
	public static function can_edit_term( $allowed, $meta_key, $object_id, $user_id ) {
		return user_can( $user_id, 'edit_term', $object_id ) && user_can( $user_id, Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * auth_callback fuer Benutzer (Autorenarchiv: nur mit Verwaltungsrecht).
	 *
	 * @param bool   $allowed   Vorgabe.
	 * @param string $meta_key  Schluessel.
	 * @param int    $object_id Benutzer, dessen Feld es ist.
	 * @param int    $user_id   Handelnder Benutzer.
	 * @return bool
	 */
	public static function can_edit_user( $allowed, $meta_key, $object_id, $user_id ) {
		return user_can( $user_id, 'edit_user', $object_id ) && user_can( $user_id, Wp360_Seo_Toolkit_Roles::MANAGE );
	}

	/**
	 * Kurzschluss beim Anlegen: leer → nichts speichern (und vorhandene Zeilen entfernen).
	 *
	 * @param null|bool $check     Vorgabe.
	 * @param int       $object_id Objekt.
	 * @param string    $meta_key  Schluessel.
	 * @param mixed     $value     Bereinigter Wert.
	 * @return null|bool
	 */
	public static function short_circuit_add( $check, $object_id, $meta_key, $value ) {
		return self::short_circuit( current_filter(), $check, $object_id, $meta_key, $value );
	}

	/**
	 * Kurzschluss beim Aendern: leer → loeschen.
	 *
	 * @param null|bool $check     Vorgabe.
	 * @param int       $object_id Objekt.
	 * @param string    $meta_key  Schluessel.
	 * @param mixed     $value     Bereinigter Wert.
	 * @return null|bool
	 */
	public static function short_circuit_update( $check, $object_id, $meta_key, $value ) {
		return self::short_circuit( current_filter(), $check, $object_id, $meta_key, $value );
	}

	/**
	 * @param string    $filter    Name des Filters (add_post_metadata …).
	 * @param null|bool $check     Vorgabe.
	 * @param int       $object_id Objekt.
	 * @param string    $meta_key  Schluessel.
	 * @param mixed     $value     Wert.
	 * @return null|bool
	 */
	private static function short_circuit( $filter, $check, $object_id, $meta_key, $value ) {
		if ( null !== $check ) {
			return $check;
		}
		$type = (string) preg_replace( '/^(?:add|update)_(post|term|user)_metadata$/', '$1', (string) $filter );
		$kind = self::kind_of( $type, $meta_key );
		if ( null === $kind ) {
			return $check;
		}
		$value = maybe_unserialize( $value );
		$empty = self::is_empty( $kind, $value );

		if ( 'robots' === $kind && 'user' !== $type ) {
			self::sync_noindex_flag( $type, (int) $object_id, ! $empty && ! empty( $value['noindex'] ) );
		}
		if ( ! $empty ) {
			return $check;
		}
		delete_metadata( $type, (int) $object_id, $meta_key );

		// Immer Erfolg: Es gab nichts zu speichern (delete_metadata liefert false, wenn keine Zeile da war).
		return true;
	}

	/**
	 * Robots-Feld geloescht → Merker weg.
	 *
	 * @param array  $meta_ids  IDs.
	 * @param int    $object_id Objekt.
	 * @param string $meta_key  Schluessel.
	 */
	public static function after_delete( $meta_ids, $object_id, $meta_key ) {
		if ( self::PREFIX . 'robots' !== $meta_key ) {
			return;
		}
		$type = (string) preg_replace( '/^deleted_(post|term|user)_meta$/', '$1', current_filter() );
		if ( 'user' !== $type ) {
			self::sync_noindex_flag( $type, (int) $object_id, false );
		}
	}

	/**
	 * @param string $type      post oder term.
	 * @param int    $object_id Objekt.
	 * @param bool   $noindex   noindex angehakt.
	 */
	private static function sync_noindex_flag( $type, $object_id, $noindex ) {
		$key = self::PREFIX . self::NOINDEX_FLAG;
		if ( $noindex ) {
			update_metadata( $type, $object_id, $key, 1 );
		} else {
			delete_metadata( $type, $object_id, $key );
		}
	}

	/**
	 * Entfernt die SEO-Felder aus REST-Antworten fuer Benutzer ohne `wp360_st_edit_meta`.
	 *
	 * @param WP_REST_Response $response Antwort.
	 * @return WP_REST_Response
	 */
	public static function hide_in_rest( $response ) {
		return self::strip_from_response( $response, Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * Benutzerfelder nur fuer Benutzer mit `wp360_st_manage`.
	 *
	 * @param WP_REST_Response $response Antwort.
	 * @return WP_REST_Response
	 */
	public static function hide_user_in_rest( $response ) {
		return self::strip_from_response( $response, Wp360_Seo_Toolkit_Roles::MANAGE );
	}

	/**
	 * @param WP_REST_Response $response Antwort.
	 * @param string           $cap      Noetiges Recht.
	 * @return WP_REST_Response
	 */
	private static function strip_from_response( $response, $cap ) {
		if ( ! $response instanceof WP_REST_Response || current_user_can( $cap ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
			foreach ( array_keys( $data['meta'] ) as $key ) {
				if ( 0 === strpos( (string) $key, self::PREFIX ) ) {
					unset( $data['meta'][ $key ] );
				}
			}
			$response->set_data( $data );
		}

		return $response;
	}
}
