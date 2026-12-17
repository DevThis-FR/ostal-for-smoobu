<?php
/**
 * REST API routes used by the front-end widgets and by Smoobu.
 *
 * @package Ostal
 */

namespace Ostal;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Rest.
 */
class Rest {

	const NS = 'ostal/v1';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers routes. Public routes are read-only or protected by the
	 * proof-of-work challenge, rate limits and server-side validation.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'apartment' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'start'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'end'       => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/quote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'quote' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/challenge',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'challenge' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_booking' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/bookings/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'booking_status' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'key' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/webhook/(?P<token>[A-Za-z0-9]{32})',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( Webhook::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Switches to the page language sent by the widget (REST requests do not
	 * carry the language of multilingual plugins), so messages match the page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	private static function localize( WP_REST_Request $request ) {
		$locale = (string) $request->get_param( 'locale' );
		if ( '' === $locale ) {
			$body   = $request->get_json_params();
			$locale = is_array( $body ) && isset( $body['locale'] ) && is_string( $body['locale'] ) ? $body['locale'] : '';
		}
		if ( ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z]+)?$/', $locale ) || determine_locale() === $locale ) {
			return;
		}
		if ( switch_to_locale( $locale ) ) {
			return;
		}
		// The WordPress core language pack is not installed: still load the plugin's own language pack.
		$filter = static function () use ( $locale ) {
			return $locale;
		};
		add_filter( 'locale', $filter );
		add_filter( 'determine_locale', $filter );
		unload_textdomain( 'ostal-for-smoobu', true );
		load_textdomain( 'ostal-for-smoobu', WP_LANG_DIR . '/plugins/ostal-for-smoobu-' . $locale . '.mo', $locale );
		/**
		 * Fires when the request language was forced for an Ostal REST call (add-ons reload their translations).
		 *
		 * @param string $locale Locale.
		 */
		do_action( 'ostal_locale_forced', $locale );
	}

	/**
	 * Adds no-cache headers to a response.
	 *
	 * @param mixed $data   Data.
	 * @param int   $status Status.
	 * @return WP_REST_Response
	 */
	private static function nocache( $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Error helper keeping the HTTP status.
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error
	 */
	private static function error( WP_Error $error ) {
		if ( in_array( $error->get_error_code(), array( 'ostal_api_error', 'ostal_http_error', 'ostal_bad_json', 'ostal_no_credentials' ), true ) ) {
			// Upstream details (e.g. a 401 from Smoobu) stay in the admin log, never shown to visitors.
			return new WP_Error( $error->get_error_code(), __( 'Live availability is temporarily unavailable. Please try again later or contact us.', 'ostal-for-smoobu' ), array( 'status' => 502 ) );
		}
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || empty( $data['status'] ) ) {
			$error->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => 400 ) ) );
		}
		return $error;
	}

	/**
	 * GET /availability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function availability( WP_REST_Request $request ) {
		if ( ! Spam::allow( 'availability', 300, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', __( 'Too many requests. Please wait a moment.', 'ostal-for-smoobu' ), array( 'status' => 429 ) );
		}
		$apartment = (int) $request->get_param( 'apartment' );
		$enabled   = Properties::enabled();
		if ( ! isset( $enabled[ $apartment ] ) ) {
			return new WP_Error( 'ostal_unknown_property', __( 'Unknown property.', 'ostal-for-smoobu' ), array( 'status' => 404 ) );
		}
		$result = Availability::calendar( $apartment, (string) $request->get_param( 'start' ), (string) $request->get_param( 'end' ) );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		if ( ! Settings::get( 'show_prices', 1 ) && ! apply_filters( 'ostal_expose_daily_prices', false ) ) {
			foreach ( $result['days'] as $date => $row ) {
				$result['days'][ $date ][1] = null;
			}
		}
		$response = new WP_REST_Response(
			array(
				'apartment' => $apartment,
				'currency'  => $result['currency'],
				'today'     => Availability::today(),
				'days'      => $result['days'],
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/**
	 * POST /quote.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function quote( WP_REST_Request $request ) {
		self::localize( $request );
		if ( ! Spam::allow( 'quote', 60, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', __( 'Too many requests. Please wait a moment.', 'ostal-for-smoobu' ), array( 'status' => 429 ) );
		}
		$p      = $request->get_json_params();
		$p      = is_array( $p ) ? $p : $request->get_params();
		$guests = absint( isset( $p['adults'] ) ? $p['adults'] : 1 ) + absint( isset( $p['children'] ) ? $p['children'] : 0 );
		$extra  = array();
		foreach ( (array) apply_filters( 'ostal_quote_extra_keys', array( 'coupon' ) ) as $k ) {
			if ( isset( $p[ $k ] ) ) {
				$extra[ $k ] = $p[ $k ];
			}
		}
		$quote = Availability::quote(
			isset( $p['apartment'] ) ? absint( $p['apartment'] ) : 0,
			isset( $p['arrival'] ) ? sanitize_text_field( (string) $p['arrival'] ) : '',
			isset( $p['departure'] ) ? sanitize_text_field( (string) $p['departure'] ) : '',
			max( 1, $guests ),
			$extra
		);
		if ( is_wp_error( $quote ) ) {
			$data = $quote->get_error_data();
			if ( is_array( $data ) && isset( $data['status'] ) && in_array( (int) $data['status'], array( 400, 404 ), true ) ) {
				// Invalid stays are a normal answer for the widget, not an HTTP failure.
				return self::nocache(
					array(
						'available' => false,
						'code'      => $quote->get_error_code(),
						'message'   => $quote->get_error_message(),
					)
				);
			}
			return self::error( $quote );
		}
		return self::nocache( self::public_quote( $quote ) );
	}

	/**
	 * Strips internal fields from a quote.
	 *
	 * @param array $quote Quote.
	 * @return array
	 */
	private static function public_quote( array $quote ) {
		$allowed = (array) apply_filters( 'ostal_public_quote_keys', array( 'available', 'message', 'code', 'nights', 'currency', 'price', 'price_formatted', 'total', 'total_formatted', 'lines', 'deposit', 'deposit_formatted', 'arrival', 'departure', 'guests', 'price_on_request' ) );
		return array_intersect_key( $quote, array_flip( $allowed ) );
	}

	/**
	 * GET /challenge.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function challenge() {
		if ( ! Spam::allow( 'challenge', 30, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', __( 'Too many requests. Please wait a moment.', 'ostal-for-smoobu' ), array( 'status' => 429 ) );
		}
		return self::nocache( Spam::challenge() );
	}

	/**
	 * POST /bookings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_booking( WP_REST_Request $request ) {
		self::localize( $request );
		$p = $request->get_json_params();
		$p = is_array( $p ) ? $p : $request->get_body_params();

		// Honeypot: real visitors never fill this hidden field.
		if ( ! empty( $p['website'] ) ) {
			return self::nocache(
				array(
					'status'  => 'request',
					'message' => __( 'Thank you! Your request has been sent.', 'ostal-for-smoobu' ),
				)
			);
		}
		if ( ! Spam::allow( 'booking', 12, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', __( 'Too many booking attempts. Please try again later or contact us.', 'ostal-for-smoobu' ), array( 'status' => 429 ) );
		}
		$pow = Spam::verify( isset( $p['altcha'] ) ? $p['altcha'] : null );
		if ( is_wp_error( $pow ) ) {
			return $pow;
		}
		$result = Bookings::submit( $p );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		return self::nocache( $result );
	}

	/**
	 * GET /bookings/{id}/status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function booking_status( WP_REST_Request $request ) {
		self::localize( $request );
		if ( ! Spam::allow( 'status', 120, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', __( 'Too many requests. Please wait a moment.', 'ostal-for-smoobu' ), array( 'status' => 429 ) );
		}
		$id  = (int) $request->get_param( 'id' );
		$key = (string) $request->get_param( 'key' );
		$b   = Bookings::get( $id );
		if ( ! $b || '' === $b['key'] || ! hash_equals( $b['key'], $key ) ) {
			return new WP_Error( 'ostal_not_found', __( 'Booking not found.', 'ostal-for-smoobu' ), array( 'status' => 404 ) );
		}
		/**
		 * Lets add-ons refresh a pending booking (e.g. check a payment) before reporting it.
		 * Only fires for a valid booking key.
		 *
		 * @param int $id Booking id.
		 */
		do_action( 'ostal_before_public_status', $id );
		$status = Bookings::public_status( $id, $key );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		return self::nocache( $status );
	}
}
