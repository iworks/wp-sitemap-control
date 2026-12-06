/**
 * Behavioral tests for the GitHub updater class (bun test).
 *
 * The class is PHP, so the suite shells out to `php` running
 * tests/fixtures/github-class-test.php, which loads the real class with a
 * stubbed WordPress layer (no HTTP, no database) and prints a JSON result
 * map. Skipped when PHP is not available.
 *
 * Run: bun test
 */

import { describe, expect, test } from "bun:test";
import path from "node:path";

const FIXTURE = path.join(import.meta.dir, "fixtures", "github-class-test.php");

const phpAvailable = Bun.which("php") !== null;

describe.skipIf(!phpAvailable)("GitHub updater (behavioral, via PHP)", () => {
	let results: Record<string, any>;

	test("fixture runs and emits valid JSON", () => {
		const proc = Bun.spawnSync(["php", FIXTURE]);
		expect(proc.exitCode).toBe(0);
		const stderr = proc.stderr.toString().trim();
		expect(stderr).toBe("");
		results = JSON.parse(proc.stdout.toString());
	});

	test("newer GitHub release offers an update", () => {
		const r = results.update_offered;
		expect(r.offered).toBe(true);
		expect(r.version).toBe("v1.3.0");
		expect(r.package).toContain("zipball");
		expect(r.slug_trunk).toBe("wp-sitemap-control");
	});

	test("no update offered when local version matches", () => {
		expect(results.no_update_when_current).toBe(true);
	});

	test("no downgrade when local version is newer", () => {
		expect(results.no_downgrade).toBe(true);
	});

	test("transient untouched when nothing was checked", () => {
		expect(results.untouched_when_no_checked).toBe(true);
	});

	test("plugin_popup passes through on wrong action", () => {
		expect(results.popup_wrong_action_passthrough).toBe(true);
	});

	test("plugin_popup passes through on wrong slug", () => {
		expect(results.popup_wrong_slug_passthrough).toBe(true);
	});

	test("plugin_popup returns populated details for this plugin", () => {
		const r = results.popup_data;
		expect(r.is_object).toBe(true);
		expect(r.version).toBe("v1.3.0");
		expect(r.download).toContain("browser_download_url".slice(0, 0) || "releases/download");
		expect(r.has_sections).toBe(true);
	});

	test("install_update ignores other plugins' upgrades", () => {
		const r = results.install_ignores_other_plugins;
		expect(r.destination_untouched).toBe(true);
		expect(r.no_move).toBe(true);
		expect(r.no_reactivation).toBe(true);
	});

	test("install_update fixes destination and reactivates its own upgrade", () => {
		const r = results.install_own_upgrade;
		expect(r.moved_from_tmp).toBe(true);
		expect(r.moved_to).toBe(`/wp-content/plugins/${r.expected_dir_name}`);
		expect(r.destination_fixed).toBe(true);
		expect(r.reactivated).toBe(true);
	});

	test("constructor registers updater hooks", () => {
		const r = results.hooks_registered;
		expect(r.count).toBe(4); // 1 action (init) + 3 filters
		expect(r.upgrader).toBe(true);
		expect(r.transient).toBe(true);
		expect(r.plugins_api).toBe(true);
	});
});
