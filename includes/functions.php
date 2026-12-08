<?php
/**
 * Core helpers: secret, capability, bookmarklet payload, input validation and
 * the calls into URL Shortify.
 *
 * @package USBM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name of the option URL Shortify stores the bookmarklet token in.
 *
 * URL Shortify prefixes its options with "kc_us_" (see its Option class), so the
 * "bookmarklet_secret" it installs lives in the options table under this name.
 */
const USBM_SECRET_OPTION = 'kc_us_bookmarklet_secret';

/** Longest target URL accepted, in bytes. */
const USBM_MAX_URL_LENGTH = 4096;

/** Longest link name accepted, in characters. */
const USBM_MAX_TITLE_LENGTH = 200;

/** Longest custom slug accepted, in bytes. */
const USBM_MAX_SLUG_LENGTH = 100;

/**
 * The bookmarklet token created by URL Shortify.
 *
 * @return string Empty string when the option is missing.
 */
function usbm_get_secret() {
	$secret = get_option( USBM_SECRET_OPTION, '' );

	return is_string( $secret ) ? $secret : '';
}

/**
 * Capability that always allows using the bookmarklet.
 *
 * Users without it can still use the bookmarklet when URL Shortify lets them
 * create links (see usbm_current_user_can_use()).
 *
 * @return string
 */
function usbm_get_required_capability() {
	/**
	 * Filters the capability required to use the bookmarklet.
	 *
	 * @param string $capability Capability name. Default 'manage_options'.
	 */
	$capability = apply_filters( 'usbm_required_capability', 'manage_options' );

	return ( is_string( $capability ) && '' !== $capability ) ? $capability : 'manage_options';
}

/**
 * Is the current user allowed to create links in URL Shortify itself?
 *
 * This is URL Shortify's own `create_links` permission, not a WordPress
 * capability. URL Shortify grants it through its `kc_us_user_permissions`
 * filter, which is how add-ons such as Role Rules for URL Shortify let a role
 * (even a subscriber) create links.
 *
 * @return bool
 */
function usbm_user_can_create_links() {
	$plugin = US();

	if ( ! is_object( $plugin ) || ! isset( $plugin->access ) || ! is_object( $plugin->access ) || ! method_exists( $plugin->access, 'can' ) ) {
		return false;
	}

	return (bool) $plugin->access->can( 'create_links' );
}

/**
 * Can the current user use the bookmarklet?
 *
 * Yes for users with the configured capability (default manage_options), and
 * for everyone URL Shortify lets create links.
 *
 * @return bool
 */
function usbm_current_user_can_use() {
	$allowed = current_user_can( usbm_get_required_capability() ) || usbm_user_can_create_links();

	/**
	 * Filters whether the current user may use the bookmarklet.
	 *
	 * @param bool $allowed Default: has the required capability, or URL Shortify's create_links permission.
	 */
	return (bool) apply_filters( 'usbm_current_user_can_use', $allowed );
}

/**
 * Is the supplied token the one URL Shortify holds?
 *
 * @param string $token Token from the request.
 * @return bool
 */
function usbm_token_is_valid( $token ) {
	$secret = usbm_get_secret();

	if ( '' === $secret || ! is_string( $token ) || '' === $token ) {
		return false;
	}

	return hash_equals( $secret, $token );
}

/**
 * URL the popup opens. The page address and title are appended by the JavaScript.
 *
 * @return string
 */
