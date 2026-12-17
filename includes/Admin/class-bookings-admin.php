<?php
/**
 * Bookings screens: list columns, details and actions.
 *
 * @package Ostal
 */

namespace Ostal\Admin;

use Ostal\Api\Client;
use Ostal\Availability;
use Ostal\Bookings;
use Ostal\Installer;
use Ostal\Mailer;

defined( 'ABSPATH' ) || exit;

/**
 * Bookings_Admin.
 */
class Bookings_Admin {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		$type = Bookings::POST_TYPE;
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( "add_meta_boxes_{$type}", array( __CLASS__, 'meta_boxes' ) );
		add_action( 'admin_post_ostal_booking_action', array( __CLASS__, 'handle' ) );
		add_filter( 'bulk_actions-edit-' . $type, array( __CLASS__, 'bulk_actions' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_filter( 'views_edit-' . $type, array( __CLASS__, 'views' ) );
	}

	/**
	 * List columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		return array(
			'cb'           => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'        => __( 'Booking', 'ostal-for-smoobu' ),
			'ostal_stay'   => __( 'Stay', 'ostal-for-smoobu' ),
			'ostal_guests' => __( 'Guests', 'ostal-for-smoobu' ),
			'ostal_total'  => __( 'Total', 'ostal-for-smoobu' ),
			'ostal_status' => __( 'Status', 'ostal-for-smoobu' ),
			'ostal_smoobu' => __( 'Smoobu', 'ostal-for-smoobu' ),
			'date'         => __( 'Received', 'ostal-for-smoobu' ),
		);
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public static function column( $column, $post_id ) {
		$b = Bookings::get( $post_id );
		if ( ! $b ) {
			return;
		}
		switch ( $column ) {
			case 'ostal_stay':
				echo esc_html( $b['property'] ) . '<br><span class="description">' . esc_html( Mailer::date( $b['arrival'] ) . ' → ' . Mailer::date( $b['departure'] ) ) . '</span>';
				break;
			case 'ostal_guests':
				echo esc_html( $b['adults'] + $b['children'] );
				break;
			case 'ostal_total':
				echo esc_html( ostal_format_price( $b['total'], $b['currency'] ) );
				break;
			case 'ostal_status':
				$labels = Bookings::statuses();
				echo '<span class="ostal-badge ostal-badge-' . esc_attr( $b['status'] ) . '">' . esc_html( isset( $labels[ $b['status'] ] ) ? $labels[ $b['status'] ] : $b['status'] ) . '</span>';
				break;
			case 'ostal_smoobu':
				echo $b['smoobu_id'] ? esc_html( '#' . $b['smoobu_id'] ) : '—';
				break;
		}
	}

	/**
	 * Row actions.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( Bookings::POST_TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'], $actions['view'] );
		if ( isset( $actions['edit'] ) ) {
			$actions['edit'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Details', 'ostal-for-smoobu' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Bulk actions: only deletion.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		return isset( $actions['trash'] ) ? array( 'trash' => $actions['trash'] ) : array();
	}

	/**
	 * Removes the redundant "Published" view.
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public static function views( $views ) {
		unset( $views['publish'] );
		return $views;
	}

	/**
	 * Meta boxes.
	 *
	 * @return void
	 */
	public static function meta_boxes() {
		remove_meta_box( 'submitdiv', Bookings::POST_TYPE, 'side' );
		add_meta_box( 'ostal_details', __( 'Booking details', 'ostal-for-smoobu' ), array( __CLASS__, 'box_details' ), Bookings::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'ostal_actions', __( 'Actions', 'ostal-for-smoobu' ), array( __CLASS__, 'box_actions' ), Bookings::POST_TYPE, 'side', 'high' );
		add_meta_box( 'ostal_log', __( 'History', 'ostal-for-smoobu' ), array( __CLASS__, 'box_log' ), Bookings::POST_TYPE, 'normal', 'default' );
	}

	/**
	 * Details box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function box_details( $post ) {
		$b = Bookings::get( $post->ID );
		if ( ! $b ) {
			return;
		}
		$labels = Bookings::statuses();
		$rows   = array(
			__( 'Status', 'ostal-for-smoobu' )             => isset( $labels[ $b['status'] ] ) ? $labels[ $b['status'] ] : $b['status'],
			__( 'Property', 'ostal-for-smoobu' )           => $b['property'] . ' (#' . $b['apartment'] . ')',
			__( 'Arrival', 'ostal-for-smoobu' )            => Mailer::date( $b['arrival'] ),
			__( 'Departure', 'ostal-for-smoobu' )          => Mailer::date( $b['departure'] ),
			__( 'Nights', 'ostal-for-smoobu' )             => (string) $b['nights'],
			/* translators: 1: adults, 2: children. */
			__( 'Guests', 'ostal-for-smoobu' )             => sprintf( __( '%1$d adult(s), %2$d child(ren)', 'ostal-for-smoobu' ), $b['adults'], $b['children'] ),
			__( 'Total', 'ostal-for-smoobu' )              => ostal_format_price( $b['total'], $b['currency'] ),
			__( 'Name', 'ostal-for-smoobu' )               => trim( $b['first_name'] . ' ' . $b['last_name'] ),
			__( 'Email', 'ostal-for-smoobu' )              => $b['email'],
			__( 'Phone', 'ostal-for-smoobu' )              => $b['phone'],
			__( 'Address', 'ostal-for-smoobu' )            => trim( $b['street'] . ', ' . $b['postal_code'] . ' ' . $b['city'] . ' ' . $b['country'], ' ,' ),
			__( 'Language', 'ostal-for-smoobu' )           => $b['locale'],
			__( 'Booked from', 'ostal-for-smoobu' )        => $b['page_url'],
			__( 'Smoobu reservation', 'ostal-for-smoobu' ) => $b['smoobu_id'] ? '#' . $b['smoobu_id'] : '—',
		);
		/**
		 * Filters the rows shown in the booking details box.
		 *
		 * @param array $rows    Label => value.
		 * @param array $booking Booking.
		 */
		$rows = (array) apply_filters( 'ostal_admin_booking_rows', $rows, $b );
		echo '<table class="widefat striped ostal-details"><tbody>';
		foreach ( $rows as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( '' !== $b['message'] ) {
			echo '<h4>' . esc_html__( 'Message', 'ostal-for-smoobu' ) . '</h4><blockquote class="ostal-message">' . nl2br( esc_html( $b['message'] ) ) . '</blockquote>';
		}
	}

