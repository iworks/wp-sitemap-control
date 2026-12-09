<?php
/**
 * Health module: conflict detection and sitemap health panel.
 *
 * Adds a "Health" section to the plugin settings page listing detected
 * third-party sitemap generators, the state of the core sitemaps and the
 * robots.txt Sitemap lines, so duplicate-generator issues — the most
 * common misconfiguration — surface before they reach Search Console.
 *
 * @package wp-sitemap-control
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Settings-page health checks.
 *
 * @package wp-sitemap-control
 */
class iworks_wp_sitemap_control_health extends iworks_wp_sitemap_control_base {

	/**
	 * Register the options-page filter.
	 *
	 * @since 1.4.0
	 */
	public function __construct() {
		parent::__construct();
		add_filter( 'iworks/wp-sitemap-control/options', array( $this, 'filter_options' ) );
		add_filter( 'debug_information', array( $this, 'debug_information' ) );
	}

	/**
	 * Append the health section to the settings page.
	 *
	 * @since 1.4.0
	 *
	 * @param array $etc_options Settings page field definitions.
	 * @return array Extended field definitions.
	 */
	public function filter_options( $etc_options ) {
		$etc_options[] = array(
			'type'  => 'subheading',
			'label' => __( 'Health', 'wp-sitemap-control' ),
		);
		/**
		 * Third-party sitemap generators.
		 */
		$etc_options[] = array(
			'type'  => 'info',
			'th'    => __( 'Other sitemap plugins', 'wp-sitemap-control' ),
			'value' => $this->get_generators_report(),
		);
		/**
		 * Core sitemaps state.
		 */
		$etc_options[] = array(
			'type'  => 'info',
			'th'    => __( 'WordPress sitemaps', 'wp-sitemap-control' ),
			'value' => $this->get_core_sitemaps_report(),
		);
		/**
		 * robots.txt Sitemap lines.
		 */
		$etc_options[] = array(
			'type'  => 'info',
			'th'    => __( 'robots.txt', 'wp-sitemap-control' ),
			'value' => $this->get_robots_report(),
		);
		return $etc_options;
	}

	/**
	 * Probe for known third-party sitemap generators.
	 *
	 * Constant/class probes only — no filesystem or network checks, and
	 * no plugin-basename guessing that other languages/installs break.
	 *
	 * @since 1.4.0
	 *
	 * @return string[] Names of detected generators (possibly empty).
	 */
	private function get_detected_generators() {
		$generators = array(
			'Yoast SEO'                  => defined( 'WPSEO_VERSION' ),
			'Rank Math'                  => defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'             => defined( 'AIOSEO_VERSION' ),
			'SEOPress'                   => defined( 'SEOPRESS_VERSION' ),
			'XML Sitemap Generator'      => defined( 'SM_VERSION' ),
			'Slim SEO'                   => defined( 'SLIM_SEO_VER' ),
			'JetPack (sitemaps module)'  => class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_module_active' ) && Jetpack::is_module_active( 'sitemaps' ),
		);
		$found = array();
		foreach ( $generators as $name => $detected ) {
			if ( $detected ) {
				$found[] = $name;
			}
		}
		return $found;
	}

	/**
	 * Build the third-party generators report.
	 *
	 * @since 1.4.0
	 *
	 * @return string Escaped HTML.
	 */
	private function get_generators_report() {
		$found = $this->get_detected_generators();
		if ( empty( $found ) ) {
			return '<span style="color:green;">✓</span> ' . esc_html__( 'No conflicting sitemap plugins detected.', 'wp-sitemap-control' );
		}
		$message = sprintf(
			/* translators: %s: comma-separated plugin names. */
			__( 'Detected: %s. They may also generate sitemaps and add their own Sitemap lines to robots.txt — keep only one sitemap source active.', 'wp-sitemap-control' ),
			esc_html( implode( ', ', $found ) )
		);
		return '<span style="color:#d63638;">!</span> ' . $message;
	}

	/**
	 * Build the core sitemaps state report.
	 *
	 * @since 1.4.0
	 *
	 * @return string Escaped HTML.
	 */
	private function get_core_sitemaps_report() {
		$server = wp_sitemaps_get_server();
		if ( ! $server || ! $server->sitemaps_enabled() ) {
			return '<span style="color:#d63638;">!</span> ' . esc_html__( 'WordPress core sitemaps are disabled (for example by another plugin or a theme using the wp_sitemaps_enabled filter). This plugin has nothing to configure without them.', 'wp-sitemap-control' );
		}
		return '<span style="color:green;">✓</span> ' . esc_html__( 'WordPress core sitemaps are enabled.', 'wp-sitemap-control' );
	}

