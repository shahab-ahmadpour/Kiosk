<?php
/**
 * Remove the folder table and the Gallery Manager role.
 * Photos in the Media Library are left in place.
 *
 * @package PhotoArchive
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}pa_folders" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

delete_option( 'pa_db_version' );
delete_option( 'pa_page_id' );

remove_role( 'gallery_manager' );

$admin = get_role( 'administrator' );
if ( $admin ) {
	$admin->remove_cap( 'manage_photo_archive' );
}
