<?php
defined( 'ABSPATH' ) || exit;

/**
 * One-click importer for WooCommerce Easy Booking (free + pro).
 *
 * Read-only towards Easy Booking: it never deletes or modifies any
 * Easy Booking data, so the old plugin remains a full rollback path.
 * Safe to run multiple times: product settings are re-applied, booking
 * meta is only added where missing.
 */
class BookingPro_Migrator {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ), 20 );
	}

	public function add_menu_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Easy Booking Import', 'bookingpro' ),
			__( 'Easy Booking Import', 'bookingpro' ),
			'manage_woocommerce',
			'bookingpro-import',
			array( $this, 'render_page' )
		);
	}

	public function render_page() {
		$results = null;

		if ( isset( $_POST['bookingpro_import'] ) ) {
			check_admin_referer( 'bookingpro_import', 'bookingpro_import_nonce' );
			if ( current_user_can( 'manage_woocommerce' ) ) {
				$results = $this->run_import();
			}
		}

		$scan = $this->scan();
		?>
		<div class="wrap bookingpro-admin-wrap">
			<h1><?php esc_html_e( 'Import from Easy Booking', 'bookingpro' ); ?></h1>

			<?php if ( null !== $results ) : ?>
				<div class="notice notice-success">
					<p><strong><?php esc_html_e( 'Import finished.', 'bookingpro' ); ?></strong></p>
					<ul>
						<?php foreach ( $results as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p><?php esc_html_e( 'Easy Booking data was not modified. Once you have verified a few products and bookings, you can deactivate and delete the Easy Booking plugins.', 'bookingpro' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! $scan['detected'] ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'No Easy Booking data was detected on this site.', 'bookingpro' ); ?></p>
				</div>
			<?php else : ?>
				<h2><?php esc_html_e( 'What was found', 'bookingpro' ); ?></h2>
				<table class="widefat striped" style="max-width:720px;">
					<tbody>
						<tr>
							<td><?php esc_html_e( 'Bookable products', 'bookingpro' ); ?></td>
							<td>
								<?php echo esc_html( $scan['products'] ); ?>
								<?php if ( $scan['all_bookable'] ) : ?>
									(<?php esc_html_e( '"All products bookable" is enabled globally', 'bookingpro' ); ?>)
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Already migrated products', 'bookingpro' ); ?></td>
							<td><?php echo esc_html( $scan['products_migrated'] ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Bookings (Easy Booking table)', 'bookingpro' ); ?></td>
							<td><?php echo esc_html( $scan['bookings'] ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Bookings already in BookingPro', 'bookingpro' ); ?></td>
							<td><?php echo esc_html( $scan['bookings_migrated'] ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Price rules', 'bookingpro' ); ?></td>
							<td><?php echo esc_html( $scan['price_rules'] ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Global disabled dates', 'bookingpro' ); ?></td>
							<td><?php echo esc_html( $scan['global_disabled_dates'] ); ?></td>
						</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Run import', 'bookingpro' ); ?></h2>
				<p><?php esc_html_e( 'This copies Easy Booking product settings, price rules, disabled dates and existing bookings into BookingPro. Easy Booking data is never changed or deleted. Running the import again is safe.', 'bookingpro' ); ?></p>
				<form method="post">
					<?php wp_nonce_field( 'bookingpro_import', 'bookingpro_import_nonce' ); ?>
					<p>
						<button type="submit" name="bookingpro_import" value="1" class="button button-primary">
							<?php esc_html_e( 'Import from Easy Booking', 'bookingpro' ); ?>
						</button>
					</p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Detect Easy Booking data and count what can be imported.
	 */
	public function scan() {
		global $wpdb;

		$bookings_table = $wpdb->prefix . 'wceb_order_bookings';
		$prices_table   = $wpdb->prefix . 'wceb_prices';

		$has_bookings_table = $this->table_exists( $bookings_table );
		$has_prices_table   = $this->table_exists( $prices_table );

		$all_bookable = $this->ebp_flag_enabled( get_option( 'wceb_all_bookable', '' ) );

		$product_ids       = $this->get_bookable_product_ids( $all_bookable );
		$products_migrated = 0;
		foreach ( $product_ids as $product_id ) {
			if ( 'yes' === get_post_meta( $product_id, '_bookingpro_enabled', true ) ) {
				$products_migrated++;
			}
		}

		$bookings          = 0;
		$bookings_migrated = 0;
		if ( $has_bookings_table ) {
			$bookings          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$bookings_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$bookings_migrated = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$bookings_table} b
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m
					ON m.order_item_id = b.order_item_id AND m.meta_key = '_bookingpro_date'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		$price_rules = 0;
		if ( $has_prices_table ) {
			$price_rules = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prices_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$global_disabled = get_option( 'wceb_disabled_dates', array() );

		$detected = $has_bookings_table
			|| ! empty( $product_ids )
			|| false !== get_option( 'easy_booking_settings', false )
			|| '' !== get_option( 'wceb_booking_mode', '' );

		return array(
			'detected'              => $detected,
			'all_bookable'          => $all_bookable,
			'products'              => count( $product_ids ),
			'products_migrated'     => $products_migrated,
			'bookings'              => $bookings,
			'bookings_migrated'     => $bookings_migrated,
			'price_rules'           => $price_rules,
			'global_disabled_dates' => is_array( $global_disabled ) ? count( $global_disabled ) : 0,
		);
	}

	/**
	 * Run the import. Returns an array of human-readable result lines.
	 */
	public function run_import() {
		$results = array();

		// 1. Global disabled dates.
		$global_disabled = get_option( 'wceb_disabled_dates', array() );
		if ( is_array( $global_disabled ) && ! empty( $global_disabled ) ) {
			$converted = $this->convert_disabled_dates( $global_disabled );
			update_option( 'bookingpro_disabled_dates', $converted );
			/* translators: %d: number of rules */
			$results[] = sprintf( __( 'Global disabled dates imported: %d rules.', 'bookingpro' ), count( $converted ) );
		}

		// 2. Products.
		$all_bookable = $this->ebp_flag_enabled( get_option( 'wceb_all_bookable', '' ) );
		$product_ids  = $this->get_bookable_product_ids( $all_bookable );
		$imported     = 0;

		foreach ( $product_ids as $product_id ) {
			if ( $this->import_product( $product_id ) ) {
				$imported++;
			}
		}
		/* translators: %d: number of products */
		$results[] = sprintf( __( 'Products migrated: %d.', 'bookingpro' ), $imported );

		// 3. Bookings.
		$booking_results = $this->import_bookings();
		$results         = array_merge( $results, $booking_results );

		return $results;
	}

	private function import_product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		update_post_meta( $product_id, '_bookingpro_enabled', 'yes' );
		update_post_meta( $product_id, '_bookingpro_duration', 'fullday' );

		// Lead time: product-level first available date, else global.
		$lead_time = get_post_meta( $product_id, '_first_available_date', true );
		if ( '' === $lead_time ) {
			$lead_time = get_option( 'wceb_first_available_date', 0 );
		}
		update_post_meta( $product_id, '_bookingpro_lead_time', absint( $lead_time ) );

		// Booking window: product-level last available date, else global.
		$max_advance = get_post_meta( $product_id, '_last_available_date', true );
		if ( '' === $max_advance ) {
			$max_advance = get_option( 'wceb_last_available_date', 0 );
		}
		update_post_meta( $product_id, '_bookingpro_max_advance', absint( $max_advance ) );

		// Capacity: Easy Booking Pro uses WooCommerce stock as per-date stock.
		$manage_stock = $this->ebp_flag_enabled( get_post_meta( $product_id, '_wceb_manage_stock', true ) )
			|| $product->managing_stock();
		$stock_qty    = $product->get_stock_quantity();
		$max_bookings = ( $manage_stock && null !== $stock_qty && (int) $stock_qty > 0 ) ? (int) $stock_qty : 0;
		update_post_meta( $product_id, '_bookingpro_max_bookings', $max_bookings );

		// Product disabled dates.
		$ebp_disabled = get_post_meta( $product_id, '_wceb_product_disabled_dates', true );
		if ( is_array( $ebp_disabled ) && ! empty( $ebp_disabled ) ) {
			update_post_meta( $product_id, '_bookingpro_disabled_dates', $this->convert_disabled_dates( $ebp_disabled ) );
		}

		// Price rules from the Easy Booking Pro prices table.
		$price_rules = $this->convert_price_rules( $product_id );
		if ( ! empty( $price_rules ) ) {
			update_post_meta( $product_id, '_bookingpro_price_rules', $price_rules );
		}

		return true;
	}

	private function import_bookings() {
		global $wpdb;

		$results        = array();
		$bookings_table = $wpdb->prefix . 'wceb_order_bookings';

		if ( ! $this->table_exists( $bookings_table ) ) {
			$results[] = __( 'No Easy Booking bookings table found, no bookings to import.', 'bookingpro' );
			return $results;
		}

		// Rows whose order item still exists and has no BookingPro date yet.
		$rows = $wpdb->get_results(
			"SELECT b.order_item_id, b.start, b.end
			FROM {$bookings_table} b
			INNER JOIN {$wpdb->prefix}woocommerce_order_items oi
				ON oi.order_item_id = b.order_item_id
			LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta m
				ON m.order_item_id = b.order_item_id AND m.meta_key = '_bookingpro_date'
			WHERE m.meta_id IS NULL" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$imported = 0;
		$ranges   = 0;

		foreach ( $rows as $row ) {
			$start = $row->start;
			if ( ! bookingpro_is_valid_date( $start ) ) {
				continue;
			}

			if ( ! empty( $row->end ) && '0000-00-00' !== $row->end && $row->end !== $start ) {
				$ranges++;
			}

			add_metadata( 'order_item', (int) $row->order_item_id, '_bookingpro_date', $start, true );
			add_metadata( 'order_item', (int) $row->order_item_id, '_bookingpro_time', 'full-day', true );
			$imported++;
		}

		/* translators: %d: number of bookings */
		$results[] = sprintf( __( 'Bookings imported: %d.', 'bookingpro' ), $imported );

		if ( $ranges > 0 ) {
			/* translators: %d: number of bookings */
			$results[] = sprintf( __( 'Note: %d imported bookings had an end date different from the start date (date-range bookings). Only their start date was imported.', 'bookingpro' ), $ranges );
		}

		return $results;
	}

	/**
	 * Convert Easy Booking disabled date rows to BookingPro rules.
	 *
	 * Easy Booking row: type (day|date|daterange), disabled (day number 1-7,
	 * date string, or array[start, end]), repeat (on|off).
	 */
	private function convert_disabled_dates( $ebp_rows ) {
		$day_map = array( 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun' );
		$rules   = array();

		foreach ( (array) $ebp_rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['type'] ) || ! isset( $row['disabled'] ) ) {
				continue;
			}

			$repeat = ( isset( $row['repeat'] ) && $this->ebp_flag_enabled( $row['repeat'] ) ) ? 'yes' : 'no';

			switch ( $row['type'] ) {
				case 'day':
					$day = absint( $row['disabled'] );
					if ( isset( $day_map[ $day ] ) ) {
						$rules[] = array(
							'type' => 'day',
							'day'  => $day_map[ $day ],
						);
					}
					break;

				case 'date':
					$date = $this->normalize_date( $row['disabled'] );
					if ( $date ) {
						$rules[] = array(
							'type'   => 'date',
							'from'   => $date,
							'repeat' => $repeat,
						);
					}
					break;

				case 'daterange':
					$range = (array) $row['disabled'];
					$from  = isset( $range[0] ) ? $this->normalize_date( $range[0] ) : '';
					$to    = isset( $range[1] ) ? $this->normalize_date( $range[1] ) : '';
					if ( $from && $to ) {
						$rules[] = array(
							'type'   => 'daterange',
							'from'   => $from,
							'to'     => $to,
							'repeat' => $repeat,
						);
					}
					break;
			}
		}

		return $rules;
	}

	/**
	 * Convert Easy Booking Pro price rows (wceb_prices table) for a product.
	 */
	private function convert_price_rules( $product_id ) {
		global $wpdb;

		$prices_table = $wpdb->prefix . 'wceb_prices';
		if ( ! $this->table_exists( $prices_table ) ) {
			return array();
		}

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$prices_table} WHERE product_id = %d ORDER BY price_index", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$product_id
		) );

		$day_map = array( 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun' );
		$rules   = array();

		foreach ( (array) $rows as $row ) {
			$price = ( isset( $row->sale_price ) && is_numeric( $row->sale_price ) && (float) $row->sale_price > 0 )
				? (float) $row->sale_price
				: (float) $row->price;

			if ( $price < 0 ) {
				continue;
			}

			$repeat = ( isset( $row->recurrent ) && $this->ebp_flag_enabled( $row->recurrent ) ) ? 'yes' : 'no';

			switch ( $row->type ) {
				case 'day':
					$day = absint( $row->date_from );
					if ( isset( $day_map[ $day ] ) ) {
						$rules[] = array(
							'type'  => 'day',
							'day'   => $day_map[ $day ],
							'price' => $price,
						);
					}
					break;

				case 'date':
					$date = $this->normalize_date( $row->date_from );
					if ( $date ) {
						$rules[] = array(
							'type'   => 'date',
							'from'   => $date,
							'repeat' => $repeat,
							'price'  => $price,
						);
					}
					break;

				case 'daterange':
					$from = $this->normalize_date( $row->date_from );
					$to   = $this->normalize_date( $row->date_to );
					if ( $from && $to ) {
						$rules[] = array(
							'type'   => 'daterange',
							'from'   => $from,
							'to'     => $to,
							'repeat' => $repeat,
							'price'  => $price,
						);
					}
					break;
			}
		}

		return $rules;
	}

	private function get_bookable_product_ids( $all_bookable ) {
		if ( $all_bookable ) {
			$query = new WP_Query( array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			) );
			return $query->posts;
		}

		$query = new WP_Query( array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_bookable',
					'value' => 'yes',
				),
			),
		) );

		return $query->posts;
	}

	private function table_exists( $table ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	/**
	 * Easy Booking stores flags as 'on'/'off' or 'yes'/'no' depending on version.
	 */
	private function ebp_flag_enabled( $value ) {
		return in_array( $value, array( 'on', 'yes', '1', 1, true ), true );
	}

	private function normalize_date( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		if ( bookingpro_is_valid_date( $value ) ) {
			return $value;
		}
		$ts = strtotime( $value );
		return $ts ? gmdate( 'Y-m-d', $ts ) : '';
	}
}
