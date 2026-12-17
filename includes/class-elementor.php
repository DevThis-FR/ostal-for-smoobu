<?php
/**
 * Elementor integration.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor.
 */
class Elementor {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
	}

	/**
	 * Registers the widget.
	 *
	 * @param \Elementor\Widgets_Manager $manager Manager.
	 * @return void
	 */
	public static function register_widgets( $manager ) {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once OSTAL_DIR . 'includes/Elementor/class-widget.php';
		$manager->register( new Elementor\Widget() );
	}
}
