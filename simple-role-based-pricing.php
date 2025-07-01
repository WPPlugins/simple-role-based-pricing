<?php
/*
Plugin Name: Simple Role Based Pricing
Description: A lightweight plugin to set role-based pricing for WooCommerce products.
Version: 1.0.7
Requires at least: 5.0
Tested up to: 6.8
Requires PHP: 7.4
Author: tlloancy
Text Domain: simple-role-based-pricing
License: GPLv2 or later
Domain Path: /languages
*/
defined('ABSPATH') or die('No script kiddies please!');

if (!extension_loaded('mbstring')) {
    //simproba_debug_log('Erreur : l\'extension PHP mbstring est requise mais non activée.');
    add_action('admin_notices', function() {
        echo '<div class="error"><p><strong>Simple Role Based Pricing :</strong> L\'extension PHP mbstring est requise pour fonctionner correctement. Veuillez l\'activer sur votre serveur.</p></div>';
    });
    return;
}

require_once plugin_dir_path(__FILE__) . 'includes/core-functions.php';
simproba_debug_log('Plugin Simple Role Based Pricing chargé.');

if (!in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {
    simproba_debug_log('WooCommerce non actif, plugin désactivé.');
    return;
}

require_once plugin_dir_path(__FILE__) . 'includes/classes/RolePricingSettings.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/admin-settings.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/product-fields.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/bulk-actions.php';
require_once plugin_dir_path(__FILE__) . 'includes/admin/quick-edit.php';
require_once plugin_dir_path(__FILE__) . 'includes/frontend/display.php';
require_once plugin_dir_path(__FILE__) . 'includes/frontend/enqueue-scripts.php';
require_once plugin_dir_path(__FILE__) . 'includes/utils/helpers.php';
require_once plugin_dir_path(__FILE__) . 'includes/api/ajax-handlers.php';

$role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();

register_activation_hook(__FILE__, 'simproba_activate');
function simproba_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'simproba_settings';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id INT(11) UNSIGNED AUTO_INCREMENT,
        role VARCHAR(50) NOT NULL,
        post_type VARCHAR(20) NOT NULL DEFAULT 'product',
        discount_type ENUM('fixed', 'percentage', 'fixed_price') NOT NULL,
        discount_value DECIMAL(10,2) NOT NULL,
        categories TEXT DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY unique_role_post_type (role, post_type)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    add_option('simproba_version', '1.0.0');
    simproba_debug_log('Plugin activé, table créée.');
}

add_filter('woocommerce_show_admin_notice', function($show, $notice_type) {
    if ($notice_type === 'update') {
        simproba_debug_log('Notification de mise à jour WooCommerce désactivée.');
        return false;
    }
    return $show;
}, 10, 2);
