<?php

/**
 * Liste der Weiterleitungen (WP_List_Table): Suche in Quelle, Ziel und Notiz,
 * Filter nach Status, Herkunft und an/aus, Massenaktionen an/aus/loeschen,
 * Zeilenaktionen Bearbeiten (fuellt das Formular oben) und Loeschen.
 * Nur im Backend geladen (Redirects_Tab::render()).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Wp360_Seo_Toolkit_List_Table_Redirects extends WP_List_Table {

	const PER_PAGE = 50;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'redirect',
				'plural'   => 'redirects',
				'ajax'     => false,
			)
		);
	}

	/** @return array<string, string> */
	public function get_columns() {
		$columns = array(
			'cb'       => '<input type="checkbox">',
			'source'   => __( 'Old address', '360-orbit-seo-toolkit' ),
			'target'   => __( 'Target', '360-orbit-seo-toolkit' ),
			'code'     => __( 'Type', '360-orbit-seo-toolkit' ),
			'hits'     => __( 'Hits', '360-orbit-seo-toolkit' ),
			'last_hit' => __( 'Last used', '360-orbit-seo-toolkit' ),
			'origin'   => __( 'Origin', '360-orbit-seo-toolkit' ),
		);

		return $columns;
	}

	/** @return array<string, array> */
	protected function get_sortable_columns() {
		return array(
			'source'   => array( 'source', false ),
			'hits'     => array( 'hits', true ),
			'last_hit' => array( 'last_hit', true ),
		);
	}

	/** @return array<string, string> */
	protected function get_bulk_actions() {
		return array(
			'enable'  => __( 'Activate', '360-orbit-seo-toolkit' ),
			'disable' => __( 'Deactivate', '360-orbit-seo-toolkit' ),
			'delete'  => __( 'Delete', '360-orbit-seo-toolkit' ),
		);
	}

	/** @return array<string, string> Herkunft => Bezeichnung. */
	public static function origins() {
		return array(
			'manual' => __( 'By hand', '360-orbit-seo-toolkit' ),
			'slug'   => __( 'Address change', '360-orbit-seo-toolkit' ),
			'404'    => __( '404 monitor', '360-orbit-seo-toolkit' ),
			'import' => __( 'Import', '360-orbit-seo-toolkit' ),
			'trash'  => __( 'Deleted content', '360-orbit-seo-toolkit' ),
		);
	}

	/** @param string $which top oder bottom. */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filter, nur Anzeige.
		$code   = isset( $_GET['code'] ) ? absint( $_GET['code'] ) : 0;
		$origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
		$state  = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable
		$links = array();
		foreach ( array(
			''    => __( 'All', '360-orbit-seo-toolkit' ),
			'on'  => __( 'Active', '360-orbit-seo-toolkit' ),
			'off' => __( 'Inactive', '360-orbit-seo-toolkit' ),
		) as $value => $label ) {
			$links[] = '<a href="' . esc_url( add_query_arg( array( 'state' => $value ), Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' ) ) ) . '"' . ( $state === $value ? ' aria-current="page" style="font-weight:600"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '<div class="alignleft actions">' . implode( ' | ', $links ) . ' &nbsp; '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Teile escaped.
		$filters = array(
			'code'   => array( '' => __( 'All types', '360-orbit-seo-toolkit' ) ) + array_combine( array_map( 'strval', Wp360_Seo_Toolkit_Redirect_Matcher::CODES ), array_map( 'strval', Wp360_Seo_Toolkit_Redirect_Matcher::CODES ) ),
			'origin' => array( '' => __( 'All origins', '360-orbit-seo-toolkit' ) ) + self::origins(),
		);
		foreach ( $filters as $name => $options ) {
			$current = 'code' === $name ? ( $code ? (string) $code : '' ) : $origin;
			echo '<label class="screen-reader-text" for="wp360-st-filter-' . esc_attr( $name ) . '">' . esc_html( reset( $options ) ) . '</label>';
			echo '<select id="wp360-st-filter-' . esc_attr( $name ) . '" form="wp360-st-redirect-filter" name="' . esc_attr( $name ) . '">';
			foreach ( $options as $value => $label ) {
				echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		}
		echo '<button type="submit" form="wp360-st-redirect-filter" class="button">' . esc_html__( 'Filter', '360-orbit-seo-toolkit' ) . '</button></div>';
	}

	public function prepare_items() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Suche und Filter, nur Anzeige.
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		$code   = isset( $_GET['code'] ) ? absint( $_GET['code'] ) : 0;
		$origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
		$origin = in_array( $origin, Wp360_Seo_Toolkit_Redirect_Store::ORIGINS, true ) ? $origin : '';
		$state  = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$state  = 'on' === $state ? 1 : ( 'off' === $state ? 0 : -1 );
		$sort   = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$sort   = in_array( $sort, array( 'source', 'hits', 'last_hit' ), true ) ? $sort : 'id';
		$asc    = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) );
		// phpcs:enable
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		// Leere Filter schaltet die Abfrage selbst ab ('' bzw. 0 bzw. -1).
		$args  = array( Wp360_Seo_Toolkit_Redirect_Store::table(), $search, $like, $like, $like, $code, $code, $origin, $origin, $state, $state );
		$range = array( $sort, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- eigene Tabelle; Werte als Array.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %d = 0 OR status_code = %d ) AND ( %s = '' OR origin = %s ) AND ( %d = -1 OR enabled = %d )", $args ) );
		if ( $asc ) {
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %d = 0 OR status_code = %d ) AND ( %s = '' OR origin = %s ) AND ( %d = -1 OR enabled = %d ) ORDER BY %i ASC, id DESC LIMIT %d OFFSET %d", array_merge( $args, $range ) ), ARRAY_A );
		} else {
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR source LIKE %s OR target LIKE %s OR note LIKE %s ) AND ( %d = 0 OR status_code = %d ) AND ( %s = '' OR origin = %s ) AND ( %d = -1 OR enabled = %d ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, $range ) ), ARRAY_A );
		}
		// phpcs:enable
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/** Leere Liste. */
	public function no_items() {
		esc_html_e( 'No redirects yet.', '360-orbit-seo-toolkit' );
	}

	/**
	 * @param array $item Regel.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) (int) $item['id'] ) . '">';
	}

	/**
	 * @param array $item Regel.
	 * @return string
	 */
	protected function column_source( $item ) {
		$base    = Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' );
		$actions = array(
			'edit'   => '<a href="' . esc_url( add_query_arg( 'edit', (int) $item['id'], $base ) ) . '">' . esc_html__( 'Edit', '360-orbit-seo-toolkit' ) . '</a>',
			'test'   => '<a href="' . esc_url( add_query_arg( 'test', rawurlencode( (string) $item['source'] ), $base ) ) . '">' . esc_html__( 'Test', '360-orbit-seo-toolkit' ) . '</a>',
			'delete' => '<a href="' . esc_url( wp_nonce_url( add_query_arg( 'wp360_st_delete', (int) $item['id'], $base ), 'wp360_st_redirect_delete_' . (int) $item['id'] ) ) . '" class="submitdelete">' . esc_html__( 'Delete', '360-orbit-seo-toolkit' ) . '</a>',
		);
		$label = '<code>' . esc_html( (string) $item['source'] ) . '</code>';
		if ( 'prefix' === $item['match_type'] ) {
			$label .= ' <span class="wp360-st-pill wp360-st-pill-info">' . esc_html__( 'and below', '360-orbit-seo-toolkit' ) . '</span>';
		} elseif ( 'regex' === $item['match_type'] ) {
			$label .= ' <span class="wp360-st-pill wp360-st-pill-info">' . esc_html__( 'Regular expression', '360-orbit-seo-toolkit' ) . '</span>';
		}
		if ( isset( Wp360_Seo_Toolkit_Redirect_Pattern_Rules::failed()[ (int) $item['id'] ] ) ) {
			$label .= ' <span class="wp360-st-pill wp360-st-pill-error" data-wp360-st-failed>' . esc_html__( 'Stopped: too slow or faulty', '360-orbit-seo-toolkit' ) . '</span>';
		}
		if ( empty( $item['enabled'] ) ) {
			$label .= ' <span class="wp360-st-pill wp360-st-pill-off">' . esc_html__( 'Inactive', '360-orbit-seo-toolkit' ) . '</span>';
		}
		if ( '' !== (string) $item['note'] ) {
			$label .= '<br><span class="description">' . esc_html( (string) $item['note'] ) . '</span>';
		}

		return $label . $this->row_actions( $actions );
	}

	/**
	 * @param array  $item   Regel.
	 * @param string $column Spalte.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'target':
				return esc_html( Wp360_Seo_Toolkit_Redirects_Tab::target_label( $item ) );
			case 'code':
				return esc_html( (string) (int) $item['status_code'] );
			case 'hits':
				return esc_html( number_format_i18n( (int) $item['hits'] ) );
			case 'last_hit':
				return $item['last_hit'] ? esc_html( wp_date( get_option( 'date_format' ), (int) strtotime( $item['last_hit'] . ' UTC' ) ) ) : '–';
			case 'origin':
				return esc_html( self::origins()[ $item['origin'] ] ?? (string) $item['origin'] );
		}

		return '';
	}
}
