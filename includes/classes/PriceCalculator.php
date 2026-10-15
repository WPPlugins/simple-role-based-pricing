<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Simproba_Price_Calculator {

    /** @var Simproba_Price_Calculator|null */
    private static $instance = null;

    /** @var bool Hooks are registered once, whatever the number of instances. */
    private static $hooked = false;

    /** @var array|null Enabled rules (decoded), memoised for the current request. */
    private static $rules_cache = null;

    /**
     * Shared instance: use this instead of `new`.
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Forget the memoised rules (called after every write to the settings table).
     */
    public static function flush_cache() {
        self::$rules_cache = null;
    }

    public function __construct() {
        if ( self::$hooked ) {
            return;
        }
        self::$hooked = true;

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
     * Enabled rules, decoded once per request.
     *
     * @return array List of array( 'role' => string, 'data' => array ).
     */
    private function get_active_rules() {
        if ( null !== self::$rules_cache ) {
            return self::$rules_cache;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table owned by this plugin; result memoised for the request in self::$rules_cache and flushed on every write.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT role, rules FROM " . $wpdb->prefix . "simproba_settings WHERE post_type = %s AND enable = %s",
            'product',
            'yes'
        ) );

        $rules = array();
        if ( ! empty( $rows ) ) {
            foreach ( $rows as $row ) {
                $data = json_decode( $row->rules, true );
                if ( empty( $data ) || ! is_array( $data ) ) {
                    continue;
                }
                $rules[] = array(
                    'role' => $row->role,
                    'data' => $data,
                );
            }
        }

        self::$rules_cache = $rules;
        return $rules;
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

            // Ne PAS appliquer la logique si c'est un produit variable parent
            // (WooCommerce gère la fourchette de prix à partir des variations)
            if ( $product->is_type( 'variable' ) ) {
                unset( $is_calculating[$product_id] );
                return false;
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

            // --- GESTION DES CATÉGORIES ---
            $product_id_for_cats = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
            $product_cats = wc_get_product_term_ids( $product_id_for_cats, 'product_cat' );

            // 2. Priorité Individuelle
            $individual_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
            if ( is_array( $individual_pricing ) && ! empty( $individual_pricing['value'] ) ) {
                $val = (float) $individual_pricing['value'];
                $type = $individual_pricing['type'] ?? 'percentage';
                unset( $is_calculating[$product_id] );
                return $this->apply_discount_logic( $regular_price, $val, $type );
            }

            // 3. Règles par Rôle
            $rules_results = $this->get_active_rules();

            if ( empty( $rules_results ) ) {
                unset( $is_calculating[$product_id] );
                return $regular_price;
            }

            $user_roles    = (array) $user->roles;
            $now           = current_time( 'timestamp' );
            $applied_price = null;

            foreach ( $user_roles as $role ) {
                foreach ( $rules_results as $rule ) {
                    if ( $rule['role'] !== $role ) continue;

                    $rule_data   = $rule['data'];
                    $global_meta = $this->parse_rule_global( $rule_data );

                    // Vérification Planning
                    $start   = ! empty( $global_meta['start'] ) ? strtotime( $global_meta['start'] ) : 0;
                    $end_raw = (string) $global_meta['end'];
                    if ( $end_raw !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_raw ) ) {
                        // Date de fin sans heure : le dernier jour reste inclus.
                        $end_raw .= ' 23:59:59';
                    }
                    $end = ( $end_raw !== '' ) ? strtotime( $end_raw ) : 0;
                    if ( ( $start > 0 && $now < $start ) || ( $end > 0 && $now > $end ) ) {
                        continue;
                    }

                    $global_type  = $global_meta['type'];
                    $global_value = $global_meta['value'];
                    $detail_cats  = $rule_data['categories'] ?? [];

                    // CAS A : MATCH PAR CATÉGORIE
                    if ( ! empty( $detail_cats ) ) {
                        foreach ( $product_cats as $p_cat_id ) {
                            $cat_id_str = (string) $p_cat_id;
                            if ( ! isset( $detail_cats[ $cat_id_str ] ) ) {
                                continue;
                            }
                            $resolved = $this->resolve_category_discount(
                                $detail_cats[ $cat_id_str ],
                                $global_type,
                                $global_value
                            );
                            if ( $resolved['value'] > 0 || $resolved['type'] === 'fixed_price' ) {
                                unset( $is_calculating[ $product_id ] );
                                return $this->apply_discount_logic(
                                    $regular_price,
                                    $resolved['value'],
                                    $resolved['type']
                                );
                            }
                        }
                    }

                    // CAS B : ALL PRODUCTS (aucune catégorie dans la règle)
                    if ( $applied_price === null && empty( $detail_cats ) ) {
                        $applied_price = $this->apply_discount_logic( $regular_price, $global_value, $global_type );
                    }
                }
                if ($applied_price !== null) break;
            }

            unset( $is_calculating[$product_id] );
            return ( $applied_price !== null ) ? $applied_price : $regular_price;

        } catch ( \Throwable $e ) {
            if ( isset( $product_id ) && isset( $is_calculating ) ) {
                unset( $is_calculating[$product_id] );
            }
            return $product->get_regular_price();
        }
    }

    /**
     * Lit discount / planning depuis global{} ou l'ancien format plat (rétrocompat).
     */
    private function parse_rule_global( $rule_data ) {
        $global = is_array( $rule_data['global'] ?? null ) ? $rule_data['global'] : [];

        return [
            'type'  => $global['discount_type'] ?? $rule_data['discount_type'] ?? 'percentage',
            'value' => (float) ( $global['discount_value'] ?? $rule_data['discount_value'] ?? 0 ),
            'start' => $global['date_start'] ?? $rule_data['date_start'] ?? '',
            'end'   => $global['date_end'] ?? $rule_data['date_end'] ?? '',
        ];
    }

    /**
     * Résout type/valeur pour une catégorie (option Global = remise par défaut du rôle).
     */
    private function resolve_category_discount( $cat_setting, $global_type, $global_value ) {
        if ( ! is_array( $cat_setting ) ) {
            return [ 'type' => $global_type, 'value' => $global_value ];
        }

        $type = $cat_setting['type'] ?? 'global';
        if ( $type === 'global' ) {
            return [ 'type' => $global_type, 'value' => $global_value ];
        }

        $val = (float) ( $cat_setting['value'] ?? 0 );
        if ( $val <= 0 && $type !== 'fixed_price' ) {
            return [ 'type' => $global_type, 'value' => $global_value ];
        }

        return [ 'type' => $type, 'value' => $val ];
    }

    /**
     * Calcule le montant final selon le type de remise.
     *
     * Le résultat n'est jamais négatif. Un pourcentage au-delà de 100 vaut 100.
     * Une valeur négative (règle antérieure à 2.6.2) continue de majorer le prix.
     */
    private function apply_discount_logic( $base, $val, $type ) {
        switch ( $type ) {
            case 'percentage':
                $val = min( 100, (float) $val );
                return max( 0, $base * (1 - $val / 100) );
            case 'fixed':
                return max( 0, $base - $val );
            case 'fixed_price':
                return max( 0, (float) $val );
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

Simproba_Price_Calculator::instance();
