<?php
/**
 * Availability calendar data and price quotes.
 *
 * @package Ostal
 */

namespace Ostal;

use Ostal\Api\Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Availability.
 */
class Availability {

	const OPTION_VERSIONS = 'ostal_cache_versions';

	/**
	 * Validates a Y-m-d date string.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function is_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}
		list( $y, $m, $d ) = array_map( 'intval', explode( '-', $date ) );
		return checkdate( $m, $d, $y );
	}

	/**
	 * Today's date in the site timezone.
	 *
	 * @return string
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Number of nights between two dates.
	 *
	 * @param string $arrival   Y-m-d.
	 * @param string $departure Y-m-d.
	 * @return int
	 */
	public static function nights( $arrival, $departure ) {
		$a = new \DateTimeImmutable( $arrival, new \DateTimeZone( 'UTC' ) );
		$b = new \DateTimeImmutable( $departure, new \DateTimeZone( 'UTC' ) );
		return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
	}

	/**
	 * Cache version for a property (bumped on purge).
	 *
	 * @param int $apartment_id Property id.
	 * @return int
	 */
	private static function version( $apartment_id ) {
		$versions = get_option( self::OPTION_VERSIONS, array() );
		$global   = isset( $versions['_all'] ) ? (int) $versions['_all'] : 1;
		$own      = isset( $versions[ $apartment_id ] ) ? (int) $versions[ $apartment_id ] : 1;
		return $global * 100000 + $own;
	}

	/**
	 * Invalidates cached availability.
	 *
	 * @param int|null $apartment_id Property id, null for all.
	 * @return void
	 */
	public static function purge( $apartment_id = null ) {
		$versions         = get_option( self::OPTION_VERSIONS, array() );
		$versions         = is_array( $versions ) ? $versions : array();
		$key              = null === $apartment_id ? '_all' : (int) $apartment_id;
		$versions[ $key ] = ( isset( $versions[ $key ] ) ? (int) $versions[ $key ] : 1 ) + 1;
		if ( $versions[ $key ] > 90000 ) {
			$versions[ $key ] = 2;
		}
		update_option( self::OPTION_VERSIONS, $versions, false );
		/**
		 * Fires after availability caches were invalidated.
		 *
		 * @param int|null $apartment_id Property id or null for all.
		 */
		do_action( 'ostal_availability_purged', $apartment_id );
	}

	/**
	 * Cache lifetime in seconds.
	 *
	 * @return int
	 */
	private static function ttl() {
		return max( 60, (int) Settings::get( 'cache_ttl', 900 ) );
	}

