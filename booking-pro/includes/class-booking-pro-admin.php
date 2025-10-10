<?php
/**
 * Admin functionality.
 *
 * @package BookingPro
 */

namespace Booking_Pro\Admin;

use Booking_Pro\Bookings\Booking_Manager;
use Booking_Pro\Helpers;

/**
 * Admin class.
 */
class Admin {
    /**
     * Instance.
     *
     * @var Admin
     */
    protected static $instance;

    /**
     * Returns singleton.
     *
     * @return Admin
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
        add_filter( 'woocommerce_product_data_tabs', [ $this, 'add_product_data_tab' ] );
        add_action( 'woocommerce_product_data_panels', [ $this, 'render_product_data_panel' ] );
        add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_meta' ], 10, 2 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_menu', [ $this, 'register_menus' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    /**
     * Enqueue admin assets.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_assets( $hook ) {
        if ( 'product' === get_post_type() || false !== strpos( $hook, 'booking-pro' ) ) {
            wp_enqueue_style( 'booking-pro-admin', BOOKING_PRO_PLUGIN_URL . 'assets/css/booking-pro.css', [], BOOKING_PRO_VERSION );
            wp_enqueue_script( 'booking-pro-admin', BOOKING_PRO_PLUGIN_URL . 'assets/js/booking-pro-datepicker.js', [ 'jquery', 'jquery-ui-datepicker' ], BOOKING_PRO_VERSION, true );
        }
    }

    /**
     * Add product data tab.
     *
     * @param array $tabs Tabs.
     *
     * @return array
     */
    public function add_product_data_tab( $tabs ) {
        $tabs['booking-pro'] = [
            'label'    => __( 'Booking Pro', 'booking-pro' ),
            'target'   => 'booking_pro_product_data',
            'class'    => [ 'show_if_simple', 'show_if_variable' ],
            'priority' => 50,
        ];

        return $tabs;
    }

