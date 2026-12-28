<?php

/**
 * Laeuft nur bei "Loeschen" im Plugin-Verzeichnis (nicht bei Deaktivieren).
 *
 * Immer entfernt: Einstellungen, Merker, Transients, eigene Capabilities und
 * geplante Aufgaben. SEO-Felder an Beitraegen, Terms und Benutzern sowie die
 * Tabellen der Module (Weiterleitungen, 404-Log ...) nur, wenn in den
 * Einstellungen „Beim Loeschen alle SEO-Daten entfernen“ an ist
 * (SPEC-seo-toolkit-core.md, Abschnitt 10; Entscheidung 24.11.2026).
 * Fremde Daten bleiben immer unberuehrt.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

// Free und Pro teilen sich Optionen, Tabellen und Lizenz. Ist die andere
// Variante noch installiert -- typisch: nach dem Umstieg auf Pro wird die
// inaktive Free-Version geloescht --, darf hier nichts entfernt werden.
foreach ( get_plugins() as $wp360_uninstall_basename => $wp360_uninstall_plugin ) {
	if ( WP_UNINSTALL_PLUGIN !== $wp360_uninstall_basename && '360-orbit-seo-toolkit' === $wp360_uninstall_plugin['TextDomain'] ) {
		return;
	}
}

/**
 * Entfernt die Daten der aktuellen Website.
 */
function wp360_st_uninstall_site_data() {
	global $wpdb;

	$settings   = get_option( 'wp360_st_settings', array() );
	$remove_all = is_array( $settings ) && ! empty( $settings['core']['remove_data_on_uninstall'] );

	if ( $remove_all ) {
		// Tabellen der Module (Liste aus Wp360_Seo_Toolkit_Database).
		$versions = get_option( 'wp360_st_db_versions', array() );
		foreach ( array_keys( is_array( $versions ) ? $versions : array() ) as $name ) {
			if ( 1 !== preg_match( '/^[a-z0-9_]+$/', (string) $name ) ) {
				continue;
			}
			$table = $wpdb->prefix . 'wp360_st_' . $name;
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- eigene Tabelle, Name geprueft.
		}
		// SEO-Felder (alle mit dem eigenen Praefix).
		$like = $wpdb->esc_like( '_wp360_st_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		delete_option( 'wp360_st_db_versions' );
		// Gruppen gehoeren zu den Weiterleitungen (bleiben sonst mit der Tabelle erhalten).
		delete_option( 'wp360_st_redirect_groups' );
		// Standorte (Local SEO) und der einzelne Standort.
		foreach ( get_posts( array( 'post_type' => 'wp360_st_location', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $wp360_st_location ) {
			wp_delete_post( (int) $wp360_st_location, true );
		}
		delete_option( 'wp360_st_local_location' );
	}

	delete_option( 'wp360_st_settings' );
	delete_option( 'wp360_st_migration_version' );
	delete_option( 'wp360_st_roles_seeded' );
	delete_option( 'wp360_st_self_test' );
	delete_option( 'wp360_st_conflict_notice' );
	delete_option( 'wp360_st_wizard_done' );
	delete_option( 'wp360_st_wizard_notice' );
	delete_option( 'wp360_st_sitemap_version' );
	delete_option( 'wp360_st_indexnow_sent' );
	delete_option( 'wp360_st_indexnow_log' );
	delete_option( 'wp360_st_redirect_counts' );
	delete_option( 'wp360_st_redirect_patterns' );
	delete_option( 'wp360_st_link_scan' );
	delete_option( 'wp360_st_video_scan' );
	wp_clear_scheduled_hook( 'wp360_st_link_scan' );
	wp_clear_scheduled_hook( 'wp360_st_video_scan' );
	delete_option( 'wp360_st_audit_state' );
	wp_clear_scheduled_hook( 'wp360_st_audit_step' );
	wp_clear_scheduled_hook( 'wp360_st_audit_weekly' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wp360_st_redirect_csv_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deinstallation.
	delete_option( 'wp360_st_import_run' );
	delete_option( 'wp360_st_import_last' );
	delete_option( 'wp360_st_ai_stats' );
	delete_option( 'wp360_st_wc_pages' );
	delete_option( 'wp360_st_local_pages' );
	wp_clear_scheduled_hook( 'wp360_st_local_cleanup' );
	delete_option( 'wp360_st_bulk_last' );

	foreach ( wp_roles()->roles as $role_name => $role ) {
		$role_object = get_role( $role_name );
		if ( $role_object ) {
			$role_object->remove_cap( 'wp360_st_manage' );
			$role_object->remove_cap( 'wp360_st_edit_meta' );
			$role_object->remove_cap( 'wp360_st_use_ai' );
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_wp360_st_' ) . '%', $wpdb->esc_like( '_transient_timeout_wp360_st_' ) . '%' ) );
}

/**
 * Benutzer-Meta liegt netzwerkweit in einer Tabelle; deshalb ausserhalb der Website-Schleife.
 */
function wp360_st_uninstall_user_meta() {
	global $wpdb;

	$settings = get_option( 'wp360_st_settings', array() );
	if ( is_array( $settings ) && ! empty( $settings['core']['remove_data_on_uninstall'] ) ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_wp360_st_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}
}

wp360_st_uninstall_user_meta();

if ( is_multisite() ) {
	$wp360_st_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wp360_st_site_ids as $wp360_st_site_id ) {
		switch_to_blog( (int) $wp360_st_site_id );
		wp360_st_uninstall_site_data();
		restore_current_blog();
	}
} else {
	wp360_st_uninstall_site_data();
}
