/**
 * WP-CLI command tests (bun test, runtime).
 *
 * Exercises the `wp sitemap-control` commands against the local
 * WordPress install:
 *
 *  - status: renders the configuration/state table
 *  - flush-cache: succeeds
 *  - exclude <id>: sets the meta flag, reports success
 *  - include <id>: clears the meta flag, reports success
 *  - exclude <nonexistent>: skipped with a warning, not a fatal
 *
 * The suite is static-only elsewhere; this test SKIPS when the `wp`
 * binary or the local install is unavailable (e.g. CI), per the
 * cross-platform tests rules.
 *
 * Run: bun test
 */

import { execFileSync, spawnSync } from "node:child_process";
import { mkdtempSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { describe, expect, test } from "bun:test";

const WP = process.env.HOME ? `${process.env.HOME}/bin/wp` : "wp";
const WP_DIR = "/var/virtuals/wordpress";

let wpAvailable = false;
try {
	execFileSync(WP, ["core", "version"], { cwd: WP_DIR, timeout: 30_000, stdio: "pipe" });
	wpAvailable = true;
} catch {
	wpAvailable = false;
}

/** Run a wp command, returning merged stdout+stderr with deprecation noise filtered. */
function wp(args: string[]): string {
	const run = spawnSync(WP, args, {
		cwd: WP_DIR,
		timeout: 60_000,
		encoding: "utf8",
	});
	return `${run.stdout ?? ""}\n${run.stderr ?? ""}`
		.split("\n")
		.filter((line) => !line.includes("Deprecated:"))
		.join("\n")
		.trim();
}

describe.skipIf(!wpAvailable)("wp sitemap-control commands", () => {
	const metaKey = "__wpsmc_include";

	test("status renders the configuration and state table", () => {
		const out = wp(["sitemap-control", "status"]);
		expect(out).toContain("Sitemap URL");
		expect(out).toContain("WordPress sitemaps enabled");
		expect(out).toContain("Entries excluded");
		expect(out).toContain("wp-sitemap.xml");
	});

	test(
		"status output matches the Site Health Info section exactly",
		() => {
			/**
			 * The Site Health fields are computed by wp eval using the
			 * plugin's own debug_information filter; the status table
			 * must contain every label with the exact same value.
			 */
			const php = `<?php
do_action( 'init' );
$s = apply_filters( 'debug_information', array() );
$fields = array();
foreach ( $s['sitemap-control']['fields'] as $f ) {
	$fields[ $f['label'] ] = (string) $f['value'];
}
echo json_encode( $fields, JSON_UNESCAPED_UNICODE );
`;
			const dir = mkdtempSync(path.join(tmpdir(), "wpsmc-sh-"));
			const file = path.join(dir, "fields.php");
			writeFileSync(file, php);
			let fields: Record<string, string>;
			try {
				const raw = execFileSync(WP, ["eval-file", file], {
					cwd: WP_DIR,
					timeout: 90_000,
					encoding: "utf8",
				});
				fields = JSON.parse(raw.slice(raw.indexOf("{")));
			} finally {
				rmSync(dir, { recursive: true, force: true });
			}
			expect(Object.keys(fields).length).toBeGreaterThan(0);

			const status = wp(["sitemap-control", "status"]);
			for (const [label, value] of Object.entries(fields)) {
				expect(status).toContain(label);
				// Values are plain strings on both sides; compare the
				// whole "label<TAB>value" row.
				expect(status).toContain(`${label}\t${value}`);
			}
			// No extra rows beyond the Site Health set.
			const rows = status
				.split("\n")
				.slice(1) // drop the table header
				.filter((line) => line.trim().length > 0);
			expect(rows.length).toBe(Object.keys(fields).length);
		},
		200_000,
	);

	test("flush-cache succeeds", () => {
		const out = wp(["sitemap-control", "flush-cache"]);
		expect(out).toContain("Success");
		expect(out).toContain("flushed");
	});

	test(
		"exclude/include round-trip on a real post; nonexistent ID skipped",
		() => {
			const postId = wp([
				"post",
				"create",
				"--post_title=wpsmc-cli-test",
				"--post_status=publish",
				"--porcelain",
			]).trim();
			expect(Number(postId)).toBeGreaterThan(0);
			try {
				// exclude sets the flag
				let out = wp(["sitemap-control", "exclude", postId]);
				expect(out).toContain("Success: Excluded 1 entry.");
				let meta = "";
				try {
					meta = wp(["post", "meta", "get", postId, metaKey]);
				} catch {
					meta = "";
				}
				expect(meta).toBe("exclude");

				// include clears it
				out = wp(["sitemap-control", "include", postId]);
				expect(out).toContain("Success: Included 1 entry.");
				let metaAfter = "";
				try {
					metaAfter = wp(["post", "meta", "get", postId, metaKey]);
				} catch {
					metaAfter = "";
				}
				expect(metaAfter).toBe("");

				// nonexistent ID: skipped with warning, exit code still success
				out = wp(["sitemap-control", "exclude", "999999999"]);
				expect(out).toContain("Success: Excluded 0 entries.");
				expect(out).toContain("Warning: Skipped (not found): 999999999");
			} finally {
				execFileSync(WP, ["post", "delete", postId, "--force"], {
					cwd: WP_DIR,
					timeout: 60_000,
					encoding: "utf8",
				});
			}
		},
		200_000,
	);
});
