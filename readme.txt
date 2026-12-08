=== Techaddicted Bookmarklet for URL Shortify ===
Contributors: techaddicted
Tags: url shortener, short links, bookmarklet, url shortify
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Requires Plugins: url-shortify
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds a "Shorten URL" bookmarklet to the free version of URL Shortify.

== Description ==

Add-on for the URL Shortify plugin to add Bookmarklet functionality.

Drag the bookmarklet to your browser's bookmarks bar. On any web page, click it: a small window opens with the page address and title already filled in. Edit the title, optionally choose a custom slug, and press "Create short link". The short URL is shown with a Copy button.

* Nothing is created by just opening the window. Links are only created after you confirm, using a form protected by a WordPress nonce.
* If a link for that exact address already exists, you can reuse it instead of creating another.
* Only http and https addresses are accepted.
* You must be logged in to the site, with an account that has the `manage_options` capability, or one that URL Shortify allows to create links (for example a role granted "Allow creating links" by Role Rules for URL Shortify). Change the capability with the `usbm_required_capability` filter, or decide per user with the `usbm_current_user_can_use` filter.
* Accounts that may create links but cannot use URL Shortify's real Tools screens get a Tools menu that only contains the Bookmarklet tab. Import, trim clicks and the other tools stay hidden.
* Links created with the bookmarklet go through URL Shortify's normal creation path, so the add-on "Role Rules for URL Shortify" (prefix, groups, expiry) applies to them.
* If URL Shortify PRO is active, this add-on does nothing, so the two never conflict.

This is an independent add-on. It is not made by, or affiliated with, the authors of URL Shortify. It was written from scratch against the public behaviour of the public URL Shortify plugin.

= Change the required capability =

    add_filter( 'usbm_required_capability', function () {
        return 'edit_posts';
    } );

== Installation ==

1. Install and activate URL Shortify from the WordPress plugin directory.
2. Upload the `techaddicted-bookmarklet-for-url-shortify` folder to `/wp-content/plugins/`, or install the zip through Plugins > Add New > Upload Plugin.
3. Activate "Bookmarklet for URL Shortify".
4. Go to URL Shortify > Tools > Bookmarklet.
5. Drag the "Shorten URL" button to your bookmarks bar.

== Frequently Asked Questions ==

= The tab does not appear =

Make sure URL Shortify is active and that you are not running URL Shortify PRO (it has its own bookmarklet, and this add-on then steps aside).

= Clicking the bookmarklet does nothing =

Some websites block bookmarklets with a Content Security Policy. Also check that your browser allows pop-up windows for the bookmarklet, and that you are logged in to your WordPress site in the same browser.

= I get "This bookmarklet is not valid for this site" =

The bookmarklet carries the token URL Shortify created. If that token changed, install the bookmarklet again from Tools > Bookmarklet.

= Does it use internal URL Shortify code? =

Yes. See the next section.

== Compatibility notice ==

This add-on relies on internal hooks, classes and an option of URL Shortify that are not a documented public API and may change in any URL Shortify release:

* Filter `kc_us_filter_tools_links`, action `kc_us_render_bookmarklet_page` and action `kc_us_add_admin_menus` (Tools screen and menu).
* `US()->access->can( 'create_links' )` (permission check).
* `\KaizenCoders\URL_Shortify\Admin\DB\Links` (`create_link()`, `get_by()`, `get_by_id()`, `get_by_slug()`, `slug_exists()`, `delete()`), normally reached through `US()->db->links`.
* `\KaizenCoders\URL_Shortify\Helper::get_short_link_by_id()` and `Helper::get_slug_with_prefix()`.
* `US()` and `US()->is_pro()`.
* The option `kc_us_bookmarklet_secret`.

If URL Shortify changes any of these, the add-on may stop working until it is updated. It checks for the main classes on start-up and shows a notice if they are missing.

== Changelog ==

= 1.0.0 =
* First release.
