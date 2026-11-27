# Xenios SEO

Lightweight WordPress SEO plugin for basic on-page metadata. No crawler, SEO score, keyword analysis, background task, custom database table, external service or runtime build step.

Current version: **1.0.4**. See [versions.md](versions.md).

## Features

- Meta title and description in Classic Editor and the Gutenberg document sidebar, with character counters and a title placeholder action. Public custom post types use the sidebar if REST metadata is supported, otherwise the metabox.
- Automatic title: `Post title - Site name` when no custom title is supplied. The placeholder is not automatically stored.
- Automatic description: custom text, otherwise explicit excerpt, otherwise plain text from the saved post content (maximum 160 characters for generated descriptions). No rendering of content, blocks or shortcodes to generate metadata. Empty descriptions are omitted. Page-builder content stored outside the post may require a manual description.
- Featured image for social previews, then optional global image selected from WordPress Media Library. No separate per-post social image field.
- Open Graph and Twitter tags: title, description, image, image alt when available; Open Graph also includes type, URL and site name.
- Public singular content, including a static homepage. Optional canonical URL and noindex controls in both editors. Blank canonical retains WordPress's URL (including its pagination logic); noindex off preserves core and other robots directives. Xenios uses core filters rather than printing duplicate tags or changing redirects. A custom canonical also supplies `og:url`. Structured data is planned; sitemap management and redirects are out of scope.
- Taxonomy archives: categories, tags and public, publicly queryable custom taxonomies. Edit an existing term in its native WordPress edit screen to set the same four SEO fields, with counters and a live title placeholder. Default title is `Term name - Site name`; the stored term description supplies a sanitized, maximum-160-character fallback. The existing global image is used for social previews. WordPress core does not emit a canonical for term archives, so Xenios emits one archive-specific canonical. The optional override applies to page one only; paginated archives retain their own clean canonical URL and receive a `Page N` title suffix. Noindex applies to every page of that term archive. Non-public taxonomies, search, feed, embed and 404 queries are excluded.
- Posts index: for a dedicated page assigned in Settings > Reading, use its existing four SEO fields, post title/excerpt/content fallbacks, and featured image or global fallback. For the latest-posts homepage, use the site name, sanitized site tagline (omit if empty), global social image and core robots defaults; there are no separate fields. Both index types have their own canonical and pagination-aware title. Page-one custom canonical overrides never replace paginated URLs; assigned-page noindex applies to all its index pages. No metadata is inherited from the post loop. Protected or non-public assigned pages are excluded.
- Known conflicting SEO plugins suppress Xenios front-end output. This is detection of selected providers, not a guarantee against theme or arbitrary third-party duplicates.
- Protected/private content and previews do not receive Xenios head tags. The registered meta fields use normal WordPress REST permissions; this is not a private-data storage mechanism.

## Storage

WordPress uses the installation's existing table prefix.

| Table | Key | Value |
| --- | --- | --- |
| `wp_postmeta` | `_xseo_title` | Optional custom title |
| `wp_postmeta` | `_xseo_description` | Optional custom description |
| `wp_postmeta` | `_xseo_canonical` | Optional absolute HTTP(S) canonical URL |
| `wp_postmeta` | `_xseo_noindex` | Optional enabled flag (`1`) |
| `wp_termmeta` | `_xseo_title` | Optional custom term title |
| `wp_termmeta` | `_xseo_description` | Optional custom term description |
| `wp_termmeta` | `_xseo_canonical` | Optional term canonical override |
| `wp_termmeta` | `_xseo_noindex` | Optional enabled term flag (`1`) |
| `wp_options` | `xseo_default_thumbnail_id` | Global fallback attachment ID (non-autoloaded) |

Featured image data is managed by WordPress. Computed fallbacks are not stored. Posts index support uses the assigned page's existing post metadata or the existing site name and tagline; it adds no storage keys. Classic Editor and the native term editor remove cleared meta rows; term SEO fields are not exposed through REST because the term editor uses a native form. Gutenberg uses the core REST meta API and may retain empty or disabled values when existing values are cleared. Noindex defaults to off; enabling it does not override existing nofollow or site-wide indexing restrictions. Canonical overrides accept absolute HTTP(S) URLs without credentials or fragments, including cross-domain URLs and query strings; invalid values revert to the default. There is no separate SEO image record, custom table or cache/transient.

The fallback option is initialized on activation and on the plugin settings screen, not every front-end request. The unused `xseo_default_description` option from 1.0.0 is removed at the same point. Existing fallback images and custom metadata are preserved. WordPress 6.4+ also corrects autoload for a previously existing fallback option using its native API. On older WordPress, an already-existing autoloaded option is not changed by the new helper; fresh installs use non-autoload.

Uninstall removes the fallback and obsolete description options for the current site while preserving per-post and per-term SEO values. WordPress removes term metadata when a term is deleted. Network-wide multisite lifecycle cleanup is not implemented.

## Local development and tests

The repository follows the Xenios Reservations pattern: `test.sh`, disposable Docker Compose stack, PHP unit/integration tests, and `results.md`. The independent Node smoke suite tests Gutenberg state without npm dependencies. No WooCommerce, Stripe or Mailpit is needed for SEO.

Requirements: Bash, Docker Engine/Desktop and Compose v2 with `up --wait`, `zip` and `unzip`. The default baseline matches the supplied Reservations repository: WordPress 6.8.3 / PHP 8.3 with MariaDB 10.11. The Node smoke image is Node 22. Set `WORDPRESS_IMAGE` in the environment or `.env` to test another compatible WordPress image.

```sh
./test.sh              # package check, unit, JS and real WordPress integration
./test.sh unit         # PHP unit suite only
./test.sh integration  # WordPress integration only
./test.sh js           # Gutenberg JS smoke suite only
./test.sh smoke        # installation and activation only
```

The runner creates a unique Compose project, uses a fresh database and no host ports, writes `results.md`, and removes its containers, network and volumes on exit. Non-zero exit means the requested run was not successful. Test on local disposable data only.

Without Docker, local smoke checks are available:

```sh
php tests/unit.php
node tests/admin-flow.cjs
bash tests/package.sh
```

For manual testing use `make up` (or `make up WP_PORT=8082`), then open `http://localhost:8080/wp-admin/` (adjust port if overridden). The local credentials are `admin` / `admin-local-only`. Use `make logs` if bootstrap is still running; `make down` stops the dev stack, and `make reset` removes only its local volumes. The dev stack is separate from automated runs.

See [tests/README.md](tests/README.md) for coverage and remaining manual verification.

## Create the installable ZIP

Run from the repository root:

```sh
./package.sh
```

This creates `xenios-seo.zip` with a single `xenios-seo/` plugin directory. It includes the plugin entry point, uninstall file, readme.txt and runtime includes/assets (and optional languages/license). It excludes tests, Docker, local settings, development documentation and reports. An optional argument sets the output filename. The archive is staged, verified and then moved into place. Run and review the complete test suite before releasing; packaging itself does not imply a passing integration run.

Upload the ZIP through WordPress Plugins > Add New > Upload Plugin.
