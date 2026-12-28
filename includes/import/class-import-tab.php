<?php

/**
 * Reiter „Import“ (SPEC-seo-toolkit-import.md, Abschnitt 4): gefundene
 * Quellen mit Zaehlung, Bereiche, „vorhandene Werte ueberschreiben“,
 * Probelauf und Import in Paketen per fetch, Fortsetzen, Bericht mit CSV,
 * Rueckgaengig fuer den letzten Import.
 *
 * Jeder Schritt prueft das Recht `wp360_st_manage` und die Nonce.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Import_Tab {

	const AJAX = 'wp360_st_import';

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'import', 'import', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 70 );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'handle_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
		Wp360_Seo_Toolkit_Import_Report::init();
	}

	public static function enqueue() {
		if ( ! wp_script_is( 'wp360-st-admin', 'enqueued' ) || 'import' !== Wp360_Seo_Toolkit_Admin::current_tab() ) {
			return;
		}
		wp_enqueue_script( 'wp360-st-import', WP360_ST_URL . 'assets/import.js', array(), WP360_ST_VERSION, true );
		wp_localize_script(
			'wp360-st-import',
			'wp360StImport',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX,
				'nonce'   => wp_create_nonce( Wp360_Seo_Toolkit_Import::NONCE ),
				'strings' => array(
					'running'     => __( 'Working …', '360-orbit-seo-toolkit' ),
					'dryDone'     => __( 'Dry run finished. Nothing has been changed yet.', '360-orbit-seo-toolkit' ),
					'importDone'  => __( 'Import finished.', '360-orbit-seo-toolkit' ),
					'undoDone'    => __( 'The last import has been undone.', '360-orbit-seo-toolkit' ),
					'failed'      => __( 'The step failed. Please reload the page; an interrupted import can be continued.', '360-orbit-seo-toolkit' ),
					'confirmUndo' => __( 'Undo the last import? All values it took over are reset, and the redirects it created are removed.', '360-orbit-seo-toolkit' ),
				),
			)
		);
	}

	public static function handle_ajax() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( Wp360_Seo_Toolkit_Import::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'start' === $op ) {
			$areas  = isset( $_POST['areas'] ) && is_array( $_POST['areas'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['areas'] ) ) : array();
			$result = Wp360_Seo_Toolkit_Import::start(
				isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '',
				array(
					'dry'       => ! empty( $_POST['dry'] ),
					'overwrite' => ! empty( $_POST['overwrite'] ),
					'areas'     => $areas,
				)
			);
		} elseif ( 'step' === $op ) {
			$result = Wp360_Seo_Toolkit_Import::step();
		} elseif ( 'undo' === $op ) {
			$result = Wp360_Seo_Toolkit_Import::undo_step();
			if ( ! is_wp_error( $result ) ) {
				wp_send_json_success( $result );
			}
		} else {
			$result = new WP_Error( 'op', __( 'Unknown step.', '360-orbit-seo-toolkit' ) );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'done'     => (bool) $result['done'],
				'dry'      => (bool) $result['dry'],
				'progress' => Wp360_Seo_Toolkit_Import::progress( $result ),
				'report'   => $result['done'] ? self::report_html( $result ) : '',
			)
		);
	}

	/**
	 * Bericht als HTML.
	 *
	 * @param array $state Zustand.
	 * @return string
	 */
	public static function report_html( array $state ) {
		$counts   = Wp360_Seo_Toolkit_Import_Log::counts( $state['id'] );
		$areas    = Wp360_Seo_Toolkit_Import_Report::area_labels();
		$statuses = Wp360_Seo_Toolkit_Import_Report::status_labels( ! empty( $state['dry'] ) );
		ob_start();
		?>
		<h3><?php echo esc_html( ! empty( $state['dry'] ) ? __( 'Result of the dry run', '360-orbit-seo-toolkit' ) : __( 'Result of the import', '360-orbit-seo-toolkit' ) ); ?></h3>
		<p class="description"><?php esc_html_e( 'Numbers count fields (title, description, robots …), not posts.', '360-orbit-seo-toolkit' ); ?></p>
		<div class="wp360-st-table-scroll">
		<table class="widefat striped wp360-st-import-report">
			<thead><tr><th scope="col"><?php esc_html_e( 'Area', '360-orbit-seo-toolkit' ); ?></th>
			<?php foreach ( $statuses as $label ) : ?>
				<th scope="col"><?php echo esc_html( $label ); ?></th>
			<?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( (array) $state['areas'] as $area ) : ?>
				<tr><th scope="row"><?php echo esc_html( $areas[ $area ] ?? $area ); ?></th>
				<?php foreach ( array_keys( $statuses ) as $status ) : ?>
					<td><?php echo esc_html( number_format_i18n( (int) ( $counts[ $area ][ $status ] ?? 0 ) ) ); ?></td>
				<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<p><a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => Wp360_Seo_Toolkit_Import_Report::CSV_ACTION, 'run' => $state['id'] ), admin_url( 'admin-post.php' ) ), Wp360_Seo_Toolkit_Import_Report::CSV_ACTION ) ); ?>"><?php esc_html_e( 'Download report (CSV)', '360-orbit-seo-toolkit' ); ?></a></p>
		<?php if ( empty( $state['dry'] ) ) : ?>
			<div class="wp360-st-hint">
				<p><strong><?php esc_html_e( 'Next steps', '360-orbit-seo-toolkit' ); ?></strong></p>
				<ol>
					<?php /* translators: %s: name of the SEO plugin */ ?>
					<li><?php echo esc_html( sprintf( __( 'Deactivate %s. SEO Toolkit does not do this for you. While it is active, SEO Toolkit outputs nothing on the website.', '360-orbit-seo-toolkit' ), $state['name'] ) ); ?></li>
					<li><?php esc_html_e( 'Then run the self-test on the overview page.', '360-orbit-seo-toolkit' ); ?> <a href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'overview' ) ); ?>"><?php esc_html_e( 'Open the overview', '360-orbit-seo-toolkit' ); ?></a></li>
				</ol>
			</div>
		<?php endif; ?>
		<?php

		return (string) ob_get_clean();
	}

	public static function render() {
		// Protokoll nach 30 Tagen loeschen, auch wenn kein neuer Import mehr startet.
		if ( Wp360_Seo_Toolkit_Import_Log::ensure() ) {
			Wp360_Seo_Toolkit_Import_Log::cleanup();
		}
		$detected = Wp360_Seo_Toolkit_Import::detected();
		$suggest  = Wp360_Seo_Toolkit_Import::suggest( $detected );
		$state    = Wp360_Seo_Toolkit_Import::state();
		$last     = Wp360_Seo_Toolkit_Import::last();
		$areas    = Wp360_Seo_Toolkit_Import_Report::area_labels();
		?>
		<div class="wp360-st-import" data-wp360-st-import>
			<h2><?php esc_html_e( 'Switch from another SEO plugin', '360-orbit-seo-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'Takes over titles, descriptions, canonicals, robots, social data, focus keywords, primary categories, redirects and the basic settings. The data of the other plugin is only read, never changed or deleted.', '360-orbit-seo-toolkit' ); ?></p>

			<?php if ( $state && empty( $state['done'] ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php /* translators: %s: name of the SEO plugin */ ?>
					<?php echo esc_html( sprintf( ! empty( $state['dry'] ) ? __( 'A dry run for %s was interrupted.', '360-orbit-seo-toolkit' ) : __( 'An import from %s was interrupted.', '360-orbit-seo-toolkit' ), $state['name'] ) ); ?>
					<button type="button" class="button" data-wp360-st-import-resume data-dry="<?php echo ! empty( $state['dry'] ) ? '1' : '0'; ?>"><?php esc_html_e( 'Continue', '360-orbit-seo-toolkit' ); ?></button>
					<?php if ( empty( $state['dry'] ) ) : ?>
						<br><?php esc_html_e( 'Until it is continued or undone (below), no new import can be started.', '360-orbit-seo-toolkit' ); ?>
					<?php endif; ?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! $detected ) : ?>
				<p><strong><?php esc_html_e( 'No data from another SEO plugin found (Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO, Redirection).', '360-orbit-seo-toolkit' ); ?></strong></p>
			<?php else : ?>
				<form data-wp360-st-import-form>
					<fieldset>
						<legend><h3><?php esc_html_e( 'Source', '360-orbit-seo-toolkit' ); ?></h3></legend>
						<p class="description"><?php esc_html_e( 'Data is found even when the plugin is deactivated or deleted. One source per run.', '360-orbit-seo-toolkit' ); ?></p>
						<div class="wp360-st-table-scroll">
						<table class="widefat striped">
							<thead><tr>
								<th scope="col"><?php esc_html_e( 'Plugin', '360-orbit-seo-toolkit' ); ?></th>
								<?php foreach ( $areas as $label ) : ?>
									<th scope="col"><?php echo esc_html( $label ); ?></th>
								<?php endforeach; ?>
							</tr></thead>
							<tbody>
							<?php foreach ( $detected as $slug => $entry ) : ?>
								<tr>
									<th scope="row"><label><input type="radio" name="source" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $slug, $suggest ); ?>> <?php echo esc_html( $entry['name'] ); ?></label>
										<?php echo $entry['active'] ? ' <span class="wp360-st-pill">' . esc_html__( 'active', '360-orbit-seo-toolkit' ) . '</span>' : ''; ?></th>
									<?php foreach ( array_keys( $areas ) as $area ) : ?>
										<td><?php echo 'settings' === $area ? esc_html( $entry['counts'][ $area ] ? __( 'yes', '360-orbit-seo-toolkit' ) : '–' ) : esc_html( number_format_i18n( (int) $entry['counts'][ $area ] ) ); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						</div>
					</fieldset>

					<fieldset>
						<legend><h3><?php esc_html_e( 'What should be taken over?', '360-orbit-seo-toolkit' ); ?></h3></legend>
						<div class="wp360-st-choices">
							<?php foreach ( $areas as $area => $label ) : ?>
								<label><input type="checkbox" name="areas[]" value="<?php echo esc_attr( $area ); ?>" checked> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</div>
						<p><label><input type="checkbox" name="overwrite" value="1"> <?php esc_html_e( 'Overwrite existing values', '360-orbit-seo-toolkit' ); ?></label></p>
						<p class="description"><?php esc_html_e( 'Without this, fields that already have a value in SEO Toolkit stay as they are and are listed as skipped.', '360-orbit-seo-toolkit' ); ?></p>
						<p class="description"><?php esc_html_e( 'Redirects with patterns or regular expressions are taken over and stay active; invalid expressions and rules beyond 200 active pattern rules are taken over switched off.', '360-orbit-seo-toolkit' ); ?></p>
					</fieldset>

					<p class="wp360-st-import-actions">
						<button type="submit" class="button button-primary" data-dry="1"><?php esc_html_e( 'Start dry run', '360-orbit-seo-toolkit' ); ?></button>
						<button type="submit" class="button" data-dry="0" disabled data-wp360-st-import-run><?php esc_html_e( 'Import now', '360-orbit-seo-toolkit' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'The dry run calculates everything and changes nothing. “Import now” becomes available after a dry run with the same choices.', '360-orbit-seo-toolkit' ); ?></p>
				</form>
			<?php endif; ?>

			<div class="wp360-st-import-progress" data-wp360-st-import-progress hidden>
				<progress max="100" value="0"></progress>
				<span data-wp360-st-import-status role="status" aria-live="polite"></span>
			</div>
			<div data-wp360-st-import-report><?php echo $state && ! empty( $state['done'] ) ? self::report_html( $state ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- report_html() escaped. ?></div>

			<?php if ( $last && empty( $last['undone'] ) ) : ?>
				<h3><?php esc_html_e( 'Undo', '360-orbit-seo-toolkit' ); ?></h3>
				<p>
					<?php if ( ! empty( $last['running'] ) ) : ?>
						<?php /* translators: 1: name of the SEO plugin, 2: date and time */ ?>
						<?php echo esc_html( sprintf( __( 'Interrupted import from %1$s, started on %2$s. What it has taken over so far can be undone.', '360-orbit-seo-toolkit' ), $last['name'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['finished'] ) ) ); ?>
					<?php else : ?>
						<?php /* translators: 1: name of the SEO plugin, 2: date and time */ ?>
						<?php echo esc_html( sprintf( __( 'Last import from %1$s on %2$s. It can be undone for 30 days.', '360-orbit-seo-toolkit' ), $last['name'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['finished'] ) ) ); ?>
					<?php endif; ?>
				</p>
				<p><button type="button" class="button" data-wp360-st-import-undo><?php esc_html_e( 'Undo last import', '360-orbit-seo-toolkit' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Resets every value the import took over and removes the redirects it created, unless you have edited them since. The data of the other plugin stays untouched.', '360-orbit-seo-toolkit' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
