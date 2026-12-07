# Xenios SEO versions

## 2.1.0 — ACF Google Map object adapters

- Test-only correction: compare persisted adapter mappings against the validated canonical record, independently verify both source selectors and fixture restoration, and regress differently ordered raw input. The original strict assertion compared different associative-key ordering despite identical values. Runtime/version unchanged. Local 1429 PHP checks, syntax, five report regressions and packaging passed; corrected WordPress integration rerun pending.

- Add independent complete-object mapping modes for `PostalAddress` and `GeoCoordinates`, including a single address in Organization. Each source is explicitly selected; no sibling inference, automatic relationship or changes to existing manual mappings.
- Adapt saved ACF map components in the existing mapping engine, with current post/term fields, filtered repeater row subfields and default options-page storage. Direct/options fields must be registered Google Map fields; options access is restricted to this mode. Missing components and invalid coordinates are omitted. No formatted-address parsing or Google calls.
- Preserve independent selectors in central and local configurations, stateless preview and transfer. Imported mappings stay disabled by default; mapping exports with the new mode require 2.1.0+. No database migration or frontend assets.

Verification: local 1428 PHP checks (207 metadata, 766 schema, 134 migration, 95 sitemap, 226 redirects), Node suites, five report regressions, syntax and package checks. Real WordPress integration and real ACF field verification pending. Based on the 2.0.0 release candidate including its test-only correction; final 2.0.0 full-suite pass/publication not explicitly confirmed.

## 2.0.0 — stable milestone (release preparation)

- Release candidate test correction: separate the original sitemap option from legacy admin HTTP response fixtures, verify restoration and compare each stored option independently around the upgrade with non-default sitemap settings. No runtime changes or version bump. User-reported integration failure is diagnosed; full rerun pending.

- Prepare the major stable release from the user-verified 1.8.2 baseline, with the same runtime behavior, declared requirements and storage schema. Only the plugin version header and runtime asset-version constant change in executable production PHP.
- Synchronize readme stable tag; consolidate current installation, upgrade and uninstall guidance and document the release gate in `docs/release-2.0.0.md`.
- Extend the existing test runner's package verification to compare shipped files and version identifiers. Extend disposable WordPress integration coverage for retained settings, metadata and redirect rules during table readiness repair and reuse after uninstall.
- No new features, dependencies, storage keys, schema migration or publication. Complete v2.0.0 Docker and representative staging checks are required before tagging/releasing.

Verification: v1.8.2 full suite user-confirmed 2026-12-02; v2.0.0 local PHP 1380/1380, Node suites, five report regressions, PHP/JS/shell syntax and production package integrity/version checks passed. Full `./test.sh` stopped at missing Docker (exit 127) after successful package/report checks. New WordPress lifecycle assertions and physical ZIP installation/upgrade remain pending.

## 1.8.2 — final hardening and release readiness

- Recognize PHP-normalized sensitive query names and array aliases in redirect protection. Explicit destination parameter families win over equivalent incoming names. Legacy absolute redirects across a scheme change no longer forward incoming query data.
- Reuse exact-rule hits and misses within a sitemap batch, including local chain hops. Skip already excluded posts/terms and configured post taxonomy filters before generating redirect candidate permalinks; avoid bulk priming unrelated metadata. Keep native count/list filtering and request-local semantics.
- Validate actual redirect index definitions (uniqueness, column order and full columns) during installation/repair. Reject unverified zero-row redirect saves; compare the source row byte-for-byte during chain optimization. No table migration or schema-version bump.
- Bound SEO metadata template expansion during construction to 64 KiB with explicit oversized-value diagnostics. Preserve the four-field allowlist and additive migration semantics.
- Add unit and real WordPress regression cases. No new functionality, storage keys, frontend assets, dependency or minimum-version changes.

Verification: v1.8.1 full tests and visual result confirmed by user on 2026-12-02. Local v1.8.2 checks: 1380 PHP checks (207 metadata, 718 schema, 134 migration/crawl, 95 sitemap, 226 redirects), Node suites, five report regressions, PHP/JS syntax and production package integrity. The identical synthetic 100-rule shared-terminal fixture reduced database-double reads from 102 to 3; not a real database/TTFB benchmark. Docker was unavailable locally. User subsequently confirmed all v1.8.2 tests pass on 2026-12-02; representative live compatibility/performance checks are not exhaustively confirmed. See `docs/release-review.md` for residual risks and the v2.0.0 release gate. No publication performed.

