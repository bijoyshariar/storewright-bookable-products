<?php
/**
 * Front-end rendering.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Frontend;

use Booking_Pro\Bookings\Booking_Manager;
use Booking_Pro\Helpers;

/**
 * Frontend functionality.
 */
class Frontend {
    /**
     * Instance.
     *
     * @var Frontend
     */
    protected static $instance;

    /**
     * Get singleton.
     *
     * @return Frontend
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
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
        add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'render_booking_fields' ] );
        add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate_booking_fields' ], 10, 3 );
        add_filter( 'woocommerce_add_cart_item_data', [ $this, 'store_cart_item_data' ], 10, 3 );
        add_filter( 'woocommerce_get_item_data', [ $this, 'display_cart_item_data' ], 10, 2 );
        add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'add_order_item_meta' ], 10, 4 );
    }

    /**
     * Enqueue scripts.
     */
    public function enqueue_scripts() {
        if ( ! is_product() ) {
            return;
        }

        global $post;
        $meta = $this->get_product_meta( $post->ID );
        if ( 'yes' !== $meta['is_bookable'] ) {
            return;
        }

        wp_enqueue_style( 'jquery-ui-datepicker' );
        wp_enqueue_style( 'booking-pro-front', BOOKING_PRO_PLUGIN_URL . 'assets/css/booking-pro.css', [], BOOKING_PRO_VERSION );
        wp_enqueue_script( 'booking-pro-front', BOOKING_PRO_PLUGIN_URL . 'assets/js/booking-pro-datepicker.js', [ 'jquery', 'jquery-ui-datepicker' ], BOOKING_PRO_VERSION, true );

        $availability = Booking_Manager::get_instance()->get_product_availability_data( $post->ID );
        $data = [
            'dates'         => $availability,
            'settings'      => [
                'disabledDates' => Helpers\get_option( 'disabled_dates', [] ),
                'disabledDays'  => Helpers\get_option( 'disabled_days', [] ),
                'buffer'        => Helpers\get_option( 'buffer_time', 0 ),
                'lowStock'      => get_option( 'woocommerce_notify_low_stock_amount', 0 ),
            ],
            'strings'       => [
                'startDate' => __( 'Select start date', 'booking-pro' ),
                'endDate'   => __( 'Select end date', 'booking-pro' ),
                'lowStock'  => __( 'Low availability', 'booking-pro' ),
                'disabled'  => __( 'Unavailable', 'booking-pro' ),
            ],
            'product_id'    => $post->ID,
            'numberOfDates' => (int) $meta['number_of_dates'],
        ];

        $data = apply_filters( 'booking_pro/datepicker_data', $data, $post, $meta );

        wp_localize_script( 'booking-pro-front', 'BookingProData', $data );
    }

    /**
     * Render booking fields.
     */
    public function render_booking_fields() {
        global $product;

        if ( ! $product ) {
            return;
        }

        $meta = $this->get_product_meta( $product->get_id() );
        if ( 'yes' !== $meta['is_bookable'] ) {
            return;
        }

        do_action( 'booking_pro/before_fields', $product, $meta );
        ?>
        <div class="booking-pro-fields" data-product="<?php echo esc_attr( $product->get_id() ); ?>">
            <label for="booking_pro_start_date"><?php esc_html_e( 'Start Date', 'booking-pro' ); ?></label>
            <input type="text" id="booking_pro_start_date" name="booking_pro_start_date" class="booking-pro-date" autocomplete="off" />
            <?php if ( (int) $meta['number_of_dates'] > 1 ) : ?>
                <label for="booking_pro_end_date"><?php esc_html_e( 'End Date', 'booking-pro' ); ?></label>
                <input type="text" id="booking_pro_end_date" name="booking_pro_end_date" class="booking-pro-date" autocomplete="off" />
            <?php endif; ?>
            <div class="booking-pro-availability"></div>
        </div>
        <?php
        do_action( 'booking_pro/after_fields', $product, $meta );
    }

