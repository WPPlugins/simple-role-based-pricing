<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'simproba_debug_log' ) ) {
	/**
	 * Debug log, routed through the standard PHP error log.
	 *
	 * Writes only when both WP_DEBUG and WP_DEBUG_LOG are on, so the output ends up
	 * in the site's own debug.log (which WordPress already keeps out of reach) and
	 * no file is created inside the public uploads folder.
	 *
	 * @param string $message Message, optionally a sprintf() format.
	 * @param mixed  ...$args Optional sprintf() arguments.
	 */
	function simproba_debug_log( $message, ...$args ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}

		$message = (string) $message;
		if ( ! empty( $args ) ) {
			try {
				$message = vsprintf( $message, $args );
			} catch ( \Throwable $e ) {
				$message .= ' ' . wp_json_encode( $args );
			}
		}

		// Keep one entry on one line.
		$message = str_replace( array( "\r", "\n" ), ' ', $message );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated by WP_DEBUG and WP_DEBUG_LOG above.
		error_log( '[simple-role-based-pricing] ' . $message );
	}
}

/**
 * Discount types accepted by the pricing engine.
 *
 * @return string[]
 */
function simproba_discount_types() {
	return array( 'percentage', 'fixed', 'fixed_price' );
}

/**
 * Restrict a discount type to the known list.
 *
 * @param mixed  $type    Raw type.
 * @param string $default Returned when the type is unknown.
 * @return string
 */
function simproba_sanitize_discount_type( $type, $default = 'percentage' ) {
	$type = sanitize_key( (string) $type );
	return in_array( $type, simproba_discount_types(), true ) ? $type : $default;
}

/**
 * Normalise a discount value: a finite number, and a percentage never above 100.
 *
 * A negative value is left alone on purpose: rules saved before 2.6.2 may use it
 * to raise a price, and the engine keeps honouring them.
 *
 * @param string $type  Discount type.
 * @param mixed  $value Raw value.
 * @return float
 */
function simproba_sanitize_discount_value( $type, $value ) {
	$value = is_numeric( $value ) ? (float) $value : 0.0;
	if ( ! is_finite( $value ) ) {
		$value = 0.0;
	}
	if ( 'percentage' === $type && $value > 100 ) {
		$value = 100.0;
	}
	return $value;
}

/**
 * Keep a rule date only when it looks like YYYY-MM-DD, optionally followed by a time.
 *
 * @param mixed $value Raw date.
 * @return string
 */
