<?php
/**
 * Booking records and booking flow.
 *
 * @package Ostal
 */

namespace Ostal;

use Ostal\Api\Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Bookings.
 */
class Bookings {

	const POST_TYPE = 'ostal_booking';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Registers the private post type that stores booking requests.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		$cap = Installer::CAPABILITY;
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Bookings', 'ostal-for-smoobu' ),
					'singular_name' => __( 'Booking', 'ostal-for-smoobu' ),
					'edit_item'     => __( 'Booking details', 'ostal-for-smoobu' ),
					'search_items'  => __( 'Search bookings', 'ostal-for-smoobu' ),
					'not_found'     => __( 'No bookings yet.', 'ostal-for-smoobu' ),
					'menu_name'     => __( 'Bookings', 'ostal-for-smoobu' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'ostal',
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capabilities'        => array(
					'create_posts'           => 'do_not_allow',
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_published_posts' => $cap,
					'edit_published_posts'   => $cap,
				),
				'map_meta_cap'        => false,
			)
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return (array) apply_filters(
			'ostal_booking_statuses',
			array(
				'request'         => __( 'Request received', 'ostal-for-smoobu' ),
				'pending_payment' => __( 'Awaiting payment', 'ostal-for-smoobu' ),
				'confirmed'       => __( 'Confirmed', 'ostal-for-smoobu' ),
				'declined'        => __( 'Declined', 'ostal-for-smoobu' ),
				'cancelled'       => __( 'Cancelled', 'ostal-for-smoobu' ),
				'expired'         => __( 'Expired', 'ostal-for-smoobu' ),
				'failed'          => __( 'Failed', 'ostal-for-smoobu' ),
				'conflict'        => __( 'Dates no longer available', 'ostal-for-smoobu' ),
			)
		);
	}

	/**
	 * Sanitizes and validates the public form input.
	 *
	 * @param array $input Raw input.
	 * @return array|WP_Error
	 */
	public static function sanitize_input( array $input ) {
		$s = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		};

		$data = array(
			'apartment'   => absint( $s( 'apartment' ) ),
			'arrival'     => sanitize_text_field( $s( 'arrival' ) ),
			'departure'   => sanitize_text_field( $s( 'departure' ) ),
			'adults'      => max( 0, absint( $s( 'adults' ) ) ),
			'children'    => max( 0, absint( $s( 'children' ) ) ),
			'first_name'  => sanitize_text_field( $s( 'first_name' ) ),
			'last_name'   => sanitize_text_field( $s( 'last_name' ) ),
			'email'       => sanitize_email( $s( 'email' ) ),
			'phone'       => preg_replace( '/[^0-9+().\-\s]/', '', sanitize_text_field( $s( 'phone' ) ) ),
			'street'      => sanitize_text_field( $s( 'street' ) ),
			'postal_code' => sanitize_text_field( $s( 'postal_code' ) ),
			'city'        => sanitize_text_field( $s( 'city' ) ),
			'country'     => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $s( 'country' ) ), 0, 2 ) ),
			'message'     => sanitize_textarea_field( $s( 'message' ) ),
			'consent'     => in_array( $s( 'consent' ), array( '1', 'true', 'on', 'yes' ), true ),
			'locale'      => preg_replace( '/[^A-Za-z_]/', '', $s( 'locale' ) ),
			'page_url'    => esc_url_raw( $s( 'page_url' ) ),
			'coupon'      => sanitize_text_field( $s( 'coupon' ) ),
		);
		if ( '' === $data['locale'] ) {
			$data['locale'] = determine_locale();
		}
		// Only pages of this site can be used as return address (no open redirect after payment).
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' !== $data['page_url'] && wp_parse_url( $data['page_url'], PHP_URL_HOST ) !== $home ) {
			$data['page_url'] = '';
		}
		if ( 0 === $data['adults'] ) {
			$data['adults'] = 1;
		}

		$errors = new WP_Error();
		if ( '' === $data['first_name'] ) {
			$errors->add( 'first_name', __( 'Please enter your first name.', 'ostal-for-smoobu' ) );
		}
		if ( '' === $data['last_name'] ) {
			$errors->add( 'last_name', __( 'Please enter your last name.', 'ostal-for-smoobu' ) );
		}
		if ( ! is_email( $data['email'] ) ) {
			$errors->add( 'email', __( 'Please enter a valid email address.', 'ostal-for-smoobu' ) );
		}
		if ( Settings::get( 'require_phone' ) && strlen( preg_replace( '/\D/', '', $data['phone'] ) ) < 6 ) {
			$errors->add( 'phone', __( 'Please enter your phone number.', 'ostal-for-smoobu' ) );
		}
		if ( Settings::get( 'collect_address' ) && ( '' === $data['street'] || '' === $data['postal_code'] || '' === $data['city'] || '' === $data['country'] ) ) {
			$errors->add( 'street', __( 'Please enter your full postal address.', 'ostal-for-smoobu' ) );
		}
		if ( ! $data['consent'] ) {
			$errors->add( 'consent', __( 'Please accept the terms and the privacy policy.', 'ostal-for-smoobu' ) );
		}
		if ( mb_strlen( $data['message'] ) > 3000 ) {
			$errors->add( 'message', __( 'Your message is too long.', 'ostal-for-smoobu' ) );
		}

		/**
		 * Filters validation errors (add-ons validate their own fields here).
		 *
		 * @param WP_Error $errors Errors.
		 * @param array    $data   Sanitized data.
		 * @param array    $input  Raw input.
		 */
		$errors = apply_filters( 'ostal_validate_booking', $errors, $data, $input );
		if ( $errors instanceof WP_Error && $errors->has_errors() ) {
			$first = new WP_Error( 'ostal_invalid_form', $errors->get_error_message(), array( 'status' => 400 ) );
			$first->add_data(
				array(
					'status' => 400,
					'fields' => $errors->get_error_codes(),
				)
			);
			return $first;
		}

		/**
		 * Filters sanitized booking data.
		 *
		 * @param array $data  Data.
		 * @param array $input Raw input.
		 */
		return (array) apply_filters( 'ostal_booking_data', $data, $input );
	}

	/**
	 * Handles a booking form submission.
	 *
	 * @param array $input Raw input.
	 * @return array|WP_Error
	 */
	public static function submit( array $input ) {
		$data = self::sanitize_input( $input );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$guests = $data['adults'] + $data['children'];
		$quote  = Availability::quote( $data['apartment'], $data['arrival'], $data['departure'], $guests, $data, true );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		if ( empty( $quote['available'] ) ) {
			return new WP_Error( 'ostal_unavailable', $quote['message'], array( 'status' => 409 ) );
		}

		$mode = (string) apply_filters( 'ostal_booking_mode', Settings::get( 'booking_mode', 'request' ), $data );
		if ( ! empty( $quote['price_on_request'] ) ) {
			// Without a price nothing can be booked or paid online: the stay becomes a request.
			$mode = 'request';
		}
		$booking_id = self::create_record( $data, $quote, $mode );
		if ( is_wp_error( $booking_id ) ) {
			return $booking_id;
		}

		/**
		 * Lets add-ons take over the booking (e.g. online payment).
		 * Return an array response to short-circuit the default handling.
		 *
		 * @param array|null $response   Null to continue.
		 * @param int        $booking_id Booking id.
		 * @param array      $data       Form data.
		 * @param array      $quote      Quote.
		 * @param string     $mode       Booking mode.
		 */
		$response = apply_filters( 'ostal_process_booking', null, $booking_id, $data, $quote, $mode );
		if ( is_array( $response ) || is_wp_error( $response ) ) {
			return $response;
		}

		if ( 'instant' === $mode ) {
			$created = self::push_to_smoobu( $booking_id, array( 'skip_check' => true ) );
			if ( is_wp_error( $created ) ) {
				self::set_status( $booking_id, 'failed', $created->get_error_message() );
				Mailer::host_notification( $booking_id );
				return new WP_Error( 'ostal_booking_failed', __( 'Your booking could not be completed. Please try again or contact us.', 'ostal-for-smoobu' ), array( 'status' => 502 ) );
			}
			Mailer::host_notification( $booking_id );
			Mailer::guest_confirmed( $booking_id );
			return array(
				'status'  => 'confirmed',
				'booking' => $booking_id,
				'message' => __( 'Your stay is booked! A confirmation has been sent to your email address.', 'ostal-for-smoobu' ),
			);
		}

		self::set_status( $booking_id, 'request', __( 'Request received from the website.', 'ostal-for-smoobu' ) );
		Mailer::host_notification( $booking_id );
		Mailer::guest_request_received( $booking_id );
		return array(
			'status'  => 'request',
			'booking' => $booking_id,
			'message' => __( 'Thank you! Your request has been sent. We will confirm your stay by email shortly.', 'ostal-for-smoobu' ),
		);
	}

	/**
	 * Creates the local record.
	 *
	 * @param array  $data  Form data.
	 * @param array  $quote Quote.
	 * @param string $mode  Mode.
	 * @return int|WP_Error
	 */
	public static function create_record( array $data, array $quote, $mode ) {
		$title = sprintf(
			'%1$s %2$s · %3$s · %4$s → %5$s',
			$data['first_name'],
			$data['last_name'],
			Properties::label( $data['apartment'] ),
			$data['arrival'],
			$data['departure']
		);
		$id    = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$fields = array(
			'apartment',
			'arrival',
			'departure',
			'adults',
			'children',
			'first_name',
			'last_name',
			'email',
			'phone',
			'street',
			'postal_code',
			'city',
			'country',
			'message',
			'locale',
			'page_url',
			'coupon',
		);
		foreach ( $fields as $field ) {
			update_post_meta( $id, '_ostal_' . $field, $data[ $field ] );
		}
		update_post_meta( $id, '_ostal_mode', sanitize_key( $mode ) );
		update_post_meta( $id, '_ostal_total', (float) $quote['total'] );
		update_post_meta( $id, '_ostal_currency', (string) $quote['currency'] );
		update_post_meta( $id, '_ostal_quote', $quote );
		update_post_meta( $id, '_ostal_key', wp_generate_password( 24, false, false ) );
		update_post_meta( $id, '_ostal_consent_at', time() );
		update_post_meta( $id, '_ostal_status', 'new' );

		/**
		 * Fires after a booking record is created.
		 *
		 * @param int   $id    Booking id.
		 * @param array $data  Data.
		 * @param array $quote Quote.
		 */
		do_action( 'ostal_booking_created', $id, $data, $quote );
		return (int) $id;
	}

	/**
	 * Returns a booking as an array.
	 *
	 * @param int $id Booking id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$meta              = static function ( $key ) use ( $id ) {
			return get_post_meta( $id, '_ostal_' . $key, true );
		};
		$booking           = array(
			'id'          => (int) $id,
			'created'     => get_post_time( 'U', true, $post ),
			'status'      => (string) $meta( 'status' ),
			'mode'        => (string) $meta( 'mode' ),
			'apartment'   => (int) $meta( 'apartment' ),
			'property'    => Properties::label( (int) $meta( 'apartment' ) ),
			'arrival'     => (string) $meta( 'arrival' ),
			'departure'   => (string) $meta( 'departure' ),
			'adults'      => (int) $meta( 'adults' ),
			'children'    => (int) $meta( 'children' ),
			'first_name'  => (string) $meta( 'first_name' ),
			'last_name'   => (string) $meta( 'last_name' ),
			'email'       => (string) $meta( 'email' ),
			'phone'       => (string) $meta( 'phone' ),
			'street'      => (string) $meta( 'street' ),
			'postal_code' => (string) $meta( 'postal_code' ),
			'city'        => (string) $meta( 'city' ),
			'country'     => (string) $meta( 'country' ),
			'message'     => (string) $meta( 'message' ),
			'locale'      => (string) $meta( 'locale' ),
			'page_url'    => (string) $meta( 'page_url' ),
			'coupon'      => (string) $meta( 'coupon' ),
			'total'       => (float) $meta( 'total' ),
			'currency'    => (string) $meta( 'currency' ),
			'quote'       => (array) $meta( 'quote' ),
			'smoobu_id'   => (int) $meta( 'smoobu_id' ),
			'key'         => (string) $meta( 'key' ),
			'log'         => (array) $meta( 'log' ),
		);
		$booking['nights'] = $booking['arrival'] && $booking['departure'] ? Availability::nights( $booking['arrival'], $booking['departure'] ) : 0;
		return (array) apply_filters( 'ostal_booking', $booking, $id );
	}

	/**
	 * Changes the status and logs it.
	 *
	 * @param int    $id     Booking id.
	 * @param string $status New status.
	 * @param string $note   Note.
	 * @return void
	 */
	public static function set_status( $id, $status, $note = '' ) {
		$old = (string) get_post_meta( $id, '_ostal_status', true );
		update_post_meta( $id, '_ostal_status', sanitize_key( $status ) );
		$label = self::statuses();
		$text  = isset( $label[ $status ] ) ? $label[ $status ] : $status;
		self::add_note( $id, $text . ( '' !== $note ? ' — ' . $note : '' ) );
		if ( $old !== $status ) {
			/**
			 * Fires when a booking status changes.
			 *
			 * @param int    $id     Booking id.
			 * @param string $status New status.
			 * @param string $old    Old status.
			 */
			do_action( 'ostal_booking_status_changed', $id, $status, $old );
		}
	}

	/**
	 * Adds a note to the booking history.
	 *
	 * @param int    $id   Booking id.
	 * @param string $note Note.
	 * @return void
	 */
	public static function add_note( $id, $note ) {
		$log   = get_post_meta( $id, '_ostal_log', true );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array( time(), wp_strip_all_tags( (string) $note ) );
		update_post_meta( $id, '_ostal_log', array_slice( $log, -100 ) );
	}

	/**
	 * Creates the reservation in Smoobu.
	 *
	 * @param int   $id   Booking id.
	 * @param array $args skip_check (bool), price_status (0|1), prepayment (float), prepayment_status (0|1), notice (string).
	 * @return int|WP_Error Smoobu reservation id.
	 */
	public static function push_to_smoobu( $id, array $args = array() ) {
		$b = self::get( $id );
		if ( ! $b ) {
			return new WP_Error( 'ostal_not_found', __( 'Booking not found.', 'ostal-for-smoobu' ) );
		}
		if ( $b['smoobu_id'] ) {
			return $b['smoobu_id'];
		}

		$lock = 'ostal_lock_' . $id;
		if ( get_transient( $lock ) ) {
			return new WP_Error( 'ostal_locked', __( 'This booking is already being processed.', 'ostal-for-smoobu' ) );
		}
		set_transient( $lock, 1, 60 );

		if ( empty( $args['skip_check'] ) ) {
			$quote = Availability::quote( $b['apartment'], $b['arrival'], $b['departure'], max( 1, $b['adults'] + $b['children'] ), array( 'coupon' => $b['coupon'] ), true );
			if ( is_wp_error( $quote ) ) {
				delete_transient( $lock );
				return $quote;
			}
			if ( empty( $quote['available'] ) ) {
				delete_transient( $lock );
				self::set_status( $id, 'conflict', $quote['message'] );
				return new WP_Error( 'ostal_unavailable', $quote['message'] );
			}
		}

		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			delete_transient( $lock );
			return $client;
		}

		$notice = trim(
			/* translators: %d: local booking number. */
			sprintf( __( 'Booked on the website (Ostal #%d).', 'ostal-for-smoobu' ), $id ) . "\n" .
			( isset( $args['notice'] ) ? (string) $args['notice'] . "\n" : '' ) .
			$b['message']
		);

		$payload = array(
			'arrivalDate'   => $b['arrival'],
			'departureDate' => $b['departure'],
			'apartmentId'   => $b['apartment'],
			'channelId'     => (int) Settings::get( 'channel_id', 70 ),
			'firstName'     => $b['first_name'],
			'lastName'      => $b['last_name'],
			'email'         => $b['email'],
			'phone'         => $b['phone'],
			'notice'        => $notice,
			'adults'        => $b['adults'],
			'children'      => $b['children'],
			'price'         => round( $b['total'], 2 ),
			'priceStatus'   => isset( $args['price_status'] ) ? (int) $args['price_status'] : 0,
			'language'      => strtolower( substr( $b['locale'], 0, 2 ) ),
		);
		if ( isset( $args['prepayment'] ) ) {
			$payload['prepayment']       = round( (float) $args['prepayment'], 2 );
			$payload['prepaymentStatus'] = isset( $args['prepayment_status'] ) ? (int) $args['prepayment_status'] : 0;
		}
		if ( '' !== $b['street'] || '' !== $b['city'] ) {
			$payload['address'] = array(
				'street'     => $b['street'],
				'postalCode' => $b['postal_code'],
				'location'   => $b['city'],
			);
		}
		if ( '' !== $b['country'] ) {
			$payload['country'] = $b['country'];
		}

		/**
		 * Filters the reservation sent to Smoobu.
		 *
		 * @param array $payload Payload for POST /api/reservations.
		 * @param array $booking Booking.
		 * @param array $args    Arguments.
		 */
		$payload = (array) apply_filters( 'ostal_reservation_payload', $payload, $b, $args );

		$resp = $client->create_reservation( $payload );
		delete_transient( $lock );
		if ( is_wp_error( $resp ) ) {
			self::add_note( $id, __( 'Smoobu reservation failed:', 'ostal-for-smoobu' ) . ' ' . $resp->get_error_message() );
			return $resp;
		}
		$smoobu_id = isset( $resp['id'] ) ? (int) $resp['id'] : 0;
		if ( ! $smoobu_id ) {
			return new WP_Error( 'ostal_no_id', __( 'Smoobu did not return a reservation number.', 'ostal-for-smoobu' ) );
		}
		update_post_meta( $id, '_ostal_smoobu_id', $smoobu_id );
		Availability::purge( $b['apartment'] );
		/* translators: %d: Smoobu reservation id. */
		self::set_status( $id, 'confirmed', sprintf( __( 'Reservation %d created in Smoobu.', 'ostal-for-smoobu' ), $smoobu_id ) );

		/**
		 * Fires after the reservation was created in Smoobu.
		 *
		 * @param int $id        Booking id.
		 * @param int $smoobu_id Smoobu reservation id.
		 */
		do_action( 'ostal_reservation_created', $id, $smoobu_id );
		return $smoobu_id;
	}

	/**
	 * Finds a booking by Smoobu reservation id.
	 *
	 * @param int $smoobu_id Reservation id.
	 * @return int Booking id or 0.
	 */
	public static function find_by_smoobu_id( $smoobu_id ) {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => '_ostal_smoobu_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed lookup on a private post type, rare admin/webhook use.
				'meta_value'     => (int) $smoobu_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Public status for the confirmation page (no personal data).
	 *
	 * @param int    $id  Booking id.
	 * @param string $key Access key.
	 * @return array|WP_Error
	 */
	public static function public_status( $id, $key ) {
		$b = self::get( $id );
		if ( ! $b || '' === $b['key'] || ! hash_equals( $b['key'], (string) $key ) ) {
			return new WP_Error( 'ostal_not_found', __( 'Booking not found.', 'ostal-for-smoobu' ), array( 'status' => 404 ) );
		}
		$labels = self::statuses();
		$status = array(
			'status'    => $b['status'],
			'label'     => isset( $labels[ $b['status'] ] ) ? $labels[ $b['status'] ] : $b['status'],
			'property'  => $b['property'],
			'arrival'   => $b['arrival'],
			'departure' => $b['departure'],
			'total'     => $b['total'] > 0 ? ostal_format_price( $b['total'], $b['currency'] ) : __( 'Price confirmed by the host', 'ostal-for-smoobu' ),
		);
		return (array) apply_filters( 'ostal_public_status', $status, $b );
	}
}
