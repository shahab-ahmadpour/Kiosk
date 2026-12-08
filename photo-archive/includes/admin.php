<?php
/**
 * WordPress admin screens for folders and photos.
 *
 * @package PhotoArchive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'pa_admin_menu' );
add_action( 'admin_init', 'pa_handle_post', 1 );
add_action( 'admin_init', 'pa_limit_manager', 2 );
add_action( 'admin_enqueue_scripts', 'pa_admin_assets' );
add_action( 'wp_ajax_pa_upload_one', 'pa_ajax_upload_one' );
add_action( 'admin_notices', 'pa_activation_notice' );

/**
 * Top-level Photo Archive menu.
 */
function pa_admin_menu() {
	add_menu_page(
		'Photo Archive',
		'Photo Archive',
		'manage_photo_archive',
		'photo-archive',
		'pa_render_admin',
		'dashicons-format-gallery',
		26
	);
}

/**
 * Keep a Gallery Manager inside this plugin and their profile.
 */
function pa_limit_manager() {
	if ( current_user_can( 'manage_options' ) || ! current_user_can( 'manage_photo_archive' ) ) {
		return;
	}

	global $pagenow;
	$blocked = array(
		'index.php',
		'edit.php',
		'post.php',
		'post-new.php',
		'upload.php',
		'media-new.php',
		'edit-comments.php',
		'themes.php',
		'customize.php',
		'site-editor.php',
		'theme-install.php',
		'theme-editor.php',
		'plugins.php',
		'plugin-install.php',
		'plugin-editor.php',
		'options-general.php',
		'options.php',
		'options-writing.php',
		'options-reading.php',
		'options-discussion.php',
		'options-media.php',
		'options-permalink.php',
		'options-privacy.php',
		'tools.php',
		'import.php',
		'export.php',
		'users.php',
		'user-new.php',
		'user-edit.php',
		'update-core.php',
		'update.php',
	);

	if ( in_array( $pagenow, $blocked, true ) ) {
		wp_safe_redirect( admin_url( 'admin.php?page=photo-archive' ) );
		exit;
	}
}

/**
 * Load the small admin layout stylesheet.
 *
 * @param string $hook Current admin page hook.
 */
function pa_admin_assets( $hook ) {
	if ( 'toplevel_page_photo-archive' !== $hook ) {
		return;
	}
	wp_enqueue_style( 'photo-archive-admin', PA_URL . 'assets/admin.css', array(), PA_VERSION );
	wp_enqueue_script( 'photo-archive-admin', PA_URL . 'assets/admin.js', array(), PA_VERSION, true );
	wp_localize_script(
		'photo-archive-admin',
		'PA_UPLOAD',
		array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'pa_manage' ),
			'maxBytes' => pa_upload_max_bytes(),
		)
	);
}

/**
 * Point the administrator at the new menu once, right after activation.
 */
