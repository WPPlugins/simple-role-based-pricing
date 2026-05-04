<?php
defined('ABSPATH') or die('No direct access!');

add_filter('woocommerce_get_settings_pages', 'simproba_add_settings_page', 30);

function simproba_add_settings_page($settings) {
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
            return apply_filters('woocommerce_get_settings_' . $this->id, $settings);
        }

        public function output() {
            global $wpdb;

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
            parent::output();

            $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
            $category_options = [];
            if (!is_wp_error($categories)) {
                foreach ($categories as $category) {
                    $category_options[$category->term_id] = $category->name;
                }
            }
            ?>
            <div id="simproba_category_selector_container" style="display: none; margin-top: 20px;">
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
            <div id="simproba_planning_container" style="margin-top: 20px; border: 1px solid #ddd; background: #fff;">
                <!-- Le bandeau cliquable pour déployer -->
                <div id="simproba_planning_toggle" style="padding: 10px 15px; background: #f0f0f1; cursor: pointer; display: flex; justify-content: space-between; align-items: center;">
                    <h4 style="margin: 0; font-size: 14px;">
                        <span class="dashicons dashicons-calendar-alt" style="vertical-align: middle; margin-right: 5px;"></span>
                        <?php esc_html_e('Discount Planning (Optional)', 'simple-role-based-pricing'); ?>
                    </h4>
                    <span class="dashicons dashicons-arrow-down-alt2 toggle-icon"></span>
                </div>

                <!-- Le contenu qui se cache/s'affiche -->
                <div id="simproba_planning_content" style="padding: 15px; display: none; border-top: 1px solid #ddd;">
    <div style="display: flex; gap: 20px;">
        <p>
            <label><strong><?php esc_html_e('Start Date', 'simple-role-based-pricing'); ?></strong></label><br>
            <input type="datetime-local" id="simproba_display_date_start" class="regular-text">
        </p>
        <p>
            <label><strong><?php esc_html_e('End Date', 'simple-role-based-pricing'); ?></strong></label><br>
            <input type="datetime-local" id="simproba_display_date_end" class="regular-text">
        </p>
    </div>
    <p class="description"><?php esc_html_e('Leave empty for permanent discount.', 'simple-role-based-pricing'); ?></p>
</div>
            </div>
            <div id="simproba_role_fields_container" style="margin-top: 20px;"></div>
            <?php
            foreach ($roles as $role => $name) :
                            $vals = isset($db_settings_map[$role]) ? $db_settings_map[$role] : [];
                            $rules = isset($vals['rules']) ? $vals['rules'] : [];
                            $global_planning = $rules['global'] ?? [];
                        ?>
                <input type="hidden" name="simproba_enable_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['enable'] ?? 'no'); ?>">
                <input type="hidden" name="simproba_discount_type_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_type'] ?? 'percentage'); ?>">
                <input type="hidden" name="simproba_discount_value_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_value'] ?? 0); ?>">
                <input type="hidden" name="simproba_apply_to_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['apply_to'] ?? 'all'); ?>">
                <input type="hidden" name="simproba_categories_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr(json_encode($vals['categories'] ?? [])); ?>">

                <!-- CRUCIAL : On ajoute le champ rules pour que le JS puisse le lire -->
                <?php 
                // On s'assure que le statut 'enable' de la DB est inclus dans l'objet envoyé au JS
                $rules_with_enable = $rules;
                $rules_with_enable['enable'] = $vals['enable'] ?? 'no';
                ?>
                <input type="hidden" name="simproba_rules_<?php echo esc_attr($role); ?>" value='<?php echo esc_attr(json_encode($rules_with_enable)); ?>'>

                <input type="hidden" name="simproba_date_start_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($global_planning['date_start'] ?? ''); ?>">
                <input type="hidden" name="simproba_date_end_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($global_planning['date_end'] ?? ''); ?>">
            <?php endforeach; ?>
            <?php wp_nonce_field('simproba_settings_nonce', 'simproba_settings_nonce_field'); ?>

            <hr style="margin: 40px 0 20px; border: 0; border-top: 1px solid #ddd;">
            <div style="background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #007cba; padding: 15px; margin: 20px 0; max-width: 800px;">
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
            <h2><?php esc_html_e('Role Based Pricing Overview', 'simple-role-based-pricing'); ?></h2>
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
                                          <?php /* translators: %d: number of categories */
                                          printf(esc_html__('Specific Categories (%d)', 'simple-role-based-pricing'), count($rule['categories'])); ?>
                                      </summary>
                                      <ul style="margin: 5px 0 0 15px; font-size: 0.85em; list-style: disc;">
                                          <?php 
                                            // 1. On décode les catégories si c'est encore du JSON (sécurité)
                                            $current_categories = is_string($rule['categories']) ? json_decode($rule['categories'], true) : $rule['categories'];
                                            if (!is_array($current_categories)) $current_categories = [];
                                            
                                            // 2. On récupère les règles (en vérifiant si c'est déjà un tableau ou une string JSON)
                                            $rules_raw = isset($rule['rules']) ? $rule['rules'] : [];
                                            $full_rules = is_string($rules_raw) ? json_decode($rules_raw, true) : (is_array($rules_raw) ? $rules_raw : []);
                                            
                                            // On s'assure que $full_rules est bien un tableau avant d'extraire les catégories
                                            $category_rules = (is_array($full_rules) && isset($full_rules['categories'])) ? $full_rules['categories'] : [];
                                           
                                            foreach ($current_categories as $cat_id => $data_or_id) :  
    // Si $data_or_id est un tableau (cas du JSON categories), l'ID est la clé $cat_id
    // Si c'est juste un ID (cas simple), on l'utilise directement
    $final_cat_id = is_array($data_or_id) ? $cat_id : $data_or_id;
    $term = get_term($final_cat_id, 'product_cat');
    $cat_name = ($term && !is_wp_error($term)) ? $term->name : 'ID: ' . (int)$final_cat_id;
     
    // Récupération de la règle spécifique pour cette catégorie
    $cat_rule = isset($category_rules[$final_cat_id]) ? $category_rules[$final_cat_id] : null; 

    echo '<li>';
    echo esc_html($cat_name);

    if ($cat_rule && isset($cat_rule['type']) && $cat_rule['type'] !== 'global') {
        $val = $cat_rule['value'] ?? '0';
        $type = $cat_rule['type'];

        if ($type === 'fixed_price') {
            $symbol = get_woocommerce_currency_symbol();
            $type_label = esc_html__('Fixed Price', 'simple-role-based-pricing');
        } elseif ($type === 'fixed') {
            $symbol = get_woocommerce_currency_symbol();
            $type_label = esc_html__('Fixed Amount', 'simple-role-based-pricing');
        } else { // percentage
            $symbol = '%';
            $type_label = esc_html__('Percentage', 'simple-role-based-pricing');
        }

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
                                      echo '<span style="color:#999;">—</span>'; // Permanent
                                  } else {
                                      $now = current_time('timestamp');
                                      $start_ts = $start ? strtotime($start) : 0;
                                      $end_ts = $end ? strtotime($end) : 2147483647; // Max int (2038+)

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
        $table_name = esc_sql($wpdb->prefix . 'simproba_settings'); // Pas d'esc_sql ici, on l'utilisera dans prepare
        $roles = wp_roles()->get_names();

        // On ne supprime que si on est sûr de traiter les données
        foreach ($roles as $role => $name) {
                $rules_field = "simproba_rules_{$role}";
            
                // 1. On récupère le JSON envoyé par le JS
                if (isset($_POST[$rules_field]) && $role === $_POST['simproba_role_selector']) {
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    $raw_data = wp_unslash($_POST[$rules_field]);
                    $data = json_decode($raw_data, true);
            
                    if ($data && isset($data['enable']) && $data['enable'] === 'yes') {
                        // Extraction des données du JSON
                        $enable         = 'yes';
                        $discount_type  = sanitize_text_field($data['discount_type'] ?? 'percentage');
                        $discount_value = floatval($data['discount_value'] ?? 0);
                        $apply_to       = sanitize_text_field($data['apply_to'] ?? 'all');
            
                        // On prépare l'objet rules complet pour la base de données
                        $final_categories = ($apply_to === 'all') ? [] : ($data['categories'] ?? []);

$rules = [
    'global' => [
        'discount_type'  => $discount_type,
        'discount_value' => $discount_value,
        'date_start'     => sanitize_text_field($data['date_start'] ?? ''),
        'date_end'       => sanitize_text_field($data['date_end'] ?? ''),
    ],
    'categories' => $final_categories
];

// Sauvegarde avec REPLACE INTO
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query($wpdb->prepare(
    "REPLACE INTO " . $wpdb->prefix . "simproba_settings (role, enable, post_type, rules) 
     VALUES (%s, %s, %s, %s)",
    $role,
    $enable,
    'product',
    json_encode($rules)
));
                        continue; // On passe au rôle suivant
                    } else {
                          // 2. LE ELSE : Ne supprime QUE le rôle sélectionné s'il est décoché
                          $wpdb->delete($table_name, ['role' => $role, 'post_type' => 'product'], ['%s', '%s']);
                    }
                }
            
                // 2. Fallback ou suppression si désactivé
                // $wpdb->delete($table_name, ['role' => $role, 'post_type' => 'product'], ['%s', '%s']);
        }
        parent::save();
    }
    }
    $settings[] = new Simproba_Settings_Role_Pricing();
    return $settings;
}
