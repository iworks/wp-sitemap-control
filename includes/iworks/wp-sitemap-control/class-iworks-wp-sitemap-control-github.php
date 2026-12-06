<?php
/*

Copyright 2025-PLUGIN_TILL_YEAR Marcin Pietrzak (marcin@iworks.pl)

this program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License, version 2, as
published by the Free Software Foundation.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA

 */
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'iworks_wp_sitemap_control_github' ) ) {
	return;
}

/**
 * Class iworks_wp_sitemap_control_github
 *
 * @since 1.0.0
 */
class iworks_wp_sitemap_control_github {

	/**
	 * Repository name
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $repository = 'iworks/wp-sitemap-control';

	/**
	 * Plugin basename
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $basename = 'wp-sitemap-control';

	/**
	 * Plugin file name
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $plugin_file = 'wp-sitemap-control/wp-sitemap-control.php';

	/**
	 * GitHub response
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $github_response;

	/**
	 * Register hooks for the GitHub-based updater (github target only).
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		/**
		 * WordPress Hooks
		 */
		add_action( 'init', array( $this, 'action_init_load_plugin_textdomain' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_popup' ), 10, 3 );
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'modify_transient' ) );
		add_filter( 'upgrader_post_install', array( $this, 'install_update' ), 10, 3 );
	}

	/**
	 * Load the plugin textdomain.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function action_init_load_plugin_textdomain() {
		$dir = plugin_basename( dirname( __DIR__, 3 ) ) . '/languages';
		load_plugin_textdomain( 'wp-sitemap-control', false, $dir );
	}

	/**
	 * Get the latest release from the configured GitHub repository.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 * @return array Latest release data, or an empty array on failure.
	 */
	private function get_latest_repository_release(): array {
		// Create the request URI
		$request_uri = sprintf(
			'https://api.github.com/repos/%s/releases',
			$this->repository
		);
		// Get the response from the API
		$request = wp_safe_remote_get(
			$request_uri,
			array(
				'timeout' => 15,
			)
		);
		// If the API response has an error code, stop
		$response_codes = wp_remote_retrieve_response_code( $request );
		if ( $response_codes < 200 || $response_codes >= 300 ) {
			return array();
		}
		// Decode the response body
		$response = json_decode( wp_remote_retrieve_body( $request ), true );
		// If the response is an array, return the first item
		if ( is_array( $response ) && ! empty( $response[0] ) ) {
			$response = $response[0];
		}
		return $response;
	}

	/**
	 * Get repository release information, cached per request.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 * @return array Release data, or an empty array on failure.
	 */
	private function get_repository_info(): array {
		if ( ! empty( $this->github_response ) ) {
			return $this->github_response;
		}

		// Get the latest repo
		$response = $this->get_latest_repository_release();

		// Set the github_response property for later use
		$this->github_response = $response;

		// Return the response
		return $response;
	}

	/**
	 * Add release details to the plugins_api "View details" popup.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 * @param false|object|array $result Plugin info result.
	 * @param string             $action Requested action.
	 * @param object             $args   Request args (uses `slug`).
	 * @return false|object|array Plugin info for this plugin, else the passed result.
	 */
	public function plugin_popup( $result, $action, $args ) {
		if ( $action !== 'plugin_information' ) {
			return $result;
		}
		if ( $args->slug !== $this->basename ) {
			return $result;
		}
		$repo_info = $this->get_repository_info();
		if ( empty( $repo_info ) ) {
			return $result;
		}
		$details = get_plugin_data( dirname( __DIR__, 3 ) . '/wp-sitemap-control.php' );
		// Create array to hold the plugin data
		$plugin = array(
			'name'              => $details['Name'],
			'slug'              => $this->basename,
			'requires'          => $details['RequiresWP'],
			'requires_php'      => $details['RequiresPHP'],
			'version'           => $repo_info['tag_name'],
			'author'            => $details['AuthorName'],
			'author_profile'    => $details['AuthorURI'],
			'last_updated'      => $repo_info['published_at'],
			'homepage'          => $details['PluginURI'],
			'short_description' => $details['Description'],
			'sections'          => array(
				'Description' => $details['Description'],
				'Updates'     => $repo_info['body'],
			),
			'download_link'     => $repo_info['assets'][0]['browser_download_url'],
		);
		// Return the plugin data as an object
		return (object) $plugin;
	}

	/**
	 * Update the update-plugins transient with the latest GitHub release.
	 *
	 * Compares the release tag with the installed version and injects a
	 * new-update record when a newer release exists.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 *
	 * @param object $transient `update_plugins` transient.
	 * @return object Modified transient.
	 */
	public function modify_transient( object $transient ): object {
		// Stop if the transient does not have a checked property
		if ( ! isset( $transient->checked ) ) {
			return $transient;
		}

		// Check if WordPress has checked for updates
		$checked = $transient->checked;

		// Stop if WordPress has not checked for updates
		if ( empty( $checked ) ) {
			return $transient;
		}

		// If the basename is not in $checked, stop
		if ( ! array_key_exists( $this->plugin_file, $checked ) ) {
			return $transient;
		}

		// Get the repo information
		$repo_info = $this->get_repository_info();

		// Stop if the repository information is empty
		if ( empty( $repo_info ) ) {
			return $transient;
		}

		// Github version, trim v if exists
		$github_version = ltrim( $repo_info['tag_name'], 'v' );

		// Compare the module's version to the version on GitHub
		$out_of_date = version_compare(
			$github_version,
			$checked[ $this->plugin_file ],
			'gt'
		);

		// Stop if the module is not out of date
		if ( ! $out_of_date ) {
			return $transient;
		}

		// Add our module to the transient
		$transient->response[ $this->plugin_file ] = (object) array(
			'id'          => $repo_info['html_url'],
			'url'         => $repo_info['html_url'],
			'slug'        => current( explode( '/', $this->basename ) ),
			'package'     => $repo_info['zipball_url'],
			'new_version' => $repo_info['tag_name'],
		);

		return $transient;
	}

	/**
	 * Rename the unzipped update folder on `upgrader_post_install`.
	 *
	 * Only acts when the upgrade targets this plugin (checked via
	 * `hook_extra.plugin`); moves the unzipped source into the plugin
	 * directory using WP_Filesystem.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 * @param bool|\WP_Upgrader $response   Upgrade response.
	 * @param array             $hook_extra Upgrade metadata (`plugin` basename).
	 * @param array             $result     Install result (`destination_name`, ...).
	 * @return bool|array The passed result when untouched, else array with `destination`.
	 */
	public function install_update( $response, $hook_extra, $result ) {
		/**
		 * Only act on updates of this very plugin.
		 */
		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_file ) {
			return $result;
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( ! $wp_filesystem ) {
			return $result;
		}

		// Get the correct directory name
		$correct_directory_name = basename( dirname( __DIR__, 3 ) );

		// Get the path to the downloaded directory
		$downloaded_directory_path = untrailingslashit( $result['destination'] );

		// Get the path to the parent directory
		$parent_directory_path = dirname( $downloaded_directory_path );

		// Construct the correct path
		$correct_directory_path = $parent_directory_path . '/' . $correct_directory_name;

		// Nothing to do if the destination is already correct
		if ( untrailingslashit( $correct_directory_path ) === $downloaded_directory_path ) {
			return $result;
		}

		// Move and rename the downloaded directory
		$wp_filesystem->move( $downloaded_directory_path, $correct_directory_path );

		// Update the destination in the result
		$result['destination'] = $correct_directory_path;

		// If the plugin was active, reactivate it
		if ( is_plugin_active( $this->plugin_file ) ) {
			activate_plugin( $this->plugin_file );
		}

		// Return the result
		return $result;
	}
}
