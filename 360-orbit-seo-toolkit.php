<?php
if ( ! defined( 'WP360_ST_TIER' ) ) {
	define( 'WP360_ST_TIER', 'free' );
}

/**
 * Plugin Name: 360 Orbit SEO Toolkit
 * Plugin URI: https://360wporbit.com/plugins/360-orbit-seo-toolkit
 * Description: SEO without ads in your dashboard: titles and meta tags, XML sitemaps, schema, redirects with a 404 monitor, content analysis for German and English, and a full import from other SEO plugins.
 * Version: 1.1.3
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: 360 WP Orbit
 * Author URI: https://360wporbit.com
 * Text Domain: 360-orbit-seo-toolkit
 * Domain Path: /languages
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Idempotent (if-defined-Guards): Free und Pro teilen sich Klassennamen UND
// diese Konstanten -- ohne Guard wuerde "Constant already defined" als
// Warnung ausgegeben, sobald beide im selben Request geladen werden. Jede
// Warnung als Ausgabe waehrend eines Aktivierungs-Requests laesst WordPress
// den Aktivierungs-Hook ueberspringen (siehe activate_plugin()).
if ( ! defined( 'WP360_ST_VERSION' ) ) {
	define( 'WP360_ST_VERSION', '1.1.3' );
}
if ( ! defined( 'WP360_ST_FILE' ) ) {
	define( 'WP360_ST_FILE', __FILE__ );
}
if ( ! defined( 'WP360_ST_DIR' ) ) {
	define( 'WP360_ST_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'WP360_ST_URL' ) ) {
	define( 'WP360_ST_URL', plugin_dir_url( __FILE__ ) );
}

// Free und Pro werden als getrennte Plugin-Ordner ausgeliefert
// ("360-orbit-seo-toolkit" und "360-orbit-seo-toolkit-pro") und teilen
// sich dieselben Klassennamen. Die Aktivierungs-/Deaktivierungs-Hooks muessen
// VOR dem class_exists-Guard registriert werden.


// Verhindert "Cannot redeclare class", falls beide Varianten dennoch im
// selben Request geladen werden.
if ( class_exists( 'Wp360_Seo_Toolkit_Orbit_Menu' ) ) {
	return;
}

/**
 * Nutzt die deutsche Uebersetzung (de_DE) auch fuer de_AT, de_CH und die
 * Formal-Varianten, wenn es dafuer keine eigene Datei gibt.
 *
 * @param string $mofile Pfad der gesuchten .mo-Datei.
 * @param string $domain Textdomain.
 * @return string
 */
if ( ! function_exists( 'wp360_st_german_mofile_fallback' ) ) {
	function wp360_st_german_mofile_fallback( $mofile, $domain ) {
		if ( '360-orbit-seo-toolkit' !== $domain || is_readable( $mofile ) ) {
			return $mofile;
		}
		if ( 0 !== strpos( basename( $mofile ), $domain . '-de_' ) ) {
			return $mofile;
		}
		$fallback = dirname( $mofile ) . '/' . $domain . '-de_DE.mo';
		return is_readable( $fallback ) ? $fallback : $mofile;
	}
}

add_filter( 'load_textdomain_mofile', 'wp360_st_german_mofile_fallback', 10, 2 );

add_action(
	'init',
	function () {
		$locale = determine_locale();
		if ( 0 !== strpos( $locale, 'de_' ) ) {
			return;
		}
		$mofile = plugin_dir_path( WP360_ST_FILE ) . 'languages/360-orbit-seo-toolkit-de_DE.mo';
		if ( is_readable( $mofile ) ) {
			load_textdomain( '360-orbit-seo-toolkit', $mofile, $locale );
		}
	}
);

