# Xenios SEO v1.3.1 — security, performance and architecture review

## Scope and result

Reviewed the delivered v1.3.0 runtime, editor JavaScript, schema modules and registry, storage, import/export, stateless preview, uninstall/packaging and test harness. The baseline files were checked against the v1.3.0 delivery ZIP. This is an internal source review with focused regression tests, not an independent penetration test or a live-site performance benchmark. No new features or database migrations were added. Automatic schema relationships remain deliberately out of scope.

## Findings addressed

| Priority | Finding | Resolution |
| --- | --- | --- |
| High | Core REST metadata reads do not use the write authorization callback. A protected post could expose custom SEO text even when its frontend head was suppressed. | Filter standard REST post representations: omit only Xenios fields for protected/non-public posts outside authorized edit context. Public SEO fields and other plugins' metadata remain available. |
| High | Flexible-content ACF rows could bypass nested password-field filtering because layouts use their own field definitions. | Resolve registered layout and subfield definitions, remove undeclared/password values, preserve declared field names and existing raw-key paths, fail closed for compound fields lacking definitions. |
| Medium | A numeric string mapping ID becomes an integer PHP array key and could trigger a strict-type error outside graph exception handling. | Normalize key types without changing saved IDs; also ignore malformed stored root/override records before graph assembly. |
| Medium | Field recursion/count limits alone did not bound dynamic strings, scalar lists or encoded graph size. | Bound source string bytes, value traversal and scalar lists, plus aggregate graph output. Omit over-budget nodes and keep valid references consistent; preview reports resource failures. |
| Medium | Some mapping writes could report success even when WordPress rejected the update. | Verify written/cleared values using native option/meta APIs, including valid no-op saves. Apply the central revision check immediately before save, and size-check normalized local overrides. |
| Low | Preview generation accepted some sample types/statuses that the search selector excluded. Singular head filtering also lacked several query exclusions. | Align sample checks with the published public post/term selector; exclude search, feed, embed and 404 singular queries. |
| Low | Numeric values other than zero/one could be interpreted as legitimate booleans. | Reject invalid numeric booleans, preserve explicit false. |
| Performance | Repeated registry scans and compatibility calculations during blueprint generation and rendering. Full unrelated mapping definitions duplicated in admin state. | Request-local class index and reference-choice cache, invalidated when the filtered registry changes; fresh schema instances retained. Send only central reference names/types to the editor. |

## Security and trust boundaries

- Central mappings, schema overrides, import/export and preview require `manage_options`; editing content additionally requires the relevant edit capability where appropriate. Existing nonce checks and autosave/revision protections are retained. Core REST edits use WordPress's metadata edit permission checks.
- Mapping payloads are validated against declared blueprints and restricted source/transform lists. Imports are bounded JSON, not executable files; temporary uploads are read without placing them in the Media Library. New imports are disabled, and conflicting existing definitions are not overwritten. Export is an authenticated configuration download, not a resolved data export.
- HTML metadata uses WordPress escaping. JSON-LD and embedded editor state use JSON hex escaping; editor controls construct DOM nodes with text/value properties. Canonical/Schema URLs are validated; no server-side HTTP fetches, arbitrary SQL, eval, executable mapping expressions or scheduled crawler are present.
- ACF raw mode avoids formatted WYSIWYG processing. The explicit source allowlists restrict site options, author fields and custom post meta. Linked post title/URL transforms exclude non-public/password-protected posts. Registered ACF fields are still a deliberate public-disclosure mechanism for administrators, not a confidentiality guarantee for arbitrary custom field types. Unknown custom field structures, membership plugins and protected data in media URLs are not a substitute for site access control. WordPress media files can be directly public independently of their parent post.
- The new REST protection covers standard WordPress post-controller responses. Other plugins' custom REST routes, feeds, custom SQL and caches are outside Xenios's control. Previously cached responses may need invalidation after upgrading. Public-post SEO metadata intentionally remains visible through REST.
- WordPress, installed plugins, themes, schema extension code and filters are trusted server code. Their hooks may allocate memory, write caches or perform actions of their own. Preview itself does not persist configuration or call external services.

## Resource decisions

| Limit | Value |
| --- | ---: |
| Central or normalized local configuration JSON | 512 KiB |
| Central or local mapping count | 100 each |
| Object-list rows (existing) | 100 |
| Scalar/image-list entries (new) | 250 |
| One resolved source string (new) | 256 KiB |
| Fields resolved (existing) | 20,000 per graph |
| Raw source values visited / ACF compound traversal (new) | 20,000 each per graph |
| Aggregate source string work (new) | 4 MiB per graph |
| Escaped JSON-LD graph output (new) | 2 MiB |
| AJAX response size (existing) | 4 MiB |