    /**
     * Render product data panel.
     */
    public function render_product_data_panel() {
        global $post;

        $meta = $this->get_product_meta( $post->ID );
        ?>
        <div id="booking_pro_product_data" class="panel woocommerce_options_panel hidden">
            <div class="options_group">
                <?php
                woocommerce_wp_checkbox(
                    [
                        'id'          => '_booking_pro_is_bookable',
                        'label'       => __( 'Enable Booking', 'booking-pro' ),
                        'desc_tip'    => true,
                        'description' => __( 'Mark this product as bookable and configure booking options.', 'booking-pro' ),
                        'value'       => wc_bool_to_string( 'yes' === $meta['is_bookable'] ),
                    ]
                );

                woocommerce_wp_select(
                    [
                        'id'          => '_booking_pro_booking_mode',
                        'label'       => __( 'Booking Mode', 'booking-pro' ),
                        'description' => __( 'Select how bookings are calculated.', 'booking-pro' ),
                        'desc_tip'    => true,
                        'options'     => [
                            'daily'   => __( 'Per Day', 'booking-pro' ),
                            'nightly' => __( 'Per Night', 'booking-pro' ),
                            'hourly'  => __( 'Per Hour', 'booking-pro' ),
                        ],
                        'value'       => esc_attr( $meta['booking_mode'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_number_of_dates',
                        'label'             => __( 'Number of Date Fields', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [
                            'min' => 1,
                            'max' => 2,
                        ],
                        'value'             => intval( $meta['number_of_dates'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_duration',
                        'label'             => __( 'Default Duration', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [ 'min' => 1 ],
                        'value'             => intval( $meta['duration'] ),
                    ]
                );

                woocommerce_wp_select(
                    [
                        'id'      => '_booking_pro_duration_unit',
                        'label'   => __( 'Duration Unit', 'booking-pro' ),
                        'options' => [
                            'hour' => __( 'Hour', 'booking-pro' ),
                            'day'  => __( 'Day', 'booking-pro' ),
                            'week' => __( 'Week', 'booking-pro' ),
                        ],
                        'value'   => esc_attr( $meta['duration_unit'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_min_duration',
                        'label'             => __( 'Minimum Duration', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [ 'min' => 1 ],
                        'value'             => intval( $meta['min_duration'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_max_duration',
                        'label'             => __( 'Maximum Duration', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [ 'min' => 1 ],
                        'value'             => intval( $meta['max_duration'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_lead_time',
                        'label'             => __( 'Lead Time (days)', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [ 'min' => 0 ],
                        'value'             => intval( $meta['lead_time'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'                => '_booking_pro_cutoff_time',
                        'label'             => __( 'Cut-off (hours before start)', 'booking-pro' ),
                        'type'              => 'number',
                        'custom_attributes' => [ 'min' => 0 ],
                        'value'             => intval( $meta['cutoff_time'] ),
                    ]
                );

                woocommerce_wp_textarea_input(
                    [
                        'id'          => '_booking_pro_pricing_rules',
                        'label'       => __( 'Pricing Rules (JSON)', 'booking-pro' ),
                        'description' => __( 'Define pricing rules as JSON. Each rule should contain conditions for duration or date ranges.', 'booking-pro' ),
                        'value'       => wp_json_encode( $meta['pricing_rules'] ),
                    ]
                );

                woocommerce_wp_textarea_input(
                    [
                        'id'          => '_booking_pro_disabled_dates',
                        'label'       => __( 'Product Disabled Dates (comma separated)', 'booking-pro' ),
                        'value'       => esc_textarea( implode( ',', $meta['disabled_dates'] ) ),
                    ]
                );

                woocommerce_wp_textarea_input(
                    [
                        'id'          => '_booking_pro_stock_quantities',
                        'label'       => __( 'Stock Quantities by Date (JSON)', 'booking-pro' ),
                        'description' => __( 'Provide a JSON object mapping YYYY-MM-DD to available stock.', 'booking-pro' ),
                        'value'       => wp_json_encode( $meta['stock_quantities'] ),
                    ]
                );

                woocommerce_wp_text_input(
                    [
                        'id'          => '_booking_pro_shared_stock_group',
                        'label'       => __( 'Shared Stock Group', 'booking-pro' ),
                        'description' => __( 'Products with the same group share availability.', 'booking-pro' ),
                        'value'       => esc_attr( $meta['shared_stock_group'] ),
                    ]
                );
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Save product meta.
     *
     * @param int   $post_id Product ID.
     * @param mixed $post    Post object.
     */
    public function save_product_meta( $post_id, $post ) {
        $meta = [
            'is_bookable'        => isset( $_POST['_booking_pro_is_bookable'] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
            'booking_mode'       => isset( $_POST['_booking_pro_booking_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['_booking_pro_booking_mode'] ) ) : 'daily',
            'number_of_dates'    => isset( $_POST['_booking_pro_number_of_dates'] ) ? absint( $_POST['_booking_pro_number_of_dates'] ) : 1,
            'duration'           => isset( $_POST['_booking_pro_duration'] ) ? absint( $_POST['_booking_pro_duration'] ) : 1,
            'duration_unit'      => isset( $_POST['_booking_pro_duration_unit'] ) ? sanitize_text_field( wp_unslash( $_POST['_booking_pro_duration_unit'] ) ) : 'day',
            'min_duration'       => isset( $_POST['_booking_pro_min_duration'] ) ? absint( $_POST['_booking_pro_min_duration'] ) : 1,
            'max_duration'       => isset( $_POST['_booking_pro_max_duration'] ) ? absint( $_POST['_booking_pro_max_duration'] ) : 1,
            'lead_time'          => isset( $_POST['_booking_pro_lead_time'] ) ? absint( $_POST['_booking_pro_lead_time'] ) : 0,
            'cutoff_time'        => isset( $_POST['_booking_pro_cutoff_time'] ) ? absint( $_POST['_booking_pro_cutoff_time'] ) : 0,
            'pricing_rules'      => $this->decode_json_field( '_booking_pro_pricing_rules' ),
            'disabled_dates'     => $this->sanitize_disabled_dates( '_booking_pro_disabled_dates' ),
            'stock_quantities'   => $this->sanitize_stock_quantities( '_booking_pro_stock_quantities' ),
            'shared_stock_group' => isset( $_POST['_booking_pro_shared_stock_group'] ) ? sanitize_title( wp_unslash( $_POST['_booking_pro_shared_stock_group'] ) ) : '',
        ];

        update_post_meta( $post_id, '_booking_pro_meta', $meta );
    }

    /**
     * Decode JSON field from post data.
     *
     * @param string $field Field key.
     *
     * @return array
     */
    protected function decode_json_field( $field ) {
        $value = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( empty( $value ) ) {
            return [];
        }

        $decoded = json_decode( $value, true );
        if ( JSON_ERROR_NONE !== json_last_error() ) {
            return [];
        }

        return $decoded;
    }

    /**
     * Sanitize disabled dates.
     *
     * @param string $field Field key.
     *
     * @return array
     */
    protected function sanitize_disabled_dates( $field ) {
        $value = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $dates = array_filter( array_map( 'trim', explode( ',', $value ) ) );

        return array_values( array_unique( array_map( 'sanitize_text_field', $dates ) ) );
    }

    /**
     * Sanitize stock quantities.
     *
     * @param string $field Field key.
     *
     * @return array
     */
    protected function sanitize_stock_quantities( $field ) {
        $value = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( empty( $value ) ) {
            return [];
        }

        $decoded = json_decode( $value, true );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
            return [];
        }

        $sanitized = [];
        foreach ( $decoded as $date => $qty ) {
            $sanitized[ sanitize_text_field( $date ) ] = absint( $qty );
        }

        return $sanitized;
    }

    /**
     * Get stored product meta.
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

    /**
     * Register admin menus.
     */
    public function register_menus() {
        add_menu_page(
            __( 'Bookings', 'booking-pro' ),
            __( 'Bookings', 'booking-pro' ),
            'manage_woocommerce',
            'booking-pro',
            [ $this, 'render_orders_page' ],
            'dashicons-calendar-alt',
            56
        );

        add_submenu_page( 'booking-pro', __( 'Settings', 'booking-pro' ), __( 'Settings', 'booking-pro' ), 'manage_woocommerce', 'booking-pro-settings', [ $this, 'render_settings_page' ] );
        add_submenu_page( 'booking-pro', __( 'Orders', 'booking-pro' ), __( 'Orders', 'booking-pro' ), 'manage_woocommerce', 'booking-pro-orders', [ $this, 'render_orders_page' ] );
        add_submenu_page( 'booking-pro', __( 'Reports', 'booking-pro' ), __( 'Reports', 'booking-pro' ), 'manage_woocommerce', 'booking-pro-reports', [ $this, 'render_reports_page' ] );
        add_submenu_page( 'booking-pro', __( 'Availability', 'booking-pro' ), __( 'Availability', 'booking-pro' ), 'manage_woocommerce', 'booking-pro-availability', [ $this, 'render_availability_page' ] );
        add_submenu_page( 'booking-pro', __( 'Tools', 'booking-pro' ), __( 'Tools', 'booking-pro' ), 'manage_woocommerce', 'booking-pro-tools', [ $this, 'render_tools_page' ] );
    }

    /**
     * Register settings.
     */
    public function register_settings() {
        register_setting( 'booking_pro_settings', 'booking_pro_settings', [ $this, 'sanitize_settings' ] );

        add_settings_section( 'booking_pro_general', __( 'General Availability', 'booking-pro' ), '__return_false', 'booking-pro-settings' );

        add_settings_field( 'disabled_dates', __( 'Global Disabled Dates', 'booking-pro' ), [ $this, 'field_disabled_dates' ], 'booking-pro-settings', 'booking_pro_general' );
        add_settings_field( 'disabled_days', __( 'Disabled Days of Week', 'booking-pro' ), [ $this, 'field_disabled_days' ], 'booking-pro-settings', 'booking_pro_general' );
        add_settings_field( 'buffer_time', __( 'Buffer (days)', 'booking-pro' ), [ $this, 'field_buffer_time' ], 'booking-pro-settings', 'booking_pro_general' );
        add_settings_field( 'yearly_repeat', __( 'Repeat Dates Yearly', 'booking-pro' ), [ $this, 'field_yearly_repeat' ], 'booking-pro-settings', 'booking_pro_general' );
        add_settings_field( 'check_in_out', __( 'Disable Check-in/Check-out Only', 'booking-pro' ), [ $this, 'field_check_in_out' ], 'booking-pro-settings', 'booking_pro_general' );
        add_settings_field( 'auto_delete', __( 'Auto Delete Completed Imports', 'booking-pro' ), [ $this, 'field_auto_delete' ], 'booking-pro-settings', 'booking_pro_general' );
    }

    /**
     * Sanitise settings.
     *
     * @param array $input Raw input.
     *
     * @return array
     */
    public function sanitize_settings( $input ) {
        $sanitized = [];
        $sanitized['disabled_dates'] = isset( $input['disabled_dates'] ) ? array_values( array_unique( array_map( 'sanitize_text_field', array_filter( array_map( 'trim', explode( ',', $input['disabled_dates'] ) ) ) ) ) ) : [];
        $sanitized['disabled_days']  = isset( $input['disabled_days'] ) ? array_map( 'absint', (array) $input['disabled_days'] ) : [];
        $sanitized['buffer_time']    = isset( $input['buffer_time'] ) ? absint( $input['buffer_time'] ) : 0;
        $sanitized['yearly_repeat']  = isset( $input['yearly_repeat'] ) ? (bool) $input['yearly_repeat'] : false;
        $sanitized['check_in_out']   = isset( $input['check_in_out'] ) ? (bool) $input['check_in_out'] : false;
        $sanitized['auto_delete']    = isset( $input['auto_delete'] ) ? (bool) $input['auto_delete'] : false;

        return $sanitized;
    }

    /**
     * Disabled dates field markup.
     */
    public function field_disabled_dates() {
        $value = implode( ',', (array) Helpers\get_option( 'disabled_dates', [] ) );
        printf( '<input type="text" name="booking_pro_settings[disabled_dates]" value="%s" class="regular-text" />', esc_attr( $value ) );
        echo '<p class="description">' . esc_html__( 'Comma separated list of dates or ranges (YYYY-MM-DD or YYYY-MM-DD..YYYY-MM-DD).', 'booking-pro' ) . '</p>';
    }

    /**
     * Disabled days field.
     */
    public function field_disabled_days() {
        $value = (array) Helpers\get_option( 'disabled_days', [] );
        $days  = [
            0 => __( 'Sunday', 'booking-pro' ),
            1 => __( 'Monday', 'booking-pro' ),
            2 => __( 'Tuesday', 'booking-pro' ),
            3 => __( 'Wednesday', 'booking-pro' ),
            4 => __( 'Thursday', 'booking-pro' ),
            5 => __( 'Friday', 'booking-pro' ),
            6 => __( 'Saturday', 'booking-pro' ),
        ];

        foreach ( $days as $key => $label ) {
            printf(
                '<label><input type="checkbox" name="booking_pro_settings[disabled_days][]" value="%d" %s /> %s</label><br/>',
                intval( $key ),
                checked( in_array( $key, $value, true ), true, false ),
                esc_html( $label )
            );
        }
    }

    /**
     * Buffer time field.
     */
    public function field_buffer_time() {
        $value = absint( Helpers\get_option( 'buffer_time', 0 ) );
        printf( '<input type="number" name="booking_pro_settings[buffer_time]" min="0" value="%d" />', $value );
    }

    /**
     * Yearly repeat field.
     */
    public function field_yearly_repeat() {
        $value = Helpers\get_option( 'yearly_repeat', false );
        printf( '<label><input type="checkbox" name="booking_pro_settings[yearly_repeat]" value="1" %s /> %s</label>', checked( $value, true, false ), esc_html__( 'Repeat disabled dates every year', 'booking-pro' ) );
    }

    /**
     * Check-in/out field.
     */
    public function field_check_in_out() {
        $value = Helpers\get_option( 'check_in_out', false );
        printf( '<label><input type="checkbox" name="booking_pro_settings[check_in_out]" value="1" %s /> %s</label>', checked( $value, true, false ), esc_html__( 'Disable only check-in or check-out for the selected dates.', 'booking-pro' ) );
    }

    /**
     * Auto delete field.
     */
    public function field_auto_delete() {
        $value = Helpers\get_option( 'auto_delete', false );
        printf( '<label><input type="checkbox" name="booking_pro_settings[auto_delete]" value="1" %s /> %s</label>', checked( $value, true, false ), esc_html__( 'Automatically delete imported bookings when completed.', 'booking-pro' ) );
    }

    /**
     * Render settings page.
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Booking Pro Settings', 'booking-pro' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'booking_pro_settings' );
                do_settings_sections( 'booking-pro-settings' );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render orders management page.
     */
    public function render_orders_page() {
        $bookings = Booking_Manager::get_instance()->get_all_bookings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Bookings on Orders', 'booking-pro' ); ?></h1>
            <table class="widefat">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Order', 'booking-pro' ); ?></th>
                        <th><?php esc_html_e( 'Product', 'booking-pro' ); ?></th>
                        <th><?php esc_html_e( 'Dates', 'booking-pro' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'booking-pro' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $bookings as $booking ) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url( get_edit_post_link( $booking['order_id'] ) ); ?>"><?php echo esc_html( '#' . $booking['order_id'] ); ?></a></td>
                            <td><?php echo esc_html( $booking['product_name'] ); ?></td>
                            <td><?php echo esc_html( implode( ' – ', $booking['dates'] ) ); ?></td>
                            <td><?php echo esc_html( wc_get_order_status_name( $booking['status'] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Render reports page.
     */
    public function render_reports_page() {
        $reports = Booking_Manager::get_instance()->get_reports();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Booking Reports', 'booking-pro' ); ?></h1>
            <div class="booking-pro-reports">
                <h2><?php esc_html_e( 'List View', 'booking-pro' ); ?></h2>
                <ul>
                    <?php foreach ( $reports['list'] as $item ) : ?>
                        <li><?php echo esc_html( $item ); ?></li>
                    <?php endforeach; ?>
                </ul>
                <h2><?php esc_html_e( 'Calendar View', 'booking-pro' ); ?></h2>
                <div class="booking-pro-calendar-view">
                    <?php echo wp_kses_post( $reports['calendar'] ); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render availability page.
     */
    public function render_availability_page() {
        $calendar = Booking_Manager::get_instance()->get_availability_calendar();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Availability Overview', 'booking-pro' ); ?></h1>
            <div class="booking-pro-availability">
                <?php echo wp_kses_post( $calendar ); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render tools page.
     */
    public function render_tools_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Booking Tools', 'booking-pro' ); ?></h1>
            <?php $this->render_tools_notices(); ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'booking_pro_tools', 'booking_pro_tools_nonce' ); ?>
                <input type="hidden" name="action" value="booking_pro_import" />
                <h2><?php esc_html_e( 'Import Bookings (CSV)', 'booking-pro' ); ?></h2>
                <input type="file" name="booking_pro_import_csv" accept="text/csv" />
                <?php submit_button( __( 'Import', 'booking-pro' ) ); ?>
            </form>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'booking_pro_tools', 'booking_pro_tools_nonce' ); ?>
                <input type="hidden" name="action" value="booking_pro_export_csv" />
                <h2><?php esc_html_e( 'Export Bookings', 'booking-pro' ); ?></h2>
                <?php submit_button( __( 'Export CSV', 'booking-pro' ), 'secondary' ); ?>
            </form>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'booking_pro_tools', 'booking_pro_tools_nonce' ); ?>
                <input type="hidden" name="action" value="booking_pro_export_ical" />
                <?php submit_button( __( 'Export iCal', 'booking-pro' ), 'secondary' ); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Output notices for tools actions.
     */
    protected function render_tools_notices() {
        if ( empty( $_GET['booking_pro_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return;
        }

        $message_key = sanitize_text_field( wp_unslash( $_GET['booking_pro_message'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $messages    = [
            'import_success' => __( 'Bookings imported successfully.', 'booking-pro' ),
            'import_invalid' => __( 'Invalid CSV file uploaded.', 'booking-pro' ),
            'import_empty'   => __( 'Please choose a CSV file before importing.', 'booking-pro' ),
        ];

        if ( isset( $messages[ $message_key ] ) ) {
            printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $messages[ $message_key ] ) );
        }
    }
}