function pa_activation_notice() {
	if ( ! current_user_can( 'manage_photo_archive' ) ) {
		return;
	}
	$page_id = (int) get_option( 'pa_page_id' );
	if ( $page_id && get_post( $page_id ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>Photo Archive needs a page that contains the shortcode <code>[photo_archive]</code>.</p></div>';
}

/**
 * Handle folder and photo forms, then redirect.
 */
function pa_handle_post() {
	if ( empty( $_POST['pa_action'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_photo_archive' ) ) {
		wp_die( esc_html( 'You cannot manage this gallery.' ) );
	}

	check_admin_referer( 'pa_manage' );

	$action    = sanitize_key( wp_unslash( $_POST['pa_action'] ) );
	$folder_id = isset( $_POST['folder_id'] ) ? absint( $_POST['folder_id'] ) : 0;

	switch ( $action ) {
		case 'create_folder':
			pa_action_create_folder();
			break;
		case 'save_folder':
			pa_action_save_folder( $folder_id );
			break;
		case 'delete_folder':
			pa_action_delete_folder( $folder_id );
			break;
		case 'upload':
			pa_action_upload( $folder_id );
			break;
		case 'save_photo':
			pa_action_save_photo( $folder_id );
			break;
		case 'delete_photo':
			pa_action_delete_photo( $folder_id );
			break;
		case 'save_text':
			pa_action_save_text( $folder_id );
			break;
		default:
			pa_redirect( $folder_id, array( 'pa_notice' => 'missing' ) );
	}
}

/**
 * Create a folder and open it.
 */
function pa_action_create_folder() {
	$name   = isset( $_POST['folder_name'] ) ? pa_clean_text( wp_unslash( $_POST['folder_name'] ) ) : '';
	$parent = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
	$result = pa_create_folder( $name, $parent );
	if ( is_wp_error( $result ) ) {
		pa_redirect( $parent, array( 'pa_notice' => $result->get_error_code() ) );
	}
	pa_redirect( (int) $result, array( 'pa_notice' => 'created' ) );
}

/**
 * Rename the open folder and change its parent.
 *
 * @param int $folder_id Open folder.
 */
function pa_action_save_folder( $folder_id ) {
	$name   = isset( $_POST['folder_name'] ) ? pa_clean_text( wp_unslash( $_POST['folder_name'] ) ) : '';
	$parent = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
	$result = pa_update_folder( $folder_id, $name, $parent );
	if ( is_wp_error( $result ) ) {
		pa_redirect( $folder_id, array( 'pa_notice' => $result->get_error_code() ) );
	}
	pa_redirect( $folder_id, array( 'pa_notice' => 'saved' ) );
}

/**
 * Delete the open folder. A folder that still has photos needs the confirm box.
 *
 * @param int $folder_id Open folder.
 */
function pa_action_delete_folder( $folder_id ) {
	$folder = pa_get_folder( $folder_id );
	if ( ! $folder ) {
		pa_redirect( 0, array( 'pa_notice' => 'missing' ) );
	}

	$ids   = pa_descendant_ids( $folder_id );
	$needs = pa_count_in_folders( $ids ) > 0 || count( $ids ) > 1;
	if ( $needs && empty( $_POST['pa_confirm'] ) ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'confirm' ) );
	}

	$parent = (int) $folder->parent_id;
	$result = pa_delete_branch( $folder_id );
	if ( is_wp_error( $result ) ) {
		pa_redirect( $folder_id, array( 'pa_notice' => $result->get_error_code() ) );
	}
	pa_redirect( $parent, array( 'pa_notice' => 'deleted' ) );
}

/**
 * Upload one or more images into the open folder.
 *
 * @param int $folder_id Open folder.
 */
function pa_action_upload( $folder_id ) {
	if ( ! pa_get_folder( $folder_id ) ) {
		pa_redirect( 0, array( 'pa_notice' => 'missing' ) );
	}
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_die( esc_html( 'You cannot upload files.' ) );
	}

	$files = pa_uploaded_files( 'photos' );
	if ( ! $files ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'no-files' ) );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$uploaded = 0;
	$skipped  = 0;
	foreach ( $files as $file ) {
		$result = pa_upload_single_file( $file, $folder_id );
		if ( is_wp_error( $result ) ) {
			++$skipped;
			continue;
		}
		++$uploaded;
	}

	if ( ! $uploaded ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'none-uploaded' ) );
	}

	pa_redirect(
		$folder_id,
		array(
			'pa_notice'  => 'uploaded',
			'pa_count'   => $uploaded,
			'pa_skipped' => $skipped,
		)
	);
}

/**
 * Store one uploaded image in a folder.
 *
 * @param array<string,mixed> $file      One entry from $_FILES.
 * @param int                 $folder_id Folder ID.
 * @return int|WP_Error Attachment ID.
 */
