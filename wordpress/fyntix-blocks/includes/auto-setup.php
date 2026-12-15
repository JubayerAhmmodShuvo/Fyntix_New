<?php
/**
 * Auto-setup: recreates the whole original site in WordPress.
 *  - Home page from the original home sections (editable section blocks), as front page.
 *  - Every other original route as a page (same slugs and hierarchy) or, under /feed/, a post.
 *  - Blog page served at /feed/, pretty permalinks (/feed/%postname%/ for posts).
 * Existing content is never overwritten: pages already created are left as edited.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FYNTIX_SETUP_VERSION', 5 );
define( 'FYNTIX_REWRITE_VERSION', 6 );

/** Homepage block markup: every section from the original home page, in order. */
function fyntix_get_homepage_content() {
	$sections = array( 'hero', 'logo-strip', 'growth-stats', 'platform-results', 'our-work', 'services', 'timeline', 'report', 'testimonials', 'company', 'site-footer' );
	$out      = array();
	foreach ( $sections as $s ) {
		$out[] = '<!-- wp:fyntix/' . $s . ' /-->';
	}
	return implode( "\n\n", $out );
}

/**
 * Post date for an imported route: the original modified date at 09:00, but never in the
 * future (a future date would make WordPress schedule the page instead of publishing it,
 * so it would 404 until then).
 */
function fyntix_route_date( $route ) {
	$now = current_time( 'mysql' );
	if ( empty( $route['modified'] ) ) {
		return $now;
	}
	$date = $route['modified'] . ' 09:00:00';
	return $date > $now ? $now : $date;
}

/** Owner for created content: the first administrator (setup can run before anyone is logged in). */
function fyntix_setup_author() {
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
	return $admins ? (int) $admins[0] : 0;
}

function fyntix_sections_markup( $route, $from = 0 ) {
	$out = array();
	foreach ( array_keys( $route['sections'] ) as $i ) {
		if ( $i >= $from ) {
			$out[] = '<!-- wp:fyntix/section {"ref":"' . $route['key'] . '/' . $i . '"} /-->';
		}
	}
	return implode( "\n\n", $out );
}

function fyntix_find_by_route( $path, $type ) {
	$found = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_fyntix_route', 'meta_value' => $path ) ); // phpcs:ignore
	return $found ? (int) $found[0] : 0;
}

function fyntix_route_meta( $id, $path, $route ) {
	update_post_meta( $id, '_fyntix_route', $path );
	update_post_meta( $id, '_fyntix_seo_title', $route['title'] );
	update_post_meta( $id, '_fyntix_seo_description', $route['description'] );
	if ( $route['archived'] ) {
		update_post_meta( $id, '_fyntix_archived', 1 );
	}
}

/** Page at $path (creating URL-only parents as 404 placeholders). */
function fyntix_ensure_page( $path, $route = null ) {
	$segments = array_values( array_filter( explode( '/', $path ) ) );
	$parent   = 0;
	$id       = 0;
	foreach ( $segments as $n => $seg ) {
		$sub  = '/' . implode( '/', array_slice( $segments, 0, $n + 1 ) );
		$last = $n === count( $segments ) - 1;
		$id   = $route && $last ? fyntix_find_by_route( $sub, 'page' ) : 0;
		if ( ! $id ) {
			$existing = get_page_by_path( ltrim( $sub, '/' ) );
			$id       = $existing ? (int) $existing->ID : 0;
		}
		if ( ! $id ) {
			$is_route = $last && $route;
			$id       = wp_insert_post( wp_slash( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_author'  => fyntix_setup_author(),
				'post_name'    => $seg,
				'post_parent'  => $parent,
				'post_title'   => $is_route ? trim( explode( ' | ', $route['title'] )[0] ) : ucwords( str_replace( '-', ' ', $seg ) ),
				'post_excerpt' => $is_route ? $route['description'] : '',
				'post_content' => $is_route ? fyntix_sections_markup( $route ) : '',
				'post_date'    => $is_route ? fyntix_route_date( $route ) : current_time( 'mysql' ),
			) ) );
			if ( is_wp_error( $id ) || ! $id ) {
				return 0;
			}
			if ( $is_route ) {
				fyntix_route_meta( $id, $sub, $route );
			} else {
				update_post_meta( $id, '_fyntix_placeholder', 1 );
			}
		}
		$parent = $id;
	}
	return $id;
}

