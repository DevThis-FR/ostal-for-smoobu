<?php
/**
 * Plugin Name:       Ostal for Smoobu
 * Plugin URI:        https://extensions.devthis.fr/en/ostal-pro/
 * Description:       Direct bookings for Smoobu hosts: live availability calendar, instant price quotes, booking requests or instant reservations synced to Smoobu, and Smoobu's own booking engine.
 * Version:           1.0.6
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            DevThis
 * Author URI:        https://devthis.fr/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ostal-for-smoobu
 * Domain Path:       /languages
 *
 * Ostal is not affiliated with, endorsed or sponsored by Smoobu GmbH.
 * "Smoobu" is a trademark of its respective owner.
 *
 * @package Ostal
 */

defined( 'ABSPATH' ) || exit;

define( 'OSTAL_VERSION', '1.0.6' );
define( 'OSTAL_FILE', __FILE__ );
define( 'OSTAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'OSTAL_URL', plugin_dir_url( __FILE__ ) );
define( 'OSTAL_SLUG', 'ostal-for-smoobu' );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Ostal\\' ) || 0 === strpos( $class_name, 'Ostal\\Pro\\' ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( 'Ostal\\' ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$file     = 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		$path     = OSTAL_DIR . 'includes/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

require_once OSTAL_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'Ostal\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Ostal\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Ostal\\Plugin', 'instance' ), 5 );
