<?php

defined('ABSPATH') or die('No direct access!');

class Simproba_Pricing {
    public function __construct() {
        simproba_debug_log('Hooks de prix enregistrés pour Simproba_Pricing');
        add_filter('woocommerce_product_get_price', [$this, 'apply_role_based_pricing'], 100, 2);
        add_filter('woocommerce_product_get_regular_price', [$this, 'apply_role_based_pricing'], 100, 2);
        add_filter('woocommerce_product_variation_get_price', [$this, 'apply_role_based_pricing'], 100, 2);
        add_filter('woocommerce_product_variation_get_regular_price', [$this, 'apply_role_based_pricing'], 100, 2);
    }

    public function apply_role_based_pricing($price, $product) {
        simproba_debug_log('Étape P1: Application de la tarification pour le produit ID ' . $product->get_id() . ', Titre: ' . $product->get_title() . ', Prix initial: ' . $price);
        if (!is_user_logged_in()) {
            simproba_debug_log('Étape P2: Utilisateur non connecté, prix inchangé: ' . $price);
            return $price;
        }
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        simproba_debug_log('Étape P3: Rôles de l\'utilisateur: ' . print_r($user_roles, true));
        global $wpdb;
        $table_name = $wpdb->prefix . 'simproba_settings';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rules = $wpdb->get_results($wpdb->prepare("SELECT role, enable, discount_type, discount_value, categories FROM {$table_name} WHERE post_type = %s AND enable = %s", 'product', 'yes'));
        simproba_debug_log('Étape P4: Règles récupérées: ' . print_r($rules, true));
        if (empty($rules)) {
            simproba_debug_log('Étape P5: Aucune règle active, prix inchangé: ' . $price);
            return $price;
        }
        $product_categories = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'ids']);
        if (is_wp_error($product_categories)) {
            simproba_debug_log('Étape P6: Erreur dans wp_get_post_terms: ' . $product_categories->get_error_message());
            return $price;
        }
        $product_categories = array_map('intval', $product_categories);
        simproba_debug_log('Étape P7: Catégories du produit ID ' . $product->get_id() . ': ' . print_r($product_categories, true));
        foreach ($user_roles as $role) {
            foreach ($rules as $rule) {
                if ($rule->role !== $role) {
                    simproba_debug_log('Étape P8: Rôle ' . $role . ' ne correspond pas à la règle pour ' . $rule->role);
                    continue;
                }
                simproba_debug_log('Étape P9: Vérification de la règle pour le rôle ' . $role);
                $rule_categories_raw = $rule->categories;
                simproba_debug_log('Étape P10: Catégories brutes de la règle: ' . print_r($rule_categories_raw, true));
                $rule_categories = $rule_categories_raw ? json_decode($rule_categories_raw, true) : [];
                simproba_debug_log('Étape P11: Catégories décodées de la règle: ' . print_r($rule_categories, true));
                simproba_debug_log('Étape P12: Type de rule_categories: ' . gettype($rule_categories));
                if (!is_array($rule_categories)) {
                    simproba_debug_log('Étape P13: Erreur - rule_categories n\'est pas un tableau, règle ignorée pour le rôle ' . $role);
                    continue;
                }
                $rule_categories = array_map('intval', $rule_categories);
                simproba_debug_log('Étape P14: Catégories converties en entiers: ' . print_r($rule_categories, true));
                if (!empty($rule_categories)) {
                    $has_matching_category = false;
                    foreach ($product_categories as $cat_id) {
                        simproba_debug_log('Étape P15: Vérification de la catégorie produit ' . $cat_id . ' contre rule_categories: ' . print_r($rule_categories, true));
                        if (in_array($cat_id, $rule_categories, true)) {
                            $has_matching_category = true;
                            simproba_debug_log('Étape P16: Catégorie correspondante trouvée: ' . $cat_id);
                            break;
                        }
                    }
                    if (!$has_matching_category) {
                        simproba_debug_log('Étape P17: Aucune catégorie correspondante, règle ignorée pour le rôle ' . $role);
                        continue;
                    }
                } else {
                    simproba_debug_log('Étape P18: Aucune catégorie spécifiée, remise appliquée à tous les produits pour le rôle ' . $role);
                }
                $discount_value = floatval($rule->discount_value);
                simproba_debug_log('Étape P19: Application de la remise pour le rôle ' . $role . ': type=' . $rule->discount_type . ', valeur=' . $discount_value);
                switch ($rule->discount_type) {
                    case 'percentage':
                        $new_price = $price * (1 - $discount_value / 100);
                        simproba_debug_log('Étape P20: Remise en pourcentage appliquée, nouveau prix=' . $new_price);
                        return $new_price;
                    case 'fixed':
                        $new_price = max(0, $price - $discount_value);
                        simproba_debug_log('Étape P21: Remise fixe appliquée, nouveau prix=' . $new_price);
                        return $new_price;
                    case 'fixed_price':
                        $new_price = $discount_value;
                        simproba_debug_log('Étape P22: Prix fixe appliqué, nouveau prix=' . $new_price);
                        return $new_price;
                    default:
                        simproba_debug_log('Étape P23: Type de remise inconnu: ' . $rule->discount_type);
                        break;
                }
            }
        }
        simproba_debug_log('Étape P24: Aucune règle applicable, prix inchangé: ' . $price);
        return $price;
    }
}

new Simproba_Pricing();
