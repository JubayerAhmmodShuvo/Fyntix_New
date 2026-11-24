<?php
/**
 * SEO metadata: a server-side port of src/seo.ts (metadataFor + structuredData).
 * Title/description come from the original route (stored on each page/post as
 * _fyntix_seo_title / _fyntix_seo_description, editable in the "Fyntix SEO" panel).
 * Skipped when Yoast, Rank Math, SEOPress or AIOSEO is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function fyntix_seo_enabled() {
	return ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'RankMath' ) && ! defined( 'SEOPRESS_VERSION' ) && ! defined( 'AIOSEO_VERSION' );
}

function fyntix_site() {
	static $site = null;
	if ( null === $site ) {
		$d    = json_decode( fyntix_chrome( 'seo.json' ), true );
		$site = $d['site'];
	}
	return $site;
}

/** Everything metadataFor() derives, for the current request. */
function fyntix_seo_current() {
	static $m = null;
	if ( null !== $m ) {
		return $m;
	}
	$site  = fyntix_site();
	$r     = fyntix_current_route();
	$path  = $r['path'];
	$obj   = null;
	if ( is_front_page() ) {
		$obj = get_post( (int) get_option( 'page_on_front' ) );
	} elseif ( is_home() ) {
		$obj = get_post( (int) get_option( 'page_for_posts' ) );
	} elseif ( is_singular() ) {
		$obj = get_queried_object();
	}
	$found    = ! is_404();
	$title    = 'Page not found | ' . $site['name'];
	$desc     = '';
	$archived = ! $found;
	$modified = '';
	$url      = '';
	if ( $obj instanceof WP_Post ) {
		$title    = (string) get_post_meta( $obj->ID, '_fyntix_seo_title', true );
		$title    = '' !== $title ? $title : get_the_title( $obj ) . ' | ' . $site['name'];
		$desc     = (string) get_post_meta( $obj->ID, '_fyntix_seo_description', true );
		$desc     = '' !== $desc ? $desc : wp_strip_all_tags( get_the_excerpt( $obj ) );
		$archived = (bool) get_post_meta( $obj->ID, '_fyntix_archived', true );
		$modified = $r['route']['modified'] ?? '';
		$modified = $modified && get_post_meta( $obj->ID, '_fyntix_route', true ) ? $modified : get_the_modified_date( 'Y-m-d', $obj );
		$url      = is_front_page() ? home_url( '/' ) : ( is_home() ? home_url( '/feed/' ) : get_permalink( $obj ) );
	} elseif ( $found ) {
		$title = wp_strip_all_tags( is_search() ? 'Search results for ' . get_search_query() : get_the_archive_title() ) . ' | ' . $site['name'];
		$url   = is_search() ? '' : get_pagenum_link( max( 1, (int) get_query_var( 'paged' ) ) );
		$archived = is_search();
	}
	$article = $found && ! $archived && ( preg_match( '#^/feed/.+#', $path ) || preg_match( '#^/work/.+#', $path ) );
	$m       = compact( 'title', 'desc', 'archived', 'modified', 'url', 'article', 'path', 'found' );
	return $m;
}

add_filter( 'pre_get_document_title', function ( $title ) {
	return fyntix_seo_enabled() ? htmlspecialchars( fyntix_seo_current()['title'], ENT_NOQUOTES, 'UTF-8', false ) : $title;
}, 20 );

add_action( 'wp', function () {
	if ( fyntix_seo_enabled() && ! is_admin() ) {
		remove_action( 'wp_head', 'rel_canonical' );
		remove_action( 'wp_head', 'wp_robots', 1 );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
	}
} );

