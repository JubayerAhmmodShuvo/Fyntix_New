<?php
/**
 * Auto-setup: builds the homepage from the original sections in the original order,
 * creates the Blog page and sets the reading options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FYNTIX_SETUP_VERSION', 2 );

/** Homepage block markup: every section from the original home page, in order. */
function fyntix_get_homepage_content() {
	$sections = array( 'hero', 'logo-strip', 'growth-stats', 'platform-results', 'our-work', 'services', 'timeline', 'report', 'testimonials', 'company' );
	$out      = array();
	foreach ( $sections as $s ) {
		$out[] = '<!-- wp:fyntix/' . $s . ' /-->';
	}
	return implode( "\n\n", $out );
}

function fyntix_blocks_auto_setup( $force = false ) {
	if ( ! $force && (int) get_option( 'fyntix_blocks_setup_version' ) >= FYNTIX_SETUP_VERSION ) {
		return;
	}

	// Home page: reuse the one we created before (v1) or the current front page if it is ours.
	$home_id = (int) get_option( 'fyntix_home_page_id' );
	if ( ! $home_id && 'page' === get_option( 'show_on_front' ) ) {
		$front = get_post( (int) get_option( 'page_on_front' ) );
		if ( $front && false !== strpos( $front->post_content, 'wp:fyntix/' ) ) {
			$home_id = $front->ID;
		}
	}
	$home = array(
		'post_title'   => 'Home',
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => fyntix_get_homepage_content(),
	);
	if ( $home_id && get_post( $home_id ) ) {
		$home['ID'] = $home_id;
		wp_update_post( wp_slash( $home ) );
	} else {
		$home_id = wp_insert_post( wp_slash( $home ) );
	}

	$blog_id = (int) get_option( 'page_for_posts' );
	if ( ! $blog_id || ! get_post( $blog_id ) ) {
		$existing = get_page_by_path( 'blog' );
		$blog_id  = $existing ? $existing->ID : wp_insert_post( array(
			'post_title'  => 'Blog',
			'post_name'   => 'blog',
			'post_type'   => 'page',
			'post_status' => 'publish',
		) );
	}
	// The Blog page body is rendered by the theme's home.html (fyntix/blog-index).
	wp_update_post( array( 'ID' => $blog_id, 'post_content' => '' ) );

	if ( $home_id && ! is_wp_error( $home_id ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home_id );
		update_option( 'fyntix_home_page_id', $home_id );
	}
	if ( $blog_id && ! is_wp_error( $blog_id ) ) {
		update_option( 'page_for_posts', $blog_id );
	}

	if ( ! get_posts( array( 'post_type' => 'post', 'numberposts' => 1, 'title' => 'Welcome to Fyntix' ) ) && ! get_option( 'fyntix_sample_post_done' ) ) {
		wp_insert_post( array(
			'post_title'   => 'Welcome to Fyntix',
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_excerpt' => 'How Fyntix connects Search & AI Visibility with Paid Media & Content.',
			'post_content' => "<!-- wp:paragraph -->\n<p>Fyntix is a business growth agency connecting Search &amp; AI Visibility with Paid Media &amp; Content.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">How we help businesses grow</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>We bring SEO, GEO, AEO and AIO into one strategy: understanding your audience, finding the questions that matter, and making your expertise clear across the pages and platforms they use.</p>\n<!-- /wp:paragraph -->",
		) );
		update_option( 'fyntix_sample_post_done', 1 );
	}

	update_option( 'fyntix_blocks_setup_version', FYNTIX_SETUP_VERSION );
	update_option( 'fyntix_blocks_setup_complete', true );
	flush_rewrite_rules( false );
}

register_activation_hook( FYNTIX_BLOCKS_FILE, 'fyntix_blocks_auto_setup' );
// Upgrades from v1 (plugin replaced without re-activation).
add_action( 'admin_init', function () {
	if ( (int) get_option( 'fyntix_blocks_setup_version' ) < FYNTIX_SETUP_VERSION ) {
		fyntix_blocks_auto_setup();
	}
} );
