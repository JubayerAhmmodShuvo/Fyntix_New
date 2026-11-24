<?php
/**
 * SEO metadata matching src/seo.ts, printed server-side. Skipped when Yoast SEO or
 * Rank Math is active so they stay in control.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function fyntix_seo_enabled() {
	return ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'RankMath' ) && ! defined( 'SEOPRESS_VERSION' ) && ! defined( 'AIOSEO_VERSION' );
}

function fyntix_seo_data() {
	static $data = null;
	if ( null === $data ) {
		$data = json_decode( fyntix_chrome( 'seo.json' ), true );
	}
	return $data;
}

/** [title, description, type] for the current request. */
function fyntix_seo_current() {
	$d = fyntix_seo_data();
	if ( is_front_page() ) {
		return array( $d['home']['title'], $d['home']['description'], 'website' );
	}
	if ( is_home() || is_archive() ) {
		return array( $d['feed']['title'], $d['feed']['description'], 'website' );
	}
	if ( is_singular() ) {
		$post = get_post();
		return array( get_the_title( $post ) . ' | ' . $d['site']['name'], wp_strip_all_tags( get_the_excerpt( $post ) ), is_singular( 'post' ) ? 'article' : 'website' );
	}
	return array( wp_get_document_title(), '', 'website' );
}

add_filter( 'pre_get_document_title', function ( $title ) {
	if ( ! fyntix_seo_enabled() || is_404() || is_search() ) {
		return $title;
	}
	return fyntix_seo_current()[0];
}, 20 );

add_action( 'wp_head', function () {
	if ( ! fyntix_seo_enabled() || is_404() ) {
		return;
	}
	$d                    = fyntix_seo_data();
	$site                 = $d['site'];
	list( $title, $desc, $type ) = fyntix_seo_current();
	$url                  = is_front_page() ? home_url( '/' ) : ( is_singular() ? get_permalink() : ( is_home() ? get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( add_query_arg( array() ) ) ) );
	$image                = fyntix_public_url() . $site['previewImage'];
	$alt                  = 'Fyntix — Search & AI Visibility · Paid Media & Content';
	$fields               = array(
		array( 'name', 'application-name', $site['name'] ),
		array( 'name', 'author', $site['name'] ),
		array( 'name', 'robots', 'index, follow, max-image-preview:large' ),
		array( 'name', 'description', $desc ),
		array( 'property', 'og:type', $type ),
		array( 'property', 'og:locale', 'en_CA' ),
		array( 'property', 'og:site_name', $site['name'] ),
		array( 'property', 'og:title', $title ),
		array( 'property', 'og:description', $desc ),
		array( 'property', 'og:url', $url ),
		array( 'property', 'og:image', $image ),
		array( 'property', 'og:image:width', (string) $site['previewWidth'] ),
		array( 'property', 'og:image:height', (string) $site['previewHeight'] ),
		array( 'property', 'og:image:alt', $alt ),
		array( 'name', 'twitter:card', 'summary_large_image' ),
		array( 'name', 'twitter:title', $title ),
		array( 'name', 'twitter:description', $desc ),
		array( 'name', 'twitter:image', $image ),
		array( 'name', 'twitter:image:alt', $alt ),
	);
	foreach ( $fields as $f ) {
		if ( '' !== $f[2] ) {
			printf( '<meta %s="%s" content="%s">' . "\n", $f[0], esc_attr( $f[1] ), esc_attr( $f[2] ) ); // phpcs:ignore
		}
	}
	if ( ! is_singular() ) {
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
	}
	$origin   = untrailingslashit( home_url() );
	$business = $origin . '/#organization';
	$website  = $origin . '/#website';
	$graph    = array(
		array(
			'@type' => 'Organization', '@id' => $business, 'name' => $site['name'], 'url' => $origin . '/', 'description' => $site['description'], 'email' => $site['email'],
			'logo' => $image, 'address' => array_merge( array( '@type' => 'PostalAddress' ), $site['address'] ), 'knowsAbout' => $site['services'],
			'hasOfferCatalog' => array( '@type' => 'OfferCatalog', 'name' => 'Fyntix growth services', 'itemListElement' => array_map( function ( $n ) use ( $business ) {
				return array( '@type' => 'Offer', 'itemOffered' => array( '@type' => 'Service', 'name' => $n, 'provider' => array( '@id' => $business ) ) );
			}, $site['services'] ) ),
		),
		array( '@type' => 'WebSite', '@id' => $website, 'name' => $site['name'], 'url' => $origin . '/', 'description' => $site['description'], 'publisher' => array( '@id' => $business ), 'inLanguage' => 'en-CA' ),
		array( '@type' => is_home() ? 'CollectionPage' : 'WebPage', '@id' => $url . '#webpage', 'name' => $title, 'description' => $desc, 'url' => $url, 'isPartOf' => array( '@id' => $website ), 'about' => array( '@id' => $business ), 'inLanguage' => 'en-CA' ),
	);
	if ( is_singular( 'post' ) ) {
		$graph[] = array( '@type' => 'BlogPosting', '@id' => $url . '#article', 'headline' => get_the_title(), 'description' => $desc, 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ), 'author' => array( '@id' => $business ), 'publisher' => array( '@id' => $business ), 'image' => $image, 'inLanguage' => 'en-CA', 'dateModified' => get_the_modified_date( 'c' ) );
	}
	echo '<script type="application/ld+json" id="fyntix-structured-data">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . "</script>\n";
}, 2 );
