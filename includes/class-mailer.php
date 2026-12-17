<?php
/**
 * Booking emails.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Mailer.
 */
class Mailer {

	/**
	 * Sends an email after letting add-ons customize it.
	 *
	 * @param string $type       Email type.
	 * @param string $to         Recipient.
	 * @param string $subject    Subject.
	 * @param string $body       Plain-text body.
	 * @param int    $booking_id Booking id.
	 * @param array  $headers    Headers.
	 * @return bool
	 */
	public static function send( $type, $to, $subject, $body, $booking_id, array $headers = array() ) {
		$email = array(
			'type'       => $type,
			'to'         => $to,
			'subject'    => $subject,
			'message'    => $body,
			'headers'    => $headers,
			'booking_id' => $booking_id,
		);
		/**
		 * Filters an outgoing email. Return false to cancel it.
		 *
		 * @param array|false $email Email.
		 */
		$email = apply_filters( 'ostal_email', $email );
		if ( ! is_array( $email ) || empty( $email['to'] ) ) {
			return false;
		}
		$sent = wp_mail( $email['to'], wp_specialchars_decode( $email['subject'], ENT_QUOTES ), $email['message'], $email['headers'] );
		Bookings::add_note(
			$booking_id,
			/* translators: 1: email type, 2: yes/no. */
			sprintf( __( 'Email "%1$s" sent: %2$s', 'ostal-for-smoobu' ), $type, $sent ? __( 'yes', 'ostal-for-smoobu' ) : __( 'no', 'ostal-for-smoobu' ) )
		);
		return $sent;
	}

