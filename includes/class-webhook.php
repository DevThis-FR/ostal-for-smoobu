<?php
/**
 * Smoobu webhook receiver and registration.
 *
 * Smoobu does not sign webhook calls, so the endpoint URL contains a random
 * secret token, and the payload is only used as a hint: it invalidates caches
 * and triggers verifications against the API, it never writes data as such.
 *
 * @package Ostal
 */

namespace Ostal;

use Ostal\Api\Client;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Webhook.
 */
class Webhook {

	const OPTION_TOKEN = 'ostal_webhook_token';
	const OPTION_STATE = 'ostal_webhook_state';

	/**
	 * Creates the secret token if missing.
	 *
	 * @param bool $rotate Force a new token.
	 * @return string
	 */
	public static function ensure_token( $rotate = false ) {
		$token = (string) get_option( self::OPTION_TOKEN, '' );
		if ( $rotate || ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			$token = wp_generate_password( 32, false, false );
			update_option( self::OPTION_TOKEN, $token, false );
		}
		return $token;
	}

	/**
	 * Public webhook URL.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( 'ostal/v1/webhook/' . self::ensure_token() );
	}

	/**
	 * Webhook state (registration id, last call).
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::OPTION_STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Updates the state.
	 *
	 * @param array $values Values.
	 * @return void
	 */
	private static function update_state( array $values ) {
		update_option( self::OPTION_STATE, array_merge( self::state(), $values ), false );
	}

	/**
	 * Handles an incoming call.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( WP_REST_Request $request ) {
		$token    = (string) $request->get_param( 'token' );
		$expected = (string) get_option( self::OPTION_TOKEN, '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return new WP_Error( 'ostal_forbidden', 'Forbidden', array( 'status' => 403 ) );
		}
		if ( ! Spam::allow( 'webhook', 600, MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'ostal_rate_limited', 'Too many requests', array( 'status' => 429 ) );
		}

		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) ) {
			$payload = $request->get_body_params();
		}
		$action = isset( $payload['action'] ) && is_string( $payload['action'] ) ? sanitize_key( $payload['action'] ) : '';
		$data   = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();
		$user   = isset( $payload['user'] ) ? (int) $payload['user'] : 0;

		$customer = Settings::customer_id();
		if ( $customer && $user && $user !== $customer ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$apartments = array();
		if ( 'updaterates' === $action ) {
			$apartments = array_map( 'intval', array_keys( $data ) );
		} elseif ( isset( $data['apartment']['id'] ) ) {
			$apartments[] = (int) $data['apartment']['id'];
		}

		$known = Properties::all();
		$hit   = array_filter(
			$apartments,
			static function ( $id ) use ( $known ) {
				return isset( $known[ $id ] );
			}
		);
		if ( $hit ) {
			foreach ( $hit as $id ) {
				Availability::purge( $id );
			}
		} elseif ( in_array( $action, array( 'updaterates', 'newreservation', 'updatereservation', 'cancelreservation', 'deletereservation' ), true ) ) {
			Availability::purge();
		}

		if ( in_array( $action, array( 'cancelreservation', 'deletereservation' ), true ) && ! empty( $data['id'] ) ) {
			self::sync_cancellation( (int) $data['id'] );
		}

		self::update_state(
			array(
				'last_call'   => time(),
				'last_action' => $action,
			)
		);

		/**
		 * Fires after a verified webhook call (the payload itself is untrusted).
		 *
		 * @param string $action Action.
		 * @param array  $data   Payload data.
		 */
		do_action( 'ostal_webhook', $action, $data );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Marks a local booking cancelled after checking with the API.
	 *
	 * @param int $smoobu_id Reservation id.
	 * @return void
	 */
	private static function sync_cancellation( $smoobu_id ) {
		$booking_id = Bookings::find_by_smoobu_id( $smoobu_id );
		if ( ! $booking_id ) {
			return;
		}
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return;
		}
		$res       = $client->get_reservation( $smoobu_id );
		$cancelled = is_wp_error( $res )
			? ( 404 === (int) ( isset( $res->get_error_data()['status'] ) ? $res->get_error_data()['status'] : 0 ) )
			: ( isset( $res['type'] ) && 'cancellation' === $res['type'] );
		if ( $cancelled ) {
			Bookings::set_status( $booking_id, 'cancelled', __( 'Cancelled in Smoobu.', 'ostal-for-smoobu' ) );
		}
	}

	/**
	 * Registers the webhook URL in Smoobu.
	 *
	 * @return true|WP_Error
	 */
	public static function register() {
		$url = self::url();
		if ( 0 !== strpos( $url, 'https://' ) && apply_filters( 'ostal_webhook_require_https', true ) ) {
			return new WP_Error( 'ostal_https', __( 'Smoobu only accepts HTTPS webhook URLs. Enable HTTPS on this site first.', 'ostal-for-smoobu' ) );
		}
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$resp = $client->create_webhook( $url );
		if ( is_wp_error( $resp ) ) {
			$data = $resp->get_error_data();
			$body = isset( $data['body'] ) && is_array( $data['body'] ) ? $data['body'] : array();
			if ( isset( $body['validation_messages']['webhookUrl']['already_registered'] ) || ( isset( $data['status'] ) && 409 === (int) $data['status'] ) ) {
				$id = self::find_remote_id( $client, $url );
				self::update_state(
					array(
						'id'         => $id,
						'url'        => $url,
						'registered' => time(),
					)
				);
				return true;
			}
			return $resp;
		}
		self::update_state(
			array(
				'id'         => isset( $resp['id'] ) ? (int) $resp['id'] : 0,
				'url'        => $url,
				'registered' => time(),
			)
		);
		return true;
	}

	/**
	 * Finds the remote webhook id for a URL.
	 *
	 * @param Client $client Client.
	 * @param string $url    URL.
	 * @return int
	 */
	private static function find_remote_id( Client $client, $url ) {
		$list = $client->webhooks();
		if ( is_wp_error( $list ) || empty( $list['webhooks'] ) || ! is_array( $list['webhooks'] ) ) {
			return 0;
		}
		foreach ( $list['webhooks'] as $hook ) {
			if ( isset( $hook['webhookUrl'], $hook['id'] ) && $hook['webhookUrl'] === $url ) {
				return (int) $hook['id'];
			}
		}
		return 0;
	}

	/**
	 * Removes the webhook from Smoobu.
	 *
	 * @return true|WP_Error
	 */
	public static function unregister() {
		$state  = self::state();
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$id = ! empty( $state['id'] ) ? (int) $state['id'] : self::find_remote_id( $client, self::url() );
		if ( $id ) {
			$resp = $client->delete_webhook( $id );
			if ( is_wp_error( $resp ) ) {
				$data = $resp->get_error_data();
				if ( ! isset( $data['status'] ) || 404 !== (int) $data['status'] ) {
					return $resp;
				}
			}
		}
		self::update_state(
			array(
				'id'         => 0,
				'url'        => '',
				'registered' => 0,
			)
		);
		return true;
	}

	/**
	 * Whether the webhook is registered.
	 *
	 * @return bool
	 */
	public static function is_registered() {
		$state = self::state();
		return ! empty( $state['registered'] ) && isset( $state['url'] ) && self::url() === $state['url'];
	}
}