	/**
	 * Build the robots.txt Sitemap lines report.
	 *
	 * Evaluates the same robots_txt filter WordPress uses to render the
	 * virtual robots.txt, then counts the Sitemap lines in the result.
	 *
	 * @since 1.4.0
	 *
	 * @return string Escaped HTML.
	 */
	private function get_robots_report() {
		/**
		 * Re-entrancy guard: evaluating the robots_txt filter loads the
		 * options layer (other plugins' robots_txt handlers read their
		 * options), which renders this very panel again. A nested
		 * evaluation would recurse forever (the shared options global is
		 * assigned only after the iworks_options constructor returns),
		 * so report neutrally and stop the cycle.
		 *
		 * @since 1.4.0
		 */
		static $probing = false;
		if ( $probing ) {
			return '<span style="color:green;">✓</span> ' . esc_html__( 'Evaluated during the current page load.', 'wp-sitemap-control' );
		}
		$probing = true;
		$robots  = (string) apply_filters( 'robots_txt', '', true );
		$probing = false;
		$count  = preg_match_all( '/^sitemap:/im', $robots );
		if ( ! $count ) {
			return '<span style="color:#dba617;">!</span> ' . esc_html__( 'No Sitemap line found in robots.txt. Enable the "Add a Sitemap line to robots.txt" option so search engines can discover the sitemap by themselves.', 'wp-sitemap-control' );
		}
		if ( $count > 1 ) {
			$message = sprintf(
				/* translators: %d: number of Sitemap lines. */
				_n(
					'%d Sitemap line found in robots.txt. Multiple lines are allowed, but usually only one sitemap source is intended.',
					'%d Sitemap lines found in robots.txt. Multiple lines are allowed, but usually only one sitemap source is intended.',
					$count,
					'wp-sitemap-control'
				),
				$count
			);
			return '<span style="color:#dba617;">!</span> ' . $message;
		}
		return '<span style="color:green;">✓</span> ' . esc_html__( 'Exactly one Sitemap line found in robots.txt.', 'wp-sitemap-control' );
	}

	/**
	 * Add a sitemap summary section to the Site Health "Info" tab.
	 *
	 * Reports the effective sitemap.xml configuration (URL, providers,
	 * robots.txt line, IndexNow) and detected third-party generators so
	 * support threads can be debugged from a paste of the Info tab.
	 *
	 * @since 1.4.0
	 *
	 * @param array $info Site Health debug information sections.
	 * @return array Info sections with the sitemap section appended.
	 */
	public function debug_information( $info ) {
		$this->check_option_object();
		$info['sitemap-control'] = array(
			'label'       => __( 'Sitemap Control', 'wp-sitemap-control' ),
			'description' => __( 'Sitemap settings provided by the Sitemap Control plugin.', 'wp-sitemap-control' ),
			'fields'      => $this->get_summary_fields(),
			'show_count'  => false,
		);
		return $info;
	}

