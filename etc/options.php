<?php
/**
 * Options configuration for Sitemap Control.
 *
 * Defines the options schema consumed by the iworks_options library and
 * the settings-page metabox callbacks.
 *
 * @package wp-sitemap-control
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Define the plugin's options schema.
 *
 * @since 1.0.0
 *
 * @return array Options groups (index, sitemaps, ...) with field definitions.
 */
function sitemap_control_options() {
	$options = array();
	/**
	 * main settings
	 */
	$options['index'] = array(
		'version'         => '0.0',
		'use_tabs'        => true,
		'page_title'      => __( 'Sitemap', 'wp-sitemap-control' ),
		'menu'            => 'options',
		'options'         => array(),
		'enqueue_scripts' => array(
			'wp-sitemap-control-admin',
		),
		'metaboxes'       => array(
			'assistance' => array(
				'title'    => __( 'We are waiting for your message', 'wp-sitemap-control' ),
				'callback' => 'iworks_wp_sitemap_controls_options_need_assistance',
				'context'  => 'side',
				'priority' => 'core',
			),
			'love'       => array(
				'title'    => __( 'I love what I do!', 'wp-sitemap-control' ),
				'callback' => 'iworks_wp_sitemap_control_options_loved_this_plugin',
				'context'  => 'side',
				'priority' => 'core',
			),
		),
	);
	/**
	 * Post types
	 */
	$options['index']['options'][] = array(
		'type'  => 'heading',
		'label' => __( 'Post Types', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'post_type',
		'type'              => 'checkbox',
		'th'                => __( 'Switch all', 'wp-sitemap-control' ),
		'default'           => 0,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
	);
	$post_types                    = get_post_types( array( 'public' => true ), 'objects' );
	foreach ( $post_types as $slug => $obj ) {
		if ( in_array( $slug, array( 'post_format', 'attachment' ) ) ) {
			continue;
		}
		$options['index']['options'][] = array(
			'type'  => 'subheading',
			'label' => $obj->label,
		);
		$options['index']['options'][] = array(
			'name'              => 'post_type_' . $slug,
			'type'              => 'checkbox',
			'th'                => __( 'Enable', 'wp-sitemap-control' ),
			'default'           => in_array( $slug, array( 'post', 'page' ) ),
			'sanitize_callback' => 'absint',
			'classes'           => array( 'switch-button post-type' ),
		);
		$options['index']['options'][] = array(
			'name'              => 'single_' . $slug,
			'type'              => 'checkbox',
			'th'                => __( 'Allow exclusion', 'wp-sitemap-control' ),
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'classes'           => array( 'switch-button post-type' ),
		);
	}
	/**
	 * Media
	 */
	$options['index']['options'][] = array(
		'type'  => 'heading',
        'label' => __( 'Media', 'wp-sitemap-control' ),
	);
	foreach ( $post_types as $slug => $obj ) {
		if ( ! in_array( $slug, array( 'attachment' ) ) ) {
			continue;
		}
		$options['index']['options'][] = array(
			'type'  => 'subheading',
			'label' => $obj->label,
		);
		$options['index']['options'][] = array(
			'name'              => 'post_type_' . $slug,
			'type'              => 'checkbox',
			'th'                => __( 'Enable', 'wp-sitemap-control' ),
			'default'           => 1,
			'sanitize_callback' => 'absint',
			'classes'           => array( 'switch-button post-type' ),
		);
		$options['index']['options'][] = array(
			'name'              => 'single_' . $slug,
			'type'              => 'checkbox',
			'th'                => __( 'Allow exclusion', 'wp-sitemap-control' ),
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'classes'           => array( 'switch-button post-type' ),
		);
	}
	/**
	 * Taxonomies
	 */
	$options['index']['options'][] = array(
		'type'  => 'heading',
		'label' => __( 'Taxonomies', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'taxonomy',
		'type'              => 'checkbox',
		'th'                => __( 'Switch all', 'wp-sitemap-control' ),
		'default'           => 0,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
	);
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $slug => $obj ) {
		$options['index']['options'][] = array(
			'type'  => 'subheading',
			'label' => $obj->label,
		);
		$options['index']['options'][] = array(
			'name'              => 'taxonomy_' . $slug,
			'type'              => 'checkbox',
			'th'                => __( 'Enable', 'wp-sitemap-control' ),
			'default'           => in_array( $slug, array( 'post_tag', 'category' ) ),
			'sanitize_callback' => 'absint',
			'classes'           => array( 'switch-button taxonomy' ),
		);
	}
	/**
	 * Misc
	 */
	$options['index']['options'][] = array(
		'type'  => 'heading',
		'label' => __( 'Misc', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'type'  => 'subheading',
		'label' => __( 'Misc', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'users',
		'type'              => 'checkbox',
		'th'                => __( 'Users', 'wp-sitemap-control' ),
		'default'           => 1,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'lastmod',
		'type'              => 'checkbox',
		'th'                => __( 'Last modified', 'wp-sitemap-control' ),
		'default'           => 0,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Add the last modified date for entries.', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'respect_noindex_ssi',
		'type'              => 'checkbox',
		'th'                => __( 'Respect noindex (Simple SEO Improvements)', 'wp-sitemap-control' ),
		'default'           => 0,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Exclude entries marked "noindex" by the Simple SEO Improvements plugin from the sitemap.', 'wp-sitemap-control' ),
	);
	/**
	 * Password protected
	 *
	 * @since 1.4.0
	 */
	$options['index']['options'][] = array(
		'name'              => 'exclude_password_protected',
		'type'              => 'checkbox',
		'th'                => __( 'Exclude password protected', 'wp-sitemap-control' ),
		'default'           => 1,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Exclude password protected entries from the sitemap.', 'wp-sitemap-control' ),
	);
	/**
	 * Empty terms
	 *
	 * @since 1.4.0
	 */
	$options['index']['options'][] = array(
		'name'              => 'exclude_empty_terms',
		'type'              => 'checkbox',
		'th'                => __( 'Exclude terms without published posts', 'wp-sitemap-control' ),
		'default'           => 1,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Terms without published posts are not added to the sitemap (WordPress default). Disable to include them, for example to get fresh, still-empty archives indexed.', 'wp-sitemap-control' ),
	);
	/**
	 * Search engines
	 *
	 * @since 1.2.4
	 */
	$options['index']['options'][] = array(
		'type'  => 'heading',
		'label' => __( 'Search engines', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'robots_txt_sitemap',
		'type'              => 'checkbox',
		'th'                => __( 'Sitemap line in robots.txt', 'wp-sitemap-control' ),
		'default'           => 1,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Add a "Sitemap:" line to robots.txt pointing to wp-sitemap.xml. Used by Google, Bing, and other search engines to discover the sitemap.', 'wp-sitemap-control' ),
	);
	$options['index']['options'][] = array(
		'name'              => 'indexnow',
		'type'              => 'checkbox',
		'th'                => __( 'IndexNow notifications', 'wp-sitemap-control' ),
		'default'           => 1,
		'sanitize_callback' => 'absint',
		'classes'           => array( 'switch-button' ),
		'description'       => __( 'Notify IndexNow search engines (Bing, Yandex, Seznam, Naver, Yep) when entries change. Google does not participate; it reads the sitemap and the robots.txt line above.', 'wp-sitemap-control' ),
	);
	/**
	 * Filter options
	 *
	 * @since 1.1.3
	 */
	$options['index']['options'] = apply_filters( 'iworks/wp-sitemap-control/options', $options['index']['options'] );
	/**
	 * Return options
	 *
	 * @since 1.0.0
	 */
	return $options;
}

/**
 * Render the "loved this plugin" settings metabox.
 *
 * Prints filtered content through wp_kses_post, or a fallback link list.
 *
 * @since 1.0.0
 *
 * @param object $iworks_wp_sitemap_control Options object.
 * @return void
 */
function iworks_wp_sitemap_control_options_loved_this_plugin( $iworks_wp_sitemap_control ) {
	$content = apply_filters( 'iworks_rate_love', '', 'wp-sitemap-control' );
	if ( ! empty( $content ) ) {
		echo wp_kses_post( $content );
		return;
	}
	?>
<p><?php esc_html_e( 'Below are some links to help spread this plugin to other users', 'wp-sitemap-control' ); ?></p>
<ul>
	<li><a href="https://wordpress.org/support/plugin/wp-sitemap-control/reviews/#new-post"><?php esc_html_e( 'Give it a five stars on WordPress.org', 'wp-sitemap-control' ); ?></a></li>
	<li><a href="<?php echo esc_url( _ex( 'https://wordpress.org/plugins/wp-sitemap-control/', 'plugin home page on WordPress.org', 'wp-sitemap-control' ) ); ?>"><?php esc_html_e( 'Link to it so others can easily find it', 'wp-sitemap-control' ); ?></a></li>
</ul>
	<?php
}

/**
 * Render the "need assistance" settings metabox.
 *
 * Prints filtered content through wp_kses_post, or a fallback support link.
 *
 * @since 1.0.0
 *
 * @param object $iworks_wp_sitemap_controls Options object.
 * @return void
 */
function iworks_wp_sitemap_controls_options_need_assistance( $iworks_wp_sitemap_controls ) {
	$content = apply_filters( 'iworks_rate_assistance', '', 'wp-sitemap-control' );
	if ( ! empty( $content ) ) {
		echo wp_kses_post( $content );
		return;
	}

	?>
<p><?php esc_html_e( 'We are waiting for your message', 'wp-sitemap-control' ); ?></p>
<ul>
	<li><a href="<?php echo esc_url( _ex( 'https://wordpress.org/support/plugin/wp-sitemap-control/', 'link to support forum on WordPress.org', 'wp-sitemap-control' ) ); ?>"><?php esc_html_e( 'WordPress Help Forum', 'wp-sitemap-control' ); ?></a></li>
</ul>
	<?php
}
