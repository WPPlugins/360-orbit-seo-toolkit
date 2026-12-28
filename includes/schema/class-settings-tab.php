<?php

/**
 * Reiter „Schema“ (SPEC-seo-toolkit-schema.md, Abschnitt 6): Artikel-Typ je
 * Inhaltstyp, Seitentyp-Standard, Breadcrumbs (Trennzeichen, Startseite,
 * aktuelle Seite, Praefix, Beitragsseite, Taxonomie je Inhaltstyp) und der
 * Ersatz fuer yoast_breadcrumb(). Gespeichert ueber das allgemeine Formular
 * (Abschnitt `schema`, bereinigt in Wp360_Seo_Toolkit_Schema::sanitize()).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Schema_Settings_Tab {

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'schema', 'schema', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 30 );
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

	public static function render() {
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'schema' );
		$crumbs   = (array) $settings['breadcrumbs'];
		$types    = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$pages = Wp360_Seo_Toolkit_Schema_Editor::choices( 'schema_page_type' );
		$pages = array_values( array_diff( $pages, array( 'FAQPage' ) ) );
		?>
		<form class="wp360-st-box" data-wp360-st-form data-section="schema">
			<?php if ( ! Wp360_Seo_Toolkit_Plugin::may_output( 'schema' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'SEO Toolkit outputs nothing on the website at the moment (another SEO plugin or WP360_ST_DISABLE). No structured data and no breadcrumbs are output.', '360-orbit-seo-toolkit' ); ?></p></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Every page gets one connected block of structured data (JSON-LD) with your organization or person, the website, the page and, for posts, the article. Website name, logo and profiles come from “General”.', '360-orbit-seo-toolkit' ); ?></p>

			<h2><?php esc_html_e( 'Types', '360-orbit-seo-toolkit' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( $types as $slug => $object ) : ?>
					<?php $current = $settings['article_types'][ $slug ] ?? ( 'post' === $slug ? 'Article' : 'none' ); ?>
					<tr>
						<th scope="row"><label for="wp360-st-article-<?php echo esc_attr( $slug ); ?>">
							<?php
							/* translators: %s: content type such as Posts */
							echo esc_html( sprintf( __( 'Article type for %s', '360-orbit-seo-toolkit' ), $object->labels->name ) );
							?>
						</label></th>
						<td>
							<select id="wp360-st-article-<?php echo esc_attr( $slug ); ?>" name="values[article_types][<?php echo esc_attr( $slug ); ?>]">
								<?php foreach ( array_merge( Wp360_Seo_Toolkit_Piece_Article::TYPES, array( 'none' ) ) as $type ) : ?>
									<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $current, $type ); ?>><?php echo esc_html( 'none' === $type ? __( 'None', '360-orbit-seo-toolkit' ) : $type ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="wp360-st-page-type"><?php esc_html_e( 'Page type', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<select id="wp360-st-page-type" name="values[page_type]">
							<?php foreach ( $pages as $type ) : ?>
								<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $settings['page_type'], $type ); ?>><?php echo esc_html( $type ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'For single pages without their own choice. Each page can choose its own type in the sidebar “SEO” (Advanced, Schema). Archives, author pages and the search have fixed types.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Breadcrumbs', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'The path to the current page, for example Home › Category › Post. The structured data (BreadcrumbList) is always output; visible breadcrumbs appear where you add the block “Breadcrumbs (SEO Toolkit)”, the shortcode or the PHP function.', '360-orbit-seo-toolkit' ); ?></p>
			<p><code>[wp360_breadcrumbs]</code> · <code>&lt;?php if ( function_exists( 'wp360_st_breadcrumbs' ) ) { wp360_st_breadcrumbs(); } ?&gt;</code></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-crumb-sep"><?php esc_html_e( 'Separator', '360-orbit-seo-toolkit' ); ?></label></th>
					<td><input type="text" class="small-text" id="wp360-st-crumb-sep" name="values[breadcrumbs][separator]" value="<?php echo esc_attr( (string) $crumbs['separator'] ); ?>" maxlength="10"></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-crumb-home"><?php esc_html_e( 'Label of the front page', '360-orbit-seo-toolkit' ); ?></label></th>
					<td><input type="text" class="regular-text" id="wp360-st-crumb-home" name="values[breadcrumbs][home_label]" value="<?php echo esc_attr( (string) $crumbs['home_label'] ); ?>" placeholder="<?php esc_attr_e( 'Home', '360-orbit-seo-toolkit' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="wp360-st-crumb-prefix"><?php esc_html_e( 'Prefix', '360-orbit-seo-toolkit' ); ?></label></th>
					<td><input type="text" class="regular-text" id="wp360-st-crumb-prefix" name="values[breadcrumbs][prefix]" value="<?php echo esc_attr( (string) $crumbs['prefix'] ); ?>" placeholder="<?php esc_attr_e( 'You are here:', '360-orbit-seo-toolkit' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show', '360-orbit-seo-toolkit' ); ?></th>
					<td><fieldset>
						<?php self::switch_field( '[breadcrumbs][show_current]', ! empty( $crumbs['show_current'] ), __( 'Current page as last entry', '360-orbit-seo-toolkit' ) ); ?><br>
						<?php self::switch_field( '[breadcrumbs][show_blog]', ! empty( $crumbs['show_blog'] ), __( 'Posts page in the path of posts (with a static front page)', '360-orbit-seo-toolkit' ) ); ?>
					</fieldset></td>
				</tr>
				<?php foreach ( $types as $slug => $object ) : ?>
					<?php
					$options = array();
					foreach ( get_object_taxonomies( $slug, 'objects' ) as $taxonomy ) {
						if ( $taxonomy->public ) {
							$options[ $taxonomy->name ] = $taxonomy->labels->singular_name;
						}
					}
					if ( ! $options ) {
						continue;
					}
					$current = $crumbs['taxonomies'][ $slug ] ?? Wp360_Seo_Toolkit_Breadcrumbs::taxonomy_for( $slug );
					?>
					<tr>
						<th scope="row"><label for="wp360-st-crumb-tax-<?php echo esc_attr( $slug ); ?>">
							<?php
							/* translators: %s: content type such as Posts */
							echo esc_html( sprintf( __( 'Taxonomy in the path of %s', '360-orbit-seo-toolkit' ), $object->labels->name ) );
							?>
						</label></th>
						<td>
							<select id="wp360-st-crumb-tax-<?php echo esc_attr( $slug ); ?>" name="values[breadcrumbs][taxonomies][<?php echo esc_attr( $slug ); ?>]">
								<option value="none" <?php selected( '' === $current || 'none' === $current ); ?>><?php esc_html_e( 'None', '360-orbit-seo-toolkit' ); ?></option>
								<?php foreach ( $options as $name => $label ) : ?>
									<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $current, $name ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Themes for Yoast', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<?php self::switch_field( '[compat]', ! empty( $settings['compat'] ), __( 'Provide yoast_breadcrumb() for themes that call it', '360-orbit-seo-toolkit' ) ); ?>
						<p class="description"><?php esc_html_e( 'Many themes show breadcrumbs through this function of Yoast SEO. Without Yoast, SEO Toolkit provides it, so these themes show the breadcrumbs without any change. Never while Yoast SEO is active.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>
		<?php
	}
}
