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
	"uninstall.php",
	"etc/options.php",
	"includes/iworks/class-wp-sitemap-control-base.php",
	"includes/iworks/class-wp-sitemap-control.php",
	"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-github.php",
	"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-taxonomies.php",
	"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-search-engines.php",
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
// Bulk exclusion (list tables)
// ---------------------------------------------------------------------------

describe("bulk exclusion", () => {
	const main = () => src("includes/iworks/class-wp-sitemap-control.php");
	const tax = () =>
		src("includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-taxonomies.php");

	test("post bulk handler checks edit_post per ID before writing meta", () => {
		const body = functionBody(main(), "handle_bulk_actions");
		expect(body).toMatch(/current_user_can\(\s*'edit_post',\s*\$post_id\s*\)/);
		expect(body.indexOf("current_user_can")).toBeLessThan(body.indexOf("update_post_meta"));
		expect(body).toContain("absint");
	});

	test("post bulk actions only process known slugs", () => {
		const body = functionBody(main(), "handle_bulk_actions");
		expect(body).toMatch(/in_array\(\s*\$doaction,\s*array\(\s*'wpsmc_exclude',\s*'wpsmc_include'/);
	});

	test("quick edit reuses the metabox nonce and meta name", () => {
		const body = functionBody(main(), "quick_edit_box");
		expect(body).toContain("add_nonce");
		expect(body).toContain("esc_attr( $this->meta_name )");
	});

	test("quick edit renders only for enabled post types", () => {
		const body = functionBody(main(), "quick_edit_box");
		expect(body).toContain("get_bulk_post_types");
	});

	test("column output is escaped and exposes the value for quick edit", () => {
		const body = functionBody(main(), "column_content");
		expect(body).toContain("esc_attr( $value )");
		expect(body).toContain("esc_html(");
		expect(body).toContain("wpsmc-value");
	});

	test("bulk result notice reads the count via filter_input and escapes output", () => {
		const body = functionBody(main(), "admin_notice_bulk");
		expect(body).toContain("filter_input( INPUT_GET, 'wpsmc_bulk', FILTER_VALIDATE_INT )");
		expect(body).toContain("esc_html");
	});

	test("term bulk handler checks edit_term per ID and uses term meta", () => {
		const body = functionBody(tax(), "handle_term_bulk_actions");
		expect(body).toMatch(/current_user_can\(\s*'edit_term',\s*\$term_id\s*\)/);
		expect(body.indexOf("current_user_can")).toBeLessThan(body.indexOf("update_term_meta"));
		expect(body).toContain("absint");
	});

	test("term bulk actions only process known slugs", () => {
		const body = functionBody(tax(), "handle_term_bulk_actions");
		expect(body).toMatch(
			/in_array\(\s*\$doaction,\s*array\(\s*'wpsmc_exclude_term',\s*'wpsmc_include_term'/,
		);
	});

	test("post row action link is nonced, capability-gated, and escaped", () => {
		const body = functionBody(main(), "add_row_actions");
		expect(body).toMatch(/current_user_can\(\s*'edit_post',\s*\$post->ID\s*\)/);
		expect(body).toContain("wp_nonce_url");
		expect(body).toContain("esc_url");
		expect(body).toContain("get_bulk_post_types");
	});

	test("post row-action handler verifies nonce and capability before meta write", () => {
		const body = functionBody(main(), "handle_post_row_action");
		expect(body.indexOf("check_admin_referer")).toBeLessThan(body.indexOf("update_post_meta"));
		expect(body).toMatch(/current_user_can\(\s*'edit_post',\s*\$post_id\s*\)/);
		expect(body).toContain("wp_safe_redirect");
	});

	test("term row-action handler verifies nonce, taxonomy allowlist, and capability", () => {
		const body = functionBody(tax(), "handle_term_row_action");
		expect(body.indexOf("check_admin_referer")).toBeLessThan(body.indexOf("update_term_meta"));
		expect(body).toContain("get_available_taxonomies");
		expect(body).toMatch(/current_user_can\(\s*'edit_term',\s*\$term_id\s*\)/);
		expect(body).toContain("sanitize_key");
		expect(body).toContain("wp_safe_redirect");
	});
});

// ---------------------------------------------------------------------------
// Search-engine integration: robots.txt + IndexNow
// ---------------------------------------------------------------------------

describe("search engines: robots.txt + IndexNow", () => {
	const se = () =>
		src("includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-search-engines.php");

	test("robots.txt line is added via the core robots_txt filter, public sites only", () => {
		expect(se()).toContain("add_filter( 'robots_txt'");
		const body = functionBody(se(), "robots_txt");
		expect(body.indexOf("$public")).toBeLessThan(body.indexOf("home_url"));
		expect(body).toContain("wp-sitemap.xml");
	});

	test("IndexNow requests are safe, timed, and allowlisted to the endpoint host", () => {
		const file = se();
		expect(file).toContain("wp_safe_remote_post");
		expect(file).not.toMatch(/(?<!safe_)wp_remote_post/);
		expect(file).toContain("api.indexnow.org");
		expect(functionBody(se(), "submit_queue")).toContain("'timeout'");
	});

	test("the key file is served only on an exact, constant-time key match", () => {
		const body = functionBody(se(), "serve_key_file");
		expect(body).toContain("hash_equals");
		expect(body).toContain("exit");
	});

	test("the stored key format is validated before use", () => {
		const body = functionBody(se(), "get_key");
		expect(body).toMatch(/\[0-9A-Za-z-\]\{8,128\}/);
		expect(body).toContain("wp_generate_password");
	});

	test("only this site's URLs are queued and submitted", () => {
		const queue = functionBody(se(), "queue");
		expect(queue).toContain("strpos( $url, $home )");
		const submit = functionBody(se(), "submit_queue");
		expect(submit).toContain("strpos( $url, $home )");
	});

	test("cron submissions are batched via a single scheduled event", () => {
		const file = se();
		expect(file).toContain("wp_schedule_single_event");
		expect(file).toContain("wpsmc_indexnow_submit");
	});

	test("new options have sanitize callbacks", () => {
		const file = src("etc/options.php");
		for (const name of ["robots_txt_sitemap", "indexnow"]) {
			const index = file.indexOf(`'name'              => '${name}'`);
			expect(index).toBeGreaterThan(-1);
			const chunk = file.slice(index, index + 300);
			expect(chunk).toContain("'sanitize_callback' => 'absint'");
		}
	});
});

// ---------------------------------------------------------------------------
// Include/exclude fields: full security sweep
// ---------------------------------------------------------------------------

describe("include/exclude fields security sweep", () => {
	const main = () => src("includes/iworks/class-wp-sitemap-control.php");
	const tax = () =>
		src("includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-taxonomies.php");

	test("every accepted value comes from the allowlist regex", () => {
		const body = functionBody(main(), "sanitize_include_exclude_value");
		expect(body).toMatch(/\^\(include\|exclude\)\$/);
		expect(body).toContain("return 'include'"); // empty/invalid fall back to default
	});

	test("posts: all write paths store only allowlisted values", () => {
		// metabox save: sanitized before write
		const save = functionBody(main(), "save_data");
		expect(save.indexOf("sanitize_include_exclude_value")).toBeLessThan(
			save.indexOf("update_single_post_meta"),
		);
		// bulk handler: literal 'exclude' only, include deletes the meta
		const bulk = functionBody(main(), "handle_bulk_actions");
		expect(bulk).toContain("update_post_meta( $post_id, $this->meta_name, 'exclude' )");
		expect(bulk).toContain("delete_post_meta( $post_id, $this->meta_name )");
		// row-action toggle: writes via the same sanitized reader
		const toggle = functionBody(main(), "handle_post_row_action");
		expect(toggle).toContain("get_include_exclude_value_by_post_meta");
	});

	test("terms: all write paths store only allowlisted values", () => {
		// term form save: literal '1' or delete
		const save = functionBody(tax(), "save_taxonomy_meta");
		expect(save).toContain("update_term_meta( $term_id, $this->exclude_meta_key, '1' )");
		expect(save).toContain("delete_term_meta( $term_id, $this->exclude_meta_key )");
		// bulk handler: same literals
		const bulk = functionBody(tax(), "handle_term_bulk_actions");
		expect(bulk).toContain("update_term_meta( $term_id, $this->exclude_meta_key, '1' )");
		expect(bulk).toContain("delete_term_meta( $term_id, $this->exclude_meta_key )");
	});

	test("every include/exclude write handler checks a capability", () => {
		for (const [file, fn, cap] of [
			[main(), "save_data", "edit_post"],
			[main(), "handle_bulk_actions", "edit_post"],
			[main(), "handle_post_row_action", "edit_post"],
			[tax(), "save_taxonomy_meta", "edit_term"],
			[tax(), "handle_term_bulk_actions", "edit_term"],
			[tax(), "handle_term_row_action", "edit_term"],
		] as const) {
			expect(functionBody(file, fn)).toMatch(new RegExp(`current_user_can\\(\\s*'${cap}'`));
		}
	});

	test("every include/exclude write handler verifies a nonce (bulk delegates to core)", () => {
		expect(functionBody(main(), "save_data")).toContain("check_nonce");
		expect(functionBody(main(), "handle_post_row_action")).toContain(
			"check_admin_referer( 'wpsmc_toggle_post' )",
		);
		const save = functionBody(tax(), "save_taxonomy_meta");
		expect(save).toContain("wp_verify_nonce");
		expect(save).toContain("sanitize_text_field( wp_unslash(");
		expect(functionBody(tax(), "handle_term_row_action")).toContain(
			"check_admin_referer( 'wpsmc_toggle_term' )",
		);
		// bulk handlers rely on core's bulk-posts / bulk-tags checks: documented
		expect(main()).toContain("`bulk-posts` nonce");
		expect(tax()).toContain("`bulk-tags` nonce");
	});

	test("the nonce is verified before any meta write in every handler", () => {
		const save = functionBody(main(), "save_data");
		expect(save.indexOf("check_nonce")).toBeLessThan(save.indexOf("update_single_post_meta"));
		const termSave = functionBody(tax(), "save_taxonomy_meta");
		expect(termSave.indexOf("wp_verify_nonce")).toBeLessThan(termSave.indexOf("update_term_meta"));
		const postToggle = functionBody(main(), "handle_post_row_action");
		expect(postToggle.indexOf("check_admin_referer")).toBeLessThan(
			postToggle.indexOf("update_post_meta"),
		);
		const termToggle = functionBody(tax(), "handle_term_row_action");
		expect(termToggle.indexOf("check_admin_referer")).toBeLessThan(
			termToggle.indexOf("update_term_meta"),
		);
	});

	test("the metabox meta name is always escaped when printed", () => {
		const box = functionBody(main(), "meta_box_html");
		expect((box.match(/esc_attr\( \$this->meta_name \)/g) ?? []).length).toBe(2);
		expect((box.match(/checked\(/g) ?? []).length).toBe(2);
		const quickEdit = functionBody(main(), "quick_edit_box");
		expect(quickEdit).toContain("esc_attr( $this->meta_name )");
	});

	test("include/exclude state columns and row actions escape their output", () => {
		const column = functionBody(main(), "column_content");
		expect(column).toContain("esc_attr( $value )");
		expect(column).toContain("esc_html(");
		for (const [file, fn] of [
			[main(), "add_row_actions"],
			[tax(), "add_term_row_actions"],
		] as const) {
			const body = functionBody(file, fn);
			expect(body).toContain("esc_url( $url )");
			expect(body).toContain("esc_html(");
		}
		const termColumn = functionBody(tax(), "manage_term_column");
		expect((termColumn.match(/esc_attr__/g) ?? []).length).toBe(2);
	});

	test("meta names are prefixed via sanitize_title, keys are constants", () => {
		const base = src("includes/iworks/class-wp-sitemap-control-base.php");
		expect(functionBody(base, "get_meta_name")).toContain("sanitize_title");
		expect(main()).toContain("get_meta_name( $this->options->get_option_name( 'include' ) )");
		expect(tax()).toContain("$exclude_meta_key = 'exclude_from_sitemap'");
		expect(tax().match(/exclude_meta_key\s*=/g) ?? []).toHaveLength(1); // never overwritten
	});

	test("direct $_POST reads are unslashed and sanitized", () => {
		const termSave = functionBody(tax(), "save_taxonomy_meta");
		expect(termSave).toMatch(
			/sanitize_text_field\( wp_unslash\( \$_POST\[ \$this->nonce_name \] \) \)/,
		);
		// and nowhere else in plugin-owned code is $_POST value read raw
		// (isset() presence checks are fine - the value is never consumed)
		for (const rel of SOURCES) {
			const file = src(rel);
			const reads = (file.match(/(?<!isset\( )\$_POST\[[^\]]*\]/g) ?? []);
			for (const occurrence of reads) {
				expect(file).toContain(`sanitize_text_field( wp_unslash( ${occurrence} ) )`);
			}
		}
	});

	test("no raw GET/REQUEST superglobals in include/exclude sources", () => {
		for (const rel of SOURCES) {
			expect(src(rel)).not.toMatch(/\$_(GET|REQUEST)\[/);
		}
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
			// uninstall.php is guarded by the core WP_UNINSTALL_PLUGIN constant.
			expect(/ABSPATH|WPINC|WP_UNINSTALL_PLUGIN/.test(file)).toBe(true);
		}
	});

	test("options carry sanitize callbacks", () => {
		const file = src("etc/options.php");
		const checkboxes = file.match(/'type'\s*=>\s*'checkbox'/g) ?? [];
		const sanitizers = file.match(/'sanitize_callback'/g) ?? [];
		expect(sanitizers.length).toBeGreaterThanOrEqual(checkboxes.length);
	});
});
