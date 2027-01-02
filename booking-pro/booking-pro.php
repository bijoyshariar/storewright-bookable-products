<?php
/**
 * Plugin Name:       Booking Pro
 * Description:       Adds booking functionality to standard WooCommerce products.
 * Version:           1.0.0
 * Author:            Shariar Bijoy
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       booking-pro
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   8.5
 *
 * @package BookingPro
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'Booking_Pro_Plugin' ) ) {
    require_once plugin_dir_path( __FILE__ ) . 'includes/class-booking-pro-plugin.php';
}

\Booking_Pro\Plugin::get_instance();
