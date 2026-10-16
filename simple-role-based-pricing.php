<?php

/*
Plugin Name: Simple Role Based Pricing
Version: 2.7.0
Description: A lightweight WooCommerce plugin to set custom prices or discounts for products based on user roles.
Author: tlloancy
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: simple-role-based-pricing
Domain Path: /languages
WC requires at least: 8.0
WC tested up to: 11.0
Requires Plugins: woocommerce
*/

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

define('SIMPROBA_VERSION', '2.7.0');
define('SIMPROBA_META_ROLE_PRICES', '_simproba_role_prices');

// Check WooCommerce (single site and network-activated)
$simproba_active_plugins = (array) get_option( 'active_plugins', array() );
if ( is_multisite() ) {
    $simproba_active_plugins = array_merge( $simproba_active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
}
if ( ! in_array( 'woocommerce/woocommerce.php', $simproba_active_plugins, true ) ) {
    return;
}
unset( $simproba_active_plugins );

// === HPOS COMPATIBILITY (obligatoire) ===
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});

require_once plugin_dir_path(__FILE__) . 'includes/core-functions.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/user-pricing.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/notice.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/admin-settings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/product-prices.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/csv.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/abilities.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/ai-integration.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/frontend/display.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/frontend/enqueue-scripts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/classes/PriceCalculator.php';

// AJAX — sauvegarde ordre des blocs
add_action('wp_ajax_simproba_save_blocks_order', function() {
    check_ajax_referer('simproba_blocks_order_nonce', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_die();
    }
    if (!isset($_POST['order']) || !is_string($_POST['order'])) {
        wp_die();
    }
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload; block IDs sanitized after decode.
    $raw   = wp_unslash($_POST['order']);
    $order = json_decode($raw, true);
    if (is_array($order)) {
        update_user_meta(get_current_user_id(), 'simproba_blocks_order', array_map('sanitize_text_field', $order));
        $pinned = (isset($_POST['pinned']) && sanitize_text_field(wp_unslash($_POST['pinned'])) === '1') ? '1' : '0';
        update_user_meta(get_current_user_id(), 'simproba_categories_pinned', $pinned);
    }
    wp_die();
});

/**
 * Create or update the settings table (dbDelta is idempotent).
 */
function simproba_install_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'simproba_settings';
    $charset_collate = $wpdb->get_charset_collate();

    // Schéma v2.1.0 : tout passe par la colonne rules (JSON)
    $sql = "CREATE TABLE $table_name (
        id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        role VARCHAR(50) NOT NULL,
        enable VARCHAR(3) DEFAULT 'no',
        rules LONGTEXT NOT NULL,
        post_type VARCHAR(20) NOT NULL DEFAULT 'product',
        PRIMARY KEY  (id),
        UNIQUE KEY unique_role_post_type (role, post_type)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

/**
 * Remove the debug log folder that versions before 2.6.2 created in the uploads
 * directory (it was readable from the web).
 */
function simproba_remove_legacy_log_dir() {
    $dirs = array( WP_CONTENT_DIR . '/uploads/simple-role-based-pricing' );
    $upload = wp_upload_dir( null, false );
    if ( ! empty( $upload['basedir'] ) ) {
        $dirs[] = trailingslashit( $upload['basedir'] ) . 'simple-role-based-pricing';
    }

    foreach ( array_unique( $dirs ) as $dir ) {
        if ( ! is_dir( $dir ) ) {
            continue;
        }
        wp_delete_file( $dir . '/simproba-debug.log' );
        wp_delete_file( $dir . '/index.php' );

        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }
        if ( $wp_filesystem && $wp_filesystem->is_dir( $dir ) ) {
            $wp_filesystem->rmdir( $dir ); // Not recursive: left alone if something else is in there.
        }
    }
}

/**
 * Run once after an update (activation hooks do not fire on updates).
 */
function simproba_maybe_upgrade() {
    if ( get_option( 'simproba_version' ) === SIMPROBA_VERSION ) {
        return;
    }

    simproba_install_table();

    // 2.6.2: the hourly "dates" cron is gone (the price engine checks dates itself).
    wp_clear_scheduled_hook( 'simproba_check_discounts_event' );
    simproba_remove_legacy_log_dir();
    simproba_flush_rules_cache();

    update_option( 'simproba_version', SIMPROBA_VERSION );
    if ( ! get_option( 'simproba_installed_date' ) ) {
        update_option( 'simproba_installed_date', time() );
    }
}
add_action( 'plugins_loaded', 'simproba_maybe_upgrade', 5 );

register_deactivation_hook(__FILE__, 'simproba_deactivate');

function simproba_deactivate() {
    wp_clear_scheduled_hook('simproba_check_discounts_event');
}

register_activation_hook(__FILE__, 'simproba_activate');
function simproba_activate() {
    simproba_install_table();

    update_option('simproba_version', SIMPROBA_VERSION);
    if (!get_option('simproba_installed_date')) {
        update_option('simproba_installed_date', time());
    }
}

add_filter('woocommerce_cart_needs_payment', function($needs_payment, $cart) {
    if ($cart->get_total('edit') == 0) {
        simproba_debug_log('Bypassing payment for zero-total order');
        return false;
    }
    return $needs_payment;
}, 10, 2);

add_filter('woocommerce_order_needs_payment', function($needs_payment, $order, $valid_order_statuses) {
    if ($order->get_total() == 0) {
        simproba_debug_log('Allowing zero-total order ID: %d', $order->get_id());
        return false;
    }
    return $needs_payment;
}, 10, 3);
