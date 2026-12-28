<?php

/**
 * Reiter „Analyse“ (SPEC-seo-toolkit-analysis.md, Abschnitt 7): Analyse je
 * Inhaltstyp an/aus, Mindestlaenge je Inhaltstyp, Zielwert der Wiener
 * Sachtextformel, Spalten in den Beitragslisten. Gespeichert ueber das
 * allgemeine Formular (Abschnitt `analysis`, bereinigt in
 * Wp360_Seo_Toolkit_Analysis::sanitize()).
 *
 * Gespeicherte Ergebnisse (Ampeln in den Listen) rechnet erst das naechste
 * Speichern des Beitrags oder `wp seo-toolkit analysis run` neu.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Analysis_Tab {

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'analysis', 'analysis', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 50 );
	}

	/**
	 * @param string $name  Feldname unter values[].
	 * @param bool   $on    Zustand.
	 * @param string $label Beschriftung.
	 * @param string $id    ID des Kaestchens.
	 */
	private static function switch_field( $name, $on, $label, $id = '' ) {
		echo '<input type="hidden" name="values' . esc_attr( $name ) . '" value="0">';
		echo '<label><input type="checkbox"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' name="values' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	public static function render() {
		$settings = (array) Wp360_Seo_Toolkit_Settings::get( 'analysis' );
		$types    = array();
		foreach ( Wp360_Seo_Toolkit_Editor::post_types( false ) as $slug ) {
			$object = get_post_type_object( $slug );
			if ( $object && 'attachment' !== $slug ) {
				$types[ $slug ] = $object;
			}
		}
		?>
		<form class="wp360-st-box" data-wp360-st-form data-section="analysis">
			<p class="description"><?php esc_html_e( 'The content analysis checks keywords and readability while you write, in the sidebar “SEO” of the block editor and in the box “SEO” of the classic editor. All values are guide values.', '360-orbit-seo-toolkit' ); ?></p>

			<h2><?php esc_html_e( 'Content types', '360-orbit-seo-toolkit' ); ?></h2>
			<?php if ( ! $types ) : ?>
				<p><?php esc_html_e( 'No content type shows the SEO fields. Switch them on under “Titles & Meta”.', '360-orbit-seo-toolkit' ); ?></p>
			<?php else : ?>
				<div class="wp360-st-table-scroll">
				<table class="widefat striped wp360-st-analysis-types">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Content type', '360-orbit-seo-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Analysis', '360-orbit-seo-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Minimum length (words)', '360-orbit-seo-toolkit' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $types as $slug => $object ) : ?>
						<?php
						$on  = Wp360_Seo_Toolkit_Analysis::enabled_for( $slug, (array) $settings['post_types'] );
						$min = Wp360_Seo_Toolkit_Analysis::min_words( $slug, (array) $settings['min_words'] );
						?>
						<tr>
							<th scope="row"><label for="wp360-st-analysis-on-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $object->labels->name ); ?></label></th>
							<td><?php self::switch_field( '[post_types][' . $slug . ']', $on, __( 'On', '360-orbit-seo-toolkit' ), 'wp360-st-analysis-on-' . $slug ); ?></td>
							<td>
								<input type="number" class="small-text" min="0" max="5000" step="10" name="values[min_words][<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( (string) $min ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: content type such as Posts */ __( 'Minimum length for %s in words', '360-orbit-seo-toolkit' ), $object->labels->name ) ); ?>">
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<p class="description"><?php esc_html_e( 'Switched off: no analysis in the editor, no columns in the list. 0 as minimum length skips the length check (useful for short landing pages).', '360-orbit-seo-toolkit' ); ?></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Readability', '360-orbit-seo-toolkit' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-analysis-grade"><?php esc_html_e( 'Target school grade', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="wp360-st-analysis-grade" min="4" max="15" name="values[target_grade]" value="<?php echo esc_attr( (string) (int) $settings['target_grade'] ); ?>" aria-describedby="wp360-st-analysis-grade-help">
						<p class="description" id="wp360-st-analysis-grade-help"><?php esc_html_e( 'For German texts (Vienna readability formula): up to this school grade the text counts as easy to read. 10 suits general texts, 12 to 14 technical texts for professionals. On its own, the formula never turns the light red.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Lists', '360-orbit-seo-toolkit' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Columns', '360-orbit-seo-toolkit' ); ?></th>
					<td>
						<?php self::switch_field( '[columns]', ! empty( $settings['columns'] ), __( 'Show the columns SEO, readability and indexing in the lists of posts and pages', '360-orbit-seo-toolkit' ) ); ?>
						<p class="description"><?php esc_html_e( 'The lights in the lists are calculated when a post is saved. After changing the settings above, they update with the next save, or for all posts at once with the WP-CLI command wp seo-toolkit analysis run.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>

			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>
		<?php
	}
}