function pa_upload_single_file( $file, $folder_id, $key = '' ) {
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 120 );
	}
	if ( function_exists( 'wp_raise_memory_limit' ) ) {
		wp_raise_memory_limit( 'image' );
	}
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'upload', 'This photo is larger than the server allows, or the upload was interrupted.' );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$checked = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
	$mime    = isset( $checked['type'] ) ? (string) $checked['type'] : '';
	if ( 0 !== strpos( $mime, 'image/' ) || 'image/svg+xml' === $mime ) {
		return new WP_Error( 'type', 'Use a JPG, PNG, WEBP, or GIF file.' );
	}

	add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array', 99 );
	add_filter( 'big_image_size_threshold', '__return_false', 99 );
	$_FILES['pa_single'] = $file;
	$attachment_id       = media_handle_upload( 'pa_single', 0 );
	remove_filter( 'intermediate_image_sizes_advanced', '__return_empty_array', 99 );
	remove_filter( 'big_image_size_threshold', '__return_false', 99 );

	if ( is_wp_error( $attachment_id ) ) {
		return $attachment_id;
	}
	if ( ! wp_attachment_is_image( $attachment_id ) ) {
		wp_delete_attachment( (int) $attachment_id, true );
		return new WP_Error( 'type', 'Use a JPG, PNG, WEBP, or GIF file.' );
	}

	$title = pa_clean_text( pathinfo( $file['name'], PATHINFO_FILENAME ), 200 );
	if ( '' === $title ) {
		$title = 'Photo';
	}
	wp_update_post(
		array(
			'ID'         => (int) $attachment_id,
			'post_title' => $title,
		)
	);
	update_post_meta( (int) $attachment_id, '_pa_folder_id', (int) $folder_id );
	if ( '' !== $key ) {
		update_post_meta( (int) $attachment_id, '_pa_upload_key', $key );
	}
	return (int) $attachment_id;
}

/**
 * A photo already stored in this folder from an earlier attempt.
 *
 * @param int    $folder_id Folder ID.
 * @param string $filename  Original file name.
 * @param int    $bytes     File size in bytes.
 * @param string $key       Client key for this exact file.
 */
function pa_find_uploaded_photo( $folder_id, $filename, $bytes, $key ) {
	$title = pa_clean_text( pathinfo( $filename, PATHINFO_FILENAME ), 200 );
	foreach ( pa_photos_for_folders( array( $folder_id ) ) as $photo ) {
		$stored_key = (string) get_post_meta( $photo->ID, '_pa_upload_key', true );
		if ( '' !== $key && $stored_key === $key ) {
			return (int) $photo->ID;
		}
		if ( '' === $title || $photo->post_title !== $title ) {
			continue;
		}
		$path = get_attached_file( $photo->ID );
		if ( $path && is_file( $path ) && (int) filesize( $path ) === (int) $bytes ) {
			return (int) $photo->ID;
		}
	}
	return 0;
}

/**
 * Accept one photo from the batch uploader.
 */
function pa_ajax_upload_one() {
	check_ajax_referer( 'pa_manage' );
	if ( ! current_user_can( 'manage_photo_archive' ) || ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( array( 'message' => 'You cannot upload files.' ), 403 );
	}

	$folder_id = isset( $_POST['folder_id'] ) ? absint( $_POST['folder_id'] ) : 0;
	if ( ! pa_get_folder( $folder_id ) ) {
		wp_send_json_error( array( 'message' => 'That folder was not found.' ), 404 );
	}
	if ( empty( $_FILES['photo'] ) || ! is_array( $_FILES['photo'] ) ) {
		wp_send_json_error( array( 'message' => 'Choose an image.' ), 400 );
	}

	$file = $_FILES['photo'];
	$key  = isset( $_POST['upload_key'] ) ? sanitize_text_field( wp_unslash( $_POST['upload_key'] ) ) : '';
	if ( function_exists( 'mb_substr' ) ) {
		$key = mb_substr( $key, 0, 190 );
	} else {
		$key = substr( $key, 0, 190 );
	}
	$existing = pa_find_uploaded_photo( $folder_id, (string) $file['name'], (int) $file['size'], $key );
	if ( $existing ) {
		wp_send_json_success(
			array(
				'id'      => $existing,
				'already' => true,
			)
		);
	}

	$result = pa_upload_single_file( $file, $folder_id, $key );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}
	wp_send_json_success( array( 'id' => $result ) );
}

/**
 * Maximum size of one photo, in bytes. Zero means the limit could not be read.
 */
