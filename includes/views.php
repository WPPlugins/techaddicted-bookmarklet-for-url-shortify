<?php
/**
 * Popup views: a small standalone HTML document, not a wp-admin screen.
 *
 * @package USBM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inline script shared by the popup and the admin page.
 *
 * Buttons opt in with data attributes:
 *   data-usbm-copy="<id>"   copy the value of that input or textarea.
 *   data-usbm-copied="..."  label shown for a moment after copying.
 *   data-usbm-close         close the window (with a hint if the browser refuses).
 *
 * @return string
 */
function usbm_get_ui_script() {
	return <<<'JS'
(function () {
	function flash(button) {
		var label = button.getAttribute('data-usbm-copied');
		if (!label) { return; }
		var original = button.getAttribute('data-usbm-label') || button.textContent;
		button.setAttribute('data-usbm-label', original);
		button.textContent = label;
		window.setTimeout(function () { button.textContent = original; }, 1500);
	}

	function legacyCopy(field) {
		field.focus();
		field.select();
		try { document.execCommand('copy'); } catch (e) {}
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		var copyButton = target.closest ? target.closest('[data-usbm-copy]') : null;
		var closeButton = target.closest ? target.closest('[data-usbm-close]') : null;

		if (copyButton) {
			var field = document.getElementById(copyButton.getAttribute('data-usbm-copy'));
			if (!field) { return; }
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(field.value).then(function () { flash(copyButton); }, function () { legacyCopy(field); flash(copyButton); });
			} else {
				legacyCopy(field);
				flash(copyButton);
			}
		}

		if (closeButton) {
			window.close();
			window.setTimeout(function () {
				var hint = document.getElementById('usbm-close-hint');
				if (hint) { hint.hidden = false; }
			}, 300);
		}
	});

	document.addEventListener('focusin', function (event) {
		if (event.target.matches && event.target.matches('input[data-usbm-select]')) { event.target.select(); }
	});
})();
JS;
}

/**
 * Print a complete HTML document and stop.
 *
 * @param string $heading Page heading (plain text).
 * @param string $body    Trusted, already-escaped HTML for the page body.
 * @param int    $status  HTTP status code.
 * @return void
 */
