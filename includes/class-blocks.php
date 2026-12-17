<?php
/**
 * Block editor integration (server-side rendered blocks, no build step).
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks.
 */
class Blocks {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	/**
	 * Registers the editor script and the blocks.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_script(
			'ostal-blocks-editor',
			OSTAL_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			OSTAL_VERSION,
			true
		);
		wp_set_script_translations( 'ostal-blocks-editor', 'ostal-for-smoobu' );

		$properties = array();
		foreach ( Properties::enabled() as $id => $p ) {
			$properties[] = array(
				'value' => (int) $id,
				'label' => Properties::label( $id ) . ' (#' . (int) $id . ')',
			);
		}
		wp_add_inline_script(
			'ostal-blocks-editor',
			'window.ostalBlocks = ' . wp_json_encode(
				array(
					'properties' => $properties,
					'engineUrl'  => (string) Settings::get( 'engine_url', '' ),
					'i18n'       => array(
						'property'      => __( 'Property', 'ostal-for-smoobu' ),
						'months'        => __( 'Months displayed', 'ostal-for-smoobu' ),
						'prices'        => __( 'Show nightly prices', 'ostal-for-smoobu' ),
						'title'         => __( 'Title (optional)', 'ostal-for-smoobu' ),
						'url'           => __( 'Booking engine URL (leave empty to use the settings)', 'ostal-for-smoobu' ),
						'consent'       => __( 'Load only after a click (privacy)', 'ostal-for-smoobu' ),
						'noProperties'  => __( 'No property yet: connect Smoobu and sync your properties in Ostal > Settings.', 'ostal-for-smoobu' ),
						'settings'      => __( 'Settings', 'ostal-for-smoobu' ),
						'firstProperty' => __( 'First enabled property', 'ostal-for-smoobu' ),
					),
				)
			) . ';',
			'before'
		);

		register_block_type(
			OSTAL_DIR . 'blocks/booking',
			array( 'render_callback' => array( __CLASS__, 'render_booking' ) )
		);
		register_block_type(
			OSTAL_DIR . 'blocks/calendar',
			array( 'render_callback' => array( __CLASS__, 'render_calendar' ) )
		);
		register_block_type(
			OSTAL_DIR . 'blocks/engine',
			array( 'render_callback' => array( __CLASS__, 'render_engine' ) )
		);
	}

	/**
	 * Converts block attributes to shortcode attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return array
	 */
	private static function atts( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		return array(
			'apartment' => isset( $attributes['apartment'] ) ? (int) $attributes['apartment'] : 0,
			'months'    => isset( $attributes['months'] ) ? (int) $attributes['months'] : 2,
			'prices'    => ! empty( $attributes['prices'] ) ? 'yes' : 'no',
			'title'     => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
			'class'     => isset( $attributes['align'] ) ? 'align' . sanitize_html_class( $attributes['align'] ) : '',
		);
	}

	/**
	 * Renders ostal/booking.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_booking( $attributes ) {
		return Frontend::shortcode_booking( self::atts( $attributes ) );
	}

	/**
	 * Renders ostal/calendar.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_calendar( $attributes ) {
		return Frontend::shortcode_calendar( self::atts( $attributes ) );
	}

	/**
	 * Renders ostal/engine.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public static function render_engine( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$atts       = array( 'consent' => ! isset( $attributes['consent'] ) || $attributes['consent'] ? 'yes' : 'no' );
		if ( ! empty( $attributes['url'] ) ) {
			$atts['url'] = (string) $attributes['url'];
		}
		return Frontend::shortcode_engine( $atts );
	}
}
