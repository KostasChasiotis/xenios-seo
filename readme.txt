=== Xenios SEO ===
Contributors: Kostas Chasiotis
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WordPress metadata controls. No crawling, scoring, tracking or custom tables.

== Description ==

* Edit meta title and description in Classic Editor or Gutenberg.
* Empty titles use the post title and site name; empty descriptions use the stored excerpt or content when available.
* Featured images supply Open Graph and Twitter images, with an optional Media Library fallback in Settings > Xenios SEO.
* Open Graph and Twitter metadata is emitted for public singular content, including a static homepage. Optional canonical URL overrides and noindex use the core WordPress canonical and robots filters without duplicate output or redirects.
* Edit title, description, canonical and noindex for existing categories, tags and public, viewable custom taxonomy terms in their native edit screens. Term archives use the global social image and self-canonical pagination.
* The posts index uses the assigned posts page's existing SEO fields and featured image, or site name, tagline and global social image for the latest-posts homepage. Both use pagination-aware canonicals and titles.
* Known conflicting SEO plugins take precedence.

== Installation ==

1. Upload the installable xenios-seo.zip from Plugins > Add New > Upload Plugin.
2. Activate Xenios SEO.
3. Optionally choose a default social thumbnail in Settings > Xenios SEO.

== Frequently Asked Questions ==

= Does this crawl or score pages? =
No. Metadata is calculated only when the relevant page is requested.

= Does it create database tables? =
No. It uses WordPress post meta, term meta and one site option. Deleting the plugin preserves user-authored SEO metadata.

== Changelog ==

= 1.0.4 =
* Support the dedicated posts page and latest-posts homepage without new settings or storage.
* Use page-one canonical overrides and self-canonical pagination; preserve existing indexing restrictions.
* Add posts index unit and real WordPress integration coverage.

= 1.0.3 =
* Add taxonomy SEO metadata in native term edit screens.
* Use term metadata, archive canonicals, pagination-aware titles and global social image.
* Extend unit and WordPress integration tests.

= 1.0.2 =
* Add optional canonical URL and noindex controls in both editors.
* Use core WordPress canonical and robots filters; preserve default behavior and existing restrictions.
* Extend unit, Gutenberg and real WordPress integration tests.

= 1.0.1 =
* Add repository-owned tests, Docker runner, production packaging and version history.
* Avoid obsolete option creation and repeated option initialization on front-end requests.
* Harden title output, description fallbacks, media settings and editor saves.
* Prevent duplicate editor controls and improve Gutenberg state updates.
* Complete basic social metadata and suppress Xenios output for protected or preview content.

= 1.0.0 =
* Initial lightweight SEO plugin.
