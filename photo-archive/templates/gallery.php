<?php
/**
 * Bare gallery page. The theme header and footer are not printed.
 *
 * @package PhotoArchive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#f5f6f4">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'pa-standalone' ); ?>>
<?php wp_body_open(); ?>
<?php echo pa_gallery_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<?php wp_footer(); ?>
</body>
</html>
