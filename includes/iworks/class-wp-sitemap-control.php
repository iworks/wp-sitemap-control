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
	 * @since 1.3.0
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
		 * @since 1.3.0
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
			'search-engines',
			'health',
		);
		/**
		 * WP-CLI commands only when running under WP-CLI.
		 *
		 * @since 1.3.2
		 */
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$classes[] = 'cli';
		}
		foreach ( $classes as $class ) {
			$filename = __DIR__ . '/wp-sitemap-control/class-iworks-wp-sitemap-control-' . $class . '.php';
			if ( is_file( $filename ) ) {
				include_once $filename;
				$class = preg_replace( '/-/', '_', $class );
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
		/**
		 * Bulk exclusion and quick edit on list tables of post types
		 * with per-entry control enabled.
		 *
		 * @since 1.3.0
		 */
		foreach ( $this->get_bulk_post_types() as $post_type ) {
			add_filter( 'bulk_actions-edit-' . $post_type, array( $this, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-' . $post_type, array( $this, 'handle_bulk_actions' ), 10, 3 );
			add_filter( 'manage_' . $post_type . '_posts_columns', array( $this, 'add_column' ) );
			add_action( 'manage_' . $post_type . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		}
		add_action( 'quick_edit_custom_box', array( $this, 'quick_edit_box' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'admin_notice_bulk' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_list_table_assets' ) );
		add_filter( 'post_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_action( 'admin_post_wpsmc_post_toggle', array( $this, 'handle_post_row_action' ) );
	}

	/**
	 * Get post types with per-entry sitemap control enabled.
	 *
	 * @since 1.3.0
	 *
	 * @return string[] Post type slugs with the `single_{type}` option on.
	 */
	private function get_bulk_post_types() {
		$this->check_option_object();
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $obj ) {
			if ( $this->options->get_option( 'single_' . $slug ) ) {
				$post_types[] = $slug;
			}
		}
		return $post_types;
	}

	/**
	 * Add sitemap include/exclude bulk actions to a posts list table.
	 *
	 * @since 1.3.0
	 *
	 * @param array $actions Bulk actions.
	 * @return array Actions with the sitemap actions appended.
	 */
	public function bulk_actions( $actions ) {
		$actions['wpsmc_exclude'] = __( 'Exclude from sitemap', 'wp-sitemap-control' );
		$actions['wpsmc_include'] = __( 'Include in sitemap', 'wp-sitemap-control' );
		return $actions;
	}

	/**
	 * Apply the sitemap bulk action to the selected posts.
	 *
	 * Core already verifies the `bulk-posts` nonce for custom actions;
	 * this handler additionally requires `edit_post` for every ID.
	 * "Include" deletes the meta (default state), "exclude" stores it.
	 *
	 * @since 1.3.0
	 *
	 * @param string $redirect_to Redirect URL after the bulk action.
	 * @param string $doaction    Selected bulk action slug.
	 * @param int[]  $post_ids    Selected post IDs.
	 * @return string Redirect URL with an updated count.
	 */
	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'wpsmc_exclude', 'wpsmc_include' ), true ) ) {
			return $redirect_to;
		}
		$exclude = 'wpsmc_exclude' === $doaction;
		$updated = 0;
		foreach ( $post_ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			if ( $exclude ) {
				update_post_meta( $post_id, $this->meta_name, 'exclude' );
			} else {
				delete_post_meta( $post_id, $this->meta_name );
			}
			$updated++;
		}
		return add_query_arg( 'wpsmc_bulk', $updated, $redirect_to );
	}

	/**
	 * Set or clear the sitemap include/exclude flag on a post.
	 *
	 * Shared by the list-table handlers and the WP-CLI commands;
	 * validates the flag against an allowlist and flushes the
	 * excluded-IDs cache.
	 *
	 * @since 1.3.2
	 *
	 * @param int    $post_id Post ID.
	 * @param string $flag    'include' or 'exclude'.
	 * @return bool True when the flag was written.
	 */
	public function set_post_sitemap_flag( $post_id, $flag ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! in_array( $flag, array( 'include', 'exclude' ), true ) ) {
			return false;
		}
		if ( 'exclude' === $flag ) {
			update_post_meta( $post_id, $this->meta_name, 'exclude' );
		} else {
			delete_post_meta( $post_id, $this->meta_name );
		}
		$this->flush_excluded_post_ids_cache();
		return true;
	}

	/**
	 * Add the sitemap state column to a posts list table.
	 *
	 * @since 1.3.0
	 *
	 * @param array $columns List table columns.
	 * @return array Columns with the sitemap column appended.
	 */
	public function add_column( $columns ) {
		$columns['wpsmc'] = __( 'Sitemap', 'wp-sitemap-control' );
		return $columns;
	}

	/**
	 * Render the sitemap state column, exposing the value to quick edit.
	 *
	 * @since 1.3.0
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function column_content( $column, $post_id ) {
		if ( 'wpsmc' !== $column ) {
			return;
		}
		$value = $this->get_include_exclude_value_by_post_meta( $post_id );
		printf(
			'<span class="wpsmc-value" data-value="%s">%s</span>',
			esc_attr( $value ),
			esc_html(
				'exclude' === $value
					? _x( 'Excluded', 'sitemap state in list table', 'wp-sitemap-control' )
					: _x( 'Included', 'sitemap state in list table', 'wp-sitemap-control' )
			)
		);
	}

	/**
	 * Render the quick-edit field for the sitemap state column.
	 *
	 * The field reuses the metabox meta name and nonce, so the existing
	 * `save_data()` handler saves it without changes.
	 *
	 * @since 1.3.0
	 *
	 * @param string $column_name Column name.
	 * @param string $post_type   Post type being quick-edited.
	 * @return void
	 */
	public function quick_edit_box( $column_name, $post_type ) {
		if ( 'wpsmc' !== $column_name || ! in_array( $post_type, $this->get_bulk_post_types(), true ) ) {
			return;
		}
		$this->add_nonce();
		?>
		<fieldset class="inline-edit-col-left">
			<div class="inline-edit-col">
				<label class="inline-edit-group">
					<span class="title"><?php esc_html_e( 'Sitemap', 'wp-sitemap-control' ); ?></span>
					<select name="<?php echo esc_attr( $this->meta_name ); ?>">
						<option value="include"><?php esc_html_e( 'Include in sitemap', 'wp-sitemap-control' ); ?></option>
						<option value="exclude"><?php esc_html_e( 'Exclude from sitemap', 'wp-sitemap-control' ); ?></option>
					</select>
				</label>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Print the bulk-action result notice.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	public function admin_notice_bulk() {
		$count = filter_input( INPUT_GET, 'wpsmc_bulk', FILTER_VALIDATE_INT );
		if ( ! $count || $count < 1 ) {
			return;
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of entries updated. */
					_n(
						'%d entry sitemap state updated.',
						'%d entries sitemap state updated.',
						$count,
						'wp-sitemap-control'
					),
					$count
				)
			)
		);
	}

	/**
	 * Inline script that preselects the quick-edit sitemap value from
	 * the list-table column.
	 *
	 * @since 1.3.0
	 *
	 * @return string JavaScript.
	 */
	private function get_quick_edit_script() {
		$meta_name = wp_json_encode( $this->meta_name );
		$script    = 'jQuery( function( $ ) {' . PHP_EOL;
		$script   .= "\tif ( typeof inlineEditPost === 'undefined' ) { return; }" . PHP_EOL;
		$script   .= "\t\$( '#the-list' ).on( 'click', 'button.editinline', function() {" . PHP_EOL;
		$script   .= "\t\tvar value = \$( this ).closest( 'tr' ).find( '.wpsmc-value' ).attr( 'data-value' ) || 'include';" . PHP_EOL;
		$script   .= "\t\twindow.setTimeout( function() {" . PHP_EOL;
		$script   .= "\t\t\t\$( 'tr.inline-edit-row select[name=" . $meta_name . "]' ).val( value );" . PHP_EOL;
		$script   .= "\t\t}, 100 );" . PHP_EOL;
		$script   .= "\t} );" . PHP_EOL;
		$script   .= '} );';
		return $script;
	}

	/**
	 * Attach the quick-edit script on list-table screens of post types
	 * with per-entry control enabled.
	 *
	 * @since 1.3.0
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_list_table_assets( $hook ) {
		if ( 'edit.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, $this->get_bulk_post_types(), true ) ) {
			return;
		}
		wp_enqueue_script( 'jquery' );
		wp_add_inline_script( 'jquery', $this->get_quick_edit_script() );
	}

	/**
	 * Add a toggle row action to a posts list table row.
	 *
	 * Shows "Exclude from sitemap" or "Include in sitemap" depending on
	 * the current meta value. Only for post types with per-entry control
	 * enabled and users who can edit the post.
	 *
	 * @since 1.3.0
	 *
	 * @param string[] $actions Row actions.
	 * @param WP_Post  $post    Post of the current row.
	 * @return string[] Actions with the sitemap toggle appended.
	 */
	public function add_row_actions( $actions, $post ) {
		if ( ! in_array( $post->post_type, $this->get_bulk_post_types(), true ) ) {
			return $actions;
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$excluded = 'exclude' === $this->get_include_exclude_value_by_post_meta( $post->ID );
		$url      = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'wpsmc_post_toggle',
					'post'   => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wpsmc_toggle_post'
		);
		$actions['wpsmc_toggle'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html(
				$excluded
					? __( 'Include in sitemap', 'wp-sitemap-control' )
					: __( 'Exclude from sitemap', 'wp-sitemap-control' )
			)
		);
		return $actions;
	}

	/**
	 * Handle the posts list-table row-action toggle.
	 *
	 * Requires the `wpsmc_toggle_post` nonce and `edit_post` capability
	 * for the specific post; toggles the exclusion meta and redirects
	 * back to the list table.
	 *
	 * @since 1.3.0
	 *
	 * @return void
	 */
	public function handle_post_row_action() {
		check_admin_referer( 'wpsmc_toggle_post' );
		$post_id = filter_input( INPUT_GET, 'post', FILTER_VALIDATE_INT );
		if (
			! $post_id
			|| ! current_user_can( 'edit_post', $post_id )
			|| ! in_array( get_post_type( $post_id ), $this->get_bulk_post_types(), true )
		) {
			wp_die( esc_html__( 'You are not allowed to edit this entry.', 'wp-sitemap-control' ) );
		}
		if ( 'exclude' === $this->get_include_exclude_value_by_post_meta( $post_id ) ) {
			delete_post_meta( $post_id, $this->meta_name );
		} else {
			update_post_meta( $post_id, $this->meta_name, 'exclude' );
		}
		wp_safe_redirect(
			add_query_arg( 'wpsmc_bulk', 1, wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php' ) )
		);
		exit;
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
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- public filter since 1.0.3; renaming would break third-party code.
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
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- bounded ID list from the cached lookup; the only way to exclude specific posts from a sitemap query.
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
	 * @since 1.3.0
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
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- exact-match lookup on the plugin's own meta, runs at most once per 12h (transient cache).
			'meta_key'    => $this->meta_name,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact match on the allowlisted 'exclude' literal.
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
		 * @since 1.3.0
		 *
		 * @param int[]  $ids       Excluded post IDs.
		 * @param string $post_type Post type being queried.
		 */
		if ( $this->should_respect_noindex_integration() ) {
			$ids = apply_filters( 'sitemap_control_excluded_post_ids', $ids, $post_type );
		}
		/**
		 * Exclude password protected entries.
		 *
		 * Runs on the same cache miss, adding entries of this post type
		 * that carry a password.
		 *
		 * @since 1.3.2
		 *
		 * @param int[]  $ids       Excluded post IDs.
		 * @param string $post_type Post type being queried.
		 */
		if ( $this->should_exclude_password_protected() ) {
			global $wpdb;
			/**
			 * post_password is a wp_posts column, not post meta, so a
			 * direct prepared query is the cheapest exact lookup; it
			 * runs on cache misses only (12h transient).
			 *
			 * @since 1.3.2
			 */
			$password_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password != ''",
					$post_type
				)
			);
			$ids = array_unique( array_merge( array_map( 'intval', (array) $ids ), array_map( 'intval', (array) $password_ids ) ) );
		}
		$cache = is_array( $cache ) ? $cache : array();
		$cache[ $post_type ] = $ids;
		set_transient( $this->cache_key, $cache, 12 * HOUR_IN_SECONDS );
		return $ids;
	}

	/**
	 * Check whether noindex integrations should contribute excluded IDs.
	 *
	 * @since 1.3.0
	 *
	 * @return bool True when the `respect_noindex_ssi` option is on.
	 */
	private function should_respect_noindex_integration() {
		$this->check_option_object();
		return (bool) $this->options->get_option( 'respect_noindex_ssi' );
	}

	/**
	 * Should password protected entries be excluded?
	 *
	 * @since 1.3.2
	 *
	 * @return bool True when the exclude_password_protected option is on.
	 */
	private function should_exclude_password_protected() {
		$this->check_option_object();
		return (bool) $this->options->get_option( 'exclude_password_protected' );
	}

	/**
	 * Flush the excluded-post-IDs cache.
	 *
	 * Hooked to post and post-meta changes so sitemap exclusions stay
	 * in sync without running the lookup on every request.
	 *
	 * @since 1.3.0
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
