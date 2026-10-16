<?php
/**
 * Prices per role typed on a product or on one of its variations (advanced option).
 *
 * Stored in the "_simproba_role_prices" meta as array( role slug => price ).
 * A price typed here wins over the role rules of the settings screen.
 */
defined( 'ABSPATH' ) or die( 'No direct access!' );

/**
 * Roles offered on the product screens.
 *
 * @return array role slug => label.
 */
function simproba_product_price_roles() {
	$roles = wp_roles()->get_names();
	/**
	 * Narrow the roles shown on product and variation screens.
	 *
	 * @param array $roles Role slug => label.
	 */
	return (array) apply_filters( 'simproba_product_price_roles', $roles );
}

/**
 * Simple and external products: fields in the General tab, under the sale price.
 */
add_action( 'woocommerce_product_options_pricing', 'simproba_render_product_price_fields' );
function simproba_render_product_price_fields() {
	if ( ! simproba_advanced_enabled() || ! function_exists( 'woocommerce_wp_text_input' ) ) {
		return;
	}

	global $post;
	$prices = array();
	if ( $post ) {
		$saved  = get_post_meta( $post->ID, SIMPROBA_META_ROLE_PRICES, true );
		$prices = is_array( $saved ) ? $saved : array();
	}

	echo '<div class="simproba-role-prices">';
	echo '<p class="form-field"><strong>' . esc_html__( 'Prices per role', 'simple-role-based-pricing' ) . '</strong><br><span class="description">'
		. esc_html__( 'Leave blank to use the role rule. A price typed here wins over it.', 'simple-role-based-pricing' ) . '</span></p>';

	foreach ( simproba_product_price_roles() as $role => $name ) {
		woocommerce_wp_text_input( array(
			'id'        => 'simproba_role_price_' . $role,
			'name'      => 'simproba_role_prices[' . $role . ']',
			/* translators: 1: role name, 2: currency symbol */
			'label'     => sprintf( __( '%1$s (%2$s)', 'simple-role-based-pricing' ), $name, get_woocommerce_currency_symbol() ),
			'data_type' => 'price',
			'value'     => isset( $prices[ $role ] ) ? $prices[ $role ] : '',
		) );
	}
	echo '</div>';
}

add_action( 'woocommerce_process_product_meta', 'simproba_save_product_price_fields', 30 );
function simproba_save_product_price_fields( $post_id ) {
	if ( ! simproba_advanced_enabled() || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its product nonce before firing this hook.
	if ( ! isset( $_POST['simproba_role_prices'] ) || ! is_array( $_POST['simproba_role_prices'] ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by WooCommerce; simproba_sanitize_role_prices() validates every key and price.
	$clean = simproba_sanitize_role_prices( wp_unslash( $_POST['simproba_role_prices'] ) );
	simproba_store_product_role_prices( $post_id, $clean );
}

/**
 * Variations: fields under each variation's price.
 *
 * @param int     $loop           Position in the list.
 * @param array   $variation_data Variation data.
 * @param WP_Post $variation      Variation post.
 */
add_action( 'woocommerce_variation_options_pricing', 'simproba_render_variation_price_fields', 20, 3 );
function simproba_render_variation_price_fields( $loop, $variation_data, $variation ) {
	if ( ! simproba_advanced_enabled() ) {
		return;
	}

	$saved  = get_post_meta( $variation->ID, SIMPROBA_META_ROLE_PRICES, true );
	$prices = is_array( $saved ) ? $saved : array();

	echo '<p class="form-row form-row-full simproba-variation-prices-title"><strong>' . esc_html__( 'Prices per role', 'simple-role-based-pricing' ) . '</strong></p>';

	$i = 0;
	foreach ( simproba_product_price_roles() as $role => $name ) {
		$position = ( 0 === $i % 2 ) ? 'form-row-first' : 'form-row-last';
		++$i;
		$field_id = 'simproba_variation_role_price_' . $loop . '_' . $role;
		echo '<p class="form-row ' . esc_attr( $position ) . '">';
		echo '<label for="' . esc_attr( $field_id ) . '">' . esc_html( sprintf(
			/* translators: 1: role name, 2: currency symbol */
			__( '%1$s (%2$s)', 'simple-role-based-pricing' ),
			$name,
			get_woocommerce_currency_symbol()
		) ) . '</label>';
		echo '<input type="text" class="short wc_input_price" id="' . esc_attr( $field_id ) . '" name="simproba_variation_role_prices[' . esc_attr( (string) $loop ) . '][' . esc_attr( $role ) . ']" value="'
			. esc_attr( isset( $prices[ $role ] ) ? wc_format_localized_price( $prices[ $role ] ) : '' ) . '" />';
		echo '</p>';
	}
}

add_action( 'woocommerce_save_product_variation', 'simproba_save_variation_price_fields', 20, 2 );
function simproba_save_variation_price_fields( $variation_id, $loop ) {
	if ( ! simproba_advanced_enabled() || ! current_user_can( 'edit_post', $variation_id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the "save-variations" nonce before firing this hook.
	if ( ! isset( $_POST['simproba_variation_role_prices'] ) || ! is_array( $_POST['simproba_variation_role_prices'] ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by WooCommerce; the posted array is only read here and cleaned below.
	$all = wp_unslash( $_POST['simproba_variation_role_prices'] );
	if ( ! isset( $all[ $loop ] ) || ! is_array( $all[ $loop ] ) ) {
		return;
	}

	simproba_store_product_role_prices( $variation_id, simproba_sanitize_role_prices( $all[ $loop ] ) );
}

/**
 * Save (or remove) the per-role prices of a product or variation and refresh WooCommerce's caches.
 *
 * @param int   $product_id Product or variation ID.
 * @param array $prices     Already sanitised: role slug => price.
 */
function simproba_store_product_role_prices( $product_id, $prices ) {
	if ( empty( $prices ) ) {
		delete_post_meta( $product_id, SIMPROBA_META_ROLE_PRICES );
	} else {
		update_post_meta( $product_id, SIMPROBA_META_ROLE_PRICES, $prices );
	}

	$parent = wp_get_post_parent_id( $product_id );
	wc_delete_product_transients( $parent ? $parent : $product_id );
}