## 1.8.1 — coherent tabs and one-card layouts

- Restyle Settings, Import / Export and unified content editor tabs with the same rounded, scoped design, preserving navigation and accessibility.
- Use one outer card per Settings or Import / Export tab, with horizontal dividers between sections. Keep independent forms and visually distinct import completion/status notices. No database or frontend changes.

Verification: 1343 local PHP checks, Node suites, five report regressions, syntax and production packaging pass; standalone Chromium layout checks with WordPress test doubles passed at 1200px and 390px. Added real WordPress tab layout integration assertions; Docker unavailable. Full user-side tests and visual verification pending.

## 1.8.0 — administration and UX

- Menu: Schema Mappings, Redirect Rules, Import / Export, Settings (last). Independently saved SEO, Crawl, Sitemaps and Redirects tabs; move the URL tester under Redirects settings. SEO Metadata, Schema and Redirects transfer tabs. Preserve existing settings and legacy GET bookmarks.
- Rank Math migration automatically normalizes current-site and recognized staging/production destinations. Group other origins for explicit review; keep them absolute by default. Choices remain per run; changing them requires a fresh dry run. Existing rules are not overwritten.
- Inspect stored manual exact redirect chains locally, visualize paths and flag loops/ambiguous chains. Explicit individual/bulk optimization of safely resolvable local permanent chains revalidates the reviewed revision. No HTTP fetching or automatic rewriting.
- Shared admin cards, scoped status badges, progress and completion reports for all import types; native WP controls retained. No changes to unrelated WordPress pages, schema/storage or frontend assets.

Verification: 1339 local PHP checks (207 metadata, 718 schema, 124 migration, 95 sitemap, 195 redirects), Node suites, five report-runner regressions, syntax and production packaging pass. Added WordPress menu/tab, permissions and redirect chain integration checks; Docker unavailable. User verified v1.7.0 E2E and v1.7.2 live Rank Math migration. Final review after v1.8.0 verification.

## 1.7.2 — integration fixes and failure appendix

- Explicitly return HTTP 404 for the disabled native author sitemap route, before core rendering, without interfering with other routes or known SEO conflicts.
- Correct the Rank Math integration fixture to query the case-insensitive source key; the stored redirect and portability engine need no change. Add stored identity and real HTTP redirect checks.
- Append failing assertions, multiline expected/actual details, non-assertion error tails and cleanup failures after the final status in `results.md`. Preserve full logs, existing fail-fast behavior and exit status; add deterministic runner regressions.
- No database or redirect semantics changes.

Verification: v1.7.1 user-side integration reported two failures, addressed here. Local PHP 1290 checks (95 sitemap, 152 redirect), Node suites, five report-runner checks, syntax and production packaging pass. Docker / real WordPress HTTP verification remains pending. Final security/performance/compatibility review moves to v1.7.3.

## 1.7.1 — portable redirect migration

- Normalize new same-site absolute redirect destinations to site-relative paths at validation/save time, preserving query strings, fragments and regex captures.
- Add an optional, stateless original-site home URL to Rank Math dry run and apply; matching original-site destinations and absolute exact sources become site-relative. No domain guessing or change to genuine external destinations.
- Aggregate external query-forwarding notices in the report counts, keeping detailed issues for conflicts and invalid rules. Changing the original site URL requires a fresh dry run. Existing rules and source data are never overwritten; legacy equivalent absolute current-site rules count as unchanged.
- No database schema, options or metadata changes.

Verification: v1.7.0 full E2E user-confirmed on 2026-12-02. Local PHP 1278 checks (149 redirect checks), Node suites, syntax and production packaging pass for v1.7.1; new real WordPress HTTP/AJAX tests added but Docker unavailable here. Live staging import and full `./test.sh` pending. Final review moves to v1.7.2.

## 1.7.0 — redirect management

- Indexed per-site redirect table; exact, starts/ends/contains and bounded regex matching, HTTP 301/302/307/308/410/451, rule status, explicit same-site query forwarding, local URL tester, chain/loop safeguards and protected request contexts.
- Additive Rank Math redirect migration and CSV import/export with dry runs, compatibility reporting and no changes to source data. Manual rules take precedence over opt-in automatic 404-only aliases for direct published URL changes. Automatic aliases dynamically resolve the latest owner URL.
- Integrate manual redirect exclusions with native sitemap counts and pagination. One dedicated table and two non-autoloaded options; no logging, ordinary frontend writes, external calls or background jobs. Limits, migration differences, automatic alias scope and sitemap performance tradeoffs documented in `docs/redirects.md`.

