# Feature roadmap — Sitemap Control

> Comparison basis: XML Sitemap Generator for Google 4.1.26 (surveyed
> 2026-12), the WordPress.org "xml-sitemap" tag page (Yoast, Rank Math,
> AIOSEO, SiteSEO, SureRank, SEOPress, TSF, Slim SEO, CrawlWP, Dynamic XML
> Sitemaps, ThinkRank, SmartCrawl, click5, …, surveyed 2026-12), filtered
> against features this plugin already has (per-type & per-taxonomy
> toggles, per-entry include/exclude with bulk/quick-edit/row actions,
> term exclusion, lastmod option, users-provider toggle, attachment
> inclusion, robots.txt `Sitemap:` line, IndexNow, noindex integration
> via `sitemap_control_excluded_post_ids`, cached exclusion lookup).
>
> Identity: **control over the core `wp-sitemap.xml`, not a second sitemap
> engine.** We configure and extend what WordPress core already generates;
> we do not generate our own sitemap files, priorities or frequencies
> (Google deprecated both in 2023 — shipping them would be bloat pretending
> to be features).
>
> Tiers:
>
> - **must** — expected of any sitemap control plugin; users notice the gap
> - **ok** — standard in this weight class; strong differentiators
> - **nice** — lightweight differentiators; pick selectively
> - **wish** — heavy or out of character; deliberate scope decisions only

## Must

| Feature | Who has it | Notes / approach |
|---|---|---|
| ~~Sitemap health / conflict check~~ — ✓ **shipped in 1.3.2** | GSG ("deactivate other generators"), XML Sitemaps Manager | Health section on the settings page: probes known generators (Yoast, Rank Math, AIOSEO, SEOPress, GSG, Slim SEO, JetPack), verifies core sitemaps are enabled, counts robots.txt Sitemap lines |
| ~~Exclude password-protected posts~~ — ✓ **shipped in 1.3.2** | GSG (option), SmartCrawl | "Exclude password protected" option (on by default) folded into the cached `get_excluded_post_ids()` lookup via a direct `wp_posts.post_password` query; live counter in the Site Health Info section; runtime tests in `tests/password-protected.test.ts` |
| ~~Exclude terms without published posts (empty term archives)~~ — ✓ **shipped in 1.3.2** | GSG fixes around empty categories | "Exclude terms without published posts" option (on by default, = core default, made explicit); disabling it keeps empty terms in the sitemap; state in the Site Health Info section. Note: the original roadmap idea was already core behavior (hide_empty=true) — the plugin adds the control |
| ~~WP-CLI commands (`wp sitemap-control flush-cache`, `exclude <id>`, `include <id>`, `status`)~~ — ✓ **shipped in 1.3.2** | SEOPress (WP-CLI), GSG (rebuild) | `wp sitemap-control` command: `status` (config + state table), `flush-cache`, `exclude <id>...` / `include <id>...` (validated IDs, per-ID success/skip report, cache flush). Only registered under WP-CLI; no secrets printed |

## OK

| Feature | Who has it | Notes / approach |
|---|---|---|
| XSL stylesheet for human-readable sitemap | GSG (headline feature), click5, Dynamic XML Sitemaps | Core ships a minimal XSL; offer a nicer bundled stylesheet via `wp_sitemaps_stylesheet_url` filter + option. Low effort, visible payoff |
| Custom (additional) URLs in the sitemap | GSG ("Additional Pages"), click5 | Option list of URL + lastmod, appended via `wp_sitemaps_posts_entry` / custom provider; capability-gated settings, escaped output |
| Exclude URLs disallowed in robots.txt | GSG 4.1.2 | Parse our own robots_txt filter output; skip adding it as automated behavior if too clever — a settings-page warning is enough for v1 |
| IndexNow log / last-submission status | SEOPress, SiteSEO, Auto Ping Booster | Store last batch result (timestamp, URL count, response code) as an option; show on settings page. Builds on existing `sitemap_control_indexnow_submitted` hook |
| Google News sitemap | GSG, Dynamic XML Sitemaps, ThinkRank | Separate provider on `wp-sitemap-news.xml` (posts ≤ 48h old, publication name); biggest scope item in this tier — spec first |
| Onboarding notice after activation | Rank Math (wizard), SureRank | One-time notice: link to settings, mention robots.txt + IndexNow defaults; dismissible, nonce-protected |
| Multisite network support | GSG, AIOSEO | Verify per-site options isolation; network-activate path; growing ask |

## Nice

| Feature | Who has it | Notes |
|---|---|---|
| Image sitemap entries (`image:image` tags) | GSG, Dynamic XML Sitemaps, mb-sitemap-generator | Extend `wp_sitemaps_posts_entry` with featured/attached images; watch payload size on big sites |
| Video sitemap | GSG, Dynamic XML Sitemaps | Only worth it with a real video source (block detection); park until asked |
| HTML sitemap (front-end) | GSG, click5 | Different product (visitor-facing); would dilute "core sitemap control" focus — shortcode/block at most |
| hreflang / WPML-Polylang alternates | GSG, SEOPress, TSF | Medium-high effort; only after a real request |
| Gzipped / custom sitemap filename | GSG | Core serves dynamic XML; filename change breaks expectations — skip unless requested |
| IndexNow for media/taxonomy changes | CrawlWP | Extend enqueue beyond posts; small, but measure value first |
| Abilities API exposure (read sitemap state, toggle exclusions) | Yoast, ThinkRank (MCP) | Forward-looking; wp-abilities-api skill; each ability bound to existing capabilities |

## Wish (deliberately skipped)

| Feature | Why skipped |
|---|---|
| Own sitemap engine with priority/changefreq per post | Google deprecated `priority`/`changefreq` (2023); core already splits sitemaps; we'd be rebuilding GSG |
| Redirect manager, content analysis, Search Console dashboards | Out of scope — different plugin (see Simple SEO Improvements) |
| Static sitemap.xml file generation | Core dynamic generation is the point; static files caused GSG years of bugs |
| Beta program / telemetry | Anti-bloat, privacy-first identity |

## Suggested order

1. **Conflict check + health panel** (must, small) — ✓ shipped in 1.3.2.
2. **Password-protected exclusion** (must, small) — ✓ shipped in 1.3.2. **Empty-term exclusion** (must, small) — ✓ shipped in 1.3.2 (as an explicit option; core already excludes by default).
3. **WP-CLI** (must, small) — ✓ shipped in 1.3.2.
4. **XSL stylesheet + IndexNow log** (ok, small-medium, user-visible).
5. **Custom URLs** (ok, medium; needs its own security pass).
6. **Google News sitemap** (ok, large — write a spec before starting).

## Version mapping (versioning skill)

- Items 1–3: fixes/small additions → one **1.4.0** (new user-visible features = MINOR).
- Items 4–5 → **1.5.0**.
- Google News → **1.6.0** or deferred to 2.0 if paired with breaking option reorganization.
