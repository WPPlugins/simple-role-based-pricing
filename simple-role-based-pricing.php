<?php

/*
Plugin Name: Simple Role Based Pricing
Version: 2.6.0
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

define('SIMPROBA_VERSION', '2.6.0');

// Check WooCommerce
if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true ) ) {
    return;
}

// === HPOS COMPATIBILITY (obligatoire) ===
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});

require_once plugin_dir_path(__FILE__) . 'includes/core-functions.php';
simproba_debug_log('Plugin Simple Role Based Pricing chargÃ©.');

require_once plugin_dir_path( __FILE__ ) . 'includes/admin/user-pricing.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/notice.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/classes/RolePricingSettings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin/admin-settings.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/abilities.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/ai-integration.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/frontend/display.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/frontend/enqueue-scripts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/classes/PriceCalculator.php';

simproba_debug_log('Tous les fichiers inclus chargés.');

$simproba_role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
simproba_debug_log('Instance Simproba_Role_Pricing_Settings créée.');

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

// --- CONFIGURATION DU CRON (Vérification des dates) ---

// Planification au chargement si elle n'existe pas
if ( ! wp_next_scheduled( 'simproba_check_discounts_event' ) ) {
    wp_schedule_event( time(), 'hourly', 'simproba_check_discounts_event' );
}

// Action liée au CRON
add_action( 'simproba_check_discounts_event', 'simproba_process_date_discounts' );

function simproba_process_date_discounts() {
    global $wpdb;
    $table_name = esc_sql($wpdb->prefix . 'simproba_settings');
    $now = current_time( 'timestamp' );

    // On récupère toutes les règles JSON de la table simproba_settings
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $results = $wpdb->get_results( "SELECT role, rules FROM $table_name" );

    if ( $results ) {
        foreach ( $results as $row ) {
            $rules = json_decode( $row->rules, true );
            
            // On vérifie si des dates sont définies dans le JSON
            if ( ! empty( $rules['date_start'] ) || ! empty( $rules['date_end'] ) ) {
                $start_ts = ! empty( $rules['date_start'] ) ? strtotime( $rules['date_start'] ) : 0;
                $end_ts   = ! empty( $rules['date_end'] ) ? strtotime( $rules['date_end'] . ' 23:59:59' ) : PHP_INT_MAX;

                // On bascule la colonne 'enable' selon la date
                $new_status = ( $now >= $start_ts && $now <= $end_ts ) ? 'yes' : 'no';
                
                $wpdb->update( 
                    $table_name, 
                    array( 'enable' => $new_status ), 
                    array( 'role' => $row->role ) 
                );
            }
        }
    }
}

register_deactivation_hook(__FILE__, 'simproba_deactivate');

function simproba_deactivate() {
    wp_clear_scheduled_hook('simproba_check_discounts_event');
    simproba_debug_log('CRON de planification supprimé à la désactivation.');
}

register_activation_hook(__FILE__, 'simproba_activate');
function simproba_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'simproba_settings';
    $charset_collate = $wpdb->get_charset_collate();

    // Nouveau schéma v2.1.0 : Tout passe par la colonne rules (JSON)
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

    update_option('simproba_version', SIMPROBA_VERSION);
    if (!get_option('simproba_installed_date')) {
        update_option('simproba_installed_date', time());
    }
    simproba_debug_log('Migration 2.1.0 : Table mise à jour avec la colonne rules.');
}

add_filter('woocommerce_show_admin_notice', function($show, $notice_type) {
    if ($notice_type === 'update') {
        simproba_debug_log('Notification de mise à jour WooCommerce désactivée.');
        return false;
    }
    return $show;
}, 10, 2);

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