// Laden und Einschalten sind getrennt (SPEC-seo-toolkit-core.md, Abschnitt 11):
// Hier werden alle Dateien eingebunden, Pro-Dateien ausschliesslich im
// Pro-Block weiter unten -- nur so erkennt `plugin:build` sie als Pro-only.
// Ob ein Modul wirkt, entscheidet Wp360_Seo_Toolkit_Plugin::init().
require_once WP360_ST_DIR . 'includes/core/class-settings.php';
require_once WP360_ST_DIR . 'includes/core/class-database.php';
require_once WP360_ST_DIR . 'includes/core/class-migrations.php';
require_once WP360_ST_DIR . 'includes/core/class-plugin.php';
require_once WP360_ST_DIR . 'includes/core/class-variables.php';
require_once WP360_ST_DIR . 'includes/core/class-variables-context.php';
require_once WP360_ST_DIR . 'includes/core/class-roles.php';
require_once WP360_ST_DIR . 'includes/core/class-admin.php';
require_once WP360_ST_DIR . 'includes/core/class-ajax.php';
require_once WP360_ST_DIR . 'includes/core/class-conflicts.php';
require_once WP360_ST_DIR . 'includes/core/class-self-test.php';
require_once WP360_ST_DIR . 'includes/core/class-overview.php';
require_once WP360_ST_DIR . 'includes/core/class-orbit-panel.php';
require_once WP360_ST_DIR . 'includes/core/class-setup-wizard.php';
require_once WP360_ST_DIR . 'includes/core/class-orbit-menu.php';
require_once WP360_ST_DIR . 'includes/meta/class-robots.php';
require_once WP360_ST_DIR . 'includes/meta/class-canonical.php';
require_once WP360_ST_DIR . 'includes/meta/class-meta-resolver.php';
require_once WP360_ST_DIR . 'includes/meta/class-fields.php';
require_once WP360_ST_DIR . 'includes/meta/class-meta.php';
require_once WP360_ST_DIR . 'includes/meta/class-social.php';
require_once WP360_ST_DIR . 'includes/meta/class-head.php';
require_once WP360_ST_DIR . 'includes/meta/class-archives.php';
require_once WP360_ST_DIR . 'includes/meta/class-settings-tab.php';
require_once WP360_ST_DIR . 'includes/meta/class-editor.php';
require_once WP360_ST_DIR . 'includes/meta/class-classic-metabox.php';
require_once WP360_ST_DIR . 'includes/meta/class-term-fields.php';
require_once WP360_ST_DIR . 'includes/meta/class-user-fields.php';
require_once WP360_ST_DIR . 'includes/meta/class-admin-bar.php';
require_once WP360_ST_DIR . 'includes/meta/class-rest.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-sitemap-builder.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-sitemap-images.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-sitemap-query.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-sitemap-cache.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-stylesheet.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-robots-txt.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-llms-txt.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-indexnow.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-html-sitemap.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-settings-tab.php';
require_once WP360_ST_DIR . 'includes/sitemaps/class-sitemaps.php';
require_once WP360_ST_DIR . 'includes/schema/class-schema-graph.php';
require_once WP360_ST_DIR . 'includes/schema/class-primary-term.php';
require_once WP360_ST_DIR . 'includes/schema/class-breadcrumbs.php';
require_once WP360_ST_DIR . 'includes/schema/class-breadcrumbs-output.php';
require_once WP360_ST_DIR . 'includes/schema/class-faq.php';
require_once WP360_ST_DIR . 'includes/schema/class-user-profiles.php';
require_once WP360_ST_DIR . 'includes/schema/class-schema-editor.php';
require_once WP360_ST_DIR . 'includes/schema/class-settings-tab.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-image.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-organization.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-person.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-website.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-webpage.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-article.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-breadcrumb.php';
require_once WP360_ST_DIR . 'includes/schema/pieces/class-piece-faq.php';
require_once WP360_ST_DIR . 'includes/schema/class-schema.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirect-matcher.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirect-patterns.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirect-pattern-rules.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirect-store.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirect-handler.php';
require_once WP360_ST_DIR . 'includes/redirects/class-slug-watcher.php';
require_once WP360_ST_DIR . 'includes/redirects/class-trash-notice.php';
require_once WP360_ST_DIR . 'includes/redirects/class-404-monitor.php';
require_once WP360_ST_DIR . 'includes/redirects/class-404-tab.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirects-tab.php';
require_once WP360_ST_DIR . 'includes/redirects/class-redirects.php';
require_once WP360_ST_DIR . 'includes/analysis/class-text-parser.php';
require_once WP360_ST_DIR . 'includes/analysis/class-keyword-matcher.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analyzer.php';
require_once WP360_ST_DIR . 'includes/analysis/class-syllables.php';
require_once WP360_ST_DIR . 'includes/analysis/class-readability.php';
require_once WP360_ST_DIR . 'includes/analysis/class-readability-de.php';
require_once WP360_ST_DIR . 'includes/analysis/class-readability-en.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analysis.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analysis-rest.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analysis-list-columns.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analysis-tab.php';
require_once WP360_ST_DIR . 'includes/analysis/class-analysis-classic.php';
require_once WP360_ST_DIR . 'includes/import/class-import-variables.php';
require_once WP360_ST_DIR . 'includes/import/class-import-mapper.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-yoast.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-rank-math.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-aioseo.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-seopress.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-tsf.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-slim-seo.php';
require_once WP360_ST_DIR . 'includes/import/sources/class-source-redirection.php';
require_once WP360_ST_DIR . 'includes/import/class-import-log.php';
require_once WP360_ST_DIR . 'includes/import/class-import-report.php';
require_once WP360_ST_DIR . 'includes/import/class-import-tab.php';
require_once WP360_ST_DIR . 'includes/import/class-import.php';
require_once WP360_ST_DIR . 'includes/ai/class-ai-prompt.php';
require_once WP360_ST_DIR . 'includes/ai/class-ai-client.php';
require_once WP360_ST_DIR . 'includes/ai/class-ai-rest.php';
require_once WP360_ST_DIR . 'includes/ai/class-ai-tab.php';
require_once WP360_ST_DIR . 'includes/ai/class-ai.php';


