/**
 * Security configuration tests (bun test).
 *
 * Static regression guards: assert that the security controls found during
 * the audit stay in place. These are source-level checks (no WordPress
 * runtime needed); they complement, not replace, runtime security review.
 *
 * Run: bun test
 */

import { readFileSync } from "node:fs";
import path from "node:path";
import { describe, expect, test } from "bun:test";

const ROOT = path.resolve(import.meta.dir, "..");

/** Plugin-owned sources only — vendored iWorks libs are out of scope. */
const SOURCES = [
	"wp-sitemap-control.php",
	"includes/iworks/class-wp-sitemap-control-base.php",
	"includes/iworks/class-wp-sitemap-control.php",
	"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-github.php",
	"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-taxonomies.php",
	"etc/options.php",
];

const src = (rel: string) => readFileSync(path.join(ROOT, rel), "utf8");

/** Extract the body of `function NAME(...)` or `public/private function NAME(...)`. */
function functionBody(file: string, name: string): string {
	const re = new RegExp(
		`(?:function\\s+|->|::)\\s*${name}\\s*\\([^)]*\\)\\s*\\{`,
	);
	const match = re.exec(file);
	expect(match).not.toBeNull();
	// crude brace matching from the function opening
	const start = match!.index + match![0].length;
	let depth = 1;
	let i = start;
	while (depth > 0 && i < file.length) {
		if (file[i] === "{") depth++;
		if (file[i] === "}") depth--;
		i++;
	}
	return file.slice(start, i);
}

// ---------------------------------------------------------------------------
// State-changing handlers: nonce + capability
// ---------------------------------------------------------------------------

describe("term sitemap-exclusion save (CSRF)", () => {
	const taxonomies = () => src("includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-taxonomies.php");

	test("both term forms render a nonce", () => {
		const file = taxonomies();
		expect(functionBody(file, "add_taxonomy_field")).toContain("wp_nonce_field");
		expect(functionBody(file, "edit_taxonomy_field")).toContain("wp_nonce_field");
	});

	test("save handler verifies nonce before writing meta", () => {
		const body = functionBody(taxonomies(), "save_taxonomy_meta");
		const nonceCheck = body.indexOf("wp_verify_nonce");
		const capCheck = body.indexOf("current_user_can");
		const write = body.indexOf("update_term_meta");
		expect(nonceCheck).toBeGreaterThan(-1);
		expect(capCheck).toBeGreaterThan(-1);
		// controls must run before the write
		expect(nonceCheck).toBeLessThan(write);
		expect(capCheck).toBeLessThan(write);
	});

	test("save handler checks edit_term capability for the specific term", () => {
		expect(functionBody(taxonomies(), "save_taxonomy_meta")).toMatch(
			/current_user_can\(\s*'edit_term',\s*\$term_id\s*\)/,
		);
	});

	test("nonce is unslashed and sanitized before verification", () => {
		const body = functionBody(taxonomies(), "save_taxonomy_meta");
		expect(body).toContain("wp_unslash");
		expect(body).toContain("sanitize_text_field");
	});
});

describe("per-post sitemap-exclusion save", () => {
	const main = () => src("includes/iworks/class-wp-sitemap-control.php");

	test("save_data verifies nonce, capability, and skips autosave/revisions", () => {
		const body = functionBody(main(), "save_data");
		expect(body).toContain("DOING_AUTOSAVE");
		expect(body).toContain("wp_is_post_revision");
		expect(body).toContain("check_nonce");
		expect(body).toMatch(/current_user_can\(\s*'edit_post',\s*\$post_id\s*\)/);
	});

	test("meta value is validated against an allowlist", () => {
		const body = functionBody(main(), "sanitize_include_exclude_value");
		expect(body).toMatch(/\^\(include\|exclude\)\$/);
	});

	test("the nonce check verifies before any meta write", () => {
		const body = functionBody(main(), "save_data");
		expect(body.indexOf("check_nonce")).toBeLessThan(
			body.indexOf("update_single_post_meta"),
		);
	});

	test("no duplicate edit_attachment registration (double save)", () => {
		expect((main().match(/edit_attachment/g) ?? []).length).toBe(0);
	});
});

