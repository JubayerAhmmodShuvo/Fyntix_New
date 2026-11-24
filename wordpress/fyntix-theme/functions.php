<?php
/**
 * Fyntix theme. Layout, styles and scripts come from the Fyntix Blocks plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
} );

add_filter( 'excerpt_length', function () {
	return 30;
} );
add_filter( 'excerpt_more', function () {
	return '…';
} );

/** Warn admins when the required plugin is missing. */
add_action( 'admin_notices', function () {
	if ( ! function_exists( 'fyntix_render_section' ) && current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-error"><p>The Fyntix theme needs the <strong>Fyntix Blocks</strong> plugin. Install and activate fyntix-blocks.zip.</p></div>';
	}
} );
