<?php
/**
 * Plugin Name: Fyntix Blocks
 * Plugin URI: https://fyntix.com
 * Description: The original Fyntix site sections as server-rendered Gutenberg blocks, with the original CSS, Three.js particles, GSAP motion, tabs and carousels.
 * Version: 3.0.0
 * Author: Fyntix Team
 * License: GPL v2 or later
 * Text Domain: fyntix-blocks
 * Requires at least: 6.5
 * Requires PHP: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FYNTIX_BLOCKS_VERSION', '3.0.0' );
define( 'FYNTIX_BLOCKS_FILE', __FILE__ );
define( 'FYNTIX_BLOCKS_PATH', plugin_dir_path( __FILE__ ) );
define( 'FYNTIX_BLOCKS_URL', plugin_dir_url( __FILE__ ) );

require_once FYNTIX_BLOCKS_PATH . 'includes/media.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/render.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/pages.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/blog.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/enquiry.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/auto-setup.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/seo.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/parity.php';
require_once FYNTIX_BLOCKS_PATH . 'includes/standalone.php';

/** Public asset base (mirrors the React site's /public folder). */
function fyntix_public_url() {
	return untrailingslashit( FYNTIX_BLOCKS_URL . 'public' );
}

/** Asset version derived from build output so caches bust on rebuild. */
function fyntix_asset_version( $rel ) {
	$file = FYNTIX_BLOCKS_PATH . $rel;
	return file_exists( $file ) ? (string) filemtime( $file ) : FYNTIX_BLOCKS_VERSION;
}

add_action( 'init', function () {
	foreach ( glob( FYNTIX_BLOCKS_PATH . 'blocks/*/block.json' ) as $json ) {
		register_block_type( dirname( $json ) );
	}

	register_block_type( 'fyntix/app', array(
		'title'           => 'Fyntix: Page shell',
		'category'        => 'fyntix',
		'attributes'      => array(
			'navPath'   => array( 'type' => 'string', 'default' => '/' ),
			'scenePath' => array( 'type' => 'string', 'default' => '/' ),
			'shell'     => array( 'type' => 'string', 'default' => 'home' ),
		),
		'supports'        => array( 'html' => false, 'className' => false, 'inserter' => false ),
		'render_callback' => 'fyntix_render_app',
		'editor_script'   => 'fyntix-blocks-editor',
	) );
	register_block_type( 'fyntix/page-content', array(
		'title'           => 'Fyntix: Page sections',
		'category'        => 'fyntix',
		'supports'        => array( 'html' => false, 'className' => false, 'inserter' => false ),
		'render_callback' => 'fyntix_render_page_content',
		'editor_script'   => 'fyntix-blocks-editor',
	) );

	// Shared script handles: one app module that imports the single Three.js chunk.
	wp_register_style( 'fyntix-app', FYNTIX_BLOCKS_URL . 'assets/app/fyntix-app.css', array(), fyntix_asset_version( 'assets/app/fyntix-app.css' ) );
	wp_register_style( 'fyntix-app-editor', FYNTIX_BLOCKS_URL . 'editor/editor.css', array( 'fyntix-app' ), fyntix_asset_version( 'editor/editor.css' ) );
	if ( function_exists( 'wp_register_script_module' ) ) {
		wp_register_script_module( 'fyntix-three', FYNTIX_BLOCKS_URL . 'assets/app/fyntix-three.js', array(), fyntix_asset_version( 'assets/app/fyntix-three.js' ) );
		wp_register_script_module( 'fyntix-app', FYNTIX_BLOCKS_URL . 'assets/app/fyntix-app.js', array( 'fyntix-three' ), fyntix_asset_version( 'assets/app/fyntix-app.js' ) );
	}
	wp_register_script( 'fyntix-blocks-editor', FYNTIX_BLOCKS_URL . 'editor/editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch', 'wp-plugins', 'wp-data', 'wp-editor' ), fyntix_asset_version( 'editor/editor.js' ), true );
} );

