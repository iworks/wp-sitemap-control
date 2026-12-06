/**
 * Build pipeline unit tests (bun test).
 *
 * Run: bun test
 *
 * Note: importing build.ts must NOT execute build tasks — task execution is
 * guarded by `import.meta.main`.
 */

import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { afterEach, beforeEach, describe, expect, test } from "bun:test";
import {
	indexGuard,
	replaceContent,
	resolveExcludes,
	verifyStage,
} from "../build.ts";

let workDir: string;

beforeEach(() => {
	// fresh per-test workspace; never a hardcoded /tmp path
	workDir = mkdtempSync(path.join(tmpdir(), "wpsmc-test-"));
});

afterEach(() => {
	rmSync(workDir, { recursive: true, force: true });
});

// ---------------------------------------------------------------------------
// Placeholder substitution
// ---------------------------------------------------------------------------

describe("replaceContent", () => {
	test("replaces plugin metadata placeholders", () => {
		const input = [
			" * Plugin Name:       PLUGIN_TITLE",
			" * Description:       PLUGIN_DESCRIPTION",
			" * Version:           PLUGIN_VERSION",
			" * Requires at least: PLUGIN_REQUIRES_WORDPRESS",
			" * Requires PHP:      PLUGIN_REQUIRES_PHP",
		].join("\n");
		const output = replaceContent(input);
		expect(output).toContain("Plugin Name:       Sitemap Control");
		expect(output).toContain("Version:           1.");
		expect(output).toContain("Requires at least: 6.0");
		expect(output).toContain("Requires PHP:      8.0");
	});

	test("replaces Version: header line", () => {
		expect(replaceContent("Version: 0.0-dev")).toMatch(/^Version: \d+\.\d+\.\d+$/);
	});

	test("replaces tagline and tested-up-to", () => {
		const output = replaceContent("PLUGIN_TAGLINE\nTested up to: PLUGIN_TESTED_WORDPRESS");
		expect(output).not.toContain("PLUGIN_TAGLINE");
		expect(output).toContain("Tested up to: 7.");
	});

	test("replaces text-domain placeholders", () => {
		expect(replaceContent("load_plugin_textdomain( 'IWORKS_RATE_TEXTDOMAIN' )")).toContain(
			"load_plugin_textdomain( 'wp-sitemap-control' )",
		);
	});

	test("replaces URL placeholders", () => {
		const output = replaceContent("PLUGIN_URI PLUGIN_URL PLUGIN_GITHUB_WEBSITE");
		expect(output).toContain("http://iworks.pl/iw_plugin/wp-sitemap-control/");
		expect(output).toContain("https://github.com/iworks/wp-sitemap-control");
	});

	test("is idempotent for already-substituted content", () => {
		const once = replaceContent("Version: PLUGIN_VERSION — PLUGIN_TITLE");
		const twice = replaceContent(once);
		expect(twice).toBe(once);
	});

	test("leaves content without placeholders untouched", () => {
		const plain = "<?php\n// Silence is golden.\n";
		expect(replaceContent(plain)).toBe(plain);
	});
});

// ---------------------------------------------------------------------------
// Per-target staging excludes
// ---------------------------------------------------------------------------

describe("resolveExcludes", () => {
	test("wp.org build excludes the GitHub updater class", () => {
		const excludes = resolveExcludes("wporg");
		expect(
			excludes.some((e) => e.includes("class-iworks-wp-sitemap-control-github.php")),
		).toBe(true);
	});

	test("wp.org build excludes po/mo sources", () => {
		const excludes = resolveExcludes("wporg");
		expect(excludes).toContain("languages/*.po");
		expect(excludes).toContain("languages/*.mo");
	});

	test("wp.org build keeps readme.txt", () => {
		expect(resolveExcludes("wporg")).not.toContain("readme.txt");
	});

	test("GitHub build excludes readme.txt", () => {
		expect(resolveExcludes("github")).toContain("readme.txt");
	});

	test("GitHub build keeps the GitHub updater class", () => {
		const excludes = resolveExcludes("github");
		expect(
			excludes.some((e) => e.includes("class-iworks-wp-sitemap-control-github.php")),
		).toBe(false);
	});

	test("both targets exclude VCS files and dev assets", () => {
		for (const target of ["wporg", "github"] as const) {
			const excludes = resolveExcludes(target);
			expect(excludes).toContain("**/.git/**");
			expect(excludes).toContain("**/.github/**");
			expect(excludes).toContain("**/package.json");
			expect(excludes).toContain("**/node_modules/**");
			expect(excludes).toContain("**/README.md");
			expect(excludes).toContain("**/LICENSE*");
			// tooling configs must never ship
			expect(excludes).toContain("**/bunfig.toml");
			expect(excludes).toContain("**/bun.lock");
			expect(excludes).toContain("**/build.ts");
			expect(excludes).toContain("**/tests/**");
		}
	});
});

