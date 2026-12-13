<?php
/** Full document used when another theme is active (see standalone.php). Mirrors canvas.php. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$fyntix_html  = do_blocks( fyntix_standalone_markup() );
$fyntix_class = implode( ' ', get_body_class() );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8" />
	<?php wp_head(); ?>
</head>
<body<?php echo '' !== $fyntix_class ? ' class="' . esc_attr( $fyntix_class ) . '"' : ''; ?>>
<?php wp_body_open(); ?>
<?php echo $fyntix_html; // phpcs:ignore ?>
<?php wp_footer(); ?>
</body>
</html>