	/**
	 * Returns calendar days for a property.
	 *
	 * @param int    $apartment_id Property id.
	 * @param string $start        Y-m-d.
	 * @param string $end          Y-m-d (inclusive).
	 * @return array|WP_Error ['currency' => 'EUR', 'days' => [ 'Y-m-d' => [available, price|null, minStay|null] ]]
	 */
	public static function calendar( $apartment_id, $start, $end ) {
		$apartment_id = absint( $apartment_id );
		if ( ! $apartment_id || ! Properties::get( $apartment_id ) ) {
			return new WP_Error( 'ostal_unknown_property', __( 'Unknown property.', 'ostal-for-smoobu' ), array( 'status' => 404 ) );
		}
		if ( ! self::is_date( $start ) || ! self::is_date( $end ) || $end < $start ) {
			return new WP_Error( 'ostal_bad_dates', __( 'Invalid dates.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}

		$tz          = new \DateTimeZone( 'UTC' );
		$first_month = new \DateTimeImmutable( substr( $start, 0, 7 ) . '-01', $tz );
		$last_month  = new \DateTimeImmutable( substr( $end, 0, 7 ) . '-01', $tz );
		$min_month   = new \DateTimeImmutable( substr( self::today(), 0, 7 ) . '-01', $tz );
		$max_month   = $min_month->modify( '+24 months' );
		if ( $first_month < $min_month ) {
			$first_month = $min_month;
		}
		if ( $last_month > $max_month ) {
			$last_month = $max_month;
		}
		if ( $last_month < $first_month ) {
			return array(
				'currency' => self::currency( $apartment_id ),
				'days'     => array(),
			);
		}

		$version = self::version( $apartment_id );
		$months  = array();
		$missing = array();
		for ( $m = $first_month; $m <= $last_month; $m = $m->modify( '+1 month' ) ) {
			$ym            = $m->format( 'Ym' );
			$cached        = get_transient( 'ostal_r_' . $apartment_id . '_' . $version . '_' . $ym );
			$months[ $ym ] = is_array( $cached ) ? $cached : null;
			if ( null === $months[ $ym ] ) {
				$missing[] = $m;
			}
			if ( count( $months ) > 25 ) {
				break;
			}
		}

		if ( $missing ) {
			$fetched = self::fetch_months( $apartment_id, $missing );
			if ( is_wp_error( $fetched ) ) {
				return $fetched;
			}
			foreach ( $fetched as $ym => $days ) {
				$months[ $ym ] = $days;
				set_transient( 'ostal_r_' . $apartment_id . '_' . $version . '_' . $ym, $days, self::ttl() );
			}
		}

		$days = array();
		foreach ( $months as $month_days ) {
			if ( ! is_array( $month_days ) ) {
				continue;
			}
			foreach ( $month_days as $date => $row ) {
				if ( $date >= $start && $date <= $end ) {
					$days[ $date ] = $row;
				}
			}
		}
		ksort( $days );

		return array(
			'currency' => self::currency( $apartment_id ),
			'days'     => $days,
		);
	}

	/**
	 * Fetches rates for a list of months (contiguous range, chunked by 6 months).
	 *
	 * @param int                  $apartment_id Property id.
	 * @param \DateTimeImmutable[] $months       Month starts.
	 * @return array|WP_Error Ym => days.
	 */
	private static function fetch_months( $apartment_id, array $months ) {
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$out    = array();
		$chunks = array_chunk( $months, 6 );
		foreach ( $chunks as $chunk ) {
			$from = reset( $chunk );
			$to   = end( $chunk );
			$resp = $client->rates( array( $apartment_id ), $from->format( 'Y-m-d' ), $to->modify( 'last day of this month' )->format( 'Y-m-d' ) );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$data = isset( $resp['data'][ $apartment_id ] ) && is_array( $resp['data'][ $apartment_id ] ) ? $resp['data'][ $apartment_id ] : array();
			if ( ! $data && isset( $resp['data'][ (string) $apartment_id ] ) && is_array( $resp['data'][ (string) $apartment_id ] ) ) {
				$data = $resp['data'][ (string) $apartment_id ];
			}
			foreach ( $chunk as $month ) {
				$ym   = $month->format( 'Ym' );
				$days = array();
				$last = (int) $month->format( 't' );
				for ( $d = 1; $d <= $last; $d++ ) {
					$date = $month->format( 'Y-m-' ) . str_pad( (string) $d, 2, '0', STR_PAD_LEFT );
					$row  = isset( $data[ $date ] ) && is_array( $data[ $date ] ) ? $data[ $date ] : null;
					if ( null === $row ) {
						$days[ $date ] = array( 0, null, null );
						continue;
					}
					$days[ $date ] = array(
						! empty( $row['available'] ) && (int) $row['available'] > 0 ? 1 : 0,
						isset( $row['price'] ) && is_numeric( $row['price'] ) ? (float) $row['price'] : null,
						isset( $row['min_length_of_stay'] ) && is_numeric( $row['min_length_of_stay'] ) ? (int) $row['min_length_of_stay'] : null,
					);
				}
				$out[ $ym ] = $days;
			}
		}
		return $out;
	}

	/**
	 * Currency for a property.
	 *
	 * @param int $apartment_id Property id.
	 * @return string
	 */
	public static function currency( $apartment_id ) {
		$p = Properties::get( $apartment_id );
		return $p && ! empty( $p['currency'] ) ? $p['currency'] : 'EUR';
	}

	/**
	 * Validates a stay request.
	 *
	 * @param int    $apartment_id Property id.
	 * @param string $arrival      Y-m-d.
	 * @param string $departure    Y-m-d.
	 * @param int    $guests       Guests.
	 * @return true|WP_Error
	 */
	public static function validate_stay( $apartment_id, $arrival, $departure, $guests ) {
		if ( ! Properties::get( $apartment_id ) ) {
			return new WP_Error( 'ostal_unknown_property', __( 'Unknown property.', 'ostal-for-smoobu' ), array( 'status' => 404 ) );
		}
		$enabled = Properties::enabled();
		if ( ! isset( $enabled[ (int) $apartment_id ] ) ) {
			return new WP_Error( 'ostal_disabled_property', __( 'This property cannot be booked online.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		if ( ! self::is_date( $arrival ) || ! self::is_date( $departure ) ) {
			return new WP_Error( 'ostal_bad_dates', __( 'Please choose your arrival and departure dates.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		if ( $arrival < self::today() ) {
			return new WP_Error( 'ostal_past_date', __( 'The arrival date is in the past.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		if ( $departure <= $arrival ) {
			return new WP_Error( 'ostal_bad_range', __( 'The departure date must be after the arrival date.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		$max = (int) Settings::get( 'max_nights', 60 );
		if ( $max > 0 && self::nights( $arrival, $departure ) > $max ) {
			/* translators: %d: maximum number of nights. */
			return new WP_Error( 'ostal_too_long', sprintf( __( 'Online bookings are limited to %d nights. Please contact us for longer stays.', 'ostal-for-smoobu' ), $max ), array( 'status' => 400 ) );
		}
		if ( $guests < 1 ) {
			return new WP_Error( 'ostal_no_guests', __( 'Please indicate the number of guests.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		$cap = Properties::max_guests( $apartment_id );
		if ( $cap > 0 && $guests > $cap ) {
			/* translators: %d: maximum number of guests. */
			return new WP_Error( 'ostal_too_many_guests', sprintf( _n( 'This accommodation hosts up to %d guest.', 'This accommodation hosts up to %d guests.', $cap, 'ostal-for-smoobu' ), $cap ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Asks Smoobu whether a stay is bookable and at what price.
	 *
	 * @param int    $apartment_id Property id.
	 * @param string $arrival      Y-m-d.
	 * @param string $departure    Y-m-d.
	 * @param int    $guests       Guests.
	 * @param array  $extra        Extra data (e.g. 'coupon'); used by add-ons.
	 * @param bool   $fresh        Skip the short-lived cache.
	 * @return array|WP_Error
	 */
	public static function quote( $apartment_id, $arrival, $departure, $guests, array $extra = array(), $fresh = false ) {
		$apartment_id = absint( $apartment_id );
		$guests       = absint( $guests );
		$valid        = self::validate_stay( $apartment_id, $arrival, $departure, $guests );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$coupon    = isset( $extra['coupon'] ) ? sanitize_text_field( (string) $extra['coupon'] ) : '';
		$cache_key = 'ostal_q_' . md5( wp_json_encode( array( $apartment_id, $arrival, $departure, $guests, $coupon, self::version( $apartment_id ) ) ) );
		$quote     = $fresh ? false : get_transient( $cache_key );

		if ( ! is_array( $quote ) ) {
			$customer = Settings::customer_id();
			if ( ! $customer ) {
				$account = Admin\Admin::refresh_account();
				if ( is_wp_error( $account ) ) {
					return $account;
				}
				$customer = Settings::customer_id();
			}
			$client = Client::from_settings();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$resp = $client->check_availability( $arrival, $departure, array( $apartment_id ), $customer, $guests, '' !== $coupon ? $coupon : null );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			$quote = self::parse_availability( $resp, $apartment_id );
			set_transient( $cache_key, $quote, 120 );
		}

		$quote['apartment'] = $apartment_id;
		$quote['arrival']   = $arrival;
		$quote['departure'] = $departure;
		$quote['guests']    = $guests;
		$quote['nights']    = self::nights( $arrival, $departure );
		if ( ! empty( $quote['available'] ) ) {
			$quote['total']           = (float) $quote['price'];
			$quote['price_formatted'] = ostal_format_price( $quote['total'], $quote['currency'] );
		}

		/**
		 * Filters a quote (add-ons can add extras, coupons…).
		 *
		 * @param array $quote Quote.
		 * @param array $extra Extra request data.
		 */
		$quote = (array) apply_filters( 'ostal_quote', $quote, $extra );
		if ( ! empty( $quote['available'] ) ) {
			if ( (float) $quote['total'] <= 0 ) {
				// No price in Smoobu for these dates (prices kept on the channels only): the host confirms it.
				$quote['price_on_request'] = true;
				$quote['total_formatted']  = __( 'Price confirmed by the host', 'ostal-for-smoobu' );
				$quote['price_formatted']  = $quote['total_formatted'];
			} else {
				$quote['total_formatted'] = ostal_format_price( $quote['total'], $quote['currency'] );
			}
		}
		return $quote;
	}

	/**
	 * Converts the availability response for one property.
	 *
	 * @param array $resp         API response.
	 * @param int   $apartment_id Property id.
	 * @return array
	 */
	public static function parse_availability( array $resp, $apartment_id ) {
		$available_ids = isset( $resp['availableApartments'] ) && is_array( $resp['availableApartments'] ) ? array_map( 'intval', $resp['availableApartments'] ) : array();
		$currency      = self::currency( $apartment_id );

		if ( in_array( (int) $apartment_id, $available_ids, true ) ) {
			$price_row = isset( $resp['prices'][ $apartment_id ] ) ? $resp['prices'][ $apartment_id ] : ( isset( $resp['prices'][ (string) $apartment_id ] ) ? $resp['prices'][ (string) $apartment_id ] : array() );
			if ( isset( $price_row['currency'] ) && '' !== $price_row['currency'] ) {
				$currency = strtoupper( (string) $price_row['currency'] );
			}
			return array(
				'available' => true,
				'price'     => isset( $price_row['price'] ) ? (float) $price_row['price'] : 0.0,
				'currency'  => $currency,
			);
		}

		$error = isset( $resp['errorMessages'][ $apartment_id ] ) ? $resp['errorMessages'][ $apartment_id ] : ( isset( $resp['errorMessages'][ (string) $apartment_id ] ) ? $resp['errorMessages'][ (string) $apartment_id ] : array() );
		$code  = isset( $error['errorCode'] ) ? (int) $error['errorCode'] : 0;

		return array(
			'available' => false,
			'code'      => $code,
			'currency'  => $currency,
			'message'   => self::error_message( $code, is_array( $error ) ? $error : array() ),
		);
	}

	/**
	 * Human-readable message for an availability error code.
	 *
	 * @param int   $code  Smoobu error code.
	 * @param array $error Error payload.
	 * @return string
	 */
	public static function error_message( $code, array $error ) {
		switch ( (int) $code ) {
			case 400:
				$n = isset( $error['numberOfGuest'] ) ? (int) $error['numberOfGuest'] : 0;
				return $n
					/* translators: %d: maximum number of guests. */
					? sprintf( _n( 'This accommodation hosts up to %d guest.', 'This accommodation hosts up to %d guests.', $n, 'ostal-for-smoobu' ), $n )
					: __( 'Too many guests for this accommodation.', 'ostal-for-smoobu' );
			case 401:
				$n = isset( $error['minimumLengthOfStay'] ) ? (int) $error['minimumLengthOfStay'] : 0;
				return $n
					/* translators: %d: minimum number of nights. */
					? sprintf( _n( 'The minimum stay for these dates is %d night.', 'The minimum stay for these dates is %d nights.', $n, 'ostal-for-smoobu' ), $n )
					: __( 'The stay is too short for these dates.', 'ostal-for-smoobu' );
			case 402:
				return __( 'Arrival is not possible on this day of the week. Please choose another arrival date.', 'ostal-for-smoobu' );
			case 403:
				$n = isset( $error['leadTime'] ) ? (int) $error['leadTime'] : 0;
				return $n
					/* translators: %d: number of days. */
					? sprintf( _n( 'Online bookings must be made at least %d day in advance.', 'Online bookings must be made at least %d days in advance.', $n, 'ostal-for-smoobu' ), $n )
					: __( 'This arrival date is too soon to be booked online.', 'ostal-for-smoobu' );
			case 404:
				return __( 'These dates would leave too short a gap between two stays. Please adjust your dates.', 'ostal-for-smoobu' );
			default:
				return __( 'These dates are not available.', 'ostal-for-smoobu' );
		}
	}
}
