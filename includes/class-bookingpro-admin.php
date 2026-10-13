<?php
defined( 'ABSPATH' ) || exit;

class BookingPro_Admin {

	private $per_page = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
	}

	public function add_menu_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Bookings', 'bookingpro' ),
			__( 'Bookings', 'bookingpro' ),
			'manage_woocommerce',
			'bookingpro-bookings',
			array( $this, 'render_bookings_page' )
		);
	}

	public function render_bookings_page() {
		$current_page = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		$status_filter = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';

		$bookings = $this->get_bookings( $current_page, $status_filter );
		$total    = $this->get_bookings_count( $status_filter );
		$pages    = ceil( $total / $this->per_page );
		?>
		<div class="wrap bookingpro-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Bookings', 'bookingpro' ); ?></h1>

			<div class="bookingpro-filters">
				<form method="get">
					<input type="hidden" name="page" value="bookingpro-bookings">
					<select name="status">
						<option value=""><?php esc_html_e( 'All Statuses', 'bookingpro' ); ?></option>
						<option value="wc-pending" <?php selected( $status_filter, 'wc-pending' ); ?>><?php esc_html_e( 'Pending', 'bookingpro' ); ?></option>
						<option value="wc-processing" <?php selected( $status_filter, 'wc-processing' ); ?>><?php esc_html_e( 'Processing', 'bookingpro' ); ?></option>
						<option value="wc-on-hold" <?php selected( $status_filter, 'wc-on-hold' ); ?>><?php esc_html_e( 'On Hold', 'bookingpro' ); ?></option>
						<option value="wc-completed" <?php selected( $status_filter, 'wc-completed' ); ?>><?php esc_html_e( 'Completed', 'bookingpro' ); ?></option>
						<option value="wc-cancelled" <?php selected( $status_filter, 'wc-cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'bookingpro' ); ?></option>
					</select>
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'bookingpro' ); ?></button>
				</form>
			</div>

			<?php if ( empty( $bookings ) ) : ?>
				<div class="bookingpro-empty">
					<p><?php esc_html_e( 'No bookings found.', 'bookingpro' ); ?></p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped bookingpro-table">
					<thead>
						<tr>
							<th class="column-order"><?php esc_html_e( 'Order #', 'bookingpro' ); ?></th>
							<th class="column-product"><?php esc_html_e( 'Product', 'bookingpro' ); ?></th>
							<th class="column-customer"><?php esc_html_e( 'Customer', 'bookingpro' ); ?></th>
							<th class="column-date"><?php esc_html_e( 'Booking Date', 'bookingpro' ); ?></th>
							<th class="column-time"><?php esc_html_e( 'Time Slot', 'bookingpro' ); ?></th>
							<th class="column-status"><?php esc_html_e( 'Status', 'bookingpro' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bookings as $booking ) : ?>
							<tr>
								<td class="column-order">
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $booking['order_id'] . '&action=edit' ) ); ?>">
										#<?php echo esc_html( $booking['order_id'] ); ?>
									</a>
								</td>
								<td class="column-product">
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $booking['product_id'] . '&action=edit' ) ); ?>">
										<?php echo esc_html( $booking['product_name'] ); ?>
									</a>
								</td>
								<td class="column-customer"><?php echo esc_html( $booking['customer'] ); ?></td>
								<td class="column-date">
									<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $booking['date'] ) ) ); ?>
								</td>
								<td class="column-time">
									<?php
									if ( 'full-day' === $booking['time'] ) {
										esc_html_e( 'Full Day', 'bookingpro' );
									} else {
										echo esc_html( $booking['time'] );
									}
									?>
								</td>
								<td class="column-status">
									<span class="bookingpro-status bookingpro-status--<?php echo esc_attr( str_replace( 'wc-', '', $booking['status'] ) ); ?>">
										<?php echo esc_html( wc_get_order_status_name( $booking['status'] ) ); ?>
									</span>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav bottom">
						<div class="tablenav-pages">
							<?php
							$base_url = admin_url( 'admin.php?page=bookingpro-bookings' );
							if ( $status_filter ) {
								$base_url = add_query_arg( 'status', $status_filter, $base_url );
							}

							echo wp_kses_post( paginate_links( array(
								'base'      => add_query_arg( 'paged', '%#%', $base_url ),
								'format'    => '',
								'current'   => $current_page,
								'total'     => $pages,
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
							) ) );
							?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function get_bookings( $page = 1, $status = '' ) {
		global $wpdb;

		$offset     = ( $page - 1 ) * $this->per_page;
		$orders_sql = bookingpro_orders_sql_parts();

		$status_clause = '';
		$params = array();

		if ( $status ) {
			$status_clause = "AND {$orders_sql['status_column']} = %s";
			$params[] = $status;
		} else {
			$status_clause = "AND {$orders_sql['status_column']} IN ('wc-pending','wc-processing','wc-on-hold','wc-completed','wc-cancelled')";
		}

		$params[] = $this->per_page;
		$params[] = $offset;

		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT oi.order_item_id, oi.order_id, oi.order_item_name,
				oim_date.meta_value AS booking_date,
				oim_time.meta_value AS booking_time,
				oim_product.meta_value AS product_id,
				{$orders_sql['status_column']} AS order_status
			FROM {$wpdb->prefix}woocommerce_order_items AS oi
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_date
				ON oi.order_item_id = oim_date.order_item_id AND oim_date.meta_key = '_bookingpro_date'
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_time
				ON oi.order_item_id = oim_time.order_item_id AND oim_time.meta_key = '_bookingpro_time'
			LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_product
				ON oi.order_item_id = oim_product.order_item_id AND oim_product.meta_key = '_product_id'
			{$orders_sql['join']}
			WHERE oi.order_item_type = 'line_item'
				{$status_clause}
			ORDER BY oim_date.meta_value DESC, oim_time.meta_value ASC
			LIMIT %d OFFSET %d",
			$params
		) );

		$bookings = array();
		foreach ( $results as $row ) {
			$order    = wc_get_order( $row->order_id );
			$customer = '';
			if ( $order ) {
				$customer = $order->get_formatted_billing_full_name();
				if ( empty( trim( $customer ) ) ) {
					$customer = $order->get_billing_email();
				}
			}

			$bookings[] = array(
				'order_id'     => $row->order_id,
				'product_id'   => $row->product_id,
				'product_name' => $row->order_item_name,
				'customer'     => $customer,
				'date'         => $row->booking_date,
				'time'         => $row->booking_time,
				'status'       => $row->order_status,
			);
		}

		return $bookings;
	}

	private function get_bookings_count( $status = '' ) {
		global $wpdb;

		$orders_sql = bookingpro_orders_sql_parts();

		$status_clause = '';
		$params = array();

		if ( $status ) {
			$status_clause = "AND {$orders_sql['status_column']} = %s";
			$params[] = $status;
		} else {
			$status_clause = "AND {$orders_sql['status_column']} IN ('wc-pending','wc-processing','wc-on-hold','wc-completed','wc-cancelled')";
		}

		$query = "SELECT COUNT(DISTINCT oi.order_item_id)
			FROM {$wpdb->prefix}woocommerce_order_items AS oi
			INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_date
				ON oi.order_item_id = oim_date.order_item_id AND oim_date.meta_key = '_bookingpro_date'
			{$orders_sql['join']}
			WHERE oi.order_item_type = 'line_item'
				{$status_clause}";

		if ( ! empty( $params ) ) {
			return (int) $wpdb->get_var( $wpdb->prepare( $query, $params ) );
		}

		return (int) $wpdb->get_var( $query );
	}
}
