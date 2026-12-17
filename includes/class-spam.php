<?php
/**
 * Spam protection: self-hosted proof-of-work challenge, honeypot and rate limits.
 *
 * No third-party captcha service is contacted: the visitor's browser solves a
 * small SHA-256 puzzle (ALTCHA-style), which bots submitting forms in bulk
 * have to pay for, while humans do not notice it.
 *
 * @package Ostal
 */

namespace Ostal;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Spam.
 */
class Spam {

	/**
	 * Signing key.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', 'ostal-pow|' . wp_salt( 'nonce' ) );
	}

	/**
	 * Issues a challenge.
	 *
	 * @return array
	 */
	public static function challenge() {
		$max       = (int) apply_filters( 'ostal_pow_max_number', 50000 );
		$max       = max( 1000, $max );
		$now       = time();
		$salt      = bin2hex( random_bytes( 12 ) ) . '?expires=' . ( $now + 20 * MINUTE_IN_SECONDS ) . '&issued=' . $now;
		$number    = random_int( (int) ( $max / 10 ), $max );
		$challenge = hash( 'sha256', $salt . $number );
		return array(
			'algorithm' => 'SHA-256',
			'challenge' => $challenge,
			'maxnumber' => $max,
			'salt'      => $salt,
			'signature' => hash_hmac( 'sha256', $challenge, self::key() ),
		);
	}

	/**
	 * Verifies a solved challenge.
	 *
	 * @param mixed $payload Solution: array with algorithm, challenge, number, salt, signature.
	 * @return true|WP_Error
	 */
	public static function verify( $payload ) {
		$fail = new WP_Error( 'ostal_spam_check', __( 'The anti-spam check failed. Please reload the page and try again.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );

		if ( ! apply_filters( 'ostal_pow_enabled', true ) ) {
			return true;
		}
		if ( ! is_array( $payload ) ) {
			return $fail;
		}
		foreach ( array( 'challenge', 'number', 'salt', 'signature' ) as $field ) {
			if ( ! isset( $payload[ $field ] ) || ! is_scalar( $payload[ $field ] ) ) {
				return $fail;
			}
		}
		$challenge = (string) $payload['challenge'];
		$salt      = (string) $payload['salt'];
		$number    = (string) $payload['number'];

		if ( ! ctype_digit( $number ) || ! hash_equals( hash_hmac( 'sha256', $challenge, self::key() ), (string) $payload['signature'] ) ) {
			return $fail;
		}
		if ( ! hash_equals( $challenge, hash( 'sha256', $salt . $number ) ) ) {
			return $fail;
		}
		$params = array();
		$query  = strpos( $salt, '?' ) !== false ? substr( $salt, strpos( $salt, '?' ) + 1 ) : '';
		parse_str( $query, $params );
		$expires = isset( $params['expires'] ) ? (int) $params['expires'] : 0;
		$issued  = isset( $params['issued'] ) ? (int) $params['issued'] : 0;
		$now     = time();
		if ( $expires < $now ) {
			return new WP_Error( 'ostal_spam_expired', __( 'The form has expired. Please reload the page and try again.', 'ostal-for-smoobu' ), array( 'status' => 400 ) );
		}
		$min_seconds = (int) apply_filters( 'ostal_min_fill_seconds', 3 );
		if ( $issued <= 0 || $now - $issued < $min_seconds ) {
			return $fail;
		}
		$used_key = 'ostal_pow_' . substr( $challenge, 0, 40 );
		if ( get_transient( $used_key ) ) {
			return $fail;
		}
		set_transient( $used_key, 1, max( 60, $expires - $now ) );
		return true;
	}

	/**
	 * Hashed client identifier for rate limiting (no raw IP stored).
	 *
	 * @return string
	 */
	public static function client_id() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the client IP used for rate limiting (e.g. behind a trusted proxy).
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'ostal_client_ip', $ip );
		return substr( hash_hmac( 'sha256', $ip, self::key() ), 0, 32 );
	}

	/**
	 * Counts a hit and tells whether the client is still under the limit.
	 *
	 * @param string $bucket Bucket name.
	 * @param int    $limit  Max hits per window.
	 * @param int    $window Window in seconds.
	 * @return bool
	 */
	public static function allow( $bucket, $limit, $window ) {
		$limit = (int) apply_filters( 'ostal_rate_limit', $limit, $bucket );
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'ostal_rl_' . sanitize_key( $bucket ) . '_' . self::client_id();
		$state = get_transient( $key );
		$now   = time();
		if ( ! is_array( $state ) || $state['until'] < $now ) {
			$state = array(
				'n'     => 0,
				'until' => $now + $window,
			);
		}
		++$state['n'];
		set_transient( $key, $state, max( 1, $state['until'] - $now ) );
		return $state['n'] <= $limit;
	}
}