function pa_upload_max_bytes() {
	$raw = trim( (string) ini_get( 'upload_max_filesize' ) );
	if ( '' === $raw ) {
		return 0;
	}
	$unit   = strtolower( substr( $raw, -1 ) );
	$number = (float) $raw;
	if ( 'g' === $unit ) {
		return (int) round( $number * 1024 * 1024 * 1024 );
	}
	if ( 'm' === $unit ) {
		return (int) round( $number * 1024 * 1024 );
	}
	if ( 'k' === $unit ) {
		return (int) round( $number * 1024 );
	}
	return (int) round( $number );
}

/**
 * Save the public gallery heading and the line under it.
 *
 * @param int $folder_id Open folder, so the screen stays put.
 */
function pa_action_save_text( $folder_id ) {
	$title = isset( $_POST['gallery_title'] ) ? pa_clean_text( wp_unslash( $_POST['gallery_title'] ), 120 ) : '';
	if ( '' === $title ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'empty-name' ) );
	}
	$subtitle = isset( $_POST['gallery_subtitle'] ) ? pa_clean_text( wp_unslash( $_POST['gallery_subtitle'] ), 240 ) : '';
	update_option( 'pa_gallery_title', $title );
	update_option( 'pa_gallery_subtitle', $subtitle );
	pa_redirect( $folder_id, array( 'pa_notice' => 'text-saved' ) );
}

/**
 * Save the title of one gallery photo.
 *
 * @param int $folder_id Open folder.
 */
function pa_action_save_photo( $folder_id ) {
	$photo_id = isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0;
	if ( pa_photo_folder( $photo_id ) !== $folder_id || ! $folder_id ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'missing' ) );
	}

	$title = isset( $_POST['photo_title'] ) ? pa_clean_text( wp_unslash( $_POST['photo_title'] ), 200 ) : '';
	if ( '' === $title ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'empty-name' ) );
	}

	wp_update_post(
		array(
			'ID'         => $photo_id,
			'post_title' => $title,
		)
	);
	pa_redirect( $folder_id, array( 'pa_notice' => 'photo-saved' ) );
}

/**
 * Permanently delete one gallery photo.
 *
 * @param int $folder_id Open folder.
 */
function pa_action_delete_photo( $folder_id ) {
	$photo_id = isset( $_POST['photo_id'] ) ? absint( $_POST['photo_id'] ) : 0;
	if ( pa_photo_folder( $photo_id ) !== $folder_id || ! $folder_id ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'missing' ) );
	}
	if ( ! wp_delete_attachment( $photo_id, true ) ) {
		pa_redirect( $folder_id, array( 'pa_notice' => 'missing' ) );
	}
	pa_redirect( $folder_id, array( 'pa_notice' => 'photo-deleted' ) );
}

/**
 * Normalize a single-file or multi-file upload field.
 *
 * @param string $key File input name without brackets.
 * @return array<int,array<string,mixed>>
 */
function pa_uploaded_files( $key ) {
	if ( empty( $_FILES[ $key ] ) || ! is_array( $_FILES[ $key ] ) ) {
		return array();
	}
	$bag = $_FILES[ $key ];
	if ( ! isset( $bag['name'] ) ) {
		return array();
	}
	if ( ! is_array( $bag['name'] ) ) {
		return array( $bag );
	}

	$files = array();
	foreach ( $bag['name'] as $index => $name ) {
		if ( '' === (string) $name ) {
			continue;
		}
		$files[] = array(
			'name'     => $bag['name'][ $index ],
			'type'     => $bag['type'][ $index ],
			'tmp_name' => $bag['tmp_name'][ $index ],
			'error'    => $bag['error'][ $index ],
			'size'     => $bag['size'][ $index ],
		);
	}
	return $files;
}

/**
 * Redirect back to the archive screen.
 *
 * @param int                  $folder_id Folder to open.
 * @param array<string,mixed>  $args      Extra query arguments.
 */
function pa_redirect( $folder_id, $args ) {
	$args['page']   = 'photo-archive';
	$args['folder'] = absint( $folder_id );
	wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
	exit;
}

/**
 * Admin page.
 */
