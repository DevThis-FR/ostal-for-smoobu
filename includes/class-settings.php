<?php
/**
 * Settings storage.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION        = 'ostal_settings';
	const OPTION_KEY    = 'ostal_api_key';
	const OPTION_SECRET = 'ostal_api_secret';
	const OPTION_USER   = 'ostal_account';

	/**
	 * Runtime cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'booking_mode'     => 'request',
			'channel_id'       => 70,
			'host_email'       => get_option( 'admin_email' ),
			'guest_emails'     => 1,
			'require_phone'    => 0,
			'collect_address'  => 0,
			'max_nights'       => 60,
			'show_prices'      => 1,
			'months'           => 2,
			'color_accent'     => '#2f6f5e',
			'color_available'  => '#ffffff',
			'color_booked'     => '#ece7df',
			'color_text'       => '#1f2328',
			'radius'           => 8,
			'cache_ttl'        => 900,
			'engine_url'       => '',
			'engine_consent'   => 1,
			'terms_url'        => '',
			'retention_days'   => 730,
			'delete_on_remove' => 0,
			'debug_log'        => 0,
		);
		return (array) apply_filters( 'ostal_default_settings', $defaults );
	}

	/**
	 * Adds missing defaults without overwriting existing values.
	 *
	 * @return void
	 */
	public static function ensure_defaults() {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		update_option( self::OPTION, array_merge( self::defaults(), $current ), false );
		self::$cache = null;
	}

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Default when missing.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Saves several settings (already sanitized).
	 *
	 * @param array $values Values.
	 * @return void
	 */
	public static function update( array $values ) {
		$all = array_merge( self::all(), $values );
		update_option( self::OPTION, $all, false );
		self::$cache = null;
	}

	/**
	 * Clears the runtime cache (used after option updates).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Returns the API key (constant first).
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'OSTAL_API_KEY' ) && '' !== (string) OSTAL_API_KEY ) {
			return trim( (string) OSTAL_API_KEY );
		}
		return trim( (string) get_option( self::OPTION_KEY, '' ) );
	}

	/**
	 * Returns the API secret (constant first).
	 *
	 * @return string
	 */
	public static function api_secret() {
		if ( defined( 'OSTAL_API_SECRET' ) && '' !== (string) OSTAL_API_SECRET ) {
			return trim( (string) OSTAL_API_SECRET );
		}
		return trim( Crypto::decrypt( get_option( self::OPTION_SECRET, '' ) ) );
	}

	/**
	 * Whether credentials come from wp-config.php constants.
	 *
	 * @return bool
	 */
	public static function credentials_from_constants() {
		return defined( 'OSTAL_API_KEY' ) && defined( 'OSTAL_API_SECRET' );
	}

	/**
	 * Stores credentials.
	 *
	 * @param string      $key    API key.
	 * @param string|null $secret API secret, null to keep the current one.
	 * @return void
	 */
	public static function save_credentials( $key, $secret = null ) {
		update_option( self::OPTION_KEY, trim( (string) $key ), false );
		if ( null !== $secret ) {
			update_option( self::OPTION_SECRET, Crypto::encrypt( trim( (string) $secret ) ), false );
		}
		delete_option( self::OPTION_USER );
	}

	/**
	 * Whether credentials are present.
	 *
	 * @return bool
	 */
	public static function has_credentials() {
		return '' !== self::api_key() && '' !== self::api_secret();
	}

	/**
	 * Account information from GET /api/me.
	 *
	 * @return array
	 */
	public static function account() {
		$account = get_option( self::OPTION_USER, array() );
		return is_array( $account ) ? $account : array();
	}

	/**
	 * Smoobu user id, required by the availability endpoint.
	 *
	 * @return int
	 */
	public static function customer_id() {
		$account = self::account();
		return isset( $account['id'] ) ? (int) $account['id'] : 0;
	}

	/**
	 * Booking modes available.
	 *
	 * @return array mode => label
	 */
	public static function booking_modes() {
		$modes = array(
			'request' => __( 'Booking request (you confirm each request)', 'ostal-for-smoobu' ),
			'instant' => __( 'Instant reservation in Smoobu (payment handled offline)', 'ostal-for-smoobu' ),
		);
		return (array) apply_filters( 'ostal_booking_modes', $modes );
	}
}
