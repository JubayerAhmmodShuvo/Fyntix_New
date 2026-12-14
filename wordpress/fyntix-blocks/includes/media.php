<?php
/**
 * Original media (images, videos under /content-media, /_nuxt, /images) is not
 * bundled in the plugin zip. On setup it is imported in small batches into
 * wp-content/uploads/fyntix-media/ (same relative paths) and registered in the
 * Media Library. Until the import finishes, the same files are served from the
 * original host (FYNTIX_MEDIA_SOURCE, default https://fyntixtest.vercel.app).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'FYNTIX_MEDIA_SOURCE' ) ) {
	define( 'FYNTIX_MEDIA_SOURCE', 'https://fyntixtest.vercel.app' );
}

function fyntix_media_dirs() {
	static $dirs = null;
	if ( null === $dirs ) {
		$dirs = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'public/media-dirs.json' ), true ); // phpcs:ignore
		$dirs = is_array( $dirs ) ? $dirs : array();
	}
	return $dirs;
}

function fyntix_media_list() {
	$list = json_decode( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'public/media.json' ), true ); // phpcs:ignore
	return is_array( $list ) ? $list : array();
}

function fyntix_media_local_dir() {
	$up = wp_get_upload_dir();
	return array( trailingslashit( $up['basedir'] ) . 'fyntix-media', trailingslashit( $up['baseurl'] ) . 'fyntix-media' );
}

/** Base URL for media dirs: local copy once imported, the original host until then. */
function fyntix_media_url() {
	static $url = null;
	if ( null === $url ) {
		// Once a full import has finished, media stays local; files added by a later plugin
		// update are imported right after the update (see fyntix_media_import_batch).
		$url = get_option( 'fyntix_media_complete' )
			? untrailingslashit( set_url_scheme( fyntix_media_local_dir()[1] ) )
			: untrailingslashit( apply_filters( 'fyntix_media_source', FYNTIX_MEDIA_SOURCE ) );
	}
	return $url;
}

/** Changes whenever a plugin update ships a different media list (re-import the new files). */
function fyntix_media_signature() {
	return md5( (string) @file_get_contents( FYNTIX_BLOCKS_PATH . 'public/media.json' ) ); // phpcs:ignore
}

/** Import up to $seconds worth of files. Returns [done, total]. */
function fyntix_media_import_batch( $seconds = 15 ) {
	$list  = fyntix_media_list();
	$total = count( $list );
	$sig   = fyntix_media_signature();
	if ( get_option( 'fyntix_media_complete' ) === $sig ) {
		return array( $total, $total );
	}
	if ( get_transient( 'fyntix_media_lock' ) ) {
		return array( (int) get_option( 'fyntix_media_pos' ), $total );
	}
	set_transient( 'fyntix_media_lock', 1, $seconds + 30 );
	require_once ABSPATH . 'wp-admin/includes/file.php';
	list( $dir ) = fyntix_media_local_dir();
	if ( get_option( 'fyntix_media_pos_sig' ) !== $sig ) {
		// A plugin update shipped a different media list: walk it again from the start
		// (files already on disk with the right size are skipped).
		update_option( 'fyntix_media_pos_sig', $sig, false );
		update_option( 'fyntix_media_pos', 0, false );
		update_option( 'fyntix_media_failed', array(), false );
		update_option( 'fyntix_media_retries', 0, false );
	}
	$pos    = (int) get_option( 'fyntix_media_pos' );
	$start  = microtime( true );
	$failed = (array) get_option( 'fyntix_media_failed', array() );
	$source = untrailingslashit( apply_filters( 'fyntix_media_source', FYNTIX_MEDIA_SOURCE ) );
	while ( $pos < $total && microtime( true ) - $start < $seconds ) {
		list( $rel, $size ) = $list[ $pos ];
		$dest = $dir . $rel;
		if ( ! file_exists( $dest ) || filesize( $dest ) !== (int) $size ) {
			$url = $source . implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
			$tmp = download_url( $url, 120 );
			if ( is_wp_error( $tmp ) ) {
				$failed[ $rel ] = $tmp->get_error_message();
			} else {
				wp_mkdir_p( dirname( $dest ) );
				if ( @rename( $tmp, $dest ) || @copy( $tmp, $dest ) ) { // phpcs:ignore
					unset( $failed[ $rel ] );
					fyntix_media_register( $dest, 'fyntix-media' . $rel );
				}
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
			}
		}
		$pos++;
	}
	update_option( 'fyntix_media_pos', $pos, false );
	update_option( 'fyntix_media_failed', $failed, false );
	if ( $pos >= $total ) {
		if ( $failed && (int) get_option( 'fyntix_media_retries' ) < 3 ) {
			update_option( 'fyntix_media_retries', (int) get_option( 'fyntix_media_retries' ) + 1, false );
			update_option( 'fyntix_media_pos', 0, false ); // retry the failures (existing files are skipped)
		} elseif ( ! $failed ) {
			update_option( 'fyntix_media_complete', $sig );
		}
	}
	delete_transient( 'fyntix_media_lock' );
	return array( $pos, $total );
}

