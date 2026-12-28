<?php

/**
 * Menue „SEO“ in der Admin-Leiste auf der Website (SPEC-seo-toolkit-meta.md,
 * Abschnitt 2): Ampel der aktuellen Seite, Titel und Laenge, Beschreibung,
 * indexierbar ja/nein mit Grund, Canonical; Links zum Bearbeiten, zum
 * Rich-Results-Test und zur Suche `site:`. Keine Abfrage externer Dienste.
 *
 * Nur fuer Benutzer mit `wp360_st_edit_meta` und nur, solange `meta` ausgibt
 * (Wp360_Seo_Toolkit_Plugin::may_output()). Werte aus Wp360_Seo_Toolkit_Head,
 * also genau das, was im <head> steht.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Admin_Bar {

	const NODE = 'wp360-st-seo';

	/** Richtwert fuer die Titellaenge in Zeichen (die Pixelmessung gibt es im Editor). */
	const TITLE_CHARS = 60;

	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'menu' ), 90 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'style' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Ampel: bad bei noindex, warn ohne Beschreibung oder mit zu langem Titel, sonst good.
	 *
	 * @param array $data Werte von Wp360_Seo_Toolkit_Head.
	 * @return string good, warn, bad.
	 */
	public static function status( array $data ) {
		if ( empty( $data['robots']['index'] ) ) {
			return 'bad';
		}
		$title = (string) ( $data['title'] ?? '' );
		if ( '' === trim( (string) ( $data['description'] ?? '' ) ) || '' === $title || mb_strlen( $title ) > self::TITLE_CHARS ) {
			return 'warn';
		}

		return 'good';
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	/** @return array<string, string> Grund fuer noindex => Text. */
	public static function reasons() {
		return array(
			'blog_private'  => __( '“Discourage search engines” is on (Settings → Reading)', '360-orbit-seo-toolkit' ),
			'staging_guard' => __( 'Staging Guard protects this website', '360-orbit-seo-toolkit' ),
			'not_public'    => __( 'Not published', '360-orbit-seo-toolkit' ),
			'password'      => __( 'Password protected', '360-orbit-seo-toolkit' ),
			'search'        => __( 'Search results are always noindex', '360-orbit-seo-toolkit' ),
			'not_found'     => __( 'Page not found (404)', '360-orbit-seo-toolkit' ),
			'field'         => __( 'Set on this content (“Keep out of search results”)', '360-orbit-seo-toolkit' ),
			'rule'          => __( 'Rule for this content type or archive (“Titles & Meta”)', '360-orbit-seo-toolkit' ),
			'empty_term'    => __( 'Term without posts', '360-orbit-seo-toolkit' ),
		);
	}

	/** @return bool Menue zeigen. */
	private static function applies() {
		return ! is_admin() && is_admin_bar_showing() && current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) && did_action( 'wp' ) && ! is_feed() && ! is_robots();
	}

	/** Kleine Ampel neben „SEO“. */
	public static function style() {
		if ( ! self::applies() ) {
			return;
		}
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar .wp360-st-dot{display:inline-block;width:10px;height:10px;margin-right:6px;border-radius:50%;vertical-align:middle;background:#8c8f94}'
			. '#wpadminbar .wp360-st-dot.is-good{background:#00a32a}#wpadminbar .wp360-st-dot.is-warn{background:#dba617}#wpadminbar .wp360-st-dot.is-bad{background:#d63638}'
			. '#wpadminbar #wp-admin-bar-wp360-st-seo .ab-submenu{min-width:340px}'
			. '#wpadminbar #wp-admin-bar-wp360-st-seo .ab-submenu .ab-item{height:auto;min-height:26px;padding-top:2px;padding-bottom:2px;line-height:22px;white-space:normal;max-width:420px;overflow-wrap:anywhere}'
		);
	}

	/** @param WP_Admin_Bar $bar Admin-Leiste. */
	public static function menu( $bar ) {
		if ( ! self::applies() ) {
			return;
		}
		$data   = Wp360_Seo_Toolkit_Head::current();
		$status = self::status( $data );
		$labels = array(
			'good' => __( 'SEO: looks good', '360-orbit-seo-toolkit' ),
			'warn' => __( 'SEO: needs attention', '360-orbit-seo-toolkit' ),
			'bad'  => __( 'SEO: not indexable', '360-orbit-seo-toolkit' ),
		);

		$bar->add_node(
			array(
				'id'    => self::NODE,
				'title' => '<span class="wp360-st-dot is-' . esc_attr( $status ) . '" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'SEO', '360-orbit-seo-toolkit' ) . '</span><span class="screen-reader-text"> ' . esc_html( $labels[ $status ] ) . '</span>',
				'href'  => false,
				'meta'  => array( 'title' => $labels[ $status ] ),
			)
		);

		$title = (string) $data['title'];
		self::item(
			$bar,
			'title',
			'' !== $title
				/* translators: 1: SEO title, 2: number of characters */
				? sprintf( __( 'Title: %1$s (%2$d characters)', '360-orbit-seo-toolkit' ), $title, mb_strlen( $title ) )
				: __( 'Title: set by the theme', '360-orbit-seo-toolkit' )
		);
		self::item( $bar, 'description', '' !== trim( (string) $data['description'] ) ? __( 'Description: present', '360-orbit-seo-toolkit' ) : __( 'Description: missing', '360-orbit-seo-toolkit' ) );

		$reasons = self::reasons();
		$reason  = (string) $data['robots']['reason'];
		self::item(
			$bar,
			'index',
			! empty( $data['robots']['index'] )
				? __( 'Indexable: yes', '360-orbit-seo-toolkit' )
				/* translators: %s: reason why the page is kept out of search results */
				: sprintf( __( 'Indexable: no – %s', '360-orbit-seo-toolkit' ), $reasons[ $reason ] ?? $reason )
		);
		self::item(
			$bar,
			'canonical',
			'' !== (string) $data['canonical']
				/* translators: %s: canonical URL */
				? sprintf( __( 'Canonical: %s', '360-orbit-seo-toolkit' ), $data['canonical'] )
				: __( 'Canonical: none (noindex)', '360-orbit-seo-toolkit' )
		);

		$edit = self::edit_link();
		if ( '' !== $edit ) {
			self::item( $bar, 'edit', __( 'Edit SEO', '360-orbit-seo-toolkit' ), $edit );
		}
		$url = self::page_url( $data );
		if ( '' !== $url ) {
			self::item( $bar, 'rich-results', __( 'Rich Results Test', '360-orbit-seo-toolkit' ), 'https://search.google.com/test/rich-results?url=' . rawurlencode( $url ), true );
			self::item( $bar, 'site', __( 'View in Google (site:)', '360-orbit-seo-toolkit' ), 'https://www.google.com/search?q=' . rawurlencode( 'site:' . preg_replace( '#^https?://#', '', $url ) ), true );
		}
	}

	/**
	 * @param WP_Admin_Bar $bar      Admin-Leiste.
	 * @param string       $id       Kennung.
	 * @param string       $text     Text (wird escaped).
	 * @param string       $href     Link.
	 * @param bool         $external In neuem Tab.
	 */
	private static function item( $bar, $id, $text, $href = '', $external = false ) {
		$bar->add_node(
			array(
				'parent' => self::NODE,
				'id'     => self::NODE . '-' . $id,
				'title'  => esc_html( $text ),
				'href'   => '' !== $href ? $href : false,
				'meta'   => $external ? array(
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				) : array(),
			)
		);
	}

	/** @return string Wo die SEO-Werte der aktuellen Seite bearbeitet werden. */
	private static function edit_link() {
		$object = get_queried_object();
		if ( $object instanceof WP_Post && current_user_can( 'edit_post', $object->ID ) ) {
			return (string) get_edit_post_link( $object->ID, 'raw' );
		}
		if ( $object instanceof WP_Term && current_user_can( 'edit_term', $object->term_id ) ) {
			return (string) get_edit_term_link( $object->term_id, $object->taxonomy );
		}
		if ( $object instanceof WP_User && current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) && current_user_can( 'edit_user', $object->ID ) ) {
			return get_edit_user_link( $object->ID ) . '#wp360-st-profile';
		}
		if ( current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			return Wp360_Seo_Toolkit_Plugin::tab_url( 'meta' );
		}

		return '';
	}

	/**
	 * @param array $data Werte.
	 * @return string Adresse der Seite fuer externe Werkzeuge (Canonical, sonst og:url).
	 */
	private static function page_url( array $data ) {
		if ( '' !== (string) $data['canonical'] ) {
			return (string) $data['canonical'];
		}
		foreach ( (array) $data['og'] as $pair ) {
			if ( 'og:url' === $pair[0] ) {
				return (string) $pair[1];
			}
		}

		return '';
	}
}
