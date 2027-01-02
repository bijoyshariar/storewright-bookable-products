<?php
/**
 * Main plugin bootstrap.
 *
 * @package BookingPro
 */

namespace Booking_Pro;

use Booking_Pro\Admin\Admin;
use Booking_Pro\Bookings\Booking_Manager;
use Booking_Pro\Frontend\Frontend;
use Booking_Pro\Tools\Importer;
use Booking_Pro\Tools\Scheduler;

/**
 * Class Plugin
 */
class Plugin {
    /**
     * Plugin instance.
     *
     * @var Plugin
     */
    protected static $instance;

    /**
     * Plugin version.
     */
    const VERSION = '1.0.0';

    /**
     * Plugin slug.
     */
    const SLUG = 'booking-pro';

    /**
     * Returns singleton instance.
     *
     * @return Plugin
     */
    public static function get_instance() {
        if ( null === static::$instance ) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    /**
     * Plugin constructor.
     */
    protected function __construct() {
        $this->define_constants();
        $this->includes();
        $this->hooks();
    }

    /**
     * Define plugin constants.
     */
    protected function define_constants() {
        if ( ! defined( 'BOOKING_PRO_VERSION' ) ) {
            define( 'BOOKING_PRO_VERSION', self::VERSION );
        }

        if ( ! defined( 'BOOKING_PRO_PLUGIN_FILE' ) ) {
            define( 'BOOKING_PRO_PLUGIN_FILE', dirname( __DIR__ ) . '/booking-pro.php' );
        }

        if ( ! defined( 'BOOKING_PRO_PLUGIN_PATH' ) ) {
            define( 'BOOKING_PRO_PLUGIN_PATH', plugin_dir_path( BOOKING_PRO_PLUGIN_FILE ) );
        }

        if ( ! defined( 'BOOKING_PRO_PLUGIN_URL' ) ) {
            define( 'BOOKING_PRO_PLUGIN_URL', plugin_dir_url( BOOKING_PRO_PLUGIN_FILE ) );
        }
    }

    /**
     * Load dependencies.
     */
    protected function includes() {
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/functions-hooks.php';
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/class-booking-pro-admin.php';
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/class-booking-pro-frontend.php';
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/class-booking-pro-booking-manager.php';
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/class-booking-pro-scheduler.php';
        require_once BOOKING_PRO_PLUGIN_PATH . 'includes/class-booking-pro-importer.php';
    }

    /**
     * Register hooks.
     */
    protected function hooks() {
        add_action( 'plugins_loaded', [ $this, 'load_textdomain' ] );
        add_action( 'init', [ $this, 'register_statuses' ] );
        add_action( 'init', [ $this, 'init_plugin' ], 15 );
    }

    /**
     * Load plugin textdomain.
     */
    public function load_textdomain() {
        load_plugin_textdomain( 'booking-pro', false, dirname( plugin_basename( BOOKING_PRO_PLUGIN_FILE ) ) . '/languages' );
    }

    /**
     * Initialise plugin functionality.
     */
    public function init_plugin() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        Admin::get_instance();
        Frontend::get_instance();
        Booking_Manager::get_instance();
        Scheduler::get_instance();
        Importer::get_instance();
    }

    /**
     * Register custom booking statuses.
     */
    public function register_statuses() {
        $statuses = [
            'wc-booking-start'       => __( 'Booking Start', 'booking-pro' ),
            'wc-booking-processing'  => __( 'Booking Processing', 'booking-pro' ),
            'wc-booking-end'         => __( 'Booking End', 'booking-pro' ),
            'wc-booking-completed'   => __( 'Booking Completed', 'booking-pro' ),
        ];

        foreach ( $statuses as $status_key => $status_label ) {
            register_post_status(
                $status_key,
                [
                    'label'                     => $status_label,
                    'public'                    => true,
                    'show_in_admin_status_list' => true,
                    'show_in_admin_all_list'    => true,
                    'label_count'               => _n_noop( $status_label . ' <span class="count">(%s)</span>', $status_label . ' <span class="count">(%s)</span>', 'booking-pro' ),
                ]
            );
        }

        add_filter( 'wc_order_statuses', [ $this, 'add_statuses_to_orders' ] );
    }

    /**
     * Add custom statuses to WooCommerce order status list.
     *
     * @param array $statuses Statuses.
     *
     * @return array
     */
    public function add_statuses_to_orders( $statuses ) {
        $insert = [
            'wc-booking-start'      => __( 'Booking Start', 'booking-pro' ),
            'wc-booking-processing' => __( 'Booking Processing', 'booking-pro' ),
            'wc-booking-end'        => __( 'Booking End', 'booking-pro' ),
            'wc-booking-completed'  => __( 'Booking Completed', 'booking-pro' ),
        ];

        return array_merge( $statuses, $insert );
    }
}
