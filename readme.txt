=== Xenios SEO ===
Contributors: Kostas Chasiotis
Requires at least: 6.0
Requires PHP: 8.1
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight WordPress metadata controls. No crawling, scoring or tracking. One indexed table for redirect rules.

== Description ==

* Unified Xenios SEO metabox in Classic Editor and Gutenberg, and a matching native term editor, with SEO and administrator-only Schema tabs.
* Preview Google, Meta and X/Twitter cards above the post metadata fields as values change; saved body/permalink fallbacks refresh on save.
* Empty titles use the post title and site name; empty descriptions use the stored excerpt or content when available.
* Featured images supply Open Graph and Twitter images, with an optional Media Library fallback in Xenios SEO > Settings > SEO.
* Open Graph and Twitter metadata is emitted for public singular content, including a static homepage. Optional canonical URL overrides and noindex use the core WordPress canonical and robots filters without duplicate output or redirects.
* Edit title, description, canonical and noindex for existing categories, tags and public, viewable custom taxonomy terms in their native edit screens. Term archives use the global social image and self-canonical pagination.
* The posts index uses the assigned posts page's existing SEO fields and featured image, or site name, tagline and global social image for the latest-posts homepage. Both use pagination-aware canonicals and titles.
* Configurable Schema.org graphs: global and conditional mappings, independent instances, nested fields, references, ACF repeaters and local post/term overrides. No automatic schema until a mapping is enabled.
* Import compatible Yoast and Rank Math SEO metadata from the dedicated Import / Export submenu, with dry run, additive batches and conflict reporting.
* Opt-in crawl cleanup for discovery links, feed endpoints, emoji resources and virtual robots.txt; no REST API disabling or URL parameter cleanup.
* Native XML sitemap management: select public post types, taxonomies and authors, filter post types by taxonomy terms and exclude individual content. Excludes noindex, protected and off-canonical entries before pagination. No crawling or generated XML files.
* Manage indexed exact and pattern redirects, optional automatic URL-change aliases, CSV transfer and Rank Math redirect migration; exclude redirected URLs from native sitemaps.
* Import/export central schema mappings as versioned JSON. New mappings are disabled and existing mappings are not overwritten.
* Known conflicting SEO plugins take precedence; the standalone Xenios Schema plugin suppresses Xenios SEO structured data while active.

== Installation ==

1. Upload the installable xenios-seo.zip from Plugins > Add New > Upload Plugin.
2. Activate Xenios SEO.
3. Optionally choose a default social thumbnail in Xenios SEO > Settings > SEO.
4. Review the sitemap providers, crawl controls and redirect settings; add schema mappings as required.

For an existing installation, back up the database and plugin files, then replace the existing plugin with the new ZIP. Do not delete the plugin before upgrading: uninstall removes its global settings and central schema mappings. Existing post/term metadata and redirect rules are preserved on uninstall, but global configuration must be restored from a backup or reconfigured.

== Frequently Asked Questions ==

= Does this crawl or score pages? =
No. Metadata is calculated only when the relevant page is requested.

= Does it create database tables? =
One indexed table for redirects; SEO metadata still uses WordPress post meta, term meta and non-autoloaded options. Uninstall removes global settings and mappings but preserves user-authored post and term SEO metadata and redirect rules.

== Changelog ==

= 2.1.0 =
* Map complete PostalAddress and GeoCoordinates nodes independently to saved ACF Google Map fields. Supports current content, repeater subfields and default options-page storage. Existing manual mappings remain supported.
* Extract only available address components; validate coordinate pairs. No Google API requests, schema migration or additional dependencies.

= 2.0.0 =
* Stable milestone prepared from the verified 1.8.2 baseline: unified SEO editor, configurable structured data, focused metadata migration, opt-in crawl cleanup, native XML sitemaps and indexed redirect rules.
* No new features or data migrations. Existing settings, metadata, mappings and redirect rules are preserved during an upgrade.
* Synchronize release identifiers and extend production package and lifecycle verification. See the repository release checklist before publication.

= 1.8.2 =
* Harden redirect query protection and explicit parameter precedence, including PHP-normalized keys; prevent query forwarding across legacy absolute scheme changes.
* Reduce sitemap redirect-scan work and repeated indexed lookups; verify exact redirect index definitions and stale chain updates.
* Bound SEO migration template expansion. No new tables, options, dependencies or frontend assets.

= 1.8.1 =
* Consistent rounded tabs for Xenios settings, transfers and content previews; one card per active settings or transfer tab with horizontal section dividers.
* Presentation-only changes, scoped to Xenios SEO components.

= 1.8.0 =
* Reorganize the Xenios SEO menu into Schema Mappings, Redirect Rules, Import / Export and Settings, with independent settings and transfer tabs.
* Automatically recognize current and staging/production destinations during Rank Math import; review other origins explicitly.
* Add read-only redirect chain inspection and explicit safe individual/bulk shortening.
* Consistent scoped cards, progress and completion summaries. No storage changes, new dependencies or frontend assets.

