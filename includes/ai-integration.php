<?php
defined('ABSPATH') or die('No direct access!');

/**
 * Optional AI field on WooCommerce → Settings → Role Based Pricing.
 * Uses wp_ai_client_prompt() when the WordPress AI plugin / WP 7.0 client is present.
 * The page stays usable if those functions do not exist.
 */

/**
 * True when a prompt client is available (connector may still be missing).
 *
 * @return bool
 */
function simproba_ai_is_available() {
    if (function_exists('wp_supports_ai') && wp_supports_ai()) {
        return true;
    }
    return function_exists('wp_ai_client_prompt');
}

/**
 * AJAX: one Generate health-check step (connector, parse, or save).
 */
add_action('wp_ajax_simproba_ai_run_check', 'simproba_ajax_ai_run_check');

/**
 * Dispatch one sequential check. Response shape matches Chronofresh:
 * success + { status: ok|fail, detail, ... }.
 */
function simproba_ajax_ai_run_check() {
    check_ajax_referer('simproba_ai_generate', 'nonce');

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(array(
            'message' => __('Permission denied.', 'simple-role-based-pricing'),
        ));
    }

    $check = isset($_POST['check']) ? sanitize_key(wp_unslash($_POST['check'])) : '';

    switch ($check) {
        case 'connector':
            wp_send_json_success(simproba_ai_check_connector());
            break;
        case 'parse':
            $prompt       = isset($_POST['prompt']) ? sanitize_textarea_field(wp_unslash($_POST['prompt'])) : '';
            $current_role = isset($_POST['current_role']) ? sanitize_key(wp_unslash($_POST['current_role'])) : '';
            wp_send_json_success(simproba_ai_check_parse($prompt, $current_role));
            break;
        case 'save':
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded, then validated by simproba_ability_set_role_discount().
            $raw_payload = isset($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
            wp_send_json_success(simproba_ai_check_save($raw_payload));
            break;
        default:
            wp_send_json_error(array(
                'message' => __('Unknown check.', 'simple-role-based-pricing'),
            ));
    }
}

/**
 * Step 1: AI plugin / prompt client is present and a connector is ready.
 *
 * @return array
 */
function simproba_ai_check_connector() {
    if (function_exists('wp_supports_ai')) {
        if (wp_supports_ai()) {
            return array(
                'status' => 'ok',
                'detail' => __('AI connector is ready.', 'simple-role-based-pricing'),
            );
        }
        return array(
            'status' => 'fail',
            'detail' => __('Install the AI plugin and a connector (Settings → Connectors).', 'simple-role-based-pricing'),
        );
    }

    if (function_exists('wp_ai_client_prompt')) {
        return array(
            'status' => 'ok',
            'detail' => __('AI prompt client is available.', 'simple-role-based-pricing'),
        );
    }

    return array(
        'status' => 'fail',
        'detail' => __('Install the AI plugin and a connector (Settings → Connectors).', 'simple-role-based-pricing'),
    );
}

/**
 * Step 2: prompt → JSON {role, discount_type, discount_value, ...}.
 *
 * @param string $prompt       Sanitised sentence typed by the manager.
 * @param string $current_role Role slug selected on the screen (fallback).
 * @return array
 */
function simproba_ai_check_parse($prompt, $current_role) {
    if (!function_exists('wp_ai_client_prompt')) {
        return array(
            'status' => 'fail',
            'detail' => __('Install the AI plugin and a connector (Settings → Connectors).', 'simple-role-based-pricing'),
        );
    }

    // A rule sentence is short: cap it to keep provider cost and prompt size bounded.
    $prompt = function_exists('mb_substr') ? mb_substr($prompt, 0, 500) : substr($prompt, 0, 500);
    if ($prompt === '') {
        return array(
            'status' => 'fail',
            'detail' => __('Describe the role discount first.', 'simple-role-based-pricing'),
        );
    }

    // Each reading is a paid call to the AI provider: cap how often one account can ask.
    $limit_key = 'simproba_ai_rl_' . get_current_user_id();
    $used      = (int) get_transient($limit_key);
    if ($used >= 20) {
        return array(
            'status' => 'fail',
            'detail' => __('Too many requests. Try again in a few minutes.', 'simple-role-based-pricing'),
        );
    }
    set_transient($limit_key, $used + 1, 10 * MINUTE_IN_SECONDS);

    $payload = simproba_ai_extract_rule_from_prompt($prompt, $current_role);

    if (is_wp_error($payload)) {
        return array(
            'status' => 'fail',
            'detail' => $payload->get_error_message(),
        );
    }

    $bits = array(
        isset($payload['role']) ? (string) $payload['role'] : '',
        isset($payload['discount_type']) ? (string) $payload['discount_type'] : '',
        isset($payload['discount_value']) ? (string) $payload['discount_value'] : '',
    );

    return array(
        'status'  => 'ok',
        'detail'  => implode(' · ', array_filter($bits)),
        'payload' => $payload,
    );
}

/**
 * Step 3: write the rule via the same helper as the abilities.
 *
 * @param mixed $raw Payload from the request (JSON string or array), validated below.
 * @return array
 */
