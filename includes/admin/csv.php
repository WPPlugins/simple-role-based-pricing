<?php
/**
 * CSV: prices per role ride on WooCommerce's own product exporter and importer
 * (Products → Export / Import). One column per role, named "Role price: <role slug>".
 * Only active when the advanced options are on.
 *
 * Importing: an empty cell leaves the price as it is; to remove a price, clear the field on the product.
 */
defined( 'ABSPATH' ) or die( 'No direct access!' );

define( 'SIMPROBA_CSV_PREFIX', 'simproba_price_' );
define( 'SIMPROBA_CSV_HEADER', 'Role price: ' );

/**
 * Role slugs known to the store, keyed by their lower-case form.
 *
 * @return array lower-case slug => real slug.
 */
function simproba_csv_roles() {
	$map = array();
	foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
		$map[ strtolower( $role ) ] = $role;
	}
	return $map;
}

/* ---------------------------------------------------------------- Export */

add_filter( 'woocommerce_product_export_product_default_columns', 'simproba_csv_export_columns' );
function simproba_csv_export_columns( $columns ) {
	if ( ! simproba_advanced_enabled() ) {
		return $columns;
	}
	foreach ( simproba_csv_roles() as $slug ) {
		$columns[ SIMPROBA_CSV_PREFIX . $slug ] = SIMPROBA_CSV_HEADER . $slug;
	}
	return $columns;
}

// One value filter per role (WooCommerce looks the filter up by column name).
add_action( 'init', 'simproba_csv_register_export_filters', 99 );
function simproba_csv_register_export_filters() {
	foreach ( simproba_csv_roles() as $slug ) {
		add_filter( 'woocommerce_product_export_product_column_' . SIMPROBA_CSV_PREFIX . $slug, 'simproba_csv_export_value', 10, 3 );
	}
}

function simproba_csv_export_value( $value, $product, $column_id ) {
	if ( ! simproba_advanced_enabled() || ! $product instanceof WC_Product ) {
		return $value;
	}
	$slug   = substr( $column_id, strlen( SIMPROBA_CSV_PREFIX ) );
	$prices = $product->get_meta( SIMPROBA_META_ROLE_PRICES, true );
	if ( is_array( $prices ) && isset( $prices[ $slug ] ) ) {
		return $prices[ $slug ];
	}
	return '';
}

/* ---------------------------------------------------------------- Import */

// Recognise our columns when the file is mapped automatically.
add_filter( 'woocommerce_csv_product_import_mapping_default_columns', 'simproba_csv_import_default_columns' );
function simproba_csv_import_default_columns( $columns ) {
	if ( ! simproba_advanced_enabled() ) {
		return $columns;
	}
	foreach ( simproba_csv_roles() as $slug ) {
		$columns[ SIMPROBA_CSV_HEADER . $slug ] = SIMPROBA_CSV_PREFIX . $slug;
	}
	return $columns;
}

// Offer them in the mapping drop-downs.
add_filter( 'woocommerce_csv_product_import_mapping_options', 'simproba_csv_import_mapping_options' );
function simproba_csv_import_mapping_options( $options ) {
	if ( ! simproba_advanced_enabled() ) {
		return $options;
	}
	$group = array();
	foreach ( simproba_csv_roles() as $slug ) {
		/* translators: %s: role slug */
		$group[ SIMPROBA_CSV_PREFIX . $slug ] = sprintf( __( 'Role price: %s', 'simple-role-based-pricing' ), $slug );
	}
	$options['simproba_role_prices'] = array(
		'name'    => __( 'Prices per role', 'simple-role-based-pricing' ),
		'options' => $group,
	);
	return $options;
}

// Save the prices once WooCommerce has saved the product (or variation).
add_action( 'woocommerce_product_import_inserted_product_object', 'simproba_csv_import_save', 10, 2 );
function simproba_csv_import_save( $product, $data ) {
	if ( ! simproba_advanced_enabled() || ! $product instanceof WC_Product || ! is_array( $data ) ) {
		return;
	}

	$roles   = simproba_csv_roles();
	$changes = array();
	foreach ( $data as $key => $value ) {
		if ( 0 !== strpos( (string) $key, SIMPROBA_CSV_PREFIX ) || ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			continue;
		}
		$slug = strtolower( substr( (string) $key, strlen( SIMPROBA_CSV_PREFIX ) ) );
		if ( isset( $roles[ $slug ] ) ) {
			$changes[ $roles[ $slug ] ] = (string) $value;
		}
	}
	if ( empty( $changes ) ) {
		return;
	}

	$current = $product->get_meta( SIMPROBA_META_ROLE_PRICES, true );
	$current = is_array( $current ) ? $current : array();
	simproba_store_product_role_prices(
		$product->get_id(),
		simproba_sanitize_role_prices( array_merge( $current, $changes ) )
	);
}