= 1.7.2 =
* Return an explicit 404 for disabled author sitemap requests.
* Correct the case-insensitive redirect integration fixture lookup and append failed test details after the final status in results.md.

= 1.7.1 =
* Store new same-site redirect destinations as portable relative paths.
* Accept an explicit original site URL during Rank Math import and aggregate external-forwarding notices. Existing rules remain untouched.

= 1.7.0 =
* Add indexed redirect rules, URL testing, CSV transfer and compatible Rank Math redirect migration.
* Add optional automatic 404-only aliases for published URL changes and native sitemap filtering for manual redirect sources.
* No request logging, ordinary frontend database writes, external requests or background jobs.

= 1.6.0 =
* Extend native WordPress sitemaps with configurable providers, direct taxonomy membership rules, and individual post/term exclusion controls.
* Apply eligibility filters before native pagination; include valid post modification dates and optional legacy sitemap index redirect.
* Add a non-autoloaded sitemap option and sparse per-content exclusion metadata. No new tables, cron jobs, persistent plugin caches or frontend assets.

= 1.5.1 =
* Restrict Yoast and Rank Math import to titles, descriptions, explicit canonical URLs and noindex; silently ignore unrelated fields and leave global settings and native slugs untouched.
* Simplify migration reports while retaining dry runs, batch processing and conflict protection.

= 1.5.0 =
* Move post previews above title and description fields.
* Add a dedicated Import / Export page with Yoast and Rank Math post/term metadata migration and existing schema transfer.
* Add opt-in crawl cleanup controls. All are disabled by default; no REST API disabling, query rewriting, source data removal or custom tables.

= 1.4.0 =
* Top-level Xenios SEO admin menu with SEO Settings and Schema Settings and a transparent recolorable SVG.
* One tabbed native SEO/Schema editor for Classic, Gutenberg and public terms; existing fields and permissions preserved.
* Stateless Google, Meta and X/Twitter previews with shared frontend description and image fallbacks. No new storage or public assets.

= 1.3.1 =
* Harden protected-content REST responses, nested ACF source handling, preview sample validation, schema resource bounds and failed-save reporting.
* Optimize request-local schema registry lookups and reduce duplicated admin configuration payloads. No new storage, dependencies or frontend assets.

= 1.3.0 =
* Save mappings on their own edit screen.
* Search-select saved public content for stateless JSON-LD preview.
* Add Event, VideoObject, VacationRental, TouristDestination and ProfilePage schemas and reusable nested definitions.

= 1.2.4 =
* Allow Product brand references to Organization and its subtypes, while retaining nested Brand objects.

= 1.2.3 =
* Use native date and time controls for static schema values, including optional time and timezone offset for date/time properties. Existing mappings and dynamic sources are unchanged.

= 1.2.2 =
* Add on-demand, stateless JSON-LD preview in the central mapping editor, with saved public content selection, unsaved field changes, effective graph, validation messages and copy.
* No preview settings, metadata, transients or persistent preview cache.

= 1.2.1 =
* Add admin-only JSON import/export for central schema mappings; preserve IDs and references, merge without overwriting, and review new mappings before enabling.
* Clear static media/post IDs by default; retain them explicitly for the same database. No new storage.

= 1.2.0 =
* Add LocalBusiness, TravelAgency, Restaurant, LodgingBusiness, Hotel, Article, NewsArticle, BreadcrumbList, Service and Review. Extend Organization, BlogPosting, Person and Product.
* Shared business and article definitions, multiple authors, opening hours, nested reviews and subtype references. Preserve existing mappings and storage.
* Update FAQ guidance after Google removed FAQ rich results.

= 1.1.4 =
* Add nested Product AggregateRating with static and dynamic data sources. Validate rating scale and integer counts; allow Product with a valid Offer or AggregateRating.

= 1.1.3 =
* Full-width mapping editor, native Media Library for static images and lists, and schema-defined availability/currency dropdowns with dynamic sources retained.

= 1.1.2 =
* Adopt compact ACF-style mapping tables with expandable properties, live source/value summaries and nested object/list tables.
* Keep advanced settings collapsed by default and preserve independent property expansion state during editing.
* Existing schema configuration, storage and rendering behavior are unchanged.

= 1.1.1 =
* Replace the central mapping accordion with a WordPress-style list and dedicated add, edit and delete confirmation screens.
* Preserve local schema expansion state during edits, and clarify nested schema and repeater labels.
* Save one mapping at a time without changing unrelated mappings or their references. Existing configuration is preserved.

= 1.1.0 =
* Add mapping-driven modular Schema.org engine, visual mapping editor and local overrides.
* Support Product, TouristTrip, TouristAttraction, FAQPage, Organization and other reusable modules.
* Require PHP 8.1+ for typed schema definitions.
* Add schema unit, editor and WordPress integration coverage.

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
