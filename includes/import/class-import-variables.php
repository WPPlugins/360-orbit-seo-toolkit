<?php

/**
 * Uebersetzung der Variablen anderer SEO-Plugins in die Schreibweise des
 * Toolkit (SPEC-seo-toolkit-import.md, Abschnitt 3, Variablen). Reine Logik.
 *
 * - Jede Variable wird einzeln gegen die Tabelle der Quelle geprueft, auch
 *   Rank Math, das dieselbe Schreibweise `%name%` nutzt: Unbekannte (und
 *   solche mit Argumenten wie `%date(Y)%`) werden entfernt und gemeldet,
 *   statt erst beim Ausgeben still zu verschwinden.
 * - Eigene Felder: Yoast `%%cf_name%%`, Rank Math `%customfield(name)%`,
 *   AIOSEO `#custom_field-name` (3.x `%cf_name%`), SEOPress `%%_cf_name%%`
 *   und Slim SEO `{{ post.custom_field.name }}` werden zu `%cf_name%`.
 * - AIOSEO: `#tag` (4.x) und `%makro%` (3.x) im selben Text; unbekannte
 *   `#woerter` sind normaler Text (AIOSEO ersetzt nur angemeldete Tags),
 *   angemeldete ohne Gegenstueck werden entfernt und gemeldet.
 * - The SEO Framework kennt keine Variablen; Texte bleiben, wie sie sind.
 * - Text ausserhalb der Variablen bleibt unveraendert; nur Leerzeichen
 *   werden zusammengezogen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Variables {

	/** Yoast `%%name%%` => Toolkit. */
	const YOAST = array(
		'title'                => 'title',
		'sitename'             => 'sitename',
		'sitedesc'             => 'sitedesc',
		'sep'                  => 'sep',
		'excerpt'              => 'excerpt',
		'excerpt_only'         => 'excerpt',
		'category'             => 'category',
		'primary_category'     => 'category',
		'tag'                  => 'tag',
		'term_title'           => 'term',
		'term_description'     => 'term_description',
		'category_description' => 'term_description',
		'tag_description'      => 'term_description',
		'pt_single'            => 'pt_single',
		'pt_plural'            => 'pt_plural',
		'name'                 => 'author',
		'date'                 => 'date',
		'modified'             => 'modified',
		'currentyear'          => 'currentyear',
		'currentmonth'         => 'currentmonth',
		'page'                 => 'page',
		'pagenumber'           => 'page',
		'searchphrase'         => 'searchphrase',
	);

	/** Rank Math `%name%` => Toolkit. */
	const RANK_MATH = array(
		'title'            => 'title',
		'sitename'         => 'sitename',
		'sitedesc'         => 'sitedesc',
		'sep'              => 'sep',
		'excerpt'          => 'excerpt',
		'excerpt_only'     => 'excerpt',
		'category'         => 'category',
		'primary_category' => 'category',
		'tag'              => 'tag',
		'term'             => 'term',
		'term_description' => 'term_description',
		'pt_single'        => 'pt_single',
		'pt_plural'        => 'pt_plural',
		'name'             => 'author',
		'post_author'      => 'author',
		'date'             => 'date',
		'modified'         => 'modified',
		'currentyear'      => 'currentyear',
		'currentmonth'     => 'currentmonth',
		'page'             => 'page',
		'search_query'     => 'searchphrase',
	);

	/** SEOPress `%%name%%` => Toolkit. */
	const SEOPRESS = array(
		'title'                 => 'title',
		'post_title'            => 'title',
		'sitetitle'             => 'sitename',
		'sitename'              => 'sitename',
		'tagline'               => 'sitedesc',
		'sitedesc'              => 'sitedesc',
		'sep'                   => 'sep',
		'post_excerpt'          => 'excerpt',
		'excerpt'               => 'excerpt',
		'post_category'         => 'category',
		'post_tag'              => 'tag',
		'_category_title'       => 'term',
		'tag_title'             => 'term',
		'term_title'            => 'term',
		'_category_description' => 'term_description',
		'tag_description'       => 'term_description',
		'term_description'      => 'term_description',
		'cpt_plural'            => 'pt_plural',
		'post_author'           => 'author',
		'post_date'             => 'date',
		'date'                  => 'date',
		'archive_date'          => 'date',
		'post_modified_date'    => 'modified',
		'currentyear'           => 'currentyear',
		'currentmonth'          => 'currentmonth',
		'current_pagination'    => 'page',
		'page'                  => 'page',
		'search_keywords'       => 'searchphrase',
	);

	/** AIOSEO 4.x `#name` => Toolkit. */
	const AIOSEO = array(
		'post_title'           => 'title',
		'site_title'           => 'sitename',
		'blog_title'           => 'sitename',
		'tagline'              => 'sitedesc',
		'site_description'     => 'sitedesc',
		'blog_description'     => 'sitedesc',
		'separator_sa'         => 'sep',
		'post_excerpt'         => 'excerpt',
		'post_excerpt_only'    => 'excerpt',
		'post_content'         => 'excerpt',
		'categories'           => 'category',
		'category'             => 'category',
		'taxonomy_title'       => 'term',
		'taxonomy_description' => 'term_description',
		'tag'                  => 'tag',
		'archive_title'        => 'pt_plural',
		'archive_date'         => 'date',
		'author_name'          => 'author',
		'post_date'            => 'date',
		'post_modified_date'   => 'modified',
		'current_year'         => 'currentyear',
		'current_month'        => 'currentmonth',
		'page_number'          => 'page',
		'search_term'          => 'searchphrase',
	);

	/** Angemeldete Tags von AIOSEO ohne Gegenstueck (werden entfernt und gemeldet). */
	const AIOSEO_DROP = array( 'site_link', 'site_link_alt', 'blog_link', 'post_date_w3c', 'post_modified_date_w3c', 'post_day', 'post_month', 'post_year', 'post_link', 'post_link_alt', 'permalink', 'parent_title', 'featured_image', 'featured_image_url', 'category_link', 'category_link_alt', 'description', 'author_first_name', 'author_last_name', 'author_bio', 'author_url', 'author_link', 'author_link_alt', 'tax_parent_name', 'current_date', 'current_day', 'alt_tag', 'attachment_caption', 'attachment_description', 'event_start_date', 'event_end_date' );

	/** AIOSEO 3.x `%name%` => Toolkit. */
	const AIOSEO3 = array(
		'post_title'       => 'title',
		'page_title'       => 'title',
		'blog_title'       => 'sitename',
		'site_title'       => 'sitename',
		'blog_description' => 'sitedesc',
		'site_description' => 'sitedesc',
		'category'         => 'category',
		'category_title'   => 'term',
		'taxonomy_title'   => 'term',
		'tag'              => 'tag',
		'post_author_name' => 'author',
		'author'           => 'author',
		'date'             => 'date',
		'post_date'        => 'date',
		'current_year'     => 'currentyear',
		'page'             => 'page',
		'search'           => 'searchphrase',
		'archive_title'    => 'pt_plural',
	);

	/** Slim SEO `{{ name }}` => Toolkit. */
	const SLIM_SEO = array(
		'post.title'                => 'title',
		'site.title'                => 'sitename',
		'site.description'          => 'sitedesc',
		'sep'                       => 'sep',
		'post.excerpt'              => 'excerpt',
		'post.auto_description'     => 'excerpt',
		'post.categories'           => 'category',
		'post.tags'                 => 'tag',
		'term.name'                 => 'term',
		'term.description'          => 'term_description',
		'term.auto_description'     => 'term_description',
		'post_type.labels.singular' => 'pt_single',
		'post_type.singular'        => 'pt_single',
		'post_type.labels.plural'   => 'pt_plural',
		'post_type.plural'          => 'pt_plural',
		'author.display_name'       => 'author',
		'post.date'                 => 'date',
		'post.modified_date'        => 'modified',
		'current.year'              => 'currentyear',
		'current.month'             => 'currentmonth',
		'page'                      => 'page',
	);

	/**
	 * Uebersetzt die Variablen eines Textes.
	 *
	 * @param string $source Quelle (yoast, rank-math).
	 * @param mixed  $text   Text aus der Quelle.
	 * @return array{text: string, dropped: array<int, string>} dropped = entfernte Variablen in Originalschreibweise.
	 */
	public static function translate( $source, $text ) {
		$text    = is_scalar( $text ) ? (string) $text : '';
		$dropped = array();
		if ( '' === $text || ( false === strpos( $text, '%' ) && false === strpos( $text, '#' ) && false === strpos( $text, '{{' ) ) ) {
			return array(
				'text'    => trim( $text ),
				'dropped' => array(),
			);
		}

		if ( 'yoast' === $source ) {
			$out = preg_replace_callback(
				'/%%([A-Za-z0-9_-]+)%%/',
				static function ( $match ) use ( &$dropped ) {
					$name = $match[1];
					if ( 0 === strpos( $name, 'cf_' ) && 1 === preg_match( '/^cf_[A-Za-z0-9_-]+$/', $name ) ) {
						return '%' . $name . '%';
					}
					if ( isset( self::YOAST[ strtolower( $name ) ] ) ) {
						return '%' . self::YOAST[ strtolower( $name ) ] . '%';
					}
					$dropped[] = $match[0];

					return '';
				},
				$text
			);
		} elseif ( 'rank-math' === $source ) {
			$out = preg_replace_callback(
				'/%([A-Za-z_]+)(?:\(([^()%]*)\))?%/',
				static function ( $match ) use ( &$dropped ) {
					$name = strtolower( $match[1] );
					$arg  = $match[2] ?? null;
					if ( 'customfield' === $name && null !== $arg && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $arg ) ) {
						return '%cf_' . $arg . '%';
					}
					if ( null === $arg && isset( self::RANK_MATH[ $name ] ) ) {
						return '%' . self::RANK_MATH[ $name ] . '%';
					}
					$dropped[] = $match[0];

					return '';
				},
				$text
			);
		} elseif ( 'seopress' === $source ) {
			$out = preg_replace_callback(
				'/%%([A-Za-z0-9_-]+)%%/',
				static function ( $match ) use ( &$dropped ) {
					$name = $match[1];
					if ( 1 === preg_match( '/^_cf_([A-Za-z0-9_-]+)$/', $name, $field ) ) {
						return '%cf_' . $field[1] . '%';
					}
					if ( isset( self::SEOPRESS[ strtolower( $name ) ] ) ) {
						return '%' . self::SEOPRESS[ strtolower( $name ) ] . '%';
					}
					$dropped[] = $match[0];

					return '';
				},
				$text
			);
		} elseif ( 'aioseo' === $source ) {
			$out = self::aioseo( $text, $dropped );
		} elseif ( 'slim-seo' === $source ) {
			$out = preg_replace_callback(
				'/\{\{\s*([^}\s]+?)\s*\}\}/',
				static function ( $match ) use ( &$dropped ) {
					$name = $match[1];
					if ( 1 === preg_match( '/^post\.custom_field\.([A-Za-z0-9_-]+)$/', $name, $field ) ) {
						return '%cf_' . $field[1] . '%';
					}
					if ( isset( self::SLIM_SEO[ $name ] ) ) {
						return '%' . self::SLIM_SEO[ $name ] . '%';
					}
					$dropped[] = $match[0];

					return '';
				},
				$text
			);
		} else {
			$out = $text;
		}

		return array(
			'text'    => trim( (string) preg_replace( '/[ \t]{2,}/', ' ', (string) $out ) ),
			'dropped' => array_values( array_unique( $dropped ) ),
		);
	}

	/**
	 * AIOSEO: `#tag` (4.x) und `%makro%` (3.x) in einem Durchlauf.
	 *
	 * @param string             $text    Text.
	 * @param array<int, string> $dropped Entfernte Variablen (wird ergaenzt).
	 * @return string
	 */
	private static function aioseo( $text, array &$dropped ) {
		// Wie AIOSEO: Ein Tag endet vor dem naechsten Buchstaben, der Ziffer oder dem Unterstrich.
		return (string) preg_replace_callback(
			'/#(custom_field|tax_name)-([A-Za-z0-9_-]+)|#([a-z_]+)(?![A-Za-z0-9_])|%(cf_[A-Za-z0-9_-]+|[a-z_]+)%/',
			static function ( $match ) use ( &$dropped ) {
				$arg   = $match[1] ?? '';
				$tag   = $match[3] ?? '';
				$macro = $match[4] ?? '';
				if ( 'custom_field' === $arg ) {
					return '%cf_' . $match[2] . '%';
				}
				if ( '' !== $tag ) {
					if ( isset( self::AIOSEO[ $tag ] ) ) {
						return '%' . self::AIOSEO[ $tag ] . '%';
					}
					if ( ! in_array( $tag, self::AIOSEO_DROP, true ) ) {
						return $match[0];
					}
				} elseif ( '' !== $macro ) {
					if ( 0 === strpos( $macro, 'cf_' ) ) {
						return $match[0];
					}
					if ( isset( self::AIOSEO3[ $macro ] ) ) {
						return '%' . self::AIOSEO3[ $macro ] . '%';
					}
				}
				$dropped[] = $match[0];

				return '';
			},
			$text
		);
	}
}