function pa_render_admin() {
	if ( ! current_user_can( 'manage_photo_archive' ) ) {
		wp_die( esc_html( 'You cannot manage this gallery.' ) );
	}

	$folder_id = isset( $_GET['folder'] ) ? absint( $_GET['folder'] ) : 0;
	$folder    = $folder_id ? pa_get_folder( $folder_id ) : null;
	if ( $folder_id && ! $folder ) {
		$folder_id = 0;
	}

	$flat   = pa_flat_folders();
	$photos = $folder_id ? pa_photos_for_folders( array( $folder_id ) ) : array();
	echo '<div class="wrap pa-admin-wrap">';
	echo '<h1>Photo Archive</h1>';
	pa_admin_notice();
	echo '<div class="pa-admin-layout">';
	pa_render_tree( $flat, $folder_id );
	echo '<div class="pa-admin-main">';
	pa_render_text_form( $folder_id );
	if ( ! $folder ) {
		pa_render_intro();
	} else {
		pa_render_folder( $folder, $flat, $photos );
	}
	echo '</div></div></div>';
}

/**
 * Success and error messages from the redirect.
 */
function pa_admin_notice() {
	$code    = isset( $_GET['pa_notice'] ) ? sanitize_key( wp_unslash( $_GET['pa_notice'] ) ) : '';
	$count   = isset( $_GET['pa_count'] ) ? absint( $_GET['pa_count'] ) : 0;
	$skipped = isset( $_GET['pa_skipped'] ) ? absint( $_GET['pa_skipped'] ) : 0;
	if ( '' === $code ) {
		return;
	}

	$success = array(
		'created'       => 'Folder created. You can upload photos into it now.',
		'saved'         => 'Folder saved.',
		'deleted'       => 'Folder deleted.',
		'photo-saved'   => 'Photo title saved.',
		'photo-deleted' => 'Photo deleted.',
		'text-saved'    => 'Gallery text saved.',
	);
	$errors  = array(
		'empty-name'    => 'Enter a name.',
		'bad-parent'    => 'Choose a different folder. A folder cannot be moved inside itself.',
		'missing'       => 'That item was not found.',
		'db'            => 'The folder could not be saved. Try again.',
		'no-files'      => 'Choose at least one image.',
		'none-uploaded' => 'No image was uploaded. Use JPG, PNG, WEBP, or GIF.',
		'confirm'       => 'Tick the confirmation box before deleting a folder that still has photos or subfolders.',
	);

	if ( 'uploaded' === $code ) {
		$message = sprintf( '%d photo(s) uploaded.', $count );
		if ( $skipped ) {
			$message .= sprintf( ' %d file(s) were skipped because they were not images.', $skipped );
		}
		$class = 'notice-success';
	} elseif ( isset( $success[ $code ] ) ) {
		$message = $success[ $code ];
		$class   = 'notice-success';
	} elseif ( isset( $errors[ $code ] ) ) {
		$message = $errors[ $code ];
		$class   = 'notice-error';
	} else {
		return;
	}

	echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
}

/**
 * Left-hand folder tree.
 *
 * @param array<int,array{id:int,name:string,depth:int,count:int}> $flat      Folders.
 * @param int                                                       $folder_id Open folder.
 */
function pa_render_tree( $flat, $folder_id ) {
	echo '<aside class="pa-admin-tree">';
	echo '<a class="pa-folder-link' . ( 0 === $folder_id ? ' is-current' : '' ) . '" href="' . esc_url( pa_admin_url( 0 ) ) . '"><span>All folders</span></a>';
	foreach ( $flat as $row ) {
		$class = 'pa-folder-link' . ( $folder_id === $row['id'] ? ' is-current' : '' );
		$style = 'padding-left:' . (int) ( 12 + ( $row['depth'] * 18 ) ) . 'px';
		echo '<a class="' . esc_attr( $class ) . '" style="' . esc_attr( $style ) . '" href="' . esc_url( pa_admin_url( $row['id'] ) ) . '">';
		echo '<span class="pa-folder-name">' . esc_html( $row['name'] ) . '</span>';
		echo '<span class="pa-count">' . (int) $row['count'] . '</span>';
		echo '</a>';
	}
	echo '</aside>';
}

