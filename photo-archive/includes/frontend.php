<?php
/**
 * Public gallery page.
 *
 * @package PhotoArchive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_enqueue_scripts', 'pa_front_assets' );
add_action( 'wp_enqueue_scripts', 'pa_dequeue_theme_assets', 100 );
add_filter( 'template_include', 'pa_template_include' );
add_shortcode( 'photo_archive', 'pa_shortcode' );
add_action( 'admin_bar_menu', 'pa_admin_bar', 80 );

/**
 * Publish the gallery page and use it as the site front page.
 *
 * @param bool $make_front Also set the page as the homepage.
 */
function pa_ensure_gallery_page( $make_front = false ) {
	$page_id = (int) get_option( 'pa_page_id' );
	$page    = $page_id ? get_post( $page_id ) : null;
	if ( ! $page || 'trash' === $page->post_status ) {
		$page_id = wp_insert_post(
			array(
				'post_title'   => 'Gallery',
				'post_name'    => 'gallery',
				'post_content' => '[photo_archive]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}
		$page_id = (int) $page_id;
		update_option( 'pa_page_id', $page_id );
	}

	if ( $make_front ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page_id );
	}
	return $page_id;
}

/**
 * Whether the current request is the gallery page.
 */
function pa_is_gallery_page() {
	$page_id = (int) get_option( 'pa_page_id' );
	return $page_id && is_page( $page_id );
}

/**
 * Use a bare template so the gallery is not wrapped in the theme header.
 *
 * @param string $template Current template path.
 */
function pa_template_include( $template ) {
	if ( pa_is_gallery_page() ) {
		return PA_DIR . 'templates/gallery.php';
	}
	return $template;
}

/**
 * Styles and script for the public gallery.
 */
function pa_front_assets() {
	if ( ! pa_is_gallery_page() ) {
		return;
	}
	wp_enqueue_style( 'photo-archive', PA_URL . 'assets/front.css', array(), PA_VERSION );
	wp_enqueue_script( 'photo-archive', PA_URL . 'assets/front.js', array(), PA_VERSION, true );
}

/**
 * Drop the theme stylesheet on the gallery page so the archive keeps its own layout.
 */
function pa_dequeue_theme_assets() {
	if ( ! pa_is_gallery_page() ) {
		return;
	}
	$keep = array( 'photo-archive', 'admin-bar', 'dashicons' );
	global $wp_styles;
	if ( $wp_styles instanceof WP_Styles ) {
		foreach ( (array) $wp_styles->queue as $handle ) {
			if ( ! in_array( $handle, $keep, true ) ) {
				wp_dequeue_style( $handle );
			}
		}
	}
}

/**
 * Shortcode renderer for the gallery page content.
 */
function pa_shortcode() {
	if ( ! pa_is_gallery_page() ) {
		wp_enqueue_style( 'photo-archive', PA_URL . 'assets/front.css', array(), PA_VERSION );
		wp_enqueue_script( 'photo-archive', PA_URL . 'assets/front.js', array(), PA_VERSION, true );
	}
	return pa_gallery_html();
}

/**
 * Heading shown on the public gallery.
 */
function pa_gallery_title() {
	$title = pa_clean_text( (string) get_option( 'pa_gallery_title', '' ), 120 );
	return '' === $title ? 'آرشیو تصاویر' : $title;
}

/**
 * Line under the gallery heading. An empty saved value stays empty.
 */
function pa_gallery_subtitle() {
	$stored = get_option( 'pa_gallery_subtitle', null );
	if ( null === $stored || false === $stored ) {
		return 'سال را باز کن و پوشه را انتخاب کن تا عکس‌ها دیده شوند.';
	}
	return pa_clean_text( (string) $stored, 240 );
}

/**
 * Gallery markup. The script reads the JSON block and draws the tree.
 */
function pa_gallery_html() {
	$data = array(
		'folders' => pa_folder_tree(),
	);
	$json = wp_json_encode(
		$data,
		JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);
	if ( ! is_string( $json ) ) {
		$json = '{}';
	}

	ob_start();
	?>
	<div class="page-shell">
		<header class="topbar">
			<a class="brand" href="#archive" id="pa-brand" aria-label="Photo Archive">
				<span class="brand-mark" aria-hidden="true">
					<svg viewBox="0 0 32 32" role="img" aria-label="Camera">
						<path d="M5.2 10.2h5l2-3h7.6l2 3h5A2.2 2.2 0 0 1 29 12.4v12.2a2.2 2.2 0 0 1-2.2 2.2H5.2A2.2 2.2 0 0 1 3 24.6V12.4a2.2 2.2 0 0 1 2.2-2.2Z" />
						<circle cx="16" cy="18.2" r="5.2" />
						<circle cx="24.2" cy="13.8" r="1.1" class="camera-flash" />
					</svg>
				</span>
				<span class="brand-name">PHOTO ARCHIVE</span>
			</a>
			<div class="topbar-right">
				<span class="archive-status"><i></i> DIGITAL COLLECTION</span>
				<span class="topbar-divider"></span>
				<span class="topbar-date" id="pa-date"></span>
			</div>
		</header>
		<main>
			<section class="intro" id="pa-intro">
				<div>
					<div class="eyebrow"><span></span> COLLECTIONS &amp; MOMENTS</div>
					<h1>لحظه‌ها،<br><em>ماندگار</em> می‌مانند.</h1>
				</div>
				<div class="intro-aside">
					<div class="aside-line"></div>
					<span>مرور خاطرات و رویدادها</span>
					<span class="aside-en">A VISUAL HISTORY</span>
				</div>
			</section>
			<section class="folder-head hidden" id="pa-folder-head">
				<button class="back-btn" id="pa-back" type="button">
					<span class="back-arrow" aria-hidden="true">→</span>
					بازگشت
				</button>
				<nav class="breadcrumbs" id="pa-crumbs" aria-label="مسیر"></nav>
				<h1 id="pa-folder-title"></h1>
			</section>
			<section class="toolbar">
				<div class="toolbar-caption"><span id="pa-count">۰</span> <span id="pa-count-label">مجموعه</span></div>
			</section>
			<section class="folder-grid" id="pa-folders" aria-label="پوشه‌ها"></section>
			<section class="photo-view hidden" id="pa-photos">
				<div class="view-heading" id="pa-photo-heading">
					<span class="photo-total" id="pa-photo-total"></span>
				</div>
				<div class="photo-grid" id="pa-photo-grid"></div>
			</section>
		</main>
		<footer>
			<span>PHOTO ARCHIVE</span>
			<span>VISUAL COLLECTION</span>
			<span id="pa-year">©</span>
		</footer>
	</div>
	<div class="lightbox hidden" id="pa-lightbox">
		<button class="lightbox-close" id="pa-close" type="button" aria-label="بستن">×</button>
		<button class="lightbox-nav lightbox-prev" id="pa-prev" type="button" aria-label="تصویر قبلی">‹</button>
		<div class="lightbox-content">
			<img id="pa-large" alt="">
			<span class="lightbox-caption" id="pa-caption"></span>
		</div>
		<button class="lightbox-nav lightbox-next" id="pa-next" type="button" aria-label="تصویر بعدی">›</button>
		<a class="lightbox-download" id="pa-download" href="#">
			<span aria-hidden="true">↓</span> دانلود تصویر
		</a>
	</div>
	<script type="application/json" id="pa-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
	<noscript><p class="pa-empty">برای دیدن عکس‌ها جاوااسکریپت مرورگر باید روشن باشد.</p></noscript>
	<?php
	return (string) ob_get_clean();
}

/**
 * Admin-bar shortcut back to the management screen.
 *
 * @param WP_Admin_Bar $bar Admin bar.
 */
function pa_admin_bar( $bar ) {
	if ( ! current_user_can( 'manage_photo_archive' ) ) {
		return;
	}
	$bar->add_node(
		array(
			'id'    => 'photo-archive',
			'title' => 'Photo Archive',
			'href'  => admin_url( 'admin.php?page=photo-archive' ),
		)
	);
}