	/**
	 * Runs a callback in the booking's locale.
	 *
	 * @param string   $locale   Locale.
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	private static function in_locale( $locale, $callback ) {
		$switched = $locale && function_exists( 'switch_to_locale' ) ? switch_to_locale( $locale ) : false;
		$result   = call_user_func( $callback );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $result;
	}

	/**
	 * Stay summary lines.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function summary( array $b ) {
		$lines   = array();
		$lines[] = __( 'Accommodation:', 'ostal-for-smoobu' ) . ' ' . $b['property'];
		$lines[] = __( 'Arrival:', 'ostal-for-smoobu' ) . ' ' . self::date( $b['arrival'] );
		$lines[] = __( 'Departure:', 'ostal-for-smoobu' ) . ' ' . self::date( $b['departure'] );
		/* translators: %d: number of nights. */
		$lines[] = __( 'Length of stay:', 'ostal-for-smoobu' ) . ' ' . sprintf( _n( '%d night', '%d nights', $b['nights'], 'ostal-for-smoobu' ), $b['nights'] );
		/* translators: 1: adults, 2: children. */
		$lines[] = __( 'Guests:', 'ostal-for-smoobu' ) . ' ' . sprintf( __( '%1$d adult(s), %2$d child(ren)', 'ostal-for-smoobu' ), $b['adults'], $b['children'] );
		$lines[] = __( 'Total price:', 'ostal-for-smoobu' ) . ' ' . ( $b['total'] > 0 ? ostal_format_price( $b['total'], $b['currency'] ) : __( 'to be confirmed by the host', 'ostal-for-smoobu' ) );
		return implode( "\n", (array) apply_filters( 'ostal_email_summary_lines', $lines, $b ) );
	}

	/**
	 * Formats a date in the current locale.
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	public static function date( $ymd ) {
		$ts = strtotime( $ymd . ' 12:00:00 UTC' );
		return $ts ? wp_date( get_option( 'date_format' ), $ts, new \DateTimeZone( 'UTC' ) ) : $ymd;
	}

	/**
	 * Locale for host emails: the language of the WordPress user who owns the
	 * notification address, otherwise the site language (not the visitor's page language).
	 *
	 * @return string
	 */
	public static function host_locale() {
		$user = get_user_by( 'email', (string) Settings::get( 'host_email' ) );
		if ( $user ) {
			return get_user_locale( $user );
		}
		$site = (string) get_option( 'WPLANG' );
		return '' !== $site ? $site : 'en_US';
	}

	/**
	 * Notifies the host (in the host's language).
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function host_notification( $id ) {
		return (bool) self::in_locale(
			self::host_locale(),
			static function () use ( $id ) {
				return Mailer::host_notification_now( $id );
			}
		);
	}

	/**
	 * Builds and sends the host notification in the current locale.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function host_notification_now( $id ) {
		$b = Bookings::get( $id );
		if ( ! $b ) {
			return false;
		}
		$to = Settings::get( 'host_email' );
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		$statuses = Bookings::statuses();
		$status   = isset( $statuses[ $b['status'] ] ) ? $statuses[ $b['status'] ] : $b['status'];
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: 1: site name, 2: status, 3: property, 4: arrival date. */
		$subject = sprintf( __( '[%1$s] %2$s: %3$s from %4$s', 'ostal-for-smoobu' ), $site, $status, $b['property'], self::date( $b['arrival'] ) );
		$body    = self::summary( $b ) . "\n\n";
		$body   .= __( 'Guest:', 'ostal-for-smoobu' ) . ' ' . $b['first_name'] . ' ' . $b['last_name'] . "\n";
		$body   .= __( 'Email:', 'ostal-for-smoobu' ) . ' ' . $b['email'] . "\n";
		if ( '' !== $b['phone'] ) {
			$body .= __( 'Phone:', 'ostal-for-smoobu' ) . ' ' . $b['phone'] . "\n";
		}
		if ( '' !== $b['city'] ) {
			$body .= __( 'Address:', 'ostal-for-smoobu' ) . ' ' . trim( $b['street'] . ', ' . $b['postal_code'] . ' ' . $b['city'] . ' ' . $b['country'], ', ' ) . "\n";
		}
		if ( '' !== $b['message'] ) {
			$body .= "\n" . __( 'Message:', 'ostal-for-smoobu' ) . "\n" . $b['message'] . "\n";
		}
		$body .= "\n" . __( 'Status:', 'ostal-for-smoobu' ) . ' ' . $status . "\n";
		if ( $b['smoobu_id'] ) {
			$body .= __( 'Smoobu reservation:', 'ostal-for-smoobu' ) . ' ' . $b['smoobu_id'] . "\n";
		}
		if ( 'request' === $b['status'] ) {
			$body .= "\n" . __( 'This is a request: the dates are not blocked yet. Accept or decline it from your dashboard:', 'ostal-for-smoobu' ) . "\n";
		} else {
			$body .= "\n" . __( 'Details:', 'ostal-for-smoobu' ) . "\n";
		}
		$body .= admin_url( 'post.php?post=' . $id . '&action=edit' ) . "\n";

		$headers = array( 'Reply-To: ' . $b['first_name'] . ' ' . $b['last_name'] . ' <' . $b['email'] . '>' );
		return self::send( 'host_notification', $to, $subject, $body, $id, $headers );
	}

	/**
	 * Guest acknowledgement for requests.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function guest_request_received( $id ) {
		return self::guest_email(
			$id,
			'guest_request',
			static function ( $b, $site ) {
				return array(
					/* translators: %s: site name. */
					sprintf( __( 'Your booking request – %s', 'ostal-for-smoobu' ), $site ),
					/* translators: %s: guest first name. */
					sprintf( __( 'Hello %s,', 'ostal-for-smoobu' ), $b['first_name'] ) . "\n\n" .
					__( 'Thank you for your booking request. We will check it and confirm your stay by email as soon as possible. Your dates are not reserved until you receive our confirmation.', 'ostal-for-smoobu' ),
				);
			}
		);
	}

	/**
	 * Guest confirmation.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function guest_confirmed( $id ) {
		return self::guest_email(
			$id,
			'guest_confirmed',
			static function ( $b, $site ) {
				return array(
					/* translators: %s: site name. */
					sprintf( __( 'Your stay is confirmed – %s', 'ostal-for-smoobu' ), $site ),
					/* translators: %s: guest first name. */
					sprintf( __( 'Hello %s,', 'ostal-for-smoobu' ), $b['first_name'] ) . "\n\n" .
					__( 'Good news: your stay is confirmed. We look forward to welcoming you.', 'ostal-for-smoobu' ),
				);
			}
		);
	}

	/**
	 * Guest decline notice.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function guest_declined( $id ) {
		return self::guest_email(
			$id,
			'guest_declined',
			static function ( $b, $site ) {
				return array(
					/* translators: %s: site name. */
					sprintf( __( 'About your booking request – %s', 'ostal-for-smoobu' ), $site ),
					/* translators: %s: guest first name. */
					sprintf( __( 'Hello %s,', 'ostal-for-smoobu' ), $b['first_name'] ) . "\n\n" .
					__( 'Unfortunately we cannot accept your booking request for these dates. Feel free to contact us to find other dates.', 'ostal-for-smoobu' ),
				);
			}
		);
	}

	/**
	 * Builds and sends a guest email in the guest's language.
	 *
	 * @param int      $id      Booking id.
	 * @param string   $type    Type.
	 * @param callable $builder Returns [subject, intro].
	 * @return bool
	 */
	private static function guest_email( $id, $type, $builder ) {
		if ( ! Settings::get( 'guest_emails', 1 ) ) {
			return false;
		}
		$b = Bookings::get( $id );
		if ( ! $b || ! is_email( $b['email'] ) ) {
			return false;
		}
		$parts   = self::in_locale(
			$b['locale'],
			static function () use ( $b, $builder ) {
				$site           = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				$b2             = $b;
				$b2['property'] = Properties::label( $b['apartment'] );
				$built          = call_user_func( $builder, $b2, $site );
				$body           = $built[1] . "\n\n" . Mailer::summary( $b2 ) . "\n\n" . __( 'Kind regards,', 'ostal-for-smoobu' ) . "\n" . $site . "\n" . home_url( '/' );
				return array( $built[0], $body );
			}
		);
		$host    = Settings::get( 'host_email' );
		$headers = is_email( $host ) ? array( 'Reply-To: ' . $host ) : array();
		return self::send( $type, $b['email'], $parts[0], $parts[1], $id, $headers );
	}
}
