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
| ~~Sitemap health / conflict check~~ — ✓ **shipped in 1.4.0** | GSG ("deactivate other generators"), XML Sitemaps Manager | Health section on the settings page: probes known generators (Yoast, Rank Math, AIOSEO, SEOPress, GSG, Slim SEO, JetPack), verifies core sitemaps are enabled, counts robots.txt Sitemap lines |
| ~~Exclude password-protected posts~~ — ✓ **shipped in 1.4.0** | GSG (option), SmartCrawl | "Exclude password protected" option (on by default) folded into the cached `get_excluded_post_ids()` lookup via a direct `wp_posts.post_password` query; live counter in the Site Health Info section; runtime tests in `tests/password-protected.test.ts` |
| ~~Exclude terms without published posts (empty term archives)~~ — ✓ **shipped in 1.4.0** | GSG fixes around empty categories | "Exclude terms without published posts" option (on by default, = core default, made explicit); disabling it keeps empty terms in the sitemap; state in the Site Health Info section. Note: the original roadmap idea was already core behavior (hide_empty=true) — the plugin adds the control |
| ~~WP-CLI commands (`wp sitemap-control flush-cache`, `exclude <id>`, `include <id>`, `status`)~~ — ✓ **shipped in 1.4.0** | SEOPress (WP-CLI), GSG (rebuild) | `wp sitemap-control` command: `status` (config + state table), `flush-cache`, `exclude <id>...` / `include <id>...` (validated IDs, per-ID success/skip report, cache flush). Only registered under WP-CLI; no secrets printed |
| Exclude the Privacy Policy page by default | GSG, Yoast (privacy policy excluded / flagged) | The page from `wp_page_for_privacy_policy` is excluded from the sitemap by default (option, default on), **independent of the per-type "allow exclusion" switch** — it applies even when exclusion is disabled for the page post type. Folded into the cached `get_excluded_post_ids()` lookup (option on → add the privacy page ID; re-check the option value when the option changes, flush the transient). When excluded: remove the "include in sitemap" quick-edit / row-action controls for that page in the list table, lock the per-entry switch on the edit screen (render as static/locked with an explanatory notice), and mark its state in the Site Health Info section. Option off restores normal behavior including per-entry flags |

## OK

| Feature | Who has it | Notes / approach |
|---|---|---|
| XSL stylesheet for human-readable sitemap | GSG (headline feature), click5, Dynamic XML Sitemaps | Core ships a minimal XSL; offer a nicer bundled stylesheet via `wp_sitemaps_stylesheet_url` filter + option. Low effort, visible payoff |
| Custom (additional) URLs in the sitemap | GSG ("Additional Pages"), click5 | Option list of URL + lastmod, appended via `wp_sitemaps_posts_entry` / custom provider; capability-gated settings, escaped output |
| Exclude URLs disallowed in robots.txt | GSG 4.1.2 | Parse our own robots_txt filter output; skip adding it as automated behavior if too clever — a settings-page warning is enough for v1 |
| IndexNow log / last-submission status | SEOPress, SiteSEO, Auto Ping Booster | Store last batch result (timestamp, URL count, response code) as an option; show on settings page. Builds on existing `sitemap_control_indexnow_submitted` hook |
| Google News sitemap | GSG, Dynamic XML Sitemaps, ThinkRank | Separate provider on `wp-sitemap-news.xml` (posts ≤ 48h old, publication name); biggest scope item in this tier — spec first |
| Stray-output guard for the sitemap XML | GSG 4.1.25 (CVE-style fix, 2026-09) | A blank line, UTF-8 BOM, or debug notice printed by a theme/plugin before the XML declaration breaks the whole sitemap ("XML parsing error: declaration not at the beginning"). Discard output still held in PHP output buffers before the sitemap renders; add a Site Health check that flags when stray output would break the XML (and where it likely comes from) |
| Entries per sitemap page + resource limits | GSG ("links per page", memory/time limit settings) | Core hardcodes 2000 URLs per sitemap page; expose an option backed by the `wp_sitemaps_max_urls` filter (validated range, absint); optionally raise memory/time limits on sitemap requests for large sites; state in the Site Health Info section |
| Daily sitemap availability check | (uptime monitors; no sitemap plugin does this) | Daily scheduled event (`wp_schedule_event`, single daily check; cron callback runs without a logged-in user — validate stored context, never trust cron URL params) fetching the sitemap URL with `wp_safe_remote_*` + `wp_http_validate_url` (SSRF-safe), 10s timeout; store last result (timestamp, HTTP code, body-sniff for valid `<urlset`/`<sitemapindex`, WP_Error message) as an option; on failure show a vivid admin notice (dashboard + plugins screen, dismissible per version, nonce-protected) and mark it in the Site Health Info section (red status). Success clears the error and stays silent (no "all good" spam). Skip the check when core sitemaps are disabled on purpose |
| Onboarding notice after activation | Rank Math (wizard), SureRank | One-time notice: link to settings, mention robots.txt + IndexNow defaults; dismissible, nonce-protected |