add_action( 'wp_head', function () {
	if ( ! fyntix_seo_enabled() ) {
		return;
	}
	$site  = fyntix_site();
	$m     = fyntix_seo_current();
	$image = fyntix_public_url() . $site['previewImage'];
	$alt   = 'Fyntix — Search & AI Visibility · Paid Media & Content';
	$about = home_url( '/about/' );
	$fields = array(
		array( 'name', 'application-name', $site['name'] ),
		array( 'name', 'author', $site['name'] ),
		array( 'name', 'robots', $m['archived'] || ! get_option( 'blog_public' ) ? 'noindex, follow' : 'index, follow, max-image-preview:large' ),
		array( 'name', 'description', $m['desc'] ),
		array( 'property', 'og:type', $m['article'] ? 'article' : 'website' ),
		array( 'property', 'og:locale', 'en_CA' ),
		array( 'property', 'og:site_name', $site['name'] ),
		array( 'property', 'og:title', $m['title'] ),
		array( 'property', 'og:description', $m['desc'] ),
		array( 'property', 'og:url', $m['url'] ),
		array( 'property', 'og:image', $image ),
		array( 'property', 'og:image:width', (string) $site['previewWidth'] ),
		array( 'property', 'og:image:height', (string) $site['previewHeight'] ),
		array( 'property', 'og:image:alt', $alt ),
		array( 'name', 'twitter:card', 'summary_large_image' ),
		array( 'name', 'twitter:title', $m['title'] ),
		array( 'name', 'twitter:description', $m['desc'] ),
		array( 'name', 'twitter:image', $image ),
		array( 'name', 'twitter:image:alt', $alt ),
		array( 'property', 'article:modified_time', $m['article'] && $m['modified'] ? $m['modified'] . 'T00:00:00+06:00' : '' ),
		array( 'property', 'article:author', $m['article'] ? $about : '' ),
	);
	foreach ( $fields as $f ) {
		if ( '' !== $f[2] ) {
			printf( '<meta %s="%s" content="%s">' . "\n", $f[0], esc_attr( $f[1] ), htmlspecialchars( (string) $f[2], ENT_COMPAT, 'UTF-8', false ) ); // phpcs:ignore
		}
	}
	if ( $m['url'] && $m['found'] ) {
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $m['url'] ) );
	}
	if ( ! $m['found'] || $m['archived'] || ! $m['url'] ) {
		return; // original: no structured data for 404 / archived routes
	}

	$origin   = untrailingslashit( home_url() );
	$business = $origin . '/#organization';
	$website  = $origin . '/#website';
	$canon    = $m['url'];
	$page     = $canon . '#webpage';
	$path     = $m['path'];
	$kind     = '/about' === $path ? 'AboutPage' : ( '/contact' === $path ? 'ContactPage' : ( in_array( $path, array( '/work', '/feed', '/services' ), true ) ? 'CollectionPage' : 'WebPage' ) );
	$dated    = $m['modified'] ? array( 'dateModified' => $m['modified'] ) : array();
	$name     = preg_replace( '/ \| Fyntix$/', '', $m['title'] );
	$graph    = array(
		array(
			'@type' => 'Organization', '@id' => $business, 'name' => $site['name'], 'url' => $origin . '/', 'description' => $site['description'], 'email' => $site['email'],
			'logo' => fyntix_public_url() . '/brand-assets/fyntix-social.png', 'address' => array_merge( array( '@type' => 'PostalAddress' ), $site['address'] ), 'knowsAbout' => $site['services'],
			'hasOfferCatalog' => array( '@type' => 'OfferCatalog', 'name' => 'Fyntix growth services', 'itemListElement' => array_map( function ( $n ) use ( $business ) {
				return array( '@type' => 'Offer', 'itemOffered' => array( '@type' => 'Service', 'name' => $n, 'provider' => array( '@id' => $business ) ) );
			}, $site['services'] ) ),
		),
		array( '@type' => 'WebSite', '@id' => $website, 'name' => $site['name'], 'url' => $origin . '/', 'description' => $site['description'], 'publisher' => array( '@id' => $business ), 'inLanguage' => 'en-CA' ),
		array_merge( array( '@type' => $kind, '@id' => $page, 'name' => $m['title'], 'description' => $m['desc'], 'url' => $canon, 'isPartOf' => array( '@id' => $website ), 'about' => array( '@id' => $business ), 'inLanguage' => 'en-CA' ), $dated ),
	);
	if ( $m['article'] ) {
		$graph[] = array_merge( array( '@type' => 0 === strpos( $path, '/feed/' ) ? 'BlogPosting' : 'Article', '@id' => $canon . '#article', 'headline' => $name, 'description' => $m['desc'], 'mainEntityOfPage' => array( '@id' => $page ), 'author' => array( '@id' => $business ), 'publisher' => array( '@id' => $business ), 'image' => fyntix_public_url() . $site['previewImage'], 'inLanguage' => 'en-CA' ), $dated );
	}
	if ( '/' !== $path ) {
		$items  = array( array( 'Home', $origin . '/' ) );
		$parent = 0 === strpos( $path, '/feed/' ) ? array( 'Blogs', home_url( '/feed/' ) ) : ( 0 === strpos( $path, '/work/' ) ? array( 'Work', home_url( '/work/' ) ) : null );
		if ( $parent ) {
			$items[] = $parent;
		}
		$items[] = array( $name, $canon );
		$graph[] = array( '@type' => 'BreadcrumbList', '@id' => $canon . '#breadcrumbs', 'itemListElement' => array_map( function ( $it, $i ) {
			return array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $it[0], 'item' => $it[1] );
		}, $items, array_keys( $items ) ) );
	}
	echo '<script id="fyntix-structured-data" type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
}, 2 );
