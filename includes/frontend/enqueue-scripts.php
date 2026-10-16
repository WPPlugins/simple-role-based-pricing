<?php
defined('ABSPATH') or die('No direct access!');

add_action('admin_enqueue_scripts', 'simproba_enqueue_scripts');
function simproba_enqueue_scripts($hook) {
    $current_tab = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if ($hook !== 'woocommerce_page_wc-settings' || $current_tab !== 'role_pricing') {
        return;
    }

    $plugin_root = dirname(__DIR__, 2);
    $plugin_file = $plugin_root . '/simple-role-based-pricing.php';
    $version     = defined('SIMPROBA_VERSION') ? SIMPROBA_VERSION : '2.7.0';

    // File date added to the version: a rebuilt file is never served from the browser cache.
    $css_version = $version . '.' . (int) @filemtime($plugin_root . '/css/admin.css'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- missing file just gives version .0
    $js_version  = $version . '.' . (int) @filemtime($plugin_root . '/js/admin.js'); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

    wp_enqueue_style(
        'simproba-admin',
        plugins_url('css/admin.css', $plugin_file),
        [],
        $css_version
    );

    wp_enqueue_script(
        'simproba-admin',
        plugins_url('js/admin.js', $plugin_file),
        ['jquery'],
        $js_version,
        true
    );

    $user_id     = get_current_user_id();
    $saved_order = get_user_meta($user_id, 'simproba_blocks_order', true);
    $cat_pinned  = get_user_meta($user_id, 'simproba_categories_pinned', true);

    wp_localize_script('simproba-admin', 'srbpL10n', [
        'enable'         => __('Enable',         'simple-role-based-pricing'),
        'discount_type'  => __('Discount type',  'simple-role-based-pricing'),
        'discount_value' => __('Discount value', 'simple-role-based-pricing'),
        'fixed'          => __('Fixed amount',   'simple-role-based-pricing'),
        'percentage'     => __('Percentage',     'simple-role-based-pricing'),
        'fixed_price'    => __('Fixed price',    'simple-role-based-pricing'),
        'global'         => __('Global',         'simple-role-based-pricing'),
        'unsaved_notice' => __('You have unsaved changes for this role. Save before switching or leaving.', 'simple-role-based-pricing'),
        'unsaved_confirm'=> __('You have unsaved changes for this role. Switch anyway? Unsaved changes will be lost.', 'simple-role-based-pricing'),
        'status_inactive'  => __('Inactive',   'simple-role-based-pricing'),
        'status_active'    => __('Active',     'simple-role-based-pricing'),
        'status_scheduled' => __('Scheduled',  'simple-role-based-pricing'),
        'status_expired'   => __('Expired',    'simple-role-based-pricing'),
        'ai_generate'      => __('Generate', 'simple-role-based-pricing'),
        'ai_empty_prompt'  => __('Describe the role discount first.', 'simple-role-based-pricing'),
        'ai_checking'      => __('Checking…', 'simple-role-based-pricing'),
        'ai_ok'            => __('OK', 'simple-role-based-pricing'),
        'ai_fail'          => __('Failed', 'simple-role-based-pricing'),
        'ai_skipped'       => __('Skipped', 'simple-role-based-pricing'),
        'ai_server_error'  => __('The request failed. Try again.', 'simple-role-based-pricing'),
        'adv_saved'        => __('Saved', 'simple-role-based-pricing'),
        'adv_failed'       => __('Could not save. Try again.', 'simple-role-based-pricing'),
        'ai_confirm'       => __('Save this rule? Check the reading below first.', 'simple-role-based-pricing'),
    ]);

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only preselects a role on the screen, nothing is saved.
    $url_role = isset($_GET['simproba_role']) ? sanitize_key(wp_unslash($_GET['simproba_role'])) : '';

    wp_localize_script('simproba-admin', 'simprobaAdmin', [
        'nonce'            => wp_create_nonce('simproba_blocks_order_nonce'),
        'aiNonce'          => wp_create_nonce('simproba_ai_generate'),
        'savedOrder'       => is_array($saved_order) ? array_values($saved_order) : [],
        'categoriesPinned' => ($cat_pinned === '1'),
        'selectRole'       => $url_role,
    ]);

    simproba_debug_log('Script admin.js chargé avec srbpL10n sur la page role_pricing');
}