function simproba_ai_check_save($raw) {
    if (is_array($raw)) {
        $payload = $raw;
    } else {
        $payload = json_decode((string) $raw, true);
    }

    if (!is_array($payload)) {
        return array(
            'status' => 'fail',
            'detail' => __('Nothing to save. Parse the sentence first.', 'simple-role-based-pricing'),
        );
    }

    // A zero fixed price would make the products free: set that one by hand, not from a sentence.
    if (isset($payload['discount_type']) && $payload['discount_type'] === 'fixed_price'
        && (!isset($payload['discount_value']) || (float) $payload['discount_value'] <= 0)) {
        return array(
            'status' => 'fail',
            'detail' => __('A fixed price of zero is not saved from a sentence. Set it by hand if you really want free products.', 'simple-role-based-pricing'),
        );
    }

    $saved = simproba_ability_set_role_discount($payload);
    if (is_wp_error($saved)) {
        return array(
            'status' => 'fail',
            'detail' => $saved->get_error_message(),
        );
    }

    return array(
        'status' => 'ok',
        'detail' => isset($saved['message']) ? (string) $saved['message'] : '',
        'role'   => isset($saved['role']) ? (string) $saved['role'] : '',
    );
}

/**
 * Ask the AI for a JSON rule, then normalize it for simproba_ability_set_role_discount().
 *
 * @param string $prompt       Manager sentence.
 * @param string $current_role Currently selected role slug (fallback).
 * @return array|WP_Error
 */
function simproba_ai_extract_rule_from_prompt($prompt, $current_role) {
    $roles = wp_roles()->get_names();
    $role_lines = array();
    foreach ($roles as $slug => $label) {
        $role_lines[] = $slug . ' (' . $label . ')';
    }

    $cat_slugs = array();
    $terms     = get_terms(array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
        'number'     => 100,
    ));
    if (!is_wp_error($terms) && is_array($terms)) {
        foreach ($terms as $term) {
            $cat_slugs[] = $term->slug;
        }
    }

    $fallback = ($current_role !== '' && isset($roles[$current_role])) ? $current_role : '';

    $full_prompt  = "You extract a WooCommerce role-based pricing rule from a shop manager's sentence.\n";
    $full_prompt .= 'Valid role slugs (use the slug, not the label): ' . implode(', ', $role_lines) . "\n";
    $full_prompt .= "Valid discount_type values: percentage, fixed, fixed_price.\n";
    $full_prompt .= "percentage: discount_value is 0–100 (50 means 50% off). fixed: amount off in store currency. fixed_price: the customer pays exactly that amount.\n";
    if (!empty($cat_slugs)) {
        $full_prompt .= 'Optional product_cat slugs: ' . implode(', ', $cat_slugs) . "\n";
    }
    $full_prompt .= "Omit categories, or use an empty array, when the rule applies to all products.\n";
    if ($fallback !== '') {
        $full_prompt .= 'If the sentence does not name a role, use this slug: ' . $fallback . "\n";
    }
    $full_prompt .= "enabled defaults to true.\n";
    $full_prompt .= "User request:\n" . $prompt . "\n\n";
    $full_prompt .= "Return ONLY a JSON object, no markdown, no explanation, no backticks:\n";
    $full_prompt .= '{"role":"<slug>","discount_type":"percentage","discount_value":50,"categories":[],"date_start":"","date_end":"","enabled":true}';

    $raw = wp_ai_client_prompt($full_prompt)->generate_text();

    if (is_wp_error($raw)) {
        $error_code = $raw->get_error_code();
        if (in_array($error_code, array('no_provider', 'provider_not_configured', 'unsupported'), true)) {
            return new WP_Error(
                'no_connector',
                __('Install the AI plugin and a connector (Settings → Connectors).', 'simple-role-based-pricing')
            );
        }
        return new WP_Error(
            'ai_failed',
            sprintf(
                /* translators: %s: error message returned by the AI provider */
                __('AI request failed: %s', 'simple-role-based-pricing'),
                $raw->get_error_message()
            )
        );
    }

    return simproba_ai_parse_rule_json($raw);
}

/**
 * Parse model output into the ability input shape.
 *
 * @param string $raw Raw model text.
 * @return array|WP_Error
 */
function simproba_ai_parse_rule_json($raw) {
    $raw = trim((string) $raw);
    $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw);
    $raw = preg_replace('/\s*```$/', '', $raw);

    $data = json_decode($raw, true);

    if (!is_array($data) && preg_match('/\{.*\}/s', $raw, $match)) {
        $data = json_decode($match[0], true);
    }

    if (is_array($data) && isset($data[0]) && is_array($data[0])) {
        $data = $data[0];
    }

    if (is_array($data)) {
        foreach (array('rule', 'data', 'result') as $wrap) {
            if (isset($data[$wrap]) && is_array($data[$wrap]) && isset($data[$wrap]['role'])) {
                $data = $data[$wrap];
                break;
            }
        }
    }

    if (!is_array($data) || empty($data['role']) || empty($data['discount_type']) || !isset($data['discount_value'])) {
        return new WP_Error(
            'invalid_json',
            __('The AI returned an unexpected response. Please try again.', 'simple-role-based-pricing')
        );
    }

    if (isset($data['categories']) && is_string($data['categories'])) {
        $data['categories'] = array_values(array_filter(array_map('trim', explode(',', $data['categories']))));
    }
    if (!isset($data['categories']) || !is_array($data['categories'])) {
        $data['categories'] = array();
    }

    if (isset($data['enabled']) && is_string($data['enabled'])) {
        $data['enabled'] = in_array(strtolower($data['enabled']), array('1', 'true', 'yes'), true);
    }

    if (isset($data['date_start']) && !is_string($data['date_start'])) {
        $data['date_start'] = '';
    }
    if (isset($data['date_end']) && !is_string($data['date_end'])) {
        $data['date_end'] = '';
    }

    return $data;
}
