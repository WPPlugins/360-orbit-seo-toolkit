<?php

/**
 * Die eine Entscheidung „indexierbar?“ (SPEC-seo-toolkit-meta.md, Abschnitt 3).
 *
 * decide(), merge() und sanitize_field() sind reine Logik ohne WordPress-Aufrufe.
 * Robots-Tag, Canonical, Sitemap, llms.txt, IndexNow, Admin-Leiste und Analyse
 * fragen nur diese Klasse; es gibt keine zweite Logik.
 *
 * Gruende sind feste IDs; die Texte dazu liefert die Oberflaeche (Admin-Leiste).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Robots {

	/**
	 * Automatisches noindex durch eine Erweiterung (Wert = Grund, z. B. hidden).
	 * Seite bekommt noindex und faellt aus der Sitemap; das Feld „noindex“ des
	 * Beitrags bleibt davon unberuehrt.
	 */
	const AUTO_NOINDEX = '_wp360_st_auto_noindex';

	/** Schalter im Feld `_wp360_st_robots`. */
	const FLAGS = array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' );

	/** Erlaubte Werte fuer max-image-preview ('' = Standard large). */
	const IMAGE_PREVIEW = array( '', 'none', 'standard', 'large' );

	/** Gruende fuer noindex in der Reihenfolge der Regeln. */
	const REASONS = array( 'blog_private', 'staging_guard', 'not_public', 'password', 'search', 'not_found', 'field', 'rule', 'empty_term' );

	/**
	 * Leerer Feldwert: nichts angehakt, alles auf Standard.
	 *
	 * @return array{noindex: bool, nofollow: bool, noarchive: bool, nosnippet: bool, noimageindex: bool, max_snippet: int, max_image_preview: string, max_video_preview: int}
	 */
	public static function empty_field() {
		return array(
			'noindex'           => false,
			'nofollow'          => false,
			'noarchive'         => false,
			'nosnippet'         => false,
			'noimageindex'      => false,
			'max_snippet'       => -1,
			'max_image_preview' => '',
			'max_video_preview' => -1,
		);
	}

	/**
	 * Bereinigt den Feldwert immer in dieselbe vollstaendige Form (die REST-Schema-Form).
	 *
	 * @param mixed $value Eingabe.
	 * @return array
	 */
	public static function sanitize_field( $value ) {
		$value = is_array( $value ) ? $value : array();
		$out   = self::empty_field();
		foreach ( self::FLAGS as $flag ) {
			$out[ $flag ] = ! empty( $value[ $flag ] ) && 'false' !== $value[ $flag ];
		}
		foreach ( array( 'max_snippet', 'max_video_preview' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_numeric( $value[ $key ] ) ) {
				$out[ $key ] = max( -1, min( 100000, (int) $value[ $key ] ) );
			}
		}
		$preview                  = isset( $value['max_image_preview'] ) ? (string) $value['max_image_preview'] : '';
		$out['max_image_preview'] = in_array( $preview, self::IMAGE_PREVIEW, true ) ? $preview : '';

		return $out;
	}

	/**
	 * Ob der Feldwert dem leeren Wert entspricht (dann wird er geloescht statt gespeichert).
	 *
	 * @param mixed $value Feldwert.
	 * @return bool
	 */
	public static function is_empty_field( $value ) {
		return self::sanitize_field( $value ) === self::empty_field();
	}

	/**
	 * Entscheidet ueber die Indexierbarkeit. Die erste zutreffende Regel gewinnt.
	 *
	 * @param array $inputs {
	 *     @type bool   $blog_public   WordPress-Option „Suchmaschinen davon abhalten“ aus (Standard true).
	 *     @type bool   $staging_guard Staging Guard aktiv.
	 *     @type string $status        Status des Beitrags ('' bei Archiven).
	 *     @type bool   $password      Passwortgeschuetzt.
	 *     @type bool   $search        Suchergebnisse.
	 *     @type bool   $not_found     404.
	 *     @type array  $field         Feld `_wp360_st_robots` des Objekts.
	 *     @type bool   $rule_noindex  Regel des Inhaltstyps, der Taxonomie oder des Archivs sagt noindex.
	 *     @type bool   $empty_term    Leerer Term und „leere Terms noindex“ an.
	 * }
	 * @return array{index: bool, reason: string, directives: array<string, bool|string>}
	 */
	public static function decide( array $inputs ) {
		$field  = self::sanitize_field( $inputs['field'] ?? array() );
		$status = isset( $inputs['status'] ) ? (string) $inputs['status'] : '';
		$checks = array(
			'blog_private'  => array_key_exists( 'blog_public', $inputs ) && ! $inputs['blog_public'],
			'staging_guard' => ! empty( $inputs['staging_guard'] ),
			'not_public'    => '' !== $status && 'publish' !== $status,
			'password'      => ! empty( $inputs['password'] ),
			'search'        => ! empty( $inputs['search'] ),
			'not_found'     => ! empty( $inputs['not_found'] ),
			'field'         => $field['noindex'],
			'rule'          => ! empty( $inputs['rule_noindex'] ),
			'empty_term'    => ! empty( $inputs['empty_term'] ),
		);

		$reason = '';
		foreach ( self::REASONS as $id ) {
			if ( $checks[ $id ] ) {
				$reason = $id;
				break;
			}
		}
		$index = '' === $reason;

		$directives = array();
		if ( ! $index ) {
			$directives['noindex'] = true;
		}
		foreach ( array( 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ) as $flag ) {
			if ( $field[ $flag ] ) {
				$directives[ $flag ] = true;
			}
		}
		if ( $index ) {
			$directives['max-snippet']       = (string) $field['max_snippet'];
			$directives['max-image-preview'] = '' !== $field['max_image_preview'] ? $field['max_image_preview'] : 'large';
			$directives['max-video-preview'] = (string) $field['max_video_preview'];
		}

		return array(
			'index'      => $index,
			'reason'     => $reason,
			'directives' => $directives,
		);
	}

	/**
	 * Zusammenfuehren am Ende der `wp_robots`-Kette (Prioritaet 999): Steht irgendwo
	 * noindex, faellt index weg (und die Vorschau-Grenzen, die nur indexierbare
	 * Seiten brauchen); steht nofollow, faellt follow weg. Fremde noindex bleiben.
	 *
	 * @param array $robots Schluessel => true|string wie im Filter `wp_robots`.
	 * @return array
	 */
	public static function merge( array $robots ) {
		if ( ! empty( $robots['noindex'] ) ) {
			unset( $robots['index'], $robots['max-snippet'], $robots['max-video-preview'] );
		}
		if ( ! empty( $robots['nofollow'] ) ) {
			unset( $robots['follow'] );
		}

		return $robots;
	}

	/* ---------------------------------------------------------------- */
	/* Regeln aus den Einstellungen (Adapter, braucht WordPress)        */
	/* ---------------------------------------------------------------- */

	/**
	 * Ob die Regel fuer einen Inhaltstyp noindex sagt. Quelle ist `core.indexing`
	 * (Assistent, Reiter „Titel & Meta“); fehlt der Inhaltstyp dort, gilt der
	 * Vorschlag des Assistenten.
	 *
	 * @param string $post_type Inhaltstyp.
	 * @return bool
	 */
	public static function post_type_noindex( $post_type ) {
		$indexing = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'indexing' );
		if ( isset( $indexing['post_types'][ $post_type ] ) ) {
			return ! $indexing['post_types'][ $post_type ];
		}
		$suggest = Wp360_Seo_Toolkit_Setup_Wizard::suggest_indexing( array( $post_type => array() ), array(), 1 );

		return ! $suggest['post_types'][ $post_type ];
	}

	/**
	 * Ob die Regel fuer eine Taxonomie noindex sagt (leere Terms regelt empty_term()).
	 *
	 * @param string $taxonomy Taxonomie.
	 * @return bool
	 */
	public static function taxonomy_noindex( $taxonomy ) {
		$indexing = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'indexing' );
		if ( isset( $indexing['taxonomies'][ $taxonomy ] ) ) {
			return ! $indexing['taxonomies'][ $taxonomy ];
		}
		// Ohne Festlegung zaehlt nur die Art der Taxonomie, nicht ihr Inhalt.
		$suggest = Wp360_Seo_Toolkit_Setup_Wizard::suggest_indexing( array(), array( $taxonomy => array( 'count' => 1 ) ), 1 );

		return ! $suggest['taxonomies'][ $taxonomy ];
	}

	/**
	 * Ob das Autorenarchiv noindex ist (Standard: bei nur einem Autor).
	 *
	 * @param int|null $authors Anzahl Autoren; null = ermitteln.
	 * @return bool
	 */
	public static function author_noindex( $authors = null ) {
		$indexing = (array) Wp360_Seo_Toolkit_Settings::get( 'core', 'indexing' );
		if ( array_key_exists( 'author_archive', $indexing ) ) {
			return ! $indexing['author_archive'];
		}
		if ( null === $authors ) {
			$authors = count(
				get_users(
					array(
						'has_published_posts' => true,
						'fields'              => 'ID',
						'number'              => 2,
					)
				)
			);
		}
		$suggest = Wp360_Seo_Toolkit_Setup_Wizard::suggest_indexing( array(), array(), (int) $authors );

		return ! $suggest['author_archive'];
	}

	/** @return bool Datumsarchive noindex (Einstellung in `meta`, Standard ja, auch wenn `meta` aus ist). */
	public static function date_noindex() {
		return false !== Wp360_Seo_Toolkit_Settings::get( 'meta', 'date_archive_noindex' );
	}

	/** @return bool Leere Terms noindex (Einstellung in `meta`, Standard ja, auch wenn `meta` aus ist). */
	public static function empty_terms_noindex() {
		return false !== Wp360_Seo_Toolkit_Settings::get( 'meta', 'empty_terms_noindex' );
	}

	/** @return bool Staging Guard schuetzt diese Website gerade (dieselbe Erkennung wie die Uebersicht). */
	public static function staging_guard_active() {
		return class_exists( 'Wp360_Staging_Guard_Environment' ) && Wp360_Staging_Guard_Environment::is_active();
	}

	/**
	 * Entscheidung fuer einen Beitrag.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array Ergebnis von decide().
	 */
	public static function for_post( WP_Post $post ) {
		return self::decide(
			array(
				'blog_public'   => (bool) get_option( 'blog_public' ),
				'staging_guard' => self::staging_guard_active(),
				'status'        => 'attachment' === $post->post_type && 'inherit' === $post->post_status ? 'publish' : $post->post_status,
				'password'      => '' !== (string) $post->post_password,
				'field'         => get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'robots', true ),
				// Regel des Inhaltstyps oder automatischer Merker einer Erweiterung (z. B. verstecktes Produkt).
				'rule_noindex'  => self::post_type_noindex( $post->post_type ) || '' !== (string) get_post_meta( $post->ID, self::AUTO_NOINDEX, true ),
			)
		);
	}

	/**
	 * Entscheidung fuer einen Term.
	 *
	 * @param WP_Term $term Term.
	 * @return array Ergebnis von decide().
	 */
	public static function for_term( WP_Term $term ) {
		return self::decide(
			array(
				'blog_public'   => (bool) get_option( 'blog_public' ),
				'staging_guard' => self::staging_guard_active(),
				'field'         => get_term_meta( $term->term_id, Wp360_Seo_Toolkit_Fields::PREFIX . 'robots', true ),
				'rule_noindex'  => self::taxonomy_noindex( $term->taxonomy ),
				'empty_term'    => 0 === (int) $term->count && self::empty_terms_noindex(),
			)
		);
	}
}
