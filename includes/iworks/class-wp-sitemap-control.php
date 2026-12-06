<?php
/*
Copyright 2020-PLUGIN_TILL_YEAR Marcin Pietrzak (marcin@iworks.pl)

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

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( class_exists( 'sitemap_control' ) ) {
	return;
}

require_once __DIR__ . '/class-wp-sitemap-control-base.php';

/**
 * Main plugin class: filters the WordPress built-in sitemap (wp-sitemap.xml)
 * according to the plugin settings and per-entry meta values.
 *
 * @package wp-sitemap-control
 */
class sitemap_control extends iworks_wp_sitemap_control_base {

	/**
	 * Capability required to access the plugin settings page.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $capability;

	/**
	 * Option class object (iworks_options).
	 *
	 * @since 1.0.2
	 * @var iworks_options
	 */
	protected $options;

	/**
	 * Nonce name used on entry edit forms.
	 *
	 * @since 1.0.2
	 * @var string
	 */
	private $nonce_name = 'iworks_wp_sitemap_control_nonce';

	/**
	 * Meta name for sitemap.xml include/exclude.
	 *
	 * @since 1.0.2
	 * @var string
	 */
	private $meta_name;

	/**
	 * Transient key holding the cached excluded-post-IDs map
	 * (post type => IDs), so sitemap requests skip the lookup query.
	 *
	 * @since 1.2.4
	 * @var string
	 */
	private $cache_key = 'wpsmc_excluded_post_ids';

