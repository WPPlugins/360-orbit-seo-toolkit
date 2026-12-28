<?php

/**
 * Liste des 404-Monitors (WP_List_Table): Suche, Ansicht ohne/mit ignorierten
 * und Bots, Massenaktionen Ignorieren/Loeschen, Zeilenaktionen
 * Weiterleiten, Ignorieren, Loeschen. Nur im Backend geladen (404_Tab::render()).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Wp360_Seo_Toolkit_List_Table_404 extends WP_List_Table {

	const PER_PAGE = 50;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
	}

	/** @return array<string, string> */
	public function get_columns() {
		return array(
			'cb'        => '<input type="checkbox">',
			'path'      => __( 'Address', '360-orbit-seo-toolkit' ),
			'hits'      => __( 'Hits', '360-orbit-seo-toolkit' ),
			'last_seen' => __( 'Last seen', '360-orbit-seo-toolkit' ),
			'referrer'  => __( 'Referred by', '360-orbit-seo-toolkit' ),
			'bot'       => __( 'Bot', '360-orbit-seo-toolkit' ),
		);
	}

	/** @return array<string, array> */
	protected function get_sortable_columns() {
		return array(
			'hits'      => array( 'hits', true ),
			'last_seen' => array( 'last_seen', true ),
		);
	}

	/** @return array<string, string> */
	protected function get_bulk_actions() {
		return array(
			'ignore'   => __( 'Ignore', '360-orbit-seo-toolkit' ),
			'unignore' => __( 'Show again', '360-orbit-seo-toolkit' ),
			'delete'   => __( 'Delete', '360-orbit-seo-toolkit' ),
		);
	}

	/** @return array<string, string> Ansichten. */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$views = array(
			''        => __( 'Visitors', '360-orbit-seo-toolkit' ),
			'bots'    => __( 'Bots', '360-orbit-seo-toolkit' ),
			'ignored' => __( 'Ignored', '360-orbit-seo-toolkit' ),
		);
		$out   = array();
		foreach ( $views as $key => $label ) {
			$out[ '' === $key ? 'all' : $key ] = '<a href="' . esc_url( add_query_arg( 'view', $key, Wp360_Seo_Toolkit_Plugin::tab_url( '404' ) ) ) . '"' . ( $view === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}

		return $out;
	}

	public function prepare_items() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Suche und Ansicht, nur Anzeige.
		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$search  = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		$sort    = isset( $_GET['orderby'] ) && 'hits' === $_GET['orderby'] ? 'hits' : 'last_seen';
		$asc     = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) );
		// phpcs:enable
		$ignored = 'ignored' === $view ? 1 : 0;
		$bot     = $ignored ? -1 : ( 'bots' === $view ? 1 : 0 );
		// Leere Filter schaltet die Abfrage selbst ab ('' bzw. -1).
		$args  = array( Wp360_Seo_Toolkit_404_Monitor::table(), $ignored, $bot, $bot, $search, '%' . $wpdb->esc_like( $search ) . '%' );
		$range = array( $sort, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- eigene Tabelle; Werte als Array.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ignored = %d AND ( %d = -1 OR is_bot = %d ) AND ( %s = '' OR path LIKE %s )", $args ) );
		if ( $asc ) {
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ignored = %d AND ( %d = -1 OR is_bot = %d ) AND ( %s = '' OR path LIKE %s ) ORDER BY %i ASC, id DESC LIMIT %d OFFSET %d", array_merge( $args, $range ) ), ARRAY_A );
		} else {
			$this->items = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ignored = %d AND ( %d = -1 OR is_bot = %d ) AND ( %s = '' OR path LIKE %s ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, $range ) ), ARRAY_A );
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

	public function no_items() {
		esc_html_e( 'No page not found errors recorded.', '360-orbit-seo-toolkit' );
	}

	/**
	 * @param array $item Eintrag.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) (int) $item['id'] ) . '">';
	}

	/**
	 * @param array $item Eintrag.
	 * @return string
	 */
	protected function column_path( $item ) {
		$base    = Wp360_Seo_Toolkit_Plugin::tab_url( '404' );
		$toggle  = empty( $item['ignored'] ) ? 'ignore' : 'unignore';
		$actions = array(
			'redirect' => '<a href="' . esc_url( add_query_arg( 'source', rawurlencode( (string) $item['path'] ), Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' ) ) ) . '">' . esc_html__( 'Redirect', '360-orbit-seo-toolkit' ) . '</a>',
			$toggle    => '<a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'wp360_st_404' => $toggle, 'id' => (int) $item['id'] ), $base ), Wp360_Seo_Toolkit_404_Tab::NONCE ) ) . '">' . esc_html( 'ignore' === $toggle ? __( 'Ignore', '360-orbit-seo-toolkit' ) : __( 'Show again', '360-orbit-seo-toolkit' ) ) . '</a>',
			'delete'   => '<a class="submitdelete" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'wp360_st_404' => 'delete', 'id' => (int) $item['id'] ), $base ), Wp360_Seo_Toolkit_404_Tab::NONCE ) ) . '">' . esc_html__( 'Delete', '360-orbit-seo-toolkit' ) . '</a>',
		);

		return '<code>' . esc_html( (string) $item['path'] ) . '</code>' . $this->row_actions( $actions );
	}

	/**
	 * @param array  $item   Eintrag.
	 * @param string $column Spalte.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'hits':
				return esc_html( number_format_i18n( (int) $item['hits'] ) );
			case 'last_seen':
				return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $item['last_seen'] . ' UTC' ) ) );
			case 'referrer':
				return '' !== (string) $item['referrer_host'] ? esc_html( (string) $item['referrer_host'] ) : '–';
			case 'bot':
				return ! empty( $item['is_bot'] ) ? esc_html__( 'Yes', '360-orbit-seo-toolkit' ) : '–';
		}

		return '';
	}
}
