<?php
/**
 * Booking settings of a product, and the dates and slots they allow.
 *
 * All dates and times are in the site timezone (Settings > General).
 *
 * @package StorewrightBookableProducts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule rules.
 */
class SWBOOK_Schedule {

	const FULL_DAY     = 'full-day';
	const MAX_CAPACITY = 500;

	/**
	 * Allowed duration values: minutes as a string, or "fullday".
	 *
	 * @return string[]
	 */
	public static function durations() {
		return array( '30', '60', '120', 'fullday' );
	}

	/**
	 * Weekday keys, indexed by ISO weekday number.
	 *
	 * @return string[]
	 */
	public static function weekdays() {
		return array(
			1 => 'mon',
			2 => 'tue',
			3 => 'wed',
			4 => 'thu',
			5 => 'fri',
			6 => 'sat',
			7 => 'sun',
		);
	}

	/**
	 * Whether booking is switched on for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_bookable( $product_id ) {
		return 'yes' === get_post_meta( $product_id, '_swbook_enabled', true );
	}

	/**
	 * Booking settings of a product, with defaults filled in.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	public static function get_settings( $product_id ) {
		$duration = (string) get_post_meta( $product_id, '_swbook_duration', true );
		if ( ! in_array( $duration, self::durations(), true ) ) {
			$duration = '60';
		}

		$days = get_post_meta( $product_id, '_swbook_days', true );
		$days = is_array( $days ) ? array_values( array_intersect( self::weekdays(), $days ) ) : array();

		$start = self::time_to_minutes( get_post_meta( $product_id, '_swbook_time_start', true ) );
		$end   = self::time_to_minutes( get_post_meta( $product_id, '_swbook_time_end', true ) );
		if ( null === $start || null === $end || $start >= $end ) {
			$start = 9 * 60;
			$end   = 17 * 60;
		}

		$capacity = (int) get_post_meta( $product_id, '_swbook_capacity', true );
		$capacity = min( self::MAX_CAPACITY, max( 1, $capacity ) );

		$max_days = get_post_meta( $product_id, '_swbook_max_days', true );
		$max_days = '' === $max_days ? 365 : max( 1, (int) $max_days );

		return array(
			'enabled'   => self::is_bookable( $product_id ),
			'duration'  => $duration,
			'days'      => $days,
			'start'     => $start,
			'end'       => $end,
			'capacity'  => $capacity,
			'lead_days' => max( 0, (int) get_post_meta( $product_id, '_swbook_lead_days', true ) ),
			'max_days'  => $max_days,
		);
	}

	/**
	 * Converts "HH:MM" to minutes after midnight.
	 *
	 * @param mixed $time Time string.
	 * @return int|null Null when the value is not a valid time.
	 */
	public static function time_to_minutes( $time ) {
		if ( ! is_string( $time ) || ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m ) ) {
			return null;
		}
		return ( (int) $m[1] ) * 60 + (int) $m[2];
	}

	/**
	 * Converts minutes after midnight to "HH:MM".
	 *
	 * @param int $minutes Minutes after midnight.
	 * @return string
	 */
	public static function minutes_to_time( $minutes ) {
		return sprintf( '%02d:%02d', floor( $minutes / 60 ), $minutes % 60 );
	}

	/**
	 * The current moment in the site timezone.
	 *
	 * @return DateTimeImmutable
	 */
	public static function now() {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Parses a strict "YYYY-MM-DD" date in the site timezone.
	 *
	 * @param mixed $date Date string.
	 * @return DateTimeImmutable|null Midnight of that day, or null when invalid.
	 */
	public static function parse_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return null;
		}
		return $parsed;
	}

	/**
	 * First date that can be booked.
	 *
	 * @param array $settings Product booking settings.
	 * @return string
	 */
	public static function min_date( $settings ) {
		return self::now()->modify( '+' . (int) $settings['lead_days'] . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Last date that can be booked.
	 *
	 * @param array $settings Product booking settings.
	 * @return string
	 */
	public static function max_date( $settings ) {
		return self::now()->modify( '+' . (int) $settings['max_days'] . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Checks that a date can be booked for a product.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $date       Date as YYYY-MM-DD.
	 * @return true|WP_Error
	 */
	public static function check_date( $product_id, $date ) {
		$settings = self::get_settings( $product_id );

		if ( ! $settings['enabled'] ) {
			return new WP_Error( 'swbook_not_bookable', __( 'This product cannot be booked.', 'storewright-bookable-products' ) );
		}

		$parsed = self::parse_date( $date );
		if ( ! $parsed ) {
			return new WP_Error( 'swbook_invalid_date', __( 'Please choose a valid booking date.', 'storewright-bookable-products' ) );
		}

		// Plain string comparison is safe for YYYY-MM-DD.
		if ( $date < self::min_date( $settings ) ) {
			return new WP_Error( 'swbook_date_too_soon', __( 'That date can no longer be booked. Please choose a later date.', 'storewright-bookable-products' ) );
		}
		if ( $date > self::max_date( $settings ) ) {
			return new WP_Error( 'swbook_date_too_far', __( 'That date is too far ahead to book. Please choose an earlier date.', 'storewright-bookable-products' ) );
		}

		if ( $settings['days'] ) {
			$weekdays = self::weekdays();
			if ( ! in_array( $weekdays[ (int) $parsed->format( 'N' ) ], $settings['days'], true ) ) {
				return new WP_Error( 'swbook_day_closed', __( 'Bookings are not taken on that day of the week.', 'storewright-bookable-products' ) );
			}
		}

		return true;
	}

	/**
	 * Slots that exist on a date and have not started yet.
	 *
	 * Does not look at how many places are taken.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $date       Date as YYYY-MM-DD. Must already have passed check_date().
	 * @return array[] Keyed by slot ID. Each has slot, end and label.
	 */
	public static function get_slots( $product_id, $date ) {
		$settings = self::get_settings( $product_id );

		if ( 'fullday' === $settings['duration'] ) {
			return array(
				self::FULL_DAY => array(
					'slot'  => self::FULL_DAY,
					'end'   => '',
					'label' => self::format_slot( self::FULL_DAY ),
				),
			);
		}

		$now         = self::now();
		$is_today    = $now->format( 'Y-m-d' ) === $date;
		$now_minutes = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$step        = (int) $settings['duration'];
		$slots       = array();

		for ( $minute = $settings['start']; $minute + $step <= $settings['end']; $minute += $step ) {
			if ( $is_today && $minute <= $now_minutes ) {
				continue;
			}
			$slot           = self::minutes_to_time( $minute );
			$end            = self::minutes_to_time( $minute + $step );
			$slots[ $slot ] = array(
				'slot'  => $slot,
				'end'   => $end,
				'label' => self::format_slot( $slot, $end ),
			);
		}

		return $slots;
	}

	/**
	 * Checks that a date and slot can be booked for a product.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $date       Date as YYYY-MM-DD.
	 * @param string $slot       Slot ID: "HH:MM" or "full-day".
	 * @return array|WP_Error The slot (slot, end, label) or an error.
	 */
	public static function check_slot( $product_id, $date, $slot ) {
		$checked = self::check_date( $product_id, $date );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		$slots = self::get_slots( $product_id, $date );
		if ( ! is_string( $slot ) || ! isset( $slots[ $slot ] ) ) {
			return new WP_Error( 'swbook_invalid_slot', __( 'That time slot is not available. Please choose another.', 'storewright-bookable-products' ) );
		}

		return $slots[ $slot ];
	}

	/**
	 * Formats a booking date in the site date format.
	 *
	 * @param string $date Date as YYYY-MM-DD.
	 * @return string
	 */
	public static function format_date( $date ) {
		$parsed = self::parse_date( $date );
		if ( ! $parsed ) {
			return (string) $date;
		}
		return wp_date( get_option( 'date_format' ), $parsed->getTimestamp() + 12 * HOUR_IN_SECONDS, wp_timezone() );
	}

	/**
	 * Formats a slot in the site time format, for example "9:00 am to 10:00 am".
	 *
	 * @param string $slot Slot ID: "HH:MM" or "full-day".
	 * @param string $end  Optional end time as "HH:MM".
	 * @return string
	 */
	public static function format_slot( $slot, $end = '' ) {
		if ( self::FULL_DAY === $slot ) {
			return __( 'Full day', 'storewright-bookable-products' );
		}

		$start_minutes = self::time_to_minutes( $slot );
		if ( null === $start_minutes ) {
			return (string) $slot;
		}

		$utc    = new DateTimeZone( 'UTC' );
		$format = get_option( 'time_format' );
		$label  = wp_date( $format, $start_minutes * MINUTE_IN_SECONDS, $utc );

		$end_minutes = self::time_to_minutes( $end );
		if ( null !== $end_minutes ) {
			/* translators: 1: slot start time, 2: slot end time */
			$label = sprintf( __( '%1$s to %2$s', 'storewright-bookable-products' ), $label, wp_date( $format, $end_minutes * MINUTE_IN_SECONDS, $utc ) );
		}

		return $label;
	}
}
