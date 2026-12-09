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
	 * @since 1.3.2
	 */
	public function __construct() {
		add_filter( 'iworks/wp-sitemap-control/options', array( $this, 'filter_options' ) );
	}

	/**
	 * Append the health section to the settings page.
	 *
	 * @since 1.3.2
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
	 * @since 1.3.2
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
	 * @since 1.3.2
	 *
	 * @return string Escaped HTML.
	 */
	private function get_generators_report() {
		$found = $this->get_detected_generators();
		if ( empty( $found ) ) {
			return '<span style="color:green;">✔</span> ' . esc_html__( 'No conflicting sitemap plugins detected.', 'wp-sitemap-control' );
		}
		$message = sprintf(
			/* translators: %s: comma-separated plugin names. */
			__( 'Detected: %s. They may also generate sitemaps and add their own Sitemap lines to robots.txt — keep only one sitemap source active.', 'wp-sitemap-control' ),
			esc_html( implode( ', ', $found ) )
		);
		return '<span style="color:#d63638;">⚠</span> ' . $message;
	}

	/**
	 * Build the core sitemaps state report.
	 *
	 * @since 1.3.2
	 *
	 * @return string Escaped HTML.
	 */
	private function get_core_sitemaps_report() {
		$server = wp_sitemaps_get_server();
		if ( ! $server || ! $server->sitemaps_enabled() ) {
			return '<span style="color:#d63638;">⚠</span> ' . esc_html__( 'WordPress core sitemaps are disabled (for example by another plugin or a theme using the wp_sitemaps_enabled filter). This plugin has nothing to configure without them.', 'wp-sitemap-control' );
		}
		return '<span style="color:green;">✔</span> ' . esc_html__( 'WordPress core sitemaps are enabled.', 'wp-sitemap-control' );
	}

	/**
	 * Build the robots.txt Sitemap lines report.
	 *
	 * Evaluates the same robots_txt filter WordPress uses to render the
	 * virtual robots.txt, then counts the Sitemap lines in the result.
	 *
	 * @since 1.3.2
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
		 * @since 1.3.2
		 */
		static $probing = false;
		if ( $probing ) {
			return '<span style="color:green;">✔</span> ' . esc_html__( 'Evaluated during the current page load.', 'wp-sitemap-control' );
		}
		$probing = true;
		$robots  = (string) apply_filters( 'robots_txt', '', true );
		$probing = false;
		$count  = preg_match_all( '/^sitemap:/im', $robots );
		if ( ! $count ) {
			return '<span style="color:#dba617;">⚠</span> ' . esc_html__( 'No Sitemap line found in robots.txt. Enable the "Add a Sitemap line to robots.txt" option so search engines can discover the sitemap by themselves.', 'wp-sitemap-control' );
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
			return '<span style="color:#dba617;">⚠</span> ' . $message;
		}
		return '<span style="color:green;">✔</span> ' . esc_html__( 'Exactly one Sitemap line found in robots.txt.', 'wp-sitemap-control' );
	}
}
