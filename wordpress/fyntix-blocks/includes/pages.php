<?php
/**
 * Every original route as WordPress content: the generic fyntix/section block
 * (original markup + editable copy), route resolution for the app shell,
 * /feed URLs for the blog, placeholder parents and the sitemap.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** pages/routes.json: original routes → section templates, titles, nav/background. */
function fyntix_routes() {
	static $data = null;
	if ( null === $data ) {
		$data = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'pages/routes.json' ), true ); // phpcs:ignore
		$data = is_array( $data ) ? $data : array( 'routes' => array(), 'nav' => array(), 'bg' => array() );
	}
	return $data;
}

function fyntix_route( $path ) {
	$r = fyntix_routes();
	return $r['routes'][ $path ] ?? null;
}

/** Section template + fields for a ref like "work__smartrent__ai-search-growth/2". */
function fyntix_section_files( $ref ) {
	if ( ! is_string( $ref ) || ! preg_match( '#^([a-z0-9_-]+)/(\d+)$#', $ref, $m ) ) {
		return null;
	}
	$base = FYNTIX_BLOCKS_PATH . 'pages/' . $m[1] . '/' . $m[2];
	if ( ! file_exists( $base . '.html' ) ) {
		return null;
	}
	return array( 'html' => $base . '.html', 'fields' => $base . '.json' );
}

function fyntix_render_ref_section( $attributes ) {
	$files = fyntix_section_files( $attributes['ref'] ?? '' );
	if ( ! $files ) {
		return '';
	}
	$html   = (string) file_get_contents( $files['html'] ); // phpcs:ignore
	$fields = json_decode( (string) file_get_contents( $files['fields'] ), true ); // phpcs:ignore
	return fyntix_render_template( $html, (array) $fields, (array) ( $attributes['texts'] ?? array() ), (array) ( $attributes['images'] ?? array() ), (array) ( $attributes['links'] ?? array() ) );
}

/** Default footer for WordPress-made pages: the footer most original pages use. */
function fyntix_default_footer() {
	return fyntix_render_ref_section( array( 'ref' => 'data-protection/1' ) );
}

add_action( 'init', function () {
	register_block_type( 'fyntix/section', array(
		'title'           => 'Fyntix: Original section',
		'description'     => 'A section of an original Fyntix page, server-rendered with editable copy and images.',
		'category'        => 'fyntix',
		'icon'            => 'layout',
		'attributes'      => array(
			'ref'    => array( 'type' => 'string', 'default' => '' ),
			'texts'  => array( 'type' => 'object', 'default' => array() ),
			'images' => array( 'type' => 'object', 'default' => array() ),
			'links'  => array( 'type' => 'object', 'default' => array() ),
		),
		'supports'        => array( 'html' => false, 'className' => false, 'customClassName' => false, 'reusable' => false ),
		'render_callback' => 'fyntix_render_ref_section',
		'editor_script'   => 'fyntix-blocks-editor',
	) );

	foreach ( array( 'post', 'page' ) as $type ) {
		foreach ( array( '_fyntix_seo_title', '_fyntix_seo_description' ) as $key ) {
			register_post_meta( $type, $key, array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			) );
		}
	}
} );

/** Editor: field list for one section (sidebar text/image controls). */
add_action( 'rest_api_init', function () {
	register_rest_route( 'fyntix/v1', '/sections', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return current_user_can( 'edit_posts' );
		},
		'callback'            => function () {
			$out = array();
			foreach ( fyntix_routes()['routes'] as $path => $r ) {
				foreach ( $r['sections'] as $i => $label ) {
					$out[] = array( 'ref' => $r['key'] . '/' . $i, 'label' => $path . ' · ' . $label );
				}
			}
			return $out;
		},
	) );
	register_rest_route( 'fyntix/v1', '/section', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return current_user_can( 'edit_posts' );
		},
		'callback'            => function ( WP_REST_Request $req ) {
			$ref   = (string) $req->get_param( 'ref' );
			$files = fyntix_section_files( $ref );
			if ( ! $files ) {
				return new WP_Error( 'fyntix_no_section', 'Unknown section', array( 'status' => 404 ) );
			}
			$label = '';
			foreach ( fyntix_routes()['routes'] as $path => $r ) {
				if ( 0 === strpos( $ref, $r['key'] . '/' ) ) {
					$label = $path . ' · ' . ( $r['sections'][ (int) substr( $ref, strlen( $r['key'] ) + 1 ) ] ?? '' );
				}
			}
			return array( 'label' => $label, 'fields' => json_decode( (string) file_get_contents( $files['fields'] ), true ) ); // phpcs:ignore
		},
	) );
} );

