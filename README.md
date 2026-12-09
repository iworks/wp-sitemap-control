# Sitemap Control - WordPress Plugin

## Installation

### Standard installation (from WP repository)

This plugin is available in the WordPress repository [Sitemap Control](https://wordpress.org/plugins/wp-sitemap-control/) for free, so you can find it there.

You can also find it in your existing WordPress installation (WPA > Plugins > Add new > Search).

### GitHub release version

Please click [Releases](https://github.com/iworks/wp-sitemap-control/releases) and download the selected version.

### Development version (from GitHub)

Clone this repository:
```
git clone git@github.com:iworks/wp-sitemap-control.git
```

## Development

Requirements: [Bun](https://bun.sh) 1.x, [wp-cli](https://wp-cli.org/), `msgfmt` (gettext).

```bash
bun install        # install build dependencies
bun run js         # concat + minify the admin script
bun run i18n       # regenerate languages/*.pot, merge *.po, compile *.mo
bun run build      # WordPress.org + GitHub release zips -> release/wporg/ and release/github/
bun run build:wporg   # WordPress.org release zip only
bun run build:github  # GitHub release zip only
bun run update-libs   # advance the vendored iWorks module submodules
bun run plugin-check  # Plugin Check on the staged build -> plugin-check.log
bun test           # run unit tests
```

## Tests

CI runs on GitHub Actions (`.github/workflows/tests.yml`) on every push
and pull request:

- **`unit-tests`** — `bun test` matrix on PHP 8.3–8.6 (security-supported
  per [php.net/supported-versions.php](https://www.php.net/supported-versions.php)),
  so the GitHub-updater behavioral suite runs with real PHP.
- **`lint-minimum-php`** — syntax-only `php -l` pass on the declared
  minimum (PHP 8.0), which is EOL and cannot run the suite.

`bun test` runs the suites in `tests/`:

- **build.test.ts** — placeholder substitution, per-target release excludes
  (wp.org vs GitHub), `index.php` guards, git-artifact verification.
- **autoloader.test.ts** — guards the class loader's file-name-to-class-name
  mapping: every registered slug must resolve to an existing class file
  declaring the underscored class name, and the loader must convert dashes
  to underscores when composing class names.
- **security.test.ts** — static regression guards for the plugin's security
  configuration: nonce + capability checks on every state-changing handler
  (in the correct order), output escaping, safe HTTP transport, absence of
  dangerous sinks (`eval`, `unserialize`, raw queries), direct-access guards,
  and sanitize callbacks on every option. Also guards the excluded-posts
  lookup cache: the sitemap query-args filter must read via the cached
  helper (never a direct `WP_Query`), empty results must be cached too,
  and all five invalidation hooks must be registered. A dedicated
  **include/exclude fields sweep** covers every write path (metabox save,
  bulk actions, row-action toggles, term form) for value allowlists,
  capability + nonce checks with nonce-before-write ordering, escaped
  list-table output, prefixed meta names, and the absence of raw
  `$_GET`/`$_REQUEST` or unsanitized `$_POST` reads.
- **password-protected.test.ts** — WP-CLI runtime suite (skips when no
  local install is available) for the password-protected exclusion
  counter: option off → `Disabled`, incremental counts for password
  protected entries, no effect from regular entries, mixed entries
  (password + exclude meta) counted by both counters, stale-fixture
  cleanup.
- **wp-cli.test.ts** — WP-CLI runtime suite (same skip behavior) for the
  `wp sitemap-control` commands: `status` table output, `flush-cache`,
  the exclude/include round-trip on a real post (meta flag verified via
  `wp post meta get`), and the skip-with-warning path for nonexistent
  IDs.

The security suite is source-level (no WordPress runtime needed): if a nonce,
capability check, or escaper is removed or reordered, `bun test` fails.

## Code Style

All plugin-owned PHP files follow the WordPress PHP documentation standard:

- Every class has a class-level docblock (`@package wp-sitemap-control`).
- Every property has a `@var` tag; every method a description, `@since`,
  and full `@param`/`@return` tags — including `void` methods and hooks.
- Hook callbacks document the filter/action they implement and the exact
  expected types (`WP_Post`, `WP_Term`, `WP_Sitemaps_Provider`, …).
- `@since` values match the changelog in `readme.txt`.

Run `php -l` on touched files after editing; `bun run build` re-runs the
full test suite before packaging.

## Performance

The sitemap exclusion lookup (excluded post IDs per post type, used in
`wp_sitemaps_posts_query_args`) is cached in the
`wpsmc_excluded_post_ids` transient for 12 hours — empty results
included, so sites without exclusions never run the lookup. The cache
is flushed on `save_post`, `deleted_post`, and
`added/updated/deleted_post_meta`; `uninstall.php` removes the
transient. When adding new exclusion sources, fold them into the same
cached lookup rather than adding a second per-request query.

### Integrations

Other plugins can contribute excluded post IDs via the
`sitemap_control_excluded_post_ids` filter (args: `int[] $ids`,
`string $post_type`). The filter only fires on cache misses and only
when the **"Respect noindex (Simple SEO Improvements)"** option is on;
merge your IDs and return the array. Simple SEO Improvements 2.4.1+
uses it to exclude entries marked `noindex`. Any post-meta your
callback relies on is already covered by the cache invalidation hooks
above (they fire on all post-meta changes).

### Search engines

New module `class-iworks-wp-sitemap-control-search-engines.php`:

- **robots.txt** — appends `Sitemap: <home>/wp-sitemap.xml` via the core
  `robots_txt` filter (public sites only, no duplicate lines). Option:
  `robots_txt_sitemap` (default on).
- **IndexNow** — changed/deleted entry URLs are queued (deduplicated,
  capped at the 10 000-URL protocol limit), batched through a single
  60-second cron event (`wpsmc_indexnow_submit`), and submitted to
  `api.indexnow.org` via `wp_safe_remote_post`. Only URLs under
  `home_url()` are accepted, validated both at enqueue and submit time.
  The verification key is generated lazily, stored as an option, and
  served at `/{key}.txt` on an exact `hash_equals` match. Option:
  `indexnow` (default on).
- Legacy Google/Bing sitemap-ping endpoints are deprecated (404/410)
  and intentionally not used; hooks `sitemap_control_indexnow_submitted`
  (code, urls, response) allow logging.
- Uninstall clears the queue/lock transients and the scheduled event.

## WP-CLI

Commands (registered only when WP-CLI is active; arguments are
validated and no secrets are printed):

```bash
wp sitemap-control status                 # configuration & state table
wp sitemap-control flush-cache            # flush the excluded-IDs cache
wp sitemap-control exclude <id>...        # exclude entries (meta flag)
wp sitemap-control include <id>...        # include entries again
```

`exclude`/`include` accept multiple IDs, report per-ID success and
skip nonexistent IDs with a warning (never a fatal), and flush the
excluded-IDs cache so the change is immediately visible in the
sitemap.

## Health

- **Settings page** — a "Health" section probes for active third-party
  sitemap generators (Yoast, Rank Math, AIOSEO, SEOPress, XML Sitemap
  Generator, Slim SEO, JetPack), verifies core sitemaps are enabled,
  and counts the `Sitemap:` lines in robots.txt.
- **Site Health → Info** — a "Sitemap Control" section summarizes the
  effective sitemap configuration (URL, core sitemaps state,
  robots.txt line, lastmod, IndexNow, noindex integration, included
  and excluded post types & taxonomies, media sitemap, authors in the
  users sitemap, per-entry include/exclude counts, other detected
  generators) — paste it into a support thread to debug a setup.
- **Re-entrancy safety** — the robots.txt probe is guarded so the
  panel can never recurse into the options layer mid-construction
  (this was a real hang when combined with other robots.txt plugins).

## Plugin Check

Before a release, run [Plugin Check](https://wordpress.org/plugins/plugin-check/)
against the staged build (requires a local WordPress at `WPSMC_LOCAL_WP`,
default `/var/virtuals/wordpress`, with the Plugin Check plugin):

```bash
bun run plugin-check
```

The task copies `release/wporg/<version>/wp-sitemap-control` into the local
installation as `pcp-tmp-wp-sitemap-control`, runs
`wp plugin check --slug=wp-sitemap-control`, removes the temp copy, and writes
the full report to `plugin-check.log` (git-ignored) with a console summary of
error/warning counts.

The goal is zero errors in plugin-owned code (vendored `includes/iworks/`
libraries are upstream). Warnings on vendored code and query-performance
notes are assessed per release. The local run reports a few unavoidable
prefix warnings even on correctly prefixed names (`$wpsmc_*` globals, the
uninstall function) — the local phpcs config has no prefix list; the wp.org
runtime resolves prefixes from the slug, so they pass there.

The GitHub updater has a behavioral suite (`tests/github.test.ts` +
`tests/fixtures/github-class-test.php`): the real PHP class is loaded under
`php` with a stubbed WordPress layer (no HTTP, no database) and tested for
update offering/downgrade protection, popup gating, upgrade scoping
(other plugins' upgrades are never touched), and hook registration. The
suite skips automatically when PHP is not available.

Release zips get version placeholders (version, tagline, tested-up-to) filled
from `package.json` and an `index.php` guard in every directory.



