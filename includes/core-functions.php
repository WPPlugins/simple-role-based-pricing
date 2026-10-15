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
 */
function simproba_flush_rules_cache() {
	if ( class_exists( 'Simproba_Price_Calculator' ) ) {
		Simproba_Price_Calculator::flush_cache();
	}
}
