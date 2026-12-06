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
bun run build      # WordPress.org release zip -> release/wporg/
bun run build:github  # GitHub release zip -> release/github/
```

Release zips get version placeholders (version, tagline, tested-up-to) filled
from `package.json` and an `index.php` guard in every directory.


