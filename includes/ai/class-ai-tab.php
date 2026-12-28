<?php

/**
 * Reiter „KI-Vorschlaege“ (SPEC-seo-toolkit-ai.md, Abschnitt 7): Schalter,
 * Grenze je Stunde, eingerichtete Verbindungen von WordPress, Verbindungstest.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Ai_Tab {

	public static function init() {
		Wp360_Seo_Toolkit_Admin::register_tab( 'ai', 'ai', array( __CLASS__, 'render' ), Wp360_Seo_Toolkit_Roles::MANAGE, 'free', 60 );
	}

	public static function render() {
		$settings  = (array) Wp360_Seo_Toolkit_Settings::get( 'ai' );
		$connected = Wp360_Seo_Toolkit_Ai_Client::connected();
		$month     = Wp360_Seo_Toolkit_Ai::month_stats();

		if ( ! Wp360_Seo_Toolkit_Ai_Client::supported() ) {
			?>
			<div class="wp360-st-box">
				<h2><?php esc_html_e( 'AI suggestions', '360-orbit-seo-toolkit' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: installed WordPress version */
						esc_html__( 'AI suggestions use the AI connections of WordPress, which are available from WordPress 7.0. This website runs WordPress %s.', '360-orbit-seo-toolkit' ),
						esc_html( get_bloginfo( 'version' ) )
					);
					?>
				</p>
			</div>
			<?php
			return;
		}
		?>
		<div class="wp360-st-box" data-wp360-st-ai-connection>
			<h2><?php esc_html_e( 'Connection', '360-orbit-seo-toolkit' ); ?></h2>
			<p class="description"><?php esc_html_e( 'SEO Toolkit does not store an API key and does not talk to an AI provider itself. It uses the AI provider you set up once for the whole website under Settings → Connectors, and you pay the provider directly.', '360-orbit-seo-toolkit' ); ?></p>
			<?php if ( $connected ) : ?>
				<p>
					<span class="dashicons dashicons-yes-alt" style="color:#00a32a" aria-hidden="true"></span>
					<?php
					printf(
						/* translators: %s: names of the connected AI providers */
						esc_html__( 'Connected: %s', '360-orbit-seo-toolkit' ),
						'<strong>' . esc_html( implode( ', ', $connected ) ) . '</strong>'
					);
					?>
				</p>
				<p>
					<button type="button" class="button" data-wp360-st-ai-test><?php esc_html_e( 'Test connection', '360-orbit-seo-toolkit' ); ?></button>
					<span class="wp360-st-status" data-wp360-st-ai-test-status role="status" aria-live="polite"></span>
				</p>
			<?php else : ?>
				<p>
					<span class="dashicons dashicons-warning" style="color:#dba617" aria-hidden="true"></span>
					<?php esc_html_e( 'No AI provider is connected yet. Install the plugin of your provider (for example “AI Provider for Anthropic”) and enter your API key under Settings → Connectors.', '360-orbit-seo-toolkit' ); ?>
				</p>
			<?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<p><a class="button<?php echo $connected ? '' : ' button-primary'; ?>" href="<?php echo esc_url( Wp360_Seo_Toolkit_Ai::connectors_url() ); ?>"><?php esc_html_e( 'Open Settings → Connectors', '360-orbit-seo-toolkit' ); ?></a></p>
			<?php endif; ?>
		</div>

		<form class="wp360-st-box" data-wp360-st-form data-section="ai">
			<h2><?php esc_html_e( 'AI suggestions', '360-orbit-seo-toolkit' ); ?></h2>
			<input type="hidden" name="values[enabled]" value="0">
			<label><input type="checkbox" name="values[enabled]" value="1" <?php checked( ! empty( $settings['enabled'] ) ); ?>> <?php esc_html_e( 'Show “Suggest” buttons for SEO title, description, social texts and alt texts', '360-orbit-seo-toolkit' ); ?></label>
			<p class="description"><?php esc_html_e( 'Nothing is sent without a click: not when saving, publishing, importing or in the background. A suggestion only lands in the field when you click it, and it is saved only when you save the post.', '360-orbit-seo-toolkit' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wp360-st-ai-limit"><?php esc_html_e( 'Suggestions per user and hour', '360-orbit-seo-toolkit' ); ?></label></th>
					<td>
						<input type="number" class="small-text" min="0" max="<?php echo esc_attr( (string) Wp360_Seo_Toolkit_Ai::MAX_LIMIT ); ?>" id="wp360-st-ai-limit" name="values[hourly_limit]" value="<?php echo esc_attr( (string) (int) $settings['hourly_limit'] ); ?>">
						<p class="description"><?php esc_html_e( 'Protects against unexpected costs. 0 = no limit.', '360-orbit-seo-toolkit' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to the tab "Roles" */
					esc_html__( 'Who may use AI suggestions is set in %s (default: administrators and editors).', '360-orbit-seo-toolkit' ),
					'<a href="' . esc_url( Wp360_Seo_Toolkit_Plugin::tab_url( 'roles' ) ) . '">' . esc_html__( 'Roles', '360-orbit-seo-toolkit' ) . '</a>'
				);
				?>
			</p>
			<?php Wp360_Seo_Toolkit_Admin::render_submit(); ?>
		</form>

		<div class="wp360-st-box">
			<h2><?php esc_html_e( 'Privacy and costs', '360-orbit-seo-toolkit' ); ?></h2>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'For a title or description: the post title, the text of the post, the focus keyword, the name of the website and the language go to the AI provider of the connection. For an alt text: the image and its file name.', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'Never sent: user names, email addresses, comments or other posts. For private and password-protected posts you are asked first.', '360-orbit-seo-toolkit' ); ?></li>
				<li><?php esc_html_e( 'The terms and privacy policy of your AI provider apply. A typical suggestion costs a fraction of a cent up to a few cents, depending on the model.', '360-orbit-seo-toolkit' ); ?></li>
			</ul>
			<p>
				<?php
				printf(
					/* translators: 1: number of suggestions, 2: number of errors */
					esc_html__( 'This month: %1$s suggestions, %2$s errors.', '360-orbit-seo-toolkit' ),
					esc_html( number_format_i18n( $month['requests'] ) ),
					esc_html( number_format_i18n( $month['errors'] ) )
				);
				?>
			</p>
		</div>
		<?php
	}
}
