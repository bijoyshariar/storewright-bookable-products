<?php
/**
 * Booking fields on the product page, and booking checks in the cart.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product page and cart.
 */
class SWBOOK_Cart {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_fields' ) );

		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 4 );
		add_filter( 'woocommerce_update_cart_validation', array( $this, 'validate_quantity_change' ), 10, 4 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_item_data' ), 10, 2 );

		add_filter( 'woocommerce_product_supports', array( $this, 'disable_ajax_add_to_cart' ), 10, 3 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( $this, 'loop_button_url' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'loop_button_text' ), 10, 2 );
	}

	/**
	 * Prints the date and slot fields inside the add to cart form.
	 */
	public function render_fields() {
		global $product;

		if ( ! $product instanceof WC_Product || ! SWBOOK_Schedule::is_bookable( $product->get_id() ) ) {
			return;
		}

		$settings = SWBOOK_Schedule::get_settings( $product->get_id() );

		$closed_days = array();
		if ( $settings['days'] ) {
			foreach ( SWBOOK_Schedule::weekdays() as $number => $day ) {
				if ( ! in_array( $day, $settings['days'], true ) ) {
					$closed_days[] = 7 === $number ? 0 : $number;
				}
			}
		}

		$this->enqueue_assets();
		?>
		<div class="swbook-booking" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" data-closed-days="<?php echo esc_attr( wp_json_encode( $closed_days ) ); ?>">
			<p class="swbook-field">
				<label for="swbook-date"><?php esc_html_e( 'Booking date', 'storewright-bookable-products' ); ?></label>
				<input type="date" id="swbook-date" name="swbook_date" min="<?php echo esc_attr( SWBOOK_Schedule::min_date( $settings ) ); ?>" max="<?php echo esc_attr( SWBOOK_Schedule::max_date( $settings ) ); ?>" required>
			</p>
			<div class="swbook-field swbook-slots" hidden>
				<span class="swbook-label" id="swbook-slots-label"><?php esc_html_e( 'Time slot', 'storewright-bookable-products' ); ?></span>
				<div class="swbook-slots-grid" role="group" aria-labelledby="swbook-slots-label"></div>
			</div>
			<p class="swbook-message" role="status" aria-live="polite" hidden></p>
			<input type="hidden" name="swbook_slot" id="swbook-slot" value="">
		</div>
		<?php
	}

	/**
	 * Loads the product page assets. Called only when the booking fields are printed,
	 * so no other page loads them.
	 */
	private function enqueue_assets() {
		if ( wp_script_is( 'swbook-frontend', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style( 'swbook-frontend', SWBOOK_PLUGIN_URL . 'assets/css/swbook-frontend.css', array(), SWBOOK_VERSION );
		wp_enqueue_script( 'swbook-frontend', SWBOOK_PLUGIN_URL . 'assets/js/swbook-frontend.js', array(), SWBOOK_VERSION, true );
		wp_localize_script(
			'swbook-frontend',
			'swbookParams',
			array(
				'restUrl' => esc_url_raw( rest_url( 'swbook/v1/slots' ) ),
				'i18n'    => array(
					'selectDate' => __( 'Please choose a booking date.', 'storewright-bookable-products' ),
					'selectSlot' => __( 'Please choose a time slot.', 'storewright-bookable-products' ),
					'loading'    => __( 'Loading time slots', 'storewright-bookable-products' ),
					'noSlots'    => __( 'No time slots are available on this date.', 'storewright-bookable-products' ),
					'closedDay'  => __( 'Bookings are not taken on that day of the week.', 'storewright-bookable-products' ),
					'error'      => __( 'The time slots could not be loaded. Please try again.', 'storewright-bookable-products' ),
					'full'       => __( 'Fully booked', 'storewright-bookable-products' ),
					/* translators: %d: number of places left in a time slot */
					'left'       => __( '%d left', 'storewright-bookable-products' ),
				),
			)
		);
	}

	/**
	 * Reads one booking field from the add to cart request.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private function posted( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Part of the WooCommerce add to cart request, which has no nonce by design (product pages are cached and shoppers are usually signed out). The value is validated against the product's schedule before use.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Validates the booking and attaches it to the cart item.
	 *
	 * This filter runs for every way of adding to the cart (the product form,
	 * code calling WC()->cart->add_to_cart(), "order again", the Store API),
	 * so the check cannot be skipped. An exception thrown here is caught by WooCommerce,
	 * shown to the customer as an error, and the item is not added.
	 *
	 * @param array $cart_item_data Extra cart item data.
	 * @param int   $product_id     Product ID.
	 * @param int   $variation_id   Variation ID.
	 * @param int   $quantity       Quantity being added.
	 * @return array
	 * @throws Exception When the booking is missing or cannot be made (see refuse()).
	 */
	public function add_cart_item_data( $cart_item_data, $product_id, $variation_id = 0, $quantity = 1 ) {
		if ( ! SWBOOK_Schedule::is_bookable( $product_id ) ) {
			return $cart_item_data;
		}

		$cart_item_data = (array) $cart_item_data;
		$settings       = SWBOOK_Schedule::get_settings( $product_id );

		$date = isset( $cart_item_data['swbook_date'] ) ? (string) $cart_item_data['swbook_date'] : $this->posted( 'swbook_date' );
		$slot = isset( $cart_item_data['swbook_slot'] ) ? (string) $cart_item_data['swbook_slot'] : $this->posted( 'swbook_slot' );

		if ( '' === $date ) {
			$this->refuse(
				$this->is_store_api()
					? __( 'Please choose a booking date on the product page.', 'storewright-bookable-products' )
					: __( 'Please choose a booking date.', 'storewright-bookable-products' )
			);
		}
		if ( '' === $slot && 'fullday' === $settings['duration'] ) {
			$slot = SWBOOK_Schedule::FULL_DAY;
		}
		if ( '' === $slot ) {
			$this->refuse( __( 'Please choose a time slot.', 'storewright-bookable-products' ) );
		}

		$checked = SWBOOK_Schedule::check_slot( $product_id, $date, $slot );
		if ( is_wp_error( $checked ) ) {
			$this->refuse( $checked->get_error_message() );
		}

		$remaining = $this->remaining( $product_id, $date, $slot );
		if ( (int) $quantity > $remaining ) {
			$this->refuse( $this->full_message( $remaining ) );
		}

		$cart_item_data['swbook_date'] = $date;
		$cart_item_data['swbook_slot'] = $checked['slot'];
		$cart_item_data['swbook_end']  = $checked['end'];

		return $cart_item_data;
	}

	/**
	 * Whether the current request is a Store API request (block "Add to cart" buttons and the block cart).
	 *
	 * @return bool
	 */
	private function is_store_api() {
		return method_exists( WC(), 'is_store_api_request' ) && WC()->is_store_api_request();
	}

	/**
	 * Stops the item from being added to the cart.
	 *
	 * Store API requests cannot carry a booking date, so they always end here
	 * and get a 400 response. Other requests get a WooCommerce error notice.
	 *
	 * @param string $message Reason shown to the customer.
	 * @throws Exception Always.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException Always, for Store API requests.
	 */
	private function refuse( $message ) {
		if ( $this->is_store_api() && class_exists( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'swbook_booking_refused', esc_html( $message ), 400 );
		}
		throw new Exception( esc_html( $message ) );
	}

	/**
	 * Checks a quantity change made on the cart page.
	 *
	 * @param bool   $passed        Whether the change is allowed so far.
	 * @param string $cart_item_key Cart item key.
	 * @param array  $values        Cart item.
	 * @param int    $quantity      New quantity.
	 * @return bool
	 */
	public function validate_quantity_change( $passed, $cart_item_key, $values, $quantity ) {
		if ( ! $passed || empty( $values['swbook_date'] ) || empty( $values['swbook_slot'] ) ) {
			return $passed;
		}

		$remaining = $this->remaining( $values['product_id'], $values['swbook_date'], $values['swbook_slot'], $cart_item_key );
		if ( (int) $quantity > $remaining ) {
			wc_add_notice( $this->full_message( $remaining ), 'error' );
			return false;
		}

		return $passed;
	}

	/**
	 * Checks every booking in the cart again. Runs on the cart and checkout
	 * pages, when the order is placed, and in the block cart and checkout.
	 */
	public function check_cart_items() {
		if ( ! WC()->cart ) {
			return;
		}

		$groups = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['swbook_date'] ) || empty( $cart_item['swbook_slot'] ) ) {
				if ( SWBOOK_Schedule::is_bookable( $cart_item['product_id'] ) ) {
					$this->add_error(
						sprintf(
							/* translators: %s: product name */
							__( '"%s" needs a booking date. Please remove it and add it again from the product page.', 'storewright-bookable-products' ),
							$cart_item['data']->get_name()
						)
					);
				}
				continue;
			}

			$key = $cart_item['product_id'] . '|' . $cart_item['swbook_date'] . '|' . $cart_item['swbook_slot'];
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'product_id' => (int) $cart_item['product_id'],
					'date'       => $cart_item['swbook_date'],
					'slot'       => $cart_item['swbook_slot'],
					'name'       => $cart_item['data']->get_name(),
					'quantity'   => 0,
				);
			}
			$groups[ $key ]['quantity'] += (int) $cart_item['quantity'];
		}

		foreach ( $groups as $group ) {
			$checked = SWBOOK_Schedule::check_slot( $group['product_id'], $group['date'], $group['slot'] );
			if ( is_wp_error( $checked ) ) {
				$this->add_error(
					sprintf(
						/* translators: 1: product name, 2: reason */
						__( '"%1$s" can no longer be booked for the time you chose. %2$s Please remove it and book again.', 'storewright-bookable-products' ),
						$group['name'],
						$checked->get_error_message()
					)
				);
				continue;
			}

			$settings  = SWBOOK_Schedule::get_settings( $group['product_id'] );
			$remaining = max( 0, $settings['capacity'] - SWBOOK_Store::taken( $group['product_id'], $group['date'], $group['slot'] ) );
			if ( $remaining < 1 ) {
				$this->add_error(
					sprintf(
						/* translators: 1: product name, 2: booking date, 3: time slot */
						__( '"%1$s" on %2$s (%3$s) is now fully booked. Please remove it and choose another time.', 'storewright-bookable-products' ),
						$group['name'],
						SWBOOK_Schedule::format_date( $group['date'] ),
						SWBOOK_Schedule::format_slot( $group['slot'], $checked['end'] )
					)
				);
			} elseif ( $group['quantity'] > $remaining ) {
				$this->add_error(
					sprintf(
						/* translators: 1: product name, 2: booking date, 3: time slot, 4: number of places left */
						_n(
							'"%1$s" on %2$s (%3$s) has only %4$d place left. Please lower the quantity or choose another time.',
							'"%1$s" on %2$s (%3$s) has only %4$d places left. Please lower the quantity or choose another time.',
							$remaining,
							'storewright-bookable-products'
						),
						$group['name'],
						SWBOOK_Schedule::format_date( $group['date'] ),
						SWBOOK_Schedule::format_slot( $group['slot'], $checked['end'] ),
						$remaining
					)
				);
			}
		}
	}

	/**
	 * Shows the booking under the product name in the cart and checkout.
	 *
	 * @param array $item_data Item data rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function display_item_data( $item_data, $cart_item ) {
		if ( empty( $cart_item['swbook_date'] ) || empty( $cart_item['swbook_slot'] ) ) {
			return $item_data;
		}

		$item_data[] = array(
			'key'   => __( 'Booking date', 'storewright-bookable-products' ),
			'value' => SWBOOK_Schedule::format_date( $cart_item['swbook_date'] ),
		);
		$item_data[] = array(
			'key'   => __( 'Time slot', 'storewright-bookable-products' ),
			'value' => SWBOOK_Schedule::format_slot( $cart_item['swbook_slot'], isset( $cart_item['swbook_end'] ) ? $cart_item['swbook_end'] : '' ),
		);

		return $item_data;
	}

	/**
	 * Stops shop and category pages from adding a bookable product straight to the cart.
	 *
	 * @param bool       $supports Whether the feature is supported.
	 * @param string     $feature  Feature name.
	 * @param WC_Product $product  Product.
	 * @return bool
	 */
	public function disable_ajax_add_to_cart( $supports, $feature, $product ) {
		if ( 'ajax_add_to_cart' === $feature && $supports && SWBOOK_Schedule::is_bookable( $product->get_id() ) ) {
			return false;
		}
		return $supports;
	}

	/**
	 * Points the shop page button of a bookable product at the product page.
	 *
	 * @param string     $url     Button URL.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function loop_button_url( $url, $product ) {
		if ( $product->is_type( 'simple' ) && SWBOOK_Schedule::is_bookable( $product->get_id() ) ) {
			return $product->get_permalink();
		}
		return $url;
	}

	/**
	 * Labels the shop page button of a bookable product.
	 *
	 * @param string     $text    Button text.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function loop_button_text( $text, $product ) {
		if ( $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock() && SWBOOK_Schedule::is_bookable( $product->get_id() ) ) {
			return __( 'Choose a date', 'storewright-bookable-products' );
		}
		return $text;
	}

	/**
	 * Places still free in a slot, after the places already in this customer's cart.
	 *
	 * @param int    $product_id  Product ID.
	 * @param string $date        Date as YYYY-MM-DD.
	 * @param string $slot        Slot ID.
	 * @param string $exclude_key Cart item key to leave out of the count.
	 * @return int
	 */
	private function remaining( $product_id, $date, $slot, $exclude_key = '' ) {
		$settings = SWBOOK_Schedule::get_settings( $product_id );
		$in_cart  = 0;

		if ( WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
				if ( $key === $exclude_key || empty( $cart_item['swbook_date'] ) || empty( $cart_item['swbook_slot'] ) ) {
					continue;
				}
				if ( (int) $cart_item['product_id'] === (int) $product_id && $cart_item['swbook_date'] === $date && $cart_item['swbook_slot'] === $slot ) {
					$in_cart += (int) $cart_item['quantity'];
				}
			}
		}

		return max( 0, $settings['capacity'] - SWBOOK_Store::taken( $product_id, $date, $slot ) - $in_cart );
	}

	/**
	 * Message for a slot that does not have enough places.
	 *
	 * @param int $remaining Places left.
	 * @return string
	 */
	private function full_message( $remaining ) {
		if ( $remaining < 1 ) {
			return __( 'That time slot is fully booked. Please choose another.', 'storewright-bookable-products' );
		}
		return sprintf(
			/* translators: %d: number of places left in the time slot */
			_n(
				'Only %d place is left in that time slot. Please lower the quantity or choose another time.',
				'Only %d places are left in that time slot. Please lower the quantity or choose another time.',
				$remaining,
				'storewright-bookable-products'
			),
			$remaining
		);
	}

	/**
	 * Adds an error notice once.
	 *
	 * @param string $message Message.
	 */
	private function add_error( $message ) {
		if ( ! wc_has_notice( $message, 'error' ) ) {
			wc_add_notice( $message, 'error' );
		}
	}
}
