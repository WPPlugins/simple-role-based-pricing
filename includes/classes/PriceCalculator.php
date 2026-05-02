<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Simproba_Price_Calculator {

    public function __construct() {
        // Hooks pour l'affichage des prix (Boutique, Fiche produit)
        add_filter('woocommerce_product_get_price', array($this, 'modify_product_price'), 100, 2);
        add_filter('woocommerce_product_get_sale_price', array($this, 'modify_product_price'), 100, 2);
        add_filter('woocommerce_product_variation_get_price', array($this, 'modify_product_price'), 100, 2);
        add_filter('woocommerce_product_variation_get_sale_price', array($this, 'modify_product_price'), 100, 2);

        // Hook pour le calcul effectif dans le panier
        add_action('woocommerce_before_calculate_totals', array($this, 'adjust_cart_item_prices'), 99);

        // Recalcul lors de la connexion
        add_action('wp_login', array($this, 'recalc_on_login'), 10);
    }

    /**
     * Force le recalcul du panier à la connexion pour appliquer les remises de rôle
     */
    public function recalc_on_login() {
        if ( function_exists('WC') && WC()->cart ) {
            WC()->cart->calculate_totals();
        }
    }

    /**
     * Modifie les prix des articles directement dans l'objet panier
     */
    public function adjust_cart_item_prices($cart) {
        if ( is_admin() && ! defined('DOING_AJAX') ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        foreach ( $cart->get_cart() as $cart_item ) {
            $product = $cart_item['data'];
            $new_price = $this->get_modified_price($product);

            if ( $new_price !== false ) {
                $product->set_price($new_price);
            }
        }
    }

    /**
     * Logique centrale de calcul du prix modifié
     */
    public function get_modified_price( $product ) {
        if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
            return false;
        }

        static $is_calculating = false;
        if ( $is_calculating ) {
            return $product->get_regular_price();
        }
        $is_calculating = true;

        try {
            $product_id = $product->get_id();
            $regular_price = (float) $product->get_regular_price();
            $current_price = (float) $product->get_price( 'edit' );

            // 1. Priorité aux soldes natives
            if ( $product->is_on_sale() || $current_price < $regular_price ) {
                $is_calculating = false;
                return $current_price;
            }

            if ( ! $regular_price || ! is_user_logged_in() ) {
                $is_calculating = false;
                return $regular_price;
            }

            $user = wp_get_current_user();
            //simproba_debug_log("--- Début calcul pour Produit #$product_id (User: {$user->user_login}) ---");

            // 2. Priorité Individuelle (User Meta)
            $individual_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
            if ( is_array( $individual_pricing ) && ! empty( $individual_pricing['value'] ) ) {
                $val  = (float) $individual_pricing['value'];
                $type = $individual_pricing['type'] ?? 'percentage';
                //simproba_debug_log("Match: Prix individuel trouvé ($val / $type)");
                $is_calculating = false;
                return $this->apply_discount_logic( $regular_price, $val, $type );
            }

            // 3. Règles par Rôle
            global $wpdb;
            $table_name = esc_sql($wpdb->prefix . 'simproba_settings');
            $rules_results = $wpdb->get_results( $wpdb->prepare(
                "SELECT role, discount_type, discount_value, categories, rules FROM $table_name WHERE post_type = %s AND enable = %s", 
                'product', 'yes'
            ) );

            if ( empty( $rules_results ) ) {
                //simproba_debug_log("Aucune règle active trouvée en BDD.");
                $is_calculating = false;
                return $regular_price;
            }

            $user_roles   = (array) $user->roles;
            $product_cats = array_map( 'intval', $product->get_category_ids() );
            $now          = current_time( 'timestamp' );
            $applied_price = null;

            //simproba_debug_log("Roles utilisateur: " . implode(', ', $user_roles));
            //simproba_debug_log("Catégories du produit: " . implode(', ', $product_cats));

            foreach ( $user_roles as $role ) {
                foreach ( $rules_results as $rule ) {
                    if ( $rule->role !== $role ) continue;

                    //simproba_debug_log("Analyse règle pour le rôle: $role");

                    // Vérification Planning
                    if ( ! empty( $rule->rules ) ) {
                        $planning = json_decode( $rule->rules, true );
                        $start = !empty($planning['date_start']) ? strtotime($planning['date_start']) : 0;
                        $end   = !empty($planning['date_end']) ? strtotime($planning['date_end']) : 0;
                        if ( ( $start > 0 && $now < $start ) || ( $end > 0 && $now > $end ) ) {
                            simproba_debug_log("Règle ignorée (Planning hors dates)");
                            continue;
                        }
                    }

                    $rule_cats = $rule->categories ? json_decode( $rule->categories, true ) : [];

                    // CAS A : DETAIL
                    $rule_data = ! empty( $rule->rules ) ? json_decode( $rule->rules, true ) : [];
                    $detail_cats = $rule_data['categories'] ?? [];

                    if ( ! empty( $detail_cats ) ) {
                        //simproba_debug_log("Analyse Détail dans 'rules' pour le rôle $role");

                        foreach ( $product_cats as $p_cat_id ) {
                            $cat_id_str = (string)$p_cat_id;

                            // On vérifie si cette catégorie de produit existe dans le JSON detail
                            if ( isset( $detail_cats[$cat_id_str] ) ) {
                                $cat_setting = $detail_cats[$cat_id_str];

                                // Si la valeur est > 0, on applique ce prix/remise spécifique
                                if ( isset($cat_setting['value']) && (float)$cat_setting['value'] > 0 ) {
                                    $val  = (float)$cat_setting['value'];
                                    $type = $cat_setting['type'] ?? $rule->discount_type;

                                    //simproba_debug_log("!!! MATCH DÉTAIL TROUVÉ !!! Cat #$cat_id_str -> $val ($type)");
                                    $is_calculating = false;
                                    return $this->apply_discount_logic( $regular_price, $val, $type );
                                }

                                // Si la valeur est 0 ou "global", on prend la remise par défaut de la règle
                                //simproba_debug_log("Match Catégorie #$cat_id_str (Mode Global). Remise: {$rule->discount_value}");
                                $applied_price = $this->apply_discount_logic( $regular_price, (float)$rule->discount_value, $rule->discount_type );
                                break; // On a trouvé la catégorie, pas besoin de checker les autres du produit
                            }
                        }
                    }

                    // CAS B : GLOBAL (Si aucune catégorie spécifique n'a matché au dessus)
                    else if ( $applied_price === null ) {
                        //simproba_debug_log("Match GLOBAL (Pas de catégories définies)");
                        $applied_price = $this->apply_discount_logic( $regular_price, (float)$rule->discount_value, $rule->discount_type );
                    }
                }
                if ($applied_price !== null) break;
            }

            if ( $applied_price !== null ) {
                //simproba_debug_log("Prix final appliqué: $applied_price");
                $is_calculating = false;
                return $applied_price;
            }

            //simproba_debug_log("Aucun match trouvé, retour prix régulier.");
            $is_calculating = false;
            return $regular_price;

        } catch ( Exception $e ) {
            simproba_debug_log("ERREUR FATALE: " . $e->getMessage());
            $is_calculating = false;
            return $product->get_regular_price();
        }
    }

    /**
     * Calcule le montant final selon le type de remise
     */
    private function apply_discount_logic( $base, $val, $type ) {
        switch ( $type ) {
            case 'percentage':
                return $base * (1 - $val / 100);
            case 'fixed':
                return max( 0, $base - $val );
            case 'fixed_price':
                return $val;
            default:
                return $base;
        }
    }

    /**
     * Hook de filtrage du prix pour l'affichage frontal
     */
    public function modify_product_price( $price, $product ) {
        // Ne pas modifier en admin (sauf AJAX comme le panier latéral)
        if ( is_admin() && ! wp_doing_ajax() && ! defined( 'DOING_CRON' ) ) {
            return $price;
        }

        // Protection REST API pour les services tiers
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'manage_woocommerce' ) ) {
            return $price;
        }

        $new_price = $this->get_modified_price( $product );

        return ( $new_price !== false ) ? $new_price : $price;
    }
}

new Simproba_Price_Calculator();
