<?php

/**
 * REST-Feld `wp360_seo` fuer headless (SPEC-seo-toolkit-meta.md, Abschnitt 2):
 * fertig berechnete Werte an Beitraegen und Begriffen als JSON und als HTML
 * fuer den `<head>`.
 *
 * Nur bei Inhalten, die oeffentlich erscheinen (veroeffentlicht, ohne
 * Passwort); sonst nur fuer Benutzer, die den Beitrag bearbeiten duerfen.
 * Haengt an Wp360_Seo_Toolkit_Plugin::may_output( 'meta' ): Laeuft ein
 * anderes SEO-Plugin, liefert dieses die Werte.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Rest {

	const FIELD = 'wp360_seo';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/* ---------------------------------------------------------------- */
	/* Reine Logik                                                       */
	/* ---------------------------------------------------------------- */

	/**
	 * Robots-Anweisungen wie im Tag `meta name="robots"` (index/follow ergaenzt, zusammengefuehrt).
	 *
	 * @param array $decision Ergebnis von Wp360_Seo_Toolkit_Robots::decide().
	 * @return string z. B. "index, follow, max-image-preview:large".
	 */
	public static function robots_content( array $decision ) {
		$robots = (array) ( $decision['directives'] ?? array() );
		if ( ! empty( $decision['index'] ) ) {
			$robots = array( 'index' => true ) + $robots;
		}
		if ( empty( $robots['nofollow'] ) ) {
			$robots['follow'] = true;
		}
		$parts = array();
		foreach ( Wp360_Seo_Toolkit_Robots::merge( $robots ) as $key => $value ) {
			$parts[] = true === $value ? $key : $key . ':' . $value;
		}

		return implode( ', ', $parts );
	}

	/**
	 * Feldwert aus den Werten von Wp360_Seo_Toolkit_Head (ohne HTML).
	 *
	 * @param array $data Ergebnis von Head::for_object().
	 * @return array
	 */
	public static function value( array $data ) {
		$og = array();
		foreach ( (array) $data['og'] as $pair ) {
			// article:tag kann mehrfach vorkommen.
			if ( isset( $og[ $pair[0] ] ) ) {
				$og[ $pair[0] ] = array_merge( (array) $og[ $pair[0] ], array( $pair[1] ) );
			} else {
				$og[ $pair[0] ] = $pair[1];
			}
		}
		$x = array();
		foreach ( (array) $data['x'] as $pair ) {
			$x[ $pair[0] ] = $pair[1];
		}

		return array(
			'title'       => (string) $data['title'],
			'description' => (string) $data['description'],
			'canonical'   => (string) $data['canonical'],
			'robots'      => array(
				'index'   => (bool) $data['robots']['index'],
				'reason'  => (string) $data['robots']['reason'],
				'content' => self::robots_content( $data['robots'] ),
			),
			'og'          => $og,
			'x'           => $x,
		);
	}

	/* ---------------------------------------------------------------- */
	/* WordPress                                                         */
	/* ---------------------------------------------------------------- */

	public static function register() {
		$args = array(
			'get_callback' => array( __CLASS__, 'get' ),
			'schema'       => array(
				'description' => __( 'SEO values of this object as rendered by 360 Orbit SEO Toolkit (title, description, canonical, robots, Open Graph, X) and the ready-made HTML for the head.', '360-orbit-seo-toolkit' ),
				'type'        => array( 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
		foreach ( get_post_types(
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		) as $post_type ) {
			register_rest_field( $post_type, self::FIELD, $args );
		}
		foreach ( get_taxonomies(
			array(
				'public'       => true,
				'show_in_rest' => true,
			)
		) as $taxonomy ) {
			register_rest_field( $taxonomy, self::FIELD, $args );
		}
	}

	/**
	 * @param array $item Antwortdaten (mit `id`).
	 * @param string $field Feldname.
	 * @param WP_REST_Request $request Anfrage.
	 * @param string $object_type Inhaltstyp oder Taxonomie.
	 * @return array|null
	 */
	public static function get( $item, $field = '', $request = null, $object_type = '' ) {
		$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id <= 0 ) {
			return null;
		}
		if ( taxonomy_exists( (string) $object_type ) ) {
			$object = get_term( $id, (string) $object_type );
		} else {
			$object = get_post( $id );
			if ( $object instanceof WP_Post && ! self::visible( $object ) ) {
				return null;
			}
		}
		if ( ! $object instanceof WP_Post && ! $object instanceof WP_Term ) {
			return null;
		}
		$data = Wp360_Seo_Toolkit_Head::for_object( $object );
		if ( null === $data ) {
			return null;
		}
		$value         = self::value( $data );
		$value['head'] = self::head_html( $data );

		return $value;
	}

	/**
	 * Oeffentlich sichtbar oder vom aktuellen Benutzer bearbeitbar.
	 *
	 * @param WP_Post $post Beitrag.
	 * @return bool
	 */
	private static function visible( WP_Post $post ) {
		if ( 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type ) ) {
			return true;
		}

		return current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * HTML fuer den `<head>`: Titel, Robots und die Tags von Wp360_Seo_Toolkit_Head.
	 *
	 * @param array $data Werte.
	 * @return string
	 */
	private static function head_html( array $data ) {
		$html = '' !== (string) $data['title'] ? '<title>' . esc_html( $data['title'] ) . "</title>\n" : '';
		$html .= '<meta name="robots" content="' . esc_attr( self::robots_content( $data['robots'] ) ) . "\" />\n";

		return $html . Wp360_Seo_Toolkit_Head::render( Wp360_Seo_Toolkit_Head::tags( $data ) );
	}
}
