<?php
defined('ABSPATH') or die('No direct access!');

add_filter('woocommerce_get_settings_pages', 'simproba_add_settings_page', 30);
function simproba_add_settings_page($settings) {
    simproba_debug_log('Ajout de la page de paramètres Role Based Pricing.');

    class Simproba_Settings_Role_Pricing extends WC_Settings_Page {
        public function __construct() {
            $this->id = 'role_pricing';
            $this->label = esc_html__('Role Based Pricing', 'simple-role-based-pricing');
            simproba_debug_log('Classe Simproba_Settings_Role_Pricing instanciée.');
            parent::__construct();
        }

        public function get_settings() {
            simproba_debug_log('Récupération des paramètres Role Based Pricing.');
            $roles = wp_roles()->get_names();
            $role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
            $current_settings = $role_pricing_settings->get_settings();

            $settings = array(
                array(
                    'title' => esc_html__('Role Based Pricing Settings', 'simple-role-based-pricing'),
                    'type'  => 'title',
                    'id'    => 'simproba_settings',
                    'desc'  => esc_html__('Configure global pricing rules for user roles.', 'simple-role-based-pricing'),
                ),
            );

            foreach ($roles as $role => $name) {
                simproba_debug_log("Ajout des paramètres pour le rôle : $role");
                $settings[] = array(
                    'title'    => sprintf(esc_html__('Enable %s', 'simple-role-based-pricing'), esc_html($name)),
                    'desc'     => sprintf(esc_html__('Enable role-based pricing for %s.', 'simple-role-based-pricing'), esc_html($name)),
                    'id'       => "simproba_enable_{$role}",
                    'type'     => 'checkbox',
                    'default'  => isset($current_settings[$role]) ? 'yes' : 'no',
                );

                $settings[] = array(
                    'title'    => sprintf(esc_html__('%s Discount Type', 'simple-role-based-pricing'), esc_html($name)),
                    'id'       => "simproba_discount_type_{$role}",
                    'type'     => 'select',
                    'options'  => array(
                        'fixed'       => esc_html__('Fixed Amount', 'simple-role-based-pricing'),
                        'percentage'  => esc_html__('Percentage', 'simple-role-based-pricing'),
                        'fixed_price' => esc_html__('Fixed Price', 'simple-role-based-pricing'),
                    ),
                    'default'  => isset($current_settings[$role]['discount_type']) ? $current_settings[$role]['discount_type'] : 'percentage',
                );

                $settings[] = array(
                    'title'    => sprintf(esc_html__('%s Discount Value', 'simple-role-based-pricing'), esc_html($name)),
                    'id'       => "simproba_discount_value_{$role}",
                    'type'     => 'number',
                    'custom_attributes' => array('step' => '0.01', 'min' => '0'),
                    'default'  => isset($current_settings[$role]['discount_value']) ? $current_settings[$role]['discount_value'] : '0',
                );
            }

            $settings[] = array(
                'type' => 'sectionend',
                'id'   => 'simproba_settings',
            );

            return apply_filters('woocommerce_get_settings_' . $this->id, $settings);
        }

        public function output() {
            parent::output();
            wp_nonce_field('simproba_settings_nonce', 'simproba_settings_nonce');
        }

        public function save() {
            simproba_debug_log('Début de la sauvegarde des paramètres Role Based Pricing.');
            simproba_debug_log('POST data: ' . print_r($_POST, true));

            if (!isset($_POST['simproba_settings_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['simproba_settings_nonce'])), 'simproba_settings_nonce')) {
                simproba_debug_log('Erreur : Nonce invalide ou absent.');
                return;
            }
            if (!current_user_can('manage_woocommerce')) {
                simproba_debug_log('Erreur : Utilisateur non autorisé à gérer les paramètres WooCommerce.');
                return;
            }
            simproba_debug_log('Nonce vérifié, poursuite de la sauvegarde.');

            global $wpdb;
            $table_name = $wpdb->prefix . 'simproba_settings';
            $roles = wp_roles()->get_names();

            $delete_result = $wpdb->delete($table_name, array('post_type' => 'product'));
            simproba_debug_log('Tableau des paramètres vidé pour post_type=product. Résultat: ' . $delete_result);

            foreach ($roles as $role => $name) {
                $enable = isset($_POST["simproba_enable_{$role}"]) ? 'yes' : 'no';
                if ($enable === 'yes') {
                    $discount_type = sanitize_text_field($_POST["simproba_discount_type_{$role}"] ?? '');
                    $discount_value = floatval($_POST["simproba_discount_value_{$role}"] ?? 0);
                    if (!in_array($discount_type, ['fixed', 'percentage', 'fixed_price'], true)) {
                        simproba_debug_log("Type de remise invalide pour le rôle $role : $discount_type");
                        continue;
                    }
                    if ($discount_value < 0) {
                        simproba_debug_log("Valeur de remise négative pour le rôle $role : $discount_value");
                        continue;
                    }
                    simproba_debug_log("Sauvegarde pour le rôle $role : type=$discount_type, valeur=$discount_value");

                    $insert_result = $wpdb->insert(
                        $table_name,
                        array(
                            'role' => $role,
                            'post_type' => 'product',
                            'discount_type' => $discount_type,
                            'discount_value' => $discount_value,
                        ),
                        array('%s', '%s', '%s', '%f')
                    );
                    simproba_debug_log("Résultat de l'insertion pour le rôle $role : " . ($insert_result !== false ? 'Succès' : 'Échec'));
                }
            }

            parent::save();
            simproba_debug_log('Paramètres Role Based Pricing sauvegardés.');
        }
    }

    $settings[] = new Simproba_Settings_Role_Pricing();
    simproba_debug_log('Page Role Based Pricing ajoutée au tableau des paramètres.');
    return $settings;
}