// ---------------------------------------------------------------------------
// Excluded-posts cache (performance)
// ---------------------------------------------------------------------------

describe("excluded-posts lookup cache", () => {
	const main = () => src("includes/iworks/class-wp-sitemap-control.php");

	test("sitemap query-args filter reads from the cache helper, not WP_Query directly", () => {
		const body = functionBody(main(), "filter_wp_sitemaps_posts_query_args");
		expect(body).toContain("get_excluded_post_ids");
		expect(body).not.toContain("new WP_Query");
	});

	test("get_excluded_post_ids caches results, including empty sets", () => {
		const body = functionBody(main(), "get_excluded_post_ids");
		expect(body).toContain("get_transient");
		expect(body).toContain("set_transient");
		expect(body.indexOf("get_transient")).toBeLessThan(body.indexOf("new WP_Query"));
		expect(body.indexOf("array_key_exists")).toBeLessThan(body.indexOf("new WP_Query"));
	});

	test("cache is flushed on post and post-meta changes", () => {
		const file = main();
		for (const hook of ["save_post", "deleted_post", "added_post_meta", "updated_post_meta", "deleted_post_meta"]) {
			expect(file).toContain(`add_action( '${hook}', array( $this, 'flush_excluded_post_ids_cache' )`);
		}
		const body = functionBody(main(), "flush_excluded_post_ids_cache");
		expect(body).toContain("delete_transient");
	});

	test("uninstall removes the cache transient", () => {
		expect(src("uninstall.php")).toContain("delete_transient( 'wpsmc_excluded_post_ids' )");
	});

	test("noindex integration is gated by its option, then a generic filter", () => {
		const body = functionBody(main(), "get_excluded_post_ids");
		expect(body).toContain("should_respect_noindex_integration");
		expect(body).toContain("apply_filters( 'sitemap_control_excluded_post_ids'");
		expect(body.indexOf("should_respect_noindex_integration")).toBeGreaterThan(
			body.indexOf("new WP_Query"),
		);
		expect(body.indexOf("should_respect_noindex_integration")).toBeLessThan(
			body.indexOf("set_transient"),
		);
	});

	test("no SSI class is referenced in plugin-owned code", () => {
		for (const rel of SOURCES) {
			expect(src(rel)).not.toContain("iworks_simple_seo_improvements");
		}
	});

	test("the respect_noindex_ssi option has a sanitize callback", () => {
		const options = src("etc/options.php");
		const entry = options.slice(options.indexOf("'respect_noindex_ssi'"));
		expect(entry).toContain("'sanitize_callback' => 'absint'");
	});
});

// ---------------------------------------------------------------------------
// Output escaping
// ---------------------------------------------------------------------------

