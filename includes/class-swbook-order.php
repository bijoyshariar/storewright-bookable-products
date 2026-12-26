<?php
/**
 * Saves bookings on orders and keeps the places held by each order in step with its status.
 *
 * Orders are read and written through the WooCommerce order API only, so this
 * works the same with High-Performance Order Storage and with legacy storage.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orders.
 */
class SWBOOK_Order {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_line_item_meta' ), 10, 3 );

		// Take the places when the order is placed. Refuses the order if the slot filled up meanwhile.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'claim_on_checkout' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'claim_on_block_checkout' ) );

		// Keep the places in step with what happens to the order afterwards.
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 4 );
		add_action( 'woocommerce_saved_order_items', array( $this, 'on_order_changed' ) );
		add_action( 'woocommerce_untrash_order', array( $this, 'on_order_changed' ) );
		add_action( 'untrashed_post', array( $this, 'on_post_changed' ) );
		add_action( 'woocommerce_before_delete_order_item', array( $this, 'on_item_deleted' ) );
		add_action( 'woocommerce_before_trash_order', array( $this, 'on_order_removed' ) );
		add_action( 'woocommerce_before_delete_order', array( $this, 'on_order_removed' ) );
		add_action( 'wp_trash_post', array( $this, 'on_post_removed' ) );
		add_action( 'before_delete_post', array( $this, 'on_post_removed' ) );

		// Show the booking wherever the order's items are shown.
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'show_to_customer' ), 10, 2 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'display_meta_key' ), 10, 2 );
		add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'display_meta_value' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_meta' ) );
	}

	/**
	 * Order statuses in which an order holds its places.
	 *
	 * @return string[] Status names without the "wc-" prefix.
	 */
	public static function holding_statuses() {
		/**
		 * Filters the order statuses in which an order holds its booked places.
		 *
		 * @param string[] $statuses Status names without the "wc-" prefix.
		 */
		return (array) apply_filters( 'swbook_holding_statuses', array( 'pending', 'on-hold', 'processing', 'completed' ) );
	}

	/**
	 * Copies the booking from the cart item to the order line item.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item.
	 */
	public function add_line_item_meta( $item, $cart_item_key, $values ) {
		if ( empty( $values['swbook_date'] ) || empty( $values['swbook_slot'] ) ) {
			return;
		}

		$item->update_meta_data( '_swbook_date', sanitize_text_field( $values['swbook_date'] ) );
		$item->update_meta_data( '_swbook_slot', sanitize_text_field( $values['swbook_slot'] ) );
		if ( ! empty( $values['swbook_end'] ) ) {
			$item->update_meta_data( '_swbook_end', sanitize_text_field( $values['swbook_end'] ) );
		}
	}

	/**
	 * Takes the places for an order placed through the classic checkout.
	 *
	 * @param int      $order_id    Order ID.
	 * @param array    $posted_data Checkout fields.
	 * @param WC_Order $order       Order.
	 * @throws Exception When a slot filled up before the order was placed.
	 */
	public function claim_on_checkout( $order_id, $posted_data, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		$result = $this->sync_order( $order, true );
		if ( is_wp_error( $result ) ) {
			if ( $order->has_status( 'pending' ) ) {
				$order->update_status( 'cancelled', __( 'Cancelled automatically: a booked time slot filled up before this order was placed.', 'storewright-bookable-products' ) );
			}
			throw new Exception( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Takes the places for an order placed through the block checkout.
	 *
	 * @param WC_Order $order Order.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a slot filled up before the order was placed.
	 */
	public function claim_on_block_checkout( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$result = $this->sync_order( $order, true );
		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'swbook_slot_full', esc_html( $result->get_error_message() ), 409 );
		}
	}

	/**
	 * Makes the places held by an order match its line items and status.
	 *
	 * Safe to call any number of times.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $strict True at checkout: places are taken only if the slot has room,
	 *                         and the whole order is refused when it has not. False afterwards:
	 *                         an order that already exists keeps its booking even if that puts
	 *                         the slot over capacity, and a note is added to the order.
	 * @return true|WP_Error
	 */
	public function sync_order( $order, $strict = false ) {
		$order_id = $order->get_id();
		$holds    = $strict || in_array( $order->get_status(), self::holding_statuses(), true );

		if ( ! $holds ) {
			SWBOOK_Store::release_order( $order_id );
			return true;
		}

		$seen = array();

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$date = (string) $item->get_meta( '_swbook_date' );
			$slot = (string) $item->get_meta( '_swbook_slot' );
			if ( '' === $date || '' === $slot || ! SWBOOK_Schedule::parse_date( $date ) ) {
				continue;
			}

			$seen[] = (int) $item_id;
			$need   = max( 0, (int) $item->get_quantity() );
			$have   = SWBOOK_Store::held_by_item( $item_id );

			if ( $have > $need ) {
				SWBOOK_Store::release_item( $item_id, $have - $need );
				if ( 0 === $need ) {
					SWBOOK_Store::release_item( $item_id );
				}
				continue;
			}
			if ( $have === $need ) {
				continue;
			}

			$product_id = (int) $item->get_product_id();
			$settings   = SWBOOK_Schedule::get_settings( $product_id );
			$claimed    = SWBOOK_Store::claim( $product_id, $date, $slot, $settings['capacity'], $need - $have, $order_id, $item_id, ! $strict );

			if ( false === $claimed ) {
				if ( $strict ) {
					SWBOOK_Store::release_order( $order_id );
					return new WP_Error(
						'swbook_slot_full',
						sprintf(
							/* translators: 1: product name, 2: booking date, 3: time slot */
							__( 'Sorry, %1$s on %2$s (%3$s) has just been booked by someone else and no longer has enough places. Please choose another time.', 'storewright-bookable-products' ),
							$item->get_name(),
							SWBOOK_Schedule::format_date( $date ),
							SWBOOK_Schedule::format_slot( $slot, (string) $item->get_meta( '_swbook_end' ) )
						)
					);
				}
				continue;
			}

			if ( $claimed['over'] > 0 ) {
				$order->add_order_note(
					sprintf(
						/* translators: 1: product name, 2: booking date, 3: time slot, 4: number of places */
						_n(
							'Booking warning: "%1$s" on %2$s (%3$s) was already full when this order became active again. It now holds %4$d place more than the slot allows.',
							'Booking warning: "%1$s" on %2$s (%3$s) was already full when this order became active again. It now holds %4$d places more than the slot allows.',
							$claimed['over'],
							'storewright-bookable-products'
						),
						$item->get_name(),
						SWBOOK_Schedule::format_date( $date ),
						SWBOOK_Schedule::format_slot( $slot, (string) $item->get_meta( '_swbook_end' ) ),
						$claimed['over']
					)
				);
			}
		}

		// Free places of line items that are no longer on the order.
		foreach ( array_diff( SWBOOK_Store::items_of_order( $order_id ), $seen ) as $gone_item_id ) {
			SWBOOK_Store::release_item( $gone_item_id );
		}

		return true;
	}

	/**
	 * Frees or takes places when the order status changes.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ) {
		// The block checkout moves its draft order to "pending" just before it fires
		// woocommerce_store_api_checkout_order_processed. The places are taken there,
		// with the capacity check, so nothing must be taken here first.
		if ( 'checkout-draft' === $from || 'checkout-draft' === $to ) {
			return;
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order ) {
			$this->sync_order( $order );
		}
	}

	/**
	 * Syncs after an order was edited in the admin or restored from the trash.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_order_changed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && ! $order instanceof WC_Order_Refund && 'checkout-draft' !== $order->get_status() ) {
			$this->sync_order( $order );
		}
	}

	/**
	 * Syncs after a post was restored from the trash, when that post is an order (legacy order storage).
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_post_changed( $post_id ) {
		if ( 'shop_order' === get_post_type( $post_id ) ) {
			$this->on_order_changed( $post_id );
		}
	}

	/**
	 * Frees the places of a line item that is being deleted.
	 *
	 * @param int $item_id Order item ID.
	 */
	public function on_item_deleted( $item_id ) {
		SWBOOK_Store::release_item( (int) $item_id );
	}

	/**
	 * Frees the places of an order that is being trashed or deleted.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_order_removed( $order_id ) {
		SWBOOK_Store::release_order( (int) $order_id );
	}

	/**
	 * Frees the places when a post is trashed or deleted and that post is an order (legacy order storage).
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_post_removed( $post_id ) {
		if ( 'shop_order' === get_post_type( $post_id ) ) {
			SWBOOK_Store::release_order( (int) $post_id );
		}
	}

	/**
	 * Adds the booking to the item details customers see: the order received
	 * page, the account area and order emails.
	 *
	 * The booking is saved under keys that start with an underscore, which
	 * WooCommerce hides from customers. Where they were hidden, this puts
	 * them back with a readable label and value. In the admin order screen
	 * they are already listed, and the two filters below format them.
	 *
	 * @param array         $formatted_meta Formatted meta, keyed by meta ID.
	 * @param WC_Order_Item $item           Order item.
	 * @return array
	 */
	public function show_to_customer( $formatted_meta, $item ) {
		$labels = array(
			'_swbook_date' => __( 'Booking date', 'storewright-bookable-products' ),
			'_swbook_slot' => __( 'Time slot', 'storewright-bookable-products' ),
		);

		foreach ( $formatted_meta as $meta ) {
			if ( isset( $meta->key, $labels[ $meta->key ] ) ) {
				return $formatted_meta;
			}
		}

		foreach ( $item->get_meta_data() as $meta ) {
			if ( ! isset( $labels[ $meta->key ] ) || ! is_scalar( $meta->value ) || '' === (string) $meta->value ) {
				continue;
			}

			$formatted_meta[ $meta->id ] = (object) array(
				'key'           => $meta->key,
				'value'         => $meta->value,
				'display_key'   => $labels[ $meta->key ],
				'display_value' => esc_html( $this->format_value( $meta->key, (string) $meta->value, $item ) ),
			);
		}

		return $formatted_meta;
	}

	/**
	 * Readable label for the booking meta in the admin order screen.
	 *
	 * @param string $display_key Label.
	 * @param object $meta        Meta.
	 * @return string
	 */
	public function display_meta_key( $display_key, $meta ) {
		if ( '_swbook_date' === $meta->key ) {
			return __( 'Booking date', 'storewright-bookable-products' );
		}
		if ( '_swbook_slot' === $meta->key ) {
			return __( 'Time slot', 'storewright-bookable-products' );
		}
		return $display_key;
	}

	/**
	 * Readable value for the booking meta in the admin order screen.
	 *
	 * @param string        $display_value Value.
	 * @param object        $meta          Meta.
	 * @param WC_Order_Item $item          Order item.
	 * @return string
	 */
	public function display_meta_value( $display_value, $meta, $item ) {
		if ( in_array( $meta->key, array( '_swbook_date', '_swbook_slot' ), true ) && is_scalar( $meta->value ) ) {
			return esc_html( $this->format_value( $meta->key, (string) $meta->value, $item ) );
		}
		return $display_value;
	}

	/**
	 * Hides the slot end time, which is only used to build the slot label.
	 *
	 * @param string[] $keys Hidden meta keys.
	 * @return string[]
	 */
	public function hide_meta( $keys ) {
		$keys[] = '_swbook_end';
		return $keys;
	}

	/**
	 * Formats a saved booking value for display.
	 *
	 * @param string        $key   Meta key.
	 * @param string        $value Saved value.
	 * @param WC_Order_Item $item  Order item.
	 * @return string
	 */
	private function format_value( $key, $value, $item ) {
		if ( '_swbook_date' === $key ) {
			return SWBOOK_Schedule::format_date( $value );
		}
		return SWBOOK_Schedule::format_slot( $value, (string) $item->get_meta( '_swbook_end' ) );
	}
}