function fyntix_ensure_post( $path, $route, $listing ) {
	if ( fyntix_find_by_route( $path, 'post' ) ) {
		return;
	}
	$slug  = substr( $path, strlen( '/feed/' ) );
	$title = trim( preg_replace( '/ \| Fyntix( Archive)?$/', '', $route['title'] ) );
	$cat   = 0;
	if ( ! empty( $listing['topic'] ) ) {
		$term = term_exists( $listing['topic'], 'category' );
		$term = $term ? $term : wp_insert_term( $listing['topic'], 'category' );
		$cat  = is_wp_error( $term ) ? 0 : (int) $term['term_id'];
	}
	$id = wp_insert_post( wp_slash( array(
		'post_type'     => 'post',
		'post_status'   => 'publish',
		'post_author'   => fyntix_setup_author(),
		'post_name'     => $slug,
		'post_title'    => $title,
		'post_excerpt'  => $route['description'],
		'post_content'  => fyntix_sections_markup( $route ),
		'post_date'     => fyntix_route_date( $route ),
		'menu_order'    => (int) ( $listing['order'] ?? 999 ),
		'post_category' => $cat ? array( $cat ) : array(),
	) ) );
	if ( is_wp_error( $id ) || ! $id ) {
		return;
	}
	fyntix_route_meta( $id, $path, $route );
	update_post_meta( $id, '_fyntix_orig_title', $title );
	update_post_meta( $id, '_fyntix_orig_excerpt', $route['description'] );
	if ( $listing ) {
		update_post_meta( $id, '_fyntix_listed', 1 );
		update_post_meta( $id, '_fyntix_minutes', (int) $listing['minutes'] );
		if ( ! empty( $listing['card'] ) ) {
			update_post_meta( $id, '_fyntix_card', wp_slash( $listing['card'] ) );
		}
		if ( ! empty( $listing['item'] ) ) {
			update_post_meta( $id, '_fyntix_item', wp_slash( $listing['item'] ) );
		}
	}
}

function fyntix_blocks_auto_setup( $force = false ) {
	$done = (int) get_option( 'fyntix_blocks_setup_version' );
	if ( ! $force && $done >= FYNTIX_SETUP_VERSION ) {
		return;
	}
	update_option( 'fyntix_blocks_setup_version', FYNTIX_SETUP_VERSION ); // claim first: no double runs
	$GLOBALS['fyntix_in_setup'] = true;

	// Pretty permalinks: pages keep the original paths, posts live under /feed/.
	update_option( 'permalink_structure', '/feed/%postname%/' );
	update_option( 'category_base', 'topic' );
	update_option( 'tag_base', 'tag' );

	// Fresh installs: WordPress' sample content does not exist on the original site.
	if ( ! $done ) {
		$hello = get_page_by_path( 'hello-world', OBJECT, 'post' );
		if ( $hello && 'Hello world!' === $hello->post_title ) {
			wp_delete_post( $hello->ID, true );
		}
		$sample = get_page_by_path( 'sample-page' );
		if ( $sample && 'Sample Page' === $sample->post_title ) {
			wp_delete_post( $sample->ID, true );
		}
		$privacy = get_page_by_path( 'privacy-policy' );
		if ( $privacy && 'draft' === $privacy->post_status && ! get_post_meta( $privacy->ID, '_fyntix_route', true ) ) {
			wp_delete_post( $privacy->ID, true ); // core's draft; the original privacy page replaces it
		}
	}
	foreach ( get_posts( array( 'post_type' => 'post', 'numberposts' => 5, 'title' => 'Welcome to Fyntix', 'post_status' => 'any' ) ) as $p ) {
		if ( get_option( 'fyntix_sample_post_done' ) && false !== strpos( $p->post_content, 'Fyntix is a business growth agency connecting' ) ) {
			wp_delete_post( $p->ID, true ); // v1/v2 placeholder post
		}
	}

	// Pages/posts an earlier run left scheduled (route date later than the site clock): publish them now.
	foreach ( get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'future', 'numberposts' => -1, 'meta_key' => '_fyntix_route' ) ) as $scheduled ) { // phpcs:ignore
		wp_update_post( array( 'ID' => $scheduled->ID, 'post_status' => 'publish', 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ) ) );
	}

	// Home.
	$routes  = fyntix_routes()['routes'];
	$home_id = (int) get_option( 'fyntix_home_page_id' );
	if ( $home_id && get_post( $home_id ) ) {
		$home = get_post( $home_id );
		if ( false === strpos( $home->post_content, 'wp:fyntix/site-footer' ) ) {
			wp_update_post( array( 'ID' => $home_id, 'post_content' => $home->post_content . "\n\n<!-- wp:fyntix/site-footer /-->" ) );
		}
	} else {
		$home_id = wp_insert_post( wp_slash( array(
			'post_title'   => 'Home',
			'post_author'  => fyntix_setup_author(),
			'post_name'    => 'home',
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_content' => fyntix_get_homepage_content(),
		) ) );
	}
	if ( $home_id && ! is_wp_error( $home_id ) && isset( $routes['/'] ) ) {
		fyntix_route_meta( $home_id, '/', $routes['/'] );
	}

	// Blog page (/feed/): the original index (live list of posts) + its footer.
	$blog_id = (int) get_option( 'page_for_posts' );
	if ( ! $blog_id || ! get_post( $blog_id ) ) {
		$existing = get_page_by_path( 'blog' );
		$blog_id  = $existing ? $existing->ID : wp_insert_post( array( 'post_title' => 'Blogs', 'post_author' => fyntix_setup_author(), 'post_name' => 'blog', 'post_type' => 'page', 'post_status' => 'publish' ) );
	}
	if ( isset( $routes['/feed'] ) && ! has_block( 'fyntix/blog-index', $blog_id ) ) {
		wp_update_post( wp_slash( array( 'ID' => $blog_id, 'post_title' => 'Blogs', 'post_content' => "<!-- wp:fyntix/blog-index /-->\n\n" . fyntix_sections_markup( $routes['/feed'], 1 ) ) ) );
		fyntix_route_meta( $blog_id, '/feed', $routes['/feed'] );
	}

	if ( $home_id && ! is_wp_error( $home_id ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home_id );
		update_option( 'fyntix_home_page_id', $home_id );
	}
	if ( $blog_id && ! is_wp_error( $blog_id ) ) {
		update_option( 'page_for_posts', $blog_id );
	}

	// Every other route: shallow paths first so real parents exist before children.
	$listing = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'pages/blog.json' ), true ); // phpcs:ignore
	$paths   = array_keys( $routes );
	usort( $paths, function ( $a, $b ) {
		return substr_count( $a, '/' ) <=> substr_count( $b, '/' ) ?: strcmp( $a, $b );
	} );
	foreach ( $paths as $path ) {
		if ( '/' === $path || '/feed' === $path ) {
			continue;
		}
		if ( 0 === strpos( $path, '/feed/' ) ) {
			fyntix_ensure_post( $path, $routes[ $path ], $listing[ $path ] ?? null );
		} else {
			fyntix_ensure_page( $path, $routes[ $path ] );
		}
	}

	update_option( 'fyntix_blocks_setup_complete', true );
	update_option( 'fyntix_flush_rewrites', 1 );
}