Verification: 207 metadata + 712 schema + 124 migration/crawl + 86 sitemap + 109 redirect checks (1238 total), dependency-free Node suites, PHP/JS syntax and production packaging. Added real WordPress SQL/HTTP, migration fixture, permissions, automatic alias and sitemap tests; not executed here (Docker unavailable). User confirmed full E2E passes on 2026-12-02; live Rank Math migration revealed staging/production hostname differences, addressed in v1.7.1.

## 1.6.0 — native XML sitemap management

- Add Sitemaps submenu, global and per-provider visibility, direct taxonomy membership include/exclude filters, and searchable individual exclusion/restore controls shared with the unified editor.
- Filter published, unprotected post and public term sitemap queries before counts/pagination, excluding Xenios noindex, explicit exclusions and valid custom canonicals pointing elsewhere. Keep native self-canonical entries and native author behavior. Add valid UTC post lastmod and optional 301 legacy index alias when otherwise a 404 and no known conflict. Respect private sites and known SEO providers.
- One non-autoloaded option `xseo_sitemap` and sparse `_xseo_sitemap_exclude` post/term metadata. No new tables, dependencies, jobs, physical XML, persistent plugin caches or frontend assets. See `docs/sitemaps.md` for defaults, scope, limitations and redirect integration.

Verification: 207 metadata + 712 schema + 124 migration/crawl + 86 sitemap checks (1129 total), Node editor/importer/sitemap suites, standalone Chromium at 1100/390px using generated admin markup and mocked AJAX, syntax and production package checks. Real WordPress XML/HTTP, query counts and permission regressions added; Docker unavailable, not executed here. User-side `./test.sh` and live sitemap verification pending. Next: v1.7.0 redirects.

## 1.5.1 — focused metadata migration

- Limit Yoast/Rank Math imports to meta title, meta description, explicitly stored custom canonical URL and noindex. Preserve native WordPress slugs/permalinks, original plugin data and existing Xenios fields. Remove social/image imports, unrelated metadata scans, site import requests and irrelevant warnings. Preserve inherited noindex and supported variable expansion without importing global settings.
- Clarify field counts and count content with nothing to import. Keep dry run, bounded batches, conflict and conversion diagnostics, report download, authorization and safe repeated imports. No new storage or frontend changes; crawl optimization and schema transfer are unchanged.

Verification: 205 metadata + 712 schema + 124 migration/crawl checks (1041 total), Node editor/importer suites, PHP/JS syntax and production package checks. Real WordPress HTTP regression additions not executed (Docker unavailable); user-side full tests and migration dry run pending. Next: v1.6.0 sitemap extension.

## 1.5.0 — metadata migration and crawl optimization

- Move search/social previews above post SEO fields; preserve term layout and unified editor behavior.
- Add Import / Export submenu with existing central schema transfer and administrator-only Yoast/Rank Math metadata migration. Dry run, bounded 50-object batches, additive field writes, conflict/review reports, source preservation, supported variable snapshots and valid site-wide image fallback import. No source plugin activation required. No unsupported metadata conversion, overwrite mode or migration job storage.
- Add non-autoloaded `xseo_crawl` option with default-off controls for shortlink, REST/RSD/WLW/oEmbed discovery, generator/pingback/powered-by headers, granular feed endpoints/discovery, emoji resources and virtual robots.txt REST/search and selected bot rules. No query parameter rewriting, REST route removal, new frontend assets, external services or tables. Disabled feeds return HTTP 404. See `docs/migration-crawl.md`.

Verification: 205 metadata + 712 schema + 103 migration/crawl checks (1020 total), Node editor and importer suites, syntax and production package checks. Real WordPress HTTP migration and cleanup regressions added; Docker and live source-plugin verification pending. User reports v1.4.0 UI works; last explicitly confirmed full suite is v1.3.1.

## 1.4.0 — admin navigation and unified content editor

