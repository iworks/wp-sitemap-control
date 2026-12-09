/**
 * Bun build pipeline — replaces Gruntfile.js
 *
 * Tasks:
 *   bun run js           concat + minify admin script
 *   bun run i18n         update .pot / .po / .mo
 *   bun run build        wp.org + GitHub release zips
 *   bun run build:wporg  wp.org release zip only
 *   bun run build:github GitHub release zip only
 *   bun run update-libs  refresh vendored iWorks modules from GitHub
 *   bun run plugin-check run WordPress.org Plugin Check on the staged build
 *                        (override the local WP install with WPSMC_LOCAL_WP)
 *
 * Pure Bun/Node: node:fs, node:path, tinyglobby, archiver, fflate.
 */

import { createWriteStream } from "node:fs";
import {
	copyFileSync,
	cpSync,
	existsSync,
	mkdirSync,
	readdirSync,
	readFileSync,
	rmSync,
	statSync,
	writeFileSync,
} from "node:fs";
import path from "node:path";
import { execSync } from "node:child_process";
import { glob, globSync } from "tinyglobby";

const pkg = JSON.parse(readFileSync("package.json", "utf8"));

const SLUG = pkg.name; // wp-sitemap-control
const VERSION = pkg.version;
const TITLE = pkg.title;
const YEAR = new Date().getFullYear();
const NOW = new Date().toISOString();
const TIMESTAMP = Date.now();

/** Chalk-free colored logging. Suppressed during unit tests (WPSMC_QUIET). */
const log = (task: string, msg = "") => {
	if (process.env.WPSMC_QUIET === "1") return;
	console.log(`\x1b[36m${task}\x1b[0m${msg ? `: ${msg}` : ""}`);
};

// ---------------------------------------------------------------------------
// Task: clean (build artifacts)
// ---------------------------------------------------------------------------

function cleanTemp(): void {
	for (const f of globSync(["**/*.tmp", "**/.DS_Store"], { dot: true })) {
		rmSync(f, { force: true });
	}
	log("clean", "temp files");
}

function cleanTarget(target: "wporg" | "github"): void {
	// Remove every staged version, not just the current one, so stale
	// trees from previous builds never leak into releases. A fresh
	// checkout has no release tree yet, so create it on demand.
	const dir = path.join("release", target);
	mkdirSync(dir, { recursive: true });
	for (const entry of readdirSync(dir)) {
		if (entry === `${SLUG}.zip`) continue;
		rmSync(path.join(dir, entry), { recursive: true, force: true });
	}
	rmSync(path.join(dir, `${SLUG}.zip`), { force: true });
	log("clean", target);
}

// ---------------------------------------------------------------------------
// Task: js — concat + minify admin script (grunt concat + uglify)
// ---------------------------------------------------------------------------

const BANNER =
	`/*! ${TITLE} - ${VERSION}\n` +
	` * ${pkg.homepage}\n` +
	` * Copyright (c) ${YEAR}\n` +
	` * Licensed ${pkg.license} */\n`;

