<?php
/**
 * Tools > Bookmarklet tab and page.
 *
 * @package USBM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add the "Bookmarklet" tab to URL Shortify's Tools navigation.
 *
 * Hooked to the filter URL Shortify runs in ToolsController::get_tabs().
 * The page shows the secret token, so the tab is only offered to users who
 * could also use the bookmarklet.
 *
 * @param array $tabs Tab definitions keyed by slug.
 * @return array
 */
function usbm_add_tools_tab( $tabs ) {
	if ( ! is_array( $tabs ) || ! usbm_current_user_can_use() ) {
		return $tabs;
	}

	$tabs['bookmarklet'] = array(
		'title' => __( 'Bookmarklet', 'techaddicted-bookmarklet-for-url-shortify' ),
		'link'  => add_query_arg( array( 'tab' => 'bookmarklet' ), admin_url( 'admin.php?page=us_tools' ) ),
	);

	return $tabs;
}

/**
 * Give users who may create links, but cannot manage URL Shortify's settings,
 * a Tools screen that holds the Bookmarklet.
 *
 * URL Shortify only registers its Tools page for users with the
 * `manage_settings` permission, so a role that was merely allowed to create
 * links has no Tools menu at all. For those users the page below is registered
 * under the same slug (`us_tools`), showing only the Bookmarklet tab: none of
 * the real Tools (import, trim clicks, REST API) is exposed to them.
 *
 * Hooked to URL Shortify's `kc_us_add_admin_menus` action, which runs before it
 * decides about its own Tools page.
 *
 * @param array $permissions URL Shortify permissions of the current user.
 * @return void
 */
