<?php
/**
 * Site Health checks.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Site_Health.
 */
class Site_Health {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
	}

	/**
	 * Registers tests.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function tests( $tests ) {
		$tests['direct']['ostal_connection'] = array(
			'label' => __( 'Ostal: Smoobu connection', 'ostal-for-smoobu' ),
			'test'  => array( __CLASS__, 'test_connection' ),
		);
		$tests['direct']['ostal_webhook']    = array(
			'label' => __( 'Ostal: Smoobu webhook', 'ostal-for-smoobu' ),
			'test'  => array( __CLASS__, 'test_webhook' ),
		);
		return $tests;
	}

	/**
	 * Result skeleton.
	 *
	 * @param string $test   Test id.
	 * @param string $status good|recommended|critical.
	 * @param string $label  Label.
	 * @param string $text   Description.
	 * @return array
	 */
	private static function result( $test, $status, $label, $text ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'Ostal',
				'color' => 'good' === $status ? 'green' : ( 'critical' === $status ? 'red' : 'orange' ),
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=ostal' ) ) . '">' . esc_html__( 'Open Ostal settings', 'ostal-for-smoobu' ) . '</a></p>',
			'test'        => $test,
		);
	}

	/**
	 * Connection test (uses the last known account, no API call).
	 *
	 * @return array
	 */
	public static function test_connection() {
		if ( ! Settings::has_credentials() ) {
			return self::result( 'ostal_connection', 'recommended', __( 'Ostal is not connected to Smoobu', 'ostal-for-smoobu' ), __( 'Enter your Smoobu API key and secret to show availability and take bookings.', 'ostal-for-smoobu' ) );
		}
		$last = get_option( Logger::LAST_ERROR );
		if ( is_array( $last ) && ! empty( $last['t'] ) && time() - (int) $last['t'] < DAY_IN_SECONDS && 401 === (int) $last['s'] ) {
			return self::result( 'ostal_connection', 'critical', __( 'Smoobu rejects the Ostal credentials', 'ostal-for-smoobu' ), __( 'The last API calls were refused (401). Check the API key and secret, and that the server clock is synchronized.', 'ostal-for-smoobu' ) );
		}
		if ( ! Settings::customer_id() ) {
			return self::result( 'ostal_connection', 'recommended', __( 'Ostal connection not tested yet', 'ostal-for-smoobu' ), __( 'Click "Test the connection" in the Ostal settings.', 'ostal-for-smoobu' ) );
		}
		return self::result( 'ostal_connection', 'good', __( 'Ostal is connected to Smoobu', 'ostal-for-smoobu' ), __( 'The Smoobu API credentials work.', 'ostal-for-smoobu' ) );
	}

	/**
	 * Webhook test.
	 *
	 * @return array
	 */
	public static function test_webhook() {
		if ( ! Settings::has_credentials() ) {
			return self::result( 'ostal_webhook', 'good', __( 'Ostal webhook not needed yet', 'ostal-for-smoobu' ), __( 'Connect Smoobu first.', 'ostal-for-smoobu' ) );
		}
		if ( ! Webhook::is_registered() ) {
			return self::result( 'ostal_webhook', 'recommended', __( 'Smoobu webhook not registered', 'ostal-for-smoobu' ), __( 'Without the webhook, availability is refreshed only when the cache expires. Register it in Ostal > Settings > Connection.', 'ostal-for-smoobu' ) );
		}
		return self::result( 'ostal_webhook', 'good', __( 'Smoobu webhook registered', 'ostal-for-smoobu' ), __( 'Changes made in Smoobu refresh the website calendar immediately.', 'ostal-for-smoobu' ) );
	}
}
