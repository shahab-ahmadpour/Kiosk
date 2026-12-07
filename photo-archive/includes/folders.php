<?php
/**
 * Folder storage and photo lookups.
 *
 * @package PhotoArchive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Folder table name, including the WordPress prefix.
 */
function pa_table() {
	global $wpdb;
	return $wpdb->prefix . 'pa_folders';
}

/**
 * Create or update the folder table.
 */
function pa_install_table() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = pa_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
		name varchar(191) NOT NULL DEFAULT '',
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY parent_id (parent_id)
	) {$charset};";

	dbDelta( $sql );
	update_option( 'pa_db_version', PA_VERSION );
	pa_get_folders( true );
}

/**
 * Clean a folder or photo name.
 *
 * @param mixed $value Raw value.
 * @param int   $limit Maximum characters.
 */
function pa_clean_text( $value, $limit = 191 ) {
	$value = sanitize_text_field( (string) $value );
	$value = trim( $value );
	if ( '' === $value ) {
		return '';
	}
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $value, 0, $limit );
	}
	return substr( $value, 0, $limit );
}

/**
 * All folders, ordered by name.
 *
 * @param bool $refresh Skip the in-request cache.
 * @return object[]
 */
function pa_get_folders( $refresh = false ) {
	global $wpdb;

	static $cache = null;
	if ( $refresh ) {
		$cache = null;
	}
	if ( is_array( $cache ) ) {
		return $cache;
	}

	$table = pa_table();
	$rows  = $wpdb->get_results( "SELECT id, parent_id, name FROM {$table} ORDER BY name ASC, id ASC" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
	$cache = is_array( $rows ) ? $rows : array();
	return $cache;
}

/**
 * One folder, or null.
 *
 * @param int $id Folder ID.
 */
function pa_get_folder( $id ) {
	$id = absint( $id );
	if ( ! $id ) {
		return null;
	}
	foreach ( pa_get_folders() as $folder ) {
		if ( (int) $folder->id === $id ) {
			return $folder;
		}
	}
	return null;
}

/**
 * Folder ID plus every folder nested inside it.
 *
 * @param int $id Folder ID.
 * @return int[]
 */
function pa_descendant_ids( $id ) {
	$id        = absint( $id );
	$by_parent = array();
	foreach ( pa_get_folders() as $folder ) {
		$by_parent[ (int) $folder->parent_id ][] = (int) $folder->id;
	}

	$seen  = array();
	$stack = array( $id );
	while ( $stack ) {
		$current = (int) array_pop( $stack );
		if ( ! $current || isset( $seen[ $current ] ) ) {
			continue;
		}
		$seen[ $current ] = $current;
		if ( ! empty( $by_parent[ $current ] ) ) {
			foreach ( $by_parent[ $current ] as $child_id ) {
				$stack[] = $child_id;
			}
		}
	}
	return array_values( $seen );
}

/**
 * Create a folder. Returns the new ID or a WP_Error.
 *
 * @param string $name      Folder name.
 * @param int    $parent_id Parent folder, or 0 for the top level.
 * @return int|WP_Error
 */
function pa_create_folder( $name, $parent_id ) {
	global $wpdb;

	$name      = pa_clean_text( $name );
	$parent_id = absint( $parent_id );
	if ( '' === $name ) {
		return new WP_Error( 'empty-name', 'Enter a folder name.' );
	}
	if ( $parent_id && ! pa_get_folder( $parent_id ) ) {
		return new WP_Error( 'bad-parent', 'Choose a valid folder.' );
	}

	$inserted = $wpdb->insert(
		pa_table(),
		array(
			'parent_id'  => $parent_id,
			'name'       => $name,
			'created_at' => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%s' )
	);
	if ( ! $inserted ) {
		return new WP_Error( 'db', 'Could not create the folder.' );
	}

	pa_get_folders( true );
	return (int) $wpdb->insert_id;
}

/**
 * Rename a folder and move it under a new parent.
 *
 * @param int    $id        Folder ID.
 * @param string $name      New name.
 * @param int    $parent_id New parent, or 0.
 * @return true|WP_Error
 */
function pa_update_folder( $id, $name, $parent_id ) {
	global $wpdb;

	$id        = absint( $id );
	$name      = pa_clean_text( $name );
	$parent_id = absint( $parent_id );
	if ( ! pa_get_folder( $id ) ) {
		return new WP_Error( 'missing', 'That folder was not found.' );
	}
	if ( '' === $name ) {
		return new WP_Error( 'empty-name', 'Enter a folder name.' );
	}
	if ( $parent_id === $id || in_array( $parent_id, pa_descendant_ids( $id ), true ) ) {
		return new WP_Error( 'bad-parent', 'A folder cannot be placed inside itself.' );
	}
	if ( $parent_id && ! pa_get_folder( $parent_id ) ) {
		return new WP_Error( 'bad-parent', 'Choose a valid folder.' );
	}

	$updated = $wpdb->update(
		pa_table(),
		array(
			'name'      => $name,
			'parent_id' => $parent_id,
		),
		array( 'id' => $id ),
		array( '%s', '%d' ),
		array( '%d' )
	);
	if ( false === $updated ) {
		return new WP_Error( 'db', 'Could not save the folder.' );
	}

	pa_get_folders( true );
	return true;
}

/**
 * Delete a folder, its subfolders, and the photos stored in them.
 *
 * @param int $id Folder ID.
 * @return true|WP_Error
 */
function pa_delete_branch( $id ) {
	global $wpdb;

	$id = absint( $id );
	if ( ! pa_get_folder( $id ) ) {
		return new WP_Error( 'missing', 'That folder was not found.' );
	}

	$ids = pa_descendant_ids( $id );
	foreach ( pa_photos_for_folders( $ids ) as $photo ) {
		if ( ! wp_delete_attachment( (int) $photo->ID, true ) ) {
			return new WP_Error( 'missing', 'A photo could not be deleted.' );
		}
	}

	$table        = pa_table();
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ($placeholders)", $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL

	pa_get_folders( true );
	return true;
}

/**
 * How many photos are stored directly in each folder.
 *
 * @return array<int,int>
 */
function pa_photo_counts() {
	global $wpdb;

	$rows = $wpdb->get_results(
		"SELECT meta_value AS folder_id, COUNT(*) AS total
		FROM {$wpdb->postmeta}
		WHERE meta_key = '_pa_folder_id'
		GROUP BY meta_value"
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (int) $row->folder_id ] = (int) $row->total;
	}
	return $counts;
}

/**
 * Photo count for a set of folders.
 *
 * @param int[] $ids Folder IDs.
 */
function pa_count_in_folders( $ids ) {
	$counts = pa_photo_counts();
	$total  = 0;
	foreach ( $ids as $id ) {
		$id     = (int) $id;
		$total += isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
	}
	return $total;
}

/**
 * Attachments stored in the given folders, newest first.
 *
 * @param int[] $ids Folder IDs.
 * @return object[]
 */
function pa_photos_for_folders( $ids ) {
	global $wpdb;

	$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
	if ( ! $ids ) {
		return array();
	}

	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$sql          = "SELECT p.ID, p.post_title, p.post_excerpt, CAST(m.meta_value AS UNSIGNED) AS folder_id
		FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id
		WHERE p.post_type = 'attachment'
			AND p.post_status = 'inherit'
			AND m.meta_key = '_pa_folder_id'
			AND CAST(m.meta_value AS UNSIGNED) IN ($placeholders)
		ORDER BY p.post_date DESC, p.ID DESC";

	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	return is_array( $rows ) ? $rows : array();
}

/**
 * Folder ID for a gallery photo, or 0 when the attachment is not in the gallery.
 *
 * @param int $attachment_id Attachment ID.
 */
function pa_photo_folder( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	$post          = get_post( $attachment_id );
	if ( ! $post || 'attachment' !== $post->post_type ) {
		return 0;
	}
	return (int) get_post_meta( $attachment_id, '_pa_folder_id', true );
}

/**
 * Nested folders and the public photo fields used by the gallery page.
 *
 * @return array<int,array<string,mixed>>
 */
function pa_folder_tree() {
	$folders = pa_get_folders();
	$ids     = array();
	$names   = array();
	foreach ( $folders as $folder ) {
		$ids[]                      = (int) $folder->id;
		$names[ (int) $folder->id ] = $folder->name;
	}

	$photos_by_folder = array();
	foreach ( pa_photos_for_folders( $ids ) as $photo ) {
		$folder_id = (int) $photo->folder_id;
		$full      = wp_get_attachment_image_url( (int) $photo->ID, 'full' );
		if ( ! $full ) {
			continue;
		}
		$thumb = wp_get_attachment_image_url( (int) $photo->ID, 'medium_large' );
		$file  = wp_get_attachment_url( (int) $photo->ID );
		$path  = get_attached_file( (int) $photo->ID );

		$photos_by_folder[ $folder_id ][] = array(
			'title'        => $photo->post_title,
			'description'  => $photo->post_excerpt,
			'folderName'   => isset( $names[ $folder_id ] ) ? $names[ $folder_id ] : '',
			'thumbUrl'     => $thumb ? $thumb : $full,
			'imageUrl'     => $full,
			'downloadUrl'  => $file ? $file : $full,
			'downloadName' => $path ? basename( $path ) : '',
		);
	}

	$by_parent = array();
	foreach ( $folders as $folder ) {
		$by_parent[ (int) $folder->parent_id ][] = $folder;
	}

	$build = function ( $parent_id ) use ( &$build, $by_parent, $photos_by_folder ) {
		$nodes = array();
		if ( empty( $by_parent[ $parent_id ] ) ) {
			return $nodes;
		}
		foreach ( $by_parent[ $parent_id ] as $folder ) {
			$folder_id = (int) $folder->id;
			$nodes[]   = array(
				'id'       => $folder_id,
				'name'     => $folder->name,
				'photos'   => isset( $photos_by_folder[ $folder_id ] ) ? $photos_by_folder[ $folder_id ] : array(),
				'children' => $build( $folder_id ),
			);
		}
		return $nodes;
	};

	return $build( 0 );
}

/**
 * Flat folder list with depth, for the admin dropdowns.
 *
 * @return array<int,array{id:int,name:string,depth:int,count:int}>
 */
function pa_flat_folders() {
	$by_parent = array();
	foreach ( pa_get_folders() as $folder ) {
		$by_parent[ (int) $folder->parent_id ][] = $folder;
	}
	$direct = pa_photo_counts();
	$rows   = array();

	$walk = function ( $parent_id, $depth ) use ( &$walk, $by_parent, &$rows ) {
		if ( empty( $by_parent[ $parent_id ] ) ) {
			return;
		}
		foreach ( $by_parent[ $parent_id ] as $folder ) {
			$rows[] = array(
				'id'    => (int) $folder->id,
				'name'  => $folder->name,
				'depth' => $depth,
			);
			$walk( (int) $folder->id, $depth + 1 );
		}
	};
	$walk( 0, 0 );

	foreach ( $rows as $index => $row ) {
		$total = 0;
		foreach ( pa_descendant_ids( $row['id'] ) as $folder_id ) {
			$total += isset( $direct[ $folder_id ] ) ? $direct[ $folder_id ] : 0;
		}
		$rows[ $index ]['count'] = $total;
	}
	return $rows;
}
