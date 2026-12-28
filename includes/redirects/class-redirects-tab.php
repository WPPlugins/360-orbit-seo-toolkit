<?php

/**
 * Reiter „Weiterleitungen“ (SPEC-seo-toolkit-redirects.md, Abschnitt 8):
 * Formular oben (neu oder bearbeiten), „Testen“, Liste mit Suche, Filtern und
 * Massenaktionen. Speichern ueber admin-post.php mit Nonce und dem Recht
 * `wp360_st_manage`; Fehler und Warnungen kommen als Hinweis nach dem
 * Neuladen (Transient je Benutzer).
 *
 * Abweichung (T21, 25.11.2026): „Bearbeiten“ fuellt das Formular oben vor
 * statt einer Bearbeitung in der Zeile (ohne jQuery und ohne Build).
 *
 * Ziele: Ein internes Ziel, das zu einem Beitrag oder einer Seite gehoert,
 * wird als Beitrag gespeichert und nimmt spaetere Adressaenderungen mit; sonst
 * Pfad oder Adresse (nur http/https).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Redirects_Tab {

	const SAVE = 'wp360_st_redirect_save';

	const BULK = 'wp360_st_redirect_bulk';

	const NOTICE = 'wp360_st_redirect_notice_';

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'redirects', 'redirects', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 40 );
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'handle_save' ) );
		// Massenaktionen: WP_List_Table nennt sein Auswahlfeld selbst `action`, deshalb an den Reiter selbst.
		add_action( 'admin_init', array( __CLASS__, 'handle_bulk' ) );
	}

	/** @return string Adresse des Reiters. */
	private static function url( array $args = array() ) {
		return add_query_arg( $args, Wp360_Seo_Toolkit_Plugin::tab_url( 'redirects' ) );
	}

	/**
	 * Hinweise fuer den naechsten Aufruf merken und zurueckleiten.
	 *
	 * @param array $notice type (success, error, warning), messages.
	 * @param array $args   Weitere Argumente der Adresse.
	 */
	private static function back( array $notice, array $args = array() ) {
		set_transient( self::NOTICE . get_current_user_id(), $notice, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/** @return array<string, string> Texte der Pruefungen. */
	private static function messages() {
		$messages = array(
			'source'    => __( 'Enter the old address as a path (for example /old-page) or as an address of this website.', '360-orbit-seo-toolkit' ),
			'reserved'  => __( 'This address cannot be redirected: it belongs to the dashboard, the login, the REST API, the sitemaps or the shortlinks.', '360-orbit-seo-toolkit' ),
			'code'      => __( 'Choose a valid status code.', '360-orbit-seo-toolkit' ),
			'target'    => __( 'Enter a target: a path of this website or an address beginning with http:// or https://.', '360-orbit-seo-toolkit' ),
			'loop'      => __( 'The target is the same as the source. That would be an endless loop.', '360-orbit-seo-toolkit' ),
			'reverse'   => __( 'There is already a redirect in the opposite direction. Together they would form an endless loop.', '360-orbit-seo-toolkit' ),
			'chain_out' => __( 'The target is redirected again. Visitors and search engines then take a detour (chain); better point directly to the final target.', '360-orbit-seo-toolkit' ),
			'chain_in'  => __( 'Another redirect points to this source. It now leads through two redirects (chain); better point it directly to the new target.', '360-orbit-seo-toolkit' ),
			'overlay'   => __( 'A page exists at this address. The redirect takes precedence, so the page can no longer be reached there.', '360-orbit-seo-toolkit' ),
			'permanent' => __( 'Browsers remember 301 and 308 redirects. To try something out, use 302 first.', '360-orbit-seo-toolkit' ),
			'saved'     => __( 'Redirect saved.', '360-orbit-seo-toolkit' ),
			'failed'    => __( 'The redirect could not be saved.', '360-orbit-seo-toolkit' ),
			'pattern_edit' => __( 'This redirect uses a pattern or a regular expression and cannot be changed here. You can delete it.', '360-orbit-seo-toolkit' ),
		);
		$messages = Wp360_Seo_Toolkit_Redirect_Pattern_Rules::messages( $messages );

		return $messages;
	}

	/**
	 * Ziel aus der Eingabe. Interne Adressen eines Beitrags werden zum Beitrag.
	 *
	 * @param string $input Eingabe.
	 * @return array{type: string, target: string, path: string}|null path = interner Pfad fuer die Pruefung.
	 */
	public static function parse_target( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return null;
		}
		$home = home_url( '/' );
		if ( preg_match( '#^https?://#i', $input ) ) {
			$host = strtolower( (string) wp_parse_url( $input, PHP_URL_HOST ) );
			if ( '' === $host ) {
				return null;
			}
			if ( strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) !== $host ) {
				$url = esc_url_raw( $input, array( 'http', 'https' ) );
				return '' !== $url ? array(
					'type'   => 'url',
					'target' => $url,
					'path'   => '',
				) : null;
			}
		} elseif ( 0 !== strpos( $input, '/' ) || 0 === strpos( $input, '//' ) ) {
			return null;
		}
		$parts = Wp360_Seo_Toolkit_Redirect_Matcher::parse_source( $input, $home );
		if ( ! $parts ) {
			return null;
		}
		$post = url_to_postid( home_url( $parts['path'] ) );
		if ( $post && ! $parts['query'] && 'publish' === get_post_status( $post ) ) {
			return array(
				'type'   => 'post',
				'target' => (string) $post,
				'path'   => $parts['path'],
			);
		}

		return array(
			'type'   => 'url',
			'target' => Wp360_Seo_Toolkit_Redirect_Matcher::source_string( $parts['path'], $parts['query'] ),
			'path'   => $parts['path'],
		);
	}

	public static function handle_save() {
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), 403 );
		}
		check_admin_referer( self::SAVE );
		$text = self::messages();
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in       = self::clean_input( isset( $_POST['redirect'] ) && is_array( $_POST['redirect'] ) ? wp_unslash( $_POST['redirect'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jedes Feld.
		$prepared = self::prepare( $in, $id );
		$errors   = $prepared['errors'];
		$warnings = $prepared['warnings'];
		$form     = array(
			'source'         => (string) ( $in['source'] ?? '' ),
			'target'         => (string) ( $in['target'] ?? '' ),
			'code'           => (int) ( $in['code'] ?? 301 ),
			'keep_query'     => ! empty( $in['keep_query'] ),
			'case_sensitive' => ! empty( $in['case_sensitive'] ),
			'enabled'        => ! empty( $in['enabled'] ),
			'note'           => (string) ( $in['note'] ?? '' ),
			'id'             => $id,
			'match_type'     => (string) ( $in['match_type'] ?? 'exact' ),
			'group'          => (int) ( $in['group'] ?? 0 ),
		);
		if ( isset( $_POST['preview'] ) ) {
			$preview = 'exact' === $form['match_type'] ? null : Wp360_Seo_Toolkit_Redirect_Pattern_Rules::preview( $in );
			self::back(
				array(
					'type'     => $preview && $preview['errors'] ? 'error' : 'info',
					'messages' => null === $preview ? array( __( 'The preview is available for patterns and regular expressions.', '360-orbit-seo-toolkit' ) ) : ( $preview['errors'] ? array_map(
						static function ( $code ) use ( $text ) {
							return $text[ $code ] ?? $code;
						},
						$preview['errors']
					) : Wp360_Seo_Toolkit_Redirect_Pattern_Rules::preview_messages( $preview ) ),
					'form'     => $form,
				)
			);
		}
		if ( $errors ) {
			self::back(
				array(
					'type'     => 'error',
					'messages' => array_map(
						static function ( $code ) use ( $text ) {
							return $text[ $code ] ?? $code;
						},
						$errors
					),
					'form'     => $form,
				)
			);
		}
		$saved = self::store( $prepared, $id );
		self::back(
			array(
				'type'     => $saved ? 'success' : 'error',
				'messages' => array_merge(
					array( $saved ? $text['saved'] : $text['failed'] ),
					array_map(
						static function ( $code ) use ( $text ) {
							return $text[ $code ] ?? $code;
						},
						$warnings
					)
				),
			)
		);
	}

	/**
	 * Gesendete Felder des Formulars gleich beim Empfang bereinigen; prepare()
	 * prueft danach Form und Werte. Ein regulaerer Ausdruck wird nicht wie Text
	 * bereinigt (\d, (?<name> …) gingen sonst verloren): nur gueltiges UTF-8
	 * ohne Steuerzeichen, hoechstens 2.000 Zeichen.
	 *
	 * @param array $in Formularwerte (wp_unslash()).
	 * @return array{source: string, target: string, note: string, match_type: string, code: int, group: int, group_name?: string, keep_query?: string, case_sensitive?: string, enabled?: string}
	 */
	public static function clean_input( array $in ) {
		$type   = sanitize_key( (string) ( $in['match_type'] ?? 'exact' ) );
		$source = is_scalar( $in['source'] ?? null ) ? (string) $in['source'] : '';
		$source = 'regex' === $type ? mb_substr( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', wp_check_invalid_utf8( $source ) ), 0, 2000 ) : sanitize_text_field( $source );
		$out    = array(
			'source'     => $source,
			'target'     => sanitize_text_field( is_scalar( $in['target'] ?? null ) ? (string) $in['target'] : '' ),
			'note'       => sanitize_text_field( is_scalar( $in['note'] ?? null ) ? (string) $in['note'] : '' ),
			'match_type' => '' === $type ? 'exact' : $type,
			'code'       => absint( $in['code'] ?? 301 ),
			'group'      => absint( $in['group'] ?? 0 ),
		);
		if ( isset( $in['group_name'] ) && is_scalar( $in['group_name'] ) ) {
			$out['group_name'] = sanitize_text_field( (string) $in['group_name'] );
		}
		foreach ( array( 'keep_query', 'case_sensitive', 'enabled' ) as $flag ) {
			if ( ! empty( $in[ $flag ] ) ) {
				$out[ $flag ] = '1';
			}
		}

		return $out;
	}

	/**
	 * Eingabe pruefen und in Spalten bringen (Formular und WP-CLI).
	 *
	 * @param array $in source, target, code, keep_query, case_sensitive, enabled, note.
	 * @param int   $id Eigene ID (Bearbeiten) oder 0.
	 * @return array{errors: array<int, string>, warnings: array<int, string>, data: array, source_path: string}
	 */
	public static function prepare( array $in, $id = 0 ) {
		if ( in_array( $in['match_type'] ?? 'exact', array( 'prefix', 'regex' ), true ) ) {
			$prepared = Wp360_Seo_Toolkit_Redirect_Pattern_Rules::prepare( $in, $id );
			return $prepared;
		}
		$code   = (int) ( $in['code'] ?? 301 );
		$errors = array();
		// Eine Muster-Regel (z. B. importiert) wird nicht still zur exakten Regel.
		$existing = $id ? Wp360_Seo_Toolkit_Redirect_Store::get( (int) $id ) : null;
		if ( $existing && 'exact' !== $existing['match_type'] && ! isset( $in['match_type'] ) ) {
			return array(
				'errors'      => array( 'pattern_edit' ),
				'warnings'    => array(),
				'data'        => array(),
				'source_path' => '',
			);
		}
		$source = Wp360_Seo_Toolkit_Redirect_Matcher::parse_source( sanitize_text_field( (string) ( $in['source'] ?? '' ) ), home_url( '/' ) );
		if ( ! $source || '/' === $source['path'] ) {
			$errors[] = 'source';
		} elseif ( Wp360_Seo_Toolkit_Redirect_Matcher::reserved( $source['path'], Wp360_Seo_Toolkit_Redirect_Handler::reserved_prefixes(), Wp360_Seo_Toolkit_Redirect_Handler::reserved_patterns() ) ) {
			$errors[] = 'reserved';
		}
		$gone   = in_array( $code, Wp360_Seo_Toolkit_Redirect_Matcher::GONE, true );
		$target = $gone ? array(
			'type'   => 'none',
			'target' => '',
			'path'   => '',
		) : self::parse_target( sanitize_text_field( (string) ( $in['target'] ?? '' ) ) );
		if ( ! $target ) {
			$errors[] = 'target';
		}
		$warnings = array();
		if ( ! $errors ) {
			Wp360_Seo_Toolkit_Redirect_Store::ensure();
			$check    = Wp360_Seo_Toolkit_Redirect_Matcher::check(
				array(
					'source_path' => $source['path'],
					'target_path' => $target['path'],
					'code'        => $code,
				),
				Wp360_Seo_Toolkit_Redirect_Store::related( $source['path'], $target['path'], (int) $id )
			);
			$errors   = $check['errors'];
			$warnings = $check['warnings'];
		}
		if ( $errors ) {
			return array(
				'errors'      => $errors,
				'warnings'    => $warnings,
				'data'        => array(),
				'source_path' => '',
			);
		}
		if ( url_to_postid( home_url( $source['path'] ) ) ) {
			$warnings[] = 'overlay';
		}
		if ( in_array( $code, array( 301, 308 ), true ) ) {
			$warnings[] = 'permanent';
		}

		$result = array(
			'errors'      => array(),
			'warnings'    => $warnings,
			'source_path' => $source['path'],
			'data'        => array(
				'source'         => Wp360_Seo_Toolkit_Redirect_Matcher::source_string( $source['path'], $source['query'] ),
				'source_hash'    => Wp360_Seo_Toolkit_Redirect_Matcher::key( $source['path'] ),
				'match_type'     => 'exact',
				'case_sensitive' => ! empty( $in['case_sensitive'] ) ? 1 : 0,
				'target_type'    => $target['type'],
				'target'         => $target['target'],
				'status_code'    => $code,
				'keep_query'     => ! empty( $in['keep_query'] ) ? 1 : 0,
				'enabled'        => ! empty( $in['enabled'] ) ? 1 : 0,
				'origin'         => $id ? ( (string) ( Wp360_Seo_Toolkit_Redirect_Store::get( (int) $id )['origin'] ?? 'manual' ) ) : (string) ( $in['origin'] ?? 'manual' ),
				'note'           => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 500 ),
			),
		);

		return $result;
	}

	/**
	 * Gepruefte Regel speichern; ein 404-Eintrag mit derselben Adresse verschwindet.
	 *
	 * @param array $prepared Ergebnis von prepare().
	 * @param int   $id       Eigene ID oder 0.
	 * @return int ID oder 0.
	 */
	public static function store( array $prepared, $id = 0 ) {
		$saved = Wp360_Seo_Toolkit_Redirect_Store::save( $prepared['data'], (int) $id );
		if ( $saved && ! empty( $prepared['data']['enabled'] ) ) {
			Wp360_Seo_Toolkit_404_Monitor::forget( $prepared['source_path'] );
		}

		return $saved;
	}

	public static function handle_bulk() {
		// Zeilenaktion „Loeschen“ (Nonce je Regel).
		if ( isset( $_GET['wp360_st_delete'] ) ) {
			$id = absint( $_GET['wp360_st_delete'] );
			if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), 403 );
			}
			check_admin_referer( 'wp360_st_redirect_delete_' . $id );
			Wp360_Seo_Toolkit_Redirect_Store::delete( array( $id ) );
			self::back(
				array(
					'type'     => 'success',
					/* translators: %d: number of redirects */
					'messages' => array( sprintf( _n( '%d redirect changed.', '%d redirects changed.', 1, '360-orbit-seo-toolkit' ), 1 ) ),
				)
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird unten geprueft, sobald es unser Formular ist.
		if ( ! isset( $_POST['wp360_st_bulk'] ) ) {
			return;
		}
		if ( ! current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), 403 );
		}
		check_admin_referer( self::BULK );
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '-1';
		if ( '-1' === $action && isset( $_POST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		if ( ! $ids || ! in_array( $action, array( 'enable', 'disable', 'delete' ), true ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		if ( 'enable' === $action || 'disable' === $action ) {
			Wp360_Seo_Toolkit_Redirect_Store::set_enabled( $ids, 'enable' === $action );
		} elseif ( 'delete' === $action ) {
			Wp360_Seo_Toolkit_Redirect_Store::delete( $ids );
		}
		self::back(
			array(
				'type'     => 'success',
				/* translators: %d: number of redirects */
				'messages' => array( sprintf( _n( '%d redirect changed.', '%d redirects changed.', count( $ids ), '360-orbit-seo-toolkit' ), count( $ids ) ) ),
			)
		);
	}

	/**
	 * Lesbares Ziel einer Regel.
	 *
	 * @param array $rule Regel.
	 * @return string Text (unescaped).
	 */
	public static function target_label( array $rule ) {
		if ( 'none' === $rule['target_type'] ) {
			return '–';
		}
		$url = Wp360_Seo_Toolkit_Redirect_Handler::target( $rule );
		if ( '' === $url ) {
			return __( 'Target missing (answered as 410)', '360-orbit-seo-toolkit' );
		}
		if ( 'post' === $rule['target_type'] ) {
			/* translators: 1: post title, 2: address */
			return sprintf( __( '%1$s (%2$s)', '360-orbit-seo-toolkit' ), get_the_title( (int) $rule['target'] ), wp_make_link_relative( $url ) );
		}

		return 0 === strpos( (string) $rule['target'], '/' ) ? (string) $rule['target'] : $url;
	}

	public static function render() {
		require_once __DIR__ . '/class-list-table-redirects.php';
		$text   = self::messages();
		$notice = get_transient( self::NOTICE . get_current_user_id() );
		delete_transient( self::NOTICE . get_current_user_id() );
		$form = is_array( $notice ) && isset( $notice['form'] ) ? (array) $notice['form'] : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		$edit = isset( $_GET['edit'] ) ? Wp360_Seo_Toolkit_Redirect_Store::get( absint( $_GET['edit'] ) ) : null;
		if ( ! $form && $edit ) {
			$form = array(
				'id'             => (int) $edit['id'],
				'source'         => (string) $edit['source'],
				'target'         => 'post' === $edit['target_type'] ? wp_make_link_relative( (string) Wp360_Seo_Toolkit_Redirect_Handler::target( $edit ) ) : (string) $edit['target'],
				'code'           => (int) $edit['status_code'],
				'keep_query'     => (bool) $edit['keep_query'],
				'case_sensitive' => (bool) $edit['case_sensitive'],
				'enabled'        => (bool) $edit['enabled'],
				'note'           => (string) $edit['note'],
				'match_type'     => (string) $edit['match_type'],
				'group'          => (int) $edit['group_id'],
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige (Vorbefuellen aus dem 404-Monitor, T23).
		$prefill = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
		$form    = array_merge(
			array(
				'id'             => 0,
				'source'         => $prefill,
				'target'         => '',
				'code'           => 301,
				'keep_query'     => false,
				'case_sensitive' => false,
				'enabled'        => true,
				'note'           => '',
				'match_type'     => 'exact',
				'group'          => 0,
			),
			$form
		);
		$codes   = array(
			301 => __( '301 Moved permanently', '360-orbit-seo-toolkit' ),
			302 => __( '302 Found (temporary)', '360-orbit-seo-toolkit' ),
			307 => __( '307 Temporary redirect', '360-orbit-seo-toolkit' ),
			308 => __( '308 Permanent redirect', '360-orbit-seo-toolkit' ),
			410 => __( '410 Deleted', '360-orbit-seo-toolkit' ),
			451 => __( '451 Unavailable for legal reasons', '360-orbit-seo-toolkit' ),
		);
		?>
		<?php if ( is_array( $notice ) && ! empty( $notice['messages'] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( in_array( $notice['type'], array( 'success', 'warning', 'info' ), true ) ? $notice['type'] : 'error' ); ?> inline">
				<?php foreach ( (array) $notice['messages'] as $message ) : ?>
					<p><?php echo esc_html( (string) $message ); ?></p>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php if ( ! Wp360_Seo_Toolkit_Redirects::active() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Redirects are not carried out at the moment (another SEO plugin, WP360_ST_DISABLE or WP360_ST_DISABLE_REDIRECTS). You can still manage them here.', '360-orbit-seo-toolkit' ); ?></p></div>
		<?php endif; ?>
		<?php if ( Wp360_Seo_Toolkit_Redirects::redirection_active() ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'The plugin Redirection is active as well. Both check every request for redirects; those of SEO Toolkit take effect first. Nothing is switched off.', '360-orbit-seo-toolkit' ); ?> <a href="<?php echo esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'import' ) ); ?>"><?php esc_html_e( 'Import the redirects of Redirection', '360-orbit-seo-toolkit' ); ?></a></p></div>
		<?php endif; ?>

		<form class="wp360-st-box" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php echo esc_html( $form['id'] ? __( 'Edit redirect', '360-orbit-seo-toolkit' ) : __( 'New redirect', '360-orbit-seo-toolkit' ) ); ?></h2>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) (int) $form['id'] ); ?>">
			<?php wp_nonce_field( self::SAVE ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-redirect-source"><?php esc_html_e( 'Old address', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="wp360-st-redirect-source" name="redirect[source]" value="<?php echo esc_attr( (string) $form['source'] ); ?>" placeholder="/old-page" required>
						<p class="description"><?php esc_html_e( 'Path of this website, optionally with ?parameter=value. Upper and lower case and a slash at the end do not matter.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<?php do_action( 'wp360_st_redirect_form_fields', $form ); ?>
				<tr>
					<th scope="row"><label for="wp360-st-redirect-code"><?php esc_html_e( 'Type', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<select id="wp360-st-redirect-code" name="redirect[code]">
							<?php foreach ( $codes as $code => $label ) : ?>
								<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) $form['code'], $code ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( $text['permanent'] ); ?> <?php esc_html_e( '410 and 451 need no target: the page reports that it was deleted.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-redirect-target"><?php esc_html_e( 'Target', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="wp360-st-redirect-target" name="redirect[target]" value="<?php echo esc_attr( (string) $form['target'] ); ?>" placeholder="/new-page">
						<p class="description"><?php esc_html_e( 'Path of this website or a full address. If the path belongs to a post or page, the redirect follows it when its address changes later.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<label><input type="checkbox" name="redirect[keep_query]" value="1" <?php checked( $form['keep_query'] ); ?>> <?php esc_html_e( 'Pass on the query (?x=1) to the target', '360-orbit-seo-toolkit' ); ?></label><br>
						<label><input type="checkbox" name="redirect[case_sensitive]" value="1" <?php checked( $form['case_sensitive'] ); ?>> <?php esc_html_e( 'Respect upper and lower case', '360-orbit-seo-toolkit' ); ?></label><br>
						<label><input type="checkbox" name="redirect[enabled]" value="1" <?php checked( $form['enabled'] ); ?>> <?php esc_html_e( 'Active', '360-orbit-seo-toolkit' ); ?></label>
					</fieldset></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-redirect-note"><?php esc_html_e( 'Note', '360-orbit-seo-toolkit' ); ?></label></th>
					<td><input type="text" class="regular-text" id="wp360-st-redirect-note" name="redirect[note]" value="<?php echo esc_attr( (string) $form['note'] ); ?>" maxlength="500"></td>
				</tr>
			</table>
			<p class="submit">
				<?php submit_button( $form['id'] ? __( 'Save redirect', '360-orbit-seo-toolkit' ) : __( 'Add redirect', '360-orbit-seo-toolkit' ), 'primary', 'submit', false ); ?>
				<?php if ( $form['id'] ) : ?>
					<a class="button-link" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', '360-orbit-seo-toolkit' ); ?></a>
				<?php endif; ?>
			</p>
		</form>

		<?php self::render_test(); ?>

		<form class="wp360-st-box" data-wp360-st-form data-section="redirects">
			<h2><?php esc_html_e( 'Settings', '360-orbit-seo-toolkit' ); ?></h2>
			<?php $settings = (array) Wp360_Seo_Toolkit_Settings::get( 'redirects' ); ?>
			<fieldset>
				<input type="hidden" name="values[auto_slug]" value="0">
				<label><input type="checkbox" name="values[auto_slug]" value="1" <?php checked( ! empty( $settings['auto_slug'] ) ); ?>> <?php esc_html_e( 'Create a 301 automatically when the address of published content changes (also for up to 50 sub pages)', '360-orbit-seo-toolkit' ); ?></label><br>
				<input type="hidden" name="values[count_hits]" value="0">
				<label><input type="checkbox" name="values[count_hits]" value="1" <?php checked( ! empty( $settings['count_hits'] ) ); ?>> <?php esc_html_e( 'Count hits of each redirect', '360-orbit-seo-toolkit' ); ?></label>
			</fieldset>
			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>

		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Redirects', '360-orbit-seo-toolkit' ); ?></h2>
			<?php
			$table = new Wp360_Seo_Toolkit_List_Table_Redirects();
			$table->prepare_items();
			?>
			<form id="wp360-st-redirect-filter" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( Wp360_Seo_Toolkit_Plugin::PAGE_SLUG ); ?>">
				<input type="hidden" name="tab" value="redirects">
				<?php $table->search_box( __( 'Search redirects', '360-orbit-seo-toolkit' ), 'wp360-st-redirects' ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( self::url() ); ?>">
				<input type="hidden" name="wp360_st_bulk" value="1">
				<?php wp_nonce_field( self::BULK ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/** „Testen“: welche Regel greift fuer eine Adresse. */
	private static function render_test() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige, nichts wird geaendert.
		$input  = isset( $_GET['test'] ) ? sanitize_text_field( wp_unslash( $_GET['test'] ) ) : '';
		$result = null;
		if ( '' !== $input ) {
			$parts  = Wp360_Seo_Toolkit_Redirect_Matcher::parse_source( $input, home_url( '/' ) );
			$result = $parts ? array(
				'rule'     => Wp360_Seo_Toolkit_Redirect_Handler::find( $parts['path'], $parts['query'] ),
				'reserved' => Wp360_Seo_Toolkit_Redirect_Matcher::reserved( $parts['path'], Wp360_Seo_Toolkit_Redirect_Handler::reserved_prefixes(), Wp360_Seo_Toolkit_Redirect_Handler::reserved_patterns() ),
			) : array(
				'rule'     => null,
				'reserved' => false,
			);
		}
		?>
		<form class="wp360-st-box" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<h2><?php esc_html_e( 'Test', '360-orbit-seo-toolkit' ); ?></h2>
			<input type="hidden" name="page" value="<?php echo esc_attr( Wp360_Seo_Toolkit_Plugin::PAGE_SLUG ); ?>">
			<input type="hidden" name="tab" value="redirects">
			<p>
				<label for="wp360-st-redirect-test" class="screen-reader-text"><?php esc_html_e( 'Address to test', '360-orbit-seo-toolkit' ); ?></label>
				<input type="text" class="regular-text code" id="wp360-st-redirect-test" name="test" value="<?php echo esc_attr( $input ); ?>" placeholder="/old-page?x=1">
				<?php submit_button( __( 'Test', '360-orbit-seo-toolkit' ), 'secondary', '', false ); ?>
			</p>
			<?php if ( null !== $result ) : ?>
				<p data-wp360-st-test-result>
					<?php
					if ( $result['reserved'] ) {
						esc_html_e( 'This address is never redirected.', '360-orbit-seo-toolkit' );
					} elseif ( $result['rule'] ) {
						/* translators: 1: rule number, 2: status code, 3: target */
						echo esc_html( sprintf( __( 'Rule #%1$d takes effect: %2$d to %3$s', '360-orbit-seo-toolkit' ), (int) $result['rule']['id'], (int) $result['rule']['status_code'], self::target_label( $result['rule'] ) ) );
					} else {
						esc_html_e( 'No redirect takes effect for this address.', '360-orbit-seo-toolkit' );
					}
					?>
				</p>
			<?php endif; ?>
		</form>
		<?php
	}
}
