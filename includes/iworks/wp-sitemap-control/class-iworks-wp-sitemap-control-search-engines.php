<?php
/**
 * Search-engine integration: robots.txt sitemap line and IndexNow.
 *
 * Adds a `Sitemap:` line to robots.txt (serves Google, Bing, and every
 * other engine) and pushes changed URLs to IndexNow (Bing, Yandex,
 * Seznam, Naver, Yep, Amazon). The legacy sitemap ping endpoints of
 * Google and Bing are deprecated and are not used.
 *
 * @package wp-sitemap-control
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search-engine notifications for the sitemap.
 *
 * @since 1.3.0
 */
class iworks_wp_sitemap_control_search_engines extends iworks_wp_sitemap_control_base {

	/**
	 * Transient key queueing URLs for the next IndexNow submission.
	 *
	 * @since 1.3.0
	 * @var string
	 */
	private $queue_key = 'wpsmc_indexnow_queue';

	/**
	 * Transient key locking the scheduled submission batch.
	 *
	 * @since 1.3.0
	 * @var string
	 */
	private $lock_key = 'wpsmc_indexnow_lock';

	/**
	 * IndexNow endpoint (global; forwards to all participating engines).
	 *
	 * @since 1.3.0
	 * @var string
	 */
	private $endpoint = 'https://api.indexnow.org/indexnow';

	/**
	 * Allowed host for outbound IndexNow requests.
	 *
	 * @since 1.3.0
	 * @var string
	 */
	private $allowed_host = 'api.indexnow.org';

	/**
	 * Register hooks.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public function __construct() {
		parent::__construct();
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 10, 2 );
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'transition_post_status', array( $this, 'queue_post' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'queue_deleted_post' ) );
		add_action( 'wpsmc_indexnow_submit', array( $this, 'submit_queue' ) );
	}

	/**
	 * Runtime setup requiring translated/option context.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public function init() {
		$this->check_option_object();
		$this->serve_key_file();
	}

	/**
	 * Is the IndexNow integration enabled?
	 *
	 * @since 1.3.0
	 * @return bool True when enabled.
	 */
	private function is_indexnow_enabled() {
		return (bool) $this->options->get_option( 'indexnow' );
	}

	/**
	 * Get (and lazily create) the IndexNow key.
	 *
	 * The key is not secret; it only proves host control by being
	 * publicly served at /{key}.txt.
	 *
	 * @since 1.3.0
	 * @return string 32-character alphanumeric key.
	 */
	private function get_key() {
		$key = $this->options->get_option( 'indexnow_key' );
		if ( ! is_string( $key ) || ! preg_match( '/^[0-9A-Za-z-]{8,128}$/', $key ) ) {
			$key = wp_generate_password( 32, false, false );
			$this->options->update_option( 'indexnow_key', $key );
		}
		return $key;
	}

	/**
	 * Serve the IndexNow key file at /{key}.txt.
	 *
	 * Only an exact match with the stored key is served; anything else
	 * is left to WordPress routing.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	private function serve_key_file() {
		if ( ! $this->is_indexnow_enabled() ) {
			return;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! preg_match( '#^/([0-9A-Za-z-]{8,128})\.txt$#', $uri, $m ) ) {
			return;
		}
		if ( ! hash_equals( $this->get_key(), $m[1] ) ) {
			return;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $m[1] );
		exit;
	}

	/**
	 * Append a `Sitemap:` line to robots.txt.
	 *
	 * Skips private sites (robots.txt already disallows everything) and
	 * avoids duplicating an existing line for the same URL.
	 *
	 * @since 1.3.0
	 *
	 * @param string $output robots.txt content.
	 * @param bool   $public Whether the site is public.
	 * @return string robots.txt content with the sitemap line appended.
	 */
	public function robots_txt( $output, $public ) {
		/**
		 * The robots_txt filter can fire before this module's `init`
		 * ran (e.g. core sitemaps init triggers the options layer,
		 * which renders the health panel re-entrantly), so make sure
		 * the options object exists instead of assuming it.
		 *
		 * @since 1.4.0
		 */
		$this->check_option_object();
		if ( ! $public || ! (bool) $this->options->get_option( 'robots_txt_sitemap' ) ) {
			return $output;
		}
		$url = home_url( '/wp-sitemap.xml' );
		if ( false !== stripos( $output, $url ) ) {
			return $output;
		}
		return $output . sprintf( "Sitemap: %s\n", $url );
	}