register_activation_hook( FYNTIX_BLOCKS_FILE, function () {
	update_option( 'fyntix_flush_rewrites', 1 );
} );
/**
 * Content refresh 1 (plugin 3.1.2): the privacy policy said "delivers this ChatGPT Sites website".
 * Section markup comes from the plugin files, so the new wording shows as soon as the plugin is
 * updated. If an editor saved that paragraph as a text override on a block, the override is
 * reworded the same way; every other edit is left alone. Runs once.
 */
function fyntix_refresh_hosting_wording() {
	if ( '1' === get_option( 'fyntix_content_refresh' ) ) {
		return;
	}
	update_option( 'fyntix_content_refresh', '1' );
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE '%ChatGPT Sites%' AND post_type IN ('page','post','wp_block','revision')" ); // phpcs:ignore
	foreach ( $ids as $id ) {
		$content = (string) get_post_field( 'post_content', $id, 'raw' );
		$new     = str_replace( array( 'delivers this ChatGPT Sites website', 'ChatGPT Sites website' ), array( 'delivers this website', 'website' ), $content );
		if ( $new !== $content ) {
			$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $id ) ); // phpcs:ignore
			clean_post_cache( $id );
		}
	}
}

// Runs on the first request after activation/upgrade, once our init hooks (blocks,
// /feed rewrites) are in place, then flushes rewrite rules with them.
add_action( 'init', 'fyntix_refresh_hosting_wording', 100 );
add_action( 'init', function () {
	if ( (int) get_option( 'fyntix_blocks_setup_version' ) < FYNTIX_SETUP_VERSION ) {
		fyntix_blocks_auto_setup();
	}
	if ( get_option( 'fyntix_flush_rewrites' ) || (int) get_option( 'fyntix_rewrite_version' ) < FYNTIX_REWRITE_VERSION ) {
		update_option( 'fyntix_rewrite_version', FYNTIX_REWRITE_VERSION );
		delete_option( 'fyntix_flush_rewrites' );
		global $wp_rewrite;
		$wp_rewrite->init();
		$wp_rewrite->feed_base = 'rss';
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			add_rewrite_rule( '^feed/?$', 'index.php?page_id=' . $blog, 'top' );
			add_rewrite_rule( '^feed/page/([0-9]+)/?$', 'index.php?page_id=' . $blog . '&paged=$matches[1]', 'top' );
		}
		// Unknown paths: a page lookup that 404s (verbose page rules would send them to the front page).
		add_rewrite_rule( '^(.+?)/?$', 'index.php?error=404', 'bottom' );
		fyntix_parity_rewrites();
		fyntix_asset_rewrites();
		flush_rewrite_rules( false );
	}
}, 99 );
