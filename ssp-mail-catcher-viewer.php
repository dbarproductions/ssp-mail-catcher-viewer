<?php
/**
 * Plugin Name: SSP Mail Catcher & Viewer
 * Plugin URI:  https://stephensherrardplugins.com
 * Description: Intercepts WordPress emails and stores them in an in-browser inbox. Perfect for development, staging, or demo sites — no real emails are sent while catching is enabled.
 * Version:     1.0.0
 * Author:      Stephen Sherrard
 * Author URI:  https://stephensherrardplugins.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ssp-mail-catcher-viewer
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WMC_VERSION',    '1.0.0' );
define( 'WMC_PLUGIN_FILE', __FILE__ );
define( 'WMC_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'WMC_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );
define( 'WMC_TABLE_SUFFIX', 'wmc_emails' ); // without prefix

require_once WMC_PLUGIN_DIR . 'includes/class-wmc-db.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-catcher.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-ajax.php';
require_once WMC_PLUGIN_DIR . 'includes/class-wmc-ui.php';

// ---------------------------------------------------------------------------
// Public helper functions
// ---------------------------------------------------------------------------

/**
 * Check whether email catching is enabled on the current (or specified) site.
 *
 * @param int|null $blog_id Optional. Defaults to the current site.
 * @return bool
 */
function wmc_is_enabled( $blog_id = null ) {
	if ( null !== $blog_id && is_multisite() ) {
		return (bool) get_blog_option( $blog_id, 'wmc_enabled', false );
	}
	return (bool) get_option( 'wmc_enabled', false );
}

/**
 * Return the number of unread captured emails on the current site.
 *
 * @return int
 */
function wmc_get_unread_count() {
	return WMC_DB::get_unread_count();
}

/**
 * Store a captured wp_mail() argument array.
 *
 * @param array $args Keys: to, subject, message, headers, attachments.
 * @return int|false Inserted row ID or false on failure.
 */
function wmc_store_email( $args ) {
	return WMC_DB::insert_email( $args );
}

// ---------------------------------------------------------------------------
// Activation / deactivation
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, 'wmc_on_activation' );
/**
 * On activation create the DB table for this site (or all sites when
 * network-activated).
 *
 * @param bool $network_wide
 */
function wmc_on_activation( $network_wide ) {
	if ( is_multisite() && $network_wide ) {
		$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
		foreach ( $site_ids as $blog_id ) {
			switch_to_blog( $blog_id );
			WMC_DB::create_table();
			restore_current_blog();
		}
	} else {
		WMC_DB::create_table();
	}
}

register_deactivation_hook( __FILE__, '__return_null' );
// Table and captured emails are intentionally preserved on deactivation.

// ---------------------------------------------------------------------------
// Create table for newly added blogs (multisite)
// ---------------------------------------------------------------------------

add_action( 'wp_initialize_site', 'wmc_on_new_blog', 100, 1 );
/**
 * When a new site is created in a multisite network, create the table for it
 * (only if this plugin is network-activated).
 *
 * @param WP_Site $new_site
 */
function wmc_on_new_blog( $new_site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if ( is_plugin_active_for_network( plugin_basename( WMC_PLUGIN_FILE ) ) ) {
		switch_to_blog( $new_site->id );
		WMC_DB::create_table();
		restore_current_blog();
	}
}

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------

add_action( 'plugins_loaded', 'wmc_init' );
function wmc_init() {
	WMC_Catcher::init();
	WMC_Ajax::init();
	WMC_UI::init();
}
