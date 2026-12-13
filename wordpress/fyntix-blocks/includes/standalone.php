<?php
/**
 * Works with ANY active theme.
 *
 * The Fyntix theme's templates only wrap the page in the app shell (`fyntix/app`:
 * #root, navigation, background canvas, footer, cookie banner). When another theme is active
 * (for example Hostinger's AI theme preinstalled on new sites) its own template is used
 * instead, the shell is missing and nothing animates. This file takes over the front-end
 * template in that case and prints the same document the Fyntix theme would, and switches
 * to the Fyntix theme once when it is installed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** True when the Fyntix theme (or a child of it) is the active theme. */
function fyntix_theme_active() {
	$theme = wp_get_theme();
	return 'fyntix' === $theme->get( 'TextDomain' ) || ( $theme->parent() && 'fyntix' === $theme->parent()->get( 'TextDomain' ) );
}

/** Whether the plugin renders the whole document itself (another theme is active). */
function fyntix_standalone_mode() {
	return ! empty( $GLOBALS['fyntix_standalone'] );
}

add_filter( 'template_include', function ( $template ) {
	if ( is_admin() || is_embed() || fyntix_theme_active() || ! apply_filters( 'fyntix_standalone_template', true ) ) {
		return $template;
	}
	$GLOBALS['fyntix_standalone'] = true;
	return FYNTIX_BLOCKS_PATH . 'includes/standalone-template.php';
}, 101 );

/** Block markup of the shell for the current request (same as the theme's templates). */
function fyntix_standalone_markup() {
	if ( is_404() ) {
		$inner = '<!-- wp:html --><section class="px-gutter max-md:px-gutter-mobile flex min-h-screen flex-col items-center justify-center gap-6 pointer-events-auto"><h1 class="text-7xl">Page not found</h1><a href="/" class="underline">Back to home</a></section><!-- /wp:html -->';
	} elseif ( is_archive() || is_search() ) {
		$inner = '<!-- wp:fyntix/blog-index /-->';
	} else {
		$inner = '<!-- wp:fyntix/page-content /-->';
	}
	return '<!-- wp:fyntix/app -->' . $inner . '<!-- /wp:fyntix/app -->';
}

// The other theme's own CSS/JS, global styles and font faces must not leak into the original design.
add_action( 'wp_enqueue_scripts', function () {
	if ( ! fyntix_standalone_mode() ) {
		return;
	}
	$theme_urls = array_filter( array( get_stylesheet_directory_uri(), get_template_directory_uri() ) );
	foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
		foreach ( $deps->queue as $handle ) {
			$src = isset( $deps->registered[ $handle ] ) ? (string) $deps->registered[ $handle ]->src : '';
			foreach ( $theme_urls as $url ) {
				if ( '' !== $src && 0 === strpos( $src, $url ) ) {
					$deps === wp_styles() ? wp_dequeue_style( $handle ) : wp_dequeue_script( $handle );
					break;
				}
			}
		}
	}
	wp_dequeue_style( 'global-styles' );
	wp_dequeue_style( 'classic-theme-styles' );
}, 9999 );
add_action( 'wp_head', function () {
	if ( fyntix_standalone_mode() ) {
		remove_action( 'wp_head', 'wp_print_font_faces', 50 );
		remove_action( 'wp_head', 'wp_print_font_faces_from_style_variations', 50 );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles_css_custom_properties', 1 );
	}
}, 0 );
/**
 * Switch to the Fyntix theme once when it is installed but another theme is active, so the
 * site matches the original even where a host preinstalls its own theme. Disable with
 * add_filter( 'fyntix_auto_activate_theme', '__return_false' ).
 */
add_action( 'init', function () {
	if ( get_option( 'fyntix_theme_autoswitch' ) || fyntix_theme_active() || wp_installing() || ! apply_filters( 'fyntix_auto_activate_theme', true ) ) {
		return;
	}
	update_option( 'fyntix_theme_autoswitch', 1 );
	$theme = wp_get_theme( 'fyntix-theme' );
	if ( $theme->exists() && $theme->is_allowed() ) {
		switch_theme( 'fyntix-theme' );
	}
}, 5 );
