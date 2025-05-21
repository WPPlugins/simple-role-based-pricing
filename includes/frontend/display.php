<?php
defined('ABSPATH') or die('No direct access!');

simproba_debug_log('Chargement de includes/frontend/display.php');

add_filter('woocommerce_get_price_html', 'simproba_apply_discount_html', 1000, 2);
add_filter('woocommerce_product_get_price', 'simproba_apply_discount_price', 1000, 2);
add_filter('woocommerce_product_variation_get_price', 'simproba_apply_discount_price', 1000, 2);
add_filter('woocommerce_blocks_product_grid_item_price', 'simproba_apply_discount_block', 1000, 3);

function simproba_calculate_discount($original_price, $discount_type, $discount_value) {
    $new_price = $original_price;
    switch ($discount_type) {
        case 'percentage':
            $new_price = $original_price * (1 - $discount_value / 100);
            break;
        case 'fixed':
            $new_price = $original_price - $discount_value;
            break;
        case 'fixed_price':
            $new_price = $discount_value;
            break;
    }
    return max(0, $new_price);
}

function simproba_apply_discount_html($price_html, $product) {
    simproba_debug_log('Vérification de la remise HTML pour le produit ' . $product->get_id());
    if (!is_user_logged_in()) {
        simproba_debug_log('Utilisateur non connecté, remise non appliquée pour le produit ' . $product->get_id());
        return $price_html;
    }

    $user = wp_get_current_user();
    $roles = (array) $user->roles;
    simproba_debug_log('Rôles utilisateur pour le produit ' . $product->get_id() . ' : ' . implode(', ', $roles));
    $role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
    $settings = $role_pricing_settings->get_settings();

    foreach ($roles as $role) {
        if (isset($settings[$role])) {
            $discount_type = $settings[$role]['discount_type'];
            $discount_value = floatval($settings[$role]['discount_value']);
            simproba_debug_log("Application de la remise pour le rôle $role sur le produit {$product->get_id()} : type=$discount_type, valeur=$discount_value");

            $original_price = floatval($product->get_regular_price());
            $new_price = simproba_calculate_discount($original_price, $discount_type, $discount_value);

            if ($new_price >= 0) {
                $new_price = round($new_price, wc_get_price_decimals());
                $price_html = wc_price($new_price);
                if ($new_price < $original_price) {
                    $price_html = '<del>' . wc_price($original_price) . '</del> <ins>' . $price_html . '</ins>';
                }
                simproba_debug_log("Prix HTML modifié pour le produit {$product->get_id()} : {$original_price} -> {$new_price}");
                return $price_html;
            }
        }
    }

    simproba_debug_log('Aucune remise applicable pour le produit ' . $product->get_id());
    return $price_html;
}

function simproba_apply_discount_price($price, $product) {
    simproba_debug_log('Vérification du prix brut pour le produit ' . $product->get_id());
    if (!is_user_logged_in()) {
        simproba_debug_log('Utilisateur non connecté, prix brut non modifié pour le produit ' . $product->get_id());
        return $price;
    }

    $user = wp_get_current_user();
    $roles = (array) $user->roles;
    $role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
    $settings = $role_pricing_settings->get_settings();

    foreach ($roles as $role) {
        if (isset($settings[$role])) {
            $discount_type = $settings[$role]['discount_type'];
            $discount_value = floatval($settings[$role]['discount_value']);
            $original_price = floatval($price);
            $new_price = simproba_calculate_discount($original_price, $discount_type, $discount_value);

            if ($new_price >= 0) {
                simproba_debug_log("Prix brut modifié pour le produit {$product->get_id()} : {$original_price} -> {$new_price}");
                return $new_price;
            }
        }
    }

    simproba_debug_log('Aucun changement de prix brut pour le produit ' . $product->get_id());
    return $price;
}

function simproba_apply_discount_block($price_html, $data, $product) {
    simproba_debug_log('Application de la remise pour le bloc WooCommerce sur le produit ' . $product->get_id());
    return simproba_apply_discount_html($price_html, $product);
}
