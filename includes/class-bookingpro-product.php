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
		$max_advance     = get_post_meta( $product_id, '_bookingpro_max_advance', true );
		$disabled_dates  = get_post_meta( $product_id, '_bookingpro_disabled_dates', true );
		$price_rules     = get_post_meta( $product_id, '_bookingpro_price_rules', true );

		if ( ! is_array( $disabled_dates ) ) {
			$disabled_dates = array();
		}
		if ( ! is_array( $price_rules ) ) {
			$price_rules = array();
		}
		if ( '' === $max_advance ) {
			$max_advance = 0;
		}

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
						'description'       => __( 'Set 0 for unlimited bookings per slot.', 'bookingpro' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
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

					woocommerce_wp_text_input( array(
						'id'                => '_bookingpro_max_advance',
						'label'             => __( 'Booking Window (days)', 'bookingpro' ),
						'description'       => __( 'Maximum number of days in advance a booking can be made. Set 0 for no limit.', 'bookingpro' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
						'value'             => $max_advance,
					) );

					$this->render_rules_table(
						'_bookingpro_disabled_dates',
						__( 'Disabled Dates', 'bookingpro' ),
						__( 'Block specific weekdays, dates or date ranges from being booked.', 'bookingpro' ),
						$disabled_dates,
						false
					);

					$this->render_rules_table(
						'_bookingpro_price_rules',
						__( 'Price Rules', 'bookingpro' ),
						__( 'Override the product price for bookings on matching weekdays, dates or date ranges. Most specific rule wins (date, then range, then weekday).', 'bookingpro' ),
						$price_rules,
						true
					);
					?>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_rules_table( $meta_key, $title, $description, $rules, $with_price ) {
		$days = array(
			'mon' => __( 'Monday', 'bookingpro' ),
			'tue' => __( 'Tuesday', 'bookingpro' ),
			'wed' => __( 'Wednesday', 'bookingpro' ),
			'thu' => __( 'Thursday', 'bookingpro' ),
			'fri' => __( 'Friday', 'bookingpro' ),
			'sat' => __( 'Saturday', 'bookingpro' ),
			'sun' => __( 'Sunday', 'bookingpro' ),
		);
		?>
		<div class="bookingpro-rules-wrap" data-meta-key="<?php echo esc_attr( $meta_key ); ?>" data-with-price="<?php echo $with_price ? '1' : '0'; ?>">
			<p class="form-field">
				<label><?php echo esc_html( $title ); ?></label>
				<span class="description"><?php echo esc_html( $description ); ?></span>
			</p>
			<table class="widefat bookingpro-rules-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Type', 'bookingpro' ); ?></th>
						<th><?php esc_html_e( 'Value', 'bookingpro' ); ?></th>
						<th><?php esc_html_e( 'Repeat yearly', 'bookingpro' ); ?></th>
						<?php if ( $with_price ) : ?>
							<th><?php esc_html_e( 'Price', 'bookingpro' ); ?></th>
						<?php endif; ?>
						<th></th>
					</tr>
				</thead>
				<tbody class="bookingpro-rules-rows">
					<?php foreach ( array_values( $rules ) as $i => $rule ) : ?>
						<?php $this->render_rule_row( $meta_key, $i, $rule, $with_price, $days ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<button type="button" class="button bookingpro-add-rule"><?php esc_html_e( 'Add rule', 'bookingpro' ); ?></button>
			</p>
			<script type="text/template" class="bookingpro-rule-template">
				<?php $this->render_rule_row( $meta_key, '__i__', array( 'type' => 'day' ), $with_price, $days ); ?>
			</script>
		</div>
		<?php
	}

	private function render_rule_row( $meta_key, $i, $rule, $with_price, $days ) {
		$type      = isset( $rule['type'] ) ? $rule['type'] : 'day';
		$day       = isset( $rule['day'] ) ? $rule['day'] : 'mon';
		$from      = isset( $rule['from'] ) ? $rule['from'] : '';
		$to        = isset( $rule['to'] ) ? $rule['to'] : '';
		$repeat    = isset( $rule['repeat'] ) ? $rule['repeat'] : 'no';
		$price     = isset( $rule['price'] ) ? $rule['price'] : '';
		$name_base = $meta_key . '[' . $i . ']';
		?>
		<tr class="bookingpro-rule-row">
			<td>
				<select name="<?php echo esc_attr( $name_base ); ?>[type]" class="bookingpro-rule-type">
					<option value="day" <?php selected( $type, 'day' ); ?>><?php esc_html_e( 'Weekday', 'bookingpro' ); ?></option>
					<option value="date" <?php selected( $type, 'date' ); ?>><?php esc_html_e( 'Date', 'bookingpro' ); ?></option>
					<option value="daterange" <?php selected( $type, 'daterange' ); ?>><?php esc_html_e( 'Date range', 'bookingpro' ); ?></option>
				</select>
			</td>
			<td>
				<select name="<?php echo esc_attr( $name_base ); ?>[day]" class="bookingpro-rule-day" style="<?php echo 'day' !== $type ? 'display:none;' : ''; ?>">
					<?php foreach ( $days as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $day, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="date" name="<?php echo esc_attr( $name_base ); ?>[from]" class="bookingpro-rule-from" value="<?php echo esc_attr( $from ); ?>" style="<?php echo 'day' === $type ? 'display:none;' : ''; ?>">
				<input type="date" name="<?php echo esc_attr( $name_base ); ?>[to]" class="bookingpro-rule-to" value="<?php echo esc_attr( $to ); ?>" style="<?php echo 'daterange' !== $type ? 'display:none;' : ''; ?>">
			</td>
			<td>
				<label class="bookingpro-rule-repeat-label" style="<?php echo 'day' === $type ? 'display:none;' : ''; ?>">
					<input type="checkbox" name="<?php echo esc_attr( $name_base ); ?>[repeat]" value="yes" <?php checked( $repeat, 'yes' ); ?>>
				</label>
			</td>
			<?php if ( $with_price ) : ?>
				<td>
					<input type="text" name="<?php echo esc_attr( $name_base ); ?>[price]" class="wc_input_price bookingpro-rule-price" value="<?php echo esc_attr( wc_format_localized_price( $price ) ); ?>" placeholder="<?php echo esc_attr( get_woocommerce_currency_symbol() ); ?>">
				</td>
			<?php endif; ?>
			<td>
				<button type="button" class="button bookingpro-remove-rule">&times;</button>
			</td>
		</tr>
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
		update_post_meta( $product_id, '_bookingpro_max_bookings', $max_bookings );

		$lead_time = isset( $_POST['_bookingpro_lead_time'] )
			? absint( $_POST['_bookingpro_lead_time'] )
			: 0;
		update_post_meta( $product_id, '_bookingpro_lead_time', $lead_time );

		$max_advance = isset( $_POST['_bookingpro_max_advance'] )
			? absint( $_POST['_bookingpro_max_advance'] )
			: 0;
		update_post_meta( $product_id, '_bookingpro_max_advance', $max_advance );

		$disabled_dates = isset( $_POST['_bookingpro_disabled_dates'] ) && is_array( $_POST['_bookingpro_disabled_dates'] )
			? bookingpro_sanitize_date_rules( $_POST['_bookingpro_disabled_dates'], false )
			: array();
		update_post_meta( $product_id, '_bookingpro_disabled_dates', $disabled_dates );

		$price_rules = isset( $_POST['_bookingpro_price_rules'] ) && is_array( $_POST['_bookingpro_price_rules'] )
			? bookingpro_sanitize_date_rules( $_POST['_bookingpro_price_rules'], true )
			: array();
		update_post_meta( $product_id, '_bookingpro_price_rules', $price_rules );
	}
}
