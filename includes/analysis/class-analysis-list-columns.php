<?php

/**
 * Spalten SEO, Lesbarkeit und Indexierung in den Beitragslisten
 * (SPEC-seo-toolkit-analysis.md, Abschnitt 2).
 *
 * - Nur fuer Benutzer mit „SEO-Felder bearbeiten“ und Inhaltstypen mit Analyse;
 *   abschaltbar (`analysis.columns`).
 * - In der Liste nur Ampeln (Text als Tooltip und fuer Screenreader), keine Zahl (Entscheidung 7 der Spec).
 * - Sortieren nach Punkten; Beitraege ohne Analyse bleiben in der Liste
 *   (benannte Meta-Klausel mit EXISTS oder NOT EXISTS).
 * - Filter: „Handlungsbedarf“ (eine Ampel rot) und „Nicht analysiert“.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analysis_List_Columns {

	/** Spalte => Meta-Schluessel der Punkte (leer = nicht sortierbar). */
	const COLUMNS = array(
		'wp360_st_seo'         => Wp360_Seo_Toolkit_Analysis::SEO_SCORE,
		'wp360_st_readability' => Wp360_Seo_Toolkit_Analysis::READ_SCORE,
		'wp360_st_index'       => '',
	);

	/** Name des Filters in der Adresse. */
	const FILTER = 'wp360_st_analysis';

	public static function init() {
		add_action( 'load-edit.php', array( __CLASS__, 'load' ) );
	}

	/** Haken nur auf der Beitragsliste eines passenden Inhaltstyps. */
	public static function load() {
		$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( ! Wp360_Seo_Toolkit_Settings::get( 'analysis', 'columns' ) || ! current_user_can( Wp360_Seo_Toolkit_Roles::EDIT_META ) || ! in_array( $type, Wp360_Seo_Toolkit_Analysis::post_types(), true ) ) {
			return;
		}
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'cell' ), 10, 2 );
		add_filter( "manage_edit-{$type}_sortable_columns", array( __CLASS__, 'sortable' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_select' ), 20 );
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'style' ) );
	}

	/**
	 * @param array $columns Spalten.
	 * @return array
	 */
	public static function columns( $columns ) {
		$new = array(
			'wp360_st_seo'         => __( 'SEO', '360-orbit-seo-toolkit' ),
			'wp360_st_readability' => __( 'Readability', '360-orbit-seo-toolkit' ),
			'wp360_st_index'       => __( 'Indexing', '360-orbit-seo-toolkit' ),
		);
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$out += $new;
			}
			$out[ $key ] = $label;
		}

		return $out + $new;
	}

	/**
	 * @param array $columns Sortierbare Spalten.
	 * @return array
	 */
	public static function sortable( $columns ) {
		$columns['wp360_st_seo']         = array( 'wp360_st_seo', true );
		$columns['wp360_st_readability'] = array( 'wp360_st_readability', true );

		return $columns;
	}

	/**
	 * Text zu einer Ampel. Reine Logik bis auf die Uebersetzung.
	 *
	 * @param string $light green, yellow, red oder leer.
	 * @return string
	 */
	public static function label( $light ) {
		switch ( $light ) {
			case 'green':
				return __( 'Good', '360-orbit-seo-toolkit' );
			case 'yellow':
				return __( 'Can be improved', '360-orbit-seo-toolkit' );
			case 'red':
				return __( 'Needs action', '360-orbit-seo-toolkit' );
		}

		return __( 'Not analysed', '360-orbit-seo-toolkit' );
	}

	/**
	 * @param string $light Ampel.
	 * @param string $text  Text.
	 * @return string HTML.
	 */
	private static function badge( $light, $text ) {
		$light = in_array( $light, array( 'green', 'yellow', 'red' ), true ) ? $light : 'none';

		// Nur die Ampel; der Text steht als Tooltip und fuer Screenreader daneben (Spec: in Listen nur Ampeln).
		return '<span class="wp360-st-light wp360-st-light--' . esc_attr( $light ) . '" title="' . esc_attr( $text ) . '"><span class="wp360-st-light__dot" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $text ) . '</span></span>';
	}

	/**
	 * @param string $column  Spalte.
	 * @param int    $post_id Beitrag.
	 */
	public static function cell( $column, $post_id ) {
		$prefix = Wp360_Seo_Toolkit_Fields::PREFIX;
		switch ( $column ) {
			case 'wp360_st_seo':
				$light = (string) get_post_meta( $post_id, $prefix . Wp360_Seo_Toolkit_Analysis::SEO_LIGHT, true );
				echo self::badge( $light, self::label( $light ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapt.
				break;
			case 'wp360_st_readability':
				$light = (string) get_post_meta( $post_id, $prefix . Wp360_Seo_Toolkit_Analysis::READ_LIGHT, true );
				$seo   = (string) get_post_meta( $post_id, $prefix . Wp360_Seo_Toolkit_Analysis::SEO_LIGHT, true );
				// Analysiert, aber ohne Lesbarkeit (andere Sprache oder kein Text).
				$text = '' === $light && '' !== $seo ? __( 'Not available', '360-orbit-seo-toolkit' ) : self::label( $light );
				echo self::badge( $light, $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapt.
				break;
			case 'wp360_st_index':
				$post = get_post( $post_id );
				if ( ! $post instanceof WP_Post ) {
					break;
				}
				$state = Wp360_Seo_Toolkit_Analysis::index_state( $post );
				if ( $state['index'] ) {
					echo esc_html__( 'Index', '360-orbit-seo-toolkit' );
				} else {
					echo esc_html( 'rule' === $state['reason'] ? __( 'noindex (content type)', '360-orbit-seo-toolkit' ) : __( 'noindex', '360-orbit-seo-toolkit' ) );
				}
				break;
		}
	}

	/** @param string $post_type Inhaltstyp der Liste. */
	public static function filter_select( $post_type = '' ) {
		$current = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Filter.
		$options = array(
			''       => __( 'All analysis results', '360-orbit-seo-toolkit' ),
			'action' => __( 'Needs action', '360-orbit-seo-toolkit' ),
			'none'   => __( 'Not analysed', '360-orbit-seo-toolkit' ),
		);
		echo '<label class="screen-reader-text" for="' . esc_attr( self::FILTER ) . '">' . esc_html__( 'Filter by analysis', '360-orbit-seo-toolkit' ) . '</label>';
		echo '<select name="' . esc_attr( self::FILTER ) . '" id="' . esc_attr( self::FILTER ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Meta-Abfrage fuer Filter und Sortierung. Reine Logik.
	 *
	 * @param string $filter  action, none oder leer.
	 * @param string $orderby Spalte oder leer.
	 * @return array Leeres Array = nichts zu tun.
	 */
	public static function meta_query( $filter, $orderby ) {
		$prefix = Wp360_Seo_Toolkit_Fields::PREFIX;
		$query  = array();
		if ( 'action' === $filter ) {
			$query[] = array(
				'relation' => 'OR',
				array(
					'key'   => $prefix . Wp360_Seo_Toolkit_Analysis::SEO_LIGHT,
					'value' => 'red',
				),
				array(
					'key'   => $prefix . Wp360_Seo_Toolkit_Analysis::READ_LIGHT,
					'value' => 'red',
				),
			);
		} elseif ( 'none' === $filter ) {
			$query[] = array(
				'key'     => $prefix . Wp360_Seo_Toolkit_Analysis::SEO_LIGHT,
				'compare' => 'NOT EXISTS',
			);
		}
		if ( isset( self::COLUMNS[ $orderby ] ) && '' !== self::COLUMNS[ $orderby ] ) {
			$key     = $prefix . self::COLUMNS[ $orderby ];
			$query[] = array(
				'relation'         => 'OR',
				'wp360_st_sort'    => array(
					'key'     => $key,
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				'wp360_st_missing' => array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
			);
		}
		if ( count( $query ) > 1 ) {
			$query['relation'] = 'AND';
		}

		return $query;
	}

	/** @param WP_Query $query Abfrage. */
	public static function query( $query ) {
		if ( ! $query->is_main_query() ) {
			return;
		}
		$filter  = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Filter.
		$orderby = (string) $query->get( 'orderby' );
		$meta    = self::meta_query( $filter, $orderby );
		if ( ! $meta ) {
			return;
		}
		$existing = $query->get( 'meta_query' );
		$query->set( 'meta_query', is_array( $existing ) && $existing ? array( 'relation' => 'AND', $existing, $meta ) : $meta );
		if ( isset( self::COLUMNS[ $orderby ] ) && '' !== self::COLUMNS[ $orderby ] ) {
			$query->set(
				'orderby',
				array(
					'wp360_st_sort' => 'desc' === strtolower( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC',
					'date'          => 'DESC',
				)
			);
		}
	}

	/** @param string $hook Seite. */
	public static function style( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		wp_register_style( 'wp360-st-list', false, array(), WP360_ST_VERSION );
		wp_enqueue_style( 'wp360-st-list' );
		wp_add_inline_style(
			'wp360-st-list',
			'.column-wp360_st_seo,.column-wp360_st_readability{width:6.5em}.column-wp360_st_index{width:6.5em}'
			. '.wp360-st-light{display:inline-flex;align-items:center;gap:6px}'
			. '.wp360-st-light__dot{width:10px;height:10px;border-radius:50%;flex:none;background:#c3c4c7}'
			. '.wp360-st-light--green .wp360-st-light__dot{background:#00a32a}'
			. '.wp360-st-light--yellow .wp360-st-light__dot{background:#dba617}'
			. '.wp360-st-light--red .wp360-st-light__dot{background:#d63638}'
			. '.wp360-st-light--none .wp360-st-light__dot{background:transparent;border:2px solid #c3c4c7;box-sizing:border-box}'
			. '@media screen and (max-width:782px){.wp360-st-light .screen-reader-text{position:static;width:auto;height:auto;clip-path:none;margin:0;overflow:visible}}'
		);
	}
}
