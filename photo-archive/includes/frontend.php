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
		'title'    => pa_gallery_title(),
		'subtitle' => pa_gallery_subtitle(),
		'folders'  => pa_folder_tree(),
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
	<div class="pa-app">
		<header class="pa-header">
			<div class="pa-wrap">
				<p class="pa-kicker">بایگانی دیدارها</p>
				<h1 id="pa-site-title"><?php echo esc_html( pa_gallery_title() ); ?></h1>
				<p class="pa-sub" id="pa-site-subtitle"><?php echo esc_html( pa_gallery_subtitle() ); ?></p>
			</div>
		</header>
		<main class="pa-wrap">
			<div class="pa-stage">
				<aside class="pa-index">
					<div class="pa-index-head">
						<h2>پوشه‌ها</h2>
						<input id="pa-search" type="search" placeholder="جست‌وجوی پوشه یا عکس" autocomplete="off">
					</div>
					<nav class="pa-tree" id="pa-tree" aria-label="پوشه‌ها"></nav>
				</aside>
				<section class="pa-room" id="pa-room">
					<div class="pa-welcome" id="pa-welcome">
						<p class="pa-welcome-kicker">ورود به آرشیو</p>
						<h2>اول پوشه را باز کن</h2>
						<p>در این صفحه عکس‌ها یکجا نشان داده نمی‌شوند. سال یا پوشه را از فهرست باز کن، بعد زیرپوشه را انتخاب کن تا عکس‌های همان بخش بیاید.</p>
					</div>
					<div class="pa-album" id="pa-album" hidden>
						<button class="pa-back" id="pa-back" type="button">بازگشت به پوشه‌ها</button>
						<p class="pa-crumb" id="pa-crumb"></p>
						<div class="pa-album-head">
							<h2 id="pa-current-title"></h2>
							<p id="pa-current-description"></p>
						</div>
						<div class="pa-grid" id="pa-gallery"></div>
						<p class="pa-empty" id="pa-empty" hidden>در این پوشه هنوز عکسی ثبت نشده است.</p>
					</div>
				</section>
			</div>
		</main>
		<dialog id="pa-viewer" aria-label="نمایش عکس">
			<div class="pa-viewer-bar">
				<p id="pa-count"></p>
				<button id="pa-close" class="pa-text-btn" type="button">بستن</button>
			</div>
			<div class="pa-viewer-stage">
				<button id="pa-prev" class="pa-side pa-side-prev" type="button">قبلی</button>
				<img id="pa-large" alt="">
				<button id="pa-next" class="pa-side pa-side-next" type="button">بعدی</button>
			</div>
			<div class="pa-viewer-foot">
				<strong id="pa-large-title"></strong>
				<a id="pa-modal-download" href="#">دانلود</a>
			</div>
		</dialog>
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
