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

    // === ANTI-BOUCLE (amélioré) ===
    static $is_calculating = [];
    $product_id = $product->get_id();
    if ( isset( $is_calculating[$product_id] ) ) {
        return $product->get_regular_price();
    }
    $is_calculating[$product_id] = true;

    try {
        $regular_price = (float) $product->get_regular_price();
        $current_price = (float) $product->get_price( 'edit' );

        // 1. PRIORITÉ AUX PROMOS / SOLDES EXISTANTES
        if ( $product->is_on_sale() || $current_price < $regular_price ) {
            unset( $is_calculating[$product_id] );
            return $current_price;
        }

        // ==================== CORRECTION PRINCIPALE ====================
        // Ne PAS appliquer la logique si c'est un produit variable parent
        // (c'est ce qui cassait tes tests au "reset variations")
        if ( $product->is_type( 'variable' ) ) {
            unset( $is_calculating[$product_id] );
            return false;                    // On laisse WooCommerce gérer le prix (range / min)
        }

        // Prix régulier vide ou zéro (variation sans prix, etc.)
        if ( ! $regular_price || $regular_price <= 0 ) {
            unset( $is_calculating[$product_id] );
            return false;
        }

        // Pas d'utilisateur connecté
        if ( ! is_user_logged_in() ) {
            unset( $is_calculating[$product_id] );
            return $regular_price;
        }

        $user = wp_get_current_user();

        // --- GESTION DES CATÉGORIES (version plus fiable) ---
        $product_id_for_cats = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
        $product_cats = wc_get_product_term_ids( $product_id_for_cats, 'product_cat' ); // Mieux que wp_get_post_terms

        // 2. Priorité Individuelle
        $individual_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
        if ( is_array( $individual_pricing ) && ! empty( $individual_pricing['value'] ) ) {
            $val = (float) $individual_pricing['value'];
            $type = $individual_pricing['type'] ?? 'percentage';
            unset( $is_calculating[$product_id] );
            return $this->apply_discount_logic( $regular_price, $val, $type );
        }

            // 3. Règles par Rôle
            global $wpdb;

            $rules_results = $wpdb->get_results( $wpdb->prepare(
                "SELECT role, rules FROM " . $wpdb->prefix . "simproba_settings WHERE post_type = %s AND enable = %s", 
                'product', 'yes'
            ) );

            if ( empty( $rules_results ) ) {
                unset( $is_calculating[$product_id] );
                return $regular_price;
            }

            $user_roles    = (array) $user->roles;
            $now           = current_time( 'timestamp' );
            $applied_price = null;

            foreach ( $user_roles as $role ) {
                foreach ( $rules_results as $rule ) {
                    if ( $rule->role !== $role ) continue;

                    $rule_data = json_decode( $rule->rules, true );
                    if ( empty( $rule_data ) ) continue;

                    // Vérification Planning
                    $start = !empty($rule_data['date_start']) ? strtotime($rule_data['date_start']) : 0;
                    $end   = !empty($rule_data['date_end']) ? strtotime($rule_data['date_end']) : 0;
                    if ( ( $start > 0 && $now < $start ) || ( $end > 0 && $now > $end ) ) {
                        continue;
                    }

                    // On récupère les infos globales du JSON (car les colonnes SQL n'existent plus)
                    $global_type  = $rule_data['discount_type'] ?? 'percentage';
                    $global_value = (float)($rule_data['discount_value'] ?? 0);
                    $detail_cats  = $rule_data['categories'] ?? [];

                    // CAS A : MATCH PAR CATÉGORIE
                    if ( ! empty( $detail_cats ) ) {
                        foreach ( $product_cats as $p_cat_id ) {
                            $cat_id_str = (string)$p_cat_id;
                            if ( isset( $detail_cats[$cat_id_str] ) ) {
                                $cat_setting = $detail_cats[$cat_id_str];
                                
                                // Si valeur spécifique > 0
                                if ( isset($cat_setting['value']) && (float)$cat_setting['value'] > 0 ) {
                                    $val  = (float)$cat_setting['value'];
                                    $type = $cat_setting['type'] ?? $global_type;
                                    unset( $is_calculating[$product_id] );
                                    return $this->apply_discount_logic( $regular_price, $val, $type );
                                }
                                
                                // Sinon on applique la remise globale de ce rôle
                                $applied_price = $this->apply_discount_logic( $regular_price, $global_value, $global_type );
                                break;
                            }
                        }
                    }

                    // CAS B : GLOBAL (Si aucune catégorie n'est définie dans la règle)
                    if ( $applied_price === null && empty($detail_cats) ) {
                        $applied_price = $this->apply_discount_logic( $regular_price, $global_value, $global_type );
                    }
                }
                if ($applied_price !== null) break;
            }

            unset( $is_calculating[$product_id] );
            return ( $applied_price !== null ) ? $applied_price : $regular_price;

        } catch ( Exception $e ) {
            if ( isset( $product_id ) && isset( $is_calculating ) ) {
                unset( $is_calculating[$product_id] );
            }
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
