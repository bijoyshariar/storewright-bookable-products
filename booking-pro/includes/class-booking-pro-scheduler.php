<?php
/**
 * Scheduled tasks for Booking Pro.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Tools;

use Booking_Pro\Bookings\Booking_Manager;

/**
 * Scheduler class.
 */
class Scheduler {
    /**
     * Instance.
     *
     * @var Scheduler
     */
    protected static $instance;

    /**
     * Get singleton instance.
     *
     * @return Scheduler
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
        add_action( 'init', [ $this, 'register_schedule' ] );
        add_action( 'booking_pro_update_statuses', [ $this, 'update_booking_statuses' ] );
    }

    /**
     * Register cron event.
     */
    public function register_schedule() {
        if ( ! wp_next_scheduled( 'booking_pro_update_statuses' ) ) {
            wp_schedule_event( time(), 'hourly', 'booking_pro_update_statuses' );
        }
    }

    /**
     * Update booking statuses based on dates.
     */
    public function update_booking_statuses() {
        $records = Booking_Manager::get_instance()->get_all_bookings();
        $now     = current_time( 'timestamp' );
        foreach ( $records as $record ) {
            if ( empty( $record['order_id'] ) ) {
                continue;
            }

            $order = wc_get_order( $record['order_id'] );
            if ( ! $order ) {
                continue;
            }

            $start = strtotime( $record['dates'][0] );
            $end   = strtotime( $record['dates'][1] );

            $end_of_day = strtotime( '+1 day', $end );

            if ( $now < $start ) {
                $status = 'wc-booking-start';
            } elseif ( $now >= $start && $now <= $end ) {
                $status = 'wc-booking-processing';
            } elseif ( $now > $end && $now <= $end_of_day ) {
                $status = 'wc-booking-end';
            } else {
                $status = 'wc-booking-completed';
            }

            if ( 'wc-' . $order->get_status() !== $status && $this->can_update_status( $order, $status ) ) {
                $order->update_status( substr( $status, 3 ), __( 'Booking Pro automated status update.', 'booking-pro' ) );
            }
        }
    }

    /**
     * Determine whether to update order status.
     *
     * @param \WC_Order $order  Order.
     * @param string    $status Status.
     *
     * @return bool
     */
    protected function can_update_status( $order, $status ) {
        $allowed = [ 'wc-booking-start', 'wc-booking-processing', 'wc-booking-end', 'wc-booking-completed' ];
        if ( ! in_array( $status, $allowed, true ) ) {
            return false;
        }

        $current = 'wc-' . $order->get_status();
        if ( $current === $status ) {
            return false;
        }

        return apply_filters( 'booking_pro/can_update_status', true, $order, $status );
    }
}
