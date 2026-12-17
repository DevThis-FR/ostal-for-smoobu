<?php
/**
 * Minimal API call log (no personal data).
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Logger.
 */
class Logger {

	const OPTION     = 'ostal_log';
	const LAST_ERROR = 'ostal_last_error';
	const MAX        = 50;

	/**
	 * Records an API call.
	 *
	 * @param string $method  HTTP method.
	 * @param string $path    Path.
	 * @param int    $status  HTTP status (0 = network error).
	 * @param int    $ms      Duration.
	 * @param string $message Optional message.
	 * @return void
	 */
	public static function log( $method, $path, $status, $ms, $message = '' ) {
		$entry = array(
			't' => time(),
			'm' => $method,
			'p' => preg_replace( '/\d{4,}/', '{id}', (string) $path ),
			's' => (int) $status,
			'd' => (int) $ms,
			'e' => substr( wp_strip_all_tags( (string) $message ), 0, 300 ),
		);

		// Remember connectivity and authentication problems (not handled validation errors).
		if ( 0 === (int) $status || 401 === (int) $status || 403 === (int) $status || (int) $status >= 500 ) {
			update_option( self::LAST_ERROR, $entry, false );
		}

		if ( ! Settings::get( 'debug_log' ) ) {
			return;
		}
		$log   = get_option( self::OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $entry;
		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}
		update_option( self::OPTION, $log, false );
	}

	/**
	 * Returns log entries, newest first.
	 *
	 * @return array
	 */
	public static function entries() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? array_reverse( $log ) : array();
	}

	/**
	 * Clears the log.
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION );
		delete_option( self::LAST_ERROR );
	}
}