function usbm_output_document( $heading, $body, $status = 200 ) {
	status_header( $status );
	nocache_headers();
	send_frame_options_header(); // The popup must not be framed (clickjacking).
	header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
	header( 'Referrer-Policy: no-referrer' ); // The URL carries the token.
	header( 'X-Robots-Tag: noindex, nofollow' );

	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( $heading ); ?></title>
	<style>
		*, *::before, *::after { box-sizing: border-box; }
		body { margin: 0; padding: 12px 16px; font: 14px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1d2327; background: #f6f7f7; }
		h1 { margin: 0 0 8px; font-size: 16px; font-weight: 600; }
		p { margin: 0 0 8px; }
		label { display: block; margin: 0 0 2px; font-size: 12px; font-weight: 600; color: #50575e; }
		.usbm-field { margin: 0 0 7px; }
		input[type="text"] { width: 100%; padding: 4px 8px; font: inherit; border: 1px solid #8c8f94; border-radius: 4px; background: #fff; color: inherit; }
		input[readonly] { background: #f0f0f1; color: #50575e; }
		.usbm-short { font-size: 15px; font-weight: 600; }
		.usbm-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
		.usbm-row { display: flex; gap: 6px; margin-top: 5px; }
		.usbm-row input { flex: 1; min-width: 0; }
		button, .usbm-link { padding: 4px 14px; font: inherit; border: 1px solid #2271b1; border-radius: 4px; background: #f6f7f7; color: #2271b1; cursor: pointer; text-decoration: none; }
		button.usbm-primary { background: #2271b1; color: #fff; }
		.usbm-notice { margin: 0 0 8px; padding: 6px 10px; border-left: 4px solid #72aee6; background: #fff; }
		.usbm-notice--error { border-left-color: #d63638; }
		.usbm-notice--warn { border-left-color: #dba617; }
		.usbm-muted { color: #646970; font-size: 12px; word-break: break-all; }
		.usbm-slug { display: flex; align-items: center; gap: 4px; }
		.usbm-slug span { white-space: nowrap; color: #646970; font-size: 12px; }
	</style>
</head>
<body>
	<h1><?php echo esc_html( $heading ); ?></h1>
	<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers escape every value they interpolate. ?>
	<?php wp_print_inline_script_tag( usbm_get_ui_script(), array( 'id' => 'usbm-ui' ) ); ?>
</body>
</html>
	<?php
	exit;
}

/**
 * A Close button plus the hint shown if the browser will not close the window.
 *
 * @return string Escaped HTML.
 */
function usbm_close_button_html() {
	return '<button type="button" data-usbm-close>' . esc_html__( 'Close', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button>';
}

/**
 * Error page.
 *
 * @param string $message Plain-text message.
 * @param int    $status  HTTP status code.
 * @return void
 */
function usbm_view_error( $message, $status = 400 ) {
	$body  = '<div class="usbm-notice usbm-notice--error">' . esc_html( $message ) . '</div>';
	$body .= '<div class="usbm-actions">' . usbm_close_button_html() . '</div>';
	$body .= '<p id="usbm-close-hint" class="usbm-muted" hidden>' . esc_html__( 'Your browser did not let this window close itself. You can close it manually.', 'techaddicted-bookmarklet-for-url-shortify' ) . '</p>';

	usbm_output_document( __( 'Could not shorten this page', 'techaddicted-bookmarklet-for-url-shortify' ), $body, $status );
}

/**
 * Confirm page: shows the prefilled form that POSTs with a nonce.
 *
 * @param array $args {
 *     Values to show in the form.
 *
 *     @type string      $url      Target URL.
 *     @type string      $title    Link name.
 *     @type string      $slug     Custom slug typed so far (bare).
 *     @type string      $token    The bookmarklet token, passed through the form.
 *     @type array|null  $existing Existing link row with the same target URL.
 *     @type string      $notice   Error message to show above the form.
 * }
 * @return void
 */
function usbm_view_confirm( array $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'url'      => '',
			'title'    => '',
			'slug'     => '',
			'token'    => '',
			'existing' => null,
			'notice'   => '',
		)
	);

	$existing  = is_array( $args['existing'] ) ? $args['existing'] : null;
	$home      = trailingslashit( preg_replace( '#^https?://#i', '', home_url() ) );
	$test_slug = usbm_prefixed_slug( 'x' );
	$prefix    = ( 'x' !== $test_slug && '/x' === substr( $test_slug, -2 ) ) ? substr( $test_slug, 0, -1 ) : '';

	$body = '';

	if ( '' !== $args['notice'] ) {
		$body .= '<div class="usbm-notice usbm-notice--error">' . esc_html( $args['notice'] ) . '</div>';
	}

	if ( $existing ) {
		$existing_short = usbm_get_short_url( (int) $existing['id'] );

		$body .= '<div class="usbm-notice usbm-notice--warn">';
		$body .= '<strong>' . esc_html__( 'A short link for this page already exists.', 'techaddicted-bookmarklet-for-url-shortify' ) . '</strong>';
		$body .= '<div class="usbm-row"><input type="text" id="usbm-existing" class="usbm-short" readonly data-usbm-select value="' . esc_attr( $existing_short ) . '">';
		$body .= '<button type="button" data-usbm-copy="usbm-existing" data-usbm-copied="' . esc_attr__( 'Copied!', 'techaddicted-bookmarklet-for-url-shortify' ) . '">' . esc_html__( 'Copy', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button></div>';
		$body .= '</div>';
	}

	$body .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	$body .= '<input type="hidden" name="action" value="usbm_shorten">';
	$body .= wp_nonce_field( 'usbm_create', 'usbm_nonce', false, false );
	$body .= '<input type="hidden" name="k" value="' . esc_attr( $args['token'] ) . '">';

	$body .= '<div class="usbm-field"><label for="usbm-url">' . esc_html__( 'Page address', 'techaddicted-bookmarklet-for-url-shortify' ) . '</label>';
	$body .= '<input type="text" id="usbm-url" name="u" readonly value="' . esc_attr( $args['url'] ) . '"></div>';

	$body .= '<div class="usbm-field"><label for="usbm-title">' . esc_html__( 'Title', 'techaddicted-bookmarklet-for-url-shortify' ) . '</label>';
	$body .= '<input type="text" id="usbm-title" name="t" maxlength="' . esc_attr( (string) USBM_MAX_TITLE_LENGTH ) . '" value="' . esc_attr( $args['title'] ) . '"></div>';

	$body .= '<div class="usbm-field"><label for="usbm-slug">' . esc_html__( 'Custom slug (optional)', 'techaddicted-bookmarklet-for-url-shortify' ) . '</label>';
	$body .= '<div class="usbm-slug"><span>' . esc_html( $home . $prefix ) . '</span>';
	$body .= '<input type="text" id="usbm-slug" name="s" maxlength="' . esc_attr( (string) USBM_MAX_SLUG_LENGTH ) . '" autocomplete="off" placeholder="' . esc_attr__( 'generated automatically', 'techaddicted-bookmarklet-for-url-shortify' ) . '" value="' . esc_attr( $args['slug'] ) . '"></div></div>';

	$body .= '<div class="usbm-actions">';

	if ( $existing ) {
		// First submit button, so Enter picks the safe option (no new link).
		$body .= '<button type="submit" name="usbm_choice" value="reuse" class="usbm-primary">' . esc_html__( 'Use existing link', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button>';
		$body .= '<button type="submit" name="usbm_choice" value="new">' . esc_html__( 'Create a new one anyway', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button>';
	} else {
		$body .= '<button type="submit" name="usbm_choice" value="new" class="usbm-primary">' . esc_html__( 'Create short link', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button>';
	}

	$body .= usbm_close_button_html() . '</div>';
	$body .= '</form>';
	$body .= '<p id="usbm-close-hint" class="usbm-muted" hidden>' . esc_html__( 'Your browser did not let this window close itself. You can close it manually.', 'techaddicted-bookmarklet-for-url-shortify' ) . '</p>';

	usbm_output_document( __( 'Shorten URL', 'techaddicted-bookmarklet-for-url-shortify' ), $body );
}

/**
 * Result page: the short URL with Copy and Close buttons.
 *
 * @param string $short_url Short URL.
 * @param string $url       Target URL.
 * @param string $title     Link name.
 * @param bool   $reused    True when an existing link was reused.
 * @return void
 */
function usbm_view_result( $short_url, $url, $title, $reused = false ) {
	$body  = '<div class="usbm-notice">';
	$body .= $reused
		? esc_html__( 'Using the existing short link for this page.', 'techaddicted-bookmarklet-for-url-shortify' )
		: esc_html__( 'Your short link is ready.', 'techaddicted-bookmarklet-for-url-shortify' );
	$body .= '</div>';

	$body .= '<div class="usbm-field"><label for="usbm-short">' . esc_html__( 'Short URL', 'techaddicted-bookmarklet-for-url-shortify' ) . '</label>';
	$body .= '<input type="text" id="usbm-short" class="usbm-short" readonly data-usbm-select value="' . esc_attr( $short_url ) . '"></div>';

	$body .= '<p class="usbm-muted">' . esc_html( $title ) . '<br>' . esc_html( $url ) . '</p>';

	$body .= '<div class="usbm-actions">';
	$body .= '<button type="button" class="usbm-primary" data-usbm-copy="usbm-short" data-usbm-copied="' . esc_attr__( 'Copied!', 'techaddicted-bookmarklet-for-url-shortify' ) . '">' . esc_html__( 'Copy', 'techaddicted-bookmarklet-for-url-shortify' ) . '</button>';
	$body .= usbm_close_button_html();
	$body .= '</div>';
	$body .= '<p id="usbm-close-hint" class="usbm-muted" hidden>' . esc_html__( 'Your browser did not let this window close itself. You can close it manually.', 'techaddicted-bookmarklet-for-url-shortify' ) . '</p>';

	usbm_output_document( __( 'Short link', 'techaddicted-bookmarklet-for-url-shortify' ), $body );
}
