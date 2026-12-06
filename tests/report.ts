/**
 * Pretty test runner: runs `bun test` with the junit reporter, then prints
 * titles grouped by suite (describe header). Exit code mirrors bun test.
 *
 * Run via: bun run test
 */

import path from "node:path";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";

const reportDir = mkdtempSync(path.join(tmpdir(), "wpsmc-report-"));
const reportFile = path.join(reportDir, "junit.xml");

const proc = Bun.spawnSync(["bun", "test", "--reporter=junit", `--reporter-outfile=${reportFile}`], {
	stdout: "inherit",
	stderr: "inherit",
});

if (!existsSyncSafe(reportFile)) {
	rmSync(reportDir, { recursive: true, force: true });
	process.exit(proc.exitCode ?? 1);
}

function existsSyncSafe(file: string): boolean {
	try {
		return readFileSync(file).length > 0;
	} catch {
		return false;
	}
}

const xml = readFileSync(reportFile, "utf8");

/** Minimal XML unescaping. */
const unescape = (s: string) =>
	s
		.replace(/&lt;/g, "<")
		.replace(/&gt;/g, ">")
		.replace(/&quot;/g, '"')
		.replace(/&apos;/g, "'")
		.replace(/&amp;/g, "&");

/**
 * Bun junit nests suites: file suite -> describe suite -> testcase.
 * Walk the stream sequentially, tracking the current file, and group
 * testcases by (file, describe header).
 */
type Case = { name: string; failed: boolean; skipped: boolean };
const files = new Map<string, Map<string, Case[]>>();
let currentFile = "unknown";

const tokenRe =
	/<testsuite name="([^"]+)"[^>]*>|<testcase name="([^"]+)" classname="([^"]*)"([^>]*)\/>|<\/testsuite>/g;
let t: RegExpExecArray | null;
while ((t = tokenRe.exec(xml)) !== null) {
	if (t[0].startsWith("</")) {
		continue;
	}
	if (t[1] !== undefined) {
		const name = unescape(t[1]);
		if (name.endsWith(".test.ts")) {
			currentFile = path.basename(name);
			if (!files.has(currentFile)) files.set(currentFile, new Map());
		}
		continue;
	}
	const [, , caseName, classname, attrs = ""] = t;
	const failed = attrs.includes("<failure") || attrs.includes("failure");
	const skipped = /skipped/i.test(attrs);
	const group = classname ? unescape(classname) : "(root)";
	if (!files.has(currentFile)) files.set(currentFile, new Map());
	const cases = files.get(currentFile)!;
	if (!cases.has(group)) cases.set(group, []);
	cases.get(group)!.push({
		name: unescape(caseName ?? ""),
		failed,
		skipped,
	});
}

let failed = 0;
let total = 0;
for (const [file, groups] of files) {
	console.log(`\n${file}`);
	for (const [group, cases] of groups) {
		console.log(`  ${group}`);
		for (const c of cases) {
			total++;
			if (c.failed) failed++;
			const mark = c.failed ? "\x1b[31m✗\x1b[0m" : c.skipped ? "\x1b[33m-\x1b[0m" : "\x1b[32m✓\x1b[0m";
			console.log(`    ${mark} ${c.name}`);
		}
	}
}

rmSync(reportDir, { recursive: true, force: true });

console.log(`\n${total} tests, ${failed} failed`);
process.exit(proc.exitCode ?? (failed > 0 ? 1 : 0));
