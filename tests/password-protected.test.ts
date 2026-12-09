/**
 * Password-protected exclusion counter tests (bun test, runtime).
 *
 * Exercises sitemap-control's password-protected counter
 * (health module: count_password_protected) and the per-entry
 * excluded counter (count_meta_flag) through WP-CLI against the local
 * WordPress install, covering:
 *
 *  - option off            -> "Disabled"
 *  - zero entries          -> 0 (delta from baseline)
 *  - some entries          -> baseline + n
 *  - only password protected posts added -> count grows per post
 *  - regular entry + password-protected entry together
 *  - entry with exclude meta AND password (counted by both counters)
 *
 * The suite is static-only elsewhere; this test SKIPS when the `wp`
 * binary or the local install is unavailable (e.g. CI), per the
 * cross-platform tests rules.
 *
 * Run: bun test
 */

import { execFileSync } from "node:child_process";
import { mkdtempSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { describe, expect, test } from "bun:test";

const ROOT = path.resolve(import.meta.dir, "..");
const WP = process.env.HOME ? `${process.env.HOME}/bin/wp` : "wp";
const WP_DIR = "/var/virtuals/wordpress";

let wpAvailable = false;
try {
	execFileSync(WP, ["core", "version"], { cwd: WP_DIR, timeout: 30_000, stdio: "pipe" });
	wpAvailable = true;
} catch {
	wpAvailable = false;
}

describe.skipIf(!wpAvailable)("password-protected exclusion counter", () => {
	test(
		"counter states: 0 / some / only-pw / mixed, with option on and off",
		() => {
		/**
		 * The scenario runs inside a single `wp eval-file` call so the
		 * fixture posts live only for its duration. It prints one JSON
		 * object with all measured values; assertions happen here.
		 */
		const php = `<?php
do_action( 'init' );
$o = sitemap_control_get_options_object();
$h = new iworks_wp_sitemap_control_health();
$c = new sitemap_control();

$rm_h = new ReflectionMethod( 'iworks_wp_sitemap_control_health', 'check_option_object' );
$rm_h->setAccessible( true );
$rm_h->invoke( $h );

$rh = new ReflectionMethod( 'iworks_wp_sitemap_control_health', 'count_password_protected' );
$rh->setAccessible( true );

$rm = new ReflectionMethod( 'sitemap_control', 'get_excluded_post_ids' );
$rm->setAccessible( true );

$out = array();

// --- option OFF -> Disabled
$o->update_option( 'exclude_password_protected', 0 );
$out['off'] = $rh->invoke( $h );

// --- baseline with option ON (site may have pre-existing pw posts)
$o->update_option( 'exclude_password_protected', 1 );

// clean up fixtures leaked by previously interrupted runs
$stale = get_posts(
	array(
		'post_type'   => 'post',
		'post_status' => 'any',
		'title'       => 'wpsmc-test',
		'fields'      => 'ids',
		'numberposts' => -1,
	)
);
foreach ( $stale as $pid ) {
	wp_delete_post( $pid, true );
}
delete_transient( 'wpsmc_excluded_post_ids' );

$baseline = (int) $rh->invoke( $h );

$mk = array(
	'post_type'    => 'post',
	'post_status'  => 'publish',
	'post_title'   => 'wpsmc-test',
	'post_content' => 'x',
);
$mk = array(
	'post_type'    => 'post',
	'post_status'  => 'publish',
	'post_title'   => 'wpsmc-test',
	'post_content' => 'x',
);

// only password protected entries added, one at a time
$pw1 = wp_insert_post( array_merge( $mk, array( 'post_password' => 'a' ) ) );
$pw2 = wp_insert_post( array_merge( $mk, array( 'post_password' => 'b' ) ) );
$out['after_two'] = (int) $rh->invoke( $h ) - $baseline;

// a regular entry must not affect the pw counter
$norm = wp_insert_post( $mk );
$out['after_regular'] = (int) $rh->invoke( $h ) - $baseline;

// mixed entry (pw + exclude meta): counted by the pw counter...
$both = wp_insert_post( array_merge( $mk, array( 'post_password' => 'c' ) ) );
$out['after_mixed'] = (int) $rh->invoke( $h ) - $baseline;

// ...and by the meta-flag counter (its post type lookup grows by 1)
update_post_meta( $both, $c->get_meta_name( $o->get_option_name( 'include' ) ), 'exclude' );
delete_transient( 'wpsmc_excluded_post_ids' );
$out['meta_flag_delta'] = (int) $rm->invoke( $c, 'post' ) - $excl_before;

// cleanup
foreach ( array( $pw1, $pw2, $norm, $both ) as $pid ) {
	wp_delete_post( $pid, true );
}
$o->update_option( 'exclude_password_protected', 0 );
delete_transient( 'wpsmc_excluded_post_ids' );

echo json_encode( $out );
`;
		const dir = mkdtempSync(path.join(tmpdir(), "wpsmc-test-"));
		const file = path.join(dir, "scenario.php");
		writeFileSync(file, php);
		try {
			const raw = execFileSync(WP, ["eval-file", file], {
				cwd: WP_DIR,
				timeout: 120_000,
				encoding: "utf8",
			});
			const json = raw.slice(raw.indexOf("{"));
			const out = JSON.parse(json);
			expect(out.off).toBe("Disabled");
			expect(out.after_two).toBe(2);
			expect(out.after_regular).toBe(2);
			expect(out.after_mixed).toBe(3);
			expect(out.meta_flag_delta).toBe(1);
		} finally {
			rmSync(dir, { recursive: true, force: true });
		}
		},
		200_000,
	);
});