add_filter( 'block_categories_all', function ( $categories ) {
	array_unshift( $categories, array( 'slug' => 'fyntix', 'title' => __( 'Fyntix', 'fyntix-blocks' ), 'icon' => null ) );
	return $categories;
} );

/** Front end: original stylesheet + app module, and drop core CSS that would override it. */
add_action( 'wp_enqueue_scripts', function () {
	if ( is_admin() ) {
		return;
	}
	wp_enqueue_style( 'fyntix-app' );
	if ( function_exists( 'wp_enqueue_script_module' ) ) {
		wp_enqueue_script_module( 'fyntix-app' );
	}
	// theme.json global styles and core block CSS are unlayered and would beat the
	// original Tailwind layers (e.g. link underlines); the original markup needs neither.
	wp_dequeue_style( 'global-styles' );
	wp_dequeue_style( 'classic-theme-styles' );
	if ( ! is_singular( 'post' ) ) {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
	}
}, 100 );

// Original site shows native emoji; WordPress would swap them for images.
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );

add_action( 'wp_head', function () {
	$pub = fyntix_public_url();
	printf( "<script>window.__FYNTIX_PUBLIC__=%s;window.__FYNTIX_MEDIA__=%s;</script>\n", wp_json_encode( $pub ), wp_json_encode( fyntix_media_url() ) );
	echo '<meta name="theme-color" content="#f7f7f7">' . "\n";
	foreach ( array( 'InterDisplay-Regular.woff2', 'InterDisplay-Medium.woff2' ) as $font ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $pub . '/fonts/' . $font ) );
	}
	printf( '<link rel="preload" as="image" href="%s">' . "\n", esc_url( $pub . '/brand-assets/logos/wordmark/fyntix-navbar.png' ) );
	printf( '<link rel="icon" href="%s" type="image/png" sizes="32x32">' . "\n", esc_url( $pub . '/brand-assets/fyntix-y-transparent-32.png' ) );
}, 1 );

/**
 * Editor canvas (iframe) only: original CSS for the server-side previews. Injected
 * into the iframe's resolved assets so it never restyles the editor UI itself.
 */
add_filter( 'block_editor_settings_all', function ( $settings ) {
	if ( isset( $settings['__unstableResolvedAssets']['styles'] ) ) {
		foreach ( array( 'assets/app/fyntix-app.css', 'editor/editor.css' ) as $css ) {
			$settings['__unstableResolvedAssets']['styles'] .= sprintf( '<link rel="stylesheet" href="%s" media="all" />', esc_url( FYNTIX_BLOCKS_URL . $css . '?ver=' . fyntix_asset_version( $css ) ) );
		}
		$settings['__unstableResolvedAssets']['styles'] .= '<script>window.__FYNTIX_PUBLIC__=' . wp_json_encode( fyntix_public_url() ) . ';window.__FYNTIX_MEDIA__=' . wp_json_encode( fyntix_media_url() ) . ';</script>';
	}
	return $settings;
} );

/** Editor: generic inspector for every section block (edit copy + images). */
add_action( 'enqueue_block_editor_assets', function () {
	$blocks = array();
	foreach ( glob( FYNTIX_BLOCKS_PATH . 'blocks/*/fields.json' ) as $json ) {
		$name            = 'fyntix/' . basename( dirname( $json ) );
		$blocks[ $name ] = json_decode( file_get_contents( $json ), true ); // phpcs:ignore
	}
	wp_add_inline_script( 'fyntix-blocks-editor', 'window.fyntixBlocks=' . wp_json_encode( array( 'blocks' => $blocks, 'publicUrl' => fyntix_public_url() ) ) . ';', 'before' );
} );

/** The original site is <html lang="en-CA"> (also set by the theme). */
add_filter( 'language_attributes', function ( $output ) {
	return preg_replace( '/lang="[^"]*"/', 'lang="en-CA"', $output );
}, 20 );
