<?php

/**
 * Hauptkategorie (SPEC-seo-toolkit-schema.md, Abschnitt 2): je Beitrag und
 * hierarchischer Taxonomie waehlbar, gespeichert in
 * `_wp360_st_primary_term_{taxonomie}`. Wirkt auf Breadcrumbs,
 * `articleSection` und die Variable `%category%`, **nicht** auf Permalinks.
 *
 * get() gibt den gespeicherten Begriff nur zurueck, wenn er dem Beitrag noch
 * zugeordnet ist; sonst den ersten zugeordneten (wie bisher `%category%`).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Primary_Term {

	const META = '_wp360_st_primary_term_';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
		add_filter( 'wp360_st_primary_term', array( __CLASS__, 'filter' ), 10, 3 );
		// Leere Wahl loescht statt 0 zu speichern.
		add_filter( 'update_post_metadata', array( __CLASS__, 'delete_empty' ), 10, 4 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'delete_empty' ), 10, 4 );
	}

	/**
	 * @param null|bool $check     Kurzschluss.
	 * @param int       $object_id Beitrag.
	 * @param string    $meta_key  Schluessel.
	 * @param mixed     $value     Wert.
	 * @return null|bool
	 */
	public static function delete_empty( $check, $object_id, $meta_key, $value ) {
		if ( 0 !== strpos( (string) $meta_key, self::META ) || ! empty( $value ) ) {
			return $check;
		}
		delete_post_meta( (int) $object_id, $meta_key );

		return true;
	}

	/** @return array<int, string> Hierarchische, oeffentliche Taxonomien. */
	public static function taxonomies() {
		return array_values( get_taxonomies( array( 'public' => true, 'hierarchical' => true ) ) );
	}

	/** Meta je Taxonomie und Inhaltstyp anmelden (REST nur mit dem Recht „SEO-Felder bearbeiten“). */
	public static function register() {
		foreach ( self::taxonomies() as $taxonomy ) {
			foreach ( (array) get_taxonomy( $taxonomy )->object_type as $type ) {
				register_post_meta(
					$type,
					self::META . $taxonomy,
					array(
						'type'              => 'integer',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'absint',
						'auth_callback'     => array( __CLASS__, 'can_edit' ),
					)
				);
			}
		}
	}

	/**
	 * @param bool   $allowed  Bisher.
	 * @param string $meta_key Schluessel.
	 * @param int    $post_id  Beitrag.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', (int) $post_id ) && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META );
	}

	/**
	 * Hauptbegriff eines Beitrags.
	 *
	 * @param WP_Post $post     Beitrag.
	 * @param string  $taxonomy Taxonomie.
	 * @return WP_Term|null
	 */
	public static function get( WP_Post $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		$chosen = (int) get_post_meta( $post->ID, self::META . $taxonomy, true );
		foreach ( $terms as $term ) {
			if ( $chosen && (int) $term->term_id === $chosen ) {
				return $term;
			}
		}

		return $terms[0];
	}

	/**
	 * Filter `wp360_st_primary_term` fuer Module, die nicht von `schema` abhaengen sollen (Variablen, Open Graph).
	 *
	 * @param WP_Term|null $term     Bisher (erster Begriff).
	 * @param WP_Post      $post     Beitrag.
	 * @param string       $taxonomy Taxonomie.
	 * @return WP_Term|null
	 */
	public static function filter( $term, $post, $taxonomy ) {
		return $post instanceof WP_Post ? ( self::get( $post, (string) $taxonomy ) ?? $term ) : $term;
	}
}