Limits are deliberately conservative for a lightweight SEO plugin. Excess list entries are not processed. Over-budget mappings are omitted rather than emitting broken or truncated nodes; once a shared work budget is exhausted, subsequent mappings may also be omitted. Nodes excluded by the graph output budget cannot be referenced by other nodes. Preview uses the same engine. These are Xenios processing limits, not hard guarantees on memory consumed by WordPress/ACF while loading raw values or by third-party schema classes.

## Performance and database footprint

- Retain the existing non-autoloaded central option and fallback image option, plus sparse post/term metadata. No schema cache tables, generated markup records, new options, transients, cron, remote requests or new frontend assets. Frontend reads occur only on supported requests; only applicable enabled mappings resolve dynamic fields. ACF values and SEO closures are already request-cached. The new registry cache stores only class metadata for the current PHP request.
- Source review confirms that normal rendering uses native metadata/option APIs, allowing WordPress's object/meta cache to work. No exact live query count or TTFB claim is made: real query costs depend on mapping scope, theme, ACF, persistent object cache and content. With no configured mappings, the existing schema-context and configuration checks still occur; no graph is generated.
- Same 661 baseline schema unit checks, using PHP 8.4.24 CLI on this container, three paired runs: baseline 0.20/0.21/0.21 seconds, hardened 0.08/0.08/0.08 seconds. Peak process RSS approximately 21.2 MiB baseline and 21.6 MiB hardened. This includes unit fixtures and admin blueprints and is not representative of a real frontend request. Registry optimization improves these checks without adding a persistent cache.
- Remaining design trade-off: configuration uses one central option, and edits are protected by optimistic revision checks, not transactional compare-and-swap. Simultaneous requests can still race within the read/write window; read-back verification is not a concurrency guarantee. Do not rely on this for a multi-author atomic workflow. Revisit only if simultaneous mapping edits are a real requirement.

## Architecture and compatibility

The separation of WordPress retrieval (SourceResolver), validation/configuration (Config), normalization (ValueNormalizer), repository storage, schema modules/blueprints, graph manager and renderer remains sound. Preview shares the actual graph engine. Avoided rewriting individual schema modules or adding automatic composition. Explicit references, identities and mapping JSON format are retained. Registry filtering remains dynamic; extensions should provide stable class slugs and compatible definitions. The class index does not cache mutable instances.

WordPress 6.0+ / PHP 8.1+ remain the declared minimum; no new minimum-version-only APIs or dependencies introduced. Standard REST privacy uses existing WordPress APIs. Gutenberg/Classic, native term UI, known SEO plugin conflict detection, noindex and canonical hooks remain in place. `wp_set_option_autoload` remains conditional for WP versions where available; legacy already-autoloaded options on older WP may still require manual correction. The actual compatibility matrix has not been run in this environment. Uninstall still preserves authored content metadata and removes current-site settings; network-wide cleanup is not implemented. Do not infer compatibility with every third-party SEO plugin or membership plugin.

## Verification and next gate

- Local PHP 8.4.24: 198 metadata checks + 702 schema checks = 900 passed, zero failures. Includes protection, flexible layouts, limits, references, numeric IDs, malformed records, registry invalidation and rejected writes.
- Node editor suites, syntax and production package verification passed. No actual WordPress browser or real ACF Pro run performed here.
- Added real WordPress integration regressions for protected REST view/edit, public metadata, rejected native option/meta writes and preview mismatched filters. Docker is unavailable in the delivery environment; run `./test.sh` and review `results.md` before calling this a verified baseline. User has previously confirmed the full v1.2.1 suite and real Visit Meteora use; the latest delivered v1.3.0 full suite was not explicitly confirmed.
- Before the eventual stable release, run the full suite on the default Docker image, at least one WP 6.0/PHP 8.1 combination and a current compatible deployment image. Exercise actual Classic/Gutenberg, ACF repeater/gallery and flexible-content paths if used, import/export and preview on staging. Compare live query counts/TTFB on representative pages with no mappings, matching mappings and large galleries if measurable. No requirement to add a new monitoring subsystem.
- Following successful verification, introduce the user's additional requested features. Re-run the regression and release review after those changes.

## References

- WordPress core REST meta retrieval: https://developer.wordpress.org/reference/classes/wp_rest_meta_fields/get_value/
- Core post REST response and preparation filter: https://developer.wordpress.org/reference/classes/wp_rest_posts_controller/prepare_item_for_response/
- WordPress autoload API: https://developer.wordpress.org/reference/functions/wp_set_option_autoload/
