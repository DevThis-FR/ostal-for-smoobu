<?php
/**
 * GDPR tools: personal data exporter, eraser and privacy policy text.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy.
 */
class Privacy {

	const PERSONAL_FIELDS = array( 'first_name', 'last_name', 'email', 'phone', 'street', 'postal_code', 'city', 'country', 'message', 'page_url' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Exporter registration.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['ostal-for-smoobu'] = array(
			'exporter_friendly_name' => __( 'Ostal bookings', 'ostal-for-smoobu' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Eraser registration.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['ostal-for-smoobu'] = array(
			'eraser_friendly_name' => __( 'Ostal bookings', 'ostal-for-smoobu' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Bookings for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return int[]
	 */
	private static function find( $email, $page ) {
		return get_posts(
			array(
				'post_type'      => Bookings::POST_TYPE,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'paged'          => max( 1, (int) $page ),
				'meta_key'       => '_ostal_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Indexed lookup on a private post type, rare admin/webhook use.
				'meta_value'     => sanitize_email( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * Exports personal data.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$items = array();
		$ids   = self::find( $email, $page );
		foreach ( $ids as $id ) {
			$b = Bookings::get( $id );
			if ( ! $b ) {
				continue;
			}
			$data = array(
				array(
					'name'  => __( 'Property', 'ostal-for-smoobu' ),
					'value' => $b['property'],
				),
				array(
					'name'  => __( 'Arrival', 'ostal-for-smoobu' ),
					'value' => $b['arrival'],
				),
				array(
					'name'  => __( 'Departure', 'ostal-for-smoobu' ),
					'value' => $b['departure'],
				),
			);
			foreach ( self::PERSONAL_FIELDS as $field ) {
				if ( '' !== (string) $b[ $field ] ) {
					$data[] = array(
						'name'  => $field,
						'value' => $b[ $field ],
					);
				}
			}
			$items[] = array(
				'group_id'    => 'ostal-bookings',
				'group_label' => __( 'Bookings', 'ostal-for-smoobu' ),
				'item_id'     => 'ostal-booking-' . $id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) < 50,
		);
	}

	/**
	 * Erases personal data (the stay itself is kept for accounting).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature required by WordPress; anonymized items leave the result set, so page 1 is always read.
		$ids = self::find( $email, 1 );
		foreach ( $ids as $id ) {
			self::anonymize_booking( $id );
		}
		return array(
			'items_removed'  => count( $ids ),
			'items_retained' => false,
			'messages'       => $ids ? array( __( 'Booking data was anonymized in WordPress. Data stored in Smoobu must be handled in Smoobu.', 'ostal-for-smoobu' ) ) : array(),
			'done'           => count( $ids ) < 50,
		);
	}

	/**
	 * Removes personal fields from a booking.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function anonymize_booking( $id ) {
		foreach ( self::PERSONAL_FIELDS as $field ) {
			delete_post_meta( $id, '_ostal_' . $field );
		}
		update_post_meta( $id, '_ostal_email', 'deleted@example.invalid' );
		update_post_meta( $id, '_ostal_anonymized', time() );
		update_post_meta( $id, '_ostal_log', array() );
		$b = Bookings::get( $id );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => sprintf(
					/* translators: 1: booking id, 2: property, 3: arrival, 4: departure. */
					__( 'Anonymized booking #%1$d · %2$s · %3$s → %4$s', 'ostal-for-smoobu' ),
					$id,
					$b ? $b['property'] : '',
					$b ? $b['arrival'] : '',
					$b ? $b['departure'] : ''
				),
			)
		);
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . __( 'When you check availability or book an accommodation on this site, the dates and number of guests you choose are sent to Smoobu (Smoobu GmbH, Germany), the property management software we use, to calculate availability and price.', 'ostal-for-smoobu' ) . '</p>';
		$text .= '<p>' . __( 'When you send a booking request or make a booking, we store your name, email address, phone number, optional postal address and message in this website to handle your booking, and we transmit them to Smoobu to record the reservation. We keep this data for the duration needed to manage your stay and our legal obligations, then anonymize it.', 'ostal-for-smoobu' ) . '</p>';
		$text .= '<p>' . __( 'If you choose to display the Smoobu booking engine, your browser connects to Smoobu, which may set its own cookies.', 'ostal-for-smoobu' ) . '</p>';
		wp_add_privacy_policy_content( 'Ostal for Smoobu', wp_kses_post( wpautop( $text, false ) ) );
	}
}