/**
 * First screen, before a folder is selected.
 */
function pa_render_intro() {
	$page_id = (int) get_option( 'pa_page_id' );
	$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
	echo '<h2>Folders</h2>';
	echo '<p>Select a folder, or create the first one. Visitors see the tree on <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">the gallery page</a>.</p>';
	pa_render_create_form( 0 );
}

/**
 * Forms and photos for the open folder.
 *
 * @param object                                                   $folder Open folder.
 * @param array<int,array{id:int,name:string,depth:int,count:int}> $flat   Folders.
 * @param object[]                                                 $photos Direct photos.
 */
function pa_render_folder( $folder, $flat, $photos ) {
	$folder_id = (int) $folder->id;
	echo '<p class="pa-path">' . esc_html( pa_folder_path( $folder_id ) ) . '</p>';
	echo '<h2>' . esc_html( $folder->name ) . '</h2>';

	echo '<div class="pa-admin-forms">';
	pa_render_create_form( $folder_id );

	echo '<form method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '" class="pa-box">';
	wp_nonce_field( 'pa_manage' );
	echo '<input type="hidden" name="pa_action" value="save_folder">';
	echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
	echo '<h3>Rename or move</h3>';
	echo '<label>Name <input type="text" name="folder_name" value="' . esc_attr( $folder->name ) . '" maxlength="191" required></label>';
	echo '<label>Move to <select name="parent_id">';
	echo '<option value="0"' . selected( 0, (int) $folder->parent_id, false ) . '>Top level</option>';
	foreach ( $flat as $row ) {
		if ( $row['id'] === $folder_id || in_array( $row['id'], pa_descendant_ids( $folder_id ), true ) ) {
			continue;
		}
		$label = str_repeat( '— ', (int) $row['depth'] ) . $row['name'];
		echo '<option value="' . (int) $row['id'] . '"' . selected( (int) $row['id'], (int) $folder->parent_id, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';
	echo '<p><button class="button button-primary" type="submit">Save folder</button></p>';
	echo '</form>';

	pa_render_delete_form( $folder_id );
	echo '</div>';

	echo '<form id="pa-upload-form" method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '" enctype="multipart/form-data" class="pa-box">';
	wp_nonce_field( 'pa_manage' );
	echo '<input type="hidden" name="pa_action" value="upload">';
	echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
	echo '<h3>Upload photos</h3>';
	echo '<p>Select the whole set. Each photo is sent on its own, and the next one starts only after this one is saved. Selecting the same photos again does not create copies.</p>';
	echo '<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>';
	echo '<p><button class="button button-primary" type="submit">Upload</button></p>';
	echo '<p id="pa-upload-status" class="pa-upload-status" hidden></p>';
	echo '</form>';

	echo '<h3>Photos in this folder</h3>';
	if ( ! $photos ) {
		echo '<p>This folder has no photos yet. Photos in subfolders stay in those subfolders.</p>';
		return;
	}

	echo '<div class="pa-photo-grid">';
	foreach ( $photos as $photo ) {
		$thumb = wp_get_attachment_image_url( (int) $photo->ID, 'medium' );
		if ( ! $thumb ) {
			$thumb = wp_get_attachment_image_url( (int) $photo->ID, 'full' );
		}
		echo '<article class="pa-photo-card">';
		if ( $thumb ) {
			echo '<img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $photo->post_title ) . '">';
		}
		echo '<form method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '">';
		wp_nonce_field( 'pa_manage' );
		echo '<input type="hidden" name="pa_action" value="save_photo">';
		echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
		echo '<input type="hidden" name="photo_id" value="' . (int) $photo->ID . '">';
		echo '<input type="text" name="photo_title" value="' . esc_attr( $photo->post_title ) . '" maxlength="200" required>';
		echo '<button class="button" type="submit">Save title</button>';
		echo '</form>';
		echo '<form method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '" onsubmit="return confirm(\'Delete this photo permanently?\');">';
		wp_nonce_field( 'pa_manage' );
		echo '<input type="hidden" name="pa_action" value="delete_photo">';
		echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
		echo '<input type="hidden" name="photo_id" value="' . (int) $photo->ID . '">';
		echo '<button class="button button-link-delete" type="submit">Delete photo</button>';
		echo '</form>';
		echo '</article>';
	}
	echo '</div>';
}

/**
 * Fields for the public heading.
 *
 * @param int $folder_id Open folder.
 */
function pa_render_text_form( $folder_id ) {
	echo '<form method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '" class="pa-box">';
	wp_nonce_field( 'pa_manage' );
	echo '<input type="hidden" name="pa_action" value="save_text">';
	echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
	echo '<h2>Gallery text</h2>';
	echo '<label>Title <input type="text" name="gallery_title" value="' . esc_attr( pa_gallery_title() ) . '" maxlength="120" required></label>';
	echo '<label>Subtitle <input type="text" name="gallery_subtitle" value="' . esc_attr( pa_gallery_subtitle() ) . '" maxlength="240"></label>';
	echo '<p><button class="button button-primary" type="submit">Save text</button></p>';
	echo '</form>';
}

/**
 * New-folder form. The open folder is the default parent.
 *
 * @param int $parent_id Default parent.
 */
function pa_render_create_form( $parent_id ) {
	echo '<form method="post" action="' . esc_url( pa_admin_url( $parent_id ) ) . '" class="pa-box">';
	wp_nonce_field( 'pa_manage' );
	echo '<input type="hidden" name="pa_action" value="create_folder">';
	echo '<h3>New folder</h3>';
	echo '<label>Name <input type="text" name="folder_name" maxlength="191" autocomplete="off" required></label>';
	echo '<label>Create inside <select name="parent_id">';
	echo '<option value="0"' . selected( 0, $parent_id, false ) . '>Top level</option>';
	foreach ( pa_flat_folders() as $row ) {
		$label = str_repeat( '— ', (int) $row['depth'] ) . $row['name'];
		echo '<option value="' . (int) $row['id'] . '"' . selected( (int) $row['id'], $parent_id, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';
	echo '<p><button class="button button-primary" type="submit">Create folder</button></p>';
	echo '</form>';
}

/**
 * Delete control. Non-empty folders need an explicit checkbox.
 *
 * @param int $folder_id Open folder.
 */
function pa_render_delete_form( $folder_id ) {
	$ids   = pa_descendant_ids( $folder_id );
	$needs = pa_count_in_folders( $ids ) > 0 || count( $ids ) > 1;
	echo '<form method="post" action="' . esc_url( pa_admin_url( $folder_id ) ) . '" class="pa-box" onsubmit="return confirm(\'Delete this folder?\');">';
	wp_nonce_field( 'pa_manage' );
	echo '<input type="hidden" name="pa_action" value="delete_folder">';
	echo '<input type="hidden" name="folder_id" value="' . (int) $folder_id . '">';
	echo '<h3>Delete folder</h3>';
	if ( $needs ) {
		echo '<label class="pa-check"><input type="checkbox" name="pa_confirm" value="1"> Delete this folder, its subfolders, and every photo inside them.</label>';
	} else {
		echo '<p>This folder is empty.</p>';
	}
	echo '<p><button class="button button-link-delete" type="submit">Delete folder</button></p>';
	echo '</form>';
}

/**
 * Admin URL for a folder.
 *
 * @param int $folder_id Folder ID.
 */
function pa_admin_url( $folder_id ) {
	return add_query_arg(
		array(
			'page'   => 'photo-archive',
			'folder' => absint( $folder_id ),
		),
		admin_url( 'admin.php' )
	);
}

/**
 * "Parent / Child" label for the open folder.
 *
 * @param int $folder_id Folder ID.
 */
function pa_folder_path( $folder_id ) {
	$names = array();
	$guard = 0;
	while ( $folder_id && $guard < 50 ) {
		$folder = pa_get_folder( $folder_id );
		if ( ! $folder ) {
			break;
		}
		array_unshift( $names, $folder->name );
		$folder_id = (int) $folder->parent_id;
		++$guard;
	}
	return implode( ' / ', $names );
}
