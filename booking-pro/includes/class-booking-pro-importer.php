<?php
/**
 * Importer utilities.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Tools;

use Booking_Pro\Bookings\Booking_Manager;

/**
 * Handles background import/export requests.
 */
class Importer {
    /**
     * Instance.
     *
     * @var Importer
     */
    protected static $instance;

    /**
     * Get singleton instance.
     *
     * @return Importer
     */
    public static function get_instance() {
        if ( null === static::$instance ) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    /**
     * Constructor.
     */
    protected function __construct() {
        add_action( 'admin_post_booking_pro_export_csv', [ $this, 'handle_export_csv' ] );
        add_action( 'admin_post_booking_pro_export_ical', [ $this, 'handle_export_ical' ] );
        add_action( 'admin_post_booking_pro_import', [ $this, 'handle_import_csv' ] );
    }

    /**
     * Handle CSV export via admin-post.
     */
    public function handle_export_csv() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to export bookings.', 'booking-pro' ) );
        }

        check_admin_referer( 'booking_pro_tools', 'booking_pro_tools_nonce' );
        Booking_Manager::get_instance()->export_bookings_csv();
    }

    /**
     * Handle iCal export via admin-post.
     */
    public function handle_export_ical() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to export bookings.', 'booking-pro' ) );
        }

        check_admin_referer( 'booking_pro_tools', 'booking_pro_tools_nonce' );
        Booking_Manager::get_instance()->export_bookings_ical();
    }

    /**
     * Handle CSV import via admin-post.
     */
    public function handle_import_csv() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'You do not have permission to import bookings.', 'booking-pro' ) );
        }

        check_admin_referer( 'booking_pro_tools', 'booking_pro_tools_nonce' );

        if ( empty( $_FILES['booking_pro_import_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            wp_safe_redirect( add_query_arg( 'booking_pro_message', 'import_empty', admin_url( 'admin.php?page=booking-pro-tools' ) ) );
            exit;
        }

        $file = wp_check_filetype_and_ext( $_FILES['booking_pro_import_csv']['tmp_name'], $_FILES['booking_pro_import_csv']['name'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( 'csv' !== $file['ext'] ) {
            wp_safe_redirect( add_query_arg( 'booking_pro_message', 'import_invalid', admin_url( 'admin.php?page=booking-pro-tools' ) ) );
            exit;
        }

        Booking_Manager::get_instance()->import_bookings_from_csv( $_FILES['booking_pro_import_csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        wp_safe_redirect( add_query_arg( 'booking_pro_message', 'import_success', admin_url( 'admin.php?page=booking-pro-tools' ) ) );
        exit;
    }
}
