<?php

/**
 * Reiter „Sitemaps“ (SPEC-seo-toolkit-sitemaps.md, Abschnitt 9): XML-Sitemap
 * (Schalter je Inhaltstyp, Taxonomie, Autoren, Bilder, Groesse, Links mit
 * Anzahl), robots.txt (Textfeld mit Pruefung, KI-Crawler, Vorschau),
 * llms.txt (an/aus, Einleitung, Inhaltstypen, Vorschau), HTML-Sitemap.
 * IndexNow (an/aus, Schluessel, neu erzeugen, Protokoll).
 *
 * Gespeichert wird ueber eine eigene Aktion; die Antwort bringt Pruefung und
 * Vorschauen neu mit (`replace`, admin.js tauscht die Bereiche aus).
 * merge() ist reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemaps_Settings_Tab {

	const ACTION = 'wp360_st_save_sitemaps';

	/** Schalter-Listen (Slug => an), werden ganz ersetzt. */
	const LISTS = array( 'post_types', 'taxonomies', 'ai_crawlers', 'llms_post_types' );

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'sitemaps', 'sitemaps', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 20 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Formular in die gespeicherten Werte uebernehmen. Gesendete Listen ersetzen
	 * die gespeicherten, Schalter kommen als '0'/'1'. Reine Logik.
	 *
	 * @param array $current Gespeicherte Werte.
	 * @param array $input   Formular.
	 * @return array
	 */
	public static function merge( array $current, array $input ) {
		foreach ( self::LISTS as $list ) {
			if ( isset( $input[ $list ] ) && is_array( $input[ $list ] ) ) {
				$current[ $list ] = array();
				foreach ( $input[ $list ] as $slug => $on ) {
					$current[ $list ][ (string) $slug ] = '1' === (string) $on;
				}
			}
		}
		foreach ( array( 'authors', 'images', 'llms', 'indexnow' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$current[ $key ] = '1' === (string) $input[ $key ];
			}
		}
		foreach ( array( 'max_entries', 'robots_lines', 'llms_intro' ) as $key ) {
			if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
				$current[ $key ] = (string) $input[ $key ];
			}
		}
		// Schluessel beim Einschalten erzeugen oder auf Knopfdruck neu.
		if ( ! empty( $current['indexnow'] ) && ( empty( $current['indexnow_key'] ) || ! empty( $input['indexnow_new_key'] ) ) ) {
			$current['indexnow_key'] = Wp360_Seo_Toolkit_Indexnow::new_key();
		}

		return $current;
	}

	public static function handle_save() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		if ( ! check_ajax_referer( Wp360_Seo_Toolkit_Ajax::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it and try again.', '360-orbit-seo-toolkit' ) ), 403 );
		}
		$raw = Wp360_Seo_Toolkit_Settings::clean_input( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ? wp_unslash( $_POST['values'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		Wp360_Seo_Toolkit_Settings::save( 'sitemaps', self::merge( (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps' ), $raw ) );

		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', '360-orbit-seo-toolkit' ),
				'replace' => array(
					'robots-issues'  => self::issues_html( (string) Wp360_Seo_Toolkit_Settings::get( 'sitemaps', 'robots_lines' ) ),
					'robots-preview' => esc_html( Wp360_Seo_Toolkit_Robots_Txt::preview() ),
					'llms-preview'   => esc_html( self::llms_preview() ),
					'indexnow-key'   => self::key_html(),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Bausteine                                                        */
	/* ---------------------------------------------------------------- */

	/**
	 * @param string $text Eigene Zeilen.
	 * @return string HTML der Pruefung (leer ohne Befund).
	 */
	public static function issues_html( $text ) {
		$messages = array(
			/* translators: 1: line number, 2: content of the line */
			'unknown'     => __( 'Line %1$d is not a known instruction and is left out: %2$s', '360-orbit-seo-toolkit' ),
			/* translators: 1: line number, 2: content of the line */
			'no_agent'    => __( 'Line %1$d has no “User-agent” line above it: %2$s', '360-orbit-seo-toolkit' ),
			/* translators: 1: line number, 2: content of the line */
			'block_all'   => __( 'Line %1$d blocks the whole website for all search engines: %2$s', '360-orbit-seo-toolkit' ),
			/* translators: 1: line number, 2: content of the line */
			'crawl_delay' => __( 'Line %1$d needs a number of seconds: %2$s', '360-orbit-seo-toolkit' ),
		);
		$issues   = Wp360_Seo_Toolkit_Robots_Txt::check( $text )['issues'];
		if ( ! $issues ) {
			return '';
		}
		$html = '';
		foreach ( $issues as $issue ) {
			$class = 'block_all' === $issue['code'] ? 'notice-error' : 'notice-warning';
			$html .= '<div class="notice ' . $class . ' inline"><p>' . esc_html( sprintf( $messages[ $issue['code'] ], $issue['line'], $issue['text'] ) ) . '</p></div>';
		}

		return $html;
	}

	/** @return string Schluessel mit Link auf die Datei oder Hinweis. */
	private static function key_html() {
		if ( ! Wp360_Seo_Toolkit_Indexnow::enabled() || '' === Wp360_Seo_Toolkit_Indexnow::key() ) {
			return esc_html__( 'A key is created when you switch IndexNow on.', '360-orbit-seo-toolkit' );
		}

		return '<code>' . esc_html( Wp360_Seo_Toolkit_Indexnow::key() ) . '</code> <a href="' . esc_url( Wp360_Seo_Toolkit_Indexnow::key_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open key file', '360-orbit-seo-toolkit' ) . '</a>';
	}

	/** @return string llms.txt wie ausgeliefert (ohne Zwischenspeicher). */
	private static function llms_preview() {
		if ( ! Wp360_Seo_Toolkit_Llms_Txt::enabled() ) {
			return __( 'llms.txt is switched off.', '360-orbit-seo-toolkit' );
		}

		return Wp360_Seo_Toolkit_Llms_Txt::format( Wp360_Seo_Toolkit_Llms_Txt::document() );
	}

	/**
	 * @param string $name  Feldname unter values[].
	 * @param bool   $on    Zustand.
	 * @param string $label Beschriftung.
	 */
	private static function switch_field( $name, $on, $label ) {
		echo '<input type="hidden" name="values' . esc_attr( $name ) . '" value="0">';
		echo '<label><input type="checkbox" name="values' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	/**
	 * @param string $file Dateiname.
	 * @param string $path Pfad.
	 * @param string $hint Hinweis.
	 */
	private static function real_file_notice( $file, $path, $hint ) {
		$content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lokale Datei im Wurzelverzeichnis.
		echo '<div class="notice notice-info inline"><p>';
		/* translators: %s: file name such as robots.txt */
		echo esc_html( sprintf( __( 'There is a real file %s in the root directory of the website. The web server delivers it instead of the virtual one, so the settings here have no effect.', '360-orbit-seo-toolkit' ), $file ) ) . ' ' . esc_html( $hint );
		echo '</p><pre class="wp360-st-pre">' . esc_html( mb_substr( $content, 0, 5000 ) ) . '</pre></div>';
	}

	/* ---------------------------------------------------------------- */
	/* Ausgabe                                                          */
	/* ---------------------------------------------------------------- */

	public static function render() {
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'sitemaps' );
		$types    = get_post_types( array( 'public' => true ), 'objects' );
		$taxes    = get_taxonomies( array( 'public' => true ), 'objects' );
		$output   = Wp360_Seo_Toolkit_Plugin::may_output( 'sitemaps' );
		$robots   = Wp360_Seo_Toolkit_Robots_Txt::real_file( 'robots.txt' );
		$llms     = Wp360_Seo_Toolkit_Robots_Txt::real_file( 'llms.txt' );
		$parts    = $output && ! Wp360_Seo_Toolkit_Sitemaps::site_noindex() ? Wp360_Seo_Toolkit_Sitemaps::parts() : array();
		$names    = array();
		foreach ( $types as $slug => $object ) {
			$names[ $slug ] = $object->labels->name;
		}
		foreach ( $taxes as $slug => $object ) {
			$names[ $slug ] = $object->labels->name;
		}
		$names['author'] = __( 'Authors', '360-orbit-seo-toolkit' );
		unset( $types['attachment'] );
		?>
		<form class="wp360-st-box wp360-st-sitemaps" data-wp360-st-form data-action="<?php echo esc_attr( self::ACTION ); ?>" data-section="sitemaps">
			<?php if ( ! $output ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'SEO Toolkit outputs nothing on the website at the moment (another SEO plugin or WP360_ST_DISABLE). Sitemaps, robots.txt and llms.txt stay as they are without it.', '360-orbit-seo-toolkit' ); ?></p></div>
			<?php elseif ( Wp360_Seo_Toolkit_Sitemaps::site_noindex() ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Search engines are kept away from this website (WordPress setting or Staging Guard). The sitemap index stays empty and llms.txt is not delivered.', '360-orbit-seo-toolkit' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'XML sitemap', '360-orbit-seo-toolkit' ); ?></h2>
			<p>
				<?php esc_html_e( 'Address for Google Search Console and Bing Webmaster Tools:', '360-orbit-seo-toolkit' ); ?>
				<a href="<?php echo esc_url( Wp360_Seo_Toolkit_Sitemaps::index_url() ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( Wp360_Seo_Toolkit_Sitemaps::index_url() ); ?></code></a>
			</p>
			<p class="description"><?php esc_html_e( 'It contains only pages that may appear in search results: no noindex, no drafts, no password, no canonical pointing elsewhere and nothing excluded with “Exclude from sitemap”.', '360-orbit-seo-toolkit' ); ?></p>
			<?php if ( $parts ) : ?>
				<table class="widefat striped wp360-st-parts">
					<thead><tr><th scope="col"><?php esc_html_e( 'Sitemap', '360-orbit-seo-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Entries', '360-orbit-seo-toolkit' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $parts as $part ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $part['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( ( $names[ $part['name'] ] ?? $part['name'] ) . ( $part['page'] > 1 ? ' ' . $part['page'] : '' ) ); ?></a></td>
							<td><?php echo null === $part['count'] ? '–' : esc_html( number_format_i18n( $part['count'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Content types', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php foreach ( $types as $slug => $object ) : ?>
							<?php self::switch_field( '[post_types][' . $slug . ']', false !== ( $settings['post_types'][ $slug ] ?? true ), $object->labels->name ); ?>
							<?php if ( Wp360_Seo_Toolkit_Robots::post_type_noindex( $slug ) ) : ?>
								<span class="description"><?php esc_html_e( '(noindex in “Titles & meta”, not in the sitemap)', '360-orbit-seo-toolkit' ); ?></span>
							<?php endif; ?>
							<br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Taxonomies', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php foreach ( $taxes as $slug => $object ) : ?>
							<?php self::switch_field( '[taxonomies][' . $slug . ']', false !== ( $settings['taxonomies'][ $slug ] ?? true ), $object->labels->name ); ?>
							<?php if ( Wp360_Seo_Toolkit_Robots::taxonomy_noindex( $slug ) ) : ?>
								<span class="description"><?php esc_html_e( '(noindex in “Titles & meta”, not in the sitemap)', '360-orbit-seo-toolkit' ); ?></span>
							<?php endif; ?>
							<br>
						<?php endforeach; ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'More', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php self::switch_field( '[authors]', ! empty( $settings['authors'] ), __( 'Authors (only with an indexable author archive)', '360-orbit-seo-toolkit' ) ); ?><br>
						<?php self::switch_field( '[images]', ! empty( $settings['images'] ), __( 'Images (featured image and images in the content)', '360-orbit-seo-toolkit' ) ); ?>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-max-entries"><?php esc_html_e( 'Entries per sitemap', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="wp360-st-max-entries" name="values[max_entries]" min="100" max="10000" step="100" value="<?php echo esc_attr( (string) (int) $settings['max_entries'] ); ?>">
						<p class="description"><?php esc_html_e( 'Between 100 and 10,000. More entries are spread over further sitemaps (post-sitemap2.xml and so on).', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<h2>robots.txt</h2>
			<?php
			if ( $robots ) {
				/* translators: %s: sitemap address */
				self::real_file_notice( 'robots.txt', $robots, sprintf( __( 'Add the line “Sitemap: %s” to it by hand.', '360-orbit-seo-toolkit' ), Wp360_Seo_Toolkit_Sitemaps::index_url() ) );
			}
			?>
			<p class="description"><?php esc_html_e( 'SEO Toolkit adds the sitemap and your own lines to the robots.txt of WordPress. The lines of WordPress and the block of Staging Guard stay. The file is never written to disk.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-robots-lines"><?php esc_html_e( 'Own lines', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<textarea class="large-text code" rows="6" id="wp360-st-robots-lines" name="values[robots_lines]" placeholder="User-agent: *&#10;Disallow: /intern/"><?php echo esc_textarea( (string) $settings['robots_lines'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Allowed: User-agent, Allow, Disallow, Crawl-delay, Sitemap and comments with #. Other lines are left out.', '360-orbit-seo-toolkit' ); ?></p>
						<div data-wp360-st-replace="robots-issues"><?php echo self::issues_html( (string) $settings['robots_lines'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in issues_html() escaped. ?></div>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Block AI crawlers', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php foreach ( Wp360_Seo_Toolkit_Robots_Txt::AI_CRAWLERS as $bot ) : ?>
							<?php self::switch_field( '[ai_crawlers][' . $bot . ']', ! empty( $settings['ai_crawlers'][ $bot ] ), $bot ); ?><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'A block in robots.txt is a request, not an enforcement: well-behaved crawlers follow it. Google-Extended only concerns Gemini and AI training, not the normal Google search.', '360-orbit-seo-toolkit' ); ?></p>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Result', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<pre class="wp360-st-pre" data-wp360-st-replace="robots-preview"><?php echo esc_html( Wp360_Seo_Toolkit_Robots_Txt::preview() ); ?></pre>
						<a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open robots.txt', '360-orbit-seo-toolkit' ); ?></a>
					</td>
				</tr>
			</table>

			<h2>llms.txt</h2>
			<?php
			if ( $llms ) {
				self::real_file_notice( 'llms.txt', $llms, __( 'Delete or rename it if SEO Toolkit should create the file.', '360-orbit-seo-toolkit' ) );
			}
			?>
			<p class="description"><?php esc_html_e( 'A short overview of the website in Markdown for AI assistants, following the proposal at llmstxt.org: front page, top-level pages and the latest posts, each with its description. Only indexable pages.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'llms.txt', '360-orbit-seo-toolkit' ); ?></th>
					<td><?php self::switch_field( '[llms]', ! empty( $settings['llms'] ), __( 'Deliver llms.txt', '360-orbit-seo-toolkit' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-llms-intro"><?php esc_html_e( 'Introduction', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<textarea class="large-text" rows="4" id="wp360-st-llms-intro" name="values[llms_intro]"><?php echo esc_textarea( (string) $settings['llms_intro'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Optional. Appears after the description of the website, for example what you offer and for whom.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<?php
				$extra = array_diff_key( $types, array_flip( array( 'post', 'page' ) ) );
				if ( $extra ) :
					?>
				<tr>
					<th scope="row"><?php esc_html_e( 'More content types', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php foreach ( $extra as $slug => $object ) : ?>
							<?php self::switch_field( '[llms_post_types][' . $slug . ']', ! empty( $settings['llms_post_types'][ $slug ] ), $object->labels->name ); ?><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'The latest 20 entries of each type you select.', '360-orbit-seo-toolkit' ); ?></p>
					</fieldset></td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Result', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<pre class="wp360-st-pre" data-wp360-st-replace="llms-preview"><?php echo esc_html( self::llms_preview() ); ?></pre>
						<a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open llms.txt', '360-orbit-seo-toolkit' ); ?></a>
					</td>
				</tr>
			</table>

			<h2>IndexNow</h2>
			<p class="description"><?php esc_html_e( 'Reports new and changed addresses to Bing, Yandex, Seznam, Naver and other search engines via api.indexnow.org. Only the addresses are sent, no content. Google does not take part.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'IndexNow', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<?php self::switch_field( '[indexnow]', ! empty( $settings['indexnow'] ), __( 'Report changes via IndexNow', '360-orbit-seo-toolkit' ) ); ?>
						<p class="description"><?php esc_html_e( 'Never on staging copies, while search engines are kept away, outside the production environment or for noindex pages. The same address is reported at most once every 10 minutes.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Key', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<p data-wp360-st-replace="indexnow-key"><?php echo self::key_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- in key_html() escaped. ?></p>
						<button type="submit" class="button" name="values[indexnow_new_key]" value="1"><?php esc_html_e( 'Create new key and save', '360-orbit-seo-toolkit' ); ?></button>
					</td>
				</tr>
				<?php $entries = Wp360_Seo_Toolkit_Indexnow::entries(); ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Last submissions', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<?php if ( ! $entries ) : ?>
							<p class="description"><?php esc_html_e( 'Nothing has been sent yet.', '360-orbit-seo-toolkit' ); ?></p>
						<?php else : ?>
							<table class="widefat striped wp360-st-parts">
								<thead><tr><th scope="col"><?php esc_html_e( 'Time', '360-orbit-seo-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Addresses', '360-orbit-seo-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Response', '360-orbit-seo-toolkit' ); ?></th></tr></thead>
								<tbody>
								<?php foreach ( $entries as $entry ) : ?>
									<tr>
										<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ); ?></td>
										<td><?php echo esc_html( number_format_i18n( (int) $entry['count'] ) ); ?></td>
										<td><?php echo esc_html( (string) $entry['status'] ); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</td>
				</tr>
			</table>


			<h2><?php esc_html_e( 'Sitemap for visitors', '360-orbit-seo-toolkit' ); ?></h2>
			<p><?php esc_html_e( 'Add the block “Sitemap (SEO Toolkit)” to a page, or the shortcode below. It lists the pages in their hierarchy, posts by category and other content types, at most 500 entries.', '360-orbit-seo-toolkit' ); ?></p>
			<p><code>[wp360_sitemap]</code> · <code>[wp360_sitemap types="page,post,product"]</code></p>

			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>
		<?php
	}
}
