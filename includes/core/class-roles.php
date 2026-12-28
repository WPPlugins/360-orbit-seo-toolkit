<?php

/**
 * Rechte des SEO Toolkit (SPEC-seo-toolkit-core.md, Abschnitt 5).
 *
 * - `wp360_st_manage`: Einstellungen, Module, Weiterleitungen, Import, Assistent (Standard: Administrator).
 * - `wp360_st_edit_meta`: SEO-Felder im Editor (zusaetzlich zu edit_post; Standard: Administrator, Redakteur).
 * - `wp360_st_use_ai`: KI-Vorschlaege mit dem eigenen API-Schluessel (seit 1.1; Standard: Administrator, Redakteur).
 *
 * Die Standardrollen bekommen die Rechte bei der ersten Aktivierung; spaetere
 * Aenderungen im Reiter „Rollen“ bleiben bei erneuter Aktivierung erhalten.
 * Administratoren behalten `wp360_st_manage` immer, damit sich niemand aussperrt.
 * uninstall.php entfernt beide Rechte von allen Rollen.
 *
 * plan() und normalize() sind reine Logik.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Roles {

	const MANAGE = 'wp360_st_manage';

	const EDIT_META = 'wp360_st_edit_meta';

	const USE_AI = 'wp360_st_use_ai';

	/** Standardzuordnung: Recht => Rollen. */
	const DEFAULTS = array(
		self::MANAGE    => array( 'administrator' ),
		self::EDIT_META => array( 'administrator', 'editor' ),
		self::USE_AI    => array( 'administrator', 'editor' ),
	);

	/** Rollen, die `wp360_st_manage` nie verlieren. */
	const ALWAYS_MANAGE = array( 'administrator' );

	/** Merker: Standardrollen wurden einmal vergeben (ohne Autoload). */
	const SEEDED_OPTION = 'wp360_st_roles_seeded';

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'keep_admin_access' ), 10, 1 );
		add_action( 'admin_post_wp360_st_roles', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Wer WordPress verwalten darf (manage_options), darf auch das SEO Toolkit
	 * verwalten, auch wenn eine Rollenverwaltung das Recht entfernt hat.
	 *
	 * @param array $allcaps Rechte des Benutzers.
	 * @return array
	 */
	public static function keep_admin_access( $allcaps ) {
		if ( is_array( $allcaps ) && ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::MANAGE ] = true;
		}

		return $allcaps;
	}

	/** Vergibt die Standardrechte einmalig (Aktivierung). */
	public static function seed_defaults() {
		if ( get_option( self::SEEDED_OPTION ) ) {
			return;
		}
		self::apply( self::DEFAULTS );
		update_option( self::SEEDED_OPTION, 1, false );
	}

	/**
	 * Bereinigt eine gewuenschte Zuordnung: nur bekannte Rechte und Rollen,
	 * Administratoren behalten `wp360_st_manage`. Reine Logik.
	 *
	 * @param mixed              $requested Recht => Rollen (Liste) aus dem Formular.
	 * @param array<int, string> $roles     Vorhandene Rollen.
	 * @return array<string, array<int, string>>
	 */
	public static function normalize( $requested, array $roles ) {
		$requested = is_array( $requested ) ? $requested : array();
		$out       = array();
		foreach ( array_keys( self::DEFAULTS ) as $cap ) {
			$list        = isset( $requested[ $cap ] ) && is_array( $requested[ $cap ] ) ? array_map( 'strval', $requested[ $cap ] ) : array();
			$out[ $cap ] = array_values( array_intersect( $roles, $list ) );
		}
		$out[ self::MANAGE ] = array_values( array_unique( array_merge( $out[ self::MANAGE ], array_intersect( self::ALWAYS_MANAGE, $roles ) ) ) );

		return $out;
	}

	/**
	 * Noetige Aenderungen zwischen Ist und Soll. Reine Logik.
	 *
	 * @param array<string, array<int, string>> $current Rolle => Liste ihrer SEO-Rechte.
	 * @param array<string, array<int, string>> $target  Recht => Rollen (normalisiert).
	 * @return array<int, array{role: string, cap: string, grant: bool}>
	 */
	public static function plan( array $current, array $target ) {
		$changes = array();
		foreach ( $current as $role => $caps ) {
			foreach ( array_keys( self::DEFAULTS ) as $cap ) {
				$has  = in_array( $cap, (array) $caps, true );
				$want = in_array( $role, $target[ $cap ] ?? array(), true );
				if ( $has !== $want ) {
					$changes[] = array(
						'role'  => (string) $role,
						'cap'   => $cap,
						'grant' => $want,
					);
				}
			}
		}

		return $changes;
	}

	/**
	 * Setzt eine Zuordnung in den Rollen um.
	 *
	 * @param mixed $requested Recht => Rollen.
	 * @return array<string, array<int, string>> Umgesetzte Zuordnung.
	 */
	public static function apply( $requested ) {
		$target = self::normalize( $requested, array_keys( wp_roles()->roles ) );
		foreach ( self::plan( self::current(), $target ) as $change ) {
			$role = get_role( $change['role'] );
			if ( ! $role ) {
				continue;
			}
			if ( $change['grant'] ) {
				$role->add_cap( $change['cap'] );
			} else {
				$role->remove_cap( $change['cap'] );
			}
		}

		return $target;
	}

	/** @return array<string, array<int, string>> Rolle => ihre SEO-Rechte. */
	public static function current() {
		$out = array();
		foreach ( wp_roles()->roles as $name => $role ) {
			$caps         = isset( $role['capabilities'] ) && is_array( $role['capabilities'] ) ? $role['capabilities'] : array();
			$out[ $name ] = array_values( array_intersect( array_keys( array_filter( $caps ) ), array_keys( self::DEFAULTS ) ) );
		}

		return $out;
	}

	public static function handle_save() {
		if ( ! current_user_can( self::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', '360-orbit-seo-toolkit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp360_st_roles' );

		$requested = isset( $_POST['wp360_st_roles'] ) ? map_deep( wp_unslash( $_POST['wp360_st_roles'] ), 'sanitize_key' ) : array();
		self::apply( $requested );

		wp_safe_redirect( Wp360_Seo_Toolkit_Plugin::tab_url( 'roles', array( 'updated' => 1 ) ) );
		exit;
	}

	/** Inhalt des Reiters „Rollen“ (Haekchen je Rolle). */
	public static function render_tab() {
		if ( ! current_user_can( self::MANAGE ) ) {
			return;
		}
		$current = self::current();
		$labels  = array(
			self::MANAGE    => __( 'Manage SEO Toolkit', '360-orbit-seo-toolkit' ),
			self::EDIT_META => __( 'Edit SEO fields', '360-orbit-seo-toolkit' ),
			self::USE_AI    => __( 'Use AI suggestions', '360-orbit-seo-toolkit' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige.
		if ( ! empty( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Roles saved.', '360-orbit-seo-toolkit' ) . '</p></div>';
		}
		?>
		<div class="wp360-st-box">
		<h2><?php esc_html_e( 'Roles', '360-orbit-seo-toolkit' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Choose which roles may manage the SEO Toolkit, edit the SEO fields of posts and use AI suggestions. Administrators can always manage the SEO Toolkit.', '360-orbit-seo-toolkit' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wp360_st_roles">
			<?php wp_nonce_field( 'wp360_st_roles' ); ?>
			<table class="widefat striped wp360-st-roles">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Role', '360-orbit-seo-toolkit' ); ?></th>
						<?php foreach ( $labels as $label ) : ?>
							<th scope="col"><?php echo esc_html( $label ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( wp_roles()->role_names as $role => $name ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( translate_user_role( $name ) ); ?></th>
						<?php foreach ( array_keys( $labels ) as $cap ) : ?>
							<?php $locked = self::MANAGE === $cap && in_array( $role, self::ALWAYS_MANAGE, true ); ?>
							<td>
								<input type="checkbox" name="wp360_st_roles[<?php echo esc_attr( $cap ); ?>][]" value="<?php echo esc_attr( $role ); ?>" aria-label="<?php echo esc_attr( translate_user_role( $name ) . ': ' . $labels[ $cap ] ); ?>" <?php checked( $locked || in_array( $cap, $current[ $role ] ?? array(), true ) ); ?> <?php disabled( $locked ); ?>>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Save roles', '360-orbit-seo-toolkit' ) ); ?>
		</form>
		</div>
		<?php
	}
}
