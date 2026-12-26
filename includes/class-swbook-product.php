<?php
/**
 * Booking settings on the product edit screen.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product data tab.
 */
class SWBOOK_Product {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Booking tab.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs['swbook'] = array(
			'label'    => __( 'Booking', 'storewright-bookable-products' ),
			'target'   => 'swbook_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 21,
		);
		return $tabs;
	}

	/**
	 * Loads the admin assets on the product edit screen.
	 */
	public function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		wp_enqueue_style( 'swbook-admin', SWBOOK_PLUGIN_URL . 'assets/css/swbook-admin.css', array(), SWBOOK_VERSION );
		wp_enqueue_script( 'swbook-admin', SWBOOK_PLUGIN_URL . 'assets/js/swbook-admin.js', array( 'jquery' ), SWBOOK_VERSION, true );
	}

	/**
	 * Prints the Booking panel.
	 */
	public function render_panel() {
		global $post;

		$product_id = $post ? (int) $post->ID : 0;
		$settings   = SWBOOK_Schedule::get_settings( $product_id );

		$day_labels = array(
			'mon' => __( 'Mon', 'storewright-bookable-products' ),
			'tue' => __( 'Tue', 'storewright-bookable-products' ),
			'wed' => __( 'Wed', 'storewright-bookable-products' ),
			'thu' => __( 'Thu', 'storewright-bookable-products' ),
			'fri' => __( 'Fri', 'storewright-bookable-products' ),
			'sat' => __( 'Sat', 'storewright-bookable-products' ),
			'sun' => __( 'Sun', 'storewright-bookable-products' ),
		);

		wp_nonce_field( 'swbook_save_product', 'swbook_product_nonce' );
		?>
		<div id="swbook_product_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => '_swbook_enabled',
						'label'       => __( 'Enable booking', 'storewright-bookable-products' ),
						'description' => __( 'Customers must choose a date and a time slot before adding this product to the cart.', 'storewright-bookable-products' ),
						'value'       => $settings['enabled'] ? 'yes' : 'no',
					)
				);
				?>
			</div>

			<div class="options_group swbook-fields<?php echo $settings['enabled'] ? '' : ' swbook-is-off'; ?>">
				<?php
				woocommerce_wp_select(
					array(
						'id'      => '_swbook_duration',
						'label'   => __( 'Slot length', 'storewright-bookable-products' ),
						'options' => array(
							'30'      => __( '30 minutes', 'storewright-bookable-products' ),
							'60'      => __( '1 hour', 'storewright-bookable-products' ),
							'120'     => __( '2 hours', 'storewright-bookable-products' ),
							'fullday' => __( 'Full day', 'storewright-bookable-products' ),
						),
						'value'   => $settings['duration'],
					)
				);
				?>

				<fieldset class="form-field">
					<legend><?php esc_html_e( 'Available days', 'storewright-bookable-products' ); ?></legend>
					<span class="swbook-days">
						<?php foreach ( $day_labels as $day => $label ) : ?>
							<label class="swbook-day">
								<input type="checkbox" name="_swbook_days[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $settings['days'], true ) ); ?>>
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</span>
					<span class="description swbook-days-help"><?php esc_html_e( 'Leave all unticked to take bookings every day.', 'storewright-bookable-products' ); ?></span>
				</fieldset>

				<p class="form-field swbook-time-field">
					<label for="_swbook_time_start"><?php esc_html_e( 'First slot starts', 'storewright-bookable-products' ); ?></label>
					<input type="time" id="_swbook_time_start" name="_swbook_time_start" class="short" value="<?php echo esc_attr( SWBOOK_Schedule::minutes_to_time( $settings['start'] ) ); ?>">
				</p>

				<p class="form-field swbook-time-field">
					<label for="_swbook_time_end"><?php esc_html_e( 'Last slot ends', 'storewright-bookable-products' ); ?></label>
					<input type="time" id="_swbook_time_end" name="_swbook_time_end" class="short" value="<?php echo esc_attr( SWBOOK_Schedule::minutes_to_time( $settings['end'] ) ); ?>">
				</p>

				<?php
				woocommerce_wp_text_input(
					array(
						'id'                => '_swbook_capacity',
						'label'             => __( 'Places per slot', 'storewright-bookable-products' ),
						'description'       => __( 'How many places can be sold for one slot. The quantity a customer buys is the number of places they take.', 'storewright-bookable-products' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '1',
							'max'  => (string) SWBOOK_Schedule::MAX_CAPACITY,
							'step' => '1',
						),
						'value'             => $settings['capacity'],
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => '_swbook_lead_days',
						'label'             => __( 'Notice needed (days)', 'storewright-bookable-products' ),
						'description'       => __( 'How many days ahead a booking must be made. 0 allows bookings for today.', 'storewright-bookable-products' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'value'             => $settings['lead_days'],
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => '_swbook_max_days',
						'label'             => __( 'Book up to (days ahead)', 'storewright-bookable-products' ),
						'description'       => __( 'The furthest date a customer can book, counted in days from today.', 'storewright-bookable-products' ),
						'desc_tip'          => true,
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '1',
							'step' => '1',
						),
						'value'             => $settings['max_days'],
					)
				);
				?>
				<p class="form-field swbook-timezone-note">
					<?php
					printf(
						/* translators: %s: site timezone, for example Asia/Kuala_Lumpur */
						esc_html__( 'Dates and times use the site timezone: %s.', 'storewright-bookable-products' ),
						esc_html( wp_timezone_string() )
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves the booking settings.
	 *
	 * @param int $product_id Product ID.
	 */
	public function save( $product_id ) {
		if ( ! isset( $_POST['swbook_product_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['swbook_product_nonce'] ) ), 'swbook_save_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		update_post_meta( $product_id, '_swbook_enabled', isset( $_POST['_swbook_enabled'] ) ? 'yes' : 'no' );

		$duration = isset( $_POST['_swbook_duration'] ) ? sanitize_text_field( wp_unslash( $_POST['_swbook_duration'] ) ) : '60';
		if ( ! in_array( $duration, SWBOOK_Schedule::durations(), true ) ) {
			$duration = '60';
		}
		update_post_meta( $product_id, '_swbook_duration', $duration );

		$days = array();
		if ( isset( $_POST['_swbook_days'] ) && is_array( $_POST['_swbook_days'] ) ) {
			$posted = array_map( 'sanitize_key', wp_unslash( $_POST['_swbook_days'] ) );
			$days   = array_values( array_intersect( SWBOOK_Schedule::weekdays(), $posted ) );
		}
		update_post_meta( $product_id, '_swbook_days', $days );

		$start = isset( $_POST['_swbook_time_start'] ) ? sanitize_text_field( wp_unslash( $_POST['_swbook_time_start'] ) ) : '';
		$end   = isset( $_POST['_swbook_time_end'] ) ? sanitize_text_field( wp_unslash( $_POST['_swbook_time_end'] ) ) : '';

		$start_minutes = SWBOOK_Schedule::time_to_minutes( $start );
		$end_minutes   = SWBOOK_Schedule::time_to_minutes( $end );
		if ( null === $start_minutes || null === $end_minutes || $start_minutes >= $end_minutes ) {
			$start = '09:00';
			$end   = '17:00';
		}
		update_post_meta( $product_id, '_swbook_time_start', $start );
		update_post_meta( $product_id, '_swbook_time_end', $end );

		$capacity = isset( $_POST['_swbook_capacity'] ) ? absint( $_POST['_swbook_capacity'] ) : 1;
		update_post_meta( $product_id, '_swbook_capacity', min( SWBOOK_Schedule::MAX_CAPACITY, max( 1, $capacity ) ) );

		$lead_days = isset( $_POST['_swbook_lead_days'] ) ? absint( $_POST['_swbook_lead_days'] ) : 0;
		update_post_meta( $product_id, '_swbook_lead_days', min( 3650, $lead_days ) );

		$max_days = isset( $_POST['_swbook_max_days'] ) ? absint( $_POST['_swbook_max_days'] ) : 365;
		update_post_meta( $product_id, '_swbook_max_days', min( 3650, max( 1, $max_days ) ) );
	}
}
