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
        add_filter('woocommerce_product_get_sale_price', array($this, 'modify_sale_price'), 100, 2);
        add_filter('woocommerce_product_variation_get_price', array($this, 'modify_product_price'), 100, 2);
        add_filter('woocommerce_product_variation_get_sale_price', array($this, 'modify_sale_price'), 100, 2);

        // Variable products: price range and WooCommerce's own cache of it.
        add_filter('woocommerce_variation_prices_price', array($this, 'modify_variation_range_price'), 100, 3);
        add_filter('woocommerce_variation_prices_sale_price', array($this, 'modify_variation_range_price'), 100, 3);
        add_filter('woocommerce_get_variation_prices_hash', array($this, 'variation_prices_hash'), 100, 3);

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
        if ( is_admin() && ! wp_doing_ajax() ) {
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

            // Pas d'utilisateur connecté : rien à modifier (le prix des autres filtres est conservé).
            if ( ! is_user_logged_in() ) {
                unset( $is_calculating[$product_id] );
                return false;
            }

            $user = wp_get_current_user();

            // 2. Prix défini sur le produit / la variation pour ce rôle (options avancées)
            if ( simproba_advanced_enabled() ) {
                $product_price = $this->get_product_role_price( $product, (array) $user->roles );
                if ( null !== $product_price ) {
                    unset( $is_calculating[ $product_id ] );
                    return $product_price;
                }
            }

            // --- GESTION DES CATÉGORIES ---
            $product_id_for_cats = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
            $product_cats = $this->get_product_category_ids( $product_id_for_cats );

            // 3. Priorité Individuelle
            $individual_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
            if ( is_array( $individual_pricing ) && ! empty( $individual_pricing['value'] ) ) {
                $val  = (float) $individual_pricing['value'];
                $type = $individual_pricing['type'] ?? 'percentage';
                // Un type inconnu n'annule plus la règle de rôle : l'exception est ignorée.
                if ( in_array( $type, simproba_discount_types(), true ) ) {
                    unset( $is_calculating[ $product_id ] );
                    return $this->apply_discount_logic( $regular_price, $val, $type );
                }
            }

            // 4. Règles par Rôle
            $rules_results = $this->get_active_rules();

            if ( empty( $rules_results ) ) {
                unset( $is_calculating[$product_id] );
                return false;
            }

            $now           = current_time( 'timestamp' );
            $lowest        = ( 'lowest' === simproba_adv( 'multi_role' ) );
            $applied_price = null;

            foreach ( (array) $user->roles as $role ) {
                $role_price = $this->price_for_role( $role, $rules_results, $regular_price, $product_cats, $now );
                if ( null === $role_price ) {
                    continue;
                }
                if ( ! $lowest ) {
                    $applied_price = $role_price; // Par défaut : le premier rôle qui a une règle l'emporte.
                    break;
                }
                if ( null === $applied_price || $role_price < $applied_price ) {
                    $applied_price = $role_price;
                }
            }

            unset( $is_calculating[$product_id] );
            return ( $applied_price !== null ) ? $applied_price : false;

        } catch ( \Throwable $e ) {
            if ( isset( $product_id ) && isset( $is_calculating ) ) {
                unset( $is_calculating[$product_id] );
            }
            return $product->get_regular_price();
        }
    }

    /**
     * Price given by the rule of one role, or null when that role has no rule that applies
     * (no rule, outside its dates, or none of the product's categories matches).
     *
     * Same behaviour as before 2.7.0: a matching category wins, otherwise an
     * "all products" rule applies.
     */
    private function price_for_role( $role, $rules, $regular_price, $product_cats, $now ) {
        foreach ( $rules as $rule ) {
            if ( $rule['role'] !== $role ) {
                continue;
            }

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
                        return $this->apply_discount_logic( $regular_price, $resolved['value'], $resolved['type'] );
                    }
                }
                continue;
            }

            // CAS B : ALL PRODUCTS (aucune catégorie dans la règle)
            return $this->apply_discount_logic( $regular_price, $global_value, $global_type );
        }

        return null;
    }

    /**
     * Categories of a product. With the "include subcategories" option, the parent
     * categories follow the product's own ones (the nearest match is found first).
     */
    private function get_product_category_ids( $product_id ) {
        $cats = wc_get_product_term_ids( $product_id, 'product_cat' );

        if ( 'yes' === simproba_adv( 'include_subcats' ) && ! empty( $cats ) ) {
            $all = array_map( 'intval', $cats );
            foreach ( $cats as $cat_id ) {
                foreach ( get_ancestors( (int) $cat_id, 'product_cat', 'taxonomy' ) as $ancestor ) {
                    $all[] = (int) $ancestor;
                }
            }
            $cats = array_values( array_unique( $all ) );
        }

        return $cats;
    }

    /**
     * Fixed price typed on the product (or variation) for one of the user's roles.
     *
     * @param WC_Product $product Product or variation.
     * @param array      $roles   Roles of the current user.
     * @return float|null Null when nothing is set for those roles.
     */
    private function get_product_role_price( $product, $roles ) {
        $prices = $product->get_meta( SIMPROBA_META_ROLE_PRICES, true );
        if ( ! is_array( $prices ) || empty( $prices ) ) {
            return null;
        }

        $lowest = ( 'lowest' === simproba_adv( 'multi_role' ) );
        $found  = null;
        foreach ( $roles as $role ) {
            if ( ! isset( $prices[ $role ] ) || '' === $prices[ $role ] || ! is_numeric( $prices[ $role ] ) ) {
                continue;
            }
            $price = $this->round_price( max( 0, (float) $prices[ $role ] ) );
            if ( ! $lowest ) {
                return $price;
            }
            if ( null === $found || $price < $found ) {
                $found = $price;
            }
        }

        return $found;
    }

    /**
     * Round to the store's price decimals so the displayed unit price is the charged one.
     */
    private function round_price( $price ) {
        return round( (float) $price, wc_get_price_decimals() );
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
                return $this->round_price( max( 0, $base * (1 - $val / 100) ) );
            case 'fixed':
                return $this->round_price( max( 0, $base - $val ) );
            case 'fixed_price':
                return $this->round_price( max( 0, (float) $val ) );
            default:
                return $base;
        }
    }

    /**
     * Admin screens and AJAX calls made from them (adding a line to an order, quick edit, loading
     * variations) must see the catalogue price: the manager's own roles are not the customer's.
     * AJAX sent from a shop page (theme quick view...) still gets role prices.
     */
    private function is_backoffice_request() {
        if ( ! is_admin() ) {
            return false;
        }
        if ( ! wp_doing_ajax() ) {
            return true;
        }
        $referer = wp_get_referer();
        return $referer && 0 === strpos( $referer, admin_url() );
    }

    /**
     * Hook de filtrage du prix pour l'affichage frontal
     */
    public function modify_product_price( $price, $product ) {
        // Ne pas modifier en admin (sauf AJAX comme le panier latéral)
        if ( $this->is_backoffice_request() ) {
            return $price;
        }

        // Protection REST API pour les services tiers
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'manage_woocommerce' ) ) {
            return $price;
        }

        $new_price = $this->get_modified_price( $product );

        return ( $new_price !== false ) ? $new_price : $price;
    }

    /**
     * Sale price filter: only report a sale price when a real reduction applies, so
     * guests and products without a rule keep an empty sale price (themes and product
     * feeds test it).
     */
    public function modify_sale_price( $price, $product ) {
        if ( $this->is_backoffice_request() ) {
            return $price;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'manage_woocommerce' ) ) {
            return $price;
        }

        $new_price = $this->get_modified_price( $product );
        if ( false !== $new_price && (float) $new_price < (float) $product->get_regular_price() ) {
            return $new_price;
        }

        return $price;
    }

    /**
     * Price range of a variable product (WooCommerce reads the variations itself,
     * so the unit price filters above are not enough).
     *
     * @param string|float $price     Price of one variation.
     * @param WC_Product   $variation The variation.
     * @param WC_Product   $parent    The variable product.
     */
    public function modify_variation_range_price( $price, $variation = null, $parent = null ) {
        if ( $this->is_backoffice_request() ) {
            return $price;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'manage_woocommerce' ) ) {
            return $price;
        }
        if ( ! $variation instanceof WC_Product ) {
            return $price;
        }

        $new_price = $this->get_modified_price( $variation );
        if ( false === $new_price ) {
            return $price;
        }

        // Keep WooCommerce's own value when nothing changed (it may be tax-adjusted).
        if ( (float) $new_price === (float) $variation->get_regular_price() ) {
            return $price;
        }

        return $new_price;
    }

    /**
     * Does an enabled rule carry a start or end date? Then its price changes without any save,
     * so the cached ranges are keyed by the hour.
     */
    private function has_scheduled_rules() {
        foreach ( $this->get_active_rules() as $rule ) {
            $global = $this->parse_rule_global( $rule['data'] );
            if ( ! empty( $global['start'] ) || ! empty( $global['end'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * WooCommerce caches variable-product price ranges: the cache key must change with
     * the shopper's roles and with the rules, otherwise one role sees another one's range.
     */
    public function variation_prices_hash( $hash, $product = null, $for_display = false ) {
        if ( ! is_user_logged_in() ) {
            $hash['simproba'] = 'guest';
            return $hash;
        }

        $user = wp_get_current_user();
        $hash['simproba'] = md5( wp_json_encode( array(
            'roles'    => array_values( (array) $user->roles ),
            'user'     => get_user_meta( $user->ID, '_simproba_custom_pricing', true ) ? (int) $user->ID : 0,
            'version'  => (string) get_option( 'simproba_rules_version', '' ),
            'advanced' => simproba_advanced_enabled() ? array( simproba_adv( 'multi_role' ), simproba_adv( 'include_subcats' ) ) : 0,
            'window'   => $this->has_scheduled_rules() ? gmdate( 'YmdH' ) : 0,
        ) ) );

        return $hash;
    }
}

Simproba_Price_Calculator::instance();
