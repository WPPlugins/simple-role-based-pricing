<?php
defined('ABSPATH') or die('No direct access!');

/**
 * WordPress Abilities API (WP 6.9+).
 * No-ops on older WordPress: the init hooks never fire.
 */
add_action('wp_abilities_api_categories_init', 'simproba_register_ability_category');
add_action('wp_abilities_api_init', 'simproba_register_abilities');

/**
 * Register the ability category.
 */
function simproba_register_ability_category() {
    if (!function_exists('wp_register_ability')) {
        return;
    }
    if (!function_exists('wp_register_ability_category')) {
        return;
    }

    wp_register_ability_category(
        'role-based-pricing',
        array(
            'label'       => __('Role Based Pricing', 'simple-role-based-pricing'),
            'description' => __('Set, read, and remove WooCommerce prices per WordPress user role.', 'simple-role-based-pricing'),
        )
    );
}

/**
 * Register the three role-pricing abilities.
 */
function simproba_register_abilities() {
    if (!function_exists('wp_register_ability')) {
        return;
    }

    $item_properties = simproba_ability_rule_schema_properties();

    wp_register_ability(
        'simple-role-based-pricing/set-role-discount',
        array(
            'label'               => __('Set role discount', 'simple-role-based-pricing'),
            'description'         => __('Create or update a WooCommerce role pricing rule (percentage, fixed amount, or fixed price). Empty categories means all products. Example: set all products for role subscriber to 50% off => role=subscriber, discount_type=percentage, discount_value=50. That is an example, not a hardcoded rule — any role, type, and value work.', 'simple-role-based-pricing'),
            'category'            => 'role-based-pricing',
            'input_schema'        => array(
                'type'       => 'object',
                'properties' => array(
                    'role'           => array(
                        'type'        => 'string',
                        'description' => __('WordPress role slug to price (required).', 'simple-role-based-pricing'),
                    ),
                    'discount_type'  => array(
                        'type'        => 'string',
                        'enum'        => array('percentage', 'fixed', 'fixed_price'),
                        'description' => __('How the price is calculated: percentage off, fixed amount off, or a final fixed price.', 'simple-role-based-pricing'),
                    ),
                    'discount_value' => array(
                        'type'        => 'number',
                        'minimum'     => 0,
                        'description' => __('Discount amount. For percentage, 50 means 50% off (maximum 100).', 'simple-role-based-pricing'),
                    ),
                    'categories'     => array(
                        'type'        => 'array',
                        'items'       => array(
                            'type' => 'string',
                        ),
                        'description' => __('Optional product_cat slugs, names, or IDs. Empty or omitted = all products.', 'simple-role-based-pricing'),
                    ),
                    'date_start'     => array(
                        'type'        => 'string',
                        'description' => __('Optional start datetime (YYYY-MM-DD HH:MM or YYYY-MM-DDTHH:MM). Empty = no start.', 'simple-role-based-pricing'),
                    ),
                    'date_end'       => array(
                        'type'        => 'string',
                        'description' => __('Optional end datetime (YYYY-MM-DD HH:MM or YYYY-MM-DDTHH:MM). Empty = no end.', 'simple-role-based-pricing'),
                    ),
                    'enabled'        => array(
                        'type'        => 'boolean',
                        'default'     => true,
                        'description' => __('Whether the rule is enabled. Default true. Disabled rules are kept (not deleted).', 'simple-role-based-pricing'),
                    ),
                ),
                'required'   => array('role', 'discount_type', 'discount_value'),
            ),
            'output_schema'       => array(
                'type'       => 'object',
                'properties' => array_merge(
                    $item_properties,
                    array(
                        'message' => array(
                            'type'        => 'string',
                            'description' => __('Human-readable confirmation.', 'simple-role-based-pricing'),
                        ),
                    )
                ),
            ),
            'execute_callback'    => 'simproba_ability_set_role_discount',
            'permission_callback' => 'simproba_ability_permission',
            'meta'                => array(
                'show_in_rest' => true,
                'mcp'          => array(
                    'public' => true,
                ),
                'annotations'  => array(
                    'readonly'     => false,
                    'destructive'  => false,
                    'idempotent'   => true,
                    'instructions' => __('Example: set all products for role subscriber to 50% off => role=subscriber, discount_type=percentage, discount_value=50. This is an example, not a hardcoded rule — the ability is generic.', 'simple-role-based-pricing'),
                ),
            ),
        )
    );

    wp_register_ability(
        'simple-role-based-pricing/get-role-pricing',
        array(
            'label'               => __('Get role pricing', 'simple-role-based-pricing'),
            'description'         => __('Read existing role pricing rules from the database. Pass a role slug to filter, or omit it to list every saved rule.', 'simple-role-based-pricing'),
            'category'            => 'role-based-pricing',
            'input_schema'        => array(
                'type'       => 'object',
                'properties' => array(
                    'role' => array(
                        'type'        => 'string',
                        'description' => __('Optional WordPress role slug. Omit to list every saved rule.', 'simple-role-based-pricing'),
                    ),
                ),
            ),
            'output_schema'       => array(
                'type'       => 'object',
                'properties' => array(
                    'roles' => array(
                        'type'        => 'array',
                        'items'       => array(
                            'type'       => 'object',
                            'properties' => $item_properties,
                        ),
                        'description' => __('Existing role pricing rules only (roles with no saved row are omitted).', 'simple-role-based-pricing'),
                    ),
                ),
            ),
            'execute_callback'    => 'simproba_ability_get_role_pricing',
            'permission_callback' => 'simproba_ability_permission',
            'meta'                => array(
                'show_in_rest' => true,
                'mcp'          => array(
                    'public' => true,
                ),
                'annotations'  => array(
                    'readonly'     => true,
                    'destructive'  => false,
                    'idempotent'   => true,
                    'instructions' => __('Read saved role pricing. Optional input: role=subscriber. Omit role to list every existing rule.', 'simple-role-based-pricing'),
                ),
            ),
        )
    );

    wp_register_ability(
        'simple-role-based-pricing/remove-role-discount',
        array(
            'label'               => __('Remove role discount', 'simple-role-based-pricing'),
            'description'         => __('Delete the saved pricing rule for a WordPress user role. The role itself is not removed.', 'simple-role-based-pricing'),
            'category'            => 'role-based-pricing',
            'input_schema'        => array(
                'type'       => 'object',
                'properties' => array(
                    'role' => array(
                        'type'        => 'string',
                        'description' => __('WordPress role slug whose pricing rule should be deleted (required).', 'simple-role-based-pricing'),
                    ),
                ),
                'required'   => array('role'),
            ),
            'output_schema'       => array(
                'type'       => 'object',
                'properties' => array(
                    'role'    => array(
                        'type'        => 'string',
                        'description' => __('Role slug that was targeted.', 'simple-role-based-pricing'),
                    ),
                    'removed' => array(
                        'type'        => 'boolean',
                        'description' => __('True when a database row was deleted.', 'simple-role-based-pricing'),
                    ),
                    'message' => array(
                        'type'        => 'string',
                        'description' => __('Human-readable confirmation.', 'simple-role-based-pricing'),
                    ),
                ),
            ),
            'execute_callback'    => 'simproba_ability_remove_role_discount',
            'permission_callback' => 'simproba_ability_permission',
            'meta'                => array(
                'show_in_rest' => true,
                'mcp'          => array(
                    'public' => true,
                ),
                'annotations'  => array(
                    'readonly'     => false,
                    'destructive'  => true,
                    'idempotent'   => true,
                    'instructions' => __('Delete the pricing rule for a role, e.g. role=subscriber. Does not delete the WordPress role.', 'simple-role-based-pricing'),
                ),
            ),
        )
    );
}

