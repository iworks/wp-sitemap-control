<?php
/**
 * Sitemap Control
 *
 * @package           PLUGIN_NAME
 * @author            AUTHOR_NAME
 * @copyright         2020-PLUGIN_TILL_YEAR Marcin Pietrzak
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Sitemap Control
 * Plugin URI:        PLUGIN_URI
 * Description:       PLUGIN_DESCRIPTION
 * Version:           PLUGIN_VERSION
 * Requires at least: PLUGIN_REQUIRES_WORDPRESS
 * Requires PHP:      PLUGIN_REQUIRES_PHP
 * Author:            AUTHOR_NAME
 * Author URI:        AUTHOR_URI
 * Text Domain:       wp-sitemap-control
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * static options
 */
define( 'WPSMC_VERSION', 'PLUGIN_VERSION' );
define( 'WPSMC_PREFIX', 'wpsmc_' );

$wpsmc_base     = dirname( __FILE__ );
$wpsmc_includes = $wpsmc_base . '/includes';

/**
 * require: Iworkssitemap Class
 */
if ( ! class_exists( 'sitemap_control' ) ) {
	require_once $wpsmc_includes . '/iworks/class-wp-sitemap-control.php';
}
/**
 * configuration
 */
require_once $wpsmc_base . '/etc/options.php';
/**
 * require: IworksOptions Class
 */
if ( ! class_exists( 'iworks_options' ) ) {
	require_once $wpsmc_includes . '/iworks/options/options.php';
}

/**
 * load options
 */

global $sitemap_control_options;
$sitemap_control_options = null;

	/**
	 * Get (and lazily create) the shared options object.
	 *
	 * @since 1.0.0
	 *
	 * @return iworks_options Configured options object.
	 */
function sitemap_control_get_options_object() {
	global $sitemap_control_options;
	if ( is_object( $sitemap_control_options ) ) {
		return $sitemap_control_options;
	}
	$sitemap_control_options = new iworks_options();
	$sitemap_control_options->set_option_function_name( 'sitemap_control_options' );
	$sitemap_control_options->set_option_prefix( WPSMC_PREFIX );
	if ( method_exists( $sitemap_control_options, 'set_plugin' ) ) {
		$sitemap_control_options->set_plugin( basename( __FILE__ ) );
	}
	return $sitemap_control_options;
}

/**
 * Initialize the options library (registers settings-page hooks).
 *
 * @since 1.0.0
 * @return void
 */
function sitemap_control_options_init() {
	global $sitemap_control_options;
	$sitemap_control_options->options_init();
}

/**
 * Plugin activation: register default options and instantiate the plugin.
 *
 * @since 1.0.0
 * @return void
 */
function sitemap_control_activate() {
	$sitemap_control_options = new iworks_options();
	$sitemap_control_options->set_option_function_name( 'sitemap_control_options' );
	$sitemap_control_options->set_option_prefix( WPSMC_PREFIX );
	$sitemap_control_options->activate();
	/**
	 * install tables
	 */
	$sitemap_control = new sitemap_control;
}

/**
 * Plugin deactivation: flush rewrite rules only.
 *
 * Data deletion happens in uninstall.php only (never on deactivation),
 * so users can deactivate the plugin without losing their configuration.
 *
 * @since 1.0.0
 * @return void
 */
function sitemap_control_deactivate() {
	global $wp_rewrite;
	if ( isset( $wp_rewrite ) ) {
		$wp_rewrite->flush_rules();
	}
}

global $sitemap_control;
$sitemap_control = new sitemap_control();

/**
 * install & uninstall
 */
register_activation_hook( __FILE__, 'sitemap_control_activate' );
register_deactivation_hook( __FILE__, 'sitemap_control_deactivate' );