/**
 * The original route for the current request:
 * path (scene + navigation), main classes, background colour, nav variant and metadata.
 */
function fyntix_current_route() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$all  = fyntix_routes();
	$path = null;
	if ( is_front_page() ) {
		$path = '/';
	} elseif ( is_home() || is_archive() || is_search() ) {
		$path = '/feed';
	} elseif ( is_singular() ) {
		$obj  = get_queried_object();
		$path = $obj ? (string) get_post_meta( $obj->ID, '_fyntix_route', true ) : '';
		if ( ! $path && $obj ) {
			$path = 'post' === $obj->post_type ? '/feed/' . $obj->post_name : '/' . get_page_uri( $obj );
		}
	}
	if ( ! $path ) {
		$path = '/' . trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ), '/' ); // phpcs:ignore
	}
	$route = is_404() ? null : ( $all['routes'][ $path ] ?? null );
	$post  = 0 === strpos( $path, '/feed/' );
	$cache = array(
		'path'    => $path,
		'route'   => $route,
		'nav'     => $route['nav'] ?? ( $post ? $all['nav']['post'] : $all['nav']['none'] ),
		'bg'      => $route['bg'] ?? ( $post ? $all['bg']['post'] : $all['bg']['none'] ),
		'classes' => is_404() ? 'page-shell relative min-h-screen pointer-events-auto' : ( $route['classes'] ?? 'page-shell w-full relative min-h-screen pointer-events-auto' ),
	);
	return $cache;
}

/* ---------- URLs: /feed is the blog, posts live at /feed/<slug>/ ---------- */

add_action( 'init', function () {
	global $wp_rewrite;
	// RSS moves to /rss/ so /feed/ can be the blog index, as on the original site.
	$wp_rewrite->feed_base = 'rss';
	$blog = (int) get_option( 'page_for_posts' );
	if ( $blog ) {
		add_rewrite_rule( '^feed/?$', 'index.php?page_id=' . $blog, 'top' );
		add_rewrite_rule( '^feed/page/([0-9]+)/?$', 'index.php?page_id=' . $blog . '&paged=$matches[1]', 'top' );
	}
	// Unknown paths: a page lookup that 404s (verbose page rules would send them to the front page).
	add_rewrite_rule( '^(.+?)/?$', 'index.php?error=404', 'bottom' );
}, 1 );

add_filter( 'page_link', function ( $link, $id ) {
	if ( (int) get_option( 'page_for_posts' ) === (int) $id ) {
		return home_url( '/feed/' );
	}
	return $link;
}, 10, 2 );

/** Intermediate parents (/work/smartrent, /webinars …) do not exist on the original: 404 them. */
add_action( 'template_redirect', function () {
	if ( is_singular( 'page' ) && get_post_meta( get_queried_object_id(), '_fyntix_placeholder', true ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}, 1 );

/** Sitemap: leave out placeholders and archived (noindex) routes, like the original sitemap.xml. */
function fyntix_hidden_ids() {
	return get_posts( array(
		'post_type'   => array( 'page', 'post' ),
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'meta_query'  => array( // phpcs:ignore
			'relation' => 'OR',
			array( 'key' => '_fyntix_placeholder', 'compare' => 'EXISTS' ),
			array( 'key' => '_fyntix_archived', 'compare' => 'EXISTS' ),
		),
	) );
}
add_filter( 'wp_sitemaps_posts_query_args', function ( $args ) {
	$args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), fyntix_hidden_ids() );
	return $args;
} );
add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}, 10, 2 );

// Admin "View" links for the blog page go to /feed/.
add_filter( 'display_post_states', function ( $states, $post ) {
	if ( get_post_meta( $post->ID, '_fyntix_placeholder', true ) ) {
		$states['fyntix'] = 'URL parent (404 on the front end, like the original)';
	} elseif ( get_post_meta( $post->ID, '_fyntix_archived', true ) ) {
		$states['fyntix'] = 'Archived (noindex)';
	}
	return $states;
}, 10, 2 );

// The original answers unknown URLs with its "Page not found" view; no slug guessing.
add_filter( 'do_redirect_guess_404_permalink', '__return_false' );

// The blog page's own slug (/blog/) → /feed/, the original URL.
add_action( 'template_redirect', function () {
	if ( is_home() && ! is_paged() ) {
		$req = '/' . trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = '/' . trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '/feed' !== substr( $req, strlen( rtrim( $home, '/' ) ) ) ) {
			wp_safe_redirect( home_url( '/feed/' ), 301 );
			exit;
		}
	}
}, 2 );
