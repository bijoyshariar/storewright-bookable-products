<?php
/**
 * Public, read-only endpoint that lists the slots of a date.
 *
 * It returns only what the product page already shows to every visitor
 * (slot times and how many places are left), so it needs no sign-in. It is
 * a GET route with no nonce on purpose: a nonce printed into a cached
 * product page would expire and break the slot picker for shoppers.
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slots endpoint.
 */
class SWBOOK_Rest {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Registers the route.
	 */
	public function register() {
		register_rest_route(
			'swbook/v1',
			'/slots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_slots' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'date'       => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
				),
			)
		);
	}

	/**
	 * Returns the slots of one date for one product.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_slots( $request ) {
		$product_id = (int) $request['product_id'];
		$date       = (string) $request['date'];

		$is_public = 'product' === get_post_type( $product_id ) && ( 'publish' === get_post_status( $product_id ) || current_user_can( 'edit_post', $product_id ) );
		if ( ! $is_public || ! SWBOOK_Schedule::is_bookable( $product_id ) ) {
			return new WP_Error( 'swbook_not_bookable', __( 'This product cannot be booked.', 'storewright-bookable-products' ), array( 'status' => 404 ) );
		}

		$checked = SWBOOK_Schedule::check_date( $product_id, $date );
		if ( is_wp_error( $checked ) ) {
			$checked->add_data( array( 'status' => 400 ) );
			return $checked;
		}

		$settings = SWBOOK_Schedule::get_settings( $product_id );
		$taken    = SWBOOK_Store::taken_by_slot( $product_id, $date );
		$slots    = array();

		foreach ( SWBOOK_Schedule::get_slots( $product_id, $date ) as $slot ) {
			$remaining = max( 0, $settings['capacity'] - ( isset( $taken[ $slot['slot'] ] ) ? $taken[ $slot['slot'] ] : 0 ) );
			$slots[]   = array(
				'slot'      => $slot['slot'],
				'label'     => $slot['label'],
				'available' => $remaining > 0,
				'remaining' => $remaining,
			);
		}

		$response = rest_ensure_response(
			array(
				'slots'    => $slots,
				'capacity' => $settings['capacity'],
			)
		);
		$response->header( 'Cache-Control', 'no-store, max-age=0' );

		return $response;
	}
}
