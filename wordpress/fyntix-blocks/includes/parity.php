<?php
/**
 * Original-domain parity: the same <head> as the original index.html (icons,
 * manifest, no WordPress extras), /site.webmanifest, /robots.txt, /sitemap.xml
 * (indexable routes only, like the original) and 308 trailing-slash redirects.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// <head>: drop what WordPress adds that the original page does not have.
add_action( 'init', function () {
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'wp_head', 'feed_links', 2 );
	remove_action( 'wp_head', 'feed_links_extra', 3 );
	remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
	remove_action( 'wp_head', 'wp_resource_hints', 2 );
	remove_action( 'wp_head', 'wp_site_icon', 99 );
	remove_action( 'wp_head', 'wp_print_auto_sizes_contain_css_fix', 1 );
	remove_action( 'wp_footer', 'wp_print_speculation_rules' );
	remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	add_filter( 'wp_speculation_rules_configuration', '__return_null' );
} );

// The original <body> has no classes (keep admin-bar's for logged-in editors).
add_filter( 'body_class', function () {
	return is_admin_bar_showing() ? array( 'admin-bar' ) : array();
}, 999 );

// Icons + manifest exactly as in the original index.html.
add_action( 'wp_head', function () {
	$pub = fyntix_public_url();
	printf( '<link rel="icon" href="%s" type="image/png" sizes="16x16">' . "\n", esc_url( $pub . '/brand-assets/fyntix-y-transparent-16.png' ) );
	printf( '<link rel="apple-touch-icon" href="%s" sizes="180x180">' . "\n", esc_url( $pub . '/brand-assets/fyntix-y-transparent-180.png' ) );
	printf( '<link rel="manifest" href="%s">' . "\n", esc_url( home_url( '/site.webmanifest' ) ) );
}, 1 );

/* ---------- /site.webmanifest, /robots.txt, /sitemap.xml ---------- */

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'fyntix_file';
	return $vars;
} );

function fyntix_parity_rewrites() {
	add_rewrite_rule( '^site\.webmanifest$', 'index.php?fyntix_file=manifest', 'top' );
	add_rewrite_rule( '^sitemap\.xml$', 'index.php?fyntix_file=sitemap', 'top' );
}
add_action( 'init', 'fyntix_parity_rewrites', 1 );

// Core's wp-sitemap.xml is replaced by the original-style /sitemap.xml.
add_filter( 'wp_sitemaps_enabled', '__return_false' );

add_action( 'template_redirect', function () {
	$file = get_query_var( 'fyntix_file' );
	if ( 'manifest' === $file ) {
		$m = json_decode( fyntix_chrome( 'site.webmanifest' ), true );
		foreach ( $m['icons'] as &$icon ) {
			$icon['src'] = fyntix_public_url() . $icon['src'];
		}
		$m['start_url'] = wp_make_link_relative( home_url( '/' ) );
		$m['scope']     = $m['start_url'];
		status_header( 200 );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( $m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore
		exit;
	}
	if ( 'sitemap' === $file ) {
		status_header( 200 );
		header( 'Content-Type: application/xml' );
		echo fyntix_sitemap_xml(); // phpcs:ignore
		exit;
	}
}, 0 );

/**
 * Indexable URLs in the original sitemap order (src/data/routes.json order),
 * then any new pages/posts. lastmod is the original route date until the
 * page is edited in WordPress, then its modified date.
 */
function fyntix_sitemap_xml() {
	$hidden = array_flip( fyntix_hidden_ids() );
	$all    = fyntix_routes();
	$order  = array_flip( array_keys( $all['routes'] ) );
	$front  = (int) get_option( 'page_on_front' );
	$blog   = (int) get_option( 'page_for_posts' );
	$posts  = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => -1, 'has_password' => false, 'orderby' => 'date', 'order' => 'ASC' ) );
	$rows   = array();
	foreach ( $posts as $i => $p ) {
		if ( isset( $hidden[ $p->ID ] ) || '' !== $p->post_password ) {
			continue;
		}
		$route = (string) get_post_meta( $p->ID, '_fyntix_route', true );
		$url   = $p->ID === $front ? home_url( '/' ) : ( $p->ID === $blog ? home_url( '/feed/' ) : get_permalink( $p ) );
		$mod   = get_post_modified_time( 'Y-m-d', false, $p );
		if ( '' !== $route && ! get_post_meta( $p->ID, '_fyntix_edited', true ) ) {
			$r   = fyntix_route( $route );
			$mod = $r['modified'] ?? $mod;
		}
		$rows[] = array( isset( $order[ $route ] ) ? $order[ $route ] : 100000 + $i, $url, $mod );
	}
	usort( $rows, function ( $a, $b ) {
		return $a[0] <=> $b[0];
	} );
	$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( $rows as $row ) {
		$out .= '  <url><loc>' . esc_url( $row[1] ) . '</loc><lastmod>' . esc_html( $row[2] ) . '</lastmod></url>' . "\n";
	}
	return $out . "</urlset>\n";
}