### Multi site configuration (network support) — GSG, AIOSEO, Yoast (network-aware settings)

Shared security baseline for every item below: `manage_network_options`
capability + nonce on every network surface, no blog IDs from
untrusted input, `switch_to_blog()`/`restore_current_blog()` pairs
with proper restore; security pass via the multisite-security skill.

| Sub-feature | Notes / approach |
|---|---|
| Network admin view | Network-level defaults with per-site override; per-site options stay isolated (per-blog by design); verify robots.txt line and IndexNow keys per site (e.g. aggregated `wp sitemap-control status` across sites) |
| Network defaults for subsites | Single network-wide option set applied as the default on every subsite (new and existing); subsites may override individual options; deleting a subsite override falls back to the network default; network option stored via `site_option_*` with `sanitize_callback`-equivalent validation on the network settings screen |
| Which values are network-manageable | Global toggles get network defaults with per-site override — post type & taxonomy switches (incl. per-type exclusion permission), media sitemap, users sitemap, lastmod, respect noindex (SSI), exclude password protected, exclude empty terms, robots.txt `Sitemap:` line, IndexNow on/off. Site-local by design (never network-wide): IndexNow key (per-site identity, secrets rule), per-entry include/exclude meta flags, per-term exclusions, anything depending on per-site content. Every network-manageable field validated with the same `absint` sanitize as the site screen |
| Subsite-specific content (CPT/CT) | Post types and taxonomies are registered per subsite, so the options schema is rendered per site (`get_post_types`/`get_taxonomies` on that blog); network defaults only apply to types/taxonomies that exist on the subsite (common core types: post, page, category, tag…), while subsite-registered CPTs/CTs appear only on that subsite's screen and default to the core defaults (post/page on, rest per schema); the network screen never tries to enumerate every subsite's types (no `switch_to_blog` option-schema sweeps) — unknown types in a network default are ignored silently; new CPT/CT registration on a subsite after network defaults were saved picks the schema default, not the network row (absent = default) |
| "Reset to multisite default" per subsite | A row action on the network Sites screen (plus a bulk action in the site list) that deletes the subsite's stored overrides (its plugin option row) so it falls back to the current network defaults; gated by `manage_network_options`, nonce-protected, with a confirm prompt (destructive to overrides); per-entry/term flags are content and are NOT reset; implementation deletes the subsite option (not zeroing it) so absent = network default; runs in `switch_to_blog` context with proper restore |

## Nice

| Feature | Who has it | Notes |
|---|---|---|
| Image sitemap entries (`image:image` tags) | GSG, Dynamic XML Sitemaps, mb-sitemap-generator | Extend `wp_sitemaps_posts_entry` with featured/attached images; watch payload size on big sites |
| Video sitemap | GSG, Dynamic XML Sitemaps | Only worth it with a real video source (block detection); park until asked |
| HTML sitemap (front-end) | GSG, click5 | Different product (visitor-facing); would dilute "core sitemap control" focus — shortcode/block at most |
| hreflang / WPML-Polylang alternates | GSG, SEOPress, TSF | Medium-high effort; only after a real request |
| Gzipped / custom sitemap filename | GSG | Core serves dynamic XML; filename change breaks expectations — skip unless requested |
| RSS sitemap | GSG (XML/HTML/RSS trio) | Extra non-standard sitemap type outside the core `wp-sitemap.xml` scope; park until asked |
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

1. **Conflict check + health panel** (must, small) — ✓ shipped in 1.4.0.
2. **Password-protected exclusion** (must, small) — ✓ shipped in 1.4.0. **Empty-term exclusion** (must, small) — ✓ shipped in 1.4.0 (as an explicit option; core already excludes by default).
3. **WP-CLI** (must, small) — ✓ shipped in 1.4.0.
4. **Privacy Policy default exclusion** (must, small) → next release (**1.5.0**).
5. **Stray-output guard** (ok, small, high value — protects every sitemap) → **1.5.0**.
6. **Daily sitemap availability check** (ok, small-medium; cron + HTTP security pass) → **1.5.0**.
7. **XSL stylesheet + IndexNow log** (ok, small-medium, user-visible) → **1.5.0**.
8. **Custom URLs** (ok, medium; needs its own security pass) → **1.5.0**.
9. **Google News sitemap** (ok, large — write a spec before starting) → **1.6.0**.

## Version mapping (versioning skill)

- Items 1–3: fixes/small additions → one **1.4.0** (new user-visible features = MINOR). ✓ shipped.
- Items 4–8 → **1.5.0** (the guard or availability check may slip to 1.6.0 if scope grows).
- Google News → **1.6.0** or deferred to 2.0 if paired with breaking option reorganization.