    /**
     * Validate booking fields when added to cart.
     *
     * @param bool  $passed Passed status.
     * @param int   $product_id Product ID.
     * @param int   $quantity Quantity.
     *
     * @return bool
     */
    public function validate_booking_fields( $passed, $product_id, $quantity ) {
        $meta = $this->get_product_meta( $product_id );
        if ( 'yes' !== $meta['is_bookable'] ) {
            return $passed;
        }

        $start = isset( $_POST['booking_pro_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_pro_start_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $end   = isset( $_POST['booking_pro_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_pro_end_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        if ( empty( $start ) ) {
            wc_add_notice( __( 'Please select a start date for your booking.', 'booking-pro' ), 'error' );
            return false;
        }

        if ( (int) $meta['number_of_dates'] > 1 && empty( $end ) ) {
            wc_add_notice( __( 'Please select an end date for your booking.', 'booking-pro' ), 'error' );
            return false;
        }

        $manager = Booking_Manager::get_instance();
        $validation = $manager->validate_booking_dates( $product_id, $start, $end, $quantity, $meta );
        if ( is_wp_error( $validation ) ) {
            wc_add_notice( $validation->get_error_message(), 'error' );

            return false;
        }

        return $passed;
    }

    /**
     * Store booking data on cart item.
     *
     * @param array $cart_item_data Data.
     * @param int   $product_id Product ID.
     * @param int   $variation_id Variation ID.
     *
     * @return array
     */
    public function store_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
        $meta = $this->get_product_meta( $product_id );
        if ( 'yes' !== $meta['is_bookable'] ) {
            return $cart_item_data;
        }

        $start = isset( $_POST['booking_pro_start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_pro_start_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $end   = isset( $_POST['booking_pro_end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_pro_end_date'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

        $cart_item_data['booking_pro'] = [
            'start' => $start,
            'end'   => $end,
            'meta'  => $meta,
        ];

        $cart_item_data['unique_key'] = md5( microtime() . wp_rand() );

        $cart_item_data = apply_filters( 'booking_pro/cart_item_data', $cart_item_data, $product_id, $variation_id );

        return $cart_item_data;
    }

    /**
     * Display booking data in cart.
     *
     * @param array $item_data Item data.
     * @param array $cart_item Cart item.
     *
     * @return array
     */
    public function display_cart_item_data( $item_data, $cart_item ) {
        if ( isset( $cart_item['booking_pro'] ) ) {
            $item_data[] = [
                'name'  => __( 'Start Date', 'booking-pro' ),
                'value' => esc_html( $cart_item['booking_pro']['start'] ),
            ];

            if ( ! empty( $cart_item['booking_pro']['end'] ) ) {
                $item_data[] = [
                    'name'  => __( 'End Date', 'booking-pro' ),
                    'value' => esc_html( $cart_item['booking_pro']['end'] ),
                ];
            }
        }

        return $item_data;
    }

    /**
     * Save booking data to order item meta.
     *
     * @param \WC_Order_Item_Product $item Order item.
     * @param string                 $cart_item_key Cart item key.
     * @param array                  $values Cart item values.
     * @param \WC_Order              $order Order object.
     */
    public function add_order_item_meta( $item, $cart_item_key, $values, $order ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        if ( isset( $values['booking_pro'] ) ) {
            $booking_data = $values['booking_pro'];
            $item->add_meta_data( __( 'Booking Start', 'booking-pro' ), $booking_data['start'], true );
            if ( ! empty( $booking_data['end'] ) ) {
                $item->add_meta_data( __( 'Booking End', 'booking-pro' ), $booking_data['end'], true );
            }

            $item->add_meta_data( '_booking_pro_raw', $booking_data, true );
        }
    }

    /**
     * Retrieve product meta.
     *
     * @param int $product_id Product ID.
     *
     * @return array
     */
    protected function get_product_meta( $product_id ) {
        $defaults = Helpers\get_default_booking_meta();
        $stored   = (array) get_post_meta( $product_id, '_booking_pro_meta', true );

        return wp_parse_args( $stored, $defaults );
    }
}
