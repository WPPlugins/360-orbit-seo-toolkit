<?php

/**
 * Statuspruefungen der Uebersicht (SPEC-seo-toolkit-core.md, Abschnitt 8) und
 * der Selbsttest-Knopf. Dieselben Pruefungen in Kurzform zeigt der Kasten in
 * der Orbit-Uebersicht (Wp360_Seo_Toolkit_Orbit_Panel) und `wp seo-toolkit status`.
 *
 * evaluate() ist reine Logik: Fakten rein, Pruefpunkte (Kennung, Stufe,
 * Daten) raus. Texte vergibt text() erst bei der Ausgabe.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Overview {

	/** Merker: Einrichtungsassistent abgeschlossen (setzt der Assistent). */
	const WIZARD_OPTION = 'wp360_st_wizard_done';

	const SELF_TEST_ACTION = 'wp360_st_self_test';

	/** Reihenfolge der Stufen fuer die Anzeige. */
	const LEVELS = array(
		'error' => 0,
		'warn'  => 1,
		'info'  => 2,
		'ok'    => 3,
	);

	public static function init() {
		add_action( 'wp_ajax_' . self::SELF_TEST_ACTION, array( __CLASS__, 'handle_self_test' ) );
	}

	/**
	 * Pruefpunkte aus Fakten. Reine Logik.
	 *
	 * @param array $facts Siehe facts().
	 * @return array<int, array{id: string, level: string, data?: mixed}>
	 */
	public static function evaluate( array $facts ) {
		$facts = array_merge(
			array(
				'disabled'        => false,
				'blog_public'     => true,
				'staging_guard'   => false,
				'conflicts'       => array(),
				'self_test_time'  => 0,
				'duplicates'      => array(),
				'front_noindex'   => null,
				'no_title_tag'    => false,
				'permalinks'      => '/%postname%/',
				'speed_optimizer' => false,
				'extras'          => array(),
				'wizard_done'     => true,
				'real_files'      => array(),
			),
			$facts
		);
		$items = array();

		if ( $facts['disabled'] ) {
			$items[] = array(
				'id'    => 'disabled',
				'level' => 'warn',
			);
		}
		if ( $facts['staging_guard'] ) {
			$items[] = array(
				'id'    => 'staging_guard',
				'level' => 'info',
			);
		} elseif ( ! $facts['blog_public'] ) {
			$items[] = array(
				'id'    => 'blog_private',
				'level' => 'error',
			);
		}
		if ( $facts['conflicts'] ) {
			$items[] = array(
				'id'    => 'conflict',
				'level' => 'warn',
				'data'  => array_values( (array) $facts['conflicts'] ),
			);
		}
		if ( $facts['duplicates'] ) {
			$items[] = array(
				'id'    => 'duplicates',
				'level' => 'warn',
				'data'  => (array) $facts['duplicates'],
			);
		} elseif ( ! $facts['self_test_time'] ) {
			$items[] = array(
				'id'    => 'self_test_missing',
				'level' => 'info',
			);
		}
		if ( true === $facts['front_noindex'] && ! $facts['staging_guard'] && $facts['blog_public'] ) {
			$items[] = array(
				'id'    => 'front_noindex',
				'level' => 'error',
			);
		}
		if ( $facts['no_title_tag'] ) {
			$items[] = array(
				'id'    => 'no_title_tag',
				'level' => 'warn',
			);
		}
		if ( '' === (string) $facts['permalinks'] ) {
			$items[] = array(
				'id'    => 'plain_permalinks',
				'level' => 'warn',
			);
		}
		if ( ! $facts['speed_optimizer'] && $facts['extras'] ) {
			$items[] = array(
				'id'    => 'head_extras',
				'level' => 'info',
				'data'  => array_values( (array) $facts['extras'] ),
			);
		}
		foreach ( (array) $facts['real_files'] as $file ) {
			$items[] = array(
				'id'    => 'real_file',
				'level' => 'info',
				'data'  => (array) $file,
			);
		}
		if ( ! $facts['wizard_done'] ) {
			$items[] = array(
				'id'    => 'wizard',
				'level' => 'info',
			);
		}

		$problems = array_filter( $items, static fn ( $item ) => in_array( $item['level'], array( 'error', 'warn' ), true ) );
		if ( ! $problems ) {
			$items[] = array(
				'id'    => 'all_good',
				'level' => 'ok',
			);
		}

		usort( $items, static fn ( $a, $b ) => self::LEVELS[ $a['level'] ] <=> self::LEVELS[ $b['level'] ] );

		return $items;
	}

	/** @return array Fakten dieser Website. */
	public static function facts() {
		$last = Wp360_Seo_Toolkit_Self_Test::last();

		return array(
			'disabled'        => Wp360_Seo_Toolkit_Plugin::is_disabled(),
			'blog_public'     => '0' !== (string) get_option( 'blog_public', '1' ),
			'staging_guard'   => Wp360_Seo_Toolkit_Robots::staging_guard_active(),
			'conflicts'       => Wp360_Seo_Toolkit_Conflicts::found(),
			'self_test_time'  => $last ? (int) $last['time'] : 0,
			'duplicates'      => Wp360_Seo_Toolkit_Self_Test::duplicates( $last ),
			/**
			 * Waere die Startseite noindex? Das Modul `meta` beantwortet das.
			 *
			 * @param bool|null $noindex null = unbekannt.
			 */
			'front_noindex'   => apply_filters( 'wp360_st_front_noindex', null ),
			/**
			 * Meldet das Theme `title-tag` nicht an? Das Modul `meta` beantwortet das.
			 *
			 * @param bool $missing Standard false.
			 */
			'no_title_tag'    => (bool) apply_filters( 'wp360_st_no_title_tag', false ),
			'permalinks'      => (string) get_option( 'permalink_structure', '' ),
			'speed_optimizer' => defined( 'WP360_SO_VERSION' ),
			'extras'          => Wp360_Seo_Toolkit_Self_Test::extras( $last ),
			'wizard_done'     => (bool) get_option( self::WIZARD_OPTION ),
			/**
			 * Echte Dateien im Wurzelverzeichnis (robots.txt, llms.txt). Das Modul `sitemaps` beantwortet das.
			 *
			 * @param array<int, array{file: string, sitemap: string}> $files Standard leer.
			 */
			'real_files'      => (array) apply_filters( 'wp360_st_real_files', array() ),
		);
	}

	/** @return array<int, array{id: string, level: string, data?: mixed}> Pruefpunkte dieser Website. */
	public static function items() {
		return self::evaluate( self::facts() );
	}

	/**
	 * Text, Hinweis und Link eines Pruefpunkts.
	 *
	 * @param array $item Pruefpunkt.
	 * @return array{label: string, hint: string, link: string, link_text: string}
	 */
	public static function text( array $item ) {
		$data = $item['data'] ?? array();
		$out  = array(
			'label'     => '',
			'hint'      => '',
			'link'      => '',
			'link_text' => '',
		);
		switch ( $item['id'] ) {
			case 'disabled':
				$out['label'] = __( 'Output is switched off by WP360_ST_DISABLE in wp-config.php.', '360-orbit-seo-toolkit' );
				$out['hint']  = __( 'No meta tags, sitemaps, schema or redirects are output. The settings stay usable.', '360-orbit-seo-toolkit' );
				break;
			case 'staging_guard':
				$out['label'] = __( 'Staging Guard keeps search engines away from this copy. That is how it should be.', '360-orbit-seo-toolkit' );
				break;
			case 'blog_private':
				$out['label']     = __( 'WordPress asks search engines not to index this website.', '360-orbit-seo-toolkit' );
				$out['hint']      = __( 'The option “Discourage search engines from indexing this site” is switched on. Switch it off on the live website.', '360-orbit-seo-toolkit' );
				$out['link']      = admin_url( 'options-reading.php' );
				$out['link_text'] = __( 'Reading settings', '360-orbit-seo-toolkit' );
				break;
			case 'conflict':
				/* translators: %s: names of other SEO plugins */
				$out['label']     = sprintf( __( 'Another SEO plugin is active: %s. SEO Toolkit stays silent on the website.', '360-orbit-seo-toolkit' ), implode( ', ', (array) $data ) );
				$out['hint']      = __( 'Take over its data, then deactivate it.', '360-orbit-seo-toolkit' );
				$out['link']      = Wp360_Seo_Toolkit_Plugin::tab_url( 'import' );
				$out['link_text'] = __( 'Import', '360-orbit-seo-toolkit' );
				break;
			case 'duplicates':
				$names = self::element_names();
				$parts = array();
				foreach ( (array) $data as $url => $elements ) {
					$parts[] = $url . ': ' . implode( ', ', array_map( static fn ( $e ) => $names[ $e ] ?? $e, (array) $elements ) );
				}
				$out['label'] = __( 'The self-test found elements that are output more than once.', '360-orbit-seo-toolkit' );
				$out['hint']  = implode( ' · ', $parts ) . ' ' . __( 'Usually the theme or a page builder outputs them as well. Switch that off there.', '360-orbit-seo-toolkit' );
				break;
			case 'self_test_missing':
				$out['label'] = __( 'The self-test has not run yet.', '360-orbit-seo-toolkit' );
				$out['hint']  = __( 'It checks whether the theme or another plugin outputs titles or meta tags as well.', '360-orbit-seo-toolkit' );
				break;
			case 'front_noindex':
				$out['label'] = __( 'The front page is set to noindex.', '360-orbit-seo-toolkit' );
				$out['hint']  = __( 'Search engines will drop the front page. Check the settings of the front page.', '360-orbit-seo-toolkit' );
				break;
			case 'no_title_tag':
				$out['label'] = __( 'The theme does not let plugins set the page title.', '360-orbit-seo-toolkit' );
				$out['hint']  = __( 'It lacks add_theme_support( "title-tag" ), so the SEO title cannot appear in the browser tab or in search results. Ask the theme developer or use a current theme.', '360-orbit-seo-toolkit' );
				break;
			case 'plain_permalinks':
				$out['label']     = __( 'The website uses plain permalinks (?p=123).', '360-orbit-seo-toolkit' );
				$out['hint']      = __( 'Addresses with words are easier to read for people and search engines.', '360-orbit-seo-toolkit' );
				$out['link']      = admin_url( 'options-permalink.php' );
				$out['link_text'] = __( 'Permalink settings', '360-orbit-seo-toolkit' );
				break;
			case 'head_extras':
				$out['label'] = __( 'The <head> still contains entries that search engines do not need.', '360-orbit-seo-toolkit' );
				/* translators: %s: list of entries such as generator, rsd, shortlink */
				$out['hint'] = sprintf( __( 'Found: %s. The plugin 360 Orbit Speed Optimizer removes them.', '360-orbit-seo-toolkit' ), implode( ', ', (array) $data ) );
				break;
			case 'real_file':
				$file = (string) ( $data['file'] ?? '' );
				/* translators: %s: file name such as robots.txt */
				$out['label'] = sprintf( __( 'A real file %s lies in the root directory. The web server delivers it instead of the virtual one.', '360-orbit-seo-toolkit' ), $file );
				if ( 'robots.txt' === $file ) {
					/* translators: %s: sitemap address */
					$out['hint'] = sprintf( __( 'SEO Toolkit does not change it. Add the line “Sitemap: %s” to it by hand.', '360-orbit-seo-toolkit' ), (string) ( $data['sitemap'] ?? '' ) );
				} else {
					$out['hint'] = __( 'SEO Toolkit does not change it. Delete or rename it if SEO Toolkit should create the file.', '360-orbit-seo-toolkit' );
				}
				$out['link']      = Wp360_Seo_Toolkit_Plugin::tab_url( 'sitemaps' );
				$out['link_text'] = __( 'Sitemaps', '360-orbit-seo-toolkit' );
				break;
			case 'wizard':
				$out['label']     = __( 'The setup assistant has not been completed yet.', '360-orbit-seo-toolkit' );
				$out['link']      = Wp360_Seo_Toolkit_Plugin::tab_url( 'wizard' );
				$out['link_text'] = __( 'Start the assistant', '360-orbit-seo-toolkit' );
				break;
			case 'all_good':
				$out['label'] = __( 'No problems found.', '360-orbit-seo-toolkit' );
				break;
		}

		return $out;
	}

	/** @return array<string, string> Anzeigenamen der gezaehlten Elemente. */
	public static function element_names() {
		return array(
			'title'       => '<title>',
			'description' => 'meta description',
			'canonical'   => 'canonical',
			'og_title'    => 'og:title',
			'json_ld'     => 'JSON-LD',
		);
	}

	/**
	 * Pruefpunkte als Liste mit Symbolen (wie die Kaesten der Geschwister).
	 *
	 * @param array<int, array> $items Pruefpunkte.
	 */
	public static function render_items( array $items ) {
		$icons = array(
			'error' => array( 'dismiss', '#d63638' ),
			'warn'  => array( 'warning', '#dba617' ),
			'info'  => array( 'info-outline', '#72aee6' ),
			'ok'    => array( 'yes-alt', '#00a32a' ),
		);
		echo '<ul class="wp360-st-checks" style="margin:0 0 8px">';
		foreach ( $items as $item ) {
			$text = self::text( $item );
			echo '<li style="display:flex;gap:8px;align-items:flex-start;margin:6px 0">';
			echo '<span class="dashicons dashicons-' . esc_attr( $icons[ $item['level'] ][0] ) . '" style="color:' . esc_attr( $icons[ $item['level'] ][1] ) . ';flex-shrink:0" aria-hidden="true"></span><span>';
			echo '<span class="screen-reader-text">' . esc_html( self::level_text( $item['level'] ) ) . ': </span>' . esc_html( $text['label'] );
			if ( '' !== $text['hint'] ) {
				echo '<br><span class="description">' . esc_html( $text['hint'] ) . '</span>';
			}
			if ( '' !== $text['link'] ) {
				echo '<br><a href="' . esc_url( $text['link'] ) . '">' . esc_html( $text['link_text'] ) . '</a>';
			}
			echo '</span></li>';
		}
		echo '</ul>';
	}

	/**
	 * @param string $level Stufe.
	 * @return string
	 */
	private static function level_text( $level ) {
		$texts = array(
			'error' => __( 'Error', '360-orbit-seo-toolkit' ),
			'warn'  => __( 'Warning', '360-orbit-seo-toolkit' ),
			'info'  => __( 'Note', '360-orbit-seo-toolkit' ),
			'ok'    => __( 'OK', '360-orbit-seo-toolkit' ),
		);

		return $texts[ $level ] ?? $level;
	}

	/** Kasten „Status“ und Selbsttest fuer den Reiter „Uebersicht“. */
	public static function render() {
		$last = Wp360_Seo_Toolkit_Self_Test::last();
		?>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Status', '360-orbit-seo-toolkit' ); ?></h2>
			<?php self::render_items( self::items() ); ?>
		</div>
		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Self-test: duplicate output', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Loads the front page and the latest post like a search engine does and counts title, description, canonical, og:title and structured data.', '360-orbit-seo-toolkit' ); ?></p>
			<?php if ( $last ) : ?>
				<p>
					<?php
					/* translators: %s: date and time of the last self-test */
					echo esc_html( sprintf( __( 'Last run: %s', '360-orbit-seo-toolkit' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ) ) );
					?>
				</p>
				<table class="widefat striped wp360-st-self-test">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Page', '360-orbit-seo-toolkit' ); ?></th>
							<?php foreach ( self::element_names() as $name ) : ?>
								<th scope="col"><?php echo esc_html( $name ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( (array) $last['pages'] as $page ) : ?>
						<tr>
							<td><code><?php echo esc_html( wp_make_link_relative( (string) $page['url'] ) ?: '/' ); ?></code></td>
							<?php if ( isset( $page['error'] ) ) : ?>
								<td colspan="<?php echo esc_attr( (string) count( self::element_names() ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: error message */ __( 'Could not be loaded: %s', '360-orbit-seo-toolkit' ), $page['error'] ) ); ?></td>
							<?php else : ?>
								<?php foreach ( array_keys( self::element_names() ) as $id ) : ?>
									<?php $n = (int) ( $page['counts'][ $id ] ?? 0 ); ?>
									<td<?php echo $n > 1 ? ' style="color:#b32d2e;font-weight:600"' : ''; ?>><?php echo esc_html( (string) $n ); ?></td>
								<?php endforeach; ?>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p class="submit">
				<button type="button" class="button button-primary" data-wp360-st-self-test><?php esc_html_e( 'Check now', '360-orbit-seo-toolkit' ); ?></button>
				<span class="wp360-st-status" data-wp360-st-status role="status" aria-live="polite"></span>
			</p>
		</div>
		<?php
	}

	public static function handle_self_test() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( Wp360_Seo_Toolkit_Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		Wp360_Seo_Toolkit_Self_Test::run();
		wp_send_json_success( array( 'message' => __( 'Done.', '360-orbit-seo-toolkit' ) ) );
	}
}
