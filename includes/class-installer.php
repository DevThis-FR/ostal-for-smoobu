<?php
/**
 * Activation, deactivation and upgrades.
 *
 * @package Ostal
 */

namespace Ostal;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Installer {

	const CAPABILITY = 'manage_ostal';

	/**
	 * Runs on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::add_caps();
		Settings::ensure_defaults();
		Webhook::ensure_token();
		Cron::schedule();
		update_option( 'ostal_version', OSTAL_VERSION, false );
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Cron::unschedule();
	}

	/**
	 * Runs on every load to apply upgrades.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = get_option( 'ostal_version' );
		if ( OSTAL_VERSION === $installed ) {
			return;
		}
		self::activate();
	}

	/**
	 * Grants the plugin capability to administrators.
	 *
	 * @return void
	 */
	public static function add_caps() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
	}
}
