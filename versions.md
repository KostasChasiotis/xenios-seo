# Xenios SEO versions

## 1.1.3 — full-width schema editor, static media and enum choices

- Remove the schema editor width cap. Use the native WordPress Media Library for all static image and image-list fields, retaining manual URLs and attachment IDs. Single selection replaces the value; multiple selection appends distinct IDs. Media scripts are enqueued only on schema editor screens, never by the frontend or schema list.
- Add reusable blueprint-level backed-enum declarations. Offer availability exposes all 12 Schema.org ItemAvailability members (v30.1); price currency uses the existing Currency enum. Dynamic sources remain available, and valid short names/legacy HTTP availability URIs normalize to canonical HTTPS URIs. Invalid optional availability is omitted. Existing saved configuration is preserved; no database changes.
- Extend PHP, JavaScript, packaging and WordPress integration regression coverage for media IDs, enum choices and normalization, editor asset loading and local overrides.

Verification: 161 existing PHP checks, 130 schema checks, both Node editor suites, syntax and package checks pass locally. Chromium fixtures using actual schema blueprints passed full-width and responsive layout, enum selection and simulated media selection. The actual WordPress Media Library, real Docker integration and live ACF verification remain pending.

## 1.1.2 — compact schema mapping editor

- Replace vertically expanded property forms with ACF-style tables showing property, source, value and actions. Add nested object/list tables with repeater context, clear source labels and live summaries.
- Collapse existing properties and advanced settings by default; open newly mapped properties. Preserve independent expansion state through edits and manual list item removal. Responsive layout for narrow admin screens.
- Apply the same editor to central and local mappings. No mapping format, database, renderer or automatic relationship changes.
- Extend JavaScript smoke coverage for compact rows, live summaries, unchanged payloads and expansion state.

Verification: 161 existing PHP checks, 84 schema checks, both Node suites and packaging/syntax checks pass locally. Standalone Chromium fixtures using actual FAQPage and Product blueprints passed interactions and width checks at 1180, 800 and 430 px. Docker and live WordPress/ACF admin verification pending.

## 1.1.1 — schema mapping administration

- Replace the central accordion with a native-style mapping list, dedicated add/edit screens and a POST-backed delete confirmation. Show mapping name, schema type, scope, enabled status and mapped top-level property count.
- Save one mapping per operation, preserving existing IDs, references, scope and unrelated configuration; retain stale-form detection, nonce/capability checks and aggregate configuration limits. No new storage or migration.
- Keep expanded/collapsed state in local schema editors across add/remove and field changes. Clarify nested schema object and ACF repeater labels. Schema rendering and relationship behavior remain unchanged.
- Add regression checks for single-mapping mutations, list and form markup, and local accordion state.

Verification: 161 existing and 84 schema PHP checks, Node editor smoke suites and package/syntax checks pass locally. Docker integration and real browser verification pending.

## 1.1.0 — verified automated baseline (structured data mappings)

- Port modular schema definitions, registry, blueprints and value objects from Xenios Schema, with TouristTrip registration and new WebSite/CollectionPage root schemas.
- Introduce explicitly configured global, post-type, taxonomy, post-type-archive, posts-index and homepage mappings. Multiple instances of the same type retain independent IDs; references only target applicable, valid nodes.
- Add visual mapping builder with nested properties, registered ACF raw fields/repeaters, list items, typed nested landmarks, safe transformers and local inherit/disable/replace/add actions in Classic, Gutenberg and term edit screens.
- Store one optional non-autoloaded mapping option and sparse post/term overrides; no custom tables, runtime dependencies, crawling or background tasks.
- Harden source restrictions, authorization/nonces, URL/price/date validation, protected content handling, stale central saves, recursion limits and safe JSON-LD encoding. No automatic migration of standalone schema mappings; suppress duplicate schema when standalone Xenios Schema is active.
- PHP 8.1+ required for retained typed classes. Existing WordPress 6.0+ minimum and Docker baseline remain unchanged.
- Add local PHP and JavaScript tests, real WordPress HTTP/storage integration assertions, and mapping guide. No changes to the established basic SEO behavior.

Verification: 161 existing PHP checks and 65 schema checks pass locally, along with both Node smoke suites and packaging/syntax checks. Full Docker suite passed (user-confirmed November 27, 2026). Native WordPress browser editing and live ACF Pro verification are not fully recorded.

## 1.0.4 — verified baseline (posts index SEO)

