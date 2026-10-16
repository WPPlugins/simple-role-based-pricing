<?php
defined('ABSPATH') or die('No direct access!');

// On utilise le filtre WC pour afficher le prix barré si une remise existe
add_filter('woocommerce_get_price_html', 'simproba_custom_price_html', 100, 2);

function simproba_custom_price_html($price_html, $product) {
    if (is_admin() && !wp_doing_ajax()) return $price_html;

    // Guest mode (advanced option): visitors who are not logged in see a login message instead of the price.
    if (simproba_guest_mode_active()) {
        return simproba_guest_message_html();
    }

    // On appelle notre calculateur central (instance partagée : pas de re-déclaration des hooks)
    $calculator = Simproba_Price_Calculator::instance();
    $regular_price = (float) $product->get_regular_price();
    $new_price = $calculator->get_modified_price($product);

    // Si le prix est inférieur au prix régulier, on affiche la remise
    if ($new_price !== false && $new_price < $regular_price) {
        // Prix affichés avec la même règle de taxe que le reste de la boutique.
        $regular_display = wc_get_price_to_display($product, array('price' => $regular_price));
        $new_display     = wc_get_price_to_display($product, array('price' => $new_price));

        if (simproba_adv('display_mode') === 'price_only') {
            return wc_price($new_display) . $product->get_price_suffix();
        }
        return '<del>' . wc_price($regular_display) . '</del> <ins>' . wc_price($new_display) . '</ins>';
    }

    return $price_html;
}

/**
 * Guest mode is on and the visitor is not logged in.
 *
 * @return bool
 */
function simproba_guest_mode_active() {
    if (simproba_adv('guest_mode') !== 'hide') {
        return false;
    }
    // Back-end jobs (cron, WP-CLI) are not visitors.
    if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
        return false;
    }
    return !is_user_logged_in();
}

/**
 * Message that replaces the price for visitors in guest mode.
 *
 * @return string HTML.
 */
function simproba_guest_message_html() {
    $message = trim((string) simproba_adv('guest_message'));
    $login   = esc_url(wc_get_page_permalink('myaccount'));

    if ($message === '') {
        $text = '<a href="' . $login . '">' . esc_html__('Log in to see prices.', 'simple-role-based-pricing') . '</a>';
    } else {
        $text = '<a href="' . $login . '">' . esc_html($message) . '</a>';
    }

    return '<span class="simproba-login-to-see">' . $text . '</span>';
}

// Guest mode: no purchase, no price in structured data.
add_filter('woocommerce_is_purchasable', 'simproba_guest_block_purchase', 100);
add_filter('woocommerce_variation_is_purchasable', 'simproba_guest_block_purchase', 100);
function simproba_guest_block_purchase($purchasable) {
    return simproba_guest_mode_active() ? false : $purchasable;
}

add_filter('woocommerce_structured_data_product', 'simproba_guest_structured_data', 100);
function simproba_guest_structured_data($markup) {
    if (is_array($markup) && simproba_guest_mode_active()) {
        unset($markup['offers']);
    }
    return $markup;
}
