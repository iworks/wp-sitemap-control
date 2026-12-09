=== Sitemap Control ===
Contributors: iworks
Donate link: https://ko-fi.com/iworks?utm_source=wp-sitemap-control&utm_medium=readme-donate
Tags: sitemap.xml, sitemap, post type, post types
Requires at least: PLUGIN_REQUIRES_WORDPRESS
Tested up to: PLUGIN_TESTED_WORDPRESS
Stable tag: PLUGIN_VERSION
Requires PHP: PLUGIN_REQUIRES_PHP
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

PLUGIN_TAGLINE

== Description ==

Sitemap Control allows you to easily manage which post types and taxonomies are included in your WordPress site's built-in [sitemap][]. By default, all public post types and taxonomies appear in the [sitemap][], but with this plugin, you can include or exclude specific content types to better control your site's SEO and indexing.

**Key Features:**
- Include or exclude selected post types and taxonomies from your sitemap.
- Exclude individual taxonomy terms from the sitemap.
- Exclude individual entries, such as the Privacy Policy page, from the sitemap.
- Bulk actions ("Exclude from sitemap" / "Include in sitemap"), a "Sitemap" column, quick edit, and one-click row actions on the entries and terms list tables.
- Optional integration with [Simple SEO Improvements][]: entries marked "noindex" are automatically excluded from the sitemap.
- Search-engine notifications: "Sitemap:" line in robots.txt and IndexNow pings (Bing, Yandex, Seznam, Naver, Yep) when entries change.
- Include or exclude the authors (users) sitemap.
- Optionally add the last modified date (`lastmod`) to sitemap entries.
- Fast on large sites: exclusion lookups are cached and invalidated automatically when content changes.
- Simple configuration via the WordPress admin menu.
- Compatible with WordPress 6.0+ and PHP 8.0+.
- Supports translation and is open source.

This plugin is ideal for site owners who want more granular control over their sitemap and wish to prevent certain content from being indexed or archived by search engines. [Learn more about sitemaps][].

The configuration allows you to turn off individual content from the sitemap - an example is "Privacy Policy", which we do not need to have in our sitemap, and by combining the plugin capabilities [Simple SEO Improvements][] we can also avoid indexing and archiving it.

[sitemap]: https://make.wordpress.org/core/2020/07/22/new-xml-sitemaps-functionality-in-wordpress-5-5/
[Learn about sitemaps]: https://developers.google.com/search/docs/advanced/sitemaps/overview
[Simple SEO Improvements]: https://wordpress.org/plugins/simple-seo-improvements/
[iWorks Options module]: https://github.com/iworks/wordpress-options-class
[iWorks Rate module]: https://github.com/iworks/iworks-rate

= See room for improvement? =

Great! There are several ways you can get involved to help make PLUGIN_TITLE better:

