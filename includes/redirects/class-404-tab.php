<?php

/**
 * Reiter „404“ (SPEC-seo-toolkit-redirects.md, Abschnitt 8): Liste mit
 * Zaehler, zuletzt gesehen, Verweis-Host, Bot; Aktionen „Weiterleiten“
 * (Formular im Reiter „Weiterleitungen“ vorbefuellt; der Eintrag verschwindet,
 * sobald die Regel gespeichert ist), „Ignorieren“, „Loeschen“, „Alle
 * loeschen“; Schalter Monitor und „Angriffsversuche ausblenden“.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_404_Tab {

	const NONCE = 'wp360_st_404';

	public static function init() {
		// Beschriftung erst beim Anzeigen uebersetzen (Admin::label()); hier ist es fuer Uebersetzungen zu frueh.
		Wp360_Seo_Toolkit_Admin::register_tab( '404', '404', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 45 );
		add_action( 'admin_init', array( __CLASS__, 'handle' ) );
	}

	/** @return string Adresse des Reiters. */
	private static function url( array $args = array() ) {
		return add_query_arg( $args, Wp360_Seo_Toolkit_Plugin::tab_url( '404' ) );
	}

	/** Zeilen-, Massen- und „Alle loeschen“-Aktionen. */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce wird unten geprueft.
		$row = isset( $_GET['wp360_st_404'] ) ? sanitize_key( wp_unslash( $_GET['wp360_st_404'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird unten geprueft.
		$bulk = isset( $_POST['wp360_st_404_bulk'] );
		if ( '' === $row && ! $bulk ) {
			return;
		}
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), 403 );
		}
		check_admin_referer( self::NONCE );
		if ( $bulk ) {
			$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '-1';
			if ( '-1' === $action && isset( $_POST['action2'] ) ) {
				$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
			}
			$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		} else {
			$action = $row;
			$ids    = isset( $_GET['id'] ) ? array( absint( $_GET['id'] ) ) : array();
		}
		switch ( $action ) {
			case 'ignore':
				Wp360_Seo_Toolkit_404_Monitor::set_ignored( $ids, true );
				break;
			case 'unignore':
				Wp360_Seo_Toolkit_404_Monitor::set_ignored( $ids, false );
				break;
			case 'delete':
				Wp360_Seo_Toolkit_404_Monitor::delete( $ids );
				break;
			case 'clear':
				Wp360_Seo_Toolkit_404_Monitor::clear();
				break;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render() {
		require_once __DIR__ . '/class-list-table-404.php';
		Wp360_Seo_Toolkit_404_Monitor::ensure();
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'redirects' );
		$table    = new Wp360_Seo_Toolkit_List_Table_404();
		$table->prepare_items();
		?>
		<?php if ( ! Wp360_Seo_Toolkit_Redirects::active() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The 404 monitor records nothing at the moment (another SEO plugin, WP360_ST_DISABLE or WP360_ST_DISABLE_REDIRECTS).', '360-orbit-seo-toolkit' ); ?></p></div>
		<?php endif; ?>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( '404 monitor', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description">
				<?php
				/* translators: %d: maximum number of entries */
				echo esc_html( sprintf( __( 'Addresses on this website that led nowhere. Only the path is stored (without ?query), the host of the referring page and whether it was a bot; never IP addresses or the full browser identification. At most %d entries; older entries with few hits make room.', '360-orbit-seo-toolkit' ), Wp360_Seo_Toolkit_404_Monitor::limit() ) );
				?>
			</p>
			<?php $table->views(); ?>
			<form id="wp360-st-404-filter" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( Wp360_Seo_Toolkit_Plugin::PAGE_SLUG ); ?>">
				<input type="hidden" name="tab" value="404">
				<?php $table->search_box( __( 'Search addresses', '360-orbit-seo-toolkit' ), 'wp360-st-404' ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<input type="hidden" name="wp360_st_404_bulk" value="1">
				<?php wp_nonce_field( self::NONCE ); ?>
				<?php $table->display(); ?>
			</form>
			<p><a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( self::url( array( 'wp360_st_404' => 'clear' ) ), self::NONCE ) ); ?>"><?php esc_html_e( 'Delete all entries', '360-orbit-seo-toolkit' ); ?></a></p>
		</div>

		<form class="wp360-st-box" data-wp360-st-form data-section="redirects">
			<h2><?php esc_html_e( 'Settings', '360-orbit-seo-toolkit' ); ?></h2>
			<fieldset>
				<input type="hidden" name="values[monitor]" value="0">
				<label><input type="checkbox" name="values[monitor]" value="1" <?php checked( ! empty( $settings['monitor'] ) ); ?>> <?php esc_html_e( 'Record page not found errors', '360-orbit-seo-toolkit' ); ?></label><br>
				<input type="hidden" name="values[hide_probes]" value="0">
				<label><input type="checkbox" name="values[hide_probes]" value="1" <?php checked( ! empty( $settings['hide_probes'] ) ); ?>> <?php esc_html_e( 'Hide attack attempts (requests for /.env, /.git/, backup files, phpMyAdmin and the like)', '360-orbit-seo-toolkit' ); ?></label>
			</fieldset>
			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>
		<?php
	}
}
