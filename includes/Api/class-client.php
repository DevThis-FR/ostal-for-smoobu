<?php
/**
 * Smoobu API client with HMAC-SHA256 request signing.
 *
 * @package Ostal
 */

namespace Ostal\Api;

use Ostal\Logger;
use Ostal\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for https://login.smoobu.com.
 *
 * Every request carries X-API-Key, X-Timestamp, X-Nonce and X-Signature, the
 * signature being base64(HMAC-SHA256(secret, canonical)) where canonical is:
 * METHOD \n PATH \n SORTED_QUERY \n TIMESTAMP \n NONCE \n SHA256_HEX(BODY) \n API_KEY
 */
class Client {

	const DEFAULT_BASE = 'https://login.smoobu.com';

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * API secret.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Base URL without trailing slash.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Constructor.
	 *
	 * @param string      $key    API key.
	 * @param string      $secret API secret.
	 * @param string|null $base   Base URL (tests, proxies).
	 */
	public function __construct( $key, $secret, $base = null ) {
		$this->key    = (string) $key;
		$this->secret = (string) $secret;
		if ( null === $base ) {
			$base = defined( 'OSTAL_API_BASE' ) ? (string) OSTAL_API_BASE : self::DEFAULT_BASE;
		}
		$this->base = untrailingslashit( (string) apply_filters( 'ostal_api_base_url', $base ) );
	}

	/**
	 * Client built from saved settings.
	 *
	 * @return Client|WP_Error
	 */
	public static function from_settings() {
		if ( ! Settings::has_credentials() ) {
			return new WP_Error( 'ostal_no_credentials', __( 'Smoobu API key and secret are not configured.', 'ostal-for-smoobu' ) );
		}
		return new self( Settings::api_key(), Settings::api_secret() );
	}

	/**
	 * RFC 3986 encodes a query and sorts it by key (stable for repeated keys).
	 *
	 * @param array $query List of [key, value] pairs or an associative array.
	 * @return string
	 */
	public static function canonical_query( array $query ) {
		$pairs = array();
		foreach ( self::flatten_query( $query ) as $index => $pair ) {
			$pairs[] = array( rawurlencode( (string) $pair[0] ), rawurlencode( (string) $pair[1] ), $index );
		}
		usort(
			$pairs,
			static function ( $a, $b ) {
				$cmp = strcmp( $a[0], $b[0] );
				return 0 !== $cmp ? $cmp : $a[2] - $b[2];
			}
		);
		return implode(
			'&',
			array_map(
				static function ( $p ) {
					return $p[0] . '=' . $p[1];
				},
				$pairs
			)
		);
	}

