<?php
defined('ABSPATH') or die('No direct access!');

// On utilise le filtre WC pour afficher le prix barré si une remise existe
add_filter('woocommerce_get_price_html', 'simproba_custom_price_html', 100, 2);

function simproba_custom_price_html($price_html, $product) {
    if (is_admin() && !wp_doing_ajax()) return $price_html;

    // On appelle notre calculateur central (instance partagée : pas de re-déclaration des hooks)
    $calculator = Simproba_Price_Calculator::instance();
    $regular_price = (float) $product->get_regular_price();
    $new_price = $calculator->get_modified_price($product);

    // Si le prix est différent du prix régulier, on affiche le barré
    if ($new_price !== false && $new_price < $regular_price) {
        return '<del>' . wc_price($regular_price) . '</del> <ins>' . wc_price($new_price) . '</ins>';
    }

    return $price_html;
}
