<?php

/**
 * Virtuelle `llms.txt` (SPEC-seo-toolkit-sitemaps.md, Abschnitt 6) nach dem
 * Vorschlag von llmstxt.org: `# Name`, `> Beschreibung`, eigene Einleitung,
 * danach Abschnitte als Listen `- [Titel](URL): Beschreibung`.
 *
 * - Inhalt: Startseite, Seiten der obersten Ebene, die neuesten 20 Beitraege
 *   und die neuesten 20 je gewaehltem Inhaltstyp. Nur indexierbare Seiten
 *   (Head::for_object(), dieselbe Entscheidung wie das Robots-Tag), ohne
 *   Canonical auf eine andere Adresse. Titel und Beschreibung aus `meta`.
 * - Zwischenspeicher wie die Sitemap (Schluessel `llms`, gleiche Version).
 * - Ganze Website noindex oder abgeschaltet: 404. Eine echte Datei im
 *   Wurzelverzeichnis liefert der Webserver selbst aus; sie wird nie geschrieben.
 *
 * format() und line() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Llms_Txt {

	/** Neueste Beitraege je Inhaltstyp. */
	const LATEST = 20;

	/** Hoechstens so viele Seiten der obersten Ebene. */
	const MAX_PAGES = 100;

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Text in eine Zeile bringen (ohne Zeilenumbrueche und HTML).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function flat( $text ) {
		$text = html_entity_decode( strip_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- reine Logik ohne WordPress.

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Ein Listeneintrag. Reine Logik.
	 *
	 * @param string $title       Titel.
	 * @param string $url         Adresse.
	 * @param string $description Beschreibung oder leer.
	 * @return string
	 */
	public static function line( $title, $url, $description = '' ) {
		$title = str_replace( array( '[', ']' ), array( '\\[', '\\]' ), self::flat( $title ) );
		$url   = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), trim( (string) $url ) );
		$desc  = self::flat( $description );

		return '- [' . ( '' !== $title ? $title : $url ) . '](' . $url . ')' . ( '' !== $desc ? ': ' . $desc : '' );
	}

	/**
	 * Ganzes Dokument. Reine Logik.
	 *
	 * @param array{name: string, summary?: string, intro?: string, sections?: array<string, array<int, array{title: string, url: string, description?: string}>>} $doc Inhalt.
	 * @return string
	 */
	public static function format( array $doc ) {
		$parts   = array( '# ' . self::flat( $doc['name'] ?? '' ) );
		$summary = self::flat( $doc['summary'] ?? '' );
		if ( '' !== $summary ) {
			$parts[] = '> ' . $summary;
		}
		$intro = trim( str_replace( "\r", '', (string) ( $doc['intro'] ?? '' ) ) );
		if ( '' !== $intro ) {
			// Eigene Ueberschriften der Einleitung duerfen die Gliederung nicht brechen.
			$parts[] = (string) preg_replace( '/^#+\s*/m', '', $intro );
		}
		foreach ( (array) ( $doc['sections'] ?? array() ) as $heading => $entries ) {
			$lines = array();
			foreach ( (array) $entries as $entry ) {
				if ( '' !== trim( (string) ( $entry['url'] ?? '' ) ) ) {
					$lines[] = self::line( (string) ( $entry['title'] ?? '' ), (string) $entry['url'], (string) ( $entry['description'] ?? '' ) );
				}
			}
			if ( $lines ) {
				$parts[] = '## ' . self::flat( $heading ) . "\n\n" . implode( "\n", $lines );
			}
		}

		return implode( "\n\n", $parts ) . "\n";
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                        */
	/* ---------------------------------------------------------------- */

	/** @return bool In den Einstellungen eingeschaltet (Standard an). */
	public static function enabled() {
		return (bool) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'llms' );
	}

	/**
	 * Eintrag fuer einen Beitrag, null wenn er nicht hinein gehoert.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return array{title: string, url: string, description: string}|null
	 */
	private static function entry( WP_Post $post ) {
		$head = Wp360_Seo_Toolkit_Head::for_object( $post );
		if ( empty( $head['robots']['index'] ) ) {
			return null;
		}
		$url = (string) get_permalink( $post );
		if ( Wp360_Seo_Toolkit_Sitemap_Query::canonical_elsewhere( get_post_meta( $post->ID, Wp360_Seo_Toolkit_Fields::PREFIX . 'canonical', true ), $url ) ) {
			return null;
		}

		return array(
			'title'       => '' !== get_the_title( $post ) ? get_the_title( $post ) : (string) $head['title'],
			'url'         => $url,
			'description' => (string) $head['description'],
		);
	}

	/**
	 * Beitraege eines Typs ohne noindex-Merker.
	 *
	 * @param array $args Zusaetzliche Argumente fuer get_posts().
	 * @return array<int, WP_Post>
	 */
	private static function posts( array $args ) {
		return get_posts(
			array_merge(
				array(
					'post_status'      => 'publish',
					'has_password'     => false,
					'suppress_filters' => false,
					'no_found_rows'    => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- einmal je Erzeugen, Ergebnis im Zwischenspeicher.
					'meta_query'       => array(
						array(
							'key'     => Wp360_Seo_Toolkit_Fields::PREFIX . Wp360_Seo_Toolkit_Fields::NOINDEX_FLAG,
							'compare' => 'NOT EXISTS',
						),
					),
				),
				$args
			)
		);
	}

	/**
	 * Inhalt der Datei aus WordPress-Daten.
	 *
	 * @return array Siehe format().
	 */
	public static function document() {
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps' );
		$front    = Wp360_Seo_Toolkit_Sitemap_Query::front_page_id();
		$summary  = (string) get_bloginfo( 'description' );
		if ( $front && get_post( $front ) instanceof WP_Post ) {
			$head = Wp360_Seo_Toolkit_Head::for_object( get_post( $front ) );
			if ( '' !== (string) $head['description'] ) {
				$summary = (string) $head['description'];
			}
		}
		$sections = array();
		$home     = Wp360_Seo_Toolkit_Sitemap_Query::home_item( false );
		$pages    = array();
		if ( $home ) {
			$pages[] = array(
				'title'       => __( 'Home', '360-orbit-seo-toolkit' ),
				'url'         => $home['loc'],
				'description' => $summary,
			);
		}
		if ( ! Wp360_Seo_Toolkit_Robots::post_type_noindex( 'page' ) ) {
			foreach ( self::posts(
				array(
					'post_type'   => 'page',
					'post_parent' => 0,
					'numberposts' => self::MAX_PAGES,
					'orderby'     => array(
						'menu_order' => 'ASC',
						'title'      => 'ASC',
					),
					'exclude'     => $front ? array( $front ) : array(),
				)
			) as $post ) {
				$entry = self::entry( $post );
				if ( $entry ) {
					$pages[] = $entry;
				}
			}
		}
		$sections[ __( 'Pages', '360-orbit-seo-toolkit' ) ] = $pages;

		$types = array( 'post' );
		foreach ( (array) ( $settings['llms_post_types'] ?? array() ) as $type => $on ) {
			if ( $on && 'post' !== $type && 'page' !== $type && 'attachment' !== $type ) {
				$types[] = (string) $type;
			}
		}
		foreach ( $types as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->public || Wp360_Seo_Toolkit_Robots::post_type_noindex( $type ) ) {
				continue;
			}
			$entries = array();
			foreach ( self::posts(
				array(
					'post_type'   => $type,
					'numberposts' => self::LATEST,
					'orderby'     => 'date',
					'order'       => 'DESC',
				)
			) as $post ) {
				$entry = self::entry( $post );
				if ( $entry ) {
					$entries[] = $entry;
				}
			}
			$heading              = 'post' === $type ? __( 'Latest posts', '360-orbit-seo-toolkit' ) : (string) $object->labels->name;
			$sections[ $heading ] = $entries;
		}

		return array(
			'name'     => (string) get_bloginfo( 'name' ),
			'summary'  => $summary,
			'intro'    => (string) ( $settings['llms_intro'] ?? '' ),
			'sections' => $sections,
		);
	}

	/** @return string Fertige Datei (zwischengespeichert). */
	public static function text() {
		$cached = Wp360_Seo_Toolkit_Sitemap_Cache::get( 'llms' );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$text = self::format( self::document() );
		Wp360_Seo_Toolkit_Sitemap_Cache::set( 'llms', $text );

		return $text;
	}
}
