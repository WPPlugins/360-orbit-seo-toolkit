<?php

/**
 * Importquelle Yoast SEO (Free und Premium).
 *
 * Speicherorte (Spike T2 und Code von Yoast 28.9 auf der Testseite):
 * - Beitraege: Post-Meta `_yoast_wpseo_*`; noindex `1` = noindex, `2` =
 *   erzwungen indexieren, `0`/fehlt = Regel des Inhaltstyps; Bilder als
 *   Adresse plus `*-image-id`; Hauptkategorie `_yoast_wpseo_primary_{taxonomie}`;
 *   Premium: `_yoast_wpseo_focuskeywords` (JSON, keyword) und
 *   `_yoast_wpseo_keywordsynonyms` (JSON-Liste, Index 0 = Haupt-Keyword).
 * - Terms: Option `wpseo_taxonomy_meta` (Taxonomie => Term => Werte),
 *   noindex als 'noindex' | 'index' | 'default'.
 * - Autoren: User-Meta `wpseo_title`, `wpseo_metadesc`, `wpseo_noindex_author` ('on').
 * - Einstellungen: `wpseo_titles`, `wpseo_social`, `wpseo`.
 * - Weiterleitungen (Premium): Option `wpseo-premium-redirects-base`, Liste aus
 *   origin, url, type, format (plain/regex). Nicht pruefbar ohne Premium; Format
 *   aus dem Importer von Rank Math 1.0.282.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Yoast extends Wp360_Seo_Toolkit_Import_Source {

	const PREFIX = '_yoast_wpseo_';

	/** Post-Meta, die einen Beitrag zum Kandidaten machen. */
	const POST_KEYS = array( 'title', 'metadesc', 'canonical', 'meta-robots-noindex', 'meta-robots-nofollow', 'meta-robots-adv', 'opengraph-title', 'opengraph-description', 'opengraph-image', 'opengraph-image-id', 'twitter-title', 'twitter-description', 'twitter-image', 'twitter-image-id', 'focuskw', 'focuskeywords', 'schema_page_type', 'schema_article_type' );

	const USER_KEYS = array( 'wpseo_title', 'wpseo_metadesc', 'wpseo_noindex_author' );

	const REDIRECTS_OPTION = 'wpseo-premium-redirects-base';

	/** Trennzeichen-Codes von Yoast => Zeichen. */
	const SEPARATORS = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⋆',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '>',
		'sc-gt'     => '<',
	);

	/** Vorlagen der Archive: Yoast-Kennung => Toolkit-Schluessel. */
	const ARCHIVES = array(
		'home-wpseo'    => 'home',
		'author-wpseo'  => 'author',
		'archive-wpseo' => 'date',
		'search-wpseo'  => 'search',
		'404-wpseo'     => '404',
	);

	public function slug() {
		return 'yoast';
	}

	public function name() {
		return 'Yoast SEO';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['Yoast SEO'];
	}

	public function detect() {
		$redirects = get_option( self::REDIRECTS_OPTION );

		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => count( self::term_list( get_option( 'wpseo_taxonomy_meta' ) ) ),
			'users'     => (int) $this->user_ids( 0, 0 ),
			'settings'  => is_array( get_option( 'wpseo_titles' ) ) ? 1 : 0,
			'redirects' => is_array( $redirects ) ? count( $redirects ) : 0,
		);
	}

	public function post_ids( $after, $limit ) {
		return $this->meta_objects(
			'post',
			array_map( static fn ( $key ) => self::PREFIX . $key, self::POST_KEYS ),
			array( self::PREFIX . 'primary_' ),
			$after,
			$limit
		);
	}

	public function read_post( $id ) {
		return self::post_from_meta( $this->meta_map( 'post', $id ) );
	}

	public function term_ids( $after, $limit ) {
		return self::slice_after( array_keys( self::term_list( get_option( 'wpseo_taxonomy_meta' ) ) ), $after, $limit );
	}

	public function read_term( $id ) {
		$list = self::term_list( get_option( 'wpseo_taxonomy_meta' ) );

		return isset( $list[ (int) $id ] ) ? self::term_from_data( $list[ (int) $id ] ) : array();
	}

	public function user_ids( $after, $limit ) {
		return $this->meta_objects( 'user', self::USER_KEYS, array(), $after, $limit );
	}

	public function read_user( $id ) {
		return self::user_from_meta( $this->meta_map( 'user', $id ) );
	}

	public function read_settings() {
		return self::settings_from_options( get_option( 'wpseo_titles' ), get_option( 'wpseo_social' ), get_option( 'wpseo' ) );
	}

	public function read_redirects( $after, $limit ) {
		$rules = get_option( self::REDIRECTS_OPTION );
		$rules = is_array( $rules ) ? array_values( $rules ) : array();
		$out   = array();
		$last  = (int) $after;
		foreach ( array_slice( $rules, (int) $after, max( 1, (int) $limit ), true ) as $index => $rule ) {
			$last = $index + 1;
			if ( is_array( $rule ) ) {
				$out[] = self::redirect_from_entry( $rule, $last );
			}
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
	 * @param array<string, mixed> $meta Post-Meta, Schluessel => Wert.
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_meta( array $meta ) {
		$get = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';

		$robots = array();
		if ( '1' === $get( 'meta-robots-noindex' ) ) {
			$robots['noindex'] = true;
		}
		if ( '1' === $get( 'meta-robots-nofollow' ) ) {
			$robots['nofollow'] = true;
		}
		$robots = array_merge( $robots, self::robots_from_list( $get( 'meta-robots-adv' ) )['robots'] );

		$neutral = array(
			'title'               => $get( 'title' ),
			'description'         => $get( 'metadesc' ),
			'canonical'           => $get( 'canonical' ),
			'robots'              => $robots,
			'force_index'         => '2' === $get( 'meta-robots-noindex' ),
			'og_title'            => $get( 'opengraph-title' ),
			'og_description'      => $get( 'opengraph-description' ),
			'og_image'            => self::image( $get( 'opengraph-image-id' ), $get( 'opengraph-image' ) ),
			'x_title'             => $get( 'twitter-title' ),
			'x_description'       => $get( 'twitter-description' ),
			'x_image'             => self::image( $get( 'twitter-image-id' ), $get( 'twitter-image' ) ),
			'keywords'            => self::keywords( $get( 'focuskw' ), $get( 'focuskeywords' ), $get( 'keywordsynonyms' ) ),
			'primary_terms'       => array(),
			'schema_page_type'    => $get( 'schema_page_type' ),
			'schema_article_type' => $get( 'schema_article_type' ),
		);
		foreach ( $meta as $key => $value ) {
			if ( preg_match( '/^' . preg_quote( self::PREFIX, '/' ) . 'primary_([a-z0-9_-]+)$/', (string) $key, $match ) && is_numeric( $value ) && (int) $value > 0 ) {
				$neutral['primary_terms'][ $match[1] ] = (int) $value;
			}
		}

		return $neutral;
	}

	/**
	 * Keywords aus Yoast Free (focuskw) und Premium (weitere Keywords, Synonyme).
	 *
	 * @param string $main     Haupt-Keyword.
	 * @param string $extra    JSON der weiteren Keywords.
	 * @param string $synonyms JSON-Liste der Synonyme (Index 0 = Haupt-Keyword).
	 * @return array<int, array{keyword: string, synonyms: string}>
	 */
	public static function keywords( $main, $extra, $synonyms ) {
		$synonyms = json_decode( (string) $synonyms, true );
		$synonyms = is_array( $synonyms ) ? array_values( $synonyms ) : array();
		$extra    = json_decode( (string) $extra, true );
		$out      = array();
		if ( '' !== trim( (string) $main ) ) {
			$out[] = array(
				'keyword'  => trim( (string) $main ),
				'synonyms' => is_string( $synonyms[0] ?? null ) ? $synonyms[0] : '',
			);
		}
		foreach ( is_array( $extra ) ? array_values( $extra ) : array() as $index => $item ) {
			$keyword = is_array( $item ) ? trim( (string) ( $item['keyword'] ?? '' ) ) : '';
			if ( '' !== $keyword ) {
				$out[] = array(
					'keyword'  => $keyword,
					'synonyms' => is_string( $synonyms[ $index + 1 ] ?? null ) ? $synonyms[ $index + 1 ] : '',
				);
			}
		}

		return $out;
	}

	/**
	 * Terms aus der Option, Term-ID => Werte (Term-IDs sind seit WordPress 4.2 eindeutig).
	 *
	 * @param mixed $option Option `wpseo_taxonomy_meta`.
	 * @return array<int, array>
	 */
	public static function term_list( $option ) {
		$out = array();
		foreach ( is_array( $option ) ? $option : array() as $terms ) {
			foreach ( is_array( $terms ) ? $terms : array() as $term_id => $data ) {
				if ( is_numeric( $term_id ) && is_array( $data ) && array_filter( $data, static fn ( $v ) => is_scalar( $v ) && ! in_array( (string) $v, self::EMPTY_VALUES, true ) ) ) {
					$out[ (int) $term_id ] = $data;
				}
			}
		}

		return $out;
	}

	/**
	 * @param array $data Werte eines Terms aus `wpseo_taxonomy_meta`.
	 * @return array Neutrales Objekt.
	 */
	public static function term_from_data( array $data ) {
		$get     = static fn ( $key ) => is_scalar( $data[ $key ] ?? null ) ? trim( (string) $data[ $key ] ) : '';
		$noindex = $get( 'wpseo_noindex' );

		return array(
			'title'       => $get( 'wpseo_title' ),
			'description' => '' !== $get( 'wpseo_desc' ) ? $get( 'wpseo_desc' ) : $get( 'wpseo_metadesc' ),
			'canonical'   => $get( 'wpseo_canonical' ),
			'robots'      => 'noindex' === $noindex ? array( 'noindex' => true ) : array(),
			'force_index' => 'index' === $noindex,
			'og_image'    => self::image( $get( 'wpseo_opengraph-image-id' ), $get( 'wpseo_opengraph-image' ) ),
		);
	}

	/**
	 * @param array<string, mixed> $meta User-Meta.
	 * @return array Neutrales Objekt.
	 */
	public static function user_from_meta( array $meta ) {
		$get = static fn ( $key ) => is_scalar( $meta[ $key ] ?? null ) ? trim( (string) $meta[ $key ] ) : '';

		return array(
			'title'       => $get( 'wpseo_title' ),
			'description' => $get( 'wpseo_metadesc' ),
			'robots'      => 'on' === $get( 'wpseo_noindex_author' ) ? array( 'noindex' => true ) : array(),
		);
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * @param mixed $titles Option `wpseo_titles`.
	 * @param mixed $social Option `wpseo_social`.
	 * @param mixed $main   Option `wpseo`.
	 * @return array<string, mixed>
	 */
	public static function settings_from_options( $titles, $social, $main ) {
		$titles = is_array( $titles ) ? $titles : array();
		$social = is_array( $social ) ? $social : array();
		$main   = is_array( $main ) ? $main : array();
		$out    = array();
		if ( ! $titles ) {
			return $out;
		}

		$separator = (string) ( $titles['separator'] ?? '' );
		if ( '' !== $separator ) {
			$out['core.separator'] = self::SEPARATORS[ $separator ] ?? $separator;
		}

		foreach ( $titles as $key => $value ) {
			if ( ! is_string( $key ) ) {
				continue;
			}
			if ( preg_match( '/^(title|metadesc)-(.+)$/', $key, $match ) && is_string( $value ) ) {
				$template = self::template_key( $match[2] );
				if ( null !== $template ) {
					$out[ 'meta.templates.' . $template . '.' . ( 'title' === $match[1] ? 'title' : 'description' ) ] = $value;
				}
			} elseif ( preg_match( '/^noindex-(.+)$/', $key, $match ) ) {
				$name = $match[1];
				if ( 'author-wpseo' === $name ) {
					$out['core.indexing.author_archive'] = ! $value;
				} elseif ( 'archive-wpseo' === $name ) {
					$out['meta.date_archive_noindex'] = (bool) $value;
				} elseif ( 0 === strpos( $name, 'tax-' ) ) {
					$out[ 'core.indexing.taxonomies.' . substr( $name, 4 ) ] = ! $value;
				} elseif ( 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $name ) && 0 !== strpos( $name, 'ptarchive-' ) && false === strpos( $name, '-wpseo' ) ) {
					$out[ 'core.indexing.post_types.' . $name ] = ! $value;
				}
			}
		}
		if ( ! empty( $titles['disable-author'] ) ) {
			$out['core.indexing.author_archive'] = false;
		}
		if ( ! empty( $titles['disable-date'] ) ) {
			$out['meta.date_archive_noindex'] = true;
		}

		$person = 'person' === ( $titles['company_or_person'] ?? '' );
		if ( isset( $titles['company_or_person'] ) ) {
			$out['core.site.type'] = $person ? 'person' : 'organization';
			$out['core.site.kind'] = $person ? 'person' : 'organization';
		}
		if ( ! $person && '' !== trim( (string) ( $titles['company_name'] ?? '' ) ) ) {
			$out['core.site.name'] = (string) $titles['company_name'];
		}
		$logo = (int) ( $person ? ( $titles['person_logo_id'] ?? 0 ) : ( $titles['company_logo_id'] ?? 0 ) );
		if ( $logo > 0 ) {
			$out['core.site.logo_id'] = $logo;
		}
		if ( $person && (int) ( $titles['company_or_person_user_id'] ?? 0 ) > 0 ) {
			$out['core.site.person_id'] = (int) $titles['company_or_person_user_id'];
		}
		if ( isset( $titles['disable-attachment'] ) ) {
			$out['meta.attachment_redirect'] = (bool) $titles['disable-attachment'];
		}
		foreach ( array(
			'breadcrumbs-sep'                => 'separator',
			'breadcrumbs-home'               => 'home_label',
			'breadcrumbs-prefix'             => 'prefix',
		) as $from => $to ) {
			if ( is_string( $titles[ $from ] ?? null ) && '' !== trim( $titles[ $from ] ) ) {
				$out[ 'schema.breadcrumbs.' . $to ] = html_entity_decode( $titles[ $from ], ENT_QUOTES, 'UTF-8' );
			}
		}
		if ( isset( $titles['breadcrumbs-display-blog-page'] ) ) {
			$out['schema.breadcrumbs.show_blog'] = (bool) $titles['breadcrumbs-display-blog-page'];
		}

		$profiles = array();
		foreach ( array_merge( array( $social['facebook_site'] ?? '' ), (array) ( $social['other_social_urls'] ?? array() ) ) as $url ) {
			$url = self::profile_url( $url );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		$handle = ltrim( trim( (string) ( $social['twitter_site'] ?? '' ) ), '@' );
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
			$profiles[]         = 'https://x.com/' . $handle;
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}
		if ( (int) ( $social['og_default_image_id'] ?? 0 ) > 0 ) {
			$out['meta.social_image'] = (int) $social['og_default_image_id'];
		}
		foreach ( array(
			'google' => $main['googleverify'] ?? '',
			'bing'   => $main['msverify'] ?? '',
			'yandex' => $main['yandexverify'] ?? '',
			'baidu'  => $main['baiduverify'] ?? '',
			'pinterest' => $social['pinterestverify'] ?? '',
		) as $service => $code ) {
			if ( is_string( $code ) && '' !== trim( $code ) ) {
				$out[ 'meta.verification.' . $service ] = trim( $code );
			}
		}

		return $out;
	}

	/**
	 * Vorlagen-Schluessel des Toolkit zu einer Kennung aus `wpseo_titles`.
	 *
	 * @param string $name Teil nach title-/metadesc-.
	 * @return string|null
	 */
	public static function template_key( $name ) {
		if ( isset( self::ARCHIVES[ $name ] ) ) {
			return self::ARCHIVES[ $name ];
		}
		if ( false !== strpos( $name, '-wpseo' ) || '' === $name ) {
			return null;
		}
		if ( 0 === strpos( $name, 'tax-' ) ) {
			$key = 'tax:' . substr( $name, 4 );
		} elseif ( 0 === strpos( $name, 'ptarchive-' ) ) {
			$key = 'pta:' . substr( $name, 10 );
		} else {
			$key = 'post:' . $name;
		}

		return 1 === preg_match( '/^(post|tax|pta):[a-z0-9_-]{1,32}$/', $key ) ? $key : null;
	}

	/**
	 * @param array $rule Eintrag aus `wpseo-premium-redirects-base`.
	 * @param int   $id   Laufende Nummer (1 …).
	 * @return array Neutrale Weiterleitung.
	 */
	public static function redirect_from_entry( array $rule, $id ) {
		return array(
			'id'      => (int) $id,
			'source'  => (string) ( $rule['origin'] ?? '' ),
			'match'   => 'regex' === ( $rule['format'] ?? 'plain' ) ? 'regex' : 'exact',
			'target'  => (string) ( $rule['url'] ?? '' ),
			'code'    => (int) ( $rule['type'] ?? 301 ),
			'enabled' => true,
		);
	}
}