function usbm_get_endpoint() {
	return add_query_arg(
		array(
			'action' => 'usbm_shorten',
			'k'      => usbm_get_secret(),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * The bookmarklet as plain JavaScript, wrapped in an IIFE.
 *
 * The IIFE returns nothing; a bookmarklet that evaluates to a value would
 * replace the page the visitor is looking at. "noopener" stops the (possibly
 * untrusted) page from reaching the popup through window.opener. It also means
 * window.open() returns null, so the result is deliberately not used.
 *
 * @return string
 */
function usbm_get_bookmarklet_code() {
	$endpoint = wp_json_encode( usbm_get_endpoint(), JSON_UNESCAPED_SLASHES );

	return '(function(){window.open(' . $endpoint
		. "+'&u='+encodeURIComponent(location.href)"
		. "+'&t='+encodeURIComponent(document.title)"
		. ",'usbm','width=520,height=340,noopener');})();";
}

/**
 * The bookmarklet as a readable "javascript:" string, for copy and paste.
 *
 * @return string
 */
function usbm_get_bookmarklet_raw() {
	return 'javascript:' . usbm_get_bookmarklet_code();
}

/**
 * The bookmarklet as a URL-encoded "javascript:" href for the draggable link.
 *
 * @return string Not HTML-escaped. Print with esc_attr().
 */
function usbm_get_bookmarklet_href() {
	return 'javascript:' . rawurlencode( usbm_get_bookmarklet_code() );
}

/**
 * Validate the target URL: present, not too long, http(s) only, with a host.
 *
 * @param string $raw Unsanitized URL from the request (already unslashed).
 * @return string|WP_Error Clean URL or an error with a message fit for display.
 */
function usbm_sanitize_target_url( $raw ) {
	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return new WP_Error( 'usbm_missing_url', __( 'No page address was received, so there is nothing to shorten.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	if ( strlen( $raw ) > USBM_MAX_URL_LENGTH ) {
		return new WP_Error( 'usbm_url_too_long', __( 'That page address is too long to shorten.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	// Check the scheme before esc_url_raw(), which would quietly turn "example.com" into "http://example.com".
	$scheme = wp_parse_url( $raw, PHP_URL_SCHEME );

	if ( ! is_string( $scheme ) || ! in_array( strtolower( $scheme ), array( 'http', 'https' ), true ) ) {
		return new WP_Error( 'usbm_bad_scheme', __( 'Only http:// and https:// addresses can be shortened.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	$url  = esc_url_raw( $raw, array( 'http', 'https' ) );
	$host = '' === $url ? '' : wp_parse_url( $url, PHP_URL_HOST );

	if ( '' === $url || ! is_string( $host ) || '' === $host ) {
		return new WP_Error( 'usbm_invalid_url', __( 'That is not a valid page address.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	return $url;
}

/**
 * Clean the link name. Falls back to the host name when the page had no title.
 *
 * @param string $raw Unsanitized title (already unslashed).
 * @param string $url Validated target URL.
 * @return string
 */
function usbm_sanitize_title( $raw, $url ) {
	$title = trim( sanitize_text_field( (string) $raw ) );

	if ( '' === $title ) {
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$title = is_string( $host ) ? $host : $url;
	}

	return mb_substr( $title, 0, USBM_MAX_TITLE_LENGTH, 'UTF-8' );
}

/**
 * Validate a custom slug typed by the user.
 *
 * @param string $raw Unsanitized slug (already unslashed).
 * @return string|WP_Error Bare slug (may be empty, meaning "generate one") or an error.
 */
function usbm_normalize_slug( $raw ) {
	// Validate the raw value rather than sanitizing it first: sanitizing would silently
	// turn input such as "<b>" into an empty slug and a generated one would be used instead.
	$slug = trim( trim( (string) $raw ), '/' );

	if ( '' === $slug ) {
		return '';
	}

	if ( strlen( $slug ) > USBM_MAX_SLUG_LENGTH || ! preg_match( '#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$#', $slug ) ) {
		return new WP_Error( 'usbm_bad_slug', __( 'A custom slug may only contain letters, numbers, dashes and underscores (and slashes between parts), up to 100 characters.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	return $slug;
}

/**
 * URL Shortify's links table helper.
 *
 * Prefers the shared instance (US()->db->links), which is what URL Shortify
 * itself uses, and falls back to a fresh object if it is not available.
 *
 * @return \KaizenCoders\URL_Shortify\Admin\DB\Links
 */
function usbm_links_db() {
	$plugin = US();

	if ( is_object( $plugin ) && isset( $plugin->db ) && is_object( $plugin->db ) && isset( $plugin->db->links ) && is_object( $plugin->db->links ) ) {
		return $plugin->db->links;
	}

	return new \KaizenCoders\URL_Shortify\Admin\DB\Links();
}

/**
 * Add the configured link prefix to a slug, the way URL Shortify stores it.
 *
 * @param string $slug Bare slug.
 * @return string
 */
function usbm_prefixed_slug( $slug ) {
	return \KaizenCoders\URL_Shortify\Helper::get_slug_with_prefix( $slug );
}

/**
 * Is this (prefixed) slug already used by a link?
 *
 * @param string $full_slug Slug including any configured prefix.
 * @return bool
 */
function usbm_slug_is_taken( $full_slug ) {
	$links = usbm_links_db();

	if ( method_exists( $links, 'slug_exists' ) ) {
		return (bool) $links->slug_exists( $full_slug );
	}

	$row = $links->get_by_slug( $full_slug );

	return ! empty( $row );
}

/**
 * Find an existing link that points at exactly this URL.
 *
 * URL Shortify has no get_by_url(), so this uses the generic get_by() lookup
 * with a binary (case-sensitive) comparison, then re-checks the match in PHP.
 * The url column is not indexed; that is fine for ordinary link counts.
 *
 * @param string $url Validated target URL.
 * @return array|null The link row, or null when there is none.
 */
function usbm_find_existing_link( $url ) {
	$row = usbm_links_db()->get_by( 'url', $url, ARRAY_A, true );

	if ( ! is_array( $row ) || empty( $row['id'] ) || ! isset( $row['url'] ) || $row['url'] !== $url ) {
		return null;
	}

	return $row;
}

/**
 * The public short URL for a link ID.
 *
 * Always asks URL Shortify rather than building it from a slug, because the
 * plugin may add a prefix or move a generated slug after a collision.
 *
 * @param int $link_id Link ID.
 * @return string Empty string when the link cannot be found.
 */
function usbm_get_short_url( $link_id ) {
	return (string) \KaizenCoders\URL_Shortify\Helper::get_short_link_by_id( $link_id );
}

/**
 * Create the link through URL Shortify.
 *
 * @param string $title Clean link name.
 * @param string $url   Validated http(s) URL.
 * @param string $slug  Bare custom slug, or '' to let URL Shortify generate one.
 * @return array|WP_Error array( 'id' => int, 'short_url' => string ) on success.
 */
function usbm_create_short_link( $title, $url, $slug = '' ) {
	$links = usbm_links_db();

	// URL Shortify unslashes what it is given, so slash it first to keep backslashes intact.
	$link_data = array(
		'name' => wp_slash( $title ),
		'url'  => wp_slash( $url ),
	);

	if ( '' === $slug ) {
		$link_id = $links->create_link( $link_data );
	} else {
		// A slug a person typed is never moved silently: pass true as $user_chosen_slug.
		$link_id = $links->create_link( $link_data, usbm_prefixed_slug( $slug ), true );
	}

	$link_id = absint( $link_id );

	if ( ! $link_id ) {
		return new WP_Error( 'usbm_create_failed', __( 'URL Shortify could not save the link.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	// create_link() blanks targets it considers unsafe but still saves the row. Never leave one behind.
	$saved = $links->get_by_id( $link_id );

	if ( ! is_array( $saved ) || '' === trim( (string) ( $saved['url'] ?? '' ) ) ) {
		$links->delete( array( $link_id ) );

		return new WP_Error( 'usbm_url_rejected', __( 'URL Shortify did not accept that address, so no link was created.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	$short_url = usbm_get_short_url( $link_id );

	if ( '' === $short_url ) {
		return new WP_Error( 'usbm_no_short_url', __( 'The link was saved, but its short URL could not be read back.', 'techaddicted-bookmarklet-for-url-shortify' ) );
	}

	return array(
		'id'        => $link_id,
		'short_url' => $short_url,
	);
}
