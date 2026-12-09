<?php
/**
 * WP-CLI commands for Sitemap Control.
 *
 * Only loaded when WP-CLI is active; the commands wrap the plugin's
 * existing mechanisms (exclusion meta flags, cached lookup, options)
 * behind a `wp sitemap-control` command.
 *
 * The commands do not assume a logged-in user or capability context —
 * every argument is validated and allowlisted; no secrets are printed.
 *
 * @package wp-sitemap-control
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * `wp sitemap-control` commands.
 *
 * @package wp-sitemap-control
 */
class iworks_wp_sitemap_control_cli extends iworks_wp_sitemap_control_base {

	/**
	 * Register the WP-CLI command.
	 *
	 * Subcommands are registered explicitly: WP-CLI would otherwise
	 * expose every public method of the object (including inherited
	 * helpers) as callable subcommands.
	 *
	 * @since 1.4.0
	 */
	public function __construct() {
		parent::__construct();
		/**
		 * Register on init: WP-CLI runs the full WordPress load before
		 * dispatching, and registering earlier would load the text
		 * domain too early (the translated short descriptions trigger
		 * the _load_textdomain_just_in_time notice otherwise).
		 *
		 * @since 1.4.0
		 */
		add_action( 'init', array( $this, 'register_commands' ) );
	}

	/**
	 * Register the WP-CLI commands.
	 *
	 * Subcommands are registered explicitly: WP-CLI would otherwise
	 * expose every public method of the object (including inherited
	 * helpers) as callable subcommands. Registering the dotted
	 * subcommands auto-creates the `sitemap-control` parent command.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function register_commands() {
		/**
		 * Register the parent explicitly: auto-creating it via the dotted
		 * subcommands leaves its short description empty in `wp` and
		 * `wp help` listings. The parent must be an object so WP-CLI
		 * creates a CompositeCommand that can host the dotted
		 * subcommands below, but with NO public methods (WP-CLI would
		 * expose every public method as a callable subcommand) and no
		 * __invoke (an invokable becomes a leaf Subcommand, which
		 * "can't have subcommands"). A bare `wp sitemap-control` shows
		 * the help listing.
		 *
		 * @since 1.4.0
		 */
		WP_CLI::add_command(
			'sitemap-control',
			new class() {
			},
			array(
				'shortdesc' => __( 'Manage the sitemap (exclusions, cache, status).', 'wp-sitemap-control' ),
			)
		);
		WP_CLI::add_command(
			'sitemap-control status',
			array( $this, 'status' ),
			array(
				'shortdesc' => __( 'Show the current sitemap configuration and state.', 'wp-sitemap-control' ),
			)
		);
		WP_CLI::add_command(
			'sitemap-control flush-cache',
			array( $this, 'flush_cache' ),
			array(
				'shortdesc' => __( 'Flush the excluded-post-IDs cache.', 'wp-sitemap-control' ),
			)
		);
		WP_CLI::add_command(
			'sitemap-control exclude',
			array( $this, 'exclude' ),
			array(
				'shortdesc' => __( 'Exclude one or more entries from the sitemap.', 'wp-sitemap-control' ),
			)
		);
		WP_CLI::add_command(
			'sitemap-control include',
			array( $this, 'include' ),
			array(
				'shortdesc' => __( 'Include one or more entries in the sitemap again.', 'wp-sitemap-control' ),
			)
		);
	}

	/**
	 * Show the current sitemap configuration and state.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sitemap-control status
	 *
	 * @subcommand status
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function status() {
		$health = new iworks_wp_sitemap_control_health();
		$health->check_option_object();
		$rows = array();
		foreach ( $health->get_summary_fields() as $field ) {
			$rows[] = array(
				'key'   => $field['label'],
				'value' => $field['value'],
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'value' ) );
	}


	/**
	 * Flush the excluded-post-IDs cache.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sitemap-control flush-cache
	 *
	 * @subcommand flush-cache
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public function flush_cache() {
		global $sitemap_control;
		if ( ! $sitemap_control instanceof sitemap_control ) {
			WP_CLI::error( __( 'Sitemap Control is not active.', 'wp-sitemap-control' ) );
		}
		$sitemap_control->flush_excluded_post_ids_cache();
		WP_CLI::success( __( 'Excluded-post-IDs cache flushed.', 'wp-sitemap-control' ) );
	}

	/**
	 * Exclude one or more entries from the sitemap.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more post IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sitemap-control exclude 123
	 *     wp sitemap-control exclude 123 456 789
	 *
	 * @subcommand exclude
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Positional arguments: post IDs.
	 * @return void
	 */
	public function exclude( $args ) {
		$this->set_flags( $args, 'exclude' );
	}

	/**
	 * Include one or more entries in the sitemap again.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more post IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sitemap-control include 123
	 *     wp sitemap-control include 123 456 789
	 *
	 * @subcommand include
	 *
	 * @since 1.4.0
	 *
	 * @param array $args Positional arguments: post IDs.
	 * @return void
	 */
	public function include( $args ) {
		$this->set_flags( $args, 'include' );
	}

	/**
	 * Apply an include/exclude flag to validated post IDs.
	 *
	 * @since 1.4.0
	 *
	 * @param array  $args Positional arguments: post IDs.
	 * @param string $flag 'include' or 'exclude'.
	 * @return void
	 */
	private function set_flags( $args, $flag ) {
		global $sitemap_control;
		if ( ! $sitemap_control instanceof sitemap_control ) {
			WP_CLI::error( __( 'Sitemap Control is not active.', 'wp-sitemap-control' ) );
		}
		if ( empty( $args ) ) {
			WP_CLI::error( __( 'No post IDs given.', 'wp-sitemap-control' ) );
		}
		$updated = 0;
		$skipped = array();
		foreach ( $args as $id ) {
			$post_id = absint( $id );
			$post    = $post_id ? get_post( $post_id ) : null;
			if ( ! $post ) {
				$skipped[] = $id;
				continue;
			}
			if ( $sitemap_control->set_post_sitemap_flag( $post_id, $flag ) ) {
				$updated++;
			} else {
				$skipped[] = $id;
			}
		}
		$verb = 'exclude' === $flag ? __( 'Excluded', 'wp-sitemap-control' ) : __( 'Included', 'wp-sitemap-control' );
		WP_CLI::success(
			sprintf(
				/* translators: 1: verb, 2: number of updated entries. */
				_n( '%1$s %2$d entry.', '%1$s %2$d entries.', $updated, 'wp-sitemap-control' ),
				$verb,
				$updated
			)
		);
		if ( ! empty( $skipped ) ) {
			WP_CLI::warning(
				sprintf(
					/* translators: %s: comma-separated list of skipped IDs. */
					__( 'Skipped (not found): %s', 'wp-sitemap-control' ),
					implode( ', ', $skipped )
				)
			);
		}
	}
}