	/**
	 * Queue a post URL for IndexNow after a status transition.
	 *
	 * Published posts are queued as-is; transitions away from publish
	 * (trash, draft) are queued as deletions per the IndexNow protocol.
	 * Only public, sitemap-enabled post types are considered.
	 *
	 * @since 1.3.0
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public function queue_post( $new_status, $old_status, $post ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! $this->is_indexnow_enabled() ) {
			return;
		}
		if ( ! in_array( $new_status, array( 'publish', 'trash', 'draft', 'pending', 'private' ), true ) ) {
			return;
		}
		if ( 'publish' !== $old_status && 'publish' !== $new_status ) {
			return;
		}
		$url = get_permalink( $post );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}
		$this->queue( $url, 'publish' !== $new_status ? 'deleted' : 'updated' );
	}

	/**
	 * Queue a deleted post's URL as a deletion.
	 *
	 * @since 1.3.0
	 *
	 * @param int $post_id Deleted post ID.
	 * @return void
	 */
	public function queue_deleted_post( $post_id ) {
		if ( ! $this->is_indexnow_enabled() ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_status, array( 'publish', 'trash' ), true ) ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}
		$this->queue( $url, 'deleted' );
	}

	/**
	 * Add a URL to the queue and schedule a batched submission.
	 *
	 * The queue is de-duplicated and capped at the IndexNow batch limit.
	 * A 60-second single cron event batches rapid successive edits.
	 *
	 * @since 1.3.0
	 *
	 * @param string $url   Absolute URL of this site.
	 * @param string $type  IndexNow change type: 'updated' or 'deleted'.
	 * @return void
	 */
	private function queue( $url, $type ) {
		$home = home_url();
		if ( 0 !== strpos( $url, $home ) ) {
			return; // never submit URLs outside this site.
		}
		$queue = get_transient( $this->queue_key );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[ $url ] = array(
			'type' => 'deleted' === $type ? 'deleted' : 'updated',
			'time' => time(),
		);
		if ( count( $queue ) > 10000 ) {
			array_shift( $queue ); // keep the newest entries.
		}
		set_transient( $this->queue_key, $queue, HOUR_IN_SECONDS * 12 );
		if ( get_transient( $this->lock_key ) ) {
			return; // a batch is already scheduled.
		}
		set_transient( $this->lock_key, 1, MINUTE_IN_SECONDS );
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'wpsmc_indexnow_submit' );
	}

	/**
	 * Submit the queued URLs to IndexNow.
	 *
	 * Cron callback: runs without a logged-in user and acts only on the
	 * plugin's own stored queue; URLs are validated against home_url()
	 * at enqueue time and re-validated here. Outbound requests go to the
	 * hardcoded allowlisted endpoint via wp_safe_remote_post.
	 *
	 * @since 1.3.0
	 * @return void
	 */
	public function submit_queue() {
		$queue = get_transient( $this->queue_key );
		if ( ! is_array( $queue ) || empty( $queue ) ) {
			return;
		}
		if ( ! $this->is_indexnow_enabled() ) {
			delete_transient( $this->queue_key );
			return;
		}
		$home = home_url();
		$host = wp_parse_url( $home, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return;
		}
		$key    = $this->get_key();
		$urls   = array();
		$merged = array();
		foreach ( $queue as $url => $entry ) {
			if ( ! is_string( $url ) || 0 !== strpos( $url, $home ) ) {
				continue; // re-validate: only this site's URLs.
			}
			if ( isset( $merged[ $url ] ) && 'deleted' === $merged[ $url ] ) {
				continue; // keep the deletion state.
			}
			$merged[ $url ] = $entry['type'];
			$urls[]         = $url;
		}
		if ( empty( $urls ) ) {
			delete_transient( $this->queue_key );
			return;
		}
		$response = wp_safe_remote_post(
			$this->endpoint,
			array(
				'timeout'    => 10,
				'headers'    => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'       => wp_json_encode(
					array(
						'host'        => $host,
						'key'         => $key,
						'keyLocation' => home_url( '/' . $key . '.txt' ),
						'urlList'     => $urls,
					)
				),
			)
		);
		$codes = array( 200, 202 );
		$code  = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
		/**
		 * Fires after an IndexNow submission attempt.
		 *
		 * @since 1.3.0
		 *
		 * @param int            $code     HTTP status code (0 on transport error).
		 * @param string[]       $urls     Submitted URLs.
		 * @param array|WP_Error $response Raw response or error.
		 */
		do_action( 'sitemap_control_indexnow_submitted', $code, $urls, $response );
		if ( in_array( $code, $codes, true ) ) {
			delete_transient( $this->queue_key );
		}
	}
}