// ---------------------------------------------------------------------------
// index.php guards
// ---------------------------------------------------------------------------

describe("indexGuard", () => {
	test("adds a guard to the root and every nested directory", () => {
		mkdirSync(path.join(workDir, "assets", "deep", "nested"), { recursive: true });
		mkdirSync(path.join(workDir, "languages"), { recursive: true });
		writeFileSync(path.join(workDir, "plugin.php"), "<?php // plugin\n");

		indexGuard(workDir);

		const dirs = ["", "assets", "assets/deep", "assets/deep/nested", "languages"];
		for (const dir of dirs) {
			const guard = readFileSync(path.join(workDir, dir, "index.php"), "utf8");
			expect(guard).toContain("Silence is golden");
		}
	});

	test("does not overwrite an existing guard", () => {
		const existing = "<?php\n// Custom guard.\n";
		writeFileSync(path.join(workDir, "index.php"), existing);

		indexGuard(workDir);

		expect(readFileSync(path.join(workDir, "index.php"), "utf8")).toBe(existing);
	});

	test("handles an empty directory tree", () => {
		expect(() => indexGuard(workDir)).not.toThrow();
		expect(readFileSync(path.join(workDir, "index.php"), "utf8")).toContain(
			"Silence is golden",
		);
	});
});

// ---------------------------------------------------------------------------
// Placeholder-leak detection (via replaceContent round-trip contract)
// ---------------------------------------------------------------------------

describe("placeholder substitution completeness", () => {
	const SHIPPED_TOKENS = [
		"PLUGIN_TITLE",
		"PLUGIN_VERSION",
		"PLUGIN_DESCRIPTION",
		"PLUGIN_TAGLINE",
		"PLUGIN_REQUIRES_WORDPRESS",
		"PLUGIN_REQUIRES_PHP",
		"PLUGIN_TESTED_WORDPRESS",
		"PLUGIN_NAME",
		"AUTHOR_NAME",
		"AUTHOR_URI",
		"IWORKS_RATE_TEXTDOMAIN",
		"IWORKS_OPTIONS_TEXTDOMAIN",
		"BUILDTIME",
		"BUILDTIMESTAMP",
	];

	test("every shipped placeholder token is substituted", () => {
		for (const token of SHIPPED_TOKENS) {
			expect(replaceContent(token)).not.toBe(token);
		}
	});

	test("placeholder substitution produces no residual tokens", () => {
		const sample = SHIPPED_TOKENS.map((t) => `${t} ${t}`).join("\n");
		expect(replaceContent(sample)).not.toMatch(
			/\b(PLUGIN_[A-Z_]+|AUTHOR_(?:NAME|URI|URL)|IWORKS_(?:RATE|OPTIONS)_TEXTDOMAIN|BUILDTIME(?:STAMP)?)\b/,
		);
	});
});

// ---------------------------------------------------------------------------
// Git-artifact verification
// ---------------------------------------------------------------------------

describe("verifyStage", () => {
	test("passes on a clean tree", () => {
		writeFileSync(path.join(workDir, "plugin.php"), "<?php\n");
		expect(() => verifyStage(workDir)).not.toThrow();
	});

	test("fails when .git directory is present", () => {
		mkdirSync(path.join(workDir, ".git", "objects"), { recursive: true });
		expect(() => verifyStage(workDir)).toThrow(/git artifacts/);
	});

	test("fails on nested .gitignore (vendored checkout)", () => {
		mkdirSync(path.join(workDir, "vendor", "lib"), { recursive: true });
		writeFileSync(path.join(workDir, "vendor", "lib", ".gitignore"), "x\n");
		expect(() => verifyStage(workDir)).toThrow(/git artifacts/);
	});

	test("fails on leftover patch files", () => {
		writeFileSync(path.join(workDir, "foo.php.orig"), "x\n");
		expect(() => verifyStage(workDir)).toThrow(/git artifacts/);
	});
});
