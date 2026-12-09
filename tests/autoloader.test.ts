/**
 * Autoloader consistency tests (bun test).
 *
 * Regression guard for the class loader in class-wp-sitemap-control.php:
 * file names use dashes (class-iworks-wp-sitemap-control-search-engines.php)
 * but class names use underscores. The loader must convert them, otherwise
 * `new iworks_wp_sitemap_control_search-engines()` fatals at runtime.
 *
 * Static checks mirroring the loader logic — the Bun suite does not execute
 * plugin PHP, so this is the next-best faithful proxy for a runtime call.
 *
 * Run: bun test
 */

import { readFileSync, existsSync } from "node:fs";
import path from "node:path";
import { describe, expect, test } from "bun:test";

const ROOT = path.resolve(import.meta.dir, "..");
const MAIN = "includes/iworks/class-wp-sitemap-control.php";

const file = (rel: string) => readFileSync(path.join(ROOT, rel), "utf8");

describe("class autoloader", () => {
	test("loader converts dashes to underscores when composing class names", () => {
		const main = file(MAIN);
		expect(main).toMatch(
			/preg_replace\(\s*'\/-\/'\s*,\s*'_'\s*,\s*\$class\s*\)/,
		);
	});

	test("every registered class slug maps to an existing file declaring the underscored class", () => {
		const main = file(MAIN);
		// Extract the $classes = array( ... ); list from the loader.
		const listMatch = /\$classes\s*=\s*array\(([^;]*?)\);/.exec(main);
		expect(listMatch).not.toBeNull();
		const slugs = [...listMatch![1].matchAll(/'([^']+)'/g)].map(
			(m) => m[1],
		);
		expect(slugs.length).toBeGreaterThan(0);

		for (const slug of slugs) {
			const rel = `includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-${slug}.php`;
			expect(existsSync(path.join(ROOT, rel))).toBe(true);

			const expected = `class iworks_wp_sitemap_control_${slug.replace(/-/g, "_")}`;
			expect(file(rel)).toContain(expected);
		}
	});

	test("base class declares every property its subclasses access", () => {
		const base = file("includes/iworks/class-wp-sitemap-control-base.php");
		// check_option_object() lives in the base; the property it touches
		// must be declared there too, otherwise subclasses (which do not
		// redeclare it) trigger "Undefined property" warnings.
		expect(base).toMatch(/protected\s+\$options\s*;/);
		for (const slug of ["github", "taxonomies", "search-engines"]) {
			const rel = `includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-${slug}.php`;
			const src = file(rel);
			if (/\$this->options/.test(src)) {
				const declaresOwn = /protected\s+\$options\s*;/.test(src);
				// Either the class declares it or inherits it from base.
				expect(declaresOwn || /protected\s+\$options\s*;/.test(base)).toBe(true);
			}
		}
	});
});
