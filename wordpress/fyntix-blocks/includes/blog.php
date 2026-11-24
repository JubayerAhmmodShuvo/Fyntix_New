<?php
/**
 * Blog blocks using the original /feed and article markup (blogs.css).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	register_block_type( 'fyntix/blog-index', array(
		'title'           => 'Fyntix: Blog index',
		'category'        => 'fyntix',
		'attributes'      => array(
			'featuredCount' => array( 'type' => 'number', 'default' => 12 ),
			'archiveIntro'  => array( 'type' => 'string', 'default' => '%d practical guides across Fyntix\'s services.' ),
		),
		'supports'        => array( 'html' => false, 'className' => false ),
		'render_callback' => 'fyntix_render_blog_index',
		'editor_script'   => 'fyntix-blocks-editor',
	) );
	register_block_type( 'fyntix/blog-article', array(
		'title'           => 'Fyntix: Blog article',
		'category'        => 'fyntix',
		'supports'        => array( 'html' => false, 'className' => false, 'inserter' => false ),
		'render_callback' => 'fyntix_render_blog_article',
		'editor_script'   => 'fyntix-blocks-editor',
	) );
} );

function fyntix_reading_time( $post ) {
	$words = str_word_count( wp_strip_all_tags( $post->post_content ) );
	return max( 1, (int) ceil( $words / 220 ) ) . ' min read';
}

function fyntix_post_topic( $post ) {
	$cats = get_the_category( $post->ID );
	return $cats ? $cats[0]->name : 'Growth strategy';
}

/** Map a category name onto one of the original cover styles. */
function fyntix_cover_class( $topic ) {
	$t = strtolower( $topic );
	$map = array(
		'blog-cover--ai'          => array( 'ai', 'chatgpt', 'answer' ),
		'blog-cover--seo'         => array( 'seo', 'search engine', 'organic' ),
		'blog-cover--ads'         => array( 'google ads', 'ppc', 'paid search', 'ads' ),
		'blog-cover--social'      => array( 'meta', 'tiktok', 'social', 'instagram' ),
		'blog-cover--content'     => array( 'content', 'blog', 'writing' ),
		'blog-cover--measurement' => array( 'measure', 'report', 'analytics', 'data' ),
	);
	foreach ( $map as $class => $needles ) {
		foreach ( $needles as $n ) {
			if ( false !== strpos( $t, $n ) ) {
				return $class;
			}
		}
	}
	return 'blog-cover--strategy';
}

function fyntix_blog_card( $post ) {
	static $covers = null;
	if ( null === $covers ) {
		$covers = json_decode( fyntix_chrome( 'blog-covers.json' ), true );
	}
	$topic = fyntix_post_topic( $post );
	$class = fyntix_cover_class( $topic );
	$cover = $covers[ $class ] ?? reset( $covers );
	$thumb = get_the_post_thumbnail_url( $post, 'large' );
	$out   = '<a class="blog-card" href="' . esc_url( get_permalink( $post ) ) . '">';
	if ( $thumb ) {
		$out .= '<div class="blog-cover ' . esc_attr( $class ) . '" aria-hidden="true" style="background-image:url(' . esc_url( $thumb ) . ');background-size:cover;background-position:center"><span class="blog-cover-topic">' . esc_html( $topic ) . '</span></div>';
	} else {
		$out .= '<div class="blog-cover ' . esc_attr( $class ) . '" aria-hidden="true"><span class="blog-cover-topic">' . esc_html( $topic ) . '</span>' . $cover['svg'] . '<span class="blog-cover-word">' . esc_html( $cover['word'] ) . '</span></div>';
	}
	$out .= '<div class="blog-card-copy"><p class="blog-card-title">' . esc_html( get_the_title( $post ) ) . '</p><p class="blog-card-summary">' . esc_html( wp_strip_all_tags( get_the_excerpt( $post ) ) ) . '</p><p class="blog-card-meta">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . ' · ' . esc_html( fyntix_post_minutes( $post ) ) . '</p></div></a>';
	return $out;
}