/** Media Library entry (no extra image sizes: the original srcsets are kept as-is). */
function fyntix_media_register( $file, $relative ) {
	$type = wp_check_filetype( $file );
	if ( empty( $type['type'] ) || ( 0 !== strpos( $type['type'], 'image/' ) && 0 !== strpos( $type['type'], 'video/' ) ) ) {
		return;
	}
	if ( preg_match( '#-\d+w\.[a-z0-9]+$#i', $relative ) || preg_match( '#\.(avif)$#i', $relative ) ) {
		return; // responsive variants: on disk, but one library item per image is enough
	}
	global $wpdb;
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s LIMIT 1", $relative ) ) ) { // phpcs:ignore
		return;
	}
	$id = wp_insert_attachment( array(
		'post_mime_type' => $type['type'],
		'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $file ) ),
		'post_status'    => 'inherit',
	), $file );
	if ( $id && ! is_wp_error( $id ) ) {
		update_post_meta( $id, '_wp_attached_file', $relative );
		update_post_meta( $id, '_fyntix_media', 1 );
		$size = 0 === strpos( $type['type'], 'image/' ) ? @getimagesize( $file ) : false; // phpcs:ignore
		if ( $size ) {
			wp_update_attachment_metadata( $id, array( 'width' => $size[0], 'height' => $size[1], 'file' => $relative, 'sizes' => array() ) );
		}
	}
}

// Background import: one batch per cron run, re-scheduled until finished.
add_action( 'fyntix_media_import', function () {
	list( $done, $total ) = fyntix_media_import_batch( 20 );
	if ( $done < $total || get_option( 'fyntix_media_complete' ) !== fyntix_media_signature() ) {
		wp_schedule_single_event( time() + 5, 'fyntix_media_import' );
	}
} );
add_action( 'init', function () {
	if ( get_option( 'fyntix_media_complete' ) !== fyntix_media_signature() && ! wp_next_scheduled( 'fyntix_media_import' ) && ! wp_installing() ) {
		wp_schedule_single_event( time(), 'fyntix_media_import' );
	}
}, 100 );

// Admin: progress notice + "Import now" (runs batches in the browser, for hosts without working cron).
add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'upload_files' ) || get_option( 'fyntix_media_complete' ) === fyntix_media_signature() ) {
		return;
	}
	$total = count( fyntix_media_list() );
	$done  = min( $total, (int) get_option( 'fyntix_media_pos' ) );
	$url   = wp_nonce_url( admin_url( 'admin-post.php?action=fyntix_media_import' ), 'fyntix_media_import' );
	printf(
		'<div class="notice notice-info"><p><strong>Fyntix:</strong> importing the original images and videos into the Media Library (%1$d of %2$d files). The site already works meanwhile: media is served from the original host until the import finishes. <a class="button" href="%3$s">Import now</a></p></div>',
		(int) $done, (int) $total, esc_url( $url )
	);
} );
add_action( 'admin_post_fyntix_media_import', function () {
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_die( 'Not allowed' );
	}
	check_admin_referer( 'fyntix_media_import' );
	list( $done, $total ) = fyntix_media_import_batch( 20 );
	if ( get_option( 'fyntix_media_complete' ) === fyntix_media_signature() ) {
		wp_safe_redirect( admin_url( 'upload.php' ) );
		exit;
	}
	$next = wp_nonce_url( admin_url( 'admin-post.php?action=fyntix_media_import' ), 'fyntix_media_import' );
	printf( '<!doctype html><meta http-equiv="refresh" content="1;url=%s"><p style="font:16px sans-serif;padding:40px">Importing Fyntix media… %d of %d files.</p>', esc_url( $next ), (int) $done, (int) $total );
	exit;
} );
