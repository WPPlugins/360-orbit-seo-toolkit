<?php

/**
 * SEO-Felder im Benutzerprofil (SPEC-seo-toolkit-meta.md, Abschnitt 4):
 * Titel und Beschreibung des Autorenarchivs, noindex, X-Benutzername der
 * Person (twitter:creator).
 *
 * Nur mit `wp360_st_manage` (sonst koennte jede Person ihr eigenes
 * Autorenarchiv aus den Suchergebnissen nehmen) und dem Recht, das Profil
 * zu bearbeiten. Gespeichert ueber update_user_meta() mit derselben
 * Bereinigung wie ueber REST.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_User_Fields {

	const NONCE = 'wp360_st_user_meta';

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'edit_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'personal_options_update', array( __CLASS__, 'save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save' ) );
	}

	/**
	 * @param int $user_id Profil.
	 * @return bool
	 */
	private static function allowed( $user_id ) {
		return current_user_can( Wp360_Seo_Toolkit_Roles::MANAGE ) && current_user_can( 'edit_user', $user_id );
	}

	/** @param WP_User $user Profil. */
	public static function render( $user ) {
		if ( ! $user instanceof WP_User || ! self::allowed( $user->ID ) ) {
			return;
		}
		$get      = static function ( $name ) use ( $user ) {
			return get_user_meta( $user->ID, Wp360_Seo_Toolkit_Fields::PREFIX . $name, true );
		};
		$template = Wp360_Seo_Toolkit_Meta::template( 'author' );
		$context  = Wp360_Seo_Toolkit_Variables_Context::base( $user );
		$context  = array_merge(
			$context,
			array(
				'title'  => $user->display_name,
				'author' => $user->display_name,
			)
		);
		$robots   = Wp360_Seo_Toolkit_Robots::sanitize_field( $get( 'robots' ) );
		?>
		<h2 id="wp360-st-profile"><?php esc_html_e( 'SEO', '360-orbit-seo-toolkit' ); ?></h2>
		<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wp360-st-user-title"><?php esc_html_e( 'Title of the author archive', '360-orbit-seo-toolkit' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="wp360-st-user-title" name="wp360_st[title]" value="<?php echo esc_attr( (string) $get( 'title' ) ); ?>" placeholder="<?php echo esc_attr( Wp360_Seo_Toolkit_Meta_Resolver::title( $template['title'], $context ) ); ?>">
					<p class="description"><?php esc_html_e( 'Empty uses the template from “Titles & Meta”. Shown in grey.', '360-orbit-seo-toolkit' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wp360-st-user-description"><?php esc_html_e( 'Description of the author archive', '360-orbit-seo-toolkit' ); ?></label></th>
				<td><textarea class="large-text" rows="3" id="wp360-st-user-description" name="wp360_st[description]" placeholder="<?php echo esc_attr( Wp360_Seo_Toolkit_Meta_Resolver::description( $template['description'], $context ) ); ?>"><?php echo esc_textarea( (string) $get( 'description' ) ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Search engines', '360-orbit-seo-toolkit' ); ?></th>
				<td><label><input type="checkbox" name="wp360_st[noindex]" value="1"<?php checked( ! empty( $robots['noindex'] ) ); ?>> <?php esc_html_e( 'Keep the author archive out of search results (noindex)', '360-orbit-seo-toolkit' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><label for="wp360-st-user-x"><?php esc_html_e( 'X username', '360-orbit-seo-toolkit' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="wp360-st-user-x" name="wp360_st[x_username]" value="<?php echo esc_attr( (string) $get( 'x_username' ) ); ?>" placeholder="@name" aria-describedby="wp360-st-user-x-help">
					<p class="description" id="wp360-st-user-x-help"><?php esc_html_e( 'Shown as twitter:creator when a post by this person is shared on X.', '360-orbit-seo-toolkit' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/** @param int $user_id Profil. */
	public static function save( $user_id ) {
		if ( ! isset( $_POST[ self::NONCE ], $_POST['wp360_st'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! self::allowed( $user_id ) ) {
			return;
		}
		$input = Wp360_Seo_Toolkit_Settings::clean_input( wp_unslash( $_POST['wp360_st'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean_input() bereinigt jeden Wert.
		foreach ( array( 'title', 'description', 'x_username' ) as $name ) {
			update_user_meta( $user_id, Wp360_Seo_Toolkit_Fields::PREFIX . $name, isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '' );
		}
		$key = Wp360_Seo_Toolkit_Fields::PREFIX . 'robots';
		update_user_meta( $user_id, $key, Wp360_Seo_Toolkit_Term_Fields::robots_with_noindex( get_user_meta( $user_id, $key, true ), ! empty( $input['noindex'] ) ) );
	}
}