/**
 * Shared output properties for a role pricing rule.
 *
 * @return array
 */
function simproba_ability_rule_schema_properties() {
    return array(
        'role'           => array(
            'type'        => 'string',
            'description' => __('WordPress role slug.', 'simple-role-based-pricing'),
        ),
        'role_label'     => array(
            'type'        => 'string',
            'description' => __('Human-readable role name.', 'simple-role-based-pricing'),
        ),
        'enabled'        => array(
            'type'        => 'boolean',
            'description' => __('Whether the rule is enabled.', 'simple-role-based-pricing'),
        ),
        'discount_type'  => array(
            'type'        => 'string',
            'description' => __('percentage, fixed, or fixed_price.', 'simple-role-based-pricing'),
        ),
        'discount_value' => array(
            'type'        => 'number',
            'description' => __('Stored discount value.', 'simple-role-based-pricing'),
        ),
        'apply_to'       => array(
            'type'        => 'string',
            'description' => __('all or categories.', 'simple-role-based-pricing'),
        ),
        'categories'     => array(
            'type'        => 'array',
            'items'       => array(
                'type'       => 'object',
                'properties' => array(
                    'id'   => array(
                        'type'        => 'integer',
                        'description' => __('product_cat term ID.', 'simple-role-based-pricing'),
                    ),
                    'name' => array(
                        'type'        => 'string',
                        'description' => __('Category name.', 'simple-role-based-pricing'),
                    ),
                ),
            ),
            'description' => __('Selected product categories. Empty when the rule applies to all products.', 'simple-role-based-pricing'),
        ),
        'date_start'     => array(
            'type'        => 'string',
            'description' => __('Start datetime, or empty.', 'simple-role-based-pricing'),
        ),
        'date_end'       => array(
            'type'        => 'string',
            'description' => __('End datetime, or empty.', 'simple-role-based-pricing'),
        ),
    );
}