- Support both native WordPress Reading modes: an assigned posts page and a homepage showing latest posts.
- Reuse the assigned page's four SEO fields, automatic title/description fallbacks and featured image. Derive the latest-posts homepage title and description from site name and tagline, using the global social image and core robots defaults.
- Emit one canonical for non-singular posts indexes, with self-canonical pagination, distinct titles and page-one-only canonical overrides. Preserve noindex across the assigned index pages, site-wide restrictions and SEO conflicts.
- Exclude protected/non-public assigned pages, previews and unsupported queries. Never inherit metadata from a loop post. Support plain, pretty and index-permalink homepage pagination.
- No new metadata keys, options, tables, dependencies or background jobs. Extend unit and real WordPress integration tests.

Verification: 161 PHP unit checks, Gutenberg smoke, syntax and package checks passed locally. Full Docker suite passed (user-confirmed November 27, 2026). Manual browser verification not recorded.

## 1.0.3 — verified baseline (taxonomy SEO)

- Support categories, tags and publicly viewable public custom taxonomies, including those registered late.
- Reuse the four existing SEO keys in native WordPress term metadata. No new tables or settings; no separate term image.
- Reuse the Classic Editor controls on existing term edit screens, with a term-specific nonce and capability checks. Empty/disabled values delete rows; no automatic data is stored. No term REST fields or creation-form controls are added.
- Generate title and description fallbacks from term name and stored description; social previews use the site-wide fallback image.
- Emit canonical on term archives only (core handles singulars). Overrides apply on page one; paginated archives are self-canonical with a distinct title. Preserve existing robots directives and known SEO conflicts.
- Extend unit and integration coverage for term registration, edit controls, permission checks, clearing, HTTP archives, pagination and uninstall.

- Fix integration metadata assertions to compare decoded HTML attributes, including equivalent numeric/named URL entities, instead of comparing serialized markup. Split custom category social assertions for precise diagnostics and add parser regressions. No production changes.

Verification: 114 PHP unit checks, Gutenberg smoke, syntax and package checks passed locally. Full Docker suite passed after the test-only HTML parser correction (user-confirmed November 27, 2026). Manual browser verification not recorded.

## 1.0.2 — verified baseline

- Add optional canonical override and noindex controls in Classic Editor and Gutenberg.
- Store the values in two optional post-meta keys, with no new tables or options.
- Use WordPress canonical and robots filters; preserve existing defaults, indexing restrictions and redirect behavior.
- Keep canonical and robots overrides subject to the existing public-singular and SEO-conflict guards.
- Extend unit, editor and integration coverage for sanitization, permissions, persistence, clearing and HTML output.

- Correct HTTP robots assertions to parse native WordPress single-quoted HTML using `WP_HTML_Tag_Processor`, validate exact directives, reject missing/duplicate tags, and add parser regression coverage. No production changes.

Verification: 76 local PHP checks, Node smoke and packaging checks passed. First Docker run: 75/77 integration checks passed; two robots assertions used an incorrect quoting assumption. Corrected full Docker suite passed (user-confirmed November 27, 2026). Manual browser verification not recorded.

## 1.0.1 — verified baseline

Repository and release infrastructure:
- Add isolated Docker WordPress/MariaDB test stack based on Xenios Reservations.
- Add PHP unit and real WordPress integration suites, Gutenberg JS smoke test, package validation and `results.md` runner.
- Add production-only `package.sh`, README and version history.
- Correct integration fixture IDs that collided with WordPress globals during REST responses; verify returned and persisted metadata. Validate the ZIP manifest using Bash glob patterns to avoid macOS BSD grep/awk regex differences, and report unexpected integration exceptions.

Runtime:
- Preserve the existing two custom SEO post-meta keys and global thumbnail option; no new tables or fields.
- Stop creating the obsolete description option on each request. Remove it on activation/settings access, and keep the thumbnail option non-autoloaded.
- Fix title escaping and known SEO plugin conflict detection for both title and head tags.
- Derive automatic descriptions from stored text without executing content filters/shortcodes; handle empty and long Unicode text safely.
- Skip SEO head output for non-public/password-protected content and previews.
- Add `og:site_name`, image alt, explicit Twitter title/description, Twitter image alt, and context-appropriate OG type.
- Keep core WordPress canonical and robots handling intact.
- Avoid duplicate metabox/sidebar controls; improve live placeholder/counters, atomic Gutenberg clear, classic metadata saving and media picker safety.

Verification: PHP and Node local checks and full Docker test suite passed (user-confirmed November 27, 2026). Manual browser verification not recorded.

## 1.0.0 — existing baseline

Initial plugin with editable meta title and description, default title format, automatic description fallback, featured-image social previews, default image Media Library settings, Classic/Gutenberg controls and basic Open Graph/Twitter output.
