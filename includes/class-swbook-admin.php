<?php
/**
 * The Bookings screen under the WooCommerce menu.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bookings list.
 */
class SWBOOK_Admin {

	const PER_PAGE = 20;

	/**
	 * Hook suffix of the Bookings screen.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the Bookings screen.
	 */
	public function add_menu() {
		$this->hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Bookings', 'storewright-bookable-products' ),
			__( 'Bookings', 'storewright-bookable-products' ),
			'manage_woocommerce',
			'swbook-bookings',
			array( $this, 'render' )
		);
	}

	/**
	 * Loads the stylesheet on the Bookings screen.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		if ( $this->hook && $hook === $this->hook ) {
			wp_enqueue_style( 'swbook-admin', SWBOOK_PLUGIN_URL . 'assets/css/swbook-admin.css', array(), SWBOOK_VERSION );
		}
	}

	/**
	 * Prints the Bookings screen.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to view bookings.', 'storewright-bookable-products' ), 403 );
		}

		$views = array(
			'upcoming' => __( 'Upcoming', 'storewright-bookable-products' ),
			'past'     => __( 'Past', 'storewright-bookable-products' ),
			'all'      => __( 'All', 'storewright-bookable-products' ),
		);

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters, checked against fixed values. Access is limited by the capability check above.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'upcoming';
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! isset( $views[ $view ] ) ) {
			$view = 'upcoming';
		}

		$today    = SWBOOK_Schedule::now()->format( 'Y-m-d' );
		$total    = SWBOOK_Store::count_bookings( $view, $today );
		$pages    = (int) ceil( $total / self::PER_PAGE );
		$bookings = SWBOOK_Store::list_bookings( $view, $today, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$base_url = admin_url( 'admin.php?page=swbook-bookings' );
		?>
		<div class="wrap swbook-admin">
			<h1><?php esc_html_e( 'Bookings', 'storewright-bookable-products' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Places currently held by orders. A booking leaves this list when its order is cancelled, refunded, failed or deleted.', 'storewright-bookable-products' ); ?></p>

			<ul class="subsubsub">
				<?php
				$position = 0;
				foreach ( $views as $key => $label ) :
					++$position;
					?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'view', $key, $base_url ) ); ?>" class="<?php echo $key === $view ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo $position < count( $views ) ? ' |' : ''; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<table class="wp-list-table widefat fixed striped swbook-table">
				<thead>
					<tr>
						<th scope="col" class="swbook-col-date"><?php esc_html_e( 'Booking date', 'storewright-bookable-products' ); ?></th>
						<th scope="col" class="swbook-col-slot"><?php esc_html_e( 'Time slot', 'storewright-bookable-products' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Product', 'storewright-bookable-products' ); ?></th>
						<th scope="col" class="swbook-col-places"><?php esc_html_e( 'Places', 'storewright-bookable-products' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Customer', 'storewright-bookable-products' ); ?></th>
						<th scope="col" class="swbook-col-order"><?php esc_html_e( 'Order', 'storewright-bookable-products' ); ?></th>
						<th scope="col" class="swbook-col-status"><?php esc_html_e( 'Order status', 'storewright-bookable-products' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $bookings ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No bookings found.', 'storewright-bookable-products' ); ?></td></tr>
					<?php endif; ?>
					<?php
					foreach ( $bookings as $booking ) :
						$order    = wc_get_order( (int) $booking->order_id );
						$item     = $order ? $order->get_item( (int) $booking->order_item_id ) : false;
						$customer = '';
						if ( $order ) {
							$customer = trim( $order->get_formatted_billing_full_name() );
							if ( '' === $customer ) {
								$customer = $order->get_billing_email();
							}
						}
						$product_name = $item ? $item->get_name() : get_the_title( (int) $booking->product_id );
						$product_link = get_edit_post_link( (int) $booking->product_id );
						?>
						<tr>
							<td><?php echo esc_html( SWBOOK_Schedule::format_date( $booking->booking_date ) ); ?></td>
							<td><?php echo esc_html( SWBOOK_Schedule::format_slot( $booking->booking_slot, $item ? (string) $item->get_meta( '_swbook_end' ) : '' ) ); ?></td>
							<td>
								<?php if ( $product_link ) : ?>
									<a href="<?php echo esc_url( $product_link ); ?>"><?php echo esc_html( $product_name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $product_name ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( number_format_i18n( (int) $booking->places ) ); ?></td>
							<td><?php echo esc_html( $customer ); ?></td>
							<td>
								<?php if ( $order ) : ?>
									<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $order->get_order_number() ); ?></a>
								<?php else : ?>
									<?php echo esc_html( '#' . (int) $booking->order_id ); ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $order ) : ?>
									<mark class="order-status <?php echo esc_attr( sanitize_html_class( 'status-' . $order->get_status() ) ); ?>"><span><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span></mark>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										array(
											'view'  => $view,
											'paged' => '%#%',
										),
										$base_url
									),
									'format'    => '',
									'current'   => $page,
									'total'     => $pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