- Move existing SEO and Schema settings to the primary Xenios SEO menu, with supplied 20px transparent SVG and old Settings GET bookmark redirects. Preserve settings and schema page slugs, form actions, capabilities and mapping revisions.
- Consolidate the Classic/Gutenberg metabox and native term UI into one editor. Administrators have SEO and Schema tabs; ordinary authorized editors retain SEO only. Remove the separate Gutenberg REST sidebar, retain post REST registration and use the existing native form save hooks for both panels.
- Add live Google, Meta and X/Twitter illustrative previews, shared frontend description/image fallbacks, accessible tab controls, and clear action. No preview persistence or new frontend assets. Saved body/permalink fallbacks update after saving; unsaved media selection may use WordPress core REST attachment reads.

Verification: 205 metadata + 712 schema/unit checks (917 total), Node editor suites and standalone Chromium at 1050/390px with generated PHP markup and mocked core/schema controls, PHP/JS syntax and package checks. Real WordPress integration cases added for menu routes, legacy redirects, permission boundaries and combined form saves. Docker and live WordPress/Gutenberg verification pending. User confirmed all v1.3.1 tests pass.

## 1.3.1 — security, performance and architecture hardening

- Omit Xenios SEO meta from core REST non-edit responses for protected/non-public content; retain authorized edit access and public metadata. Align singular head and preview sample restrictions with supported contexts.
- Filter ACF flexible-content layouts through their registered subfield definitions, block nested password fields and unknown layouts, preserve valid raw-key paths, and fail closed for compound fields without definitions.
- Bound dynamic source processing, scalar lists and encoded graph output; reject malformed numeric boolean values. Normalize numeric mapping IDs and ignore malformed stored mapping records. Preserve reference integrity when an oversized node is omitted.
- Verify central and local mapping writes and clears through WordPress APIs; enforce normalized local configuration size. Existing optimistic revision checks are not transactional locking.
- Index registry class names and cache reference choices for the current class list, invalidating on changes to the extension filter; instances remain fresh. Include only central reference names/types in editor state instead of duplicating full definitions. No database changes or persistent cache.
- Source-level review and residual limitations: `docs/security-review.md`. No new schema types or automatic relationships.

Verification: 198 metadata + 702 schema PHP checks (900 total), Node editor suites, syntax and production package checks passed locally. New real WordPress integration regressions added; Docker and live verification remain pending.

## 1.3.0 — mapping workflow and additional schemas

- Save add/edit mappings and return to the saved mapping edit screen, with a refreshed revision and success notice. Delete continues to return to the list.
- Replace the separate search box, Find button and results dropdown with a single debounced, keyboard-accessible search-select field for public posts/terms in the stateless preview. Existing sample type filters and explicit Generate Preview action remain; discard stale search/preview responses and never persist sample selection.
- Register Event, VideoObject, VacationRental, TouristDestination and ProfilePage with reusable venue, performer, ticket, clip, broadcast, interaction, rental accommodation and profile definitions. Add schema-specific controlled values and preserve false-valued amenities. Explicit mapping references only; automatic schema relationships removed from the roadmap by user request. No database changes, frontend assets or dependencies. See docs/schema-coverage.md for Google properties and limitations.

Verification: 182 metadata + 661 schema PHP checks (843 total), both Node editor suites, standalone Chromium search-select/preview checks using all five new blueprints, syntax and package checks passed locally. Actual WordPress HTTP regressions added; Docker and live admin validation pending. User reports v1.2.4 brand fix works; last explicitly user-confirmed full automated baseline v1.2.1.

## 1.2.4 — Product brand references

- Accept Organization and its subtypes as compatible targets for Product.brand, in addition to the existing nested Brand definition. The same active TravelAgency mapping can represent both brand and seller by reference. Existing IDs, nested mappings and storage are unchanged. Incompatible, invalid and disabled targets remain omitted.
- Add editor-blueprint, resolver, graph, preview and HTTP regression checks. Google merchant-listing documentation specifically describes Brand.name; nested Brand remains available.

Verification: 182 metadata + 593 schema PHP checks (775 total), both Node editor suites, PHP/JS syntax and package checks passed locally. Full Docker and real WordPress verification remain pending. Latest user-confirmed automated baseline remains v1.2.1.

## 1.2.3 — native static date and time pickers

- Use blueprint-driven native date and time inputs in central and local schema editors, including nested properties. Date/time fields use a date picker with optional time and UTC offset; a blank offset uses the site timezone.
- Display compatible legacy date/time values without rewriting saved data. Preserve unrepresentable values until explicitly replaced or cleared. Dynamic sources, transformations, preview, storage and frontend validation remain unchanged.

