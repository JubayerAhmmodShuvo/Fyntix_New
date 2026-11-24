<?php
/**
 * Rendering helpers: original section markup + attribute substitution.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rewrite root-relative asset URLs (/content-media/…, /_nuxt/…) to the plugin's public folder. */
function fyntix_rewrite_assets( $html ) {
	static $pattern = null;
	if ( null === $pattern ) {
		$dirs    = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'public/asset-dirs.json' ), true ); // phpcs:ignore
		$dirs    = $dirs ? $dirs : array( 'content-media', 'assets', 'service-assets', '_nuxt', 'brand-assets', 'fonts' );
		$pattern = '#(["\'\s,(]|&quot;)/(' . implode( '|', array_map( 'preg_quote', $dirs ) ) . ')/#';
	}
	$base = fyntix_public_url();
	return preg_replace_callback( $pattern, function ( $m ) use ( $base ) {
		return $m[1] . $base . '/' . $m[2] . '/';
	}, $html );
}

/**
 * Render a section block: template.html is the original rendered markup from the
 * React site; texts/images listed in fields.json are swapped for block attributes.
 */
function fyntix_render_section( $dir, $attributes ) {
	$html   = (string) file_get_contents( $dir . '/template.html' ); // phpcs:ignore
	$fields = json_decode( (string) file_get_contents( $dir . '/fields.json' ), true ); // phpcs:ignore

	$texts = array();
	foreach ( (array) ( $fields['texts'] ?? array() ) as $key => $default ) {
		if ( isset( $attributes[ $key ] ) && is_string( $attributes[ $key ] ) && $attributes[ $key ] !== $default ) {
			$texts[ $default ] = $attributes[ $key ];
		}
	}
	if ( $texts ) {
		$parts = preg_split( '#(<svg\b.*?</svg>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $i => $part ) {
			if ( 0 === strpos( $part, '<svg' ) ) {
				continue;
			}
			$parts[ $i ] = preg_replace_callback( '/>([^<]+)</', function ( $m ) use ( $texts ) {
				$raw     = $m[1];
				$decoded = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
				if ( ! isset( $texts[ $decoded ] ) ) {
					return $m[0];
				}
				preg_match( '/^(\s*).*?(\s*)$/s', $raw, $ws );
				return '>' . $ws[1] . esc_html( $texts[ $decoded ] ) . $ws[2] . '<';
			}, $part );
		}
		$html = implode( '', $parts );
	}

	foreach ( (array) ( $fields['images'] ?? array() ) as $key => $default ) {
		if ( empty( $attributes[ $key ] ) || $attributes[ $key ] === $default ) {
			continue;
		}
		$new  = esc_url( $attributes[ $key ] );
		$html = preg_replace_callback( '#(<picture\b[^>]*>)(.*?)(</picture>)#s', function ( $m ) use ( $default ) {
			return false !== strpos( $m[2], 'src="' . $default . '"' ) ? $m[1] . preg_replace( '#<source\b[^>]*>#', '', $m[2] ) . $m[3] : $m[0];
		}, $html );
		$html = preg_replace_callback( '#<img\b[^>]*\ssrc="' . preg_quote( $default, '#' ) . '"[^>]*>#', function ( $m ) use ( $default, $new ) {
			$tag = preg_replace( '#\ssrcset="[^"]*"#', '', $m[0] );
			return str_replace( 'src="' . $default . '"', 'src="' . $new . '"', $tag );
		}, $html );
	}

	return fyntix_rewrite_assets( $html );
}