	/**
	 * Action link (meta boxes live inside the post form, so no nested forms).
	 *
	 * @param int    $id          Booking id.
	 * @param string $action_name Action.
	 * @param string $label       Label.
	 * @param string $css_class   Class.
	 * @param string $confirm     Confirmation text.
	 * @return void
	 */
	public static function button( $id, $action_name, $label, $css_class = 'button', $confirm = '' ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'ostal_booking_action',
					'booking' => (int) $id,
					'do'      => $action_name,
				),
				admin_url( 'admin-post.php' )
			),
			'ostal_booking_' . $action_name . '_' . $id
		);
		printf(
			'<p><a href="%1$s" class="%2$s"%3$s>%4$s</a></p>',
			esc_url( $url ),
			esc_attr( $css_class ),
			$confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '',
			esc_html( $label )
		);
	}

	/**
	 * Actions box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function box_actions( $post ) {
		$b = Bookings::get( $post->ID );
		if ( ! $b ) {
			return;
		}
		if ( in_array( $b['status'], array( 'request', 'failed', 'conflict' ), true ) && ! $b['smoobu_id'] ) {
			self::button( $post->ID, 'accept', __( 'Accept: create the reservation in Smoobu and notify the guest', 'ostal-for-smoobu' ), 'button button-primary ostal-wide' );
		}
		if ( 'request' === $b['status'] ) {
			self::button( $post->ID, 'decline', __( 'Decline and notify the guest', 'ostal-for-smoobu' ), 'button ostal-wide', __( 'Decline this request and email the guest?', 'ostal-for-smoobu' ) );
		}
		if ( $b['smoobu_id'] && 'cancelled' !== $b['status'] ) {
			self::button( $post->ID, 'cancel', __( 'Cancel the reservation in Smoobu', 'ostal-for-smoobu' ), 'button ostal-wide', __( 'Cancel this reservation in Smoobu? The guest is not notified automatically.', 'ostal-for-smoobu' ) );
		}
		/**
		 * Adds actions to the booking screen.
		 *
		 * @param array $booking Booking.
		 */
		do_action( 'ostal_admin_booking_actions', $b );
		if ( is_email( $b['email'] ) ) {
			echo '<p><a href="mailto:' . esc_attr( $b['email'] ) . '">' . esc_html__( 'Email the guest', 'ostal-for-smoobu' ) . '</a></p>';
		}
	}

	/**
	 * Log box.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function box_log( $post ) {
		$b = Bookings::get( $post->ID );
		if ( ! $b || ! $b['log'] ) {
			echo '<p>—</p>';
			return;
		}
		echo '<ol class="ostal-log-list">';
		foreach ( array_reverse( $b['log'] ) as $entry ) {
			echo '<li><time>' . esc_html( wp_date( 'Y-m-d H:i', (int) $entry[0] ) ) . '</time> ' . esc_html( $entry[1] ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Handles booking actions (nonce-protected links).
	 *
	 * @return void
	 */
	public static function handle() {
		$id          = isset( $_GET['booking'] ) ? absint( $_GET['booking'] ) : 0;
		$action_name = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		check_admin_referer( 'ostal_booking_' . $action_name . '_' . $id );
		if ( ! current_user_can( Installer::CAPABILITY ) || ! Bookings::get( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ostal-for-smoobu' ), 403 );
		}
		$message = '';
		$type    = 'success';
		switch ( $action_name ) {
			case 'accept':
				$r = Bookings::push_to_smoobu( $id );
				if ( is_wp_error( $r ) ) {
					$message = $r->get_error_message();
					$type    = 'error';
				} else {
					Mailer::guest_confirmed( $id );
					/* translators: %d: Smoobu reservation id. */
					$message = sprintf( __( 'Reservation %d created in Smoobu. The guest has been notified.', 'ostal-for-smoobu' ), $r );
				}
				break;
			case 'decline':
				Bookings::set_status( $id, 'declined', __( 'Declined by the host.', 'ostal-for-smoobu' ) );
				Mailer::guest_declined( $id );
				$message = __( 'Request declined. The guest has been notified.', 'ostal-for-smoobu' );
				break;
			case 'cancel':
				$b      = Bookings::get( $id );
				$client = Client::from_settings();
				$r      = is_wp_error( $client ) ? $client : $client->cancel_reservation( $b['smoobu_id'] );
				if ( is_wp_error( $r ) ) {
					$message = $r->get_error_message();
					$type    = 'error';
				} else {
					Bookings::set_status( $id, 'cancelled', __( 'Cancelled by the host.', 'ostal-for-smoobu' ) );
					Availability::purge( $b['apartment'] );
					$message = __( 'Reservation cancelled in Smoobu.', 'ostal-for-smoobu' );
				}
				break;
			default:
				/**
				 * Custom booking action (nonce verified).
				 *
				 * @param int $id Booking id.
				 */
				do_action( 'ostal_booking_action_' . $action_name, $id );
		}
		if ( '' !== $message ) {
			Admin::flash( $message, $type );
		}
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	/**
	 * Flash notice on booking screens.
	 *
	 * @return void
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Bookings::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$flash = get_transient( 'ostal_flash_' . get_current_user_id() );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( 'ostal_flash_' . get_current_user_id() );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $flash['type'] ), esc_html( $flash['message'] ) );
	}
}
