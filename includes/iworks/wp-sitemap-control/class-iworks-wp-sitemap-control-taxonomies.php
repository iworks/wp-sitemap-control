<?php
/**
 * Sitemap Control - Taxonomies
 *
 * @package     Sitemap Control
 * @author      Marcin Pietrzak <marcin@iworks.pl>
 * @copyright   Copyright 2025 Marcin Pietrzak
 * @license     GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name: Sitemap Control - Taxonomies
 * Description: Controls which taxonomies are included in the WordPress sitemap.
 * Version:     1.2.0
 * Author:      Marcin Pietrzak
 * Author URI:  https://iworks.pl/
 * License:     GPL-3.0-or-later
 * License URI: http://www.gnu.org/licenses/gpl-3.0.txt
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

if ( ! class_exists( 'iworks_wp_sitemap_control_taxonomies' ) ) {

	/**
	 * Class iworks_wp_sitemap_control_taxonomies
	 *
	 * Controls which taxonomies are included in the WordPress sitemap.
	 */
	class iworks_wp_sitemap_control_taxonomies extends iworks_wp_sitemap_control_base {

		/**
		 * Meta key for storing the exclude from sitemap setting.
		 *
		 * @since 1.0.0
		 * @var string
		 */
		private $exclude_meta_key = 'exclude_from_sitemap';

		/**
		 * Nonce name used on term forms.
		 *
		 * @var string
		 */
		private $nonce_name = 'wpsmc_term_exclude_nonce';

		/**
		 * Class constructor.
		 */
		public function __construct() {
			parent::__construct();
			/**
			 * WordPress hooks
			 */
			add_action( 'created_term', array( $this, 'save_taxonomy_meta' ), 10, 3 );
			add_action( 'edited_term', array( $this, 'save_taxonomy_meta' ), 10, 3 );
			add_action( 'admin_init', array( $this, 'register_term_meta' ) );
			add_action( 'admin_post_wpsmc_term_toggle', array( $this, 'handle_term_row_action' ) );
			add_filter( 'wp_sitemaps_taxonomies_query_args', array( $this, 'filter_wp_sitemaps_taxonomies_query_args' ), 10, 2 );
		}

		/**
		 * Exclude terms marked "exclude" from the sitemap term query.
		 *
		 * @since 1.2.0
		 *
		 * @param array        $args     Query args for the sitemap taxonomies query.
		 * @param string|array $taxonomy Taxonomy name(s) being queried.
		 * @return array Modified query args.
		 */
		public function filter_wp_sitemaps_taxonomies_query_args( $args, $taxonomy ) {
			/**
			 * Core defaults to hide_empty = true, so terms without
			 * published posts never reach the sitemap. The option makes
			 * that explicit and allows turning it off (for example to
			 * get fresh, still-empty archives indexed).
			 *
			 * @since 1.4.0
			 */
			$args['hide_empty'] = $this->should_exclude_empty_terms();
			$term_query_args = array(
				'taxonomy'   => $taxonomy,
				'fields'     => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- exact-match lookup on the plugin's own term meta, required to exclude terms from the sitemap.
				'meta_query' => array(
					array(
						'key'     => $this->exclude_meta_key,
						'value'   => '1',
						'compare' => '=',
					),
				),
			);
			$term_query      = new WP_Term_Query( $term_query_args );
			$exclude_ids     = $term_query->get_terms();
			if ( empty( $exclude_ids ) ) {
				return $args;
			}
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- bounded ID list from the term meta lookup; required to exclude terms from the sitemap.
			$args['exclude'] = $exclude_ids;
			return $args;
		}

		/**
		 * Should terms without published posts be excluded?
		 *
		 * @since 1.4.0
		 *
		 * @return bool True when the exclude_empty_terms option is on.
		 */
		private function should_exclude_empty_terms() {
			$this->check_option_object();
			return (bool) $this->options->get_option( 'exclude_empty_terms' );
		}

		/**
		 * Register term meta fields, columns, and form hooks for
		 * available public taxonomies.
		 *
		 * @since 1.2.0
		 * @return void
		 */
		public function register_term_meta() {
			$taxonomies = $this->get_available_taxonomies();
			foreach ( $taxonomies as $taxonomy ) {
				// Add field to add term form
				add_action( $taxonomy->name . '_add_form_fields', array( $this, 'add_taxonomy_field' ), 10, 2 );

				// Add field to edit term form
				add_action( $taxonomy->name . '_edit_form_fields', array( $this, 'edit_taxonomy_field' ), 10, 2 );

				// Add column to term list table
				add_filter( 'manage_edit-' . $taxonomy->name . '_columns', array( $this, 'add_term_column' ) );
				add_filter( 'manage_' . $taxonomy->name . '_custom_column', array( $this, 'manage_term_column' ), 10, 3 );

				// Bulk actions on the term list table
				add_filter( 'bulk_actions-edit-' . $taxonomy->name, array( $this, 'add_term_bulk_actions' ) );
				add_filter( 'handle_bulk_actions-edit-' . $taxonomy->name, array( $this, 'handle_term_bulk_actions' ), 10, 3 );

				// Toggle row action on the term list table
				add_filter( $taxonomy->name . '_row_actions', array( $this, 'add_term_row_actions' ), 10, 2 );
			}
		}

	/**
	 * Add sitemap include/exclude bulk actions to a term list table.
		 *
		 * @since 1.3.0
		 *
		 * @param array $actions Bulk actions.
		 * @return array Actions with the sitemap actions appended.
		 */
		public function add_term_bulk_actions( $actions ) {
			$actions['wpsmc_exclude_term'] = __( 'Exclude from sitemap', 'wp-sitemap-control' );
			$actions['wpsmc_include_term'] = __( 'Include in sitemap', 'wp-sitemap-control' );
			return $actions;
		}

		/**
		 * Apply the sitemap bulk action to the selected terms.
		 *
		 * Core already verifies the `bulk-tags` nonce for custom actions;
		 * this handler additionally requires `edit_term` for every ID.
		 * "Include" deletes the meta (default state), "exclude" stores it.
		 *
		 * @since 1.3.0
		 *
		 * @param string $redirect_to Redirect URL after the bulk action.
		 * @param string $doaction    Selected bulk action slug.
		 * @param int[]  $term_ids    Selected term IDs.
		 * @return string Redirect URL with an updated count.
		 */
		public function handle_term_bulk_actions( $redirect_to, $doaction, $term_ids ) {
			if ( ! in_array( $doaction, array( 'wpsmc_exclude_term', 'wpsmc_include_term' ), true ) ) {
				return $redirect_to;
			}
			$exclude = 'wpsmc_exclude_term' === $doaction;
			$updated = 0;
			foreach ( $term_ids as $term_id ) {
				$term_id = absint( $term_id );
				if ( ! $term_id || ! current_user_can( 'edit_term', $term_id ) ) {
					continue;
				}
				if ( $exclude ) {
					update_term_meta( $term_id, $this->exclude_meta_key, '1' );
				} else {
					delete_term_meta( $term_id, $this->exclude_meta_key );
				}
				$updated++;
			}
			return add_query_arg( 'wpsmc_bulk', $updated, $redirect_to );
		}

		/**
		 * Add a toggle row action to a term list table row.
		 *
		 * Shows "Exclude from sitemap" or "Include in sitemap" depending
		 * on the current meta value. Only for users who can edit the term.
		 *
		 * @since 1.3.0
		 *
		 * @param string[] $actions Row actions.
		 * @param WP_Term  $tag     Term of the current row.
		 * @return string[] Actions with the sitemap toggle appended.
		 */
		public function add_term_row_actions( $actions, $tag ) {
			if ( ! current_user_can( 'edit_term', $tag->term_id ) ) {
				return $actions;
			}
			$excluded = (bool) get_term_meta( $tag->term_id, $this->exclude_meta_key, true );
			$url      = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'wpsmc_term_toggle',
						'term'     => $tag->term_id,
						'taxonomy' => $tag->taxonomy,
					),
					admin_url( 'admin-post.php' )
				),
				'wpsmc_toggle_term'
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
		 * Handle the term list-table row-action toggle.
		 *
		 * Requires the `wpsmc_toggle_term` nonce and `edit_term`
		 * capability for the specific term; toggles the exclusion meta
		 * and redirects back to the list table.
		 *
		 * @since 1.3.0
		 *
		 * @return void
		 */
		public function handle_term_row_action() {
			check_admin_referer( 'wpsmc_toggle_term' );
			$term_id  = filter_input( INPUT_GET, 'term', FILTER_VALIDATE_INT );
			$taxonomy = sanitize_key( filter_input( INPUT_GET, 'taxonomy', FILTER_DEFAULT ) ?? '' );
			$registered = wp_list_pluck( $this->get_available_taxonomies(), 'name' );
			if (
				! $term_id
				|| ! $taxonomy
				|| ! in_array( $taxonomy, $registered, true )
				|| ! current_user_can( 'edit_term', $term_id )
				|| ! term_exists( $term_id, $taxonomy )
			) {
				wp_die( esc_html__( 'You are not allowed to edit this term.', 'wp-sitemap-control' ) );
			}
			if ( get_term_meta( $term_id, $this->exclude_meta_key, true ) ) {
				delete_term_meta( $term_id, $this->exclude_meta_key );
			} else {
				update_term_meta( $term_id, $this->exclude_meta_key, '1' );
			}
			$redirect = wp_get_referer();
			if ( ! $redirect ) {
				$redirect = add_query_arg( 'taxonomy', $taxonomy, admin_url( 'edit-tags.php' ) );
			}
			wp_safe_redirect( add_query_arg( 'wpsmc_bulk', 1, $redirect ) );
			exit;
		}

		/**
		 * Add field to add new taxonomy term form.
		 *
		 * @since 1.2.0
		 *
		 * @param string $taxonomy Taxonomy slug.
		 * @return void
		 */
		public function add_taxonomy_field( $taxonomy ) {
			wp_nonce_field( 'wpsmc_term_exclude', $this->nonce_name );
			?>
			<div class="form-field term-exclude-from-sitemap-wrap">
				<label for="exclude_from_sitemap">
					<input type="checkbox" name="exclude_from_sitemap" id="exclude_from_sitemap" value="1" />
					<?php esc_html_e( 'Exclude from sitemap', 'wp-sitemap-control' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Check this to exclude this term from the sitemap.', 'wp-sitemap-control' ); ?>
				</p>
			</div>
			<?php
		}

		/**
		 * Add field to edit taxonomy term form.
		 *
		 * @since 1.2.0
		 *
		 * @param WP_Term $term     Current taxonomy term object.
		 * @param string  $taxonomy Current taxonomy slug.
		 * @return void
		 */
		public function edit_taxonomy_field( $term, $taxonomy ) {
			$exclude = get_term_meta( $term->term_id, $this->exclude_meta_key, true );
			wp_nonce_field( 'wpsmc_term_exclude', $this->nonce_name );
			?>
			<tr class="form-field term-exclude-from-sitemap-wrap">
				<th scope="row">
					<label for="exclude_from_sitemap"><?php esc_html_e( 'Exclude from sitemap', 'wp-sitemap-control' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="exclude_from_sitemap" id="exclude_from_sitemap" value="1" <?php checked( $exclude, '1' ); ?> />
						<?php esc_html_e( 'Exclude this term from the sitemap', 'wp-sitemap-control' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Check this to exclude this term from the sitemap.', 'wp-sitemap-control' ); ?>
					</p>
				</td>
			</tr>
			<?php
		}

		/**
		 * Save the custom field value.
		 *
		 * Requires a valid nonce and `edit_term` capability; writes or
		 * deletes the exclusion meta accordingly.
		 *
		 * @since 1.2.0
		 *
		 * @param int    $term_id  Term ID.
		 * @param int    $tt_id    Term taxonomy ID.
		 * @param string $taxonomy Taxonomy slug.
		 * @return void
		 */
		public function save_taxonomy_meta( $term_id, $tt_id = '', $taxonomy = '' ) {
			if ( ! isset( $_POST[ $this->nonce_name ] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $this->nonce_name ] ) ), 'wpsmc_term_exclude' ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_term', $term_id ) ) {
				return;
			}
			if ( isset( $_POST['exclude_from_sitemap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above
				update_term_meta( $term_id, $this->exclude_meta_key, '1' );
			} else {
				delete_term_meta( $term_id, $this->exclude_meta_key );
			}
		}

		/**
		 * Add custom column to taxonomy list table.
		 *
		 * @param array $columns Existing columns.
		 * @return array Modified columns.
		 */
		public function add_term_column( $columns ) {
			$columns['exclude_from_sitemap'] = __( 'Sitemap', 'wp-sitemap-control' );
			return $columns;
		}

		/**
		 * Display custom column content in taxonomy list table.
		 *
		 * @param string $content     Column content.
		 * @param string $column_name Column name.
		 * @param int    $term_id     Term ID.
		 * @return string Column content.
		 */
		public function manage_term_column( $content, $column_name, $term_id ) {
			if ( 'exclude_from_sitemap' === $column_name ) {
				$exclude = get_term_meta( $term_id, $this->exclude_meta_key, true );
				$content = $exclude ?
					'<span class="dashicons dashicons-dismiss" style="color:#dc3232;" title="' . esc_attr__( 'Excluded from sitemap', 'wp-sitemap-control' ) . '"></span>' :
					'<span class="dashicons dashicons-yes" style="color:#46b450;" title="' . esc_attr__( 'Included in sitemap', 'wp-sitemap-control' ) . '"></span>';
			}
			return $content;
		}

		/**
		 * Check if a specific term is excluded from sitemap.
		 *
		 * @param int $term_id Term ID.
		 * @return bool True if excluded, false otherwise.
		 */
		public function is_term_excluded( $term_id ) {
			return (bool) get_term_meta( $term_id, $this->exclude_meta_key, true );
		}

		/**
		 * Get all public taxonomies that should be available for sitemap control.
		 *
		 * @return array List of taxonomy objects.
		 */
		public function get_available_taxonomies() {
			$taxonomies = get_taxonomies(
				array(
					'public'  => true,
					'show_ui' => true,
				),
				'objects'
			);

			return apply_filters( 'iworks_wp_sitemap_control_available_taxonomies', $taxonomies );
		}

		/**
		 * Check if a specific taxonomy is included in the sitemap.
		 *
		 * @param string $taxonomy Taxonomy name.
		 * @return bool True if included, false otherwise.
		 */
		public function is_taxonomy_included( $taxonomy ) {
			$included = get_option( 'iworks_wp_sitemap_control_taxonomies', array() );
			return in_array( $taxonomy, (array) $included, true );
		}

		/**
		 * Save the list of taxonomies to include in the sitemap.
		 *
		 * @param array $taxonomies Array of taxonomy names to include.
		 * @return bool True on success, false on failure.
		 */
		public function save_included_taxonomies( $taxonomies ) {
			if ( ! is_array( $taxonomies ) ) {
				$taxonomies = array();
			}
			return update_option( 'iworks_wp_sitemap_control_taxonomies', $taxonomies );
		}

		/**
		 * Filter the list of taxonomies included in the sitemap.
		 *
		 * @param array $taxonomies Array of taxonomy names.
		 * @return array Filtered array of taxonomy names.
		 */
		public function filter_sitemap_taxonomies( $taxonomies ) {
			$included = get_option( 'iworks_wp_sitemap_control_taxonomies', array() );
			if ( empty( $included ) ) {
				return $taxonomies;
			}
			return array_intersect( $taxonomies, (array) $included );
		}
	}
}
