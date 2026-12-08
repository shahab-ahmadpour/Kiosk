<?php
/**
 * Plugin Name: Photo Archive
 * Description: Folder tree for photos. Visitors can browse. A Gallery Manager can create folders, upload photos, and delete them.
 * Version: 1.2.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Shahab
 * License: GPL-2.0-or-later
 * Text Domain: photo-archive
 *
 * @package PhotoArchive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PA_VERSION', '1.2.4' );
define( 'PA_FILE', __FILE__ );
define( 'PA_DIR', plugin_dir_path( __FILE__ ) );
define( 'PA_URL', plugin_dir_url( __FILE__ ) );

require_once PA_DIR . 'includes/folders.php';
require_once PA_DIR . 'includes/admin.php';
require_once PA_DIR . 'includes/frontend.php';

register_activation_hook( __FILE__, 'pa_activate' );
add_action( 'plugins_loaded', 'pa_ensure_caps' );
add_filter( 'user_has_cap', 'pa_grant_admin_cap', 10, 4 );
add_filter( 'map_meta_cap', 'pa_map_attachment_delete', 10, 4 );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'pa_plugin_links' );

/**
 * Create the folder table, the manager role, and the public gallery page.
 */
function pa_activate() {
	pa_install_table();
	pa_ensure_caps();
	pa_ensure_gallery_page( true );
	flush_rewrite_rules();
}

/**
 * Give administrators the gallery capability, and create the manager role once.
 */
function pa_ensure_caps() {
	$admin = get_role( 'administrator' );
	if ( $admin && ! $admin->has_cap( 'manage_photo_archive' ) ) {
		$admin->add_cap( 'manage_photo_archive' );
	}

	$role = get_role( 'gallery_manager' );
	if ( ! $role ) {
		add_role(
			'gallery_manager',
			'Gallery Manager',
			array(
				'read'                 => true,
				'upload_files'         => true,
				'manage_photo_archive' => true,
			)
		);
		return;
	}

	if ( ! $role->has_cap( 'manage_photo_archive' ) || ! $role->has_cap( 'upload_files' ) ) {
		$role->add_cap( 'read' );
		$role->add_cap( 'upload_files' );
		$role->add_cap( 'manage_photo_archive' );
	}
}

/**
 * Administrators can manage the gallery on the same request the role is updated.
 *
 * @param array<string,bool> $allcaps All capabilities for the user.
 * @return array<string,bool>
 */
function pa_grant_admin_cap( $allcaps, $caps, $args, $user ) {
	unset( $caps, $args, $user );
	if ( ! empty( $allcaps['manage_options'] ) ) {
		$allcaps['manage_photo_archive'] = true;
	}
	return $allcaps;
}

/**
 * Let a Gallery Manager delete only photos that belong to this gallery.
 *
 * @param string[] $required Primitive caps required.
 * @param string   $cap      Requested capability.
 * @param int      $user_id  User ID.
 * @param array    $args     Extra arguments. The attachment ID is first.
 * @return string[]
 */
function pa_map_attachment_delete( $required, $cap, $user_id, $args ) {
	if ( 'delete_post' !== $cap || empty( $args[0] ) ) {
		return $required;
	}

	$post = get_post( (int) $args[0] );
	if ( ! $post || 'attachment' !== $post->post_type ) {
		return $required;
	}

	$folder_id = (int) get_post_meta( $post->ID, '_pa_folder_id', true );
	if ( ! $folder_id ) {
		return $required;
	}

	$user = get_userdata( $user_id );
	if ( $user && ! empty( $user->allcaps['manage_photo_archive'] ) ) {
		return array( 'manage_photo_archive' );
	}

	return $required;
}

/**
 * Add an Open link on the Plugins screen.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function pa_plugin_links( $links ) {
	$url      = admin_url( 'admin.php?page=photo-archive' );
	$links[]  = '<a href="' . esc_url( $url ) . '">Open</a>';
	return $links;
}
