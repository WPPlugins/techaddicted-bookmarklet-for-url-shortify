<?php
/**
 * Uninstall routine.
 *
 * Intentionally removes nothing. This add-on stores no data of its own: the
 * bookmarklet token belongs to URL Shortify, and the links created with the
 * bookmarklet are ordinary URL Shortify links that should survive removal.
 *
 * @package USBM
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
