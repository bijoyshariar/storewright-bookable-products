<?php
/**
 * Booking manager.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Bookings;

use Booking_Pro\Helpers;
use WC_Product;

/**
 * Handles booking data.
 */
class Booking_Manager {
    /**
     * Instance.
     *
     * @var Booking_Manager
     */
    protected static $instance;

    /**
     * Option key for bookings.
     */
    const OPTION_KEY = 'booking_pro_bookings';

    /**
     * Get instance.
     *
     * @return Booking_Manager
     */
    public static function get_instance() {
        if ( null === static::$instance ) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    /**
     * Constructor.
     */
    protected function __construct() {
        add_action( 'woocommerce_before_calculate_totals', [ $this, 'adjust_cart_prices' ], 20 );
        add_action( 'woocommerce_order_status_processing', [ $this, 'capture_stock_for_order' ] );
        add_action( 'woocommerce_order_status_completed', [ $this, 'capture_stock_for_order' ] );
        add_action( 'woocommerce_order_status_cancelled', [ $this, 'release_stock_for_order' ] );
        add_action( 'woocommerce_order_status_refunded', [ $this, 'release_stock_for_order' ] );
    }

    /**
     * Adjust cart prices based on booking data.
     *
     * @param \WC_Cart $cart Cart object.
     */
    public function adjust_cart_prices( $cart ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        if ( empty( $cart->cart_contents ) ) {
            return;
        }

        foreach ( $cart->cart_contents as $cart_item_key => $cart_item ) {
            if ( empty( $cart_item['booking_pro'] ) ) {
                continue;
            }

            $booking_data = $cart_item['booking_pro'];
            $product      = $cart_item['data'];
            if ( ! $product instanceof WC_Product ) {
                continue;
            }

            $price = $this->calculate_price( $product, $booking_data, $cart_item['quantity'] );
            $price = apply_filters( 'booking_pro/price', $price, $product, $booking_data, $cart_item );
            $product->set_price( $price );
        }
    }

    /**
     * Validate booking dates against rules.
     *
     * @param int    $product_id Product ID.
     * @param string $start      Start date.
     * @param string $end        End date.
     * @param int    $quantity   Quantity.
     * @param array  $meta       Product meta.
     *
     * @return true|\WP_Error
     */
    public function validate_booking_dates( $product_id, $start, $end, $quantity, $meta ) {
        $start_date = $this->parse_date( $start );
        if ( ! $start_date ) {
            return new \WP_Error( 'invalid_start', __( 'Invalid start date provided.', 'booking-pro' ) );
        }

        $end_date = $end ? $this->parse_date( $end ) : $start_date;
        if ( ! $end_date ) {
            return new \WP_Error( 'invalid_end', __( 'Invalid end date provided.', 'booking-pro' ) );
        }

        if ( $end_date < $start_date ) {
            return new \WP_Error( 'invalid_range', __( 'End date cannot be before start date.', 'booking-pro' ) );
        }

        $now         = current_time( 'timestamp' );
        $lead_time   = isset( $meta['lead_time'] ) ? absint( $meta['lead_time'] ) : 0;
        $cutoff_time = isset( $meta['cutoff_time'] ) ? absint( $meta['cutoff_time'] ) : 0;

        $min_start = strtotime( '+' . $lead_time . ' days', $now );
        if ( $start_date->getTimestamp() < $min_start ) {
            return new \WP_Error( 'lead_time', __( 'Selected dates do not respect the lead time requirement.', 'booking-pro' ) );
        }

        if ( $cutoff_time > 0 ) {
            $cutoff = strtotime( '+' . $cutoff_time . ' hours', $now );
            if ( $start_date->getTimestamp() < $cutoff ) {
                return new \WP_Error( 'cutoff', __( 'Selected dates are within the booking cut-off period.', 'booking-pro' ) );
            }
        }

        $duration       = $this->get_duration( $start_date, $end_date, $meta );
        $min_duration   = isset( $meta['min_duration'] ) ? absint( $meta['min_duration'] ) : 1;
        $max_duration   = isset( $meta['max_duration'] ) ? absint( $meta['max_duration'] ) : $duration;
        if ( $duration < $min_duration || $duration > $max_duration ) {
            return new \WP_Error( 'duration', __( 'Selected duration is not allowed for this product.', 'booking-pro' ) );
        }

        $blocked = $this->get_blocked_dates( $product_id, $meta );
        $dates   = $this->generate_date_range( $start_date, $end_date );
        foreach ( $dates as $date ) {
            if ( in_array( $date, $blocked, true ) ) {
                return new \WP_Error( 'blocked', __( 'The selected dates are not available.', 'booking-pro' ) );
            }

            $available = $this->get_available_capacity( $product_id, $date, $meta );
            if ( $available < $quantity ) {
                return new \WP_Error( 'stock', __( 'Not enough availability for the selected dates.', 'booking-pro' ) );
            }
        }

        $result = apply_filters( 'booking_pro/validate_booking', true, $product_id, $start_date, $end_date, $quantity, $meta );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return true;
    }

    /**
     * Calculate booking price.
     *
     * @param WC_Product $product Product.
     * @param array      $booking Booking data.
     * @param int        $quantity Quantity.
     *
     * @return float
     */
    public function calculate_price( $product, $booking, $quantity ) {
        $base_price = (float) $product->get_regular_price();
        if ( 0 === $base_price ) {
            $base_price = (float) $product->get_price();
        }

        $start = $this->parse_date( $booking['start'] );
        $end   = ! empty( $booking['end'] ) ? $this->parse_date( $booking['end'] ) : $start;
        $meta  = isset( $booking['meta'] ) ? $booking['meta'] : Helpers\get_default_booking_meta();
        $duration = $this->get_duration( $start, $end, $meta );

        $price = $base_price * $duration * $quantity;

        $rules = isset( $meta['pricing_rules'] ) ? (array) $meta['pricing_rules'] : [];
        $price = $this->apply_pricing_rules( $price, $rules, $duration, $start, $end );
        $price = apply_filters( 'booking_pro/calculate_price', $price, $product, $booking, $quantity );

        return $price;
    }

    /**
     * Apply pricing rules.
     *
     * @param float         $price    Current price.
     * @param array         $rules    Rules.
     * @param int           $duration Duration.
     * @param \DateTime     $start    Start.
     * @param \DateTime     $end      End.
     *
     * @return float
     */
    protected function apply_pricing_rules( $price, $rules, $duration, $start, $end ) {
        foreach ( $rules as $rule ) {
            $rule = wp_parse_args(
                $rule,
                [
                    'type'       => 'duration',
                    'condition'  => '',
                    'operator'   => '>=',
                    'value'      => 0,
                    'adjustment' => 0,
                    'method'     => 'percentage',
                ]
            );

            $apply = false;
            if ( 'duration' === $rule['type'] ) {
                $apply = $this->compare_values( $duration, $rule['operator'], (int) $rule['value'] );
            } elseif ( 'date' === $rule['type'] ) {
                $condition = $this->parse_date( $rule['condition'] );
                if ( $condition ) {
                    $apply = $start >= $condition && $end <= $condition;
                }
            }

            if ( ! $apply ) {
                continue;
            }

            if ( 'percentage' === $rule['method'] ) {
                $price += ( $price * ( (float) $rule['adjustment'] / 100 ) );
            } else {
                $price += (float) $rule['adjustment'];
            }
        }

        return $price;
    }

    /**
     * Compare two values.
     *
     * @param int|float $left     Left value.
     * @param string    $operator Operator.
     * @param int|float $right    Right value.
     *
     * @return bool
     */
    protected function compare_values( $left, $operator, $right ) {
        switch ( $operator ) {
            case '>=':
                return $left >= $right;
            case '>':
                return $left > $right;
            case '<=':
                return $left <= $right;
            case '<':
                return $left < $right;
            case '!=':
                return $left !== $right;
            case '==':
            default:
                return $left == $right; // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison
        }
    }

    /**
     * Parse date string.
     *
     * @param string $date Date string.
     *
     * @return \DateTime|false
     */
    protected function parse_date( $date ) {
        if ( empty( $date ) ) {
            return false;
        }

        try {
            $date_object = new \DateTime( $date, wp_timezone() );
        } catch ( \Exception $e ) {
            return false;
        }

        return $date_object;
    }

    /**
     * Get duration based on booking mode.
     *
     * @param \DateTime $start Start.
     * @param \DateTime $end   End.
     * @param array      $meta  Meta.
     *
     * @return int
     */
    protected function get_duration( $start, $end, $meta ) {
        $mode = isset( $meta['booking_mode'] ) ? $meta['booking_mode'] : 'daily';

        switch ( $mode ) {
            case 'hourly':
                $diff = $end->diff( $start );
                $hours = ( $diff->days * 24 ) + $diff->h;
                return max( 1, $hours );
            case 'nightly':
            case 'daily':
            default:
                $diff = $end->diff( $start );
                return max( 1, (int) $diff->days + 1 );
        }
    }

    /**
     * Generate date range.
     *
     * @param \DateTime $start Start.
     * @param \DateTime $end   End.
     *
     * @return array
     */
    protected function generate_date_range( $start, $end ) {
        $dates = [];
        $current = clone $start;
        while ( $current <= $end ) {
            $dates[] = $current->format( 'Y-m-d' );
            $current->modify( '+1 day' );
        }

        return $dates;
    }

    /**
     * Get blocked dates for a product.
     *
     * @param int   $product_id Product ID.
     * @param array $meta       Meta.
     *
     * @return array
     */
    protected function get_blocked_dates( $product_id, $meta ) {
        $global_disabled = (array) Helpers\get_option( 'disabled_dates', [] );
        $product_disabled = isset( $meta['disabled_dates'] ) ? (array) $meta['disabled_dates'] : [];
        $buffer = absint( Helpers\get_option( 'buffer_time', 0 ) );

        $dates = array_merge( $global_disabled, $product_disabled );

        $records = $this->get_all_bookings();
        foreach ( $records as $record ) {
            if ( (int) $record['product_id'] !== (int) $product_id ) {
                continue;
            }

            $start = $this->parse_date( $record['dates'][0] );
            $end   = $this->parse_date( $record['dates'][1] );
            if ( ! $start || ! $end ) {
                continue;
            }

            $range = $this->generate_date_range( $start, $end );
            $dates = array_merge( $dates, $range );
        }
        $dates = apply_filters( 'booking_pro/blocked_dates', $dates, $product_id, $meta );

        if ( $buffer > 0 ) {
            $buffered = [];
            foreach ( $dates as $date ) {
                $buffered = array_merge( $buffered, $this->apply_buffer_to_date( $date, $buffer ) );
            }

            $dates = array_merge( $dates, $buffered );
        }

        return array_values( array_unique( $dates ) );
    }

    /**
     * Apply buffer period to date string.
     *
     * @param string $date   Date string.
     * @param int    $buffer Buffer days.
     *
     * @return array
     */
    protected function apply_buffer_to_date( $date, $buffer ) {
        $dates = [];
        $date_obj = $this->parse_date( $date );
        if ( ! $date_obj ) {
            return [];
        }

        for ( $i = 1; $i <= $buffer; $i++ ) {
            $dates[] = ( clone $date_obj )->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
            $dates[] = ( clone $date_obj )->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
        }

        return $dates;
    }

    /**
     * Get available capacity for a product on a date.
     *
     * @param int    $product_id Product ID.
     * @param string $date       Date.
     * @param array  $meta       Meta.
     *
     * @return int
     */
    public function get_available_capacity( $product_id, $date, $meta ) {
        $reserved = Helpers\get_stock_for_date( $date );
        $group    = isset( $meta['shared_stock_group'] ) ? $meta['shared_stock_group'] : '';

        if ( $group ) {
            $base = (int) Helpers\get_option( 'shared_stock_' . $group, 0 );
            if ( 0 === $base ) {
                $base = $this->get_product_stock( $product_id );
            }

            $reserved_qty = isset( $reserved[ $group ] ) ? (int) $reserved[ $group ] : 0;
            return max( 0, $base - $reserved_qty );
        }

        $base = $this->get_product_stock_for_date( $product_id, $date, $meta );
        $reserved_qty = isset( $reserved[ $product_id ] ) ? (int) $reserved[ $product_id ] : 0;

        return max( 0, $base - $reserved_qty );
    }

    /**
     * Get product stock for date.
     *
     * @param int    $product_id Product ID.
     * @param string $date       Date.
     * @param array  $meta       Meta.
     *
     * @return int
     */
    protected function get_product_stock_for_date( $product_id, $date, $meta ) {
        if ( isset( $meta['stock_quantities'][ $date ] ) ) {
            return (int) $meta['stock_quantities'][ $date ];
        }

        return $this->get_product_stock( $product_id );
    }

    /**
     * Get base product stock.
     *
     * @param int $product_id Product ID.
     *
     * @return int
     */
    protected function get_product_stock( $product_id ) {
        $product = wc_get_product( $product_id );
        if ( $product && $product->managing_stock() ) {
            return (int) $product->get_stock_quantity();
        }

        return (int) apply_filters( 'booking_pro/default_stock', 999, $product_id );
    }

    /**
     * Capture stock when order paid.
     *
     * @param int|\WC_Order $order Order ID or object.
     */
    public function capture_stock_for_order( $order ) {
        $order = is_numeric( $order ) ? wc_get_order( $order ) : $order;
        if ( ! $order ) {
            return;
        }

        foreach ( $order->get_items() as $item ) {
            $booking = $item->get_meta( '_booking_pro_raw', true );
            if ( empty( $booking ) ) {
                continue;
            }

            if ( 'yes' === $item->get_meta( '_booking_pro_reserved', true ) ) {
                continue;
            }

            $meta  = isset( $booking['meta'] ) ? $booking['meta'] : Helpers\get_default_booking_meta();
            $dates = $this->generate_date_range( $this->parse_date( $booking['start'] ), $this->parse_date( $booking['end'] ?: $booking['start'] ) );
            foreach ( $dates as $date ) {
                $this->reserve_capacity( $item->get_product_id(), $date, $item->get_quantity(), $meta );
            }

            $item->update_meta_data( '_booking_pro_reserved', 'yes' );
            $item->save();
        }

        $this->store_booking_records( $order );
    }

    /**
     * Release stock when order cancelled.
     *
     * @param int|\WC_Order $order Order.
     */
    public function release_stock_for_order( $order ) {
        $order = is_numeric( $order ) ? wc_get_order( $order ) : $order;
        if ( ! $order ) {
            return;
        }

        foreach ( $order->get_items() as $item ) {
            $booking = $item->get_meta( '_booking_pro_raw', true );
            if ( empty( $booking ) ) {
                continue;
            }

            if ( 'yes' !== $item->get_meta( '_booking_pro_reserved', true ) ) {
                continue;
            }

            $meta  = isset( $booking['meta'] ) ? $booking['meta'] : Helpers\get_default_booking_meta();
            $dates = $this->generate_date_range( $this->parse_date( $booking['start'] ), $this->parse_date( $booking['end'] ?: $booking['start'] ) );
            foreach ( $dates as $date ) {
                $this->release_capacity( $item->get_product_id(), $date, $item->get_quantity(), $meta );
            }

            $item->delete_meta_data( '_booking_pro_reserved' );
            $item->save();
        }

        $this->delete_booking_records( $order->get_id() );
    }

    /**
     * Reserve capacity.
     *
     * @param int    $product_id Product ID.
     * @param string $date       Date.
     * @param int    $quantity   Quantity.
     * @param array  $meta       Meta.
     */
    protected function reserve_capacity( $product_id, $date, $quantity, $meta ) {
        $group = isset( $meta['shared_stock_group'] ) ? $meta['shared_stock_group'] : '';
        $key   = $group ? $group : $product_id;
        Helpers\reduce_stock( $key, $date, $quantity );
    }

    /**
     * Release capacity.
     *
     * @param int    $product_id Product.
     * @param string $date       Date.
     * @param int    $quantity   Quantity.
     * @param array  $meta       Meta.
     */
    protected function release_capacity( $product_id, $date, $quantity, $meta ) {
        $group = isset( $meta['shared_stock_group'] ) ? $meta['shared_stock_group'] : '';
        $key   = $group ? $group : $product_id;
        Helpers\increase_stock( $key, $date, $quantity );
    }

    /**
     * Store booking records for reporting.
     *
     * @param \WC_Order $order Order.
     */
    protected function store_booking_records( $order ) {
        $records = get_option( self::OPTION_KEY, [] );
        foreach ( $order->get_items() as $item_id => $item ) {
            $booking = $item->get_meta( '_booking_pro_raw', true );
            if ( empty( $booking ) ) {
                continue;
            }

            $records[ $order->get_id() . ':' . $item_id ] = [
                'order_id'     => $order->get_id(),
                'item_id'      => $item_id,
                'product_id'   => $item->get_product_id(),
                'product_name' => $item->get_name(),
                'dates'        => [ $booking['start'], $booking['end'] ? $booking['end'] : $booking['start'] ],
                'status'       => $order->get_status(),
            ];
        }

        update_option( self::OPTION_KEY, $records );
    }

    /**
     * Delete booking records for order.
     *
     * @param int $order_id Order ID.
     */
    protected function delete_booking_records( $order_id ) {
        $records = get_option( self::OPTION_KEY, [] );
        foreach ( $records as $key => $record ) {
            if ( (int) $record['order_id'] === (int) $order_id ) {
                unset( $records[ $key ] );
            }
        }

        update_option( self::OPTION_KEY, $records );
    }

    /**
     * Get all booking records.
     *
     * @return array
     */
    public function get_all_bookings() {
        return array_values( get_option( self::OPTION_KEY, [] ) );
    }

    /**
     * Build reporting data.
     *
     * @return array
     */
    public function get_reports() {
        $records = $this->get_all_bookings();
        $list    = [];
        foreach ( $records as $record ) {
            $list[] = sprintf( '%s – %s (%s)', $record['product_name'], implode( ' → ', $record['dates'] ), wc_get_order_status_name( $record['status'] ) );
        }

        $calendar = '<ul class="booking-pro-calendar">';
        foreach ( $records as $record ) {
            $calendar .= sprintf( '<li><strong>%s</strong>: %s</li>', esc_html( $record['product_name'] ), esc_html( implode( ' → ', $record['dates'] ) ) );
        }
        $calendar .= '</ul>';

        return [
            'list'     => $list,
            'calendar' => $calendar,
        ];
    }

    /**
     * Get availability calendar markup.
     *
     * @return string
     */
    public function get_availability_calendar() {
        $records = $this->get_all_bookings();
        $html    = '<table class="widefat"><thead><tr><th>' . esc_html__( 'Product', 'booking-pro' ) . '</th><th>' . esc_html__( 'Dates', 'booking-pro' ) . '</th></tr></thead><tbody>';
        foreach ( $records as $record ) {
            $html .= '<tr><td>' . esc_html( $record['product_name'] ) . '</td><td>' . esc_html( implode( ' → ', $record['dates'] ) ) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        return $html;
    }

    /**
     * Export bookings to CSV.
     */
    public function export_bookings_csv() {
        $records = $this->get_all_bookings();
        if ( headers_sent() ) {
            return;
        }

        header( 'Content-Type: text/csv' );
        header( 'Content-Disposition: attachment; filename="booking-pro-export.csv"' );
        $output = fopen( 'php://output', 'w' );
        fputcsv( $output, [ 'Order', 'Product', 'Start', 'End', 'Status' ] );
        foreach ( $records as $record ) {
            fputcsv( $output, [ $record['order_id'], $record['product_name'], $record['dates'][0], $record['dates'][1], $record['status'] ] );
        }
        fclose( $output );
        exit;
    }

    /**
     * Export bookings to iCal.
     */
    public function export_bookings_ical() {
        $records = $this->get_all_bookings();
        if ( headers_sent() ) {
            return;
        }

        header( 'Content-Type: text/calendar; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="booking-pro-export.ics"' );
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Booking Pro//EN',
        ];

        foreach ( $records as $record ) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $record['order_id'] . '-' . $record['item_id'] . '@bookingpro';
            $lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
            $lines[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $record['dates'][0] ) );
            $lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $record['dates'][1] ) );
            $lines[] = 'SUMMARY:' . $this->escape_ical( $record['product_name'] );
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';
        echo implode( "\r\n", $lines ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * Escape string for iCal.
     *
     * @param string $text Text.
     *
     * @return string
     */
    protected function escape_ical( $text ) {
        return addcslashes( $text, "\\,;\n" );
    }

    /**
     * Import bookings from CSV file.
     *
     * @param string $file File path.
     */
    public function import_bookings_from_csv( $file ) {
        $handle = fopen( $file, 'r' );
        if ( ! $handle ) {
            return;
        }

        $records = get_option( self::OPTION_KEY, [] );
        $row = 0;
        while ( ( $data = fgetcsv( $handle ) ) !== false ) {
            $row++;
            if ( $row <= 1 ) {
                continue;
            }

            list( $order_id, $product_name, $start, $end, $status ) = array_pad( $data, 5, '' );
            $records[ $order_id . ':' . $row ] = [
                'order_id'     => absint( $order_id ),
                'item_id'      => $row,
                'product_id'   => 0,
                'product_name' => sanitize_text_field( $product_name ),
                'dates'        => [ sanitize_text_field( $start ), sanitize_text_field( $end ) ],
                'status'       => sanitize_text_field( $status ),
                'imported'     => true,
            ];
        }

        fclose( $handle );

        update_option( self::OPTION_KEY, $records );

        if ( Helpers\get_option( 'auto_delete', false ) ) {
            $this->schedule_import_cleanup();
        }
    }

    /**
     * Schedule cleanup of imported bookings.
     */
    protected function schedule_import_cleanup() {
        if ( ! wp_next_scheduled( 'booking_pro_cleanup_imports' ) ) {
            wp_schedule_single_event( time() + DAY_IN_SECONDS, 'booking_pro_cleanup_imports' );
        }

        add_action( 'booking_pro_cleanup_imports', [ $this, 'cleanup_imported_bookings' ] );
    }

    /**
     * Remove completed imported bookings.
     */
    public function cleanup_imported_bookings() {
        $records = get_option( self::OPTION_KEY, [] );
        foreach ( $records as $key => $record ) {
            if ( ! empty( $record['imported'] ) && 'completed' === $record['status'] ) {
                unset( $records[ $key ] );
            }
        }

        update_option( self::OPTION_KEY, $records );
    }

    /**
     * Get product availability data for scripts.
     *
     * @param int $product_id Product ID.
     *
     * @return array
     */
    public function get_product_availability_data( $product_id ) {
        $meta     = (array) get_post_meta( $product_id, '_booking_pro_meta', true );
        $dates    = [];
        $reserved = get_option( 'booking_pro_stock', [] );
        $group    = isset( $meta['shared_stock_group'] ) ? $meta['shared_stock_group'] : '';

        foreach ( $reserved as $date => $stock ) {
            $group_reserved = ( $group && isset( $stock[ $group ] ) ) ? (int) $stock[ $group ] : 0;
            $product_reserved = isset( $stock[ $product_id ] ) ? (int) $stock[ $product_id ] : 0;
            $dates[ $date ] = [
                'reserved' => max( $group_reserved, $product_reserved ),
            ];
        }

        return apply_filters( 'booking_pro/availability_data', $dates, $product_id, $meta );
    }
}
