<?php

/**
 * Importquelle SEOPress (Free und Pro).
 *
 * Speicherorte (Code von SEOPress 10.4 auf der Testseite):
 * - Beitraege und Terms: Meta `_seopress_*` (gleiche Schluessel). Schalter
 *   speichern 'yes', aus = Schluessel fehlt. `_seopress_robots_index` = 'yes'
 *   heisst noindex, `_robots_follow` = 'yes' nofollow, dazu `_robots_snippet`,
 *   `_robots_imageindex`. Bilder als Adresse plus `*_img_attachment_id`.
 *   Hauptkategorie `_seopress_robots_primary_cat` (category, bei Produkten
 *   product_cat; alte Daten auch 'none') und seit 10.4
 *   `_seopress_robots_primary_term_{taxonomie}`.
 * - Weiterleitung je Beitrag: `_seopress_redirections_enabled` = 'yes',
 *   `_type` (301/302/307/410/451), `_value` (Ziel), `_logged_status`
 *   (both/leer, sonst nur fuer an- bzw. abgemeldete Besucher).
 *   Pro: Inhaltstyp `seopress_404`, Quelle im Beitragstitel, Regex mit
 *   `_seopress_redirections_enabled_regex` = 'yes'.
 * - Autoren: keine SEO-Felder.
 * - Einstellungen: `seopress_titles_option_name`, `seopress_social_option_name`,
 *   `seopress_advanced_option_name` (Schalter '1', aus = fehlt).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Source_Seopress extends Wp360_Seo_Toolkit_Import_Source {

	const PREFIX = '_seopress_';

	/** Meta, die ein Objekt zum Kandidaten machen (ohne Prefix). */
	const POST_KEYS = array( 'titles_title', 'titles_desc', 'robots_canonical', 'robots_index', 'robots_follow', 'robots_snippet', 'robots_imageindex', 'robots_primary_cat', 'analysis_target_kw', 'social_fb_title', 'social_fb_desc', 'social_fb_img', 'social_twitter_title', 'social_twitter_desc', 'social_twitter_img' );

	const TERM_KEYS = array( 'titles_title', 'titles_desc', 'robots_canonical', 'robots_index', 'robots_follow', 'robots_snippet', 'robots_imageindex', 'social_fb_img' );

	const TITLES = 'seopress_titles_option_name';

	const SOCIAL = 'seopress_social_option_name';

	const ADVANCED = 'seopress_advanced_option_name';

	const REDIRECT_TYPE = 'seopress_404';

	public function slug() {
		return 'seopress';
	}

	public function name() {
		return 'SEOPress';
	}

	public function basenames() {
		return Wp360_Seo_Toolkit_Conflicts::PLUGINS['SEOPress'];
	}

	public function detect() {
		return array(
			'posts'     => (int) $this->post_ids( 0, 0 ),
			'terms'     => (int) $this->term_ids( 0, 0 ),
			'users'     => 0,
			'settings'  => is_array( get_option( self::TITLES ) ) ? 1 : 0,
			'redirects' => (int) $this->redirect_posts( 0, 0 ),
		);
	}

	/**
	 * @param array $keys Schluessel ohne Prefix.
	 * @return array
	 */
	private static function keys( array $keys ) {
		return array_map( static fn ( $key ) => self::PREFIX . $key, $keys );
	}

	public function post_ids( $after, $limit ) {
		return $this->meta_objects( 'post', self::keys( self::POST_KEYS ), array( self::PREFIX . 'robots_primary_term_' ), $after, $limit );
	}

	public function read_post( $id ) {
		$post = get_post( (int) $id );
		// Weiterleitungen von Pro sind eigene Beitraege ohne SEO-Felder.
		if ( ! $post || self::REDIRECT_TYPE === $post->post_type ) {
			return array();
		}

		return self::post_from_meta( $this->meta_map( 'post', $id ), $post->post_type );
	}

	public function term_ids( $after, $limit ) {
		return $this->meta_objects( 'term', self::keys( self::TERM_KEYS ), array(), $after, $limit );
	}

	public function read_term( $id ) {
		return self::term_from_meta( $this->meta_map( 'term', $id ) );
	}

	public function user_ids( $after, $limit ) {
		return $limit ? array() : 0;
	}

	public function read_user( $id ) {
		return array();
	}

	public function read_settings() {
		$titles = get_option( self::TITLES );
		if ( ! is_array( $titles ) ) {
			return array();
		}
		$social = get_option( self::SOCIAL );
		$social = is_array( $social ) ? $social : array();
		$logo   = (string) ( $social['seopress_social_knowledge_img'] ?? '' );

		return self::settings_from_options( $titles, $social, get_option( self::ADVANCED ), '' !== $logo ? (int) attachment_url_to_postid( $logo ) : 0 );
	}

	/**
	 * Beitraege mit eingeschalteter Weiterleitung (auch Pro-Weiterleitungen).
	 *
	 * @param int $after Letzte ID.
	 * @param int $limit Anzahl; 0 = zaehlen.
	 * @return array<int, int>|int
	 */
	private function redirect_posts( $after, $limit ) {
		return $this->meta_objects( 'post', array( self::PREFIX . 'redirections_enabled' ), array(), $after, $limit );
	}

	public function read_redirects( $after, $limit ) {
		$ids = $this->redirect_posts( (int) $after, (int) $limit );
		$out = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$pro  = self::REDIRECT_TYPE === $post->post_type;
			$path = $pro ? (string) $post->post_title : (string) wp_make_link_relative( (string) get_permalink( $post ) );
			$rule = self::redirect_from_meta( $this->meta_map( 'post', $id ), $path, $pro, $id );
			if ( $rule ) {
				$out[] = $rule;
			}
		}

		return array(
			'rules' => $out,
			'last'  => $ids ? (int) end( $ids ) : (int) $after,
			'done'  => count( $ids ) < (int) $limit,
		);
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * @param array<string, mixed> $meta Meta.
	 * @return array Neutrales Objekt (gemeinsame Felder von Beitrag und Term).
	 */
	private static function common( array $meta ) {
		$get    = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';
		$robots = array();
		foreach ( array(
			'robots_index'      => 'noindex',
			'robots_follow'     => 'nofollow',
			'robots_snippet'    => 'nosnippet',
			'robots_imageindex' => 'noimageindex',
		) as $key => $flag ) {
			if ( 'yes' === $get( $key ) ) {
				$robots[ $flag ] = true;
			}
		}

		return array(
			'title'       => $get( 'titles_title' ),
			'description' => $get( 'titles_desc' ),
			'canonical'   => $get( 'robots_canonical' ),
			'robots'      => $robots,
			'og_image'    => self::image( $get( 'social_fb_img_attachment_id' ), $get( 'social_fb_img' ) ),
		);
	}

	/**
	 * @param array<string, mixed> $meta      Post-Meta.
	 * @param string               $post_type Inhaltstyp (Hauptkategorie bei Produkten).
	 * @return array Neutrales Objekt.
	 */
	public static function post_from_meta( array $meta, $post_type = 'post' ) {
		$get     = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';
		$neutral = array_merge(
			self::common( $meta ),
			array(
				'og_title'       => $get( 'social_fb_title' ),
				'og_description' => $get( 'social_fb_desc' ),
				'x_title'        => $get( 'social_twitter_title' ),
				'x_description'  => $get( 'social_twitter_desc' ),
				'x_image'        => self::image( $get( 'social_twitter_img_attachment_id' ), $get( 'social_twitter_img' ) ),
				'keywords'       => array(),
				'primary_terms'  => array(),
			)
		);
		foreach ( explode( ',', $get( 'analysis_target_kw' ) ) as $keyword ) {
			if ( '' !== trim( $keyword ) ) {
				$neutral['keywords'][] = array(
					'keyword'  => trim( $keyword ),
					'synonyms' => '',
				);
			}
		}
		$legacy = $get( 'robots_primary_cat' );
		if ( ctype_digit( $legacy ) && (int) $legacy > 0 ) {
			$neutral['primary_terms'][ 'product' === $post_type ? 'product_cat' : 'category' ] = (int) $legacy;
		}
		foreach ( $meta as $key => $value ) {
			if ( preg_match( '/^_seopress_robots_primary_term_([a-z0-9_-]+)$/', (string) $key, $match ) && is_numeric( $value ) && (int) $value > 0 ) {
				$neutral['primary_terms'][ $match[1] ] = (int) $value;
			}
		}

		return $neutral;
	}

	/**
	 * @param array<string, mixed> $meta Term-Meta.
	 * @return array Neutrales Objekt.
	 */
	public static function term_from_meta( array $meta ) {
		return self::common( $meta );
	}

	/**
	 * Einstellungen als Pfad => Wert.
	 *
	 * @param mixed $titles   Option `seopress_titles_option_name`.
	 * @param mixed $social   Option `seopress_social_option_name`.
	 * @param mixed $advanced Option `seopress_advanced_option_name`.
	 * @param int   $logo_id  Anhang zur Adresse des Logos (0 = keiner).
	 * @return array<string, mixed>
	 */
	public static function settings_from_options( $titles, $social, $advanced, $logo_id = 0 ) {
		$titles   = is_array( $titles ) ? $titles : array();
		$social   = is_array( $social ) ? $social : array();
		$advanced = is_array( $advanced ) ? $advanced : array();
		$out      = array();
		if ( ! $titles ) {
			return $out;
		}
		$on  = static fn ( $value ) => '1' === (string) $value || true === $value;
		$str = static fn ( $value ) => is_string( $value ) ? $value : '';

		$separator = trim( $str( $titles['seopress_titles_sep'] ?? '' ) );
		$out['core.separator'] = '' !== $separator ? $separator : '-';

		foreach ( array(
			'seopress_titles_home_site_title'       => 'home.title',
			'seopress_titles_home_site_desc'        => 'home.description',
			'seopress_titles_archives_author_title' => 'author.title',
			'seopress_titles_archives_author_desc'  => 'author.description',
			'seopress_titles_archives_date_title'   => 'date.title',
			'seopress_titles_archives_date_desc'    => 'date.description',
			'seopress_titles_archives_search_title' => 'search.title',
			'seopress_titles_archives_search_desc'  => 'search.description',
			'seopress_titles_archives_404_title'    => '404.title',
			'seopress_titles_archives_404_desc'     => '404.description',
		) as $from => $to ) {
			if ( '' !== trim( $str( $titles[ $from ] ?? '' ) ) ) {
				$out[ 'meta.templates.' . $to ] = $titles[ $from ];
			}
		}

		foreach ( array(
			'seopress_titles_single_titles'  => array( 'post', 'post_types' ),
			'seopress_titles_archive_titles' => array( 'pta', '' ),
			'seopress_titles_tax_titles'     => array( 'tax', 'taxonomies' ),
		) as $key => $target ) {
			foreach ( is_array( $titles[ $key ] ?? null ) ? $titles[ $key ] : array() as $slug => $values ) {
				if ( ! is_string( $slug ) || 1 !== preg_match( '/^[a-z0-9_-]{1,32}$/', $slug ) || ! is_array( $values ) ) {
					continue;
				}
				foreach ( array(
					'title'       => 'title',
					'description' => 'description',
				) as $from => $to ) {
					if ( '' !== trim( $str( $values[ $from ] ?? '' ) ) ) {
						$out[ 'meta.templates.' . $target[0] . ':' . $slug . '.' . $to ] = $values[ $from ];
					}
				}
				if ( '' !== $target[1] ) {
					$out[ 'core.indexing.' . $target[1] . '.' . $slug ] = ! $on( $values['noindex'] ?? '' );
				}
			}
		}
		$out['core.indexing.author_archive'] = ! $on( $titles['seopress_titles_archives_author_noindex'] ?? '' ) && ! $on( $titles['seopress_titles_archives_author_disable'] ?? '' );
		$out['meta.date_archive_noindex']    = $on( $titles['seopress_titles_archives_date_noindex'] ?? '' ) || $on( $titles['seopress_titles_archives_date_disable'] ?? '' );

		$type = $str( $social['seopress_social_knowledge_type'] ?? '' );
		if ( in_array( $type, array( 'Organization', 'Person' ), true ) ) {
			$person                = 'Person' === $type;
			$out['core.site.type'] = $person ? 'person' : 'organization';
			$out['core.site.kind'] = $person ? 'person' : 'organization';
			if ( $person && (int) ( $social['seopress_social_knowledge_user_id'] ?? 0 ) > 0 ) {
				$out['core.site.person_id'] = (int) $social['seopress_social_knowledge_user_id'];
			}
		}
		if ( '' !== trim( $str( $social['seopress_social_knowledge_name'] ?? '' ) ) ) {
			$out['core.site.name'] = $social['seopress_social_knowledge_name'];
		}
		if ( (int) $logo_id > 0 ) {
			$out['core.site.logo_id'] = (int) $logo_id;
		}

		$profiles = array();
		foreach ( array( 'facebook', 'pinterest', 'instagram', 'youtube', 'linkedin' ) as $network ) {
			$url = self::profile_url( $social[ 'seopress_social_accounts_' . $network ] ?? '' );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		foreach ( preg_split( '/\s+/', $str( $social['seopress_social_accounts_extra'] ?? '' ) ) ?: array() as $url ) {
			$url = self::profile_url( $url );
			if ( '' !== $url ) {
				$profiles[] = $url;
			}
		}
		$handle = self::x_handle( $str( $social['seopress_social_accounts_twitter'] ?? '' ) );
		if ( '' !== $handle ) {
			$out['meta.x_site'] = $handle;
			$profiles[]         = 'https://x.com/' . $handle;
		}
		if ( $profiles ) {
			$out['core.site.profiles'] = array_values( array_unique( $profiles ) );
		}
		if ( (int) ( $social['seopress_social_facebook_img_attachment_id'] ?? 0 ) > 0 ) {
			$out['meta.social_image'] = (int) $social['seopress_social_facebook_img_attachment_id'];
		}

		foreach ( array( 'google', 'bing', 'yandex', 'baidu', 'pinterest' ) as $service ) {
			$code = $str( $advanced[ 'seopress_advanced_advanced_' . $service ] ?? '' );
			if ( '' !== trim( $code ) ) {
				$out[ 'meta.verification.' . $service ] = trim( $code );
			}
		}
		if ( $on( $advanced['seopress_advanced_advanced_attachments_file'] ?? '' ) ) {
			$out['meta.attachment_redirect'] = true;
		}

		return $out;
	}

	/**
	 * Weiterleitung eines Beitrags („Beitragsadresse → Ziel“) oder von Pro.
	 *
	 * @param array<string, mixed> $meta Post-Meta.
	 * @param string               $path Pfad des Beitrags bzw. Quelle (Titel der Pro-Weiterleitung).
	 * @param bool                 $pro  Weiterleitung von Pro (`seopress_404`).
	 * @param int                  $id   Beitrag.
	 * @return array|null Neutrale Weiterleitung.
	 */
	public static function redirect_from_meta( array $meta, $path, $pro, $id ) {
		$get = static fn ( $key ) => is_scalar( $meta[ self::PREFIX . $key ] ?? null ) ? trim( (string) $meta[ self::PREFIX . $key ] ) : '';
		if ( 'yes' !== $get( 'redirections_enabled' ) ) {
			return null;
		}
		$path = trim( (string) $path );
		if ( $pro && '' !== $path && 'yes' !== $get( 'redirections_enabled_regex' ) ) {
			$path = '/' . ltrim( $path, '/' );
		}
		$code   = (int) $get( 'redirections_type' );
		$logged = $get( 'redirections_logged_status' );

		return array(
			'id'     => (int) $id,
			'source' => $path,
			// Nur fuer an- oder abgemeldete Besucher kennt das Toolkit nicht: als Fehler im Bericht.
			'match'  => ! in_array( $logged, array( '', 'both' ), true ) ? 'logged:' . $logged : ( $pro && 'yes' === $get( 'redirections_enabled_regex' ) ? 'regex' : 'exact' ),
			'target' => in_array( $code, array( 410, 451 ), true ) ? '' : $get( 'redirections_value' ),
			'code'   => $code > 0 ? $code : 301,
		);
	}
}
