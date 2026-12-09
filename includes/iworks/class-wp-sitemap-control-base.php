<?php

/*

Copyright 2016-PLUGIN_TILL_YEAR Marcin Pietrzak (marcin@iworks.pl)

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

if ( class_exists( 'iworks' ) ) {
	return;
}

/**
 * Base class shared by Sitemap Control classes: asset versioning,
 * meta-name helpers and shared admin HTML.
 *
 * @package wp-sitemap-control
 */
class iworks_wp_sitemap_control_base {

	/** Asset suffix: '.min' normally, '' in dev mode. @var string */
	protected $dev;

	/** Meta key prefix. @var string */
	protected $meta_prefix = '_';

	/** Plugin base directory path. @var string */
	protected $base;

	/** Plugin directory name. @var string */
	protected $dir;

	/** Plugin version. @var string */
	protected $version;

	/** Plugin basename (dir/wp-sitemap-control.php). @var string */
	protected $plugin_file;

	/**
	 * Option class object (iworks_options), shared by all subclasses.
	 *
	 * Declared here so `check_option_object()` works for every class
	 * extending the base, not only the main plugin class.
	 *
	 * @since 1.3.1
	 * @var iworks_options
	 */
	protected $options;

	/**
	 * Set up static paths and the plugin basename.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		/**
		 * static settings
		 */
		$this->dev  = ( defined( 'IWORKS_DEV_MODE' ) && IWORKS_DEV_MODE ) ? '' : '.min';
		$this->base = dirname( __DIR__, 1 );
		$this->dir  = basename( dirname( $this->base ) );
		/**
		 * plugin ID
		 */
		$this->plugin_file = plugin_basename( dirname( $this->base ) . '/wp-sitemap-control.php' );
	}

	/**
	 * Build the prefixed meta key for a name.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Meta name.
	 * @return string Meta key like `_include`.
	 */
	public function get_meta_name( $name ) {
		return sprintf( '%s_%s', $this->meta_prefix, sanitize_title( $name ) );
	}

	/**
	 * Get the post type assigned in child classes.
	 *
	 * @since 1.0.0
	 *
	 * @return string|null Post type or null when unset.
	 */
	public function get_post_type() {
		return $this->post_type;
	}

	/**
	 * Get the capability required for the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Capability name.
	 */
	public function get_this_capability() {
		return $this->capability;
	}

	/**
	 * Build a lowercase, dash-separated option/hook identifier.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Identifier name.
	 * @return string e.g. `iworks_wp_sitemap_control_base_foo-bar`.
	 */
	private function slug_name( $name ) {
		return preg_replace( '/[_ ]+/', '-', strtolower( __CLASS__ . '_' . $name ) );
	}

	/**
	 * Get a prefixed post meta value for a post.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Unprefixed meta name.
	 * @return mixed Meta value (single).
	 */
	public function get_post_meta( $post_id, $meta_key ) {
		return get_post_meta( $post_id, $this->get_meta_name( $meta_key ), true );
	}

	/**
	 * Get the asset version string.
	 *
	 * In dev mode returns an md5 of the asset file (cache busting), or a
	 * random number when no file is given; otherwise the plugin version.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $file Optional asset path relative to the plugin base.
	 * @return string|int Version string or dev-mode cache buster.
	 */
	public function get_version( $file = null ) {
		if ( defined( 'IWORKS_DEV_MODE' ) && IWORKS_DEV_MODE ) {
			if ( null != $file ) {
				$file = dirname( $this->base ) . $file;
				if ( is_file( $file ) ) {
					return md5_file( $file );
				}
			}
			return wp_rand( 0, PHP_INT_MAX );
		}
		return $this->version;
	}

	/**
	 * Print an admin table body of meta fields (number/date inputs).
	 *
	 * @since 1.0.0
	 *
	 * @param int   $post_id Post ID whose meta values are shown.
	 * @param array $fields  Field definitions keyed by name (type, title, placeholder, min/max/step).
	 * @return void
	 */
	protected function print_table_body( $post_id, $fields ) {
		echo '<table class="widefat striped"><tbody>';
		foreach ( $fields as $name => $data ) {
			$key   = $this->get_meta_name( $name );
			$value = $this->get_post_meta( $post_id, $name );
			/**
			 * extra attributes - escaped at build time: placeholder via
			 * esc_attr(), numeric values via intval(); printed as-is below.
			 */
			$extra = isset( $data['placeholder'] ) ? sprintf( ' placeholder="%s" ', esc_attr( $data['placeholder'] ) ) : '';
			foreach ( array( 'placeholder', 'style', 'class', 'id' ) as $extra_key ) {
				if ( isset( $data[ $extra_key ] ) ) {
					$extra .= sprintf( ' min="%d" ', intval( $data[ $extra_key ] ) );
				}
			}
			/**
			 * start row
			 */
			echo '<tr>';
			printf( '<th scope="row" style="width: 130px">%s</th>', esc_html( $data['title'] ) );
			echo '<td>';
			switch ( $data['type'] ) {
				case 'number':
					foreach ( array( 'min', 'max', 'step' ) as $extra_key ) {
						if ( isset( $data[ $extra_key ] ) ) {
							$extra .= sprintf( ' min="%d" ', intval( $data[ $extra_key ] ) );
						}
					}
					printf(
						'<input type="number" name="%s" value="%d" %s />',
						esc_attr( $key ),
						intval( $value ),
						$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is fully escaped at build time (esc_attr/intval above).
					);
					break;
				case 'date':
					$date = intval( $this->get_post_meta( $post_id, $name ) );
					if ( empty( $date ) ) {
						$date = strtotime( 'now' );
					}
					printf(
						'<input type="text" class="datepicker" name="%s" value="%s" />',
						esc_attr( $this->get_meta_name( $name ) ),
						esc_attr( $date )
					);
					break;
			}
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Resolve an absolute path to a module file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $filename Module file name without extension.
	 * @param string $vendor   Vendor directory under the plugin base.
	 * @return string|false Absolute file path or false when missing.
	 */
	protected function get_module_file( $filename, $vendor = 'iworks' ) {
		return realpath(
			sprintf(
				'%s/%s/%s/%s.php',
				$this->base,
				$vendor,
				$this->dir,
				$filename
			)
		);
	}

	/**
	 * Print an admin page heading, escaped.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Heading text.
	 * @return void
	 */
	protected function html_title( $text ) {
		printf( '<h1 class="wp-heading-inline">%s</h1>', esc_html( $text ) );
	}


	/**
	 * Ensure the options object is loaded.
	 *
	 * Lazily instantiates the options object via
	 * sitemap_control_get_options_object() when missing.
	 *
	 * @since 1.2.1
	 * @return void
	 */
	protected function check_option_object() {
		if ( is_a( $this->options, 'iworks_options' ) ) {
			return;
		}
		$this->options = sitemap_control_get_options_object();
	}
}
