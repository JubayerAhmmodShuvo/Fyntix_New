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

/** The original site is <html lang="en-CA">. */
add_filter( 'language_attributes', function ( $output ) {
	return preg_replace( '/lang="[^"]*"/', 'lang="en-CA"', $output );
} );

/**
 * Fallback when Fyntix Blocks is inactive: the templates use fyntix/* blocks, which
 * would otherwise render nothing (blank pages). Register simple stand-ins so pages,
 * posts and the blog stay readable (plain content, basic styling) until the plugin
 * is activated again.
 */
add_action( 'init', function () {
	if ( function_exists( 'fyntix_render_app' ) || ! function_exists( 'register_block_type' ) ) {
		return;
	}
	register_block_type( 'fyntix/app', array(
		'render_callback' => function ( $attributes, $content ) {
			$out  = '<header style="padding:24px 5vw;border-bottom:1px solid #e5e5e5"><a href="' . esc_url( home_url( '/' ) ) . '" style="font-weight:600;font-size:20px;color:#111;text-decoration:none">' . esc_html( get_bloginfo( 'name' ) ) . '</a></header>';
			$out .= '<main id="main-content" style="max-width:860px;margin:0 auto;padding:48px 5vw;font:17px/1.6 system-ui,sans-serif;color:#222">' . $content . '</main>';
			return $out;
		},
	) );
	register_block_type( 'fyntix/page-content', array(
		'render_callback' => function () {
			if ( is_home() ) {
				return fyntix_theme_fallback_list();
			}
			$post = get_post();
			if ( ! $post ) {
				return '';
			}
			$body = has_block( 'fyntix/section', $post ) || preg_match( '/<!-- wp:fyntix\//', $post->post_content )
				? '<p>' . esc_html( get_the_excerpt( $post ) ) . '</p>'
				: apply_filters( 'the_content', $post->post_content ); // phpcs:ignore
			return '<h1>' . esc_html( get_the_title( $post ) ) . '</h1>' . $body;
		},
	) );
	register_block_type( 'fyntix/blog-index', array( 'render_callback' => 'fyntix_theme_fallback_list' ) );
	register_block_type( 'fyntix/section', array( 'render_callback' => '__return_empty_string' ) );
} );

function fyntix_theme_fallback_list() {
	$out = '<h1>' . esc_html( is_archive() ? wp_strip_all_tags( get_the_archive_title() ) : 'Blogs' ) . '</h1><ul style="list-style:none;padding:0">';
	foreach ( get_posts( array( 'numberposts' => 50 ) ) as $p ) {
		$out .= '<li style="margin:0 0 20px"><a href="' . esc_url( get_permalink( $p ) ) . '" style="font-weight:600">' . esc_html( get_the_title( $p ) ) . '</a><br>' . esc_html( get_the_excerpt( $p ) ) . '</li>';
	}
	return $out . '</ul>';
}