function fyntix_chrome( $file ) {
	$path = FYNTIX_BLOCKS_PATH . 'chrome/' . $file;
	return file_exists( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore
}

/**
 * fyntix/app: the same DOM shell as src/main.tsx (defs, particle canvas host,
 * replica-shell > main#main-content, navigation, overlays). Inner blocks go in <main>.
 */
function fyntix_render_app( $attributes, $content ) {
	$nav_path   = $attributes['navPath'] ?? '/';
	$scene_path = $attributes['scenePath'] ?? '/';
	$classes    = json_decode( fyntix_chrome( 'page-classes.json' ), true );
	$shell      = ( $attributes['shell'] ?? 'home' ) === 'feed' ? 'feed' : 'home';
	$main_class = $classes[ $shell ] ?? 'page-shell w-full relative min-h-screen pointer-events-none';
	$intro      = '/' === $scene_path && is_front_page() && ! is_paged();
	$nav        = '/feed' === $nav_path ? 'nav-feed.html' : ( $intro ? 'nav-home-intro.html' : 'nav-home.html' );
	$bg         = '/feed' === $scene_path ? '#18191b' : '#ffffff';

	$out  = sprintf( '<div id="root" data-nav-path="%s" data-scene-path="%s" data-intro="%s">', esc_attr( $nav_path ), esc_attr( $scene_path ), $intro ? '1' : '0' );
	$out .= fyntix_chrome( 'defs.html' );
	$out .= sprintf( '<div id="canvas-wrapper" class="replica-background fixed-visual-viewport pointer-events-none z-0" style="background-color:%s" aria-hidden="true"></div>', esc_attr( $bg ) );
	$out .= '<div class="replica-shell"><div class="scroll-top-blur-bar pointer-events-none fixed inset-x-0 z-20 h-8" data-v-211cc619="" aria-hidden="true"></div><div class="relative w-full pointer-events-none">';
	$out .= sprintf( '<main id="main-content" class="%s">%s</main>', esc_attr( $main_class ), $content );
	$out .= '</div></div>';
	$out .= '<div id="fyntix-nav-root" style="display:contents">' . fyntix_rewrite_assets( fyntix_chrome( $nav ) ) . '</div>';
	$out .= '<div id="fyntix-overlay-root" style="display:contents"></div>';
	$out .= '</div>';
	return fyntix_protect_output( $out );
}

/**
 * Block-template HTML is passed through wptexturize, convert_smilies and
 * wp_filter_content_tags, which would alter the original markup (curly quotes,
 * emoji images, sizes="auto"). On the front end we swap in a placeholder and put
 * the exact markup back after the template has been filtered.
 */
function fyntix_protect_output( $html ) {
	global $fyntix_protected;
	if ( is_admin() || ( function_exists( 'wp_is_serving_rest_request' ) && wp_is_serving_rest_request() ) || ! did_action( 'template_redirect' ) ) {
		return $html;
	}
	$fyntix_protected = is_array( $fyntix_protected ) ? $fyntix_protected : array();
	$token            = '<!--fyntix-protected-' . count( $fyntix_protected ) . '-->';
	$fyntix_protected[ $token ] = $html;
	return $token;
}

add_action( 'template_redirect', function () {
	if ( is_admin() || is_feed() || is_robots() || is_trackback() ) {
		return;
	}
	ob_start( function ( $buffer ) {
		global $fyntix_protected;
		return $fyntix_protected ? strtr( $buffer, $fyntix_protected ) : $buffer;
	} );
}, 0 );

/** fyntix/page-content: the current page's blocks without extra wrappers. */
function fyntix_render_page_content() {
	static $depth = 0;
	$post = get_post();
	if ( ! $post || $depth > 0 ) {
		return '';
	}
	$depth++;
	// do_blocks only: the_content's texturize/autop would alter the original markup.
	$html = do_blocks( $post->post_content );
	$depth--;
	return $html;
}


add_filter( 'template_include', function ( $template ) {
	$canvas = wp_normalize_path( ABSPATH . WPINC . '/template-canvas.php' );
	if ( wp_normalize_path( $template ) === $canvas && 'fyntix' === wp_get_theme()->get( 'TextDomain' ) ) {
		return FYNTIX_BLOCKS_PATH . 'includes/canvas.php';
	}
	return $template;
}, 100 );

// WordPress' skip link targets .wp-site-blocks children; the original has none.
remove_action( 'wp_footer', 'the_block_template_skip_link' );
add_action( 'wp_enqueue_scripts', function () {
	wp_dequeue_script( 'wp-block-template-skip-link' );
	wp_dequeue_style( 'wp-block-template-skip-link' );
}, 100 );
