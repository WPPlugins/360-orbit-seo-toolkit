<?php

/**
 * Importquelle Slim SEO.
 *
 * Speicherorte (Code von Slim SEO 4.11.6 auf der Testseite):
 * - Beitraege und Terms: Meta `slim_seo` (Array, leere Schluessel entfernt):
 *   title, description, canonical, noindex (1), facebook_image und
 *   twitter_image als Adresse (oder Variable). Kein nofollow.
 *   Hauptkategorie `_slim_seo_primary_term_{taxonomie}`.
 * - Autoren: keine SEO-Felder.
 * - Einstellungen: Option `slim_seo`, je Zusammenhang ein Array ({inhaltstyp},
 *   {inhaltstyp}_archive, {taxonomie}, home, author) mit title, description,
 *   noindex; `{inhaltstyp}.noindex` gilt auch fuers Archiv. Kein Trennzeichen
 *   (`{{ sep }}` = '-' ueber document_title_separator; Titel ohne Vorlage bildet
 *   WordPress mit '–'), keine
 *   Verifizierung (nur als HTML in header_code), kein Wissensgraph.
 *   `auto_redirection` (Standard an, aus = -1) leitet Anhangseiten auf die Datei.
 * - Weiterleitungen: Option `ss_redirects`, Schluessel aus uniqid() (neue vorn),
 *   Eintrag type, condition (exact-match, contain, start-with, end-with, regex),
 *   from (ohne Schraegstriche), to, enable, ignoreParameters; keine Zaehler.
 * - Variablen `{{ post.title }}` usw.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Slim_Seo extends Wp360_Seo_Toolkit_Import_Source {

	const META = 'slim_seo';

	const OPTION = 'slim_seo';

	const REDIRECTS = 'ss_redirects';

	const PRIMARY = '_slim_seo_primary_term_';

	/** Bedingungen von Slim SEO => neutral. */
	const CONDITIONS = array(
		'exact-match' => 'exact',
		'contain'     => 'contains',
		'start-with'  => 'start',
		'end-with'    => 'end',
		'regex'       => 'regex',
	);

	public function slug() {
		return 'slim-seo';
	}

	public function name() {
		return 'Slim SEO';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['Slim SEO'];
	}

	public function detect() {
		$redirects = get_option( self::REDIRECTS );

		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => (int) $this->term_ids( 0, 0 ),
			'users'     => 0,
			'settings'  => is_array( get_option( self::OPTION ) ) ? 1 : 0,
			'redirects' => is_array( $redirects ) ? count( $redirects ) : 0,
		);
	}

	public function post_ids( $after, $limit ) {
		return $this->meta_objects( 'post', array( self::META ), array( self::PRIMARY ), $after, $limit );
	}

	public function read_post( $id ) {
		return self::post_from_meta( $this->meta_map( 'post', $id ) );
	}

	public function term_ids( $after, $limit ) {
		return $this->meta_objects( 'term', array( self::META ), array(), $after, $limit );
	}

	public function read_term( $id ) {
		$neutral = self::object_from_data( (array) get_term_meta( (int) $id, self::META, true ) );
		unset( $neutral['x_image'] );

		return $neutral;
	}

	public function user_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_user( $id ) {
		return array();
	}

	public function read_settings() {
		$option = get_option( self::OPTION );
		if ( ! is_array( $option ) ) {
			return array();
		}
		$image = is_string( $option['default_facebook_image'] ?? null ) ? trim( $option['default_facebook_image'] ) : '';

		return self::settings_from_option(
			$option,
			array_values( get_post_types( array( 'public' => true ) ) ),
			array_values( get_taxonomies( array( 'public' => true ) ) ),
			'page' === get_option( 'show_on_front' ),
			'' !== $image ? (int) attachment_url_to_postid( $image ) : 0
		);
	}

	public function read_redirects( $after, $limit ) {
		$option = get_option( self::OPTION );
		$case   = is_array( $option ) && 1 === (int) ( $option['case_sensitive'] ?? 0 );
		$rules  = self::redirect_list( get_option( self::REDIRECTS ), $case );
		$out    = array();
		$last   = (int) $after;
		foreach ( array_slice( $rules, (int) $after, max( 1, (int) $limit ) ) as $rule ) {
			$last  = (int) $rule['id'];
			$out[] = $rule;
		}

		return array(
			'rules' => $out,
			'last'  => $last,
			'done'  => $last >= count( $rules ),
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Bild: Adresse, eine Variable (z. B. {{ post.thumbnail }}) wird nicht uebernommen.
	 *
	 * @param mixed $value Wert.
	 * @return array|null
	 */
	private static function url_image( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		return 1 === preg_match( '#^https?://#i', $value ) ? self::image( 0, $value ) : null;
	}

	/**
	 * Array `slim_seo` eines Beitrags oder Terms.
	 *
	 * @param array $data Werte.
	 * @return array Neutrales Objekt.
	 */
	public static function object_from_data( array $data ) {
		$get = static fn ( $key ) => is_scalar( $data[ $key ] ?? null ) ? trim( (string) $data[ $key ] ) : '';

		return array(
			'title'       => $get( 'title' ),
			'description' => $get( 'description' ),
			'canonical'   => $get( 'canonical' ),
			'robots'      => 1 === (int) $get( 'noindex' ) ? array( 'noindex' => true ) : array(),
			'og_image'    => self::url_image( $data['facebook_image'] ?? '' ),
			'x_image'     => self::url_image( $data['twitter_image'] ?? '' ),
		);
	}

	/**
	 * @param array<string, mixed> $meta Post-Meta (entpackt).
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_meta( array $meta ) {
		$neutral                  = self::object_from_data( is_array( $meta[ self::META ] ?? null ) ? $meta[ self::META ] : array() );
		$neutral['primary_terms'] = array();
		foreach ( $meta as $key => $value ) {
			if ( preg_match( '/^_slim_seo_primary_term_([a-z0-9_-]+)$/', (string) $key, $match ) && is_numeric( $value ) && (int) $value > 0 ) {
				$neutral['primary_terms'][ $match[1] ] = (int) $value;
			}
		}

		return $neutral;
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * @param array              $option     Option `slim_seo`.
	 * @param array<int, string> $post_types Oeffentliche Inhaltstypen.
	 * @param array<int, string> $taxonomies Oeffentliche Taxonomien.
	 * @param bool               $front_page Statische Startseite (dann gilt `home` nicht).
	 * @param int                $image_id   Anhang zum Standardbild (0 = keiner).
	 * @return array<string, mixed>
	 */
	public static function settings_from_option( array $option, array $post_types, array $taxonomies, $front_page = false, $image_id = 0 ) {
		$text = static fn ( $value ) => is_string( $value ) ? $value : '';
		// Slim SEO hat kein eigenes Trennzeichen. `{{ sep }}` gibt es als '-' aus, Titel ohne Slim-Vorlage
		// bildet WordPress mit '–'. Das Trennzeichen des Toolkit bleibt (meist '–'); nur Titel aus
		// Vorlagen von Slim SEO wechseln das Zeichen (ein fester Strich liesse bei leerem
		// `{{ page }}` doppelte Striche stehen, die tidy() nicht zusammenfasst).
		$out      = array();
		$contexts = array();
		if ( ! $front_page ) {
			$contexts['home'] = 'home';
		}
		$contexts['author'] = 'author';
		foreach ( $post_types as $type ) {
			$contexts[ $type ]              = 'post:' . $type;
			$contexts[ $type . '_archive' ] = 'pta:' . $type;
		}
		foreach ( $taxonomies as $taxonomy ) {
			$contexts[ $taxonomy ] = 'tax:' . $taxonomy;
		}
		foreach ( $contexts as $context => $template ) {
			$values = is_array( $option[ $context ] ?? null ) ? $option[ $context ] : array();
			if ( 1 !== preg_match( '/^[a-z0-9_:-]{1,40}$/', $template ) ) {
				continue;
			}
			foreach ( array( 'title', 'description' ) as $part ) {
				if ( '' !== trim( $text( $values[ $part ] ?? '' ) ) ) {
					$out[ 'meta.templates.' . $template . '.' . $part ] = $values[ $part ];
				}
			}
		}
		foreach ( $post_types as $type ) {
			if ( isset( $option[ $type ]['noindex'] ) || 'attachment' === $type ) {
				$out[ 'core.indexing.post_types.' . $type ] = empty( $option[ $type ]['noindex'] );
			}
		}
		foreach ( $taxonomies as $taxonomy ) {
			if ( isset( $option[ $taxonomy ]['noindex'] ) || 'post_format' === $taxonomy ) {
				$out[ 'core.indexing.taxonomies.' . $taxonomy ] = empty( $option[ $taxonomy ]['noindex'] );
			}
		}
		$out['core.indexing.author_archive'] = empty( $option['author']['noindex'] );

		// Standard an; ausgeschaltete Kaestchen speichert Slim SEO als -1.
		$out['meta.attachment_redirect'] = ! isset( $option['auto_redirection'] ) || 1 === (int) $option['auto_redirection'];
		$handle                          = self::x_handle( $text( $option['twitter_site'] ?? '' ) );
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
		}
		if ( (int) $image_id > 0 ) {
			$out['meta.social_image'] = (int) $image_id;
		}

		return $out;
	}

	/**
	 * Weiterleitungen in fester Reihenfolge: Schluessel aufsteigend (uniqid waechst mit
	 * der Zeit), die laufende Nummer ist die ID fuer das Protokoll. So bleibt Fortsetzen
	 * gleich, auch wenn Slim SEO neue Eintraege vorn einfuegt.
	 *
	 * @param mixed $option Option `ss_redirects`.
	 * @param bool  $case   Gross-/Kleinschreibung beachten (Einstellung von Slim SEO).
	 * @return array<int, array> Neutrale Weiterleitungen.
	 */
	public static function redirect_list( $option, $case = false ) {
		$option = is_array( $option ) ? $option : array();
		ksort( $option, SORT_STRING );
		$out = array();
		$id  = 0;
		foreach ( $option as $entry ) {
			++$id;
			// Kaputte Eintraege behalten ihre Nummer (Fehler im Bericht), sonst verschoebe sich das Fortsetzen.
			$entry = is_array( $entry ) ? $entry : array();
			$from  = trim( (string) ( $entry['from'] ?? '' ) );
			$to    = trim( (string) ( $entry['to'] ?? '' ) );
			$code  = (int) ( $entry['type'] ?? 301 );
			$match = self::CONDITIONS[ (string) ( $entry['condition'] ?? 'exact-match' ) ] ?? 'unknown';
			$out[] = array(
				'id'             => $id,
				// Regex vergleicht Slim SEO mit der Adresse ohne fuehrenden Schraegstrich; das Muster bleibt.
				'source'         => '' === $from || 'regex' === $match ? $from : '/' . trim( $from, '/' ),
				'match'          => $match,
				'target'         => 410 === $code || '' === $to || preg_match( '#^(https?:)?//#i', $to ) ? $to : '/' . ltrim( $to, '/' ),
				'code'           => $code,
				'enabled'        => ! empty( $entry['enable'] ),
				'case_sensitive' => (bool) $case,
			);
		}

		return $out;
	}
}