async function buildJs(): Promise<void> {
	const src = path.join("assets", "scripts", "admin", "src", "options.js");
	const dist = path.join("assets", "scripts", "admin", `${SLUG}.js`);

	mkdirSync(path.dirname(dist), { recursive: true });

	// concat
	const sources = [src]; // extend list here when new sources are added
	const concatenated = sources
		.map((f) => readFileSync(f, "utf8").replace(/^\/\*[\s\S]*?\*\//, "")) // strip file banners
		.join("\n");
	writeFileSync(dist, `${BANNER}${concatenated}`);

	// minify via Bun.build
	const result = await Bun.build({
		entrypoints: [dist],
		minify: true,
		naming: `[dir]/[name].min.[ext]`,
	});
	if (!result.success) {
		throw new Error(`js: minify failed\n${result.logs.join("\n")}`);
	}
	log("js", `${dist} + .min.js`);
}

// ---------------------------------------------------------------------------
// Task: i18n — pot/po/mo via wp-cli + gettext (grunt makepot + potomo)
// ---------------------------------------------------------------------------

function buildI18n(): void {
	const pot = path.join("languages", `${SLUG}.pot`);
	const potTmp = pot + ".tmp";
	execSync(
		`wp i18n make-pot . "${potTmp}" --domain=${SLUG} --exclude=release,node_modules,tests,assets` +
			` --headers='{"language-team":"iWorks <support@iworks.pl>","report-msgid-bugs-to":"http://iworks.pl"}'`,
		{ stdio: "inherit" },
	);
	/**
	 * POT hygiene (i18n skill): a date/location-only diff is not a reason to
	 * touch the POT. Compare with date headers stripped and keep the existing
	 * file when nothing translatable changed.
	 */
	const stripDates = (s: string) =>
		s.replace(/^"(POT-Creation-Date|PO-Revision-Date):.*$\n?/gm, "");
	const newPot = readFileSync(potTmp, "utf8");
	const oldPot = existsSync(pot) ? readFileSync(pot, "utf8") : null;
	const potChanged = oldPot === null || stripDates(newPot) !== stripDates(oldPot);

	if (potChanged) {
		writeFileSync(pot, newPot);
		// update po files from the fresh pot (grunt-wp-i18n updatePoFiles)
		for (const po of globSync(["languages/*.po"])) {
			execSync(`msgmerge --update --backup=none "${po}" "${pot}"`, { stdio: "inherit" });
		}
		log("i18n", "pot/po updated (translatable content changed)");
	} else {
		log("i18n", "pot unchanged (date-only diff ignored)");
	}
	rmSync(potTmp, { force: true });

	// compile mo (grunt potomo) — always, so po edits reach the .mo files
	for (const po of globSync(["languages/*.po"])) {
		const mo = po.replace(/\.po$/, ".mo");
		execSync(`msgfmt -o "${mo}" "${po}"`, { stdio: "inherit" });
	}
	log("i18n", "mo compiled");
}

// ---------------------------------------------------------------------------
// Task: copy — stage the release tree per target
// ---------------------------------------------------------------------------

/** Excludes shared by every target. */
const BASE_EXCLUDES = [
	"**/.git/**",
	"**/.github/**",
	"**/.gitignore",
	"**/.gitattributes",
	"**/.gitmodules",
	"**/.gitlab-ci.yml",
	"**/.bitbucket-pipelines.yml",
	"**/.editorconfig",
	"**/.DS_Store",
	"**/.sass-cache/**",
	"**/*.map",
	"**/*.tmp",
	"**/css/less/**",
	"**/css/sass/**",
	"**/css/src/**",
	"**/img/src/**",
	"**/js/src/**",
	"**/node_modules/**",
	"**/postcss.config.js",
	"**/webpack.config.js",
	"**/tests/**",
	"**/Gruntfile.js",
	"**/build.ts",
	"**/package.json",
	"**/package-lock.json",
	"**/bun.lock",
	"**/bunfig.toml",
	"**/AGENTS.md",
	"**/CLAUDE.md",
	"**/GEMINI.md",
	"**/.cursorrules",
	"**/.cursor/**",
	"**/.aider*",
	"**/.opencode*",
	"**/.playwright-mcp/**",
	"**/.windsurfrules",
	"**/mcp.json",
	"**/llms*.txt",
	"**/copilot-instructions.md",
	"**/*.log",
	"contributing.md",
	"**/contributing.md",
	"LICENSE",
	"**/LICENSE*",
	"**/README.md",
	"assets/scripts/src/**",
	"assets/scripts/admin/src/**",
	"assets/scss/**",
	"includes/pro/**",
	"release/**",
];

const TARGET_EXCLUDES: Record<"wporg" | "github", string[]> = {
	// wp.org: no GitHub updater, no po/mo sources, no dev styles
	wporg: [
		"...base",
		"includes/iworks/wp-sitemap-control/class-iworks-wp-sitemap-control-github.php",
		"languages/*.po",
		"languages/*.mo",
		"assets/styles/frontend/**",
	],
	// github: no wp.org readme
	github: ["...base", "readme.txt"],
};

export function resolveExcludes(target: "wporg" | "github"): string[] {
	return TARGET_EXCLUDES[target].map((p) => (p === "...base" ? BASE_EXCLUDES : [p])).flat();
}

async function copyTarget(target: "wporg" | "github"): Promise<string> {
	const dest = path.join("release", target, VERSION, SLUG);
	const files = await glob(["**/*"], {
		dot: true,
		ignore: resolveExcludes(target).map((p) => p.replace(/\/$/, "/**")),
		globstar: true,
	});
	mkdirSync(dest, { recursive: true });
	for (const rel of files) {
		const from = path.resolve(rel);
		const to = path.join(dest, rel);
		mkdirSync(path.dirname(to), { recursive: true });
		if (statSync(from).isDirectory()) {
			mkdirSync(to, { recursive: true });
			continue;
		}
		writeFileSync(to, readFileSync(from));
	}
	log("copy", `${target}: ${files.filter((f) => !statSync(f).isDirectory()).length} files -> ${dest}`);
	return dest;
}

// ---------------------------------------------------------------------------
// Task: replace — placeholder substitution (grunt replace)
// ---------------------------------------------------------------------------

type Pattern = [RegExp, string];

const PATTERNS: Pattern[] = [
	[/AUTHOR_NAME/g, pkg.contributors[0].name],
	[/AUTHOR_URI/g, pkg.contributors[0].uri],
	[/AUTHOR_URL/g, pkg.contributors[0].uri],
	[/BUILDTIMESTAMP/g, String(TIMESTAMP)],
	[/BUILDTIME/g, NOW],
	[/IWORKS_RATE_TEXTDOMAIN/g, SLUG],
	[/IWORKS_OPTIONS_TEXTDOMAIN/g, SLUG],
	[/PLUGIN_DESCRIPTION/g, pkg.description],
	[/PLUGIN_GITHUB_WEBSITE/g, pkg.repository.website],
	[/PLUGIN_NAME/g, SLUG],
	[/PLUGIN_REQUIRES_PHP/g, pkg.requires.PHP],
	[/PLUGIN_REQUIRES_WORDPRESS/g, pkg.requires.WordPress],
	[/PLUGIN_TESTED_WORDPRESS/g, pkg.tested.WordPress],
	[/PLUGIN_TAGLINE/g, pkg.tagline],
	[/PLUGIN_TAGS/g, pkg.tags.join(", ")],
	[/PLUGIN_TILL_YEAR/g, String(YEAR)],
	[/PLUGIN_TITLE/g, TITLE],
	[/PLUGIN_URI/g, pkg.homepage],
	[/PLUGIN_URL/g, pkg.homepage],
	[/PLUGIN_VERSION/g, VERSION],
	[/^Version: .*$/gm, `Version: ${VERSION}`],
];

/** Apply all placeholder substitutions to a single file's content. */
export function replaceContent(content: string): string {
	let result = content;
	for (const [re, value] of PATTERNS) {
		result = result.replace(re, value);
	}
	return result;
}

function replacePlaceholders(stageDir: string): void {
	let n = 0;
	for (const rel of globSync(["**/*.php", "**/*.txt", "**/*.css", "**/*.js"], { cwd: stageDir, dot: true })) {
		const file = path.join(stageDir, rel);
		const content = readFileSync(file, "utf8");
		const next = replaceContent(content);
		if (next !== content) {
			writeFileSync(file, next);
			n++;
		}
	}
	log("replace", `${n} files`);
}

// ---------------------------------------------------------------------------
// Task: indexGuard — index.php guards in every release directory
// ---------------------------------------------------------------------------

const GUARD = `<?php\n// Silence is golden.\n`;

function listDirs(root: string): string[] {
	const out: string[] = [root];
	for (const entry of readdirSync(root)) {
		const p = path.join(root, entry);
		if (statSync(p).isDirectory()) out.push(...listDirs(p));
	}
	return out;
}

export function indexGuard(stageDir: string): void {
	let n = 0;
	for (const dir of listDirs(stageDir)) {
		const guard = path.join(dir, "index.php");
		if (!existsSync(guard)) {
			writeFileSync(guard, GUARD);
			n++;
		}
	}
	log("indexGuard", `${n} guards`);
}

async function runTests(): Promise<void> {
	// dots reporter: compact progress during builds (titles via `bun run test`)
	const proc = Bun.spawnSync(["bun", "test", "--dots"], {
		stdout: "pipe",
		stderr: "inherit",
	});
	if (proc.exitCode !== 0) {
		process.stdout.write(proc.stdout.toString());
		throw new Error("unit tests failed — build aborted");
	}
	log("test", "all suites passed");
}

// ---------------------------------------------------------------------------
// Task: verify — no git artifacts or leftover placeholders in the staged tree
// ---------------------------------------------------------------------------

const GIT_ARTIFACTS = [
	"**/.git/**",
	"**/.gitignore",
	"**/.gitattributes",
	"**/.gitmodules",
	"**/.github/**",
	"**/.playwright-mcp/**",
	"**/.gitlab-ci.yml",
	"**/*.orig",
	"**/*.rej",
];

export function verifyStage(stageDir: string): void {
	const leaked = globSync(GIT_ARTIFACTS, { cwd: stageDir, dot: true, onlyFiles: false });
	if (leaked.length > 0) {
		throw new Error(`git artifacts in release: ${leaked.join(", ")}`);
	}
	/**
	 * Fail the build when an unsubstituted placeholder token reaches the
	 * release tree (i18n/wp-plugin-header hygiene).
	 */
	const placeholderRe =
		/\b(PLUGIN_[A-Z_]+|AUTHOR_(?:NAME|URI|URL)|IWORKS_(?:RATE|OPTIONS)_TEXTDOMAIN|BUILDTIME(?:STAMP)?)\b/;
	for (const rel of globSync(["**/*.php", "**/*.txt", "**/*.css", "**/*.js"], { cwd: stageDir, dot: true })) {
		const content = readFileSync(path.join(stageDir, rel), "utf8");
		const hit = placeholderRe.exec(content);
		if (hit) {
			throw new Error(`unsubstituted placeholder "${hit[1]}" in ${rel}`);
		}
	}
	log("verify", "no git artifacts, no leftover placeholders");
}

// ---------------------------------------------------------------------------
// Task: compress — zip with archiver (grunt compress)
// ---------------------------------------------------------------------------

async function compress(target: "wporg" | "github"): Promise<void> {
	const out = path.join("release", target, `${SLUG}.zip`);
	const { ZipArchive } = await import("archiver");
	const archive = new ZipArchive({ zlib: { level: 9 } });
	await new Promise<void>((resolve, reject) => {
		const output = createWriteStream(out);
		output.on("close", resolve);
		output.on("error", reject);
		archive.on("warning", (err: Error) => {
			if ((err as NodeJS.ErrnoException).code !== "ENOENT") reject(err);
		});
		archive.on("error", reject);
		archive.pipe(output);
		archive.glob(`${SLUG}/**`, {
			cwd: path.join("release", target, VERSION),
			ignore: ["**/.DS_Store"],
		});
		void archive.finalize();
	});
	log("compress", `${out} (${(statSync(out).size / 1024).toFixed(1)} KiB)`);
}

// ---------------------------------------------------------------------------
// Task: verifyZip — artifact exists, non-empty (post-compress check)
// ---------------------------------------------------------------------------

function verifyZip(target: "wporg" | "github"): void {
	const zip = path.join("release", target, `${SLUG}.zip`);
	const stat = statSync(zip);
	if (stat.size === 0) {
		throw new Error(`empty release zip: ${zip}`);
	}
	log("verifyZip", `${(stat.size / 1024).toFixed(1)} KiB`);
}

// ---------------------------------------------------------------------------
// Task: update-libs — advance vendored iWorks submodule pointers
// ---------------------------------------------------------------------------

/**
 * Vendored iWorks modules (git submodules under includes/iworks/), keyed by
 * the iWorks naming used in plugin changelogs ("iWorks Options module",
 * "iWorks Rate module").
 */
const IWORKS_MODULES: Record<string, string> = {
	options: "includes/iworks/options",
	rate: "includes/iworks/rate",
};

/** Read the module version from a submodule's plugin-style file header. */
function libVersion(dir: string): string {
	const file = path.join(dir, "options.php");
	if (existsSync(file)) {
		return (/^\s*\*\s*@version\s+(.+)$/m.exec(readFileSync(file, "utf8")) ?? [])[1] ?? "?";
	}
	return (
		(/^Version:\s*(.+)$/m.exec(readFileSync(path.join(dir, "rate.php"), "utf8")) ?? [])[1] ?? "?"
	);
}

/**
 * Fetch and check out the upstream default branch of each vendored module.
 * The submodule gitlink in this repo is left staged for the user to commit.
 */
function updateLibs(): void {
	execSync("git submodule update --init", { stdio: "inherit" });
	for (const [name, dir] of Object.entries(IWORKS_MODULES)) {
		execSync(`git submodule update --remote --recursive ${dir}`, { stdio: "inherit" });
		log("update-libs", `${name} <- ${dir} (version ${libVersion(dir)})`);
	}
	log("update-libs", "commit the new submodule pointers to finish the update");
}

// ---------------------------------------------------------------------------
// Task: plugin-check — run WordPress.org Plugin Check (PCP) on a staged copy
// ---------------------------------------------------------------------------

/** Destination dir in the local WP installation; never commit there. */
const LOCAL_WP_PATH = process.env.WPSMC_LOCAL_WP ?? "/var/virtuals/wordpress";
const PCP_TMP = "pcp-tmp-" + SLUG;

function pluginCheck(): void {
	const stage = path.join("release", "wporg", VERSION, SLUG);
	if (!existsSync(stage)) {
		throw new Error(`no staged build at ${stage} — run "bun run build" first`);
	}
	const dest = path.join(LOCAL_WP_PATH, "wp-content", "plugins", PCP_TMP);
	const logFile = "plugin-check.log";
	rmSync(dest, { recursive: true, force: true });
	let output: Buffer;
	try {
		mkdirSync(path.dirname(dest), { recursive: true });
		cpSync(stage, dest, { recursive: true });
		const proc = Bun.spawnSync(
			["wp", `--path=${LOCAL_WP_PATH}`, "plugin", "check", PCP_TMP, `--slug=${SLUG}`],
			{
				stdout: "pipe",
				stderr: "pipe",
			},
		);
		// stderr carries PHP runtime deprecation noise from the WP-CLI phar;
		// the check results arrive on stdout
		output = proc.stdout;
	} finally {
		rmSync(dest, { recursive: true, force: true });
	}
	writeFileSync(logFile, output);
	// summary from the log
	const text = output.toString();
	const errors = (text.match(/\tERROR\t/g) ?? []).length;
	const warnings = (text.match(/\tWARNING\t/g) ?? []).length;
	log("plugin-check", `${errors} errors, ${warnings} warnings -> ${logFile}`);
}

// ---------------------------------------------------------------------------
// Runners
// ---------------------------------------------------------------------------

async function build(target: "wporg" | "github"): Promise<void> {
	cleanTarget(target);
	const stageDir = await copyTarget(target);
	replacePlaceholders(stageDir);
	indexGuard(stageDir);
	verifyStage(stageDir);
	await compress(target);
	verifyZip(target);
}

/** Shared preparation, run once for all targets. */
async function prepare(): Promise<void> {
	await runTests();
	cleanTemp();
	await buildJs();
	buildI18n();
}

const task = process.argv[2] ?? "build";

if (import.meta.main) {
	switch (task) {
		case "js":
			await buildJs();
			break;
		case "i18n":
			buildI18n();
			break;
		case "build":
			await prepare();
			await build("wporg");
			await build("github");
			break;
		case "build:github":
			await prepare();
			await build("github");
			break;
		case "build:wporg":
			await prepare();
			await build("wporg");
			break;
		case "update-libs":
			updateLibs();
			break;
		case "plugin-check":
			pluginCheck();
			break;
		default:
			console.error(`Unknown task: ${task}. Use: js | i18n | build | build:wporg | build:github | update-libs | plugin-check`);
			process.exit(1);
	}
}