// Remember edits made in WordPress (not by the importer) for sitemap lastmod.
add_action( 'post_updated', function ( $id ) {
	if ( empty( $GLOBALS['fyntix_in_setup'] ) && get_post_meta( $id, '_fyntix_route', true ) ) {
		update_post_meta( $id, '_fyntix_edited', 1 );
	}
} );

// robots.txt: the original file, with this site's sitemap URL.
add_filter( 'robots_txt', function ( $output, $public ) {
	if ( ! $public ) {
		return $output;
	}
	$txt = fyntix_chrome( 'robots.txt' );
	$txt = preg_replace( '/^Sitemap:.*$/m', 'Sitemap: ' . home_url( '/sitemap.xml' ), $txt );
	return $txt;
}, 99, 2 );

// Trailing-slash redirects are 308 on the original (Vercel trailingSlash: true).
add_filter( 'wp_redirect_status', function ( $status, $location ) {
	if ( 301 !== (int) $status || is_admin() ) {
		return $status;
	}
	$req = ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore
	$req = strtok( $req, '?' );
	$loc = strtok( $location, '?' );
	return trailingslashit( $req ) === $loc && $req !== $loc ? 308 : $status;
}, 10, 2 );

/* ---------- Response codes for URLs WordPress adds but the original does not have ---------- */

// /favicon.ico is a 404 on the original (icons are the PNG links in <head>).
add_action( 'do_faviconico', function () {
	status_header( 404 );
	nocache_headers();
	exit;
}, 0 );

/** Front-end visitors (not editors, not previews, not REST/admin). */
function fyntix_is_public_request() {
	return ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! is_user_logged_in() && ! isset( $_GET['preview'] ); // phpcs:ignore
}

// The original is a static site: /about/index.html serves /about/, and query strings
// (?s=, ?p=, ...) never change the page. Feeds do not exist (404) unless re-enabled
// with add_filter( 'fyntix_enable_feeds', '__return_true' ).
add_filter( 'do_parse_request', function ( $do ) {
	if ( fyntix_is_public_request() && isset( $_SERVER['REQUEST_URI'] ) ) {
		$uri  = (string) $_SERVER['REQUEST_URI']; // phpcs:ignore
		$path = (string) strtok( $uri, '?' );
		if ( preg_match( '#/index\.html$#', $path ) ) {
			$GLOBALS['fyntix_index_html'] = true;
			$_SERVER['REQUEST_URI']       = substr( $path, 0, -strlen( 'index.html' ) ) . substr( $uri, strlen( $path ) );
		}
	}
	return $do;
}, 0 );

