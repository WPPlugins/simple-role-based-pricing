<?php
defined('ABSPATH') or die('No direct access!');

add_filter('woocommerce_get_settings_pages', 'simproba_add_settings_page', 30);

function simproba_add_settings_page($settings) {
    if (!class_exists('Simproba_Settings_Role_Pricing', false)) {
    class Simproba_Settings_Role_Pricing extends WC_Settings_Page {
        public function __construct() {
            $this->id = 'role_pricing';
            $this->label = esc_html__('Role Based Pricing', 'simple-role-based-pricing');
            parent::__construct();
        }

        public function get_settings() {
            $roles = wp_roles()->get_names();
            $settings = array(
                array(
                    'title' => esc_html__('Role Based Pricing Settings', 'simple-role-based-pricing'),
                    'type'  => 'title',
                    'id'    => 'simproba_settings',
                    'desc'  => esc_html__('Configure global pricing rules for user roles.', 'simple-role-based-pricing'),
                ),
                array(
                    'title'    => esc_html__('Select Role', 'simple-role-based-pricing'),
                    'id'       => 'simproba_role_selector',
                    'type'     => 'select',
                    'options'  => array_combine(array_keys($roles), array_map('esc_html', $roles)),
                    'desc'     => esc_html__('Choose the user role you want to configure pricing for.', 'simple-role-based-pricing'),
                    'css'      => 'width: 240px;',
                    'class'    => 'wc-enhanced-select',
                ),
                array(
                    'title'    => esc_html__('Apply To', 'simple-role-based-pricing'),
                    'id'       => 'simproba_apply_to',
                    'type'     => 'select',
                    'options'  => [
                        'all'        => __('All Products', 'simple-role-based-pricing'),
                        'categories' => __('Specific Categories', 'simple-role-based-pricing'),
                    ],
                    'desc'     => esc_html__('Apply this pricing rule to all products or only specific categories.', 'simple-role-based-pricing'),
                    'css'      => 'width: 240px;',
                ),
                array(
                    'type' => 'sectionend',
                    'id'   => 'simproba_settings',
                ),
            );
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce settings page convention (woocommerce_get_settings_{id}).
            return apply_filters('woocommerce_get_settings_' . $this->id, $settings);
        }

        public function output() {
            global $wpdb;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table owned by this plugin; read once per screen load.
            $db_settings = $wpdb->get_results($wpdb->prepare(
                "SELECT role, enable, rules FROM " . $wpdb->prefix . "simproba_settings WHERE post_type = %s",
                'product'
            ));

            $db_settings_map = [];
            foreach ($db_settings as $setting) {
                $rules = $setting->rules ? json_decode($setting->rules, true) : []; // On définit $rules ici
                $db_settings_map[$setting->role] = [
                    'enable'         => $setting->enable ?: 'no',
                    'rules'          => $rules, // ON RÉCUPÈRE LES RÈGLES ICI
                    // On extrait les valeurs pour le JS et les inputs hidden
                    'discount_type'  => $rules['global']['discount_type'] ?? 'percentage',
                    'discount_value' => $rules['global']['discount_value'] ?? 0,
                    'apply_to'       => !empty($rules['categories']) ? 'categories' : 'all',
                    'categories'     => $rules['categories'] ?? []
                ];
            }

            $roles = wp_roles()->get_names();

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag after a redirect, nothing is changed.
            if (isset($_GET['simproba_ai_saved']) && sanitize_text_field(wp_unslash($_GET['simproba_ai_saved'])) === '1' && current_user_can('manage_woocommerce')) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, used only to name the role in the notice.
                $saved_role  = isset($_GET['simproba_role']) ? sanitize_key(wp_unslash($_GET['simproba_role'])) : '';
                $saved_label = ($saved_role !== '' && isset($roles[$saved_role])) ? $roles[$saved_role] : '';
                echo '<div class="notice notice-success is-dismissible"><p>';
                if ($saved_label !== '') {
                    echo esc_html(sprintf(
                        /* translators: %s: role display name */
                        __('Pricing rule saved for role %s.', 'simple-role-based-pricing'),
                        $saved_label
                    ));
                } else {
                    echo esc_html__('Pricing rule saved.', 'simple-role-based-pricing');
                }
                echo '</p></div>';
            }

            parent::output();
            ?>
            <div id="simproba_enable_container"></div>
            <div id="simproba-unsaved-notice" class="simproba-unsaved-notice" hidden aria-live="polite"></div>
            <?php

            $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
            $category_options = [];
            if (!is_wp_error($categories)) {
                foreach ($categories as $category) {
                    $category_options[$category->term_id] = $category->name;
                }
            }
            foreach ($roles as $role => $name) :
                            $vals = isset($db_settings_map[$role]) ? $db_settings_map[$role] : [];
                            $rules = isset($vals['rules']) ? $vals['rules'] : [];
                            $global_planning = $rules['global'] ?? [];
                        ?>
                <input type="hidden" name="simproba_enable_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['enable'] ?? 'no'); ?>">
                <input type="hidden" name="simproba_discount_type_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_type'] ?? 'percentage'); ?>">
                <input type="hidden" name="simproba_discount_value_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_value'] ?? 0); ?>">
                <input type="hidden" name="simproba_apply_to_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['apply_to'] ?? 'all'); ?>">
                <input type="hidden" name="simproba_categories_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr(wp_json_encode($vals['categories'] ?? [])); ?>">

                <!-- CRUCIAL : On ajoute le champ rules pour que le JS puisse le lire -->
                <?php 
                // On s'assure que le statut 'enable' de la DB est inclus dans l'objet envoyé au JS
                $rules_with_enable = $rules;
                $rules_with_enable['enable'] = $vals['enable'] ?? 'no';
                ?>
                <input type="hidden" name="simproba_rules_<?php echo esc_attr($role); ?>" value='<?php echo esc_attr(wp_json_encode($rules_with_enable)); ?>'>

                <input type="hidden" name="simproba_date_start_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($global_planning['date_start'] ?? ''); ?>">
                <input type="hidden" name="simproba_date_end_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($global_planning['date_end'] ?? ''); ?>">
            <?php endforeach; ?>
            <?php wp_nonce_field('simproba_settings_nonce', 'simproba_settings_nonce_field'); ?>

            <?php
            /* ================================================
               WORKSPACE
            ================================================ */
            $user_id     = get_current_user_id();
            $saved_order = get_user_meta($user_id, 'simproba_blocks_order', true);
            $saved_order = is_array($saved_order) ? $saved_order : [];

            $default_blocks = [
                'simproba-block-categories',
                'simproba-block-planning',
                'simproba-block-individual',
                'simproba-block-advanced',
                'simproba-block-overview',
                'simproba-block-ai',
                'simproba-block-layout',
            ];

            $blocks = [
                'simproba-block-planning' => [
                    'title'   => esc_html__('Planning', 'simple-role-based-pricing'),
                    'id'      => 'simproba_planning_container_block',
                ],
                'simproba-block-categories' => [
                    'title'   => esc_html__('All Products', 'simple-role-based-pricing'),
                    'id'      => 'simproba_categories_container_block',
                ],
                'simproba-block-individual' => [
                    'title'   => esc_html__('Individual user pricing', 'simple-role-based-pricing'),
                    'id'      => 'simproba_individual_container_block',
                ],
                'simproba-block-advanced' => [
                    'title'   => esc_html__('Advanced options', 'simple-role-based-pricing'),
                    'id'      => 'simproba_advanced_container_block',
                ],
                'simproba-block-overview' => [
                    'title'   => esc_html__('Overview', 'simple-role-based-pricing'),
                    'id'      => 'simproba_overview_container_block',
                ],
                'simproba-block-ai' => [
                    'title'   => esc_html__('Generate with AI', 'simple-role-based-pricing'),
                    'id'      => 'simproba_ai_container_block',
                ],
                'simproba-block-layout' => [
                    'title'   => esc_html__('Page layout map', 'simple-role-based-pricing'),
                    'id'      => 'simproba_layout_container_block',
                ],
            ];

            $block_order = !empty($saved_order) ? $saved_order : $default_blocks;
            $block_order = array_values(array_filter($block_order, function ($id) use ($blocks) {
                return $id !== 'simproba-block-config' && isset($blocks[$id]);
            }));
            foreach ($default_blocks as $block_id) {
                if (!in_array($block_id, $block_order, true)) {
                    $block_order[] = $block_id;
                }
            }

            $categories_pinned = (get_user_meta($user_id, 'simproba_categories_pinned', true) === '1') ? '1' : '0';

            $plan_block_labels = [];
            foreach ($blocks as $bid => $block) {
                $plan_block_labels[ $bid ] = $block['title'];
            }
            $plan_block_sizes = [
                'simproba-block-planning'   => 'm',
                'simproba-block-categories' => 'l',
                'simproba-block-individual' => 's',
                'simproba-block-advanced'   => 'm',
                'simproba-block-overview'   => 'xl',
                'simproba-block-ai'         => 's',
                'simproba-block-layout'     => 'm',
            ];

            $ai_ready = function_exists('simproba_ai_is_available') && simproba_ai_is_available();
            ?>

            <div id="simproba-workspace">

                <div id="simproba-panel">
                    <div id="simproba-panel-header">
                        <span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
                        <?php esc_html_e('Context', 'simple-role-based-pricing'); ?>
                    </div>
                    <ul id="simproba-panel-list">
                        <li class="simproba-panel-info" id="simproba-panel-role">
                            <span class="simproba-panel-info-label"><?php esc_html_e('Role', 'simple-role-based-pricing'); ?></span>
                            <span class="simproba-panel-info-value" id="simproba-panel-role-value">—</span>
                        </li>
                        <li class="simproba-panel-info" id="simproba-panel-applyto">
                            <span class="simproba-panel-info-label"><?php esc_html_e('Apply to', 'simple-role-based-pricing'); ?></span>
                            <span class="simproba-panel-info-value" id="simproba-panel-applyto-value">—</span>
                        </li>
                    </ul>
                </div>

                <div id="simproba-blocks">
                    <?php foreach ($block_order as $block_id) :
                        if (!isset($blocks[$block_id])) continue;
                        $block = $blocks[$block_id];
                    ?>
                    <div class="simproba-block<?php echo $block_id === 'simproba-block-layout' ? ' is-collapsed' : ''; ?>" id="<?php echo esc_attr($block_id); ?>" data-block-id="<?php echo esc_attr($block_id); ?>">
                        <div class="simproba-block-header">
                            <div class="simproba-block-header-left">
                                <span class="simproba-drag-handle dashicons dashicons-menu" aria-hidden="true"></span>
                                <span class="simproba-block-title"><?php echo esc_html($block['title']); ?></span>
                            </div>
                            <button type="button" class="simproba-collapse-btn" aria-label="<?php esc_attr_e('Toggle', 'simple-role-based-pricing'); ?>">
                                <span class="dashicons dashicons-arrow-down-alt2"></span>
                            </button>
                        </div>
                        <div class="simproba-block-body" id="<?php echo esc_attr($block['id']); ?>">
                            <?php if ($block_id === 'simproba-block-planning') : ?>
                                <div id="simproba_planning_container" style="border: none; background: transparent;">
                                    <div id="simproba_planning_toggle" style="padding: 10px 0; cursor: pointer; display: flex; justify-content: space-between; align-items: center;">
                                        <strong><?php esc_html_e('Discount Planning (Optional)', 'simple-role-based-pricing'); ?></strong>
                                        <span class="dashicons dashicons-arrow-down-alt2 toggle-icon"></span>
                                    </div>
                                    <div id="simproba_planning_content" class="simproba-planning-content">
                                        <div class="simproba-planning-dates">
                                            <p class="simproba-planning-field">
                                                <label for="simproba_display_date_start"><strong><?php esc_html_e('Start Date', 'simple-role-based-pricing'); ?></strong></label>
                                                <input type="datetime-local" id="simproba_display_date_start" class="simproba-datetime-input">
                                            </p>
                                            <p class="simproba-planning-field">
                                                <label for="simproba_display_date_end"><strong><?php esc_html_e('End Date', 'simple-role-based-pricing'); ?></strong></label>
                                                <input type="datetime-local" id="simproba_display_date_end" class="simproba-datetime-input">
                                            </p>
                                        </div>
                                        <p class="description"><?php esc_html_e('Leave empty for permanent discount.', 'simple-role-based-pricing'); ?></p>
                                    </div>
                                </div>
                            <?php elseif ($block_id === 'simproba-block-categories') : ?>
                                <p id="simproba_default_discount_hint" class="description simproba-default-discount-hint" hidden>
                                    <?php esc_html_e('Default discount for this role. Categories set to Global use these values.', 'simple-role-based-pricing'); ?>
                                </p>
                                <div id="simproba_discount_fields_container"></div>
                                <div id="simproba_category_selector_container" style="display: none;">
                                    <div class="field-list" id="available-categories">
                                        <h3><?php esc_html_e('Available Categories', 'simple-role-based-pricing'); ?></h3>
                                        <ul>
                                            <?php if (empty($category_options)) : ?>
                                                <li><?php esc_html_e('No categories available.', 'simple-role-based-pricing'); ?></li>
                                            <?php else : ?>
                                                <?php foreach ($category_options as $id => $name) : ?>
                                                    <li data-category="<?php echo esc_attr($id); ?>"><?php echo esc_html($name); ?></li>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                    <div class="arrows">
                                        <button type="button" class="arrow-btn" data-direction="right">→</button>
                                        <button type="button" class="arrow-btn" data-direction="left">←</button>
                                    </div>
                                    <div class="field-list" id="selected-categories">
                                        <h3><?php esc_html_e('Selected Categories', 'simple-role-based-pricing'); ?></h3>
                                        <ul></ul>
                                    </div>
                                </div>
                            <?php elseif ($block_id === 'simproba-block-individual') : ?>
                                <div style="background: #fff; border-left: 4px solid #007cba; padding: 15px;">
                                    <p style="margin: 0; line-height: 1.5;">
                                        <span class="dashicons dashicons-info" style="color: #007cba; vertical-align: middle;"></span>
                                        <strong><?php esc_html_e('Need a user exception?', 'simple-role-based-pricing'); ?></strong><br>
                                        <?php esc_html_e('Individual prices take priority over role-based rules. To set one, go to ', 'simple-role-based-pricing'); ?>
                                        <a href="<?php echo esc_url(admin_url('users.php')); ?>" style="font-weight: bold;">
                                            <?php esc_html_e('Users', 'simple-role-based-pricing'); ?>
                                        </a>,
                                        <?php esc_html_e('edit a profile, and look for the section:', 'simple-role-based-pricing'); ?>
                                        <code style="background: #f0f0f1; padding: 3px 6px; border-radius: 3px; font-weight: bold; border: 1px solid #dcdcde;"><?php esc_html_e('Simple Role Based Pricing - Individual', 'simple-role-based-pricing'); ?></code>.
                                    </p>
                                </div>
                            <?php elseif ($block_id === 'simproba-block-advanced') :
                                $adv_defaults = simproba_adv_defaults();
                                $adv_on       = simproba_advanced_enabled();
                                $adv_val      = function ($key) use ($adv_defaults) {
                                    return (string) get_option('simproba_' . $key, $adv_defaults[$key]);
                                };
                            ?>
                                <div id="simproba-advanced-panel" data-nonce="<?php echo esc_attr(wp_create_nonce('simproba_advanced')); ?>">
                                    <input type="hidden" name="simproba_adv_posted" value="1">
                                    <label class="simproba-adv-master" for="simproba_advanced_mode">
                                        <input type="checkbox" id="simproba_advanced_mode" name="simproba_advanced_mode" value="yes" <?php checked($adv_on); ?>>
                                        <strong><?php esc_html_e('Turn on advanced options', 'simple-role-based-pricing'); ?></strong>
                                    </label>
                                    <p class="description">
                                        <?php esc_html_e('Applied as soon as you change it, no need to save. Off: the plugin works exactly as before and nothing here is used. What you typed is kept.', 'simple-role-based-pricing'); ?>
                                    </p>
                                    <div class="simproba-adv-fields"<?php echo $adv_on ? '' : ' hidden'; ?>>
                                        <p class="simproba-adv-row">
                                            <label for="simproba_guest_mode"><?php esc_html_e('Visitors not logged in', 'simple-role-based-pricing'); ?></label>
                                            <select id="simproba_guest_mode" name="simproba_guest_mode">
                                                <option value="off" <?php selected($adv_val('guest_mode'), 'off'); ?>><?php esc_html_e('Show prices as usual', 'simple-role-based-pricing'); ?></option>
                                                <option value="hide" <?php selected($adv_val('guest_mode'), 'hide'); ?>><?php esc_html_e('Hide prices and the Add to cart button', 'simple-role-based-pricing'); ?></option>
                                            </select>
                                        </p>
                                        <p class="simproba-adv-row">
                                            <label for="simproba_guest_message"><?php esc_html_e('Message for visitors', 'simple-role-based-pricing'); ?></label>
                                            <input type="text" id="simproba_guest_message" name="simproba_guest_message" maxlength="120" value="<?php echo esc_attr($adv_val('guest_message')); ?>" placeholder="<?php esc_attr_e('Log in to see prices.', 'simple-role-based-pricing'); ?>">
                                        </p>
                                        <p class="description simproba-adv-note"><?php esc_html_e('This hides prices on the shop pages; it is not a protection for your data.', 'simple-role-based-pricing'); ?></p>
                                        <p class="simproba-adv-row">
                                            <label for="simproba_display_mode"><?php esc_html_e('Price shown to logged-in customers', 'simple-role-based-pricing'); ?></label>
                                            <select id="simproba_display_mode" name="simproba_display_mode">
                                                <option value="strike" <?php selected($adv_val('display_mode'), 'strike'); ?>><?php esc_html_e('Regular price struck through, then their price', 'simple-role-based-pricing'); ?></option>
                                                <option value="price_only" <?php selected($adv_val('display_mode'), 'price_only'); ?>><?php esc_html_e('Their price only', 'simple-role-based-pricing'); ?></option>
                                            </select>
                                        </p>
                                        <p class="simproba-adv-row">
                                            <label for="simproba_multi_role"><?php esc_html_e('Customer with several roles', 'simple-role-based-pricing'); ?></label>
                                            <select id="simproba_multi_role" name="simproba_multi_role">
                                                <option value="first" <?php selected($adv_val('multi_role'), 'first'); ?>><?php esc_html_e('The first role that has a rule wins', 'simple-role-based-pricing'); ?></option>
                                                <option value="lowest" <?php selected($adv_val('multi_role'), 'lowest'); ?>><?php esc_html_e('The lowest price wins', 'simple-role-based-pricing'); ?></option>
                                            </select>
                                        </p>
                                        <p class="simproba-adv-row simproba-adv-row--check">
                                            <label for="simproba_include_subcats">
                                                <input type="checkbox" id="simproba_include_subcats" name="simproba_include_subcats" value="yes" <?php checked($adv_val('include_subcats'), 'yes'); ?>>
                                                <?php esc_html_e('A rule on a category also applies to its subcategories', 'simple-role-based-pricing'); ?>
                                            </label>
                                        </p>
                                        <p class="description simproba-adv-note">
                                            <?php esc_html_e('Prices per role: on each product (General tab) and each variation (Variations tab). CSV: Products → Export and Import, columns "Role price: <role>".', 'simple-role-based-pricing'); ?>
                                        </p>
                                    </div>
                                    <span id="simproba-adv-status" class="simproba-adv-status" aria-live="polite"></span>
                                </div>
                            <?php elseif ($block_id === 'simproba-block-overview') : ?>
                                <table class="wp-list-table widefat fixed striped">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('User Role', 'simple-role-based-pricing'); ?></th>
                                            <th><?php esc_html_e('Enabled', 'simple-role-based-pricing'); ?></th>
                                            <th><?php esc_html_e('Discount Type', 'simple-role-based-pricing'); ?></th>
                                            <th><?php esc_html_e('Value', 'simple-role-based-pricing'); ?></th>
                                            <th><?php esc_html_e('Applied To', 'simple-role-based-pricing'); ?></th>
                                            <th><?php esc_html_e('Status / Planning', 'simple-role-based-pricing'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($roles as $role_key => $role_name) :
                                            $rule = isset($db_settings_map[$role_key]) ? $db_settings_map[$role_key] : null;
                                            $enabled = ($rule && $rule['enable'] === 'yes') ? '<span style="color:#007cba;">✓ ' . esc_html__('Yes', 'simple-role-based-pricing') . '</span>' : '<span style="color:#999;">✗ ' . esc_html__('No', 'simple-role-based-pricing') . '</span>';
                                        ?>
                                        <tr>
                                            <td><strong><?php echo esc_html($role_name); ?></strong></td>
                                            <td><?php echo wp_kses_post($enabled); ?></td>
                                            <td><?php echo esc_html($rule ? ucfirst($rule['discount_type']) : '—'); ?></td>
                                            <td><?php echo esc_html($rule ? $rule['discount_value'] : '—'); ?></td>
                                            <td>
                                                <?php if ($rule && !empty($rule['categories'])) : ?>
                                                    <details>
                                                        <summary style="cursor:pointer; color:#007cba;">
                                                            <?php
                                                            /* translators: %d: number of product categories with a rule */
                                                            printf(esc_html__('Specific Categories (%d)', 'simple-role-based-pricing'), count($rule['categories']));
                                                            ?>
                                                        </summary>
                                                        <ul style="margin: 5px 0 0 15px; font-size: 0.85em; list-style: disc;">
                                                            <?php
                                                            $current_categories = is_string($rule['categories']) ? json_decode($rule['categories'], true) : $rule['categories'];
                                                            if (!is_array($current_categories)) $current_categories = [];
                                                            $rules_raw = isset($rule['rules']) ? $rule['rules'] : [];
                                                            $full_rules = is_string($rules_raw) ? json_decode($rules_raw, true) : (is_array($rules_raw) ? $rules_raw : []);
                                                            $category_rules = (is_array($full_rules) && isset($full_rules['categories'])) ? $full_rules['categories'] : [];
                                                            foreach ($current_categories as $cat_id => $data_or_id) :
                                                                $final_cat_id = is_array($data_or_id) ? $cat_id : $data_or_id;
                                                                $term = get_term($final_cat_id, 'product_cat');
                                                                $cat_name = ($term && !is_wp_error($term)) ? $term->name : 'ID: ' . (int)$final_cat_id;
                                                                $cat_rule = isset($category_rules[$final_cat_id]) ? $category_rules[$final_cat_id] : null;
                                                                echo '<li>' . esc_html($cat_name);
                                                                if ($cat_rule && isset($cat_rule['type']) && $cat_rule['type'] !== 'global') {
                                                                    $val = $cat_rule['value'] ?? '0';
                                                                    $type = $cat_rule['type'];
                                                                    $symbol = ($type === 'fixed_price' || $type === 'fixed') ? get_woocommerce_currency_symbol() : '%';
                                                                    $type_label = ($type === 'fixed_price') ? esc_html__('Fixed Price', 'simple-role-based-pricing') : (($type === 'fixed') ? esc_html__('Fixed Amount', 'simple-role-based-pricing') : esc_html__('Percentage', 'simple-role-based-pricing'));
                                                                    echo ' : <strong style="color: #46b450;">' . esc_html($val) . esc_html($symbol) . '</strong>';
                                                                    echo ' <small style="color: #666;">(' . esc_html($type_label) . ')</small>';
                                                                } else {
                                                                    echo ' : <span style="color: #999; font-style: italic;">(' . esc_html__('Global', 'simple-role-based-pricing') . ')</span>';
                                                                }
                                                                echo '</li>';
                                                            endforeach;
                                                            ?>
                                                        </ul>
                                                    </details>
                                                <?php else : ?>
                                                    <?php esc_html_e('All Products', 'simple-role-based-pricing'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                if ($rule && isset($rule['rules'])) {
                                                    $rules_data = is_string($rule['rules']) ? json_decode($rule['rules'], true) : $rule['rules'];
                                                    $start = !empty($rules_data['global']['date_start']) ? $rules_data['global']['date_start'] : null;
                                                    $end   = !empty($rules_data['global']['date_end']) ? $rules_data['global']['date_end'] : null;
                                                    if (!$start && !$end) {
                                                        echo '<span style="color:#999;">—</span>';
                                                    } else {
                                                        $now = current_time('timestamp');
                                                        $start_ts = $start ? strtotime($start) : 0;
                                                        if ($end && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
                                                            $end .= ' 23:59:59'; // date sans heure : le dernier jour reste inclus
                                                        }
                                                        $end_ts = $end ? strtotime($end) : 2147483647;
                                                        if ($now < $start_ts) {
                                                            echo '<span title="' . esc_attr($start) . '">⏳ ' . esc_html__('Scheduled', 'simple-role-based-pricing') . '</span>';
                                                        } elseif ($now > $end_ts) {
                                                            echo '<span style="color:#d63638;">❌ ' . esc_html__('Expired', 'simple-role-based-pricing') . '</span>';
                                                        } else {
                                                            echo '<span style="color:#46b450;">✅ ' . esc_html__('Active', 'simple-role-based-pricing') . '</span>';
                                                        }
                                                    }
                                                } else {
                                                    echo '—';
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php elseif ($block_id === 'simproba-block-ai') : ?>
                                <div id="simproba-ai-panel">
                                    <?php if ($ai_ready) : ?>
                                        <p>
                                            <label for="simproba-ai-prompt"><?php esc_html_e('Generate with AI', 'simple-role-based-pricing'); ?></label><br />
                                            <input type="text" id="simproba-ai-prompt" class="regular-text" autocomplete="off" aria-describedby="simproba-ai-help" placeholder="<?php esc_attr_e('Set all subscriber products to 50% off', 'simple-role-based-pricing'); ?>" />
                                            <button type="button" id="simproba-ai-generate" class="button button-primary"><?php esc_html_e('Generate', 'simple-role-based-pricing'); ?></button>
                                        </p>
                                        <p id="simproba-ai-help" class="description"><?php esc_html_e('Optional. Saves a role discount from that sentence. Does not replace Save changes for manual edits.', 'simple-role-based-pricing'); ?></p>
                                        <div id="simproba-ai-status" hidden aria-live="polite"></div>
                                        <ul id="simproba-health" class="simproba-health" hidden aria-live="polite">
                                            <?php
                                            $health_rows = array(
                                                'connector' => __('AI connector', 'simple-role-based-pricing'),
                                                'parse'     => __('Read the sentence', 'simple-role-based-pricing'),
                                                'save'      => __('Save the rule', 'simple-role-based-pricing'),
                                            );
                                            foreach ($health_rows as $check_id => $check_label) :
                                                ?>
                                                <li data-check="<?php echo esc_attr($check_id); ?>">
                                                    <span class="simproba-health-row">
                                                        <span class="simproba-health-label"><?php echo esc_html($check_label); ?></span>
                                                        <span class="simproba-health-leader" aria-hidden="true"></span>
                                                        <span class="simproba-health-state"></span>
                                                    </span>
                                                    <span class="simproba-health-detail"></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else : ?>
                                        <p class="description">
                                            <?php esc_html_e('Install the AI plugin and a connector (Settings → Connectors) to generate a role discount from a sentence.', 'simple-role-based-pricing'); ?>
                                            <a href="https://wordpress.org/plugins/ai"><?php esc_html_e('wordpress.org/plugins/ai', 'simple-role-based-pricing'); ?></a>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($block_id === 'simproba-block-layout') : ?>
                                <div id="simproba-plan-map-wrap" class="simproba-plan-map-wrap">
                                    <p class="description simproba-plan-map-sub"><?php esc_html_e('Drag blocks — optional; mirrors the page layout at a glance', 'simple-role-based-pricing'); ?></p>
                                    <div class="simproba-plan-map-body" id="simproba-plan-map-body">
                                    <div id="simproba-plan-canvas"
                                         class="simproba-plan-canvas"
                                         data-categories-pinned="<?php echo esc_attr($categories_pinned); ?>"
                                         data-block-labels="<?php echo esc_attr(wp_json_encode($plan_block_labels)); ?>"
                                         data-block-sizes="<?php echo esc_attr(wp_json_encode($plan_block_sizes)); ?>"
                                         aria-label="<?php esc_attr_e('Layout map — drag blocks between slots', 'simple-role-based-pricing'); ?>">
                                        <p class="simproba-plan-hint"><?php esc_html_e('Stack = page order. Drop All Products on the empty top column only to pin it next to Role settings.', 'simple-role-based-pricing'); ?></p>
                                        <div class="simproba-plan-fractal">
                                            <div class="simproba-plan-region simproba-plan-region--top">
                                                <div class="simproba-plan-zone simproba-plan-zone--main is-zone-fixed" data-zone="main">
                                                    <span class="simproba-plan-zone-label"><?php esc_html_e('Role settings', 'simple-role-based-pricing'); ?></span>
                                                    <div class="simproba-plan-fractal-inner simproba-plan-fractal-inner--form" aria-hidden="true">
                                                        <span class="row"></span><span class="row"></span><span class="row row-short"></span>
                                                    </div>
                                                </div>
                                                <div class="simproba-plan-zone simproba-plan-zone--categories" data-zone="categories">
                                                    <span class="simproba-plan-zone-label"><?php esc_html_e('Products / categories', 'simple-role-based-pricing'); ?></span>
                                                    <div class="simproba-plan-zone-body" id="simproba-plan-cat-slot"></div>
                                                    <div class="simproba-plan-slot-empty" id="simproba-plan-cat-ghost" aria-hidden="true">
                                                        <span class="simproba-plan-slot-empty-label"><?php esc_html_e('Empty column slot', 'simple-role-based-pricing'); ?></span>
                                                    </div>
                                                </div>
                                                <div class="simproba-plan-zone simproba-plan-zone--sidebar is-zone-fixed" data-zone="sidebar">
                                                    <span class="simproba-plan-zone-label"><?php esc_html_e('Context', 'simple-role-based-pricing'); ?></span>
                                                    <div class="simproba-plan-fractal-inner simproba-plan-fractal-inner--sidebar" aria-hidden="true">
                                                        <span class="row"></span><span class="row row-short"></span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="simproba-plan-region simproba-plan-region--stack">
                                                <span class="simproba-plan-region-label"><?php esc_html_e('Full-width blocks (page order)', 'simple-role-based-pricing'); ?></span>
                                                <div class="simproba-plan-stack-body" id="simproba-plan-stack-body"></div>
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

            </div><!-- #simproba-workspace -->

            <div id="simproba-block-stack" class="simproba-block-stack" aria-label="<?php esc_attr_e('Role pricing blocks', 'simple-role-based-pricing'); ?>"></div>

            <?php
        }

        public function save() {
        if (!isset($_POST['simproba_settings_nonce_field']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['simproba_settings_nonce_field'])), 'simproba_settings_nonce')) {
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        global $wpdb;
        $roles = wp_roles()->get_names();

        $selected_role = isset($_POST['simproba_role_selector'])
            ? sanitize_text_field(wp_unslash($_POST['simproba_role_selector']))
            : '';

        // Seul le rôle affiché à l'écran est enregistré.
        foreach ($roles as $role => $name) {
            if ($role !== $selected_role) {
                continue;
            }

            $rules_field = "simproba_rules_{$role}";
            if (!isset($_POST[$rules_field]) || !is_string($_POST[$rules_field])) {
                continue;
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded, every field is validated below.
            $data = json_decode(wp_unslash($_POST[$rules_field]), true);
            if (!is_array($data)) {
                continue;
            }

            // Décocher « Enable » désactive la règle sans la supprimer (comme les Abilities).
            $enable         = (isset($data['enable']) && $data['enable'] === 'yes') ? 'yes' : 'no';
            $discount_type  = simproba_sanitize_discount_type($data['discount_type'] ?? 'percentage');
            $discount_value = simproba_sanitize_discount_value($discount_type, $data['discount_value'] ?? 0);
            $apply_to       = sanitize_text_field($data['apply_to'] ?? 'all');

            $final_categories = ($apply_to === 'all')
                ? []
                : simproba_sanitize_rule_categories($data['categories'] ?? []);

            $rules = [
                'global' => [
                    'discount_type'  => $discount_type,
                    'discount_value' => $discount_value,
                    'date_start'     => simproba_sanitize_rule_date($data['date_start'] ?? ''),
                    'date_end'       => simproba_sanitize_rule_date($data['date_end'] ?? ''),
                ],
                'categories' => $final_categories,
            ];

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table owned by this plugin; the rules cache is flushed right after.
            $wpdb->query($wpdb->prepare(
                "REPLACE INTO " . $wpdb->prefix . "simproba_settings (role, enable, post_type, rules)
                 VALUES (%s, %s, %s, %s)",
                $role,
                $enable,
                'product',
                wp_json_encode($rules)
            ));
            simproba_flush_rules_cache();
        }
        // Advanced options (also saved on the fly by AJAX; same helper).
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at the top of save().
        if (isset($_POST['simproba_adv_posted'])) {
            simproba_save_advanced_options(simproba_read_advanced_post());
        }

        parent::save();
        simproba_flush_rules_cache();
    }
    }
    }
    $settings[] = new Simproba_Settings_Role_Pricing();
    return $settings;
}

/**
 * Advanced options are applied as soon as they are changed on the screen (no Save button needed).
 */
add_action('wp_ajax_simproba_save_advanced', 'simproba_ajax_save_advanced');
function simproba_ajax_save_advanced() {
    check_ajax_referer('simproba_advanced', 'nonce');
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(array('message' => __('Permission denied.', 'simple-role-based-pricing')));
    }
    simproba_save_advanced_options(simproba_read_advanced_post());
    wp_send_json_success(array('enabled' => simproba_advanced_enabled()));
}