/**
 * Permission: shop managers and administrators.
 *
 * @return bool
 */
function simproba_ability_permission() {
    return current_user_can('manage_woocommerce');
}

/**
 * Validate a role slug against wp_roles().
 *
 * @param string $role Role slug.
 * @return string|WP_Error Sanitized slug or error listing valid slugs.
 */
function simproba_ability_validate_role($role) {
    $role  = sanitize_key((string) $role);
    $roles = wp_roles()->get_names();
    if ($role === '' || !isset($roles[$role])) {
        return new WP_Error(
            'invalid_role',
            sprintf(
                /* translators: %s: comma-separated list of role slugs */
                __('Unknown role. Valid slugs: %s', 'simple-role-based-pricing'),
                implode(', ', array_keys($roles))
            )
        );
    }
    return $role;
}

/**
 * Resolve product_cat identifiers (ID, slug, or name) to term objects.
 *
 * @param array $raw_list List of strings.
 * @return array|WP_Error Array of WP_Term.
 */
function simproba_ability_resolve_categories($raw_list) {
    $terms = array();
    $seen  = array();

    foreach ($raw_list as $raw) {
        $raw = is_numeric($raw) ? (string) (int) $raw : sanitize_text_field((string) $raw);
        $raw = trim($raw);
        if ($raw === '') {
            continue;
        }

        $term = null;
        if (ctype_digit($raw)) {
            $term = get_term_by('id', (int) $raw, 'product_cat');
        }
        if (!$term) {
            $term = get_term_by('slug', $raw, 'product_cat');
        }
        if (!$term) {
            $term = get_term_by('name', $raw, 'product_cat');
        }
        if (!$term || is_wp_error($term)) {
            return new WP_Error(
                'invalid_category',
                sprintf(
                    /* translators: %s: category identifier that could not be resolved */
                    __('Unknown product category: %s. Use a product_cat ID, slug, or name.', 'simple-role-based-pricing'),
                    $raw
                )
            );
        }

        if (!isset($seen[$term->term_id])) {
            $seen[$term->term_id] = true;
            $terms[]              = $term;
        }
    }

    return $terms;
}

/**
 * Normalize an optional datetime string.
 *
 * @param string $value Raw value.
 * @param string $field Field name for errors.
 * @return string|WP_Error
 */
function simproba_ability_normalize_datetime($value, $field) {
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $value)) {
        return str_replace('T', ' ', $value);
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }

    return new WP_Error(
        'invalid_date',
        sprintf(
            /* translators: %s: field name (date_start or date_end) */
            __('Invalid %s. Use YYYY-MM-DD HH:MM or YYYY-MM-DDTHH:MM.', 'simple-role-based-pricing'),
            $field
        )
    );
}

