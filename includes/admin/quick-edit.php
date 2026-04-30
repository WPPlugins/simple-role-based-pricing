<?php
defined('ABSPATH') or die('No direct access!');

add_action('quick_edit_custom_box', 'simproba_quick_edit_fields', 10, 2);
function simproba_quick_edit_fields($column_name, $post_type) {
    if ($post_type !== 'product' || $column_name !== 'name') return;
    
    $role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
    $roles = $role_pricing_settings->get_active_roles();
    
    simproba_debug_log('Champs d\'édition rapide affichés pour les rôles : ' . implode(', ', $roles));
    wp_nonce_field('simproba_quick_edit_nonce', 'simproba_quick_edit_nonce_field');
    ?>
    <fieldset class="inline-edit-col-right">
        <div class="inline-edit-col">
            <h4><?php esc_html_e('Role Based Pricing', 'simple-role-based-pricing'); ?></h4>
            <?php foreach ($roles as $role) : ?>
                <label>
                    <span class="title"><?php echo esc_html(ucfirst($role)); ?> <?php esc_html_e('Discount Type', 'simple-role-based-pricing'); ?></span>
                    <span class="input-text-wrap">
                        <select name="simproba_discount_type_<?php echo esc_attr($role); ?>">
                            <option value=""><?php esc_html_e('None', 'simple-role-based-pricing'); ?></option>
                            <option value="percentage"><?php esc_html_e('Percentage', 'simple-role-based-pricing'); ?></option>
                            <option value="fixed"><?php esc_html_e('Fixed Amount', 'simple-role-based-pricing'); ?></option>
                        </select>
                    </span>
                </label>
                <label>
                    <span class="title"><?php echo esc_html(ucfirst($role)); ?> <?php esc_html_e('Discount Value', 'simple-role-based-pricing'); ?></span>
                    <span class="input-text-wrap">
                        <input type="number" name="simproba_discount_value_<?php echo esc_attr($role); ?>" class="text" value="" step="0.01" min="0">
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <?php
}

add_action('save_post', 'simproba_save_quick_edit', 10, 2);
function simproba_save_quick_edit($post_id, $post) {
    // 1. Vérifications de base
    if ($post->post_type !== 'product' || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    
    // 2. Vérification des permissions
    if (!current_user_can('edit_post', $post_id)) {
        simproba_debug_log('Erreur : Utilisateur non autorisé à modifier le produit ' . $post_id);
        return;
    }
    
    // 3. Vérification du Nonce (avec wp_unslash)
    if (!isset($_POST['simproba_quick_edit_nonce_field']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['simproba_quick_edit_nonce_field'])), 'simproba_quick_edit_nonce')) {
        return;
    }

    $role_pricing_settings = Simproba_Role_Pricing_Settings::get_instance();
    $roles = $role_pricing_settings->get_active_roles();

    foreach ($roles as $role) {
        // Type de remise
        $field_type = "simproba_discount_type_$role";
        if (isset($_POST[$field_type])) {
            $discount_type = sanitize_text_field(wp_unslash($_POST[$field_type]));
            if (in_array($discount_type, ['', 'percentage', 'fixed'], true)) {
                update_post_meta($post_id, "simproba_discount_type_$role", $discount_type);
                simproba_debug_log("Mise à jour du type de remise pour le rôle $role sur le produit $post_id : $discount_type");
            }
        }
        
        // Valeur de remise
        $field_value = "simproba_discount_value_$role";
        if (isset($_POST[$field_value])) {
            $discount_value = sanitize_text_field(wp_unslash($_POST[$field_value]));
            $discount_value = ($discount_value !== '') ? floatval($discount_value) : '';
            
            if ($discount_value === '' || $discount_value >= 0) {
                update_post_meta($post_id, "simproba_discount_value_$role", $discount_value);
                simproba_debug_log("Mise à jour de la valeur de remise pour le rôle $role sur le produit $post_id : $discount_value");
            }
        }
    }
}
