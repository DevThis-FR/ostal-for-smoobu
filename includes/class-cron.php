<?php
/**
 * Scheduled maintenance.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Cron.
 */
class Cron {

	const DAILY = 'ostal_daily';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::DAILY, array( __CLASS__, 'daily' ) );
	}

	/**
	 * Schedules events.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
	}

	/**
	 * Clears events.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::DAILY );
	}

	/**
	 * Daily tasks: refresh property details and apply the data retention policy.
	 *
	 * @return void
	 */
	public static function daily() {
		if ( Settings::has_credentials() ) {
			Properties::sync();
		}
		self::apply_retention();
	}

	/**
	 * Anonymizes bookings older than the retention period (GDPR).
	 *
	 * @return int Number of anonymized bookings.
	 */
	public static function apply_retention() {
		$days = (int) Settings::get( 'retention_days', 730 );
		if ( $days <= 0 ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => Bookings::POST_TYPE,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
				'date_query'     => array(
					array(
						'before' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
						'column' => 'post_date_gmt',
					),
				),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Daily cron, batches of 100.
					array(
						'key'     => '_ostal_anonymized',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			Privacy::anonymize_booking( (int) $id );
		}
		return count( $ids );
	}
}
