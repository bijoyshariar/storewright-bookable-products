<?php
/**
 * Creates and upgrades the bookings table.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database setup.
 */
class SWBOOK_Install {

	/**
	 * Name of the bookings table for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'swbook_bookings';
	}

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		self::create_table();
	}

	/**
	 * Creates the table if this site does not have the current version yet.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'swbook_db_version' ) !== SWBOOK_DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Creates or updates the bookings table.
	 *
	 * One row is one place in one slot. The unique key on product, date, slot
	 * and seat is what stops two orders from taking the same place.
	 */
	public static function create_table() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  booking_date date NOT NULL,
  booking_slot varchar(8) NOT NULL,
  seat smallint(5) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slot_seat (product_id,booking_date,booking_slot,seat),
  KEY order_id (order_id),
  KEY order_item_id (order_item_id),
  KEY booking_date (booking_date)
) {$collate};"
		);

		update_option( 'swbook_db_version', SWBOOK_DB_VERSION, false );
	}
}
