=== Xenios SEO ===
Contributors: Kostas Chasiotis
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WordPress metadata controls. No crawling, scoring, tracking or custom tables.

== Description ==

* Edit meta title and description in Classic Editor or Gutenberg.
* Empty titles use the post title and site name; empty descriptions use the stored excerpt or content when available.
* Featured images supply Open Graph and Twitter images, with an optional Media Library fallback in Settings > Xenios SEO.
* Open Graph and Twitter metadata is emitted for public singular content, including a static homepage. WordPress handles standard canonical and robots output.
* Known conflicting SEO plugins take precedence.

== Installation ==

1. Upload the installable xenios-seo.zip from Plugins > Add New > Upload Plugin.
2. Activate Xenios SEO.
3. Optionally choose a default social thumbnail in Settings > Xenios SEO.

== Frequently Asked Questions ==

= Does this crawl or score pages? =
No. Metadata is calculated only when the relevant page is requested.

= Does it create database tables? =
No. It uses WordPress post meta and one site option. Deleting the plugin preserves custom titles and descriptions.

== Changelog ==

= 1.0.1 =
* Add repository-owned tests, Docker runner, production packaging and version history.
* Avoid obsolete option creation and repeated option initialization on front-end requests.
* Harden title output, description fallbacks, media settings and editor saves.
* Prevent duplicate editor controls and improve Gutenberg state updates.
* Complete basic social metadata and suppress Xenios output for protected or preview content.

= 1.0.0 =
* Initial lightweight SEO plugin.
