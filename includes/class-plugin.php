<?php
/**
 * Main plugin class.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	private function boot() {
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ), 2 );

		Bookings::init();
		Rest::init();
		Frontend::init();
		Blocks::init();
		Elementor::init();
		Cron::init();
		Privacy::init();
		Site_Health::init();

		if ( is_admin() ) {
			Admin\Admin::init();
			Admin\Bookings_Admin::init();
		}

		/**
		 * Fires once Ostal is loaded. Add-ons hook here.
		 */
		do_action( 'ostal_loaded' );
	}

}
