<?php
/**
 * Smoobu properties (apartments) synced locally.
 *
 * @package Ostal
 */

namespace Ostal;

use Ostal\Api\Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Properties.
 */
class Properties {

	const OPTION      = 'ostal_properties';
	const OPTION_SYNC = 'ostal_properties_synced';

	/**
	 * All properties keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		$props = get_option( self::OPTION, array() );
		return is_array( $props ) ? $props : array();
	}

	/**
	 * Enabled properties keyed by id.
	 *
	 * @return array
	 */
	public static function enabled() {
		return array_filter(
			self::all(),
			static function ( $p ) {
				return ! empty( $p['enabled'] );
			}
		);
	}

	/**
	 * One property.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		$id  = (int) $id;
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Display name (local label or Smoobu name).
	 *
	 * @param int $id Id.
	 * @return string
	 */
	public static function label( $id ) {
		$p = self::get( $id );
		if ( ! $p ) {
			/* translators: %d: Smoobu property id. */
			return sprintf( __( 'Property #%d', 'ostal-for-smoobu' ), (int) $id );
		}
		$label = '' !== (string) $p['label'] ? $p['label'] : $p['name'];
		return (string) apply_filters( 'ostal_property_label', $label, (int) $id, $p );
	}

	/**
	 * Maximum number of guests.
	 *
	 * @param int $id Id.
	 * @return int 0 when unknown.
	 */
	public static function max_guests( $id ) {
		$p = self::get( $id );
		if ( ! $p ) {
			return 0;
		}
		return (int) ( ! empty( $p['max_guests'] ) ? $p['max_guests'] : $p['max_occupancy'] );
	}

	/**
	 * Default property id (first enabled).
	 *
	 * @return int
	 */
	public static function default_id() {
		$enabled = self::enabled();
		return $enabled ? (int) key( $enabled ) : 0;
	}

	/**
	 * Fetches properties and their details from Smoobu.
	 *
	 * @return int|WP_Error Number of properties.
	 */
	public static function sync() {
		$client = Client::from_settings();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$list = $client->apartments();
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		$items    = isset( $list['apartments'] ) && is_array( $list['apartments'] ) ? $list['apartments'] : array();
		$existing = self::all();
		$result   = array();

		foreach ( $items as $item ) {
			if ( empty( $item['id'] ) ) {
				continue;
			}
			$id     = (int) $item['id'];
			$detail = $client->apartment( $id );
			$detail = is_wp_error( $detail ) ? array() : $detail;
			$rooms  = isset( $detail['rooms'] ) && is_array( $detail['rooms'] ) ? $detail['rooms'] : array();
			$loc    = isset( $detail['location'] ) && is_array( $detail['location'] ) ? $detail['location'] : array();
			$prev   = isset( $existing[ $id ] ) ? $existing[ $id ] : array();

			$result[ $id ] = array(
				'id'            => $id,
				'name'          => sanitize_text_field( isset( $item['name'] ) ? $item['name'] : '' ),
				'max_occupancy' => isset( $rooms['maxOccupancy'] ) ? (int) $rooms['maxOccupancy'] : 0,
				'bedrooms'      => isset( $rooms['bedrooms'] ) ? (int) $rooms['bedrooms'] : 0,
				'bathrooms'     => isset( $rooms['bathrooms'] ) ? (int) $rooms['bathrooms'] : 0,
				'currency'      => isset( $detail['currency'] ) ? strtoupper( sanitize_text_field( $detail['currency'] ) ) : 'EUR',
				'price_min'     => isset( $detail['price']['minimal'] ) ? (float) $detail['price']['minimal'] : 0,
				'price_max'     => isset( $detail['price']['maximal'] ) ? (float) $detail['price']['maximal'] : 0,
				'city'          => isset( $loc['city'] ) ? sanitize_text_field( $loc['city'] ) : '',
				'timezone'      => isset( $detail['timeZone'] ) ? sanitize_text_field( (string) $detail['timeZone'] ) : '',
				'type'          => isset( $detail['type']['name'] ) ? sanitize_text_field( $detail['type']['name'] ) : '',
				// Local overrides survive a sync.
				'label'         => isset( $prev['label'] ) ? $prev['label'] : '',
				'enabled'       => isset( $prev['enabled'] ) ? (int) $prev['enabled'] : 1,
				'url'           => isset( $prev['url'] ) ? $prev['url'] : '',
				'max_guests'    => isset( $prev['max_guests'] ) ? (int) $prev['max_guests'] : 0,
			);
		}

		update_option( self::OPTION, $result, false );
		update_option( self::OPTION_SYNC, time(), false );
		Availability::purge();

		return count( $result );
	}

	/**
	 * Saves local overrides from the admin screen.
	 *
	 * @param array $overrides id => [label, enabled, url, max_guests].
	 * @return void
	 */
	public static function save_overrides( array $overrides ) {
		$all = self::all();
		foreach ( $all as $id => $prop ) {
			$o                        = isset( $overrides[ $id ] ) && is_array( $overrides[ $id ] ) ? $overrides[ $id ] : array();
			$all[ $id ]['label']      = isset( $o['label'] ) ? sanitize_text_field( $o['label'] ) : '';
			$all[ $id ]['enabled']    = empty( $o['enabled'] ) ? 0 : 1;
			$all[ $id ]['url']        = isset( $o['url'] ) ? esc_url_raw( $o['url'] ) : '';
			$all[ $id ]['max_guests'] = isset( $o['max_guests'] ) ? absint( $o['max_guests'] ) : 0;
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Last sync time.
	 *
	 * @return int
	 */
	public static function last_sync() {
		return (int) get_option( self::OPTION_SYNC, 0 );
	}
}