	/**
	 * Register hooks and load modular classes.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();
		$this->base       = dirname( __DIR__, 1 );
		$this->dir        = basename( dirname( $this->base ) );
		$this->version    = 'PLUGIN_VERSION';
		$this->capability = apply_filters( 'sitemap_control_capability', 'manage_options' );
		/**
		 * WordPress hooks
		 */
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'init', array( $this, 'action_init_setup' ) );
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'init', array( $this, 'action_init_register_iworks_rate' ), PHP_INT_MAX );
		add_action( 'load-settings_page_wpsmc_index', array( $this, 'admin_enqueue' ) );
		add_action( 'save_post', array( $this, 'save_data' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_wp_sitemaps_posts_query_args' ), 10, 2 );
		/**
		 * Invalidate the excluded-posts cache on any post/meta change.
		 *
		 * @since 1.2.4
		 */
		add_action( 'save_post', array( $this, 'flush_excluded_post_ids_cache' ), 1 );
		add_action( 'deleted_post', array( $this, 'flush_excluded_post_ids_cache' ) );
		add_action( 'added_post_meta', array( $this, 'flush_excluded_post_ids_cache' ) );
		add_action( 'updated_post_meta', array( $this, 'flush_excluded_post_ids_cache' ) );
		add_action( 'deleted_post_meta', array( $this, 'flush_excluded_post_ids_cache' ) );
		/**
		 * hooks
		 */
		add_filter( 'wp_sitemaps_post_types', array( $this, 'post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'taxonomies' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'attachments' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_entry', array( $this, 'add_last_mod' ), 10, 2 );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'provider' ), 10, 2 );
		add_filter( 'iworks/wp-sitemap-control/options', array( $this, 'filter_options' ) );
		/**
		 * add head link
		 */
		add_action( 'wp_head', array( $this, 'wp_head_add_sitemap' ) );
		/**
		 * iWorks Rate integration
		 * change logo for rate
		 */
		add_filter( 'iworks_rate_notice_logo_style', array( $this, 'filter_plugin_logo' ), 10, 2 );
		/**
		 * load github class
		 *
		 * @since 1.0.8
		 */
		$classes = array(
			'github',
			'taxonomies',
		);
		foreach ( $classes as $class ) {
			$filename = __DIR__ . '/wp-sitemap-control/class-iworks-wp-sitemap-control-' . $class . '.php';
			if ( is_file( $filename ) ) {
				include_once $filename;
				$class_name = 'iworks_wp_sitemap_control_' . $class;
				new $class_name();
			}
		}
	}

	/**
	 * Init options setup and compute the meta name.
	 *
	 * Has to run on `init`, after translations are loaded.
	 *
	 * @since 1.2.1
	 * @return void
	 */
	public function action_init_setup() {
		$this->check_option_object();
		$this->meta_name = $this->get_meta_name( $this->options->get_option_name( 'include' ) );
	}

	/**
	 * Add a sitemap link tag to the HTML head.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function wp_head_add_sitemap() {
		printf(
			'<link rel="sitemap" type="application/xml" title="%s" href="%s" />%s',
			esc_attr_x( 'Sitemap', 'sitemap tag title in html head', 'wp-sitemap-control' ),
			esc_url( wp_make_link_relative( site_url( '/wp-sitemap.xml' ) ) ),
			PHP_EOL
		);
	}

	/**
	 * Include attachments (media) in the posts sitemap.
	 *
	 * Changes the query to use the `inherit` post status so attachment
	 * entries appear in the sitemap.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $args      Query args for the sitemap posts query.
	 * @param string $post_type Post type being queried.
	 * @return array Modified query args.
	 */
	public function attachments( $args, $post_type ) {
		if ( 'attachment' !== $post_type ) {
			return $args;
		}
		$args['post_status'] = array( 'inherit' );
		return $args;
	}

	/**
	 * Add or remove post types from the sitemap according to settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array $elements Post types currently present in the sitemap (WP_Post_Type[]).
	 * @return array Filtered post types.
	 */
	public function post_types( $elements ) {
		$this->check_option_object();
		foreach ( $this->options->get_all_options() as $name => $value ) {
			if ( preg_match( '/^post_type_(.+)$/', $name, $matches ) ) {
				$slug = $matches[1];
				if ( $value ) {
					if ( ! isset( $elements[ $slug ] ) ) {
						$elements[ $slug ] = get_post_type_object( $slug );
					}
				} else {
					unset( $elements[ $slug ] );
				}
			}
		}
		return $elements;
	}

	/**
	 * Add or remove taxonomies from the sitemap according to settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array $elements Taxonomies currently present in the sitemap (WP_Taxonomy[]).
	 * @return array Filtered taxonomies.
	 */
	public function taxonomies( $elements ) {
		$this->check_option_object();
		foreach ( $this->options->get_all_options() as $name => $value ) {
			if ( preg_match( '/^taxonomy_(.+)$/', $name, $matches ) ) {
				$slug = $matches[1];
				if ( $value ) {
					if ( ! isset( $elements[ $slug ] ) ) {
						$elements[ $slug ] = get_taxonomy( $slug );
					}
				} else {
					unset( $elements[ $slug ] );
				}
			}
		}
		return $elements;
	}

	/**
	 * Init the settings page and register admin hooks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function admin_init() {
		sitemap_control_options_init();
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Register and enqueue admin assets (styles, select2, datepicker,
	 * admin scripts) on the plugin settings page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		$screen = get_current_screen();
		/**
		 * off on not sitemap pages
		 */
		$re = sprintf( '/%s_/', __CLASS__ );
		if ( ! preg_match( $re, $screen->id ) ) {
			return;
		}
		/**
		 * datepicker
		 */
		$file = 'assets/externals/datepicker/css/jquery-ui-datepicker.css';
		$file = plugins_url( $file, $this->base );
		wp_register_style( 'jquery-ui-datepicker', $file, false, '1.12.1' );
		/**
		 * select2
		 */
		$file = 'assets/externals/select2/css/select2.min.css';
		$file = plugins_url( $file, $this->base );
		wp_register_style( 'select2', $file, false, '4.0.3' );
		/**
		 * Admin styles
		 */
		$file    = sprintf( '/assets/styles/sitemap-admin%s.css', $this->dev );
		$version = $this->get_version( $file );
		$file    = plugins_url( $file, $this->base );
		wp_register_style( 'admin-sitemap', $file, array( 'jquery-ui-datepicker', 'select2' ), $version );
		wp_enqueue_style( 'admin-sitemap' );
		/**
		 * select2
		 */
		wp_register_script( 'select2', plugins_url( 'assets/externals/select2/js/select2.full.min.js', $this->base ), array(), '4.0.3', true );
		/**
		 * Admin scripts
		 */
		$files = array(
			'sitemap-admin' => sprintf( 'assets/scripts/admin/sitemap%s.js', $this->dev ),
		);
		if ( '' == $this->dev ) {
			$files = array(
				'sitemap-admin-select2'    => 'assets/scripts/admin/src/select2.js',
				'sitemap-admin-boat'       => 'assets/scripts/admin/src/boat.js',
				'sitemap-admin-datepicker' => 'assets/scripts/admin/src/datepicker.js',
				'sitemap-admin-person'     => 'assets/scripts/admin/src/person.js',
				'sitemap-admin-result'     => 'assets/scripts/admin/src/result.js',
				'sitemap-admin'            => 'assets/scripts/admin/src/sitemap.js',
			);
		}
		$deps = array(
			'jquery-ui-datepicker',
			'select2',
		);
		foreach ( $files as $handle => $file ) {
			wp_register_script(
				$handle,
				plugins_url( $file, $this->base ),
				$deps,
				$this->get_version(),
				true
			);
			wp_enqueue_script( $handle );
		}
		/**
		 * JavaScript messages
		 *
		 * @since 1.0.0
		 */
		$data = array(
			'messages' => array(),
			'nonces'   => array(),
			'user_id'  => get_current_user_id(),
		);
		wp_localize_script(
			'sitemap-admin',
			__CLASS__,
			apply_filters( 'wp_localize_script_sitemap_admin', $data )
		);
	}

	/**
	 * Add a Settings link to the plugin row on the Plugins screen.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $links Plugin action links.
	 * @param string $file  Plugin basename for the current row.
	 * @return array Filtered action links.
	 */
	public function plugin_row_meta( $links, $file ) {
		if ( $this->dir . '/wp-sitemap-control.php' == $file ) {
			if ( ! is_multisite() && current_user_can( $this->capability ) ) {
				$url     = add_query_arg(
					'page',
					'wpsmc_index',
					admin_url( 'options-general.php' )
				);
				$links[] = sprintf(
					'<a href="%s">' . __( 'Settings', 'wp-sitemap-control' ) . '</a>',
					esc_url( $url )
				);
			}
			$links[] = '<a href="http://iworks.pl/donate/wp-sitemap-control.php">' . __( 'Donate', 'wp-sitemap-control' ) . '</a>';

		}
		return $links;
	}

	/**
	 * Plugin logo for rate messages
	 *
	 * @since 1.0.1
	 *
	 * @param string       $logo   Logo, can be empty.
	 * @param object|array $plugin Plugin basic data.
	 * @return string Logo URL for this plugin, or the passed value.
	 */
	public function filter_plugin_logo( $logo, $plugin ) {
		if ( is_object( $plugin ) ) {
			$plugin = (array) $plugin;
		}
		if ( 'wp-sitemap-control' === $plugin['slug'] ) {
			return plugin_dir_url( dirname( __DIR__, 1 ) ) . '/assets/images/logo.svg';
		}
		return $logo;
	}

	/**
	 * Add the post last-modified date to a sitemap entry.
	 *
	 * @since 1.0.0
	 *
	 * @param array   $entry Sitemap entry.
	 * @param WP_Post $post  Post the entry refers to.
	 * @return array Entry with `lastmod` added when the option is enabled.
	 */
	public function add_last_mod( $entry, $post ) {
		$this->check_option_object();
		if ( $this->options->get_option( 'lastmod' ) ) {
			$entry['lastmod'] = gmdate( 'Y-m-d', strtotime( $post->post_modified_gmt ) );
		}
		return $entry;
	}

	/**
	 * Remove the users (authors) sitemap provider when the option is off.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Sitemaps_Provider|string $provider Provider being added.
	 * @param string                      $name     Provider name.
	 * @return WP_Sitemaps_Provider|string|false False to remove the provider.
	 */
	public function provider( $provider, $name ) {
		$this->check_option_object();
		/**
		 * remove users (authors)
		 */
		if (
			'users' === $name
			&& ! $this->options->get_option( 'users' )
		) {
			return false;
		}
		return $provider;
	}

	/**
	 * Register the settings-page script.
	 *
	 * @since 1.0.3
	 * @return void
	 */
	public function register() {
		/**
		 * Admin scripts
		 */
		$files = array(
			'wp-sitemap-control-admin' => array(
				'src'  => sprintf( '/admin/wp-sitemap-control%s.js', $this->dev ),
				'deps' => array( 'jquery' ),
			),
		);
		foreach ( $files as $handle => $data ) {
			$file = sprintf( 'assets/scripts%s', $data['src'] );
			wp_register_script(
				$handle,
				plugins_url( $file, $this->base ),
				$data['deps'],
				$this->get_version(),
				true
			);
		}
	}

	/**
	 * Enqueue the settings-page script.
	 *
	 * @since 1.0.3
	 * @return void
	 */
	public function admin_enqueue() {
		wp_enqueue_script( 'wp-sitemap-control-admin' );
	}

	/**
	 * Register the entry metabox for post types with per-entry control on.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_meta_boxes() {
		$post_type = get_post_type();
		$this->check_option_object();
		if ( ! $this->options->get_option( 'single_' . $post_type ) ) {
			return;
		}
		add_meta_box(
			'wp-sitemap-control',
			__( 'Sitemap Control', 'wp-sitemap-control' ),
			array( $this, 'meta_box_html' ),
			$post_type,
			'side',
			'low'
		);
	}

	/**
	 * Sanitize the include/exclude value against the allowlist.
	 *
	 * @since 1.0.2
	 *
	 * @param mixed $value Value from meta or request.
	 * @return string 'include' or 'exclude'.
	 */
	private function sanitize_include_exclude_value( $value ) {
		if ( empty( $value ) ) {
			return 'include';
		}
		if ( preg_match( '/^(include|exclude)$/', $value ) ) {
			return $value;
		}
		return 'include';
	}

	/**
	 * Get the sanitized include/exclude value for a post.
	 *
	 * @since 1.0.2
	 *
	 * @param int $post_id Post ID.
	 * @return string 'include' or 'exclude'.
	 */
	private function get_include_exclude_value_by_post_meta( $post_id ) {
		$value = get_post_meta( $post_id, $this->meta_name, true );
		$value = $this->sanitize_include_exclude_value( $value );
		return $value;
	}

	/**
	 * Render the entry metabox: include/exclude radios plus a nonce.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public function meta_box_html( $post ) {
		$value = $this->get_include_exclude_value_by_post_meta( $post->ID );
		$this->add_nonce();
		$post_type_object = get_post_type_object( get_post_type() );
		echo '<ul>';
		echo '<li>';
		echo '<label>';
		printf(
			' <input type="radio" name="%s" value="include" %s />',
			esc_attr( $this->meta_name ),
			checked( $value, 'include', false )
		);
		esc_html_e( 'Include in sitemap', 'wp-sitemap-control' );
		echo '</label>';
		echo '</li>';
		echo '<li>';
		echo '<label>';
		printf(
			' <input type="radio" name="%s" value="exclude" %s />',
			esc_attr( $this->meta_name ),
			checked( $value, 'exclude', false )
		);
		esc_html_e( 'Exclude from sitemap', 'wp-sitemap-control' );
		echo '</label>';
		echo '</li>';
		echo '</ul>';
	}

	/**
	 * Print the nonce field for the entry metabox.
	 *
	 * @since 1.0.2
	 * @return void
	 */
	private function add_nonce() {
		wp_nonce_field( __CLASS__, $this->nonce_name );
	}

	/**
	 * Save the entry include/exclude meta on `save_post`.
	 *
	 * Skips autosaves and revisions, and requires a valid nonce and
	 * `edit_post` capability for the specific post.
	 *
	 * @since 1.0.2
	 *
	 * @param int $post_id Post ID being saved.
	 * @return void
	 */
	public function save_data( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $this->check_nonce() ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$value = filter_input( INPUT_POST, $this->meta_name );
		$value = $this->sanitize_include_exclude_value( $value );
		$this->update_single_post_meta( $post_id, $this->meta_name, $value );
	}

	/**
	 * Verify the metabox nonce from the request.
	 *
	 * @since 1.0.2
	 *
	 * @return bool|int False on invalid/missing nonce, else the nonce check result.
	 */
	private function check_nonce() {
		$value = filter_input( INPUT_POST, $this->nonce_name );
		if ( ! empty( $value ) ) {
			return wp_verify_nonce( $value, __CLASS__ );
		}
		return false;
	}

	/**
	 * Add or update a single post meta value; delete when empty.
	 *
	 * @since 1.0.2
	 *
	 * @param int    $post_ID    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param string $meta_value Sanitized meta value.
	 * @return void
	 */
	private function update_single_post_meta( $post_ID, $meta_key, $meta_value ) {
		if ( empty( $meta_value ) ) {
			delete_post_meta( $post_ID, $meta_key );
			return;
		}
		if ( add_post_meta( $post_ID, $meta_key, $meta_value, true ) ) {
			return;
		}
		update_post_meta( $post_ID, $meta_key, $meta_value );
	}

	/**
	 * Exclude posts marked "exclude" from the sitemap query.
	 *
	 * Adds the excluded posts of the given type to `post__not_in`. The
	 * lookup runs once per post type and is cached in a transient; the
	 * cache is flushed on any post or post-meta change.
	 *
	 * @since 1.0.2
	 *
	 * @param array  $args      Query args for the sitemap posts query.
	 * @param string $post_type Post type being queried.
	 * @return array Modified query args.
	 */
	public function filter_wp_sitemaps_posts_query_args( $args, $post_type ) {
		$excluded_ids = $this->get_excluded_post_ids( $post_type );
		if ( ! empty( $excluded_ids ) ) {
			$args['post__not_in'] = $excluded_ids;
		}
		return $args;
	}

	/**
	 * Get the IDs of posts excluded from the sitemap for a post type,
	 * using and populating the transient cache.
	 *
	 * An empty result is cached too, so sitemap requests on sites with
	 * no exclusions never hit the lookup query. When the
	 * `respect_noindex_ssi` option is on, integrations (e.g. Simple SEO
	 * Improvements noindex) may add IDs via the
	 * `sitemap_control_excluded_post_ids` filter.
	 *
	 * @since 1.2.4
	 *
	 * @param string $post_type Post type being queried.
	 * @return int[] Excluded post IDs (possibly empty).
	 */
	private function get_excluded_post_ids( $post_type ) {
		$cache = get_transient( $this->cache_key );
		if ( is_array( $cache ) && array_key_exists( $post_type, $cache ) ) {
			return array_map( 'intval', $cache[ $post_type ] );
		}
		$local_args = array(
			'fields'      => 'ids',
			'meta_key'    => $this->meta_name,
			'meta_value'  => 'exclude',
			'nopaging'    => true,
			'post_status' => 'any',
			'post_type'   => $post_type,
		);
		$query = new WP_Query( $local_args );
		$ids   = isset( $query->posts ) ? array_map( 'intval', (array) $query->posts ) : array();
		/**
		 * Allow integrations to add excluded post IDs (e.g. entries
		 * marked "noindex" by Simple SEO Improvements).
		 *
		 * Runs only when the `respect_noindex_ssi` option is on, so the
		 * extra lookup happens solely on cache misses of the enabled
		 * configuration.
		 *
		 * @since 1.2.4
		 *
		 * @param int[]  $ids       Excluded post IDs.
		 * @param string $post_type Post type being queried.
		 */
		if ( $this->should_respect_noindex_integration() ) {
			$ids = apply_filters( 'sitemap_control_excluded_post_ids', $ids, $post_type );
		}
		$cache = is_array( $cache ) ? $cache : array();
		$cache[ $post_type ] = $ids;
		set_transient( $this->cache_key, $cache, 12 * HOUR_IN_SECONDS );
		return $ids;
	}

	/**
	 * Check whether noindex integrations should contribute excluded IDs.
	 *
	 * @since 1.2.4
	 *
	 * @return bool True when the `respect_noindex_ssi` option is on.
	 */
	private function should_respect_noindex_integration() {
		$this->check_option_object();
		return (bool) $this->options->get_option( 'respect_noindex_ssi' );
	}

	/**
	 * Flush the excluded-post-IDs cache.
	 *
	 * Hooked to post and post-meta changes so sitemap exclusions stay
	 * in sync without running the lookup on every request.
	 *
	 * @since 1.2.4
	 *
	 * @return void
	 */
	public function flush_excluded_post_ids_cache() {
		delete_transient( $this->cache_key );
	}

	/**
	 * Register the plugin with the iWorks Rate Helper library.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function action_init_register_iworks_rate() {
		if ( ! class_exists( 'iworks_rate' ) ) {
			include_once __DIR__ . '/rate/rate.php';
		}
		do_action(
			'iworks-register-plugin',
			plugin_basename( $this->plugin_file ),
			__( 'Sitemap Control', 'wp-sitemap-control' ),
			'wp-sitemap-control'
		);
	}

	/**
	 * Append sitemap URL info to the options list.
	 *
	 * Adds a subheading and an info block listing the sitemap URLs.
	 *
	 * @since 1.1.3
	 *
	 * @param array $etc_options Options page field definitions.
	 * @return array Extended field definitions.
	 */
	public function filter_options( $etc_options ) {
		$etc_options[] = array(
			'type'  => 'subheading',
			'label' => __( 'WP Sitemap', 'wp-sitemap-control' ),
		);
		$value         = '<ul>';
		$url           = get_home_url() . '/wp-sitemap.xml';
		$value        .= '<li><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $url ) . '</a></li>';
		$url           = get_home_url() . '/sitemap.xml';
		$value        .= '<li><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $url ) . '</a></li>';
		$url           = add_query_arg( 'sitemap', 'index', get_home_url() );
		$value        .= '<li><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $url ) . '</a></li>';
		$value        .= '</ul>';
		$etc_options[] = array(
			'type'  => 'info',
			'th'    => __( 'URL', 'wp-sitemap-control' ),
			'value' => $value,
		);
		return $etc_options;
	}
}