function usbm_add_tools_menu_for_creators( $permissions ) {
	if ( in_array( 'manage_settings', (array) $permissions, true ) || ! usbm_current_user_can_use() ) {
		return;
	}

	// Same labels as URL Shortify's own Tools menu, so its translations are reused.
	add_submenu_page(
		'url_shortify',
		__( 'Tools', 'url-shortify' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		__( 'Tools', 'url-shortify' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		'read',
		'us_tools',
		'usbm_render_tools_page'
	);
}

/**
 * The restricted Tools screen: a heading, one tab and the Bookmarklet page.
 *
 * @return void
 */
function usbm_render_tools_page() {
	if ( ! usbm_current_user_can_use() ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'techaddicted-bookmarklet-for-url-shortify' ), '', array( 'response' => 403 ) );
	}

	?>
	<div class="wrap">
		<h1><?php echo esc_html__( 'Tools', 'url-shortify' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></h1>
		<nav class="nav-tab-wrapper">
			<a class="nav-tab nav-tab-active" href="<?php echo esc_url( add_query_arg( array( 'tab' => 'bookmarklet' ), admin_url( 'admin.php?page=us_tools' ) ) ); ?>"><?php esc_html_e( 'Bookmarklet', 'techaddicted-bookmarklet-for-url-shortify' ); ?></a>
		</nav>
		<?php usbm_render_admin_page(); ?>
	</div>
	<?php
}

/**
 * Print the Bookmarklet page.
 *
 * Hooked to the action URL Shortify fires from its Tools template.
 *
 * @return void
 */
function usbm_render_admin_page() {
	if ( ! usbm_current_user_can_use() ) {
		printf(
			'<div class="usbm-admin" style="padding:16px 24px;"><p>%s</p></div>',
			esc_html__( 'You do not have permission to view this page.', 'techaddicted-bookmarklet-for-url-shortify' )
		);
		return;
	}

	if ( '' === usbm_get_secret() ) {
		printf(
			'<div class="usbm-admin" style="padding:16px 24px;"><div class="notice notice-error inline"><p>%s</p></div></div>',
			esc_html__( 'URL Shortify has not created its bookmarklet token on this site yet, so the bookmarklet cannot be built.', 'techaddicted-bookmarklet-for-url-shortify' )
		);
		return;
	}

	$href = usbm_get_bookmarklet_href();
	$raw  = usbm_get_bookmarklet_raw();
	?>
	<div class="bg-white shadow-md meta-box-sortables">
		<div class="usbm-admin" style="padding:16px 24px 28px;max-width:760px;">
			<p>
				<?php esc_html_e( 'A bookmarklet is a browser bookmark that runs a tiny script. Click it on any web page and a small window opens where you can create a short link for that page without visiting this dashboard.', 'techaddicted-bookmarklet-for-url-shortify' ); ?>
			</p>

			<h3 class="block pt-1 mb-2 pr-4 text-sm font-medium text-gray-600"><?php esc_html_e( 'Install it', 'techaddicted-bookmarklet-for-url-shortify' ); ?></h3>
			<p><?php esc_html_e( 'Drag this button to your browser\'s bookmarks bar:', 'techaddicted-bookmarklet-for-url-shortify' ); ?></p>
			<p>
				<a class="button button-primary button-hero" draggable="true" href="<?php echo esc_attr( $href ); ?>"><?php esc_html_e( 'Shorten URL', 'techaddicted-bookmarklet-for-url-shortify' ); ?></a>
			</p>
			<p class="description">
				<?php esc_html_e( 'Drag it instead of clicking it. Clicking it here would only shorten this admin page.', 'techaddicted-bookmarklet-for-url-shortify' ); ?>
			</p>

			<h3 class="block pt-1 mb-2 pr-4 text-sm font-medium text-gray-600"><?php esc_html_e( 'Or add it by hand', 'techaddicted-bookmarklet-for-url-shortify' ); ?></h3>
			<p><?php esc_html_e( 'Create a new bookmark, then paste this code as its address (URL):', 'techaddicted-bookmarklet-for-url-shortify' ); ?></p>
			<p>
				<label class="screen-reader-text" for="usbm-bookmarklet-code"><?php esc_html_e( 'Bookmarklet code', 'techaddicted-bookmarklet-for-url-shortify' ); ?></label>
				<textarea id="usbm-bookmarklet-code" class="large-text code" rows="5" readonly onfocus="this.select();"><?php echo esc_textarea( $raw ); ?></textarea>
			</p>
			<p>
				<button type="button" class="button" data-usbm-copy="usbm-bookmarklet-code" data-usbm-copied="<?php echo esc_attr__( 'Copied!', 'techaddicted-bookmarklet-for-url-shortify' ); ?>"><?php esc_html_e( 'Copy code', 'techaddicted-bookmarklet-for-url-shortify' ); ?></button>
			</p>

			<h3 class="block pt-1 mb-2 pr-4 text-sm font-medium text-gray-600"><?php esc_html_e( 'Good to know', 'techaddicted-bookmarklet-for-url-shortify' ); ?></h3>
			<ul style="list-style:disc;margin-left:20px;">
				<li>
					<?php
					printf(
						/* translators: %s: capability name, e.g. manage_options. */
						esc_html__( 'You must be logged in to this WordPress site in the same browser, with an account that is allowed to create links in URL Shortify (or has the "%s" capability). Otherwise you are sent to the login page and nothing is created.', 'techaddicted-bookmarklet-for-url-shortify' ),
						esc_html( usbm_get_required_capability() )
					);
					?>
				</li>
				<li><?php esc_html_e( 'Before a link is created you get a confirmation window where you can edit the title and choose a custom slug. If a link for that page already exists, you can reuse it.', 'techaddicted-bookmarklet-for-url-shortify' ); ?></li>
				<li><?php esc_html_e( 'The bookmarklet contains a private token. Do not share it. It is the token URL Shortify created on this site, so it changes if that token is regenerated; install the bookmarklet again if it stops working.', 'techaddicted-bookmarklet-for-url-shortify' ); ?></li>
				<li><?php esc_html_e( 'A few websites block bookmarklets with a Content Security Policy. On those pages the bookmarklet does nothing.', 'techaddicted-bookmarklet-for-url-shortify' ); ?></li>
			</ul>
		</div>
	</div>
	<?php
	wp_print_inline_script_tag( usbm_get_ui_script(), array( 'id' => 'usbm-ui' ) );
}