/**
 * Format a stored rule for ability output.
 *
 * @param string $role   Role slug.
 * @param string $enable yes|no.
 * @param array  $rules  Decoded rules JSON.
 * @return array
 */
function simproba_ability_format_rule($role, $enable, $rules) {
    $roles  = wp_roles()->get_names();
    $global = (isset($rules['global']) && is_array($rules['global'])) ? $rules['global'] : array();
    $raw    = (isset($rules['categories']) && is_array($rules['categories'])) ? $rules['categories'] : array();

    $categories = array();
    foreach ($raw as $cat_id => $data_or_id) {
        $term_id = is_array($data_or_id) ? (int) $cat_id : (int) $data_or_id;
        if ($term_id <= 0) {
            continue;
        }
        $term = get_term($term_id, 'product_cat');
        $categories[] = array(
            'id'   => $term_id,
            'name' => ($term && !is_wp_error($term)) ? $term->name : (string) $term_id,
        );
    }

    $discount_type  = isset($global['discount_type']) ? (string) $global['discount_type'] : 'percentage';
    $discount_value = isset($global['discount_value']) ? (float) $global['discount_value'] : 0.0;

    return array(
        'role'           => $role,
        'role_label'     => isset($roles[$role]) ? (string) $roles[$role] : $role,
        'enabled'        => ($enable === 'yes'),
        'discount_type'  => $discount_type,
        'discount_value' => $discount_value,
        'apply_to'       => empty($raw) ? 'all' : 'categories',
        'categories'     => $categories,
        'date_start'     => isset($global['date_start']) ? (string) $global['date_start'] : '',
        'date_end'       => isset($global['date_end']) ? (string) $global['date_end'] : '',
    );
}

/**
 * Persist a role pricing rule (REPLACE INTO). Shared by abilities and the AI field.
 *
 * @param string $role   Role slug.
 * @param string $enable yes|no.
 * @param array  $rules  Rules array (global + categories).
 * @return true|WP_Error
 */
function simproba_write_role_pricing_rule($role, $enable, $rules) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table owned by this plugin; the rules cache is flushed right after.
    $result = $wpdb->query($wpdb->prepare(
        "REPLACE INTO " . $wpdb->prefix . "simproba_settings (role, enable, post_type, rules)
         VALUES (%s, %s, %s, %s)",
        $role,
        $enable,
        'product',
        wp_json_encode($rules)
    ));

    simproba_flush_rules_cache();

    if ($result === false) {
        return new WP_Error(
            'db_error',
            __('Could not save the pricing rule.', 'simple-role-based-pricing')
        );
    }

    return true;
}

/**
 * Execute: create or update a role pricing rule.
 *
 * @param array $input Ability input.
 * @return array|WP_Error
 */
