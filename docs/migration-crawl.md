# Migration and crawl optimization (1.8.0)

## Import from Yoast SEO or Rank Math

Use **Xenios SEO > Import / Export > SEO Metadata**. Back up the database first. The importer reads stored metadata in the current site's database; the source plugin need not be active. If active, the source plugin keeps frontend precedence until deactivated. The importer does not activate, deactivate, delete or alter another plugin's data.

1. Select the source and run a dry run. Content counts cover checked objects, skipped objects with no importable fields or conversion issues, and objects that are not editable. Ready/imported/unchanged/conflict/review/failed counts refer to individual fields. The scan does not persist Xenios data.
2. Review and download the report; resolve conflicts and conversion issues for the four supported fields. Confirm the import. Only missing Xenios fields are added, including the noindex flag when applicable. Existing explicit empty metadata rows are also preserved. Native slugs and permalinks are left alone; only explicitly stored custom canonical URLs are imported. The existing Xenios fallback image is never modified.
3. Keep the screen open. Batches process up to 50 object IDs at a time; stop after a batch if needed. Repeat scans/imports safely without duplicating already saved values. Do not edit the site/source configuration concurrently: there is no cross-request transaction or snapshot. The progress card distinguishes a completed dry run, successful import, reported issues, stopped and failed runs. Browser reports are not stored; the first 500 detail lines are displayed, first 50,000 downloadable; totals count all processed fields.
4. Review the migrated metadata and indexability before deactivating the source plugin. Separately configure any desired social images, schema or other settings in Xenios; the migration report does not inventory them. Validate actual page output afterward.

### Coverage

| Source | Stored representation |
| --- | --- |
| Yoast posts | `_yoast_wpseo_title`, `_yoast_wpseo_metadesc`, `_yoast_wpseo_canonical`, `_yoast_wpseo_meta-robots-noindex` |
| Yoast terms | `wpseo_taxonomy_meta` option, taxonomy and term ID keyed values |
| Rank Math posts and terms | `rank_math_title`, `rank_math_description`, `rank_math_canonical_url`, `rank_math_robots` |
| Inherited indexing | Saved Yoast `wpseo_titles` type defaults and Rank Math `rank-math-options-titles` type/global robots; current settings are copied as content-level noindex flags, not future dynamic defaults |

Supported variables are resolved to static text from the current content (title, term title/name, site name/description, separator, page, excerpt and post ID as applicable). `page` resolves to empty for the non-paginated sample. Unknown or invalid values are reported and skipped. No shortcodes or source plugin variable callbacks execute. Source title/description templates that are not stored per content, archive defaults, dynamic indexing policies, separate social title/description/image fields, advanced robots/nofollow, schema, scoring and redirects do not transfer. Only the four supported properties are inspected for conversion and reporting. Unrelated source fields, including other robots directives and global fallback images, are ignored without warnings. Global options are read only as needed for supported variable expansion and inherited noindex; no global settings are imported. Rank Math redirect migration is separately available from Xenios SEO > Import / Export > Redirects (see [redirect management](redirects.md)); it is not part of this metadata import. Imported metadata is not synchronized with the original plugin.

## Crawl optimization

All switches are independently disabled by default. Settings are in **Xenios SEO > Settings > Crawl**. Metadata controls remove core discovery output and selected headers. PHP can remove X-Powered-By only before headers are sent, not when a proxy or webserver adds it later. Removing REST/oEmbed discovery does not remove their endpoints. Disabling an individual feed suppresses its corresponding core discovery output and returns HTTP 404 for that feed context; Atom/RDF can be disabled independently of RSS. Third-party feed discovery may still be emitted. This may affect subscribers and syndication.

REST/search crawler rules and selected bot disallows modify WordPress's virtual robots.txt only; they are advisory, are not access control or deindexing, and do not modify a physical robots.txt. Existing directives are retained. Google-Extended is distinct from Google Search indexing. Only disable AdsBot if appropriate for the site's advertising. No internal search term rewriting, query parameter stripping, redirect rules, REST API route restrictions, background jobs or request logging. When another supported conflicting SEO plugin is active, Xenios crawl cleanup does not run.

The sparse, non-autoloaded `xseo_crawl` option is the only new storage. Uninstall removes it. No metadata-import-specific records or database tables are required. The existing schema mapping transfer remains separately available on the same Import / Export screen.

## v1.8.2 resource protection

Metadata migration rejects input or expanded template values larger than 64 KiB. Replacement bytes are bounded while constructing the value, and excessive expansion is reported for review rather than silently truncating or saving it. The portable four-field allowlist, native slugs, source data and existing Xenios values remain unchanged.
