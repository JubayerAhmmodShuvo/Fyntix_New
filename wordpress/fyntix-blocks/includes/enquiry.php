<?php
/**
 * Contact / careers / webinar forms: the original forms post here (REST) instead of
 * the preview's "cannot send" message. Each enquiry is stored (Enquiries menu in the
 * admin) and emailed with wp_mail to Settings → General admin email, or the
 * `fyntix_enquiry_email` option when set.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', function () {
	register_post_type( 'fyntix_enquiry', array(
		'label'           => 'Enquiries',
		'labels'          => array( 'name' => 'Enquiries', 'singular_name' => 'Enquiry' ),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_icon'       => 'dashicons-email-alt',
		'supports'        => array( 'title', 'editor' ),
		'capability_type' => 'post',
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'    => true,
	) );
} );

/** Fields per original form (id prefix of its inputs) and which are required. */
function fyntix_enquiry_forms() {
	return array(
		'contact-work'    => array( 'label' => 'New project', 'fields' => array( 'firstname' => 1, 'lastname' => 1, 'title' => 1, 'company' => 1, 'email' => 1, 'projectType' => 1, 'linkedin' => 0, 'referralSource' => 0, 'message' => 1 ) ),
		'contact-join'    => array( 'label' => 'Join the team', 'fields' => array( 'firstname' => 1, 'lastname' => 1, 'email' => 1, 'notes' => 0 ) ),
		'contact-general' => array( 'label' => 'General enquiry', 'fields' => array( 'firstname' => 1, 'lastname' => 1, 'email' => 1, 'message' => 1 ) ),
		'webinar'         => array( 'label' => 'Webinar registration', 'fields' => array( 'firstname' => 1, 'lastname' => 1, 'company' => 1, 'title' => 1, 'email' => 1 ) ),
	);
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'fyntix/v1', '/enquiry', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'fyntix_handle_enquiry',
	) );
} );

function fyntix_handle_enquiry( WP_REST_Request $req ) {
	$fail = function ( $msg, $code = 400 ) {
		return new WP_REST_Response( array( 'ok' => false, 'message' => $msg ), $code );
	};
	$forms = fyntix_enquiry_forms();
	$form  = (string) $req->get_param( 'form' );
	if ( ! isset( $forms[ $form ] ) ) {
		return $fail( 'This form could not be sent. Please email us instead.' );
	}
	// Spam: hidden honeypot filled in → pretend success.
	if ( '' !== trim( (string) $req->get_param( '_honeypot' ) ) ) {
		return new WP_REST_Response( array( 'ok' => true, 'message' => fyntix_enquiry_thanks( $form ) ), 200 );
	}
	$ip   = preg_replace( '/[^0-9a-f:.]/i', '', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
	$rate = 'fyntix_enq_' . md5( $ip );
	$hits = (int) get_transient( $rate );
	if ( $hits >= 8 ) {
		return $fail( 'Too many messages in a short time. Please try again in a few minutes.', 429 );
	}

	$values = array();
	foreach ( $forms[ $form ]['fields'] as $name => $required ) {
		$raw = $req->get_param( $name );
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		$v   = 'message' === $name || 'notes' === $name ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
		// Whitespace-only (incl. non-breaking spaces) counts as empty.
		$v = trim( preg_replace( '/^[\s\x{00A0}\x{200B}]+|[\s\x{00A0}\x{200B}]+$/u', '', $v ) ?? $v );
		if ( $required && '' === $v ) {
			return $fail( 'Please fill in all required fields.' );
		}
		if ( 'email' === $name && ! is_email( $v ) ) {
			return $fail( 'Please enter a valid email address.' );
		}
		$values[ $name ] = mb_substr( $v, 0, 10000 );
	}

	// Optional attachment (same rules as the original client check).
	$attachments = array();
	$files       = $req->get_file_params();
	if ( ! empty( $files['attachment']['name'] ) ) {
		$file = $files['attachment'];
		$ext  = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( $file['size'] > 10 * 1024 * 1024 || ! in_array( $ext, array( 'pdf', 'doc', 'docx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg', 'webp', 'zip' ), true ) ) {
			return $fail( 'Choose a PDF, DOC, PPT, image or ZIP under 10MB.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// Private folder with a random name: CVs must not be reachable by guessable URLs.
		$private = function ( $dirs ) {
			$dirs['subdir'] = '/fyntix-enquiries';
			$dirs['path']   = $dirs['basedir'] . '/fyntix-enquiries';
			$dirs['url']    = $dirs['baseurl'] . '/fyntix-enquiries';
			return $dirs;
		};
		add_filter( 'upload_dir', $private );
		$base = wp_get_upload_dir()['basedir'] . '/fyntix-enquiries';
		wp_mkdir_p( $base );
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			file_put_contents( $base . '/index.php', '<?php // Silence.' ); // phpcs:ignore
		}
		$up = wp_handle_upload( $file, array(
			'test_form'                => false,
			'unique_filename_callback' => function ( $dir, $name, $ext ) {
				return wp_generate_password( 20, false ) . strtolower( $ext );
			},
		) );
		remove_filter( 'upload_dir', $private );
		if ( empty( $up['file'] ) ) {
			return $fail( 'The attachment could not be uploaded.' );
		}
		$attachments[] = $up['file'];
		$values['attachment'] = basename( $up['file'] ) . ' (wp-content/uploads/fyntix-enquiries/, also attached to the email)';
	}

	$label = $forms[ $form ]['label'];
	$name  = trim( ( $values['firstname'] ?? '' ) . ' ' . ( $values['lastname'] ?? '' ) );
	$body  = '';
	foreach ( $values as $k => $v ) {
		$body .= ucfirst( preg_replace( '/([A-Z])/', ' $1', $k ) ) . ': ' . $v . "\n";
	}
	$body .= 'Page: ' . esc_url_raw( (string) $req->get_param( 'page' ) ) . "\n";

	$id = wp_insert_post( array(
		'post_type'    => 'fyntix_enquiry',
		'post_status'  => 'private',
		'post_title'   => $label . ' — ' . $name . ' <' . ( $values['email'] ?? '' ) . '>',
		'post_content' => $body,
	) );
	$to   = get_option( 'fyntix_enquiry_email' ) ? get_option( 'fyntix_enquiry_email' ) : get_option( 'admin_email' );
	$sent = wp_mail( $to, '[Fyntix] ' . $label . ': ' . $name, $body, array( 'Reply-To: ' . $name . ' <' . ( $values['email'] ?? '' ) . '>' ), $attachments );
	if ( ! $id && ! $sent ) {
		return $fail( 'Something went wrong. Please try again or email us directly.', 500 );
	}
	if ( $id ) {
		update_post_meta( $id, '_fyntix_mailed', $sent ? 1 : 0 );
	}
	set_transient( $rate, $hits + 1, 10 * MINUTE_IN_SECONDS );
	return new WP_REST_Response( array( 'ok' => true, 'message' => fyntix_enquiry_thanks( $form ) ), 200 );
}

function fyntix_enquiry_thanks( $form ) {
	if ( 'webinar' === $form ) {
		return "Thanks, you're registered. We'll email you the details.";
	}
	if ( 'contact-join' === $form ) {
		return "Thanks for reaching out. We'll review your details and get back to you.";
	}
	return "Thanks, your message has been sent. We'll be in touch shortly.";
}

add_action( 'wp_head', function () {
	printf( "<script>window.__FYNTIX_ENQUIRY__=%s;</script>\n", wp_json_encode( esc_url_raw( rest_url( 'fyntix/v1/enquiry' ) ) ) );
}, 1 );
