<?php
/**
 * Plugin Name:       Techaddicted Bookmarklet for URL Shortify
 * Description:       Adds a "Shorten URL" browser bookmarklet to the free version of URL Shortify.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  url-shortify
 * Author:            Techaddicted
 * Author URI:        https://profiles.wordpress.org/techaddicted/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       techaddicted-bookmarklet-for-url-shortify
 * Domain Path:       /languages
 *
 * @package USBM
 */

defined( 'ABSPATH' ) || exit;

define( 'USBM_VERSION', '1.0.0' );
define( 'USBM_FILE', __FILE__ );
define( 'USBM_DIR', plugin_dir_path( __FILE__ ) );

add_action( 'plugins_loaded', 'usbm_bootstrap', 20 );

/**
 * Check the dependencies and, only when they are met, register every hook.
 *
 * Runs after URL Shortify's own plugins_loaded callback (priority 10).
 *
 * @return void
 */
function usbm_bootstrap() {
	if ( ! usbm_url_shortify_is_loaded() ) {
		add_action( 'admin_notices', 'usbm_missing_dependency_notice' );
		return;
	}

	// URL Shortify PRO ships its own bookmarklet. Step aside so the two do not conflict.
	if ( usbm_url_shortify_is_pro() ) {
		return;
	}

	require_once USBM_DIR . 'includes/functions.php';
	require_once USBM_DIR . 'includes/views.php';
	require_once USBM_DIR . 'includes/admin-page.php';
	require_once USBM_DIR . 'includes/handler.php';

	// Tools > Bookmarklet tab and page.
	add_filter( 'kc_us_filter_tools_links', 'usbm_add_tools_tab' );
	add_action( 'kc_us_render_bookmarklet_page', 'usbm_render_admin_page' );

	// Users who may create links but have no Tools menu of their own get a Bookmarklet-only one.
	add_action( 'kc_us_add_admin_menus', 'usbm_add_tools_menu_for_creators' );

	// Popup endpoint. Deliberately no admin_post_nopriv_ hook: logged-out visitors
	// are sent to the login page from admin_init instead (see handler.php).
	add_action( 'admin_init', 'usbm_redirect_logged_out_visitors', 1 );
	add_action( 'admin_post_usbm_shorten', 'usbm_handle_request' );
}

/**
 * Is the free URL Shortify plugin loaded, with the classes and methods we call?
 *
 * @return bool
 */
function usbm_url_shortify_is_loaded() {
	if ( ! function_exists( 'US' ) ) {
		return false;
	}

	if ( ! class_exists( '\KaizenCoders\URL_Shortify\Helper' ) || ! class_exists( '\KaizenCoders\URL_Shortify\Admin\DB\Links' ) ) {
		return false;
	}

	return method_exists( '\KaizenCoders\URL_Shortify\Admin\DB\Links', 'create_link' )
		&& method_exists( '\KaizenCoders\URL_Shortify\Helper', 'get_short_link_by_id' );
}

/**
 * Is URL Shortify PRO active?
 *
 * @return bool
 */
function usbm_url_shortify_is_pro() {
	$plugin = US();

	return is_object( $plugin ) && method_exists( $plugin, 'is_pro' ) && $plugin->is_pro();
}

/**
 * Admin notice shown when URL Shortify is not active.
 *
 * @return void
 */
function usbm_missing_dependency_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'Bookmarklet for URL Shortify needs the URL Shortify plugin to be installed and active. The bookmarklet is disabled until then.', 'techaddicted-bookmarklet-for-url-shortify' )
	);
}
