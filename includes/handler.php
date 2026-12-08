<?php
/**
 * The popup endpoint: admin-post.php?action=usbm_shorten
 *
 * Two steps, so a plain GET can never create anything:
 *   1. GET  - checks login, capability and token, validates the URL and shows
 *             a confirm form (title, slug, duplicate warning) holding a nonce.
 *   2. POST - verifies that nonce, then reuses or creates the link.
 *
 * @package USBM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Send a visitor to the login page and come back to this popup afterwards.
 *
 * @return void
 */
function usbm_redirect_to_login() {
	$redirect_to = admin_url( 'admin-post.php' );

	$args = array( 'action' => 'usbm_shorten' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only used to rebuild the page address for after login; nothing is created here.
	foreach ( array( 'k', 'u', 't' ) as $key ) {
		if ( isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) );
		}
	}
	// phpcs:enable

	$redirect_to = add_query_arg( $args, $redirect_to );

	wp_safe_redirect( wp_login_url( $redirect_to ) );
	exit;
}

/**
 * Send logged-out visitors of our action to the login page.
 *
 * The file admin-post.php answers logged-out requests for an action with no
 * admin_post_nopriv_ hook with a bare "400 Bad Request". The admin_init hook
 * runs just before that check, so catch our action here and redirect instead.
 * No nopriv hook is registered and nothing is created.
 *
 * @return void
 */
function usbm_redirect_logged_out_visitors() {
	global $pagenow;

	if ( 'admin-post.php' !== $pagenow || is_user_logged_in() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only compares the action name.
	$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';

	if ( 'usbm_shorten' === $action ) {
		usbm_redirect_to_login();
	}
}

/**
 * Read one string field from the request, or '' when absent or not a string.
 *
 * @param array  $source Request array ($_GET or $_POST).
 * @param string $key    Field name.
 * @return string Unslashed. Callers validate or sanitize it.
 */
function usbm_request_string( array $source, $key ) {
	if ( ! isset( $source[ $key ] ) || ! is_string( $source[ $key ] ) ) {
		return '';
	}

	return wp_unslash( $source[ $key ] );
}

/**
 * Handle the popup request.
 *
 * @return void
 */
function usbm_handle_request() {
	try {
		usbm_process_request();
	} catch ( \Throwable $e ) {
		// Never show internals in the popup.
		usbm_view_error( __( 'Something went wrong while shortening this page. Please try again.', 'techaddicted-bookmarklet-for-url-shortify' ), 500 );
	}
}

/**
 * The actual request logic. Every branch ends by printing a view and exiting.
 *
 * @return void
 */
function usbm_process_request() {
	if ( ! is_user_logged_in() ) {
		usbm_redirect_to_login();
	}

	if ( ! usbm_current_user_can_use() ) {
		usbm_view_error( __( 'Your account is not allowed to create short links with the bookmarklet.', 'techaddicted-bookmarklet-for-url-shortify' ), 403 );
	}

	$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	$is_post = ( 'POST' === $method );

	// phpcs:disable WordPress.Security.NonceVerification -- The GET step creates nothing; the POST step verifies its nonce below, before any change.
	$source = $is_post ? $_POST : $_GET;

	$token  = sanitize_text_field( usbm_request_string( $source, 'k' ) );
	$raw    = usbm_request_string( $source, 'u' ); // Validated in usbm_sanitize_target_url().
	$title  = usbm_request_string( $source, 't' ); // Sanitized in usbm_sanitize_title().
	$slug   = usbm_request_string( $source, 's' ); // Validated in usbm_normalize_slug().
	$choice = sanitize_key( usbm_request_string( $source, 'usbm_choice' ) );
	$nonce  = sanitize_text_field( usbm_request_string( $source, 'usbm_nonce' ) );
	// phpcs:enable WordPress.Security.NonceVerification

	if ( ! usbm_token_is_valid( $token ) ) {
		usbm_view_error( __( 'This bookmarklet is not valid for this site. Install it again from URL Shortify > Tools > Bookmarklet.', 'techaddicted-bookmarklet-for-url-shortify' ), 403 );
	}

	$url = usbm_sanitize_target_url( $raw );

	if ( is_wp_error( $url ) ) {
		usbm_view_error( $url->get_error_message(), 400 );
	}

	$title    = usbm_sanitize_title( $title, $url );
	$existing = usbm_find_existing_link( $url );

	$confirm = array(
		'url'      => $url,
		'title'    => $title,
		'slug'     => sanitize_text_field( $slug ),
		'token'    => $token,
		'existing' => $existing,
	);

	// Step 1: show the form. Nothing is created on a GET.
	if ( ! $is_post ) {
		usbm_view_confirm( $confirm );
	}

	// Step 2: the form was submitted. Require its nonce first.
	if ( ! wp_verify_nonce( $nonce, 'usbm_create' ) ) {
		usbm_view_error( __( 'The security check failed, or the window was open for too long. Close it and click the bookmarklet again.', 'techaddicted-bookmarklet-for-url-shortify' ), 403 );
	}

	if ( 'reuse' === $choice ) {
		if ( ! $existing ) {
			$confirm['notice'] = __( 'That existing link is gone. You can create a new one instead.', 'techaddicted-bookmarklet-for-url-shortify' );
			usbm_view_confirm( $confirm );
		}

		$short_url = usbm_get_short_url( (int) $existing['id'] );

		if ( '' === $short_url ) {
			usbm_view_error( __( 'The short URL of the existing link could not be read.', 'techaddicted-bookmarklet-for-url-shortify' ), 500 );
		}

		usbm_view_result( $short_url, $url, $title, true );
	}

	// A link for this URL exists and the user has not asked for another: ask again.
	if ( $existing && 'new' !== $choice ) {
		usbm_view_confirm( $confirm );
	}

	$clean_slug = usbm_normalize_slug( $slug );

	if ( is_wp_error( $clean_slug ) ) {
		$confirm['notice'] = $clean_slug->get_error_message();
		usbm_view_confirm( $confirm );
	}

	if ( '' !== $clean_slug && usbm_slug_is_taken( usbm_prefixed_slug( $clean_slug ) ) ) {
		$confirm['notice'] = __( 'That slug is already used by another link. Please choose a different one.', 'techaddicted-bookmarklet-for-url-shortify' );
		usbm_view_confirm( $confirm );
	}

	$created = usbm_create_short_link( $title, $url, $clean_slug );

	if ( is_wp_error( $created ) ) {
		usbm_view_error( $created->get_error_message(), 500 );
	}

	usbm_view_result( $created['short_url'], $url, $title, false );
}
