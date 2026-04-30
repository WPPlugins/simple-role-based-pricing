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
            $table_name = esc_sql( $wpdb->prefix . 'simproba_settings' );
            
            // Requête SQL sécurisée
            $db_settings = $wpdb->get_results($wpdb->prepare(
                "SELECT role, enable, discount_type, discount_value, categories FROM {$table_name} WHERE post_type = %s",
                'product'
            ));

            $db_settings_map = [];
            foreach ($db_settings as $setting) {
                $db_settings_map[$setting->role] = [
                    'enable'         => $setting->enable ?: 'no',
                    'discount_type'  => $setting->discount_type ?: 'percentage',
                    'discount_value' => floatval($setting->discount_value) ?: 0,
                    'apply_to'       => !empty($setting->categories) ? 'categories' : 'all',
                    'categories'     => $setting->categories ? json_decode($setting->categories, true) : []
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
            <div id="simproba_role_fields_container" style="margin-top: 20px;"></div>
            <?php
            foreach ($roles as $role => $name) :
                $vals = isset($db_settings_map[$role]) ? $db_settings_map[$role] : [];
                ?>
                <input type="hidden" name="simproba_enable_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['enable'] ?? 'no'); ?>">
                <input type="hidden" name="simproba_discount_type_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_type'] ?? 'percentage'); ?>">
                <input type="hidden" name="simproba_discount_value_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['discount_value'] ?? 0); ?>">
                <input type="hidden" name="simproba_apply_to_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr($vals['apply_to'] ?? 'all'); ?>">
                <input type="hidden" name="simproba_categories_<?php echo esc_attr($role); ?>" value="<?php echo esc_attr(json_encode($vals['categories'] ?? [])); ?>">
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
                    <code style="background: #f0f0f1; padding: 3px 6px; border-radius: 3px; font-weight: bold; border: 1px solid #dcdcde;">Simple Role Based Pricing - Individual</code>.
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
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($roles as $role_key => $role_name) : 
                        $rule = isset($db_settings_map[$role_key]) ? $db_settings_map[$role_key] : null;
                        $enabled = ($rule && $rule['enable'] === 'yes') ? '<span style="color:#007cba;">✓ Yes</span>' : '<span style="color:#999;">✗ No</span>';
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
                                          printf(__('Specific Categories (%d)', 'simple-role-based-pricing'), count($rule['categories'])); ?>
                                      </summary>
                                      <ul style="margin: 5px 0 0 15px; font-size: 0.85em; list-style: disc;">
                                          <?php foreach ($rule['categories'] as $cat_id) : 
                                              $term = get_term($cat_id, 'product_cat');
                                              echo '<li>' . ($term ? esc_html($term->name) : 'ID: ' . (int)$cat_id) . '</li>';
                                          endforeach; ?>
                                      </ul>
                                  </details>
                              <?php else : ?>
                                  <?php esc_html_e('All Products', 'simple-role-based-pricing'); ?>
                              <?php endif; ?>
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
            $table_name = $wpdb->prefix . 'simproba_settings';
            $roles = wp_roles()->get_names();

            // On vide avant de réinsérer (logique actuelle conservée mais sécurisée)
            $wpdb->delete($table_name, array('post_type' => 'product'), array('%s'));

            foreach ($roles as $role => $name) {
                $enable = isset($_POST["simproba_enable_{$role}"]) ? sanitize_text_field(wp_unslash($_POST["simproba_enable_{$role}"])) : 'no';
                
                if ($enable === 'yes') {
                    $discount_type  = isset($_POST["simproba_discount_type_{$role}"]) ? sanitize_text_field(wp_unslash($_POST["simproba_discount_type_{$role}"])) : 'percentage';
                    $discount_value = isset($_POST["simproba_discount_value_{$role}"]) ? floatval(wp_unslash($_POST["simproba_discount_value_{$role}"])) : 0;
                    $apply_to       = isset($_POST["simproba_apply_to_{$role}"]) ? sanitize_text_field(wp_unslash($_POST["simproba_apply_to_{$role}"])) : 'all';
                    $categories_raw = isset($_POST["simproba_categories_{$role}"]) ? wp_unslash($_POST["simproba_categories_{$role}"]) : '[]';
                    
                    $categories = json_decode($categories_raw, true);
                    if (!is_array($categories)) { $categories = []; }
                    $categories = array_map('intval', $categories);

                    $wpdb->insert(
                        $table_name,
                        array(
                            'role'           => $role,
                            'enable'         => $enable,
                            'post_type'      => 'product',
                            'discount_type'  => $discount_type,
                            'discount_value' => $discount_value,
                            'categories'     => ($apply_to === 'categories' && !empty($categories)) ? json_encode($categories) : null,
                        ),
                        array('%s', '%s', '%s', '%s', '%f', '%s')
                    );
                }
            }
            parent::save();
        }
    }
    $settings[] = new Simproba_Settings_Role_Pricing();
    return $settings;
}