function simproba_sanitize_rule_date( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?$/', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Rebuild the per-category settings from untrusted input.
 *
 * Output shape: array( '<term id>' => array( 'type' => global|fixed|percentage|fixed_price, 'value' => float ) ).
 *
 * @param mixed $raw Decoded JSON from the settings screen.
 * @return array
 */
function simproba_sanitize_rule_categories( $raw ) {
	$clean = array();
	if ( ! is_array( $raw ) ) {
		return $clean;
	}

	foreach ( $raw as $key => $data ) {
		if ( is_array( $data ) ) {
			$term_id = (int) $key;
			$type    = isset( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : 'global';
			if ( 'global' !== $type ) {
				$type = simproba_sanitize_discount_type( $type, 'global' );
			}
			$value = isset( $data['value'] ) ? simproba_sanitize_discount_value( $type, $data['value'] ) : 0.0;
		} else {
			// Legacy format: a plain list of term IDs.
			$term_id = (int) $data;
			$type    = 'global';
			$value   = 0.0;
		}

		if ( $term_id > 0 ) {
			$clean[ (string) $term_id ] = array(
				'type'  => $type,
				'value' => $value,
			);
		}
	}

	return $clean;
}

/**
 * Drop the memoised rules after any write to the settings table.
 *
 * The rules version also changes, which makes WooCommerce rebuild the cached
 * price ranges of variable products.
 */
function simproba_flush_rules_cache() {
	update_option( 'simproba_rules_version', (string) microtime( true ), false );
	if ( class_exists( 'Simproba_Price_Calculator' ) ) {
		Simproba_Price_Calculator::flush_cache();
	}
}

/**
 * Is the "Advanced options" switch on?
 *
 * Off by default. While it is off the plugin behaves like the simple version:
 * nothing below is used, whatever was saved while it was on (the data is kept).
 *
 * @return bool
 */
function simproba_advanced_enabled() {
	return 'yes' === get_option( 'simproba_advanced_mode', 'no' );
}

/**
 * Default value of each advanced option.
 *
 * @return array
 */
function simproba_adv_defaults() {
	return array(
		'guest_mode'      => 'off',    // off | hide
		'guest_message'   => '',       // empty = built-in message
		'display_mode'    => 'strike', // strike | price_only
		'multi_role'      => 'first',  // first | lowest
		'include_subcats' => 'no',     // yes | no
	);
}

/**
 * Value of an advanced option. Always the default while the switch is off.
 *
 * @param string $key Key of simproba_adv_defaults().
 * @return string
 */
function simproba_adv( $key ) {
	$defaults = simproba_adv_defaults();
	if ( ! isset( $defaults[ $key ] ) ) {
		return '';
	}
	if ( ! simproba_advanced_enabled() ) {
		return $defaults[ $key ];
	}
	$value = get_option( 'simproba_' . $key, $defaults[ $key ] );
	return is_string( $value ) ? $value : $defaults[ $key ];
}

/**
 * Clean the per-role prices typed on a product: array( role slug => price ).
 *
 * @param mixed $raw Untrusted input.
 * @return array Only known roles with a valid, non-negative price.
 */
function simproba_sanitize_role_prices( $raw ) {
	$clean = array();
	if ( ! is_array( $raw ) ) {
		return $clean;
	}
	$roles = wp_roles()->get_names();
	foreach ( $raw as $role => $price ) {
		$role = sanitize_key( (string) $role );
		if ( ! isset( $roles[ $role ] ) || ! is_scalar( $price ) ) {
			continue;
		}
		$price = trim( (string) $price );
		if ( '' === $price ) {
			continue;
		}
		$price = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $price ) : str_replace( ',', '.', $price );
		if ( ! is_numeric( $price ) || (float) $price < 0 ) {
			continue;
		}
		$clean[ $role ] = (string) $price;
	}
	return $clean;
}

/**
 * Posted advanced options, raw (callers verify the nonce and the capability; every value is cleaned in
 * simproba_save_advanced_options()).
 *
 * @return array
 */
function simproba_read_advanced_post() {
	$in = array();
	foreach ( array( 'advanced_mode', 'guest_mode', 'guest_message', 'display_mode', 'multi_role', 'include_subcats' ) as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; cleaned by simproba_save_advanced_options().
		$in[ $key ] = isset( $_POST[ 'simproba_' . $key ] ) && is_scalar( $_POST[ 'simproba_' . $key ] ) ? wp_unslash( $_POST[ 'simproba_' . $key ] ) : '';
	}
	return $in;
}

/**
 * Save the advanced options from untrusted input: whitelists for the choices, yes/no for the boxes.
 *
 * @param array $in Keys without the simproba_ prefix.
 */
function simproba_save_advanced_options( $in ) {
	$in = is_array( $in ) ? $in : array();

	$yes = function ( $key ) use ( $in ) {
		return ( isset( $in[ $key ] ) && 'yes' === $in[ $key ] ) ? 'yes' : 'no';
	};
	$pick = function ( $key, $allowed, $default ) use ( $in ) {
		$value = isset( $in[ $key ] ) ? sanitize_key( (string) $in[ $key ] ) : $default;
		return in_array( $value, $allowed, true ) ? $value : $default;
	};

	update_option( 'simproba_advanced_mode', $yes( 'advanced_mode' ) );
	update_option( 'simproba_include_subcats', $yes( 'include_subcats' ) );
	update_option( 'simproba_guest_mode', $pick( 'guest_mode', array( 'off', 'hide' ), 'off' ) );
	update_option( 'simproba_display_mode', $pick( 'display_mode', array( 'strike', 'price_only' ), 'strike' ) );
	update_option( 'simproba_multi_role', $pick( 'multi_role', array( 'first', 'lowest' ), 'first' ) );

	$message = isset( $in['guest_message'] ) ? sanitize_text_field( (string) $in['guest_message'] ) : '';
	update_option( 'simproba_guest_message', function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 120 ) : substr( $message, 0, 120 ) );

	simproba_flush_rules_cache();
}