/** Minutes for the card meta: imported posts keep the original figure. */
function fyntix_post_minutes( $post ) {
	$m = (int) get_post_meta( $post->ID, '_fyntix_minutes', true );
	return $m ? $m . ' min read' : fyntix_reading_time( $post );
}

/** True when an imported post still has its original title/summary (use the exact original markup). */
function fyntix_post_is_original( $post ) {
	return get_post_meta( $post->ID, '_fyntix_orig_title', true ) === $post->post_title
		&& get_post_meta( $post->ID, '_fyntix_orig_excerpt', true ) === $post->post_excerpt;
}

function fyntix_blog_item( $post ) {
	return '<li><a href="' . esc_url( get_permalink( $post ) ) . '"><div><span class="blog-archive-category">' . esc_html( fyntix_post_topic( $post ) ) . '</span><h3>' . esc_html( get_the_title( $post ) ) . '</h3><p>' . esc_html( wp_strip_all_tags( get_the_excerpt( $post ) ) ) . '</p></div><span class="blog-archive-time">' . esc_html( fyntix_post_minutes( $post ) ) . '</span></a></li>';
}

/** Posts listed on /feed: WordPress-written posts first (newest), then the originals in their original order. */
function fyntix_blog_posts() {
	$args = array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ), 'suppress_filters' => false );
	if ( ( is_archive() || is_search() ) && ! is_admin() ) {
		global $wp_query;
		$args = array_merge( array_filter( $wp_query->query_vars ), $args, array( 'nopaging' => true ) );
		unset( $args['paged'], $args['posts_per_page'] );
	}
	$all = get_posts( $args );
	return array_values( array_filter( $all, function ( $p ) {
		return ! get_post_meta( $p->ID, '_fyntix_route', true ) || get_post_meta( $p->ID, '_fyntix_listed', true );
	} ) );
}

function fyntix_render_blog_index( $attributes ) {
	$featured = max( 1, (int) ( $attributes['featuredCount'] ?? 12 ) );
	$all      = fyntix_blog_posts();
	$first    = array_slice( $all, 0, $featured );
	$rest     = array_slice( $all, $featured );

	$out  = '<div class="view-mode-section view-mode-section__branch view-mode-section__branch--human"><div class="w-full bg-charcoal">';
	$out .= '<section class="blog-index-shell blog-index-intro pointer-events-auto" data-v-1c6297c3>' . fyntix_chrome( 'blog-header.html' );
	$out .= '<h2 class="blog-section-heading">Start here</h2><div class="blog-index-grid">';
	foreach ( $first as $post ) {
		$card = get_post_meta( $post->ID, '_fyntix_card', true );
		$out .= ( $card && fyntix_post_is_original( $post ) ) ? $card : fyntix_blog_card( $post );
	}
	$out .= '</div></section>';
	if ( $rest ) {
		$out .= '<section class="blog-index-shell blog-archive pointer-events-auto" aria-labelledby="blog-archive-heading"><div class="blog-archive-heading"><h2 id="blog-archive-heading" class="blog-section-heading">More articles</h2><p>' . htmlspecialchars( sprintf( $attributes['archiveIntro'] ?? '%d', count( $all ) ), ENT_NOQUOTES, 'UTF-8' ) . '</p></div><ul>';
		foreach ( $rest as $post ) {
			$item = get_post_meta( $post->ID, '_fyntix_item', true );
			$out .= ( $item && fyntix_post_is_original( $post ) ) ? $item : fyntix_blog_item( $post );
		}
		$out .= '</ul></section>';
	}
	$out .= '</div></div>';
	return fyntix_rewrite_assets( $out );
}

