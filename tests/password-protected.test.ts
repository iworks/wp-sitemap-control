/**
 * Password-protected exclusion counter tests (bun test, runtime).
 *
 * Exercises the password-protected exclusion and the Site Health
 * counters through the PUBLIC API (the debug_information filter) via
 * WP-CLI against the local WordPress install, covering:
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
	test("counter states: 0 / some / only-pw / mixed, with option on and off", () => {
		/**
		 * The scenario runs inside a single `wp eval-file` call so the
		 * fixture posts live only for its duration. It reads the Site
		 * Health counters through the debug_information filter (the
		 * public contract shared with `wp sitemap-control status`) and
		 * prints one JSON object; assertions happen here.
		 */
		const php = `<?php
do_action( 'init' );
$o = sitemap_control_get_options_object();

function wpsmc_test_fields() {
	$s = apply_filters( 'debug_information', array() );
	$fields = array();
	foreach ( $s['sitemap-control']['fields'] as $f ) {
		$fields[ $f['label'] ] = (string) $f['value'];
	}
	return $fields;
}

$out = array();

// --- option OFF -> Disabled
$o->update_option( 'exclude_password_protected', 0 );
$out['off'] = wpsmc_test_fields()['Password protected entries excluded'];

// --- option ON; clean up fixtures leaked by interrupted runs first
$o->update_option( 'exclude_password_protected', 1 );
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

$fields          = wpsmc_test_fields();
$baseline_pw     = (int) $fields['Password protected entries excluded'];
$baseline_excl   = (int) $fields['Entries excluded'];

$mk = array(
	'post_type'    => 'post',
	'post_status'  => 'publish',
	'post_title'   => 'wpsmc-test',
	'post_content' => 'x',
);

// only password protected entries added, one at a time
$pw1 = wp_insert_post( array_merge( $mk, array( 'post_password' => 'a' ) ) );
$pw2 = wp_insert_post( array_merge( $mk, array( 'post_password' => 'b' ) ) );
$fields = wpsmc_test_fields();
$out['after_two'] = (int) $fields['Password protected entries excluded'] - $baseline_pw;

// a regular entry must not affect the pw counter
$norm = wp_insert_post( $mk );
$fields = wpsmc_test_fields();
$out['after_regular'] = (int) $fields['Password protected entries excluded'] - $baseline_pw;

// mixed entry (pw + exclude meta): counted by the pw counter...
$both = wp_insert_post( array_merge( $mk, array( 'post_password' => 'c' ) ) );
$fields = wpsmc_test_fields();
$out['after_mixed'] = (int) $fields['Password protected entries excluded'] - $baseline_pw;

// ...and by the meta-flag counter (its count grows by 1)
$fields = wpsmc_test_fields();
$excl_before = (int) $fields['Entries excluded'];
update_post_meta( $both, '__wpsmc_include', 'exclude' );
delete_transient( 'wpsmc_excluded_post_ids' );
$fields = wpsmc_test_fields();
$out['meta_flag_delta'] = (int) $fields['Entries excluded'] - $excl_before;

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
