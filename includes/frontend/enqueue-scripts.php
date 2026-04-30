<?php
defined('ABSPATH') or die('No direct access!');

add_action('admin_enqueue_scripts', 'simproba_enqueue_scripts');
function simproba_enqueue_scripts($hook) {
	// On récupère le tab de manière sécurisée pour calmer le validateur
    $current_tab = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
	
    if ($hook === 'woocommerce_page_wc-settings' && $current_tab === 'role_pricing') {
        wp_enqueue_script(
            'simproba-admin',
            plugins_url('js/admin.js', dirname(__DIR__)),
            ['jquery'],
            '1.0.2',
            true
        );
		wp_enqueue_style(
            'simproba-admin',
            plugins_url('css/admin.css', dirname(__DIR__)),
            [],
            '1.0.0'
        );
        simproba_debug_log("Script admin.js chargé sur la page des paramètres WooCommerce (hook: $hook)");
    }
}
