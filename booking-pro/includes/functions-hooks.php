<?php
/**
 * Shared helper functions and hooks definitions.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Helpers;

/**
 * Retrieve plugin option.
 *
 * @param string $key     Option key.
 * @param mixed  $default Default value.
 *
 * @return mixed
 */
function get_option( $key, $default = [] ) {
    $options = \get_option( 'booking_pro_settings', [] );
    $value   = isset( $options[ $key ] ) ? $options[ $key ] : $default;

    return apply_filters( 'booking_pro/get_option', $value, $key, $default );
}

/**
 * Update plugin option.
 *
 * @param string $key   Option key.
 * @param mixed  $value Value.
 */
function update_option( $key, $value ) {
    $options         = \get_option( 'booking_pro_settings', [] );
    $options[ $key ] = $value;
    \update_option( 'booking_pro_settings', $options );
}

/**
 * Retrieve booking stock for a date.
 *
 * @param string $date Date string.
 *
 * @return array<string,int>
 */
function get_stock_for_date( $date ) {
    $stock = \get_option( 'booking_pro_stock', [] );

    return isset( $stock[ $date ] ) ? $stock[ $date ] : [];
}

/**
 * Update booking stock for a date.
 *
 * @param string $date  Date string.
 * @param array  $stock Stock data.
 */
function update_stock_for_date( $date, $stock ) {
    $option         = \get_option( 'booking_pro_stock', [] );
    $option[ $date ] = $stock;
    \update_option( 'booking_pro_stock', $option );
}

/**
 * Reserve booking stock.
 *
 * @param int|string $product_id Product or shared stock key.
 * @param string $date       Booking date.
 * @param int    $qty        Quantity.
 */
function reduce_stock( $product_id, $date, $qty ) {
    $stock = get_stock_for_date( $date );
    $key   = (string) $product_id;
    $value = isset( $stock[ $key ] ) ? (int) $stock[ $key ] : 0;
    $value += absint( $qty );
    $stock[ $key ] = $value;
    update_stock_for_date( $date, $stock );
}

/**
 * Release booking stock.
 *
 * @param int|string $product_id Product or shared stock key.
 * @param string $date       Booking date.
 * @param int    $qty        Quantity.
 */
function increase_stock( $product_id, $date, $qty ) {
    $stock = get_stock_for_date( $date );
    $key   = (string) $product_id;
    $value = isset( $stock[ $key ] ) ? (int) $stock[ $key ] : 0;
    $value = max( 0, $value - absint( $qty ) );
    if ( 0 === $value ) {
        unset( $stock[ $key ] );
    } else {
        $stock[ $key ] = $value;
    }
    update_stock_for_date( $date, $stock );
}

/**
 * Get default booking meta configuration.
 *
 * @return array
 */
function get_default_booking_meta() {
    return [
        'is_bookable'          => 'no',
        'booking_mode'         => 'daily',
        'number_of_dates'      => 2,
        'duration'             => 1,
        'duration_unit'        => 'day',
        'min_duration'         => 1,
        'max_duration'         => 7,
        'lead_time'            => 0,
        'cutoff_time'          => 0,
        'pricing_rules'        => [],
        'disabled_dates'       => [],
        'stock_quantities'     => [],
        'shared_stock_group'   => '',
    ];
}
