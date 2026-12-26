<?php
/**
 * Plugin Name:       Storewright Bookable Products
 * Description:       Turn WooCommerce products into bookable products with date and time slot selection, and a limit on places per slot.
 * Version:           1.0.0
 * Author:            Shariar Bijoy
 * Author URI:        https://www.shariarbijoy.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       storewright-bookable-products
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.4
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWBOOK_VERSION', '1.0.0' );
define( 'SWBOOK_DB_VERSION', '1' );
define( 'SWBOOK_PLUGIN_FILE', __FILE__ );
define( 'SWBOOK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWBOOK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-install.php';

register_activation_hook( __FILE__, array( 'SWBOOK_Install', 'activate' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SWBOOK_PLUGIN_FILE );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SWBOOK_PLUGIN_FILE );
		}
	}
);

/**
 * Loads the plugin once WooCommerce is available.
 */
function swbook_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	SWBOOK_Install::maybe_upgrade();

	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-schedule.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-store.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-product.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-cart.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-order.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-rest.php';
	require_once SWBOOK_PLUGIN_DIR . 'includes/class-swbook-admin.php';

	new SWBOOK_Product();
	new SWBOOK_Cart();
	new SWBOOK_Order();
	new SWBOOK_Rest();
	new SWBOOK_Admin();
}
add_action( 'plugins_loaded', 'swbook_init' );
