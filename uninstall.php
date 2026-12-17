<?php
/**
 * Uninstall: removes data only if the site owner asked for it in Ostal > Advanced.
 *
 * @package Ostal
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$ostal_settings = get_option( 'ostal_settings', array() );
if ( empty( $ostal_settings['delete_on_remove'] ) ) {
	return;
}

$ostal_options = array(
	'ostal_settings',
	'ostal_api_key',
	'ostal_api_secret',
	'ostal_account',
	'ostal_properties',
	'ostal_properties_synced',
	'ostal_cache_versions',
	'ostal_webhook_token',
	'ostal_webhook_state',
	'ostal_log',
	'ostal_last_error',
	'ostal_version',
);
foreach ( $ostal_options as $ostal_option ) {
	delete_option( $ostal_option );
}

$ostal_ids = get_posts(
	array(
		'post_type'      => 'ostal_booking',
		'post_status'    => 'any',
		'fields'         => 'ids',
		'posts_per_page' => -1,
	)
);
foreach ( $ostal_ids as $ostal_id ) {
	wp_delete_post( $ostal_id, true );
}

$ostal_role = get_role( 'administrator' );
if ( $ostal_role ) {
	$ostal_role->remove_cap( 'manage_ostal' );
}
wp_clear_scheduled_hook( 'ostal_daily' );
