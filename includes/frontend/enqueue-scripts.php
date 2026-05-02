<?php
defined('ABSPATH') or die('No direct access!');

add_action('admin_enqueue_scripts', 'simproba_enqueue_scripts');
function simproba_enqueue_scripts($hook) {
    // On récupère le tab de manière sécurisée
    $current_tab = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if ($hook === 'woocommerce_page_wc-settings' && $current_tab === 'role_pricing') {
        // 1. Chargement du script
        wp_enqueue_script(
            'simproba-admin',
            plugins_url('js/admin.js', dirname(__DIR__)),
            ['jquery'],
            '2.1.0', // Version mise à jour
            true
        );

        // 2. AJOUT ICI : Internationalisation (Objet srbpL10n)
        wp_localize_script('simproba-admin', 'srbpL10n', array(
            'global'         => esc_html__('Global', 'simple-role-based-pricing'),
            'fixed'          => esc_html__('Fixed Amount', 'simple-role-based-pricing'),
            'percentage'     => esc_html__('Percentage', 'simple-role-based-pricing'),
            'fixed_price'    => esc_html__('Fixed Price', 'simple-role-based-pricing'),
            'enable'         => esc_html__('Enable', 'simple-role-based-pricing'),
            'discount_type'  => esc_html__('Discount Type', 'simple-role-based-pricing'),
            'discount_value' => esc_html__('Discount Value', 'simple-role-based-pricing'),
        ));

        wp_enqueue_style(
            'simproba-admin',
            plugins_url('css/admin.css', dirname(__DIR__)),
            [],
            '1.0.0'
        );

        simproba_debug_log("Script admin.js chargé avec srbpL10n sur la page role_pricing");
    }
}
