# shadowgovernment.fyi

> Groundhogs are not real. We have the documents.

A satirical conspiracy blog that also works as a reproducible WordPress test site for a WordPress hosting platform. One command rebuilds the whole site, including content, media, plugins and edge cases, so every test run starts from the same place.

## What's in the repo

| Path | What it is |
|---|---|
| `public/wp-content/themes/shadowgov/` | Block child theme of Twenty Twenty-Five. The footer shows `Build v<version>`. |
| `public/wp-content/plugins/burrow-watch/` | Site plugin: a sightings table plus a MySQL view and trigger, forms that send mail, cron events, and `GET /wp-json/sg/v1/status` |
| `public/wp-content/mu-plugins/00-tinfoil.php` | mu-plugin that sorts first and sends `X-Tinfoil-Hat: on` |
| `plugins.lock` | Pinned third-party plugins (version and sha256) |
| `seed/` | Content, the image manifest and the seeder |
| `bin/` | `setup`, `seed`, `install`, `fixture`, `fetch-plugins`, `package`, `render-logo` |

WordPress core, `wp-config.php`, uploads and third-party plugins are not tracked.

## Local setup

Requires PHP 8.2+, MySQL, WP-CLI and `unzip`. Local defaults are in `wp-cli.local.yml`.

```sh
bin/setup            # download core, create config + DB, install, fetch plugins, seed
bin/setup --reset    # same, but drop all tables first
wp --path=public server --port=9001
```

The seed is idempotent. `bin/seed` **wipes all content** and rebuilds it. Tunables:

| Env | Default | |
|---|---|---|
| `SEED_DOSSIERS` | `160` | Generated "redacted dossier" images. With thumbnails, the default produces more than 1,000 upload files. |
| `SEED_LARGE_MB` | `300` | Size of `uploads/sg-raw/surveillance-feed-raw.bin` |
| `WP_CLI` | `wp` | WP-CLI command, e.g. `wp --allow-root` |

Images are generated with Imagick when it is available, and with GD otherwise.

## Seeding a hosted site

Releases are built by `.github/workflows/release.yml` when a `v*` tag is pushed. Each one is a `.tar.gz` or `.zip` containing the theme, the plugins (ours plus the pinned third-party ones), the mu-plugins and the seed tooling. It contains no core and no config. On a fresh site with WordPress already installed:

```sh
# Latest release (or swap latest/download for download/v0.1.0 to pin one)
mkdir -p ~/sg && curl -fsSL https://github.com/itspriddle/shadowgovernment.fyi/releases/latest/download/shadowgovernment.tar.gz \
  | tar xz -C ~/sg --strip-components=1
~/sg/bin/install --path="$HOME/public"     # copy overlay + seed (wipes content)
```

Each release has versioned assets (`shadowgovernment-0.1.0.tar.gz`) and version-less copies (`shadowgovernment.tar.gz`), so the `latest` URL above stays stable.

To build a release locally, run `bin/package [version]`. The output goes to `dist/`.

## What the site exercises

- **URL rewriting.** Absolute URLs appear in post content, menus (custom links), theme mods, `widget_block`, a serialized plugin option (`sg_settings`), Redirection rules, and JSON with escaped slashes (`sg_evidence_json` and Elementor's `_elementor_data`). Some links are deliberately `http://`, and one is hard-coded to `https://shadowgovernment.fyi/`.
- **Database.** Plugin-owned tables (Redirection, burrow-watch). A view and a trigger, whose status is reported by `/wp-json/sg/v1/status` and on the Report a Sighting page. Content in utf8mb4, including emoji, German, Japanese and Spanish.
- **Uploads.**
  - Volume: more than 1,000 files, and the total size can be raised with `SEED_LARGE_MB`.
  - One large file.
  - Format variants: WebP, AVIF and HEIC. Imports that fail are logged rather than fatal.
  - `uploads/sg-oddities/`: names with spaces and unicode, names containing a backslash or control character, a hidden file and directory, and a symlink.
- **Runtime.**
  - An mu-plugin that loads before any other mu-plugin.
  - Mail from Contact Form 7, from the sighting form, and from the daily cron digest.
  - Cron events `sg_debunk_pulse` (every 5 minutes) and `sg_daily_debunk`. The footer shows the time of the last run.
  - A scheduled future post.
- **Deploys and rollbacks.** `bin/package` stamps the release version into the theme and plugin. It shows in the footer and in the status endpoint, so you can see which build is live.

### Opt-in fixtures

These break or degrade a deploy on purpose. Use `bin/fixture <name> [--undo]`, or `bin/seed --with=a,b`.

| Fixture | Effect |
|---|---|
| `page-cache` | WP Super Cache with `advanced-cache.php` and `WP_CACHE` (writes to disk at runtime) |
| `const-config` | `const SG_THREAT_LEVEL` in `wp-config.php` |
| `external-symlink` | A symlink in `wp-content` that points outside the tree |
| `huge-page` | A page with more than 5 MB of content |
| `build-junk` | `node_modules/`, `.env*` and `*.log` files that a build should exclude |

## Images

`seed/images/manifest.json` lists 21 images. Each entry has a prompt, size and placement. All 21 are present. If a file is ever missing, the seeder substitutes a labeled placeholder. `seed/images/formats/` holds WebP, AVIF and HEIC versions of `phil-thermal.jpg`, made with `magick` at 1600px wide.

| File | Size |
|---|---|
| hero-burrow-surveillance.jpg | 2752×1536 |
| phil-animatronic-xray.jpg | 2752×1536 |
| burrow-antenna.jpg | 2752×1536 |
| groundhog-day-crowd.jpg | 2752×1536 |
| weather-control-tower.jpg | 2048×2048 |
| shadow-probability-chart.jpg | 2752×1536 |
| marmot-passport.jpg | 2752×1536 |
| woodchuck-ledger.jpg | 2752×1536 |
| acorn-transmitter.jpg | 2048×2048 |
| top-hat-committee.jpg | 2752×1536 |
| phil-thermal.jpg | 2752×1536 |
| dossier-cover.jpg | 1792×2400 |
| corkboard-red-string.jpg | 2752×1536 |
| japan-weather-robot.jpg | 2752×1536 |
| marmota-decoy.jpg | 2752×1536 |
| hibernation-dock.jpg | 2048×2048 |
| agent-trenchcoat.jpg | 1792×2400 |
| sighting-map.jpg | 2752×1536 |
| weather-balloon.jpg | 2752×1536 |
| redacted-memo.jpg | 1792×2400 |
| fur-sample-evidence.jpg | 2048×2048 |

The logo is `themes/shadowgov/assets/logo.svg`. To regenerate the PNGs, run `bin/render-logo`, which needs ImageMagick and macOS fonts.

## Updating third-party plugins

Edit the version in `plugins.lock`, then run `bin/fetch-plugins --update-hashes` and review the diff.
