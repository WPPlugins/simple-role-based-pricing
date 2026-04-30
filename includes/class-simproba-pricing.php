<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Simproba_Pricing {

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
    private function get_modified_price( $product ) {
        if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
            return false;
        }

        // 1. Empêcher les boucles infinies de calcul
        static $is_calculating = false;
        if ( $is_calculating ) {
            return $product->get_regular_price();
        }
        $is_calculating = true;

        try {
            $regular_price = (float) $product->get_regular_price();
            $current_price = (float) $product->get_price( 'edit' );

            // 2. Priorité aux soldes natives WC (on ne cumule pas par défaut)
            if ( $product->is_on_sale() || $current_price < $regular_price ) {
                $is_calculating = false;
                return $current_price;
            }

            if ( ! $regular_price || ! is_user_logged_in() ) {
                $is_calculating = false;
                return $regular_price;
            }

            // 3. Protection si un coupon "Usage individuel" est appliqué
            if ( ! is_admin() && did_action( 'woocommerce_init' ) && WC()->cart && WC()->cart->get_applied_coupons() ) {
                foreach ( WC()->cart->get_applied_coupons() as $code ) {
                    $coupon = new WC_Coupon( $code );
                    if ( $coupon->get_individual_use() ) {
                        $is_calculating = false;
                        return $regular_price;
                    }
                }
            }

            $user = wp_get_current_user();

            // 4. Vérification d'une remise individuelle (User Meta)
            $individual_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
            if ( is_array( $individual_pricing ) && ! empty( $individual_pricing['value'] ) ) {
                $val  = (float) $individual_pricing['value'];
                $type = $individual_pricing['type'] ?? 'percentage';
                $is_calculating = false;
                return $this->apply_discount_logic( $regular_price, $val, $type );
            }

            // 5. Vérification des règles par rôle (Base de données)
            global $wpdb;
			$table_name = esc_sql( $wpdb->prefix . 'simproba_settings' );
			$rules = $wpdb->get_results( $wpdb->prepare( "SELECT role, discount_type, discount_value, categories FROM $table_name WHERE post_type = %s AND enable = %s", 'product', 'yes' ) );

            if ( ! empty( $rules ) ) {
                $user_roles   = (array) $user->roles;
                $product_cats = array_map( 'intval', $product->get_category_ids() );

                foreach ( $user_roles as $role ) {
                    foreach ( $rules as $rule ) {
                        if ( $rule->role === $role ) {
                            $rule_cats = $rule->categories ? json_decode( $rule->categories, true ) : [];
                            
                            // Si pas de catégories spécifiées (All Products) ou si le produit est dans une catégorie cible
                            if ( empty( $rule_cats ) || array_intersect( $product_cats, array_map('intval', (array)$rule_cats) ) ) {
                                $is_calculating = false;
                                return $this->apply_discount_logic( $regular_price, (float)$rule->discount_value, $rule->discount_type );
                            }
                        }
                    }
                }
            }

            $is_calculating = false;
            return $regular_price;

        } catch ( Exception $e ) {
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

new Simproba_Pricing();