	/**
	 * Build the sitemap summary fields shared by Site Health and CLI.
	 *
	 * All values are plain display strings (translated Yes / No,
	 * "None", counts, comma lists), ready for both the Site Health
	 * renderer and the WP-CLI status table.
	 *
	 * @since 1.4.0
	 *
	 * @return array Field name => array( 'label', 'value' ).
	 */
	public function get_summary_fields() {
		$this->check_option_object();

		/**
		 * Site Health renders raw values; booleans would show up as
		 * "1" / empty string, so present them as translated Yes / No.
		 *
		 * @since 1.4.0
		 */
		$yes = __( 'Yes', 'wp-sitemap-control' );
		$no  = __( 'No', 'wp-sitemap-control' );

		$fields = array(
			'sitemap-url' => array(
				'label' => __( 'Sitemap URL', 'wp-sitemap-control' ),
				'value' => home_url( '/wp-sitemap.xml' ),
			),
			'core-enabled' => array(
				'label' => __( 'WordPress sitemaps enabled', 'wp-sitemap-control' ),
				'value' => $this->core_sitemaps_enabled() ? $yes : $no,
			),
			'robots-sitemap' => array(
				'label' => __( 'Sitemap line in robots.txt', 'wp-sitemap-control' ),
				'value' => (bool) $this->options->get_option( 'robots_txt_sitemap' ) ? $yes : $no,
			),
			'lastmod' => array(
				'label' => __( 'Include last modification date', 'wp-sitemap-control' ),
				'value' => (bool) $this->options->get_option( 'lastmod' ) ? $yes : $no,
			),
			'users' => array(
				'label' => __( 'Users sitemap', 'wp-sitemap-control' ),
				'value' => (bool) $this->options->get_option( 'users' ) ? $yes : $no,
			),
			'indexnow' => array(
				'label' => __( 'IndexNow enabled', 'wp-sitemap-control' ),
				'value' => (bool) $this->options->get_option( 'indexnow' ) ? $yes : $no,
			),
			'respect-noindex-ssi' => array(
				'label' => __( 'Respect noindex (Simple SEO Improvements)', 'wp-sitemap-control' ),
				'value' => ( (bool) $this->options->get_option( 'respect_noindex_ssi' ) && defined( 'SSI_VERSION' ) ) ? $yes : $no,
			),
			'other-generators' => array(
				'label' => __( 'Other detected sitemap plugins', 'wp-sitemap-control' ),
				'value' => $this->get_detected_generators(),
			),
		);
		if ( empty( $fields['other-generators']['value'] ) ) {
			$fields['other-generators']['value'] = __( 'None', 'wp-sitemap-control' );
		} else {
			$fields['other-generators']['value'] = implode( ', ', $fields['other-generators']['value'] );
		}

		/**
		 * Per-entry include/exclude decisions (list-table row actions,
		 * bulk and quick edit), shown as counts.
		 *
		 * @since 1.4.0
		 */
		$fields['included-entries'] = array(
			'label' => __( 'Entries explicitly included', 'wp-sitemap-control' ),
			'value' => $this->count_meta_flag( 'include' ),
		);
		$fields['excluded-entries'] = array(
			'label' => __( 'Entries excluded', 'wp-sitemap-control' ),
			'value' => $this->count_meta_flag( 'exclude' ),
		);
		/**
		 * Password protected exclusion state and live count.
		 *
		 * @since 1.4.0
		 */
		$fields['password-protected-excluded'] = array(
			'label' => __( 'Password protected entries excluded', 'wp-sitemap-control' ),
			'value' => $this->count_password_protected(),
		);

		/**
		 * Post types and taxonomies included in the sitemap, mirroring
		 * the provider-side filters (post_types() / taxonomies()): core
		 * defaults plus/minus the post_type_{slug} / taxonomy_{slug}
		 * option toggles. Defaults removed by a toggle are reported as
		 * the excluded list.
		 */
		$included_types = array();
		$excluded_types = array();
		$elements       = get_post_types( array( 'public' => true ), 'objects' );
		/**
		 * Mirror core's provider defaults: attachments start out of the
		 * sitemap (the post_type_attachment option loop below re-adds
		 * them when enabled), and types hiding themselves from
		 * sitemaps stay out.
		 *
		 * @since 1.4.0
		 */
		foreach ( $elements as $slug => $object ) {
			if ( 'attachment' === $slug ) {
				unset( $elements[ $slug ] );
			}
			if ( isset( $object->show_in_sitemaps ) && ! $object->show_in_sitemaps ) {
				unset( $elements[ $slug ] );
			}
		}
		foreach ( $this->options->get_all_options() as $name => $value ) {
			if ( preg_match( '/^post_type_(.+)$/', $name, $matches ) ) {
				$slug = $matches[1];
				if ( $value ) {
					if ( ! isset( $elements[ $slug ] ) ) {
						$elements[ $slug ] = get_post_type_object( $slug );
					}
				} elseif ( isset( $elements[ $slug ] ) ) {
					$excluded_types[] = isset( $elements[ $slug ]->labels->singular_name ) ? $elements[ $slug ]->labels->singular_name : $slug;
					unset( $elements[ $slug ] );
				}
			}
		}
		foreach ( $elements as $slug => $object ) {
			$included_types[] = isset( $object->labels->singular_name ) ? $object->labels->singular_name : $slug;
		}
		$fields['included-post-types'] = array(
			'label' => __( 'Included post types', 'wp-sitemap-control' ),
			'value' => empty( $included_types ) ? __( 'None', 'wp-sitemap-control' ) : implode( ', ', $included_types ),
		);
		$fields['excluded-post-types'] = array(
			'label' => __( 'Excluded post types', 'wp-sitemap-control' ),
			'value' => empty( $excluded_types ) ? __( 'None', 'wp-sitemap-control' ) : implode( ', ', $excluded_types ),
		);
		/**
		 * Media (attachments) sitemap state.
		 *
		 * @since 1.4.0
		 */
		$fields['media'] = array(
			'label' => __( 'Media sitemap', 'wp-sitemap-control' ),
			'value' => (bool) $this->options->get_option( 'post_type_attachment' ) ? $yes : $no,
		);

		$included_taxonomies = array();
		$excluded_taxonomies = array();
		$elements            = get_taxonomies( array( 'public' => true ), 'objects' );
		foreach ( $this->options->get_all_options() as $name => $value ) {
			if ( preg_match( '/^taxonomy_(.+)$/', $name, $matches ) ) {
				$slug = $matches[1];
				if ( $value ) {
					if ( ! isset( $elements[ $slug ] ) ) {
						$elements[ $slug ] = get_taxonomy( $slug );
					}
				} elseif ( isset( $elements[ $slug ] ) ) {
					$excluded_taxonomies[] = isset( $elements[ $slug ]->labels->singular_name ) ? $elements[ $slug ]->labels->singular_name : $slug;
					unset( $elements[ $slug ] );
				}
			}
		}
		foreach ( $elements as $slug => $object ) {
			$included_taxonomies[] = isset( $object->labels->singular_name ) ? $object->labels->singular_name : $slug;
		}
		$fields['included-taxonomies'] = array(
			'label' => __( 'Included taxonomies', 'wp-sitemap-control' ),
			'value' => empty( $included_taxonomies ) ? __( 'None', 'wp-sitemap-control' ) : implode( ', ', $included_taxonomies ),
		);
		$fields['excluded-taxonomies'] = array(
			'label' => __( 'Excluded taxonomies', 'wp-sitemap-control' ),
			'value' => empty( $excluded_taxonomies ) ? __( 'None', 'wp-sitemap-control' ) : implode( ', ', $excluded_taxonomies ),
		);
		/**
		 * Terms without published posts in the sitemap.
		 *
		 * @since 1.4.0
		 */
		$fields['empty-terms'] = array(
			'label' => __( 'Terms without published posts excluded', 'wp-sitemap-control' ),
			'value' => (bool) $this->options->get_option( 'exclude_empty_terms' ) ? $yes : $no,
		);
		/**
		 * User information: the users sitemap toggle plus the number of
		 * authors (users with published posts) the users provider lists.
		 *
		 * @since 1.4.0
		 */
		$authors = new WP_User_Query(
			array(
				'has_published_posts' => true,
				'fields'              => 'ID',
				'number'              => -1,
			)
		);
		$fields['users-information'] = array(
			'label' => __( 'Users (authors) in sitemap', 'wp-sitemap-control' ),
			'value' => (bool) $this->options->get_option( 'users' )
				? sprintf(
					/* translators: %d: number of users. */
					_n( '%d user', '%d users', count( $authors->get_results() ), 'wp-sitemap-control' ),
					count( $authors->get_results() )
				)
				: $no,
		);

		return $fields;
	}