add_filter( 'request', function ( $vars ) {
	if ( ! fyntix_is_public_request() ) {
		return $vars;
	}
	foreach ( array( 's', 'p', 'page_id', 'cat', 'tag', 'author', 'author_name', 'm', 'year', 'monthnum', 'day', 'w', 'attachment_id', 'attachment', 'post_type', 'name', 'pagename', 'category_name', 'feed', 'paged', 'cpage', 'order', 'orderby', 'static', 'subpost', 'subpost_id', 'preview' ) as $k ) {
		if ( isset( $_GET[ $k ] ) && isset( $vars[ $k ] ) ) { // phpcs:ignore
			unset( $vars[ $k ] );
		}
	}
	if ( isset( $vars['feed'] ) && ! apply_filters( 'fyntix_enable_feeds', false ) ) {
		$vars = array( 'error' => '404' );
	}
	return $vars;
} );

add_filter( 'redirect_canonical', function ( $redirect ) {
	return empty( $GLOBALS['fyntix_index_html'] ) ? $redirect : false;
} );

add_action( 'init', function () {
	if ( ! apply_filters( 'fyntix_enable_feeds', false ) ) {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}
} );

// /blog/ is a 404 on the original (the blog lives at /feed/).
add_filter( 'request', function ( $vars ) {
	$blog = (int) get_option( 'page_for_posts' );
	if ( $blog && isset( $vars['pagename'] ) && ! isset( $_GET['pagename'] ) && $vars['pagename'] === get_post_field( 'post_name', $blog ) && 'feed' !== $vars['pagename'] ) { // phpcs:ignore
		return array( 'error' => '404' );
	}
	return $vars;
}, 20 );

/*
 * Root asset URLs of the original (/brand-assets/…, /content-media/…, /fonts/…) answer 200
 * with the same file, so image search results and old links keep working after the move.
 */
function fyntix_asset_rewrites() {
	$dirs = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'public/asset-dirs.json' ), true ); // phpcs:ignore
	foreach ( (array) $dirs as $dir ) {
		if ( 'assets' === $dir ) {
			continue; // the original's own JS/CSS bundles
		}
		add_rewrite_rule( '^(' . preg_quote( $dir, '#' ) . '/.+)$', 'index.php?fyntix_file=asset&fyntix_asset=$matches[1]', 'top' );
	}
}
add_action( 'init', 'fyntix_asset_rewrites', 1 );
add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'fyntix_asset';
	return $vars;
} );

add_action( 'template_redirect', function () {
	if ( 'asset' !== get_query_var( 'fyntix_file' ) ) {
		return;
	}
	$rel  = ltrim( str_replace( array( '\\', "\0" ), '', (string) get_query_var( 'fyntix_asset' ) ), '/' );
	$file = '';
	if ( false === strpos( $rel, '..' ) ) {
		foreach ( array( FYNTIX_BLOCKS_PATH . 'public/', trailingslashit( fyntix_media_local_dir()[0] ) ) as $base ) {
			if ( is_file( $base . $rel ) ) {
				$file = $base . $rel;
				break;
			}
		}
	}
	if ( ! $file ) {
		if ( in_array( strtok( $rel, '/' ), fyntix_media_dirs(), true ) && get_option( 'fyntix_media_complete' ) !== fyntix_media_signature() ) {
			wp_redirect( fyntix_media_url() . '/' . $rel, 302 ); // media not imported yet
			exit;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		add_filter( 'redirect_canonical', '__return_false' );
		return; // the theme's 404 page
	}
	$types = array( 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'avif' => 'image/avif', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'json' => 'application/json', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'zip' => 'application/zip', 'pdf' => 'application/pdf' );
	$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	$type  = $types[ $ext ] ?? ( wp_check_filetype( $file )['type'] ?: 'application/octet-stream' );
	status_header( 200 );
	header( 'Content-Type: ' . $type );
	header( 'Content-Length: ' . filesize( $file ) );
	header( 'Cache-Control: public, max-age=31536000' );
	readfile( $file ); // phpcs:ignore
	exit;
}, 0 );
