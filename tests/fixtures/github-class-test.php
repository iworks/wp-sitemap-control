<?php
/**
 * Behavioral test runner for iworks_wp_sitemap_control_github.
 *
 * Loads the real class with stubbed WordPress functions, exercises
 * modify_transient(), plugin_popup() and install_update(), and prints a JSON
 * result map that tests/github.test.ts asserts against.
 *
 * Run via: php tests/fixtures/github-class-test.php
 */

error_reporting( E_ALL );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['test'] = array(
	'hooks'        => array(),
	'fs_moves'     => array(),
	'activations'  => array(),
	'active_plugin' => false,
);

// --- WordPress function stubs ----------------------------------------------

function add_action( ...$args ) {
	$GLOBALS['test']['hooks'][] = array( 'action', $args );
}
function add_filter( ...$args ) {
	$GLOBALS['test']['hooks'][] = array( 'filter', $args );
}
function wp_safe_remote_get( $url, $args = array() ) {
	return array( 'url' => $url, 'args' => $args );
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['code'] ?? 200;
}
function wp_remote_retrieve_body( $r ) {
	return $r['body'] ?? '';
}
function get_plugin_data( $file ) {
	return array(
		'Name'        => 'Sitemap Control',
		'RequiresWP'  => '6.0',
		'RequiresPHP' => '8.0',
		'AuthorName'  => 'Test',
		'AuthorURI'   => 'https://example.com',
		'PluginURI'   => 'https://example.com/plugin',
		'Description' => 'Test description',
	);
}
function is_plugin_active( $plugin ) {
	return $GLOBALS['test']['active_plugin'];
}
function untrailingslashit( $value ) {
	return rtrim( $value, '/' );
}
function activate_plugin( $plugin ) {
	$GLOBALS['test']['activations'][] = $plugin;
	return true;
}
class Test_Filesystem {
	public $moves = array();
	public function move( $from, $to ) {
		$this->moves[] = array( $from, $to );
		return true;
	}
}

// --- Load the class under test ---------------------------------------------

require __DIR__ . '/../../includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-github.php';

use iworks_wp_sitemap_control_github as Github;

/**
 * Inject a fake GitHub API response via reflection (bypasses HTTP).
 */
function make_github( array $repo_info = array() ): Github {
	$gh = new Github();
	if ( $repo_info ) {
		$prop = new ReflectionProperty( Github::class, 'github_response' );
		$prop->setValue( $gh, $repo_info );
	}
	return $gh;
}

$repo = array(
	'tag_name'              => 'v1.3.0',
	'html_url'              => 'https://github.com/iworks/wp-sitemap-control/releases/tag/v1.3.0',
	'zipball_url'           => 'https://api.github.com/repos/iworks/wp-sitemap-control/zipball/v1.3.0',
	'published_at'          => '2026-01-01T00:00:00Z',
	'body'                  => 'Release notes',
	'assets'                => array(
		array( 'browser_download_url' => 'https://github.com/iworks/wp-sitemap-control/releases/download/v1.3.0/wp-sitemap-control.zip' ),
	),
);

$results = array();

// 1. modify_transient: newer GitHub version schedules an update
$gh   = make_github( $repo );
$tr   = new stdClass();
$tr->checked = array( 'wp-sitemap-control/wp-sitemap-control.php' => '1.2.2' );
$out  = $gh->modify_transient( $tr );
$resp = $out->response['wp-sitemap-control/wp-sitemap-control.php'] ?? null;
$results['update_offered'] = array(
	'offered'    => null !== $resp,
	'version'    => $resp->new_version ?? null,
	'package'    => $resp->package ?? null,
	'slug_trunk' => $resp->slug ?? null,
);

// 2. modify_transient: same version -> no update
$tr2 = new stdClass();
$tr2->checked = array( 'wp-sitemap-control/wp-sitemap-control.php' => '1.3.0' );
$out2 = $gh->modify_transient( $tr2 );
$results['no_update_when_current'] = ! isset( $out2->response['wp-sitemap-control/wp-sitemap-control.php'] );