describe("output escaping", () => {
	test("wp_head sitemap link escapes title and href", () => {
		const body = functionBody(
			src("includes/iworks/class-wp-sitemap-control.php"),
			"wp_head_add_sitemap",
		);
		expect(body).toContain("esc_attr_x");
		expect(body).toContain("esc_url");
	});

	test("metabox radio inputs escape name attribute and use checked()", () => {
		const body = functionBody(
			src("includes/iworks/class-wp-sitemap-control.php"),
			"meta_box_html",
		);
		expect(body).toContain("esc_attr( $this->meta_name )");
		expect((body.match(/checked\(/g) ?? []).length).toBeGreaterThanOrEqual(2);
	});

	test("no translated string goes into an HTML attribute unescaped", () => {
		// _x( inside a printf attribute position without esc_ wrapper
		for (const rel of SOURCES) {
			const file = src(rel);
			expect(file).not.toMatch(/title="%s"[^)]*[^a-zA-Z0-9_]_x\(/);
		}
	});

	test("github updater escapes URLs it renders", () => {
		const body = functionBody(
			src("includes/iworks/class-wp-sitemap-control.php"),
			"filter_options",
		);
		expect((body.match(/esc_url\(/g) ?? []).length).toBeGreaterThanOrEqual(3);
		expect(body).toContain("esc_html( $url )");
	});
});

// ---------------------------------------------------------------------------
// Remote requests (SSRF surface)
// ---------------------------------------------------------------------------

describe("GitHub updater transport", () => {
	const github = () => src("includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-github.php");

	test("uses wp_safe_remote_get, never bare wp_remote_get", () => {
		const file = github();
		expect(file).toContain("wp_safe_remote_get");
		expect(file).not.toMatch(/(?<!safe_)wp_remote_get/);
	});

	test("request sets an explicit timeout", () => {
		expect(github()).toContain("'timeout'");
	});

	test("update installation is scoped to this plugin only", () => {
		const body = functionBody(github(), "install_update");
		const hookCheck = body.indexOf("hook_extra");
		const move = body.indexOf("->move");
		expect(hookCheck).toBeGreaterThan(-1);
		expect(hookCheck).toBeLessThan(move);
	});

	test("WP_Filesystem is initialized before use", () => {
		const body = functionBody(github(), "install_update");
		expect(body.indexOf("WP_Filesystem")).toBeLessThan(body.indexOf("->move"));
	});
});

// ---------------------------------------------------------------------------
// Dangerous sinks in plugin-owned code
// ---------------------------------------------------------------------------

describe("dangerous sinks", () => {
	test.each(SOURCES)("no eval / base64 exec / unserialize in %s", (rel) => {
		const file = src(rel);
		expect(file).not.toMatch(/\beval\s*\(/);
		expect(file).not.toMatch(/\bcreate_function\s*\(/);
		expect(file).not.toMatch(/\bunserialize\s*\(/);
		expect(file).not.toMatch(/\bbase64_decode\s*\(/);
		expect(file).not.toMatch(/\bsystem\s*\(|\bexec\s*\(|\bshell_exec\s*\(/);
	});

	test.each(SOURCES)("no raw $_GET/$_REQUEST reads in %s", (rel) => {
		expect(src(rel)).not.toMatch(/\$_(GET|REQUEST)\[/);
	});

	test.each(SOURCES)("no direct database queries in %s", (rel) => {
		expect(src(rel)).not.toMatch(/\$wpdb->query|\$wpdb->get_(results|row|var)/);
	});

	test("every $_POST access lives in a nonce-verified handler", () => {
		for (const rel of SOURCES) {
			const file = src(rel);
			for (const match of file.matchAll(/\$_POST\[/g)) {
				// the enclosing function must contain a nonce verification
				const fnStart = file.lastIndexOf("function", match.index);
				const fnBody = file.slice(fnStart, match.index + 500);
				expect(
					/wp_verify_nonce|check_admin_referer|check_ajax_referer|NonceVerification/.test(
						fnBody,
					),
				).toBe(true);
			}
		}
	});
});

// ---------------------------------------------------------------------------
// Bootstrap / plugin header
// ---------------------------------------------------------------------------

describe("bootstrap hardening", () => {
	test("every PHP file guards against direct access", () => {
		for (const rel of SOURCES) {
			const file = src(rel);
			expect(/ABSPATH|WPINC/.test(file)).toBe(true);
		}
	});

	test("options carry sanitize callbacks", () => {
		const file = src("etc/options.php");
		const checkboxes = file.match(/'type'\s*=>\s*'checkbox'/g) ?? [];
		const sanitizers = file.match(/'sanitize_callback'/g) ?? [];
		expect(sanitizers.length).toBeGreaterThanOrEqual(checkboxes.length);
	});
});