1. **Report Bugs:** If you find a bug, error or other problem, please report it! You can do this by [creating a new topic](https://wordpress.org/support/plugin/wp-sitemap-control/) in the plugin forum. Once a developer can verify the bug by reproducing it, they will create an official bug report in [GitHub](PLUGIN_GITHUB_WEBSITE) where the bug will be worked on.
2. **Suggest New Features:** Have an awesome idea? Please share it! Simply [create a new topic](https://wordpress.org/support/plugin/wp-sitemap-control/) in the plugin forum to express your thoughts on why the feature should be included and get a discussion going around your idea.
3. **Issue Pull Requests:** If you're a developer, the easiest way to get involved is to help out on [issues already reported](PLUGIN_GITHUB_WEBSITE/issues) in GitHub. Be sure to check out the [contributing guide](PLUGIN_GITHUB_WEBSITE/blob/master/contributing.md) for developers.

Thank you for wanting to make PLUGIN_TITLE better for everyone!

== Installation ==

There are 3 ways to install this plugin:

= The super-easy way =

1. **Login** to your WordPress Admin panel.
1. **Go to Plugins > Add New.**
1. **Type** ‘Sitemap Control’ into the Search Plugins field and hit Enter. Once found, you can view details such as the point release, rating, and description.
1. **Click** Install Now. After clicking the link, you’ll be asked if you’re sure you want to install the plugin.
1. **Click** Yes, and WordPress completes the installation.
1. **Activate** the plugin.
1. A new menu `Sitemap` in `Settings` will appear in your Admin Menu.

***

= The easy way =

1. Download the plugin (.zip file) on the right column of this page.
1. In your Admin, go to menu Plugins > Add.
1. Select button `Upload Plugin`.
1. Upload the .zip file you just downloaded.
1. Activate the plugin.
1. A new menu `Sitemap` in `Settings` will appear in your Admin Menu.

***

= The old and reliable way (FTP) =

1. Upload `Sitemap Control` folder to the `/wp-content/plugins/` directory.
1. Activate the plugin through the 'Plugins' menu in WordPress.
1. A new menu `Sitemap` in `Settings` will appear in your Admin Menu.

== Frequently Asked Questions ==

= I do not see bulk actions / the "Sitemap" column on the entries list =

Bulk actions, the "Sitemap" column, quick edit, and row actions appear only for post types with the **"Allow exclusion"** option enabled (Settings → Sitemap → the post type section). For taxonomy terms, the bulk actions appear on taxonomies with term exclusion fields enabled.

= I do not see /wp-sitemap.xml =

The site needs to be public. If you ask for no indexing, then a sitemap is not available.


= What is a sitemap? =

A sitemap is a file where you provide information about the pages, videos, and other files on your site. Search engines read this file to more intelligently crawl your site.

== Screenshots ==

1. Global configuration - post types settings.
2. Global configuration - taxonomies settings.
3. Global configuration - misc settings.
4. Post edit screen - exclude from sitemap.xml
5. Taxonomy term edit screen - exclude from sitemap.xml


== Changelog ==

Project maintained on github at [iworks/wp-sitemap-control](https://github.com/iworks/wp-sitemap-control).

= 1.3.2 - 2026-xx-xx =
* **New**: Health panel on the settings page — detects active third-party sitemap generators (Yoast, Rank Math, AIOSEO, SEOPress, GSG, Slim SEO, JetPack), verifies core sitemaps are enabled and counts the Sitemap lines in robots.txt.
* **New**: Option to exclude password protected entries from the sitemap (Misc → "Exclude password protected"; enabled by default).
* **New**: "Exclude terms without published posts" option (Misc; enabled by default — the WordPress core default made explicit and toggleable; disabling keeps empty term archives in the sitemap).
* **New**: WP-CLI commands: `wp sitemap-control status` (the same summary as the Site Health "Info" section, as a key/value table), `wp sitemap-control flush-cache`, and `wp sitemap-control exclude|include <id>...` (validated post IDs, per-ID success/skip report, excluded-IDs cache flush). Registered only under WP-CLI; no secrets printed.
* **New**: "Sitemap Control" section on the Site Health "Info" tab summarizing the sitemap settings: sitemap URL, core sitemaps state, robots.txt Sitemap line, lastmod, IndexNow, noindex integration, included and excluded post types & taxonomies, media sitemap state, authors in the users sitemap, per-entry include/exclude counts and detected other sitemap plugins.
* **Fix**: Declared the `$options` property in the base class so subclasses (search-engines, taxonomies) no longer trigger an "Undefined property" warning on load.
* **Fix**: The `robots_txt` filter can fire before a module's `init` ran (core sitemaps init triggers the options layer, which renders the health panel re-entrantly); the search-engines module and the health panel now guard against this, eliminating an infinite recursion that could hang requests when combined with other robots.txt plugins (e.g. Simple SEO Improvements).
* **Tests**: The autoloader consistency test now also guards base-class property declarations. New WP-CLI runtime suites cover the password-protected exclusion counter and the `wp sitemap-control` commands (skipped automatically when no local install is available).

= 1.3.1 - 2026-12-07 =
* **Fix**: Fixed the class autoloader so class files with a dash in their name (e.g. the search-engines module) are instantiated with the correct class name.
* **Tests**: Added an autoloader consistency test guarding the file-name-to-class-name mapping.
* **Build**: `bun run build` now produces both the WordPress.org and GitHub release zips in one run, `build:wporg` builds the wp.org zip only; agent/session directories (e.g. `.playwright-mcp/`) are excluded from release packages and fail the build if found.

= 1.3.0 - 2026-12-06 =
* **New**: Bulk actions "Exclude from sitemap" / "Include in sitemap" on the posts and terms list tables, a "Sitemap" column with quick-edit support on posts lists, and toggle row actions on both lists.
* **New**: Optional integration with the [Simple SEO Improvements][] plugin - entries marked "noindex" can be automatically excluded from the sitemap, via the new `sitemap_control_excluded_post_ids` filter (requires Simple SEO Improvements 2.4.1+).
* **Performance**: The sitemap exclusion lookup is now cached in a transient (invalidated on post and meta changes) instead of running a query on every sitemap request.
* **Security**: Added nonce verification and a capability check (`edit_term`) when saving the term "exclude from sitemap" setting, preventing CSRF.
* **Security**: The per-entry "exclude from sitemap" meta is now saved only after checking `edit_post` capability, autosaves, and revisions.
* **New**: Search-engine integration: a "Sitemap:" line is added to robots.txt (used by Google, Bing, and others to discover the sitemap), and changed entries are pushed to IndexNow (Bing, Yandex, Seznam, Naver, Yep). Both are separate switches in the settings.
* **Dependencies**: Updated the [iWorks Options module][] to version 3.1.2 and the [iWorks Rate module][] to version 2.3.3.
* **Fix**: The GitHub updater no longer interferes with updates of other plugins or themes - it only acts on its own upgrade and no longer moves unrelated download directories.
* **Fix**: Hardened the updater HTTP transport (`wp_safe_remote_get` with a timeout) and fixed the plugin details popup path.
* **Fix**: Escaped the sitemap `<link>` title and URL in the HTML head.
* **Fix**: Corrected malformed `</label>` markup in the post edit metabox.

= 1.2.2 - 2026-07-24 =
* **Dependencies**: Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 3.1.1 and the [iWorks Rate](https://github.com/iworks/iworks-rate) module to version 2.3.2.
* **Improvements**: Improved build process for better performance and efficiency.

= 1.2.1 (2025-10-16) =
* Resolved an issue in which the option object was initialized prematurely. [#4](https://github.com/iworks/wp-sitemap-control/issues/4) & [#5](https://github.com/iworks/wp-sitemap-control/issues/5). Props for [Katarzyna Janoska](https://github.com/anoriell).
* Updated the [iWorks Rate](https://github.com/iworks/iworks-rate) module to version 2.3.2.
* Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 3.0.8.

= 1.2.0 (2025-07-05) =
* Exclude taxonomies from sitemap [#1](https://github.com/iworks/wp-sitemap-control/issues/1).
* Updated the [iWorks Rate](https://github.com/iworks/iworks-rate) module to version 2.3.1.
* Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 3.0.7.
* Added sitemap.xml links for debugging.

= 1.1.2 (2025-03-28) =
* Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 2.9.9.

= 1.1.1 (2025-03-12) =
* Added translation support to [GitHub releases](https://github.com/iworks/wp-sitemap-control/releases).
* Enhanced plugin update mechanism for smoother updates from GitHub releases.
* Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 2.9.8.

= 1.1.0 (2025-02-13) =
* Updated the [iWorks Options](https://github.com/iworks/wordpress-options-class) module to version 2.9.4.
* Updated the [iWorks Rate](https://github.com/iworks/iworks-rate) module to version 2.2.3.
* The `_load_textdomain_just_in_time()` notice has been fixed. [#3](https://github.com/iworks/wp-sitemap-control/issues/3). Props for [nestle49](https://github.com/nestle49).
* Improved build process for better performance and efficiency.

= 1.0.7 (2024-02-16) =
* Missing translation domain names have been added.
* The function `date()` has been replaced by the function `gmdate()`.
* The [iWorks Options](https://github.com/iworks/wordpress-options-class) module has been updated to 2.9.1.
* The [iWorks Rate](https://github.com/iworks/iworks-rate) module has been updated to 2.1.8.
* The minimum PHP version has been bumped up from 7.2 to 8.0.
* The minimum WordPress version has been bumped up from 5.0 to 6.0.

= 1.0.6 (2022-02-16) =
* Cleaned plugin headers.
* Updated development tools.
* Updated iWorks Options to 2.8.1.

= 1.0.5 (2022-01-21) =
* Updated iWorks Options to 2.8.0.

= 1.0.4 (2022-01-20) =
* Fixed problem with `set_plugin` method.

= 1.0.3 (2022-01-20) =
* Added ability to exclude single entry from sitemap.xml.
* Added ability to select/deselect all post types.
* Added ability to select/deselect all taxonomies.
* Renamed directory `vendor` into `includes`.
* Updated iWorks Options to 2.7.3.
* Updated iWorks Rate to 2.0.6.

= 1.0.2 (2021-02-01) =
* Fixed wrong date format for `lastmod` tag.

= 1.0.1 (2020-12-02) =
* Fixed wrong method call. Props for Maciej Kuchnik.

= 1.0.0 =
* Init version. Props for [Sebastian Miśniakiewicz](https://profiles.wordpress.org/sebastianm/) for inspiration.

== Upgrade Notice ==

