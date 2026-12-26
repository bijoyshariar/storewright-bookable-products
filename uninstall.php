<?php
/**
 * Removes the plugin's data when the plugin is deleted.
 *
 * Removes the bookings table, the plugin's option and the booking settings
 * saved on products. Booking details saved on past orders are part of those
 * orders and are left in place.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin's data from the current site.
 */
function swbook_uninstall_site() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping the plugin's own table on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'swbook_bookings' ) );

	delete_option( 'swbook_db_version' );

	$swbook_keys = array(
		'_swbook_enabled',
		'_swbook_duration',
		'_swbook_days',
		'_swbook_time_start',
		'_swbook_time_end',
		'_swbook_capacity',
		'_swbook_lead_days',
		'_swbook_max_days',
	);
	foreach ( $swbook_keys as $swbook_key ) {
		delete_post_meta_by_key( $swbook_key );
	}
}

if ( is_multisite() ) {
	$swbook_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $swbook_site_ids as $swbook_site_id ) {
		switch_to_blog( $swbook_site_id );
		swbook_uninstall_site();
		restore_current_blog();
	}
} else {
	swbook_uninstall_site();
}
