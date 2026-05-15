<?php
defined( 'ABSPATH' ) || exit;

class BookingPro_Product {

	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_booking_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'booking_tab_content' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_booking_fields' ) );
	}

	public function add_booking_tab( $tabs ) {
		$tabs['bookingpro'] = array(
			'label'    => __( 'Booking', 'bookingpro' ),
			'target'   => 'bookingpro_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 21,
		);
		return $tabs;
	}

	public function booking_tab_content() {
		global $post;
		$product_id = $post->ID;

		$enabled        = get_post_meta( $product_id, '_bookingpro_enabled', true );
		$duration        = get_post_meta( $product_id, '_bookingpro_duration', true );
		$available_days  = get_post_meta( $product_id, '_bookingpro_available_days', true );
		$time_start      = get_post_meta( $product_id, '_bookingpro_time_start', true );
		$time_end        = get_post_meta( $product_id, '_bookingpro_time_end', true );
		$max_bookings    = get_post_meta( $product_id, '_bookingpro_max_bookings', true );
		$lead_time       = get_post_meta( $product_id, '_bookingpro_lead_time', true );

		if ( ! is_array( $available_days ) ) {
			$available_days = array();
		}
		if ( '' === $max_bookings ) {
			$max_bookings = 1;
		}
		if ( '' === $lead_time ) {
			$lead_time = 0;
		}
		if ( '' === $time_start ) {
			$time_start = '09:00';
		}
		if ( '' === $time_end ) {
			$time_end = '17:00';
		}

		wp_nonce_field( 'bookingpro_save_product', 'bookingpro_product_nonce' );
		?>
		<div id="bookingpro_product_data" class="panel woocommerce_options_panel">
			<div class="options_group bookingpro-fields">
				<?php
				woocommerce_wp_checkbox( array(
					'id'          => '_bookingpro_enabled',
					'label'       => __( 'Enable Booking', 'bookingpro' ),
					'description' => __( 'Turn this product into a bookable product.', 'bookingpro' ),
					'value'       => $enabled,
				) );
				?>

				<div class="bookingpro-booking-fields" style="<?php echo 'yes' !== $enabled ? 'display:none;' : ''; ?>">
					<?php
					woocommerce_wp_select( array(
						'id'      => '_bookingpro_duration',
						'label'   => __( 'Booking Duration', 'bookingpro' ),
						'options' => array(
							'30'      => __( '30 minutes', 'bookingpro' ),
							'60'      => __( '1 hour', 'bookingpro' ),
							'120'     => __( '2 hours', 'bookingpro' ),
							'fullday' => __( 'Full day', 'bookingpro' ),
						),
						'value'   => $duration ? $duration : '60',
					) );
					?>

					<p class="form-field">
						<label><?php esc_html_e( 'Available Days', 'bookingpro' ); ?></label>
						<span class="bookingpro-days-wrap">
							<?php
							$days = array(
								'mon' => __( 'Mon', 'bookingpro' ),
								'tue' => __( 'Tue', 'bookingpro' ),
								'wed' => __( 'Wed', 'bookingpro' ),
								'thu' => __( 'Thu', 'bookingpro' ),
								'fri' => __( 'Fri', 'bookingpro' ),
								'sat' => __( 'Sat', 'bookingpro' ),
								'sun' => __( 'Sun', 'bookingpro' ),
							);
							foreach ( $days as $key => $label ) :
								?>
								<label class="bookingpro-day-label">
									<input type="checkbox"
										name="_bookingpro_available_days[]"
										value="<?php echo esc_attr( $key ); ?>"
										<?php checked( in_array( $key, $available_days, true ) ); ?>>
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</span>
					</p>

					<p class="form-field">
						<label for="_bookingpro_time_start"><?php esc_html_e( 'Time Slots Start', 'bookingpro' ); ?></label>
						<input type="time"
							id="_bookingpro_time_start"
							name="_bookingpro_time_start"
							value="<?php echo esc_attr( $time_start ); ?>"
							class="short">
					</p>

					<p class="form-field">
						<label for="_bookingpro_time_end"><?php esc_html_e( 'Time Slots End', 'bookingpro' ); ?></label>
						<input type="time"
							id="_bookingpro_time_end"
							name="_bookingpro_time_end"
							value="<?php echo esc_attr( $time_end ); ?>"
							class="short">
					</p>

					<?php
					woocommerce_wp_text_input( array(
						'id'                => '_bookingpro_max_bookings',
						'label'             => __( 'Max Bookings Per Slot', 'bookingpro' ),
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
						'value'             => $max_bookings,
					) );

					woocommerce_wp_text_input( array(
						'id'                => '_bookingpro_lead_time',
						'label'             => __( 'Lead Time (days)', 'bookingpro' ),
						'description'       => __( 'Minimum number of days before a booking can be made.', 'bookingpro' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
						'value'             => $lead_time,
					) );
					?>
				</div>
			</div>
		</div>
		<?php
	}

	public function save_booking_fields( $product_id ) {
		if ( ! isset( $_POST['bookingpro_product_nonce'] ) ||
			! wp_verify_nonce( $_POST['bookingpro_product_nonce'], 'bookingpro_save_product' ) ) {
			return;
		}

		$enabled = isset( $_POST['_bookingpro_enabled'] ) ? 'yes' : 'no';
		update_post_meta( $product_id, '_bookingpro_enabled', $enabled );

		$duration = isset( $_POST['_bookingpro_duration'] )
			? sanitize_text_field( wp_unslash( $_POST['_bookingpro_duration'] ) )
			: '60';
		$allowed_durations = array( '30', '60', '120', 'fullday' );
		if ( ! in_array( $duration, $allowed_durations, true ) ) {
			$duration = '60';
		}
		update_post_meta( $product_id, '_bookingpro_duration', $duration );

		$available_days = array();
		if ( isset( $_POST['_bookingpro_available_days'] ) && is_array( $_POST['_bookingpro_available_days'] ) ) {
			$valid_days = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
			foreach ( $_POST['_bookingpro_available_days'] as $day ) {
				$day = sanitize_text_field( wp_unslash( $day ) );
				if ( in_array( $day, $valid_days, true ) ) {
					$available_days[] = $day;
				}
			}
		}
		update_post_meta( $product_id, '_bookingpro_available_days', $available_days );

		$time_start = isset( $_POST['_bookingpro_time_start'] )
			? sanitize_text_field( wp_unslash( $_POST['_bookingpro_time_start'] ) )
			: '09:00';
		update_post_meta( $product_id, '_bookingpro_time_start', $time_start );

		$time_end = isset( $_POST['_bookingpro_time_end'] )
			? sanitize_text_field( wp_unslash( $_POST['_bookingpro_time_end'] ) )
			: '17:00';
		update_post_meta( $product_id, '_bookingpro_time_end', $time_end );

		$max_bookings = isset( $_POST['_bookingpro_max_bookings'] )
			? absint( $_POST['_bookingpro_max_bookings'] )
			: 1;
		if ( $max_bookings < 1 ) {
			$max_bookings = 1;
		}
		update_post_meta( $product_id, '_bookingpro_max_bookings', $max_bookings );

		$lead_time = isset( $_POST['_bookingpro_lead_time'] )
			? absint( $_POST['_bookingpro_lead_time'] )
			: 0;
		update_post_meta( $product_id, '_bookingpro_lead_time', $lead_time );
	}
}