function fyntix_render_blog_article() {
	$post = get_post();
	if ( ! $post ) {
		return '';
	}
	$topic   = fyntix_post_topic( $post );
	$content = apply_filters( 'the_content', $post->post_content );
	// Give h2s ids and build the "On this page" list like the original.
	$toc = array();
	$i   = 0;
	$content = preg_replace_callback( '#<h2([^>]*)>(.*?)</h2>#s', function ( $m ) use ( &$toc, &$i, $post ) {
		$i++;
		if ( preg_match( '#\sid="([^"]+)"#', $m[1], $id ) ) {
			$anchor = $id[1];
			$attrs  = $m[1];
		} else {
			$anchor = 'blog-' . $post->ID . '-section-' . $i;
			$attrs  = $m[1] . ' id="' . $anchor . '"';
		}
		$toc[] = array( $anchor, wp_strip_all_tags( $m[2] ) );
		return '<h2' . $attrs . '>' . $m[2] . '</h2>';
	}, $content );
	$title_id = 'blog-' . $post->ID . '-title';
	$out  = '<div class="view-mode-section view-mode-section__branch view-mode-section__branch--human"><div class="w-full bg-chalk"><section class="blog-reading-shell pointer-events-auto" data-v-1c6297c3="">';
	$out .= '<nav class="blog-breadcrumb" aria-label="Breadcrumb"><a href="' . esc_url( get_option( 'page_for_posts' ) ? get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/' ) ) . '">Blogs</a><span aria-hidden="true">/</span><span>' . esc_html( $topic ) . '</span></nav>';
	$out .= '<article aria-labelledby="' . esc_attr( $title_id ) . '"><header class="blog-article-header"><p class="blog-eyebrow">' . esc_html( $topic ) . '</p><h1 id="' . esc_attr( $title_id ) . '">' . esc_html( get_the_title( $post ) ) . '</h1>';
	if ( has_excerpt( $post ) || $post->post_content ) {
		$out .= '<p class="blog-article-summary">' . esc_html( wp_strip_all_tags( get_the_excerpt( $post ) ) ) . '</p>';
	}
	$out .= '<p class="blog-byline">' . esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) . ' · Updated <time datetime="' . esc_attr( get_the_modified_date( 'Y-m-d', $post ) ) . '">' . esc_html( get_the_modified_date( 'j M Y', $post ) ) . '</time> · ' . esc_html( fyntix_reading_time( $post ) ) . '</p></header>';
	if ( $toc ) {
		$out .= '<nav class="blog-contents" aria-label="On this page"><p>On this page</p><ol>';
		foreach ( $toc as $t ) {
			$out .= '<li><a href="#' . esc_attr( $t[0] ) . '">' . esc_html( $t[1] ) . '</a></li>';
		}
		$out .= '</ol></nav>';
	}
	$out .= '<div class="blog-prose">' . $content . '</div>';
	$out .= '<aside class="blog-service-callout" aria-label="Work with Fyntix"><p class="blog-eyebrow">Put the idea into practice</p><h2>Plan your next step with Fyntix.</h2><p>Connect your audience and offer with a practical plan for search visibility, paid media and useful content.</p><div class="blog-callout-links"><a href="/contact" class="inline-flex items-center justify-center rounded-full">Book a free strategy call</a><a href="/services">Explore the relevant service</a></div></aside>';
	$out .= '</article></section></div></div>';

	$pool    = array_values( array_filter( fyntix_blog_posts(), function ( $p ) use ( $post ) {
		return $p->ID !== $post->ID;
	} ) );
	usort( $pool, function ( $a, $b ) use ( $topic ) {
		return ( fyntix_post_topic( $b ) === $topic ) <=> ( fyntix_post_topic( $a ) === $topic );
	} );
	$related = array_slice( $pool, 0, 3 );
	if ( $related ) {
		$out .= '<div class="view-mode-section view-mode-section__branch view-mode-section__branch--human"><aside class="blog-related bg-charcoal pointer-events-auto" aria-labelledby="blog-related-heading"><section class="blog-index-shell" data-v-1c6297c3=""><p class="blog-eyebrow">Keep reading</p><h2 id="blog-related-heading" class="blog-section-heading">More useful growth ideas.</h2><div class="blog-index-grid">';
		foreach ( $related as $r ) {
			$card = get_post_meta( $r->ID, '_fyntix_card', true );
			$out .= ( $card && fyntix_post_is_original( $r ) ) ? $card : fyntix_blog_card( $r );
		}
		$out .= '</div></section></aside></div>';
	}
	return fyntix_rewrite_assets( $out );
}
