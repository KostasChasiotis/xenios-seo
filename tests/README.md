# Xenios SEO test suites

Run `./test.sh` from the repository root. All automated suites are repository-owned; `./package.sh` excludes them from the production ZIP.

| Suite | Coverage |
| --- | --- |
| `unit.php` | Metadata registration, sanitization, Unicode limits, option lifecycle, title fallback and escaping, description fallback and truncation, social metadata, canonical and noindex behavior, taxonomy registration, archive defaults/overrides, pagination, both posts index modes, privacy and conflict detection using core-function doubles |
| `schema-unit.php` | Mapping config, matching scopes, sparse storage, references, repeated schema types, nested ACF-shaped fixtures, manual lists, local overrides, restricted data sources, safe encoding and value objects |
| `schema-admin-flow.cjs` | Visual editor smoke: isolated single-mapping editor, associative field maps, scope selection, nested manual items, inherit/disable/replace/add, references, accordion state, compact property summaries, repeater context, advanced controls and independent row expansion |
| `admin-flow.cjs` | Dependency-free Gutenberg component/state smoke test: title placeholder updates, fill, counters, canonical and noindex updates, other-meta preservation and single-operation clear |
| `integration.php` | Real WordPress/MariaDB: registration, activation/autoload, classic nonce and capability checks, core REST writes and permissions, actual image fixtures, metadata and admin markup, HTTP page head, core canonical/robots overrides and reset, site-wide indexing restrictions, static homepage, protected content, native term edit controls and permissions, taxonomy storage/clearing, HTTP category/tag archives and pagination, custom taxonomy queries, both Reading modes with HTTP index pagination, existing page REST edits, schema option/autoload, mapping list/add/edit/delete screens and single-record changes, post/term override persistence and permissions, actual HTTP graphs and scope selection, conflict and uninstall |
| `package.sh` | Real production archive integrity, required paths and exclusion of development files |

The integration suite will not run outside the local bootstrap-marked test environment. `test.sh` creates fresh disposable volumes for each run, writes `results.md` and returns a nonzero exit code on any failing selected suite or failed cleanup.

Preview regression tests cover unsaved mapping resolution, context/permissions, graph equivalence, missing values, stale responses, and read-only HTTP calls with before/after Xenios storage snapshots. v1.3.0 adds save redirect, search-select keyboard/pointer and stale response checks, plus Event, VideoObject, VacationRental, TouristDestination and ProfilePage blueprints, validation, reference and HTTP output checks.

## Manual browser release checks

The Node smoke test is not an actual browser or React/WordPress runtime. Use `make up` to verify the following before a release:

- Classic: select Classic Editor or disable Gutenberg, edit a post/page, type in both fields and check live counters; rename the post, use the inline placeholder, save, clear and save again. Set a canonical override and noindex, save, verify the actual head tags and clear both. Verify rendered page source.
- Gutenberg: verify there is one SEO sidebar panel (no duplicate metabox), edit fields, change the post title, use placeholder, edit canonical and noindex, clear the custom fields, save and reload. Test a public CPT with and without `custom-fields` support.
- Taxonomies: edit an existing category, tag and a public custom taxonomy term; check counters, rename and use the title placeholder, save/clear all four fields and verify archive metadata. Check a paginated term with a canonical override and noindex enabled.
- Posts index: assign a static homepage and a posts page in Settings > Reading. Edit the posts page SEO fields and featured image, inspect its first and second page head tags, and clear the controls. Switch to latest-posts homepage and verify site name, tagline, global image, canonical pagination and core indexing restrictions.
- Settings: choose an existing or uploaded image via Media Library, save and reopen, change it, remove it and save; confirm featured-image priority and the fallback on a page without a featured image.
- Schema mappings: from the list, create multiple mappings for one CPT and global Organization. Save a new or existing mapping and confirm its edit screen reloads with the fresh revision; save again. Edit one mapping, confirm others remain unchanged, disable/enable it, and delete a temporary mapping through its confirmation screen. Save/reopen fields, references and manual lists; verify a single JSON-LD graph on posts, terms, archives and indexes. Test local inherit/disable/replace/add/clear in both editors and term forms; collapse one local mapping and add/remove another without reopening the first; save twice without reloading in Gutenberg. Check existing mappings after changing settings and clearing options.
- JSON-LD preview: search-select a public post/term via keyboard and pointer, change filters and clear selections, edit an unsaved field and generate a preview. Switch between the node and graph, copy JSON-LD, inspect missing required/mapped properties, try a disabled mapping and local override, reload without saving and verify persisted mappings did not change.
- Real ACF Pro: use the website's actual Product price, FAQ repeater, itinerary repeater, gallery and relationship fields. Confirm raw ACF field keys/names and actual rendered graph against visible content. No ACF Pro installation is bundled in the automated Docker suite.
- Confirm the production ZIP can be uploaded and activated in a clean WordPress site; verify behavior with the site's theme and any installed SEO plugin.

Compatibility baseline: pinned WordPress 6.8.3 / PHP 8.3 / MariaDB 10.11, with configurable WordPress image. Additional WordPress/PHP combinations, real third-party plugins and actual browser UI are not automatically covered.
