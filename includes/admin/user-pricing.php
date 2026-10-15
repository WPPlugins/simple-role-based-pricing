<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Afficher les champs dans le profil utilisateur
add_action( 'show_user_profile', 'simproba_add_custom_pricing_fields' );
add_action( 'edit_user_profile', 'simproba_add_custom_pricing_fields' );

function simproba_add_custom_pricing_fields( $user ) {
    if ( ! current_user_can( 'manage_woocommerce' ) ) return;

    $custom_pricing = get_user_meta( $user->ID, '_simproba_custom_pricing', true );
    $type = isset( $custom_pricing['type'] ) ? $custom_pricing['type'] : '';
    $value = isset( $custom_pricing['value'] ) ? $custom_pricing['value'] : '';

    wp_nonce_field( 'simproba_user_pricing_nonce', 'simproba_user_pricing_nonce_field' );
    ?>
    <h3><?php esc_html_e("Simple Role Based Pricing - Individual", "simple-role-based-pricing"); ?></h3>
    <table class="form-table">
        <tr>
            <th><label for="simproba_user_price_type"><?php esc_html_e("Discount Type", "simple-role-based-pricing"); ?></label></th>
            <td>
                <select name="simproba_user_price_type" id="simproba_user_price_type">
                    <option value=""><?php esc_html_e("None (Use Role Default)", "simple-role-based-pricing"); ?></option>
                    <option value="percentage" <?php selected($type, 'percentage'); ?>><?php esc_html_e("Percentage (%)", "simple-role-based-pricing"); ?></option>
                    <option value="fixed" <?php selected($type, 'fixed'); ?>><?php esc_html_e('Fixed Amount ', 'simple-role-based-pricing'); echo esc_html(get_woocommerce_currency_symbol()); ?></option>
                    <option value="fixed_price" <?php selected($type, 'fixed_price'); ?>><?php esc_html_e('Fixed Price (Final) ', 'simple-role-based-pricing'); echo esc_html(get_woocommerce_currency_symbol()); ?></option>
                </select>
            </td>
        </tr>
        <tr>
            <th><label for="simproba_user_price_value"><?php esc_html_e("Discount Value", "simple-role-based-pricing"); ?></label></th>
            <td>
                <input type="number" name="simproba_user_price_value" id="simproba_user_price_value" value="<?php echo esc_attr($value); ?>" class="regular-text" step="0.01">
            </td>
        </tr>
    </table>
    <?php
}

// Sauvegarder les données
add_action( 'personal_options_update', 'simproba_save_custom_pricing_fields' );
add_action( 'edit_user_profile_update', 'simproba_save_custom_pricing_fields' );

function simproba_save_custom_pricing_fields( $user_id ) {
    if ( ! current_user_can( 'manage_woocommerce' ) ) return;

    // Sécurité : Nonce + Unslash
    if ( ! isset( $_POST['simproba_user_pricing_nonce_field'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['simproba_user_pricing_nonce_field'] ) ), 'simproba_user_pricing_nonce' ) ) {
        return;
    }

    // Sécurité : Validation des index + Unslash
    $type  = isset( $_POST['simproba_user_price_type'] ) ? sanitize_text_field( wp_unslash( $_POST['simproba_user_price_type'] ) ) : '';
    $value = isset( $_POST['simproba_user_price_value'] ) ? sanitize_text_field( wp_unslash( $_POST['simproba_user_price_value'] ) ) : '';

    // Type limité à la liste connue, valeur numérique (un pourcentage ne dépasse pas 100).
    $type = ( '' === $type ) ? '' : simproba_sanitize_discount_type( $type, '' );
    if ( '' !== $type ) {
        $value = (string) simproba_sanitize_discount_value( $type, $value );
    }

    $data = [
        'type'  => $type,
        'value' => $value
    ];

    if ( empty( $data['type'] ) ) {
        delete_user_meta( $user_id, '_simproba_custom_pricing' );
    } else {
        update_user_meta( $user_id, '_simproba_custom_pricing', $data );
    }
}
