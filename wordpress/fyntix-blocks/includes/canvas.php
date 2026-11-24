<?php
/**
 * Block template canvas without the .wp-site-blocks wrapper, so <body> holds
 * #root directly exactly like the React site's index.html.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$fyntix_template_html = get_the_block_template_html();
$fyntix_template_html = preg_replace( '#^\s*<div class="wp-site-blocks">(.*)</div>\s*$#s', '$1', $fyntix_template_html );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8" />
	<?php wp_head(); ?>
</head>
<body<?php $fyntix_body_class = implode( ' ', get_body_class() ); echo '' !== $fyntix_body_class ? ' class="' . esc_attr( $fyntix_body_class ) . '"' : ''; ?>>
<?php wp_body_open(); ?>
<?php echo $fyntix_template_html; // phpcs:ignore ?>
<?php wp_footer(); ?>
</body>
</html>