function simproba_ability_set_role_discount($input) {
    $input = is_array($input) ? $input : array();

    $role = simproba_ability_validate_role(isset($input['role']) ? $input['role'] : '');
    if (is_wp_error($role)) {
        return $role;
    }

    $discount_type = sanitize_text_field(isset($input['discount_type']) ? $input['discount_type'] : '');
    if (!in_array($discount_type, array('percentage', 'fixed', 'fixed_price'), true)) {
        return new WP_Error(
            'invalid_discount',
            __('discount_type must be percentage, fixed, or fixed_price.', 'simple-role-based-pricing')
        );
    }

    $discount_value = isset($input['discount_value']) ? (float) $input['discount_value'] : 0.0;
    if (!is_finite($discount_value) || $discount_value < 0) {
        return new WP_Error(
            'invalid_discount',
            __('discount_value must be 0 or greater.', 'simple-role-based-pricing')
        );
    }
    if ($discount_type === 'percentage' && $discount_value > 100) {
        return new WP_Error(
            'invalid_discount',
            __('Percentage discount_value cannot be greater than 100.', 'simple-role-based-pricing')
        );
    }

    $raw_categories = array();
    if (isset($input['categories']) && is_array($input['categories'])) {
        $raw_categories = $input['categories'];
    }
    $terms = simproba_ability_resolve_categories($raw_categories);
    if (is_wp_error($terms)) {
        return $terms;
    }

    $date_start = simproba_ability_normalize_datetime(isset($input['date_start']) ? $input['date_start'] : '', 'date_start');
    if (is_wp_error($date_start)) {
        return $date_start;
    }
    $date_end = simproba_ability_normalize_datetime(isset($input['date_end']) ? $input['date_end'] : '', 'date_end');
    if (is_wp_error($date_end)) {
        return $date_end;
    }

    if ($date_start !== '' && $date_end !== '' && strtotime($date_end) !== false && strtotime($date_start) !== false && strtotime($date_end) < strtotime($date_start)) {
        return new WP_Error(
            'invalid_date',
            __('date_end must not be before date_start.', 'simple-role-based-pricing')
        );
    }

    $enabled = true;
    if (array_key_exists('enabled', $input)) {
        $enabled = (bool) $input['enabled'];
    }
    $enable = $enabled ? 'yes' : 'no';

    $final_categories = array();
    foreach ($terms as $term) {
        $final_categories[(string) $term->term_id] = array(
            'type' => 'global',
        );
    }

    $rules = array(
        'global'     => array(
            'discount_type'  => $discount_type,
            'discount_value' => $discount_value,
            'date_start'     => sanitize_text_field($date_start),
            'date_end'       => sanitize_text_field($date_end),
        ),
        'categories' => $final_categories,
    );

    $written = simproba_write_role_pricing_rule($role, $enable, $rules);
    if (is_wp_error($written)) {
        return $written;
    }

    $formatted            = simproba_ability_format_rule($role, $enable, $rules);
    $formatted['message'] = sprintf(
        /* translators: %s: role display name */
        __('Pricing rule saved for role %s.', 'simple-role-based-pricing'),
        $formatted['role_label']
    );

    return $formatted;
}

/**
 * Execute: read existing role pricing rules.
 *
 * @param array $input Ability input.
 * @return array|WP_Error
 */
function simproba_ability_get_role_pricing($input) {
    $input = is_array($input) ? $input : array();
    $role  = isset($input['role']) ? sanitize_key((string) $input['role']) : '';

    if ($role !== '') {
        $valid = simproba_ability_validate_role($role);
        if (is_wp_error($valid)) {
            return $valid;
        }
        $role = $valid;
    }

    global $wpdb;
    if ($role !== '') {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table owned by this plugin.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT role, enable, rules FROM " . $wpdb->prefix . "simproba_settings WHERE post_type = %s AND role = %s",
            'product',
            $role
        ));
    } else {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table owned by this plugin.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT role, enable, rules FROM " . $wpdb->prefix . "simproba_settings WHERE post_type = %s",
            'product'
        ));
    }

    $items = array();
    if ($rows) {
        foreach ($rows as $row) {
            $rules = $row->rules ? json_decode($row->rules, true) : array();
            if (!is_array($rules)) {
                $rules = array();
            }
            $items[] = simproba_ability_format_rule($row->role, $row->enable ?: 'no', $rules);
        }
    }

    return array(
        'roles' => $items,
    );
}

/**
 * Execute: delete a role pricing rule.
 *
 * @param array $input Ability input.
 * @return array|WP_Error
 */
function simproba_ability_remove_role_discount($input) {
    $input = is_array($input) ? $input : array();
    $role  = simproba_ability_validate_role(isset($input['role']) ? $input['role'] : '');
    if (is_wp_error($role)) {
        return $role;
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'simproba_settings';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table owned by this plugin; the rules cache is flushed right after.
    $deleted    = $wpdb->delete($table_name, array('role' => $role, 'post_type' => 'product'), array('%s', '%s'));
    simproba_flush_rules_cache();

    $removed = ($deleted !== false && (int) $deleted > 0);

    return array(
        'role'    => $role,
        'removed' => $removed,
        'message' => $removed
            ? sprintf(
                /* translators: %s: role slug */
                __('Pricing rule removed for role %s.', 'simple-role-based-pricing'),
                $role
            )
            : sprintf(
                /* translators: %s: role slug */
                __('No pricing rule was stored for role %s.', 'simple-role-based-pricing'),
                $role
            ),
    );
}