	/**
	 * Flattens `['apartments' => [1,2]]` into `[['apartments[]',1],['apartments[]',2]]`.
	 *
	 * @param array $query Query.
	 * @return array
	 */
	private static function flatten_query( array $query ) {
		$out = array();
		foreach ( $query as $key => $value ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $item ) {
					$out[] = array( $key . '[]', is_bool( $item ) ? ( $item ? 'true' : 'false' ) : $item );
				}
			} elseif ( null !== $value ) {
				$out[] = array( $key, is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $value );
			}
		}
		return $out;
	}

	/**
	 * Builds the string to sign.
	 *
	 * @param string $method    HTTP method.
	 * @param string $path      Path starting with `/`.
	 * @param string $query     Canonical query.
	 * @param string $timestamp ISO 8601 UTC timestamp.
	 * @param string $nonce     UUID v4.
	 * @param string $body      Raw body.
	 * @param string $key       API key.
	 * @return string
	 */
	public static function canonical_string( $method, $path, $query, $timestamp, $nonce, $body, $key ) {
		return implode(
			"\n",
			array(
				strtoupper( $method ),
				$path,
				$query,
				$timestamp,
				$nonce,
				hash( 'sha256', (string) $body ),
				$key,
			)
		);
	}

	/**
	 * Signs a canonical string.
	 *
	 * @param string $canonical Canonical string.
	 * @param string $secret    Secret.
	 * @return string Base64 signature.
	 */
	public static function sign( $canonical, $secret ) {
		return base64_encode( hash_hmac( 'sha256', $canonical, $secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by the Smoobu signature scheme.
	}

	/**
	 * Performs a signed request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path, e.g. `/api/apartments`.
	 * @param array      $query  Query parameters.
	 * @param array|null $body   JSON body.
	 * @param int        $retry  Internal retry counter.
	 * @return array|WP_Error Decoded JSON (empty array for empty bodies).
	 */
	public function request( $method, $path, array $query = array(), $body = null, $retry = 0 ) {
		$method    = strtoupper( $method );
		$canonical = self::canonical_query( $query );
		$raw_body  = null === $body ? '' : (string) wp_json_encode( $body );
		$timestamp = gmdate( 'Y-m-d\TH:i:s\Z' );
		$nonce     = wp_generate_uuid4();
		$signature = self::sign( self::canonical_string( $method, $path, $canonical, $timestamp, $nonce, $raw_body, $this->key ), $this->secret );

		$headers = array(
			'Accept'        => 'application/json',
			'X-API-Key'     => $this->key,
			'X-Timestamp'   => $timestamp,
			'X-Nonce'       => $nonce,
			'X-Signature'   => $signature,
			'Cache-Control' => 'no-cache',
		);
		if ( '' !== $raw_body ) {
			$headers['Content-Type'] = 'application/json';
		}

		$url   = $this->base . $path . ( '' !== $canonical ? '?' . $canonical : '' );
		$start = microtime( true );

		$response = wp_remote_request(
			$url,
			array(
				'method'      => $method,
				'headers'     => $headers,
				'body'        => '' !== $raw_body ? $raw_body : null,
				'timeout'     => (int) apply_filters( 'ostal_api_timeout', 15 ),
				'redirection' => 0,
				'user-agent'  => 'Ostal/' . OSTAL_VERSION . '; ' . home_url( '/' ),
			)
		);

		$elapsed = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			Logger::log( $method, $path, 0, $elapsed, $response->get_error_message() );
			if ( 0 === $retry && 'GET' === $method ) {
				return $this->request( $method, $path, $query, $body, 1 );
			}
			return new WP_Error( 'ostal_http_error', __( 'Smoobu could not be reached. Please try again in a moment.', 'ostal-for-smoobu' ), array( 'detail' => $response->get_error_message() ) );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$content = (string) wp_remote_retrieve_body( $response );
		$data    = '' === $content ? array() : json_decode( $content, true );

		if ( 429 === $code && 0 === $retry ) {
			$reset = (int) wp_remote_retrieve_header( $response, 'x-ratelimit-retry-after' );
			$wait  = $reset > time() ? $reset - time() : 1;
			Logger::log( $method, $path, $code, $elapsed, 'rate limited' );
			if ( $wait <= 3 ) {
				sleep( $wait );
				return $this->request( $method, $path, $query, $body, 1 );
			}
		}

		if ( $code >= 500 && 0 === $retry && 'GET' === $method ) {
			Logger::log( $method, $path, $code, $elapsed, 'server error, retrying' );
			return $this->request( $method, $path, $query, $body, 1 );
		}

		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			if ( is_array( $data ) ) {
				if ( isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
					$detail = $data['detail'];
				} elseif ( isset( $data['title'] ) && is_string( $data['title'] ) ) {
					$detail = $data['title'];
				} elseif ( isset( $data['error_description'] ) ) {
					$detail = (string) $data['error_description'];
				}
			}
			Logger::log( $method, $path, $code, $elapsed, $detail );
			if ( 401 === $code ) {
				$message = __( 'Smoobu rejected the credentials. Check the API key and secret (Smoobu > Settings > Advanced > API Keys) and that your server clock is correct.', 'ostal-for-smoobu' );
			} elseif ( 429 === $code ) {
				$message = __( 'Smoobu rate limit reached. Please try again in a minute.', 'ostal-for-smoobu' );
			} else {
				/* translators: 1: HTTP status code, 2: error detail. */
				$message = sprintf( __( 'Smoobu returned an error (%1$d): %2$s', 'ostal-for-smoobu' ), $code, '' !== $detail ? $detail : __( 'unknown error', 'ostal-for-smoobu' ) );
			}
			return new WP_Error(
				'ostal_api_error',
				$message,
				array(
					'status' => $code,
					'body'   => is_array( $data ) ? $data : null,
				)
			);
		}

		Logger::log( $method, $path, $code, $elapsed );

		if ( null === $data && '' !== $content ) {
			return new WP_Error( 'ostal_bad_json', __( 'Smoobu returned an unexpected response.', 'ostal-for-smoobu' ) );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * GET /api/me.
	 *
	 * @return array|WP_Error
	 */
	public function me() {
		return $this->request( 'GET', '/api/me' );
	}

	/**
	 * GET /api/apartments.
	 *
	 * @return array|WP_Error
	 */
	public function apartments() {
		return $this->request( 'GET', '/api/apartments' );
	}

	/**
	 * GET /api/apartments/{id}.
	 *
	 * @param int $id Apartment id.
	 * @return array|WP_Error
	 */
	public function apartment( $id ) {
		return $this->request( 'GET', '/api/apartments/' . absint( $id ) );
	}

	/**
	 * GET /api/rates.
	 *
	 * @param int[]  $apartment_ids Apartment ids.
	 * @param string $start         Y-m-d.
	 * @param string $end           Y-m-d.
	 * @return array|WP_Error
	 */
	public function rates( array $apartment_ids, $start, $end ) {
		$ids = array_values( array_unique( array_map( 'absint', $apartment_ids ) ) );
		sort( $ids );
		return $this->request(
			'GET',
			'/api/rates',
			array(
				'apartments' => $ids,
				'start_date' => $start,
				'end_date'   => $end,
			)
		);
	}

	/**
	 * POST /booking/checkApartmentAvailability.
	 *
	 * @param string      $arrival     Y-m-d.
	 * @param string      $departure   Y-m-d.
	 * @param int[]       $apartments  Apartment ids (empty = all).
	 * @param int         $customer_id Smoobu user id.
	 * @param int|null    $guests      Number of guests.
	 * @param string|null $discount    Discount code.
	 * @return array|WP_Error
	 */
	public function check_availability( $arrival, $departure, array $apartments, $customer_id, $guests = null, $discount = null ) {
		$body = array(
			'arrivalDate'   => $arrival,
			'departureDate' => $departure,
			'apartments'    => array_values( array_map( 'absint', $apartments ) ),
			'customerId'    => (int) $customer_id,
		);
		if ( null !== $guests ) {
			$body['guests'] = (int) $guests;
		}
		if ( null !== $discount && '' !== $discount ) {
			$body['discountCode'] = (string) $discount;
		}
		return $this->request( 'POST', '/booking/checkApartmentAvailability', array(), $body );
	}

	/**
	 * POST /api/reservations.
	 *
	 * @param array $data Reservation fields.
	 * @return array|WP_Error
	 */
	public function create_reservation( array $data ) {
		return $this->request( 'POST', '/api/reservations', array(), $data );
	}

	/**
	 * GET /api/reservations/{id}.
	 *
	 * @param int $id Reservation id.
	 * @return array|WP_Error
	 */
	public function get_reservation( $id ) {
		return $this->request( 'GET', '/api/reservations/' . absint( $id ) );
	}

	/**
	 * DELETE /api/reservations/{id} (cancels).
	 *
	 * @param int $id Reservation id.
	 * @return array|WP_Error
	 */
	public function cancel_reservation( $id ) {
		return $this->request( 'DELETE', '/api/reservations/' . absint( $id ) );
	}

	/**
	 * GET /api/addons or /api/addons/{apartmentId}.
	 *
	 * @param int|null $apartment_id Apartment id.
	 * @return array|WP_Error
	 */
	public function addons( $apartment_id = null ) {
		return $this->request( 'GET', '/api/addons' . ( $apartment_id ? '/' . absint( $apartment_id ) : '' ) );
	}

	/**
	 * GET /api/users/webhooks.
	 *
	 * @return array|WP_Error
	 */
	public function webhooks() {
		return $this->request( 'GET', '/api/users/webhooks' );
	}

	/**
	 * POST /api/users/webhooks.
	 *
	 * @param string $url HTTPS URL.
	 * @return array|WP_Error
	 */
	public function create_webhook( $url ) {
		return $this->request( 'POST', '/api/users/webhooks', array(), array( 'webhookUrl' => $url ) );
	}

	/**
	 * DELETE /api/users/webhooks/{id}.
	 *
	 * @param int $id Webhook id.
	 * @return array|WP_Error
	 */
	public function delete_webhook( $id ) {
		return $this->request( 'DELETE', '/api/users/webhooks/' . absint( $id ) );
	}
}
