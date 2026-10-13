<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers: date rules (disabled dates) and price rules.
 *
 * Rule format (stored in product meta and the global option):
 * array(
 *     array( 'type' => 'day', 'day' => 'mon' ),
 *     array( 'type' => 'date', 'from' => '2026-12-25', 'repeat' => 'yes' ),
 *     array( 'type' => 'daterange', 'from' => '2026-12-20', 'to' => '2027-01-05', 'repeat' => 'no' ),
 * )
 * Price rules carry an extra 'price' key.
 */

/**
 * Whether WooCommerce High-Performance Order Storage is in use.
 */
function bookingpro_hpos_enabled() {
	return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
		&& method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' )
		&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
}

/**
 * SQL fragments to join orders to order items and filter by status,
 * valid for both classic storage and HPOS.
 *
 * @return array { 'join' => string, 'status_column' => string }
 */
function bookingpro_orders_sql_parts() {
	global $wpdb;

	if ( bookingpro_hpos_enabled() ) {
		return array(
			'join'          => "INNER JOIN {$wpdb->prefix}wc_orders AS o ON o.id = oi.order_id",
			'status_column' => 'o.status',
		);
	}

	return array(
		'join'          => "INNER JOIN {$wpdb->posts} AS o ON o.ID = oi.order_id",
		'status_column' => 'o.post_status',
	);
}

function bookingpro_is_valid_date( $date ) {
	if ( ! is_string( $date ) || '' === $date ) {
		return false;
	}
	$d = DateTime::createFromFormat( 'Y-m-d', $date );
	return $d && $d->format( 'Y-m-d' ) === $date;
}

function bookingpro_get_day_key( $date ) {
	$map = array( 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun' );
	$d   = DateTime::createFromFormat( 'Y-m-d', $date );
	if ( ! $d ) {
		return '';
	}
	$n = (int) $d->format( 'N' );
	return isset( $map[ $n ] ) ? $map[ $n ] : '';
}

/**
 * Sanitize a raw $_POST rules array into the stored format.
 *
 * @param array $raw        Raw rows, each with type/day/from/to/repeat (and price when $with_price).
 * @param bool  $with_price Whether rows carry a price.
 * @return array
 */
function bookingpro_sanitize_date_rules( $raw, $with_price = false ) {
	$valid_days = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
	$rules      = array();

	if ( ! is_array( $raw ) ) {
		return $rules;
	}

	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) || empty( $row['type'] ) ) {
			continue;
		}

		$type = sanitize_text_field( wp_unslash( $row['type'] ) );
		if ( ! in_array( $type, array( 'day', 'date', 'daterange' ), true ) ) {
			continue;
		}

		$rule = array( 'type' => $type );

		if ( 'day' === $type ) {
			$day = isset( $row['day'] ) ? sanitize_text_field( wp_unslash( $row['day'] ) ) : '';
			if ( ! in_array( $day, $valid_days, true ) ) {
				continue;
			}
			$rule['day'] = $day;
		} else {
			$from = isset( $row['from'] ) ? sanitize_text_field( wp_unslash( $row['from'] ) ) : '';
			if ( ! bookingpro_is_valid_date( $from ) ) {
				continue;
			}
			$rule['from']   = $from;
			$rule['repeat'] = ( isset( $row['repeat'] ) && 'yes' === $row['repeat'] ) ? 'yes' : 'no';

			if ( 'daterange' === $type ) {
				$to = isset( $row['to'] ) ? sanitize_text_field( wp_unslash( $row['to'] ) ) : '';
				if ( ! bookingpro_is_valid_date( $to ) ) {
					continue;
				}
				$rule['to'] = $to;
			}
		}

		if ( $with_price ) {
			$price = isset( $row['price'] ) ? wc_format_decimal( wp_unslash( $row['price'] ) ) : '';
			if ( '' === $price || (float) $price < 0 ) {
				continue;
			}
			$rule['price'] = (float) $price;
		}

		$rules[] = $rule;
	}

	return $rules;
}

/**
 * Whether a rule matches a given Y-m-d date.
 */