// 3. modify_transient: newer local version -> no downgrade
$tr3 = new stdClass();
$tr3->checked = array( 'wp-sitemap-control/wp-sitemap-control.php' => '1.4.0' );
$out3 = $gh->modify_transient( $tr3 );
$results['no_downgrade'] = ! isset( $out3->response['wp-sitemap-control/wp-sitemap-control.php'] );

// 4. modify_transient: empty checked list -> untouched
$tr4 = new stdClass();
$tr4->checked = array();
$out4 = $gh->modify_transient( $tr4 );
$results['untouched_when_no_checked'] = empty( $out4->response );

// 5. plugin_popup: wrong action passes through
$gh5  = make_github( $repo );
$sent = (object) array( 'x' => 1 );
$results['popup_wrong_action_passthrough'] = ( $gh5->plugin_popup( $sent, 'query_plugins', (object) array( 'slug' => 'wp-sitemap-control' ) ) === $sent );

// 6. plugin_popup: wrong slug passes through
$results['popup_wrong_slug_passthrough'] = ( $gh5->plugin_popup( $sent, 'plugin_information', (object) array( 'slug' => 'other-plugin' ) ) === $sent );

// 7. plugin_popup: matching slug returns populated object
$popup = $gh5->plugin_popup( null, 'plugin_information', (object) array( 'slug' => 'wp-sitemap-control' ) );
$results['popup_data'] = array(
	'is_object'    => is_object( $popup ),
	'version'      => $popup->version ?? null,
	'download'     => $popup->download_link ?? null,
	'has_sections' => isset( $popup->sections ),
);

// 8. install_update: ignores upgrades of other plugins
$GLOBALS['test']['active_plugin'] = true;
$fs            = new Test_Filesystem();
$GLOBALS['wp_filesystem'] = $fs;
$gh8           = new Github();
$result8       = $gh8->install_update( false, array( 'plugin' => 'other/other.php' ), array( 'destination' => '/wp-content/plugins/other-tmp' ) );
$results['install_ignores_other_plugins'] = array(
	'destination_untouched' => '/wp-content/plugins/other-tmp' === $result8['destination'],
	'no_move'               => empty( $fs->moves ),
	'no_reactivation'       => empty( $GLOBALS['test']['activations'] ),
);

// 9. install_update: processes its own upgrade
// The class renames the destination to the real plugin directory, which in
// this checkout is the repo root name (basename of dirname(__DIR__, 3)).
$expected_dir_name = basename( dirname( __DIR__, 2 ) );
$fs9 = new Test_Filesystem();
$GLOBALS['wp_filesystem'] = $fs9;
$gh9 = new Github();
$result9 = $gh9->install_update(
	false,
	array( 'plugin' => 'wp-sitemap-control/wp-sitemap-control.php' ),
	array( 'destination' => '/wp-content/plugins/wp-sitemap-control-tmp' )
);
$moved  = $fs9->moves[0] ?? array( '', '' );
$results['install_own_upgrade'] = array(
	'expected_dir_name' => $expected_dir_name,
	'moved_from_tmp'    => false === strpos( $moved[0], 'wp-sitemap-control-tmp' ) ? 'unexpected' : true,
	'moved_to'          => $moved[1],
	'destination_fixed' => '/wp-content/plugins/' . $expected_dir_name === $result9['destination'],
	'reactivated'       => array( 'wp-sitemap-control/wp-sitemap-control.php' ) === $GLOBALS['test']['activations'],
);

// 10. constructor registers the expected hooks
$hooks_before = count( $GLOBALS['test']['hooks'] );
new Github();
$registered = array_slice( $GLOBALS['test']['hooks'], $hooks_before );
$results['hooks_registered'] = array(
	'count'      => count( $registered ),
	'upgrader'   => in_array( 'upgrader_post_install', array_column( array_column( $registered, 1 ), 0 ), true ),
	'transient'  => in_array( 'pre_set_site_transient_update_plugins', array_column( array_column( $registered, 1 ), 0 ), true ),
	'plugins_api'=> in_array( 'plugins_api', array_column( array_column( $registered, 1 ), 0 ), true ),
);

echo json_encode( $results, JSON_PRETTY_PRINT );
