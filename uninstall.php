<?php
/**
 * Uninstall cleanup for Sitemap Control.
 *
 * Deletes the plugin's options and per-entry meta when the plugin is
 * uninstalled. Data is never deleted on mere deactivation.
 *
 * @package wp-sitemap-control
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Collect and delete everything the plugin stored.
 */
function wp_sitemap_control_uninstall_delete_data() {
	$prefix       = 'wpsmc_';
	$option_names = array();

	/**
	 * Collect every option name defined by the plugin.
	 */
	if ( is_readable( __DIR__ . '/etc/options.php' ) ) {
		require_once __DIR__ . '/etc/options.php';
		$options = sitemap_control_options();
		foreach ( $options as $group ) {
			if ( empty( $group['options'] ) || ! is_array( $group['options'] ) ) {
				continue;
			}
			foreach ( $group['options'] as $option ) {
				if ( isset( $option['name'] ) && '' !== $option['name'] ) {
					$option_names[] = $option['name'];
				}
			}
		}
	}

	/**
	 * Delete plugin options (including the options-library internals).
	 */
	$option_names = array_merge(
		$option_names,
		array( 'last_used_tab', 'cache_stamp', 'version', 'flush_rules' )
	);
	foreach ( array_unique( $option_names ) as $name ) {
		delete_option( $prefix . $name );
	}

	/**
	 * Delete the per-post include/exclude meta (meta key: _wpsmc_include).
	 */
	delete_post_meta_by_key( $prefix . 'include' );

	/**
	 * Delete the per-term exclusion meta.
	 */
	delete_metadata( 'term', 0, 'exclude_from_sitemap', '', true );

	/**
	 * Delete the excluded-post-IDs cache.
	 */
	delete_transient( 'wpsmc_excluded_post_ids' );
	delete_transient( 'wpsmc_indexnow_queue' );
	delete_transient( 'wpsmc_indexnow_lock' );
	wp_clear_scheduled_hook( 'wpsmc_indexnow_submit' );
}

wp_sitemap_control_uninstall_delete_data();
