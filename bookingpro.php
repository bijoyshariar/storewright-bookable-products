<?php
/**
 * Plugin Name: BookingPro
 * Plugin URI: https://github.com/bijoyshariar/bookingpro
 * Description: Turn WooCommerce products into bookable products with date and time slot selection.
 * Version: 1.1.0
 * Author: Shariar AL-Amin Bijoy
 * Author URI: https://github.com/bijoyshariar
 * License: GPLv3
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: bookingpro
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 */

defined( 'ABSPATH' ) || exit;

define( 'BOOKINGPRO_VERSION', '1.1.0' );
define( 'BOOKINGPRO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOOKINGPRO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BOOKINGPRO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

function bookingpro_check_woocommerce() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'bookingpro_woocommerce_missing_notice' );
		return false;
	}
	return true;
}

function bookingpro_woocommerce_missing_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			printf(
				/* translators: %s: WooCommerce plugin name */
				esc_html__( '%s requires WooCommerce to be installed and active.', 'bookingpro' ),
				'<strong>BookingPro</strong>'
			);
			?>
		</p>
	</div>
	<?php
}

function bookingpro_init() {
	if ( ! bookingpro_check_woocommerce() ) {
		return;
	}

	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/bookingpro-functions.php';
	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/class-bookingpro-product.php';
	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/class-bookingpro-availability.php';
	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/class-bookingpro-frontend.php';
	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/class-bookingpro-admin.php';
	require_once BOOKINGPRO_PLUGIN_DIR . 'includes/class-bookingpro-migrator.php';

	new BookingPro_Product();
	new BookingPro_Availability();
	new BookingPro_Frontend();
	new BookingPro_Admin();
	new BookingPro_Migrator();
}
add_action( 'plugins_loaded', 'bookingpro_init' );

function bookingpro_activate() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		deactivate_plugins( BOOKINGPRO_PLUGIN_BASENAME );
		wp_die(
			esc_html__( 'BookingPro requires WooCommerce to be installed and active.', 'bookingpro' ),
			'Plugin Activation Error',
			array( 'back_link' => true )
		);
	}

	update_option( 'bookingpro_version', BOOKINGPRO_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'bookingpro_activate' );

function bookingpro_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'bookingpro_deactivate' );

function bookingpro_enqueue_frontend_assets() {
	if ( ! is_product() ) {
		return;
	}

	global $post;
	if ( 'yes' !== get_post_meta( $post->ID, '_bookingpro_enabled', true ) ) {
		return;
	}

	wp_enqueue_style(
		'bookingpro-frontend',
		BOOKINGPRO_PLUGIN_URL . 'assets/css/bookingpro-frontend.css',
		array(),
		BOOKINGPRO_VERSION
	);

	wp_enqueue_script(
		'bookingpro-frontend',
		BOOKINGPRO_PLUGIN_URL . 'assets/js/bookingpro-frontend.js',
		array(),
		BOOKINGPRO_VERSION,
		true
	);

	wp_localize_script( 'bookingpro-frontend', 'bookingpro_params', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'bookingpro_frontend' ),
		'i18n'     => array(
			'select_date'      => __( 'Please select a date.', 'bookingpro' ),
			'select_time'      => __( 'Please select a time slot.', 'bookingpro' ),
			'loading'          => __( 'Loading available slots...', 'bookingpro' ),
			'no_slots'         => __( 'No available time slots for this date.', 'bookingpro' ),
			'error'            => __( 'Error loading time slots. Please try again.', 'bookingpro' ),
			'fully_booked'     => __( 'Fully booked', 'bookingpro' ),
			'date_available'   => __( 'This date is available.', 'bookingpro' ),
			'date_unavailable' => __( 'This date is not available. Please choose another.', 'bookingpro' ),
			'remaining'        => __( '%d remaining', 'bookingpro' ),
		),
	) );
}
add_action( 'wp_enqueue_scripts', 'bookingpro_enqueue_frontend_assets' );

function bookingpro_enqueue_admin_assets( $hook ) {
	$screen = get_current_screen();

	$load_on = array( 'post.php', 'post-new.php' );
	$page    = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	$is_bookingpro_page = in_array( $page, array( 'bookingpro-bookings', 'bookingpro-import' ), true );

	if ( ! in_array( $hook, $load_on, true ) && ! $is_bookingpro_page ) {
		return;
	}

	wp_enqueue_style(
		'bookingpro-admin',
		BOOKINGPRO_PLUGIN_URL . 'assets/css/bookingpro-admin.css',
		array(),
		BOOKINGPRO_VERSION
	);

	wp_enqueue_script(
		'bookingpro-admin',
		BOOKINGPRO_PLUGIN_URL . 'assets/js/bookingpro-admin.js',
		array( 'jquery' ),
		BOOKINGPRO_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'bookingpro_enqueue_admin_assets' );