	/**
	 * Are WordPress core sitemaps enabled?
	 *
	 * @since 1.4.0
	 *
	 * @return bool True when the core sitemap server reports enabled.
	 */
	private function core_sitemaps_enabled() {
		$server = wp_sitemaps_get_server();
		return (bool) ( $server && $server->sitemaps_enabled() );
	}

	/**
	 * Count entries carrying the given include/exclude meta flag.
	 *
	 * Reads the same per-entry meta the list-table actions write, so
	 * the Site Health report reflects exactly what is stored.
	 *
	 * @since 1.4.0
	 *
	 * @param string $flag 'include' or 'exclude'.
	 * @return string Entry count as a string, or "0".
	 */
	private function count_meta_flag( $flag ) {
		if ( ! in_array( $flag, array( 'include', 'exclude' ), true ) ) {
			return '0';
		}
		$meta_name = $this->get_meta_name( $this->options->get_option_name( 'include' ) );
		$query     = new WP_Query(
			array(
				'fields'      => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- exact-match lookup on the plugin's own meta, admin-only report.
				'meta_key'    => $meta_name,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact match on the allowlisted flag literal.
				'meta_value'  => $flag,
				'nopaging'    => true,
				'post_status' => 'any',
				'post_type'   => 'any',
			)
		);
		return (string) count( isset( $query->posts ) ? (array) $query->posts : array() );
	}

	/**
	 * Count published password protected entries.
	 *
	 * Mirrors the exclusion lookup: when the exclude_password_protected
	 * option is on, reports the live count of published entries carrying
	 * a password; otherwise reports that the exclusion is disabled.
	 *
	 * @since 1.4.0
	 *
	 * @return string Translated count, or "Disabled".
	 */
	private function count_password_protected() {
		if ( ! (bool) $this->options->get_option( 'exclude_password_protected' ) ) {
			return __( 'Disabled', 'wp-sitemap-control' );
		}
		global $wpdb;
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password != ''"
		);
		return sprintf(
			/* translators: %d: number of entries. */
			_n( '%d entry', '%d entries', $count, 'wp-sitemap-control' ),
			$count
		);
	}
}
