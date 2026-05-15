<?php
defined( 'ABSPATH' ) || exit;

class BookingPro_Availability {

	public function __construct() {
		add_action( 'wp_ajax_bookingpro_get_slots', array( $this, 'ajax_get_available_slots' ) );
		add_action( 'wp_ajax_nopriv_bookingpro_get_slots', array( $this, 'ajax_get_available_slots' ) );
	}

	public function ajax_get_available_slots() {
		check_ajax_referer( 'bookingpro_frontend', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$date       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		if ( ! $product_id || ! $date ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'bookingpro' ) ) );
		}

		if ( 'yes' !== get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
			wp_send_json_error( array( 'message' => __( 'This product is not bookable.', 'bookingpro' ) ) );
		}

		if ( ! $this->is_valid_date_format( $date ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid date format.', 'bookingpro' ) ) );
		}

		if ( $this->is_past_date( $date, $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This date is not available.', 'bookingpro' ) ) );
		}

		if ( ! $this->is_available_day( $date, $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Bookings are not available on this day.', 'bookingpro' ) ) );
		}

		$slots = $this->get_time_slots( $product_id, $date );
		wp_send_json_success( array( 'slots' => $slots ) );
	}

	public function get_time_slots( $product_id, $date ) {
		$duration    = get_post_meta( $product_id, '_bookingpro_duration', true );
		$time_start  = get_post_meta( $product_id, '_bookingpro_time_start', true );
		$time_end    = get_post_meta( $product_id, '_bookingpro_time_end', true );
		$max_bookings = (int) get_post_meta( $product_id, '_bookingpro_max_bookings', true );

		if ( $max_bookings < 1 ) {
			$max_bookings = 1;
		}

		if ( 'fullday' === $duration ) {
			$booked = $this->get_booking_count( $product_id, $date, 'full-day' );
			return array(
				array(
					'time'      => 'full-day',
					'label'     => __( 'Full Day', 'bookingpro' ),
					'available' => $booked < $max_bookings,
					'remaining' => max( 0, $max_bookings - $booked ),
				),
			);
		}

		$duration_minutes = (int) $duration;
		if ( $duration_minutes < 1 ) {
			$duration_minutes = 60;
		}

		$start = strtotime( $date . ' ' . $time_start );
		$end   = strtotime( $date . ' ' . $time_end );

		if ( ! $start || ! $end || $start >= $end ) {
			return array();
		}

		$slots    = array();
		$current  = $start;
		$now      = current_time( 'timestamp' );

		while ( ( $current + $duration_minutes * 60 ) <= $end ) {
			$slot_time = gmdate( 'H:i', $current );

			if ( $current <= $now && strtotime( $date ) <= strtotime( wp_date( 'Y-m-d' ) ) ) {
				$current += $duration_minutes * 60;
				continue;
			}

			$slot_end  = gmdate( 'H:i', $current + $duration_minutes * 60 );
			$booked    = $this->get_booking_count( $product_id, $date, $slot_time );

			$slots[] = array(
				'time'      => $slot_time,
				'label'     => $slot_time . ' - ' . $slot_end,
				'available' => $booked < $max_bookings,
				'remaining' => max( 0, $max_bookings - $booked ),
			);

			$current += $duration_minutes * 60;
		}

		return $slots;
	}

	public function get_booking_count( $product_id, $date, $time_slot ) {
		global $wpdb;

		$valid_statuses = array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-pending' );
		$status_placeholders = implode( ',', array_fill( 0, count( $valid_statuses ), '%s' ) );

		$query = $wpdb->prepare(
			"SELECT COUNT(DISTINCT oi.order_item_id)
			FROM {$wpdb->prefix}woocommerce_order_itemmeta AS oim_date
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_time
				ON oim_date.order_item_id = oim_time.order_item_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_product
				ON oim_date.order_item_id = oim_product.order_item_id
			INNER JOIN {$wpdb->prefix}woocommerce_order_items AS oi
				ON oi.order_item_id = oim_date.order_item_id
			INNER JOIN {$wpdb->posts} AS p
				ON p.ID = oi.order_id
			WHERE oim_date.meta_key = '_bookingpro_date'
				AND oim_date.meta_value = %s
				AND oim_time.meta_key = '_bookingpro_time'
				AND oim_time.meta_value = %s
				AND oim_product.meta_key = '_product_id'
				AND oim_product.meta_value = %s
				AND p.post_status IN ({$status_placeholders})",
			array_merge(
				array( $date, $time_slot, (string) $product_id ),
				$valid_statuses
			)
		);

		return (int) $wpdb->get_var( $query );
	}

	public function is_slot_available( $product_id, $date, $time_slot ) {
		$max_bookings = (int) get_post_meta( $product_id, '_bookingpro_max_bookings', true );
		if ( $max_bookings < 1 ) {
			$max_bookings = 1;
		}

		$booked = $this->get_booking_count( $product_id, $date, $time_slot );
		return $booked < $max_bookings;
	}

	private function is_valid_date_format( $date ) {
		$d = DateTime::createFromFormat( 'Y-m-d', $date );
		return $d && $d->format( 'Y-m-d' ) === $date;
	}

	private function is_past_date( $date, $product_id ) {
		$lead_time  = (int) get_post_meta( $product_id, '_bookingpro_lead_time', true );
		$today      = new DateTime( wp_date( 'Y-m-d' ) );
		$today->modify( '+' . $lead_time . ' days' );
		$check_date = new DateTime( $date );

		return $check_date < $today;
	}

	private function is_available_day( $date, $product_id ) {
		$available_days = get_post_meta( $product_id, '_bookingpro_available_days', true );
		if ( ! is_array( $available_days ) || empty( $available_days ) ) {
			return true;
		}

		$day_map = array(
			1 => 'mon',
			2 => 'tue',
			3 => 'wed',
			4 => 'thu',
			5 => 'fri',
			6 => 'sat',
			7 => 'sun',
		);

		$date_obj   = new DateTime( $date );
		$day_number = (int) $date_obj->format( 'N' );
		$day_key    = isset( $day_map[ $day_number ] ) ? $day_map[ $day_number ] : '';

		return in_array( $day_key, $available_days, true );
	}
}
