<?php
defined( 'ABSPATH' ) || exit;

class BookingPro_Availability {

	public function __construct() {
		add_action( 'wp_ajax_bookingpro_get_slots', array( $this, 'ajax_get_available_slots' ) );
		add_action( 'wp_ajax_nopriv_bookingpro_get_slots', array( $this, 'ajax_get_available_slots' ) );
		add_action( 'wp_ajax_bookingpro_check_date', array( $this, 'ajax_check_date' ) );
		add_action( 'wp_ajax_nopriv_bookingpro_check_date', array( $this, 'ajax_check_date' ) );
	}

	public function ajax_get_available_slots() {
		check_ajax_referer( 'bookingpro_frontend', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$date       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		$error = $this->validate_booking_date( $product_id, $date );
		if ( is_wp_error( $error ) ) {
			wp_send_json_error( array( 'message' => $error->get_error_message() ) );
		}

		$slots = $this->get_time_slots( $product_id, $date );
		wp_send_json_success( array( 'slots' => $slots ) );
	}

	/**
	 * Availability check for a single date (used by full-day products).
	 */
	public function ajax_check_date() {
		check_ajax_referer( 'bookingpro_frontend', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$date       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		$error = $this->validate_booking_date( $product_id, $date );
		if ( is_wp_error( $error ) ) {
			wp_send_json_error( array( 'message' => $error->get_error_message() ) );
		}

		$max_bookings = bookingpro_get_max_bookings( $product_id );
		$booked       = $this->get_booking_count( $product_id, $date, 'full-day' );
		$available    = ( 0 === $max_bookings ) || $booked < $max_bookings;
		$remaining    = ( 0 === $max_bookings ) ? '' : max( 0, $max_bookings - $booked );

		$price      = bookingpro_get_price_for_date( $product_id, $date );
		$price_html = '';
		if ( null !== $price ) {
			$price_html = wc_price( $price );
		}

		wp_send_json_success( array(
			'available'  => $available,
			'remaining'  => $remaining,
			'price_html' => $price_html,
		) );
	}

	/**
	 * Full validation of a booking date for a product.
	 *
	 * @return true|WP_Error
	 */
	public function validate_booking_date( $product_id, $date ) {
		if ( ! $product_id || ! $date ) {
			return new WP_Error( 'bookingpro', __( 'Invalid request.', 'bookingpro' ) );
		}

		if ( 'yes' !== get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
			return new WP_Error( 'bookingpro', __( 'This product is not bookable.', 'bookingpro' ) );
		}

		if ( ! bookingpro_is_valid_date( $date ) ) {
			return new WP_Error( 'bookingpro', __( 'Invalid date format.', 'bookingpro' ) );
		}

		if ( $this->is_past_date( $date, $product_id ) ) {
			return new WP_Error( 'bookingpro', __( 'This date is not available.', 'bookingpro' ) );
		}

		if ( $this->is_beyond_booking_window( $date, $product_id ) ) {
			return new WP_Error( 'bookingpro', __( 'This date is too far in the future to book.', 'bookingpro' ) );
		}

		if ( ! $this->is_available_day( $date, $product_id ) ) {
			return new WP_Error( 'bookingpro', __( 'Bookings are not available on this day.', 'bookingpro' ) );
		}

		if ( bookingpro_is_date_disabled( $product_id, $date ) ) {
			return new WP_Error( 'bookingpro', __( 'Bookings are disabled on this date.', 'bookingpro' ) );
		}

		return true;
	}

	public function get_time_slots( $product_id, $date ) {
		$duration     = get_post_meta( $product_id, '_bookingpro_duration', true );
		$time_start   = get_post_meta( $product_id, '_bookingpro_time_start', true );
		$time_end     = get_post_meta( $product_id, '_bookingpro_time_end', true );
		$max_bookings = bookingpro_get_max_bookings( $product_id );

		$unlimited = ( 0 === $max_bookings );

		if ( 'fullday' === $duration ) {
			$booked = $this->get_booking_count( $product_id, $date, 'full-day' );
			return array(
				array(
					'time'      => 'full-day',
					'label'     => __( 'Full Day', 'bookingpro' ),
					'available' => $unlimited || $booked < $max_bookings,
					'remaining' => $unlimited ? '' : max( 0, $max_bookings - $booked ),
				),
			);
		}

		$duration_minutes = (int) $duration;
		if ( $duration_minutes < 1 ) {
			$duration_minutes = 60;
		}

		$tz       = wp_timezone();
		$start_dt = DateTime::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time_start, $tz );
		$end_dt   = DateTime::createFromFormat( 'Y-m-d H:i', $date . ' ' . $time_end, $tz );

		if ( ! $start_dt || ! $end_dt || $start_dt >= $end_dt ) {
			return array();
		}

		$now_ts  = time();
		$slots   = array();
		$current = $start_dt->getTimestamp();
		$end_ts  = $end_dt->getTimestamp();
		$step    = $duration_minutes * 60;

		while ( ( $current + $step ) <= $end_ts ) {
			// Skip slots that already started.
			if ( $current <= $now_ts ) {
				$current += $step;
				continue;
			}

			$slot_start = new DateTime( '@' . $current );
			$slot_start->setTimezone( $tz );
			$slot_end = new DateTime( '@' . ( $current + $step ) );
			$slot_end->setTimezone( $tz );

			$slot_time = $slot_start->format( 'H:i' );
			$booked    = $this->get_booking_count( $product_id, $date, $slot_time );

			$slots[] = array(
				'time'      => $slot_time,
				'label'     => $slot_time . ' - ' . $slot_end->format( 'H:i' ),
				'available' => $unlimited || $booked < $max_bookings,
				'remaining' => $unlimited ? '' : max( 0, $max_bookings - $booked ),
			);

			$current += $step;
		}

		return $slots;
	}

	/**
	 * Number of booked units (order item quantities) for a product/date/slot.
	 * Compatible with both classic order storage and WooCommerce HPOS.
	 */
	public function get_booking_count( $product_id, $date, $time_slot ) {
		global $wpdb;

		$valid_statuses      = array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-pending' );
		$status_placeholders = implode( ',', array_fill( 0, count( $valid_statuses ), '%s' ) );

		$orders_sql   = bookingpro_orders_sql_parts();
		$orders_join  = $orders_sql['join'];
		$status_where = "{$orders_sql['status_column']} IN ({$status_placeholders})";

		$query = $wpdb->prepare(
			"SELECT COALESCE( SUM( oim_qty.meta_value ), 0 )
			FROM {$wpdb->prefix}woocommerce_order_itemmeta AS oim_date
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_time
				ON oim_date.order_item_id = oim_time.order_item_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_product
				ON oim_date.order_item_id = oim_product.order_item_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_qty
				ON oim_date.order_item_id = oim_qty.order_item_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_items AS oi
				ON oi.order_item_id = oim_date.order_item_id
			{$orders_join}
			WHERE oim_date.meta_key = '_bookingpro_date'
				AND oim_date.meta_value = %s
				AND oim_time.meta_key = '_bookingpro_time'
				AND oim_time.meta_value = %s
				AND oim_product.meta_key = '_product_id'
				AND oim_product.meta_value = %s
				AND oim_qty.meta_key = '_qty'
				AND {$status_where}",
			array_merge(
				array( $date, $time_slot, (string) $product_id ),
				$valid_statuses
			)
		);

		return (int) $wpdb->get_var( $query );
	}

	public function is_slot_available( $product_id, $date, $time_slot, $quantity = 1 ) {
		$max_bookings = bookingpro_get_max_bookings( $product_id );
		if ( 0 === $max_bookings ) {
			return true;
		}

		$booked = $this->get_booking_count( $product_id, $date, $time_slot );
		return ( $booked + max( 1, (int) $quantity ) ) <= $max_bookings;
	}

	private function is_past_date( $date, $product_id ) {
		$lead_time  = (int) get_post_meta( $product_id, '_bookingpro_lead_time', true );
		$today      = new DateTime( wp_date( 'Y-m-d' ), wp_timezone() );
		$today->modify( '+' . $lead_time . ' days' );
		$check_date = new DateTime( $date, wp_timezone() );

		return $check_date < $today;
	}

	private function is_beyond_booking_window( $date, $product_id ) {
		$max_date = bookingpro_get_max_date( $product_id );
		if ( '' === $max_date ) {
			return false;
		}
		return $date > $max_date;
	}

	private function is_available_day( $date, $product_id ) {
		$available_days = get_post_meta( $product_id, '_bookingpro_available_days', true );
		if ( ! is_array( $available_days ) || empty( $available_days ) ) {
			return true;
		}

		$day_key = bookingpro_get_day_key( $date );

		return in_array( $day_key, $available_days, true );
	}
}
