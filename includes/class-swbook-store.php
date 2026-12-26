<?php
/**
 * Reads and writes the bookings table.
 *
 * One row is one place in one slot, held by one order line item.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table. Counts must be read live so that a full slot is never offered from a stale cache.

/**
 * Bookings table access.
 */
class SWBOOK_Store {

	/**
	 * Number of places taken in each slot of a date.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $date       Date as YYYY-MM-DD.
	 * @return int[] Places taken, keyed by slot ID.
	 */
	public static function taken_by_slot( $product_id, $date ) {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT booking_slot, COUNT(*) AS taken FROM %i WHERE product_id = %d AND booking_date = %s GROUP BY booking_slot',
				SWBOOK_Install::table(),
				$product_id,
				$date
			)
		);

		$taken = array();
		foreach ( (array) $rows as $row ) {
			$taken[ $row->booking_slot ] = (int) $row->taken;
		}
		return $taken;
	}

	/**
	 * Number of places taken in one slot.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $date       Date as YYYY-MM-DD.
	 * @param string $slot       Slot ID.
	 * @return int
	 */
	public static function taken( $product_id, $date, $slot ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE product_id = %d AND booking_date = %s AND booking_slot = %s',
				SWBOOK_Install::table(),
				$product_id,
				$date,
				$slot
			)
		);
	}

	/**
	 * Number of places an order line item holds.
	 *
	 * @param int $order_item_id Order item ID.
	 * @return int
	 */
	public static function held_by_item( $order_item_id ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE order_item_id = %d',
				SWBOOK_Install::table(),
				$order_item_id
			)
		);
	}

	/**
	 * Takes places in a slot for an order line item.
	 *
	 * Each place is a seat number from 1 to the capacity. The table has a
	 * unique key on product, date, slot and seat, so when two checkouts ask
	 * for the last seat at the same moment the database lets only one insert
	 * through. The other one finds no free seat and is refused.
	 *
	 * @param int    $product_id    Product ID.
	 * @param string $date          Date as YYYY-MM-DD.
	 * @param string $slot          Slot ID.
	 * @param int    $capacity      Places the slot has.
	 * @param int    $quantity      Places wanted.
	 * @param int    $order_id      Order ID.
	 * @param int    $order_item_id Order item ID.
	 * @param bool   $force         Take places above the capacity when the slot is full.
	 *                              Used only for orders that are already paid or restored.
	 * @return array|false False when the slot does not have enough places (nothing is kept).
	 *                     Otherwise an array with "claimed" and "over" (places above capacity).
	 */
	public static function claim( $product_id, $date, $slot, $capacity, $quantity, $order_id, $order_item_id, $force = false ) {
		global $wpdb;

		$table    = SWBOOK_Install::table();
		$capacity = max( 1, (int) $capacity );
		$quantity = (int) $quantity;
		$ids      = array();
		$over     = 0;
		$tries    = $quantity + $capacity + 20;

		while ( count( $ids ) < $quantity && $tries-- > 0 ) {
			$used = array_map(
				'intval',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						'SELECT seat FROM %i WHERE product_id = %d AND booking_date = %s AND booking_slot = %s',
						$table,
						$product_id,
						$date,
						$slot
					)
				)
			);

			$free    = array_diff( range( 1, $capacity ), $used );
			$is_over = false;
			if ( $free ) {
				$seat = min( $free );
			} elseif ( $force ) {
				$seat    = max( $capacity, $used ? max( $used ) : 0 ) + 1;
				$is_over = true;
			} else {
				break;
			}

			$inserted = $wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (product_id, booking_date, booking_slot, seat, order_id, order_item_id, created_at) VALUES (%d, %s, %s, %d, %d, %d, %s)',
					$table,
					$product_id,
					$date,
					$slot,
					$seat,
					$order_id,
					$order_item_id,
					current_time( 'mysql', true )
				)
			);

			if ( false === $inserted ) {
				break;
			}
			if ( 1 === (int) $inserted ) {
				$ids[] = (int) $wpdb->insert_id;
				if ( $is_over ) {
					++$over;
				}
			}
			// Zero rows means another order took that seat first. Read again and try the next one.
		}

		if ( count( $ids ) < $quantity ) {
			foreach ( $ids as $id ) {
				$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
			}
			return false;
		}

		return array(
			'claimed' => count( $ids ),
			'over'    => $over,
		);
	}

	/**
	 * Frees places held by an order line item.
	 *
	 * @param int $order_item_id Order item ID.
	 * @param int $limit         How many places to free. Zero frees all of them.
	 */
	public static function release_item( $order_item_id, $limit = 0 ) {
		global $wpdb;

		if ( $limit > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE order_item_id = %d ORDER BY seat DESC LIMIT %d',
					SWBOOK_Install::table(),
					$order_item_id,
					$limit
				)
			);
			return;
		}

		$wpdb->delete( SWBOOK_Install::table(), array( 'order_item_id' => $order_item_id ), array( '%d' ) );
	}

	/**
	 * Frees every place held by an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function release_order( $order_id ) {
		global $wpdb;

		$wpdb->delete( SWBOOK_Install::table(), array( 'order_id' => $order_id ), array( '%d' ) );
	}

	/**
	 * Order item IDs that hold places for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return int[]
	 */
	public static function items_of_order( $order_id ) {
		global $wpdb;

		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT order_item_id FROM %i WHERE order_id = %d',
					SWBOOK_Install::table(),
					$order_id
				)
			)
		);
	}

	/**
	 * Bookings for the admin list, one entry per order line item.
	 *
	 * @param string $view     "upcoming", "past" or "all".
	 * @param string $today    Today's date in the site timezone, as YYYY-MM-DD.
	 * @param int    $per_page Rows per page.
	 * @param int    $offset   Rows to skip.
	 * @return object[]
	 */
	public static function list_bookings( $view, $today, $per_page, $offset ) {
		global $wpdb;

		$table = SWBOOK_Install::table();

		if ( 'past' === $view ) {
			return (array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT order_item_id, MIN(order_id) AS order_id, MIN(product_id) AS product_id, MIN(booking_date) AS booking_date, MIN(booking_slot) AS booking_slot, COUNT(*) AS places
					FROM %i WHERE booking_date < %s
					GROUP BY order_item_id ORDER BY booking_date DESC, booking_slot ASC, order_item_id ASC LIMIT %d OFFSET %d',
					$table,
					$today,
					$per_page,
					$offset
				)
			);
		}

		if ( 'all' === $view ) {
			return (array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT order_item_id, MIN(order_id) AS order_id, MIN(product_id) AS product_id, MIN(booking_date) AS booking_date, MIN(booking_slot) AS booking_slot, COUNT(*) AS places
					FROM %i
					GROUP BY order_item_id ORDER BY booking_date DESC, booking_slot ASC, order_item_id ASC LIMIT %d OFFSET %d',
					$table,
					$per_page,
					$offset
				)
			);
		}

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT order_item_id, MIN(order_id) AS order_id, MIN(product_id) AS product_id, MIN(booking_date) AS booking_date, MIN(booking_slot) AS booking_slot, COUNT(*) AS places
				FROM %i WHERE booking_date >= %s
				GROUP BY order_item_id ORDER BY booking_date ASC, booking_slot ASC, order_item_id ASC LIMIT %d OFFSET %d',
				$table,
				$today,
				$per_page,
				$offset
			)
		);
	}

	/**
	 * Number of bookings (order line items) in a view.
	 *
	 * @param string $view  "upcoming", "past" or "all".
	 * @param string $today Today's date in the site timezone, as YYYY-MM-DD.
	 * @return int
	 */
	public static function count_bookings( $view, $today ) {
		global $wpdb;

		$table = SWBOOK_Install::table();

		if ( 'past' === $view ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT order_item_id) FROM %i WHERE booking_date < %s', $table, $today ) );
		}
		if ( 'all' === $view ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT order_item_id) FROM %i', $table ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT order_item_id) FROM %i WHERE booking_date >= %s', $table, $today ) );
	}
}