Verification: 182 metadata + 565 schema PHP checks (747 total), both Node editor suites, standalone Chromium checks with actual Organization, Article and Restaurant blueprints at 1180px and 430px, syntax and package checks passed locally. Docker integration and real WordPress admin verification pending. Latest user-confirmed full automated baseline is v1.2.1; v1.2.2 has not been explicitly confirmed.

## 1.2.2 — stateless JSON-LD preview

- Add authenticated, nonce-protected, on-demand AJAX sample search and preview in central mapping add/edit screens. Uses saved public posts, terms, homepage, posts index and first-page post type archives; rejects private/protected/unreadable content. No automatic requests while editing.
- Apply unsaved single-mapping changes in memory using existing revision/config validation, effective mappings, stored local overrides and the actual graph renderer. View selected node or complete graph; copy JSON-LD and inspect engine validation errors and mapped property omissions. Stale responses are discarded after edits.
- No new settings, metadata, transients, persistent preview caches or database writes by the preview code. No external HTTP requests or frontend preview assets. WordPress/third-party hooks and ordinary caches remain outside the plugin’s control. Archive title uses type label/site name as a sample approximation; query-dependent filters may differ. No Google eligibility validation or unsaved post content/override preview.

Verification: 182 metadata + 559 schema PHP checks (741 total), Node editor suites, syntax and package checks passed locally. Real WordPress HTTP tests added, including storage snapshots; Docker and live admin verification pending. User confirmed complete v1.2.1 automated tests pass on 2026-11-30.

## 1.2.1 — schema mapping import/export

- Add native admin transfer screen and versioned JSON download/upload for all central mappings, including disabled definitions. Require administrator capability, separate nonces and bounded JSON validation. No files are persisted or fetched remotely.
- Preserve mapping IDs, references, nested fields, ACF selectors and scopes. Non-destructive merge: skip identical definitions (ignoring enabled status and key ordering), reject conflicting IDs and validate limits before writing. All new mappings are disabled.
- Clear direct static attachment/post-ID values by default; retain explicit URLs in simple image lists. Optional same-database mode retains IDs. Local overrides, SEO metadata, media and content are not transferred.
- Existing storage and rendering remain unchanged. Add regression and real HTTP integration tests.

Verification: 161 SEO + 539 schema PHP checks (700 total), both Node editor suites, PHP/JS syntax and package checks passed locally. Docker/real admin transfer verification pending.

## 1.2.0 — business, article, breadcrumb, service and review schemas

- Introduce LocalBusiness, TravelAgency, Restaurant, LodgingBusiness, Hotel, Article, NewsArticle, BreadcrumbList, Service and Review. Reuse Organization and Article base classes. Expand Organization identity/contact fields, Person author identity, and Product nested reviews.
- Add nested opening hours, contact points, employee counts, author/reviewed-item unions, breadcrumb items and individual ratings. Include direct required/recommended properties from Google LocalBusiness, Article, Breadcrumb and Review guides. Separate commerce policy, membership and shipping features are deferred.
- Support multi-value weekday enumerations, scalar lists, date/time fields, single-object and list modes for selected properties, and subtype-aware references. Preserve existing BlogPosting single authors and references. Date-only values remain dates; full timestamps retain timezone.
- Breadcrumb positions default to list order; require at least two valid items and URLs except on the last item. Explicitly configured trails only; no automatic breadcrumb construction.
- FAQ markup remains supported, but its Google rich-result guidance is updated. No migration, new tables, jobs or external dependencies.

Verification: 161 basic PHP + 490 schema PHP checks, both Node suites, syntax and package integrity/allowlist passed locally. User confirmed all v1.2.0 automated tests pass on 2026-11-30 and practical operation on Visit Meteora. Exhaustive live verification of every schema is not established; no publication confirmed.

## 1.1.4 — Product aggregate rating

- Add a reusable nested AggregateRating blueprint with numeric ratingValue, integer ratingCount and reviewCount, and optional bestRating/worstRating. Existing mapping UI and sources work unchanged.
- Require a valid Offer or AggregateRating for Product snippets; omit invalid optional children. Existing offer-only mappings still render as before. No new storage or automatic ratings.
- Reject fractional and overflowing integer mappings rather than truncating them; reject boolean numeric values.
- Add regression checks for nested mapping, numeric validation, ACF fixtures, package contents and WordPress HTTP output.

Verification: 161 existing PHP checks, 178 schema checks, both Node suites, syntax and packaging passed locally. Docker integration, actual editor and live ACF verification pending.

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
