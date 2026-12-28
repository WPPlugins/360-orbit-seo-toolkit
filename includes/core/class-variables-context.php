<?php

/**
 * Baut den Kontext fuer Wp360_Seo_Toolkit_Variables aus dem aktuellen Objekt:
 * Beitrag, Term, Archiv (Inhaltstyp, Autor, Datum), Suche, 404.
 *
 * Werte werden roh geliefert; Wp360_Seo_Toolkit_Variables bereinigt sie.
 * Eigene Variablen kommen ueber den Filter `wp360_st_variables`.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Variables_Context {

	/**
	 * Kontext der aktuellen Anfrage im Frontend.
	 *
	 * @return array
	 */
	public static function current() {
		if ( is_search() ) {
			return self::for_search( get_search_query( false ) );
		}
		if ( is_404() ) {
			return self::for_404();
		}
		$object = get_queried_object();
		if ( $object instanceof WP_Post ) {
			return self::for_post( $object );
		}
		if ( $object instanceof WP_Term ) {
			return self::for_term( $object );
		}

		return self::for_archive();
	}

	/**
	 * Gemeinsame Werte aller Seitenarten.
	 *
	 * @param mixed $object Bezugsobjekt fuer den Filter.
	 * @return array
	 */
	public static function base( $object = null ) {
		$site = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'site' );
		$name = ! empty( $site['name'] ) ? $site['name'] : get_bloginfo( 'name' );

		return array(
			'sitename'     => $name,
			'sitedesc'     => get_bloginfo( 'description' ),
			'sep'          => (string) Wp360_Seo_Toolkit_Settings::get( 'core', 'separator' ),
			'currentyear'  => wp_date( 'Y' ),
			'currentmonth' => wp_date( 'F' ),
			'page'         => self::page(),
		);
	}

	/**
	 * @param WP_Post $post Beitrag.
	 * @return array
	 */
	public static function for_post( WP_Post $post ) {
		$type       = get_post_type_object( $post->post_type );
		$categories = 'post' === $post->post_type ? get_the_category( $post->ID ) : array();
		$tags       = get_the_tags( $post->ID );
		$excerpt    = has_excerpt( $post ) ? $post->post_excerpt : Wp360_Seo_Toolkit_Variables::excerpt_from( $post->post_content );
		/**
		 * Hauptkategorie (Modul `schema`); ohne Wahl die erste Kategorie.
		 *
		 * @param WP_Term|null $term     Erste Kategorie.
		 * @param WP_Post      $post     Beitrag.
		 * @param string       $taxonomy Taxonomie.
		 */
		$primary = $categories ? apply_filters( 'wp360_st_primary_term', $categories[0], $post, 'category' ) : null;

		$context = array_merge(
			self::base( $post ),
			array(
				'title'     => get_the_title( $post ),
				'excerpt'   => $excerpt,
				'category'  => $primary instanceof WP_Term ? $primary->name : '',
				'tag'       => is_array( $tags ) && ! empty( $tags ) ? $tags[0]->name : '',
				'pt_single' => $type ? $type->labels->singular_name : '',
				'pt_plural' => $type ? $type->labels->name : '',
				'author'    => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'date'      => get_the_date( '', $post ),
				'modified'  => get_the_modified_date( '', $post ),
				'cf'        => static function ( $key ) use ( $post ) {
					$value = get_post_meta( $post->ID, $key, true );
					return is_scalar( $value ) ? $value : '';
				},
			)
		);

		return self::filter( $context, $post );
	}

	/**
	 * @param WP_Term $term Term.
	 * @return array
	 */
	public static function for_term( WP_Term $term ) {
		$context = array_merge(
			self::base( $term ),
			array(
				'title'            => $term->name,
				'term'             => $term->name,
				'term_description' => $term->description,
				'excerpt'          => $term->description,
				'category'         => 'category' === $term->taxonomy ? $term->name : '',
				'tag'              => 'post_tag' === $term->taxonomy ? $term->name : '',
				'cf'               => static function ( $key ) use ( $term ) {
					$value = get_term_meta( $term->term_id, $key, true );
					return is_scalar( $value ) ? $value : '';
				},
			)
		);

		return self::filter( $context, $term );
	}

	/**
	 * Archive ohne Term: Inhaltstyp, Autor, Datum, Startseite mit Beitraegen.
	 *
	 * @return array
	 */
	public static function for_archive() {
		$context = self::base();
		$object  = get_queried_object();

		if ( is_post_type_archive() ) {
			$type = get_post_type_object( (string) get_query_var( 'post_type' ) );
			if ( $type ) {
				$context['title']     = $type->labels->name;
				$context['pt_single'] = $type->labels->singular_name;
				$context['pt_plural'] = $type->labels->name;
			}
		} elseif ( is_author() && $object instanceof WP_User ) {
			$context['title']  = $object->display_name;
			$context['author'] = $object->display_name;
		} elseif ( is_date() ) {
			$context['title'] = wp_strip_all_tags( get_the_archive_title() );
			$context['date']  = $context['title'];
		} elseif ( is_home() || is_front_page() ) {
			$context['title'] = $context['sitename'];
		}

		return self::filter( $context, $object );
	}

	/**
	 * @param string $phrase Suchbegriff (roh; escaped wird bei der Ausgabe).
	 * @return array
	 */
	public static function for_search( $phrase ) {
		$context                 = self::base();
		$context['searchphrase'] = (string) $phrase;

		return self::filter( $context, null );
	}

	/** @return array */
	public static function for_404() {
		return self::filter( self::base(), null );
	}

	/**
	 * @param array $context Kontext.
	 * @param mixed $object  Bezugsobjekt.
	 * @return array
	 */
	private static function filter( array $context, $object ) {
		/**
		 * Eigene Variablen ergaenzen oder Werte aendern: Schluessel ohne
		 * Prozentzeichen, z. B. $context['firma'] fuer %firma%.
		 *
		 * @param array $context Variable => Wert.
		 * @param mixed $object  WP_Post, WP_Term, WP_User oder null.
		 */
		$filtered = apply_filters( 'wp360_st_variables', $context, $object );

		return is_array( $filtered ) ? $filtered : $context;
	}

	/** @return string „Seite 2 von 5“ oder leer. */
	private static function page() {
		global $wp_query;

		$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		if ( is_singular() ) {
			// Im <head> ist $numpages noch nicht gesetzt (erst setup_postdata()).
			$post  = get_queried_object();
			$total = $post instanceof WP_Post ? substr_count( $post->post_content, '<!--nextpage-->' ) + 1 : 1;
		} else {
			$total = (int) ( $wp_query->max_num_pages ?? 0 );
		}

		/* translators: 1: current page number, 2: total number of pages */
		return Wp360_Seo_Toolkit_Variables::page_label( $paged, $total, __( 'Page %1$d of %2$d', '360-orbit-seo-toolkit' ) );
	}
}