register_activation_hook( WP360_ST_FILE, array( 'Wp360_Seo_Toolkit_Plugin', 'activate' ) );
// Eigene Rewrite-Regeln (Sitemaps) beim Deaktivieren verwerfen; WordPress baut sie beim naechsten Aufruf ohne das Plugin neu.
register_deactivation_hook( WP360_ST_FILE, array( 'Wp360_Seo_Toolkit_Plugin', 'deactivate' ) );

// Unconditional registriert, damit das gemeinsame "360 WP Orbit"-Elternmenue
// immer erscheint.
Wp360_Seo_Toolkit_Orbit_Menu::init();


Wp360_Seo_Toolkit_Plugin::init();

// Der Updater wird IMMER geladen; init() haengt ihn nur im PRO-Build ein.
// Fester Pfad: `plugin:build --wporg` entfernt genau diese Datei.


if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WP360_ST_DIR . 'includes/core/class-cli.php';
	WP_CLI::add_command( 'seo-toolkit', 'Wp360_Seo_Toolkit_Cli' );
	WP_CLI::add_command( 'seo-toolkit self-test', 'Wp360_Seo_Toolkit_Cli_Self_Test' );
	require_once WP360_ST_DIR . 'includes/sitemaps/class-cli.php';
	WP_CLI::add_command( 'seo-toolkit sitemap', 'Wp360_Seo_Toolkit_Cli_Sitemap' );
	WP_CLI::add_command( 'seo-toolkit indexnow', 'Wp360_Seo_Toolkit_Cli_Indexnow' );
	require_once WP360_ST_DIR . 'includes/redirects/class-redirects-cli.php';
	WP_CLI::add_command( 'seo-toolkit redirects', 'Wp360_Seo_Toolkit_Cli_Redirects' );
	WP_CLI::add_command( 'seo-toolkit 404', 'Wp360_Seo_Toolkit_Cli_404' );
	require_once WP360_ST_DIR . 'includes/analysis/class-analysis-cli.php';
	WP_CLI::add_command( 'seo-toolkit analysis', 'Wp360_Seo_Toolkit_Cli_Analysis' );
	require_once WP360_ST_DIR . 'includes/import/class-import-cli.php';
	WP_CLI::add_command( 'seo-toolkit import', 'Wp360_Seo_Toolkit_Cli_Import' );
}
