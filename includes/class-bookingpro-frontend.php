<?php
defined( 'ABSPATH' ) || exit;

class BookingPro_Frontend {

	public function __construct() {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_booking_fields' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_order_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'format_order_meta_key' ), 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_price_rules' ), 20 );
	}

	/**
	 * Apply date-based price rules to booked cart items.
	 */
	public function apply_price_rules( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['bookingpro_date'] ) || empty( $cart_item['data'] ) ) {
				continue;
			}

			$product_id = $cart_item['data']->get_id();
			if ( 'yes' !== get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
				continue;
			}

			$price = bookingpro_get_price_for_date( $product_id, $cart_item['bookingpro_date'] );
			if ( null !== $price ) {
				$cart_item['data']->set_price( $price );
			}
		}
	}

	public function render_booking_fields() {
		global $product;

		if ( ! $product || 'yes' !== get_post_meta( $product->get_id(), '_bookingpro_enabled', true ) ) {
			return;
		}

		$lead_time      = (int) get_post_meta( $product->get_id(), '_bookingpro_lead_time', true );
		$available_days = get_post_meta( $product->get_id(), '_bookingpro_available_days', true );
		$duration       = get_post_meta( $product->get_id(), '_bookingpro_duration', true );

		$min_date = wp_date( 'Y-m-d', strtotime( '+' . $lead_time . ' days' ) );
		$max_date = bookingpro_get_max_date( $product->get_id() );

		$disabled_days_js = '[]';
		if ( is_array( $available_days ) && ! empty( $available_days ) ) {
			$all_days = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
			$day_to_js = array(
				'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3,
				'thu' => 4, 'fri' => 5, 'sat' => 6,
			);
			$disabled = array();
			foreach ( $all_days as $day ) {
				if ( ! in_array( $day, $available_days, true ) ) {
					$disabled[] = $day_to_js[ $day ];
				}
			}
			$disabled_days_js = wp_json_encode( $disabled );
		}

		wp_nonce_field( 'bookingpro_add_to_cart', 'bookingpro_nonce' );
		?>
		<div class="bookingpro-booking-wrap" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" data-disabled-days="<?php echo esc_attr( $disabled_days_js ); ?>">
			<h3 class="bookingpro-title"><?php esc_html_e( 'Book Your Slot', 'bookingpro' ); ?></h3>

			<div class="bookingpro-field">
				<label for="bookingpro-date"><?php esc_html_e( 'Select Date', 'bookingpro' ); ?></label>
				<input type="date"
					id="bookingpro-date"
					name="bookingpro_date"
					min="<?php echo esc_attr( $min_date ); ?>"
					<?php if ( '' !== $max_date ) : ?>max="<?php echo esc_attr( $max_date ); ?>"<?php endif; ?>
					required>
			</div>

			<div class="bookingpro-date-status" id="bookingpro-date-status" style="display:none;"></div>

			<?php if ( 'fullday' !== $duration ) : ?>
			<div class="bookingpro-field bookingpro-slots-section" style="display:none;">
				<label><?php esc_html_e( 'Select Time Slot', 'bookingpro' ); ?></label>
				<div class="bookingpro-slots-grid" id="bookingpro-slots-grid">
					<div class="bookingpro-loading" style="display:none;">
						<span class="bookingpro-spinner"></span>
						<span><?php esc_html_e( 'Loading available slots...', 'bookingpro' ); ?></span>
					</div>
				</div>
				<input type="hidden" name="bookingpro_time" id="bookingpro-time" value="">
			</div>
			<?php else : ?>
				<input type="hidden" name="bookingpro_time" id="bookingpro-time" value="full-day">
			<?php endif; ?>
		</div>
		<?php
	}

	public function validate_add_to_cart( $passed, $product_id, $quantity ) {
		if ( 'yes' !== get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
			return $passed;
		}

		if ( ! isset( $_POST['bookingpro_nonce'] ) ||
			! wp_verify_nonce( $_POST['bookingpro_nonce'], 'bookingpro_add_to_cart' ) ) {
			wc_add_notice( __( 'Security check failed.', 'bookingpro' ), 'error' );
			return false;
		}

		$date = isset( $_POST['bookingpro_date'] ) ? sanitize_text_field( wp_unslash( $_POST['bookingpro_date'] ) ) : '';
		$time = isset( $_POST['bookingpro_time'] ) ? sanitize_text_field( wp_unslash( $_POST['bookingpro_time'] ) ) : '';

		if ( empty( $date ) ) {
			wc_add_notice( __( 'Please select a booking date.', 'bookingpro' ), 'error' );
			return false;
		}

		if ( empty( $time ) ) {
			wc_add_notice( __( 'Please select a time slot.', 'bookingpro' ), 'error' );
			return false;
		}

		$availability = new BookingPro_Availability();

		$valid_date = $availability->validate_booking_date( $product_id, $date );
		if ( is_wp_error( $valid_date ) ) {
			wc_add_notice( $valid_date->get_error_message(), 'error' );
			return false;
		}

		$duration = get_post_meta( $product_id, '_bookingpro_duration', true );
		if ( 'fullday' === $duration ) {
			if ( 'full-day' !== $time ) {
				wc_add_notice( __( 'Invalid time slot.', 'bookingpro' ), 'error' );
				return false;
			}
		} else {
			// The submitted time must be one of the product's generated slots.
			$slots      = $availability->get_time_slots( $product_id, $date );
			$slot_times = wp_list_pluck( $slots, 'time' );
			if ( ! in_array( $time, $slot_times, true ) ) {
				wc_add_notice( __( 'Invalid time slot.', 'bookingpro' ), 'error' );
				return false;
			}
		}

		if ( ! $availability->is_slot_available( $product_id, $date, $time, $quantity ) ) {
			wc_add_notice( __( 'This time slot is no longer available. Please choose another.', 'bookingpro' ), 'error' );
			return false;
		}

		return $passed;
	}

	public function add_cart_item_data( $cart_item_data, $product_id ) {
		if ( 'yes' !== get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
			return $cart_item_data;
		}

		if ( isset( $_POST['bookingpro_date'] ) ) {
			$cart_item_data['bookingpro_date'] = sanitize_text_field( wp_unslash( $_POST['bookingpro_date'] ) );
		}
		if ( isset( $_POST['bookingpro_time'] ) ) {
			$cart_item_data['bookingpro_time'] = sanitize_text_field( wp_unslash( $_POST['bookingpro_time'] ) );
		}

		$cart_item_data['unique_key'] = md5( microtime() . wp_rand() );

		return $cart_item_data;
	}

	public function display_cart_item_data( $item_data, $cart_item ) {
		if ( isset( $cart_item['bookingpro_date'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Booking Date', 'bookingpro' ),
				'value' => esc_html( date_i18n( get_option( 'date_format' ), strtotime( $cart_item['bookingpro_date'] ) ) ),
			);
		}
		if ( isset( $cart_item['bookingpro_time'] ) ) {
			$label = 'full-day' === $cart_item['bookingpro_time']
				? __( 'Full Day', 'bookingpro' )
				: $cart_item['bookingpro_time'];
			$item_data[] = array(
				'key'   => __( 'Time Slot', 'bookingpro' ),
				'value' => esc_html( $label ),
			);
		}
		return $item_data;
	}

	public function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( isset( $values['bookingpro_date'] ) ) {
			$item->add_meta_data( '_bookingpro_date', sanitize_text_field( $values['bookingpro_date'] ), true );
		}
		if ( isset( $values['bookingpro_time'] ) ) {
			$item->add_meta_data( '_bookingpro_time', sanitize_text_field( $values['bookingpro_time'] ), true );
		}
	}

	public function format_order_meta_key( $display_key, $meta, $item ) {
		if ( '_bookingpro_date' === $meta->key ) {
			$display_key = __( 'Booking Date', 'bookingpro' );
		}
		if ( '_bookingpro_time' === $meta->key ) {
			$display_key = __( 'Time Slot', 'bookingpro' );
		}
		return $display_key;
	}
}