function bookingpro_rule_matches_date( $rule, $date ) {
	if ( empty( $rule['type'] ) || ! bookingpro_is_valid_date( $date ) ) {
		return false;
	}

	switch ( $rule['type'] ) {
		case 'day':
			return isset( $rule['day'] ) && bookingpro_get_day_key( $date ) === $rule['day'];

		case 'date':
			if ( empty( $rule['from'] ) ) {
				return false;
			}
			if ( isset( $rule['repeat'] ) && 'yes' === $rule['repeat'] ) {
				return substr( $date, 5 ) === substr( $rule['from'], 5 );
			}
			return $date === $rule['from'];

		case 'daterange':
			if ( empty( $rule['from'] ) || empty( $rule['to'] ) ) {
				return false;
			}
			if ( isset( $rule['repeat'] ) && 'yes' === $rule['repeat'] ) {
				$md      = substr( $date, 5 );
				$from_md = substr( $rule['from'], 5 );
				$to_md   = substr( $rule['to'], 5 );
				if ( $from_md <= $to_md ) {
					return $md >= $from_md && $md <= $to_md;
				}
				// Range wraps over the year end (e.g. Dec 20 to Jan 05).
				return $md >= $from_md || $md <= $to_md;
			}
			return $date >= $rule['from'] && $date <= $rule['to'];
	}

	return false;
}

/**
 * Product disabled-date rules merged with the global ones.
 */
function bookingpro_get_disabled_date_rules( $product_id ) {
	$product_rules = get_post_meta( $product_id, '_bookingpro_disabled_dates', true );
	$global_rules  = get_option( 'bookingpro_disabled_dates', array() );

	if ( ! is_array( $product_rules ) ) {
		$product_rules = array();
	}
	if ( ! is_array( $global_rules ) ) {
		$global_rules = array();
	}

	return array_merge( $product_rules, $global_rules );
}

function bookingpro_is_date_disabled( $product_id, $date ) {
	foreach ( bookingpro_get_disabled_date_rules( $product_id ) as $rule ) {
		if ( bookingpro_rule_matches_date( $rule, $date ) ) {
			return true;
		}
	}
	return false;
}

function bookingpro_get_price_rules( $product_id ) {
	$rules = get_post_meta( $product_id, '_bookingpro_price_rules', true );
	return is_array( $rules ) ? $rules : array();
}

/**
 * Price for a date from the product's price rules, or null when no rule matches.
 * Precedence when several rules match: date > daterange > day; first rule wins within a type.
 */
function bookingpro_get_price_for_date( $product_id, $date ) {
	$rules = bookingpro_get_price_rules( $product_id );
	if ( empty( $rules ) ) {
		return null;
	}

	$matched = array(
		'date'      => null,
		'daterange' => null,
		'day'       => null,
	);

	foreach ( $rules as $rule ) {
		if ( ! isset( $rule['price'] ) || ! bookingpro_rule_matches_date( $rule, $date ) ) {
			continue;
		}
		$type = $rule['type'];
		if ( null === $matched[ $type ] ) {
			$matched[ $type ] = (float) $rule['price'];
		}
	}

	foreach ( array( 'date', 'daterange', 'day' ) as $type ) {
		if ( null !== $matched[ $type ] ) {
			return $matched[ $type ];
		}
	}

	return null;
}

/**
 * Max bookings per slot for a product. 0 means unlimited.
 * A product that never saved the setting defaults to 1.
 */
function bookingpro_get_max_bookings( $product_id ) {
	$raw = get_post_meta( $product_id, '_bookingpro_max_bookings', true );
	if ( '' === $raw ) {
		return 1;
	}
	return max( 0, (int) $raw );
}

/**
 * Last bookable date for a product, or '' when there is no advance limit.
 */
function bookingpro_get_max_date( $product_id ) {
	$max_advance = (int) get_post_meta( $product_id, '_bookingpro_max_advance', true );
	if ( $max_advance <= 0 ) {
		return '';
	}
	return wp_date( 'Y-m-d', strtotime( '+' . $max_advance . ' days' ) );
}
