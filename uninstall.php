<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Removes the pricing rules table, the options, the per-user settings and the prices typed on products.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove what the plugin stored for the current site.
 */
function simproba_uninstall_current_site() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table owned by this plugin.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}simproba_settings" );

	delete_option( 'simproba_version' );
	foreach ( array( 'advanced_mode', 'guest_mode', 'guest_message', 'display_mode', 'multi_role', 'include_subcats', 'rules_version' ) as $simproba_option ) {
		delete_option( 'simproba_' . $simproba_option );
	}
	// Prices per role typed on products and variations.
	delete_post_meta_by_key( '_simproba_role_prices' );
	delete_option( 'simproba_installed_date' );
	wp_clear_scheduled_hook( 'simproba_check_discounts_event' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $simproba_site_id ) {
		switch_to_blog( $simproba_site_id );
		simproba_uninstall_current_site();
		restore_current_blog();
	}
} else {
	simproba_uninstall_current_site();
}

// User meta is shared across a network: remove it once.
foreach ( array( '_simproba_custom_pricing', 'simproba_blocks_order', 'simproba_categories_pinned', 'simproba_notice_dismissed' ) as $simproba_meta_key ) {
	delete_metadata( 'user', 0, $simproba_meta_key, '', true );
}

// Log folder created by versions before 2.6.2 (if the update routine never ran).
$simproba_log_dir = WP_CONTENT_DIR . '/uploads/simple-role-based-pricing';
if ( is_dir( $simproba_log_dir ) ) {
	wp_delete_file( $simproba_log_dir . '/simproba-debug.log' );
	wp_delete_file( $simproba_log_dir . '/index.php' );
	global $wp_filesystem;
	if ( empty( $wp_filesystem ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}
	if ( $wp_filesystem ) {
		$wp_filesystem->rmdir( $simproba_log_dir ); // Not recursive.
	}
}
