# Xenios SEO v2.0.0 — release checklist

## Scope and baseline

The user confirmed all v1.8.2 tests passed on 2026-12-02 and approved preparation of the v2.0.0 stable milestone. This candidate changes release identifiers, documentation and tests only. No runtime logic, data migration, storage schema, minimum requirements or dependencies are changed. The redirect database version remains 1. See `release-review.md` for the preceding hardening review.

The production ZIP contains the `xenios-seo/` plugin directory, its runtime PHP/assets, uninstall routine and WordPress readme. The repository-only update ZIP is separate; never upload it to WordPress. Package tests compare all shipped files byte-for-byte with the repository and verify the plugin header, runtime version and readme stable tag.

## Verification status

| Check | Status |
| --- | --- |
| v1.8.2 full automated suite | Passed, user-confirmed 2026-12-02 |
| v2.0.0 local PHP unit suites | 1380/1380 passed |
| v2.0.0 local Node smoke suites | Passed |
| Report-runner regressions | 5/5 passed |
| PHP, JS and shell syntax | Passed |
| Production archive integrity, contents and version consistency | Passed |
| v2.0.0 full Docker/WordPress integration suite | Pending: Docker not installed in the delivery environment |
| Actual production ZIP installation and in-place upgrade on staging | Pending |
| Representative live compatibility and performance checks | Pending |

The full `./test.sh` invocation passed the package and report checks but exited 127 at Docker availability. Local PHP and Node suites were executed separately as documented in the README. New lifecycle assertions have been syntax-checked, not executed against real WordPress here. The integration suite already covers activation and uninstall; the new assertions cover table readiness repair with existing data, global settings and authored data preservation, and invocation of registered activation callbacks after uninstall. They do not simulate replacing plugin files during an actual WordPress upload.

## Candidate integration correction

The user-reported upgrade-preservation failure was caused by the integration fixture overwriting its saved sitemap option variable with a legacy admin HTTP response and restoring that response twice. Nested HTTP objects are not suitable for strict equality after a database round trip. The test-only patch separates these values, verifies restoration, sets a non-default valid sitemap configuration for the upgrade test, and compares each option with fresh reads before and after the upgrade. Runtime and the production ZIP are unchanged. PHP syntax and the package/report checks pass; Docker remains unavailable here. The corrected full suite must pass before publication.

## Release gate

1. Apply `xenios-seo-2.0.0-update.zip` to the verified v1.8.2 repository. Apply `xenios-seo-2.0.0-test-fix.zip` on top of it. Review the diff; runtime PHP changes must be limited to the two version identifiers in `xenios-seo.php`.
2. Run `./test.sh` and inspect `results.md`. Require `Result: **PASS**`, including the cleanup result and new package/lifecycle checks.
3. Run `./package.sh` from the exact tested source. Keep the resulting archive and its source revision together. Confirm WordPress sees version 2.0.0.
4. On disposable staging data, back up the database and plugin files. Install the production ZIP on a fresh site and replace an existing v1.8.2 plugin in place on a second staging installation. Check that configured global options, schema mappings, per-content values and redirect rows remain unchanged after upgrade. Confirm installation leaves the redirect table ready and non-autoloaded settings intact.
5. Verify representative actual page metadata, JSON-LD/ACF mappings, sitemap index and paginated children, imported redirects, automatic URL-change aliases and important transactional routes. Test the actual site's plugins, theme, caches and reverse proxy behavior. On large catalogs measure sitemap request time and memory with active redirects.
6. On a disposable site only, verify uninstall and reactivation against the storage contract below. Do not uninstall a production plugin merely to upgrade it.
7. Publish/tag v2.0.0 only after the final checks pass; retain the exact tested archive. This delivery does not create a tag or publish a release.

## Lifecycle and rollback

- Fresh activation initializes default settings and installs/verifies the per-site redirect table. No automatic schema mappings are enabled. Crawl cleanup and automatic URL-change aliases remain opt-in.
- An in-place upgrade preserves configuration and authored records. If the redirect readiness marker is missing, an authorized administrator request can repair/reuse the table. The ready marker does not imply per-request schema checks.
- Uninstall deletes the current site's global settings, central schema mappings and redirect version marker. It retains authored post/term metadata (including local schema overrides and sitemap exclusion flags) and the dedicated redirect table. Reactivation reuses retained rules and reinstates defaults; it does not restore deleted central mappings or other removed settings. Export mappings and redirects, and back up the full database before uninstall.
- If rollback is needed, replace the plugin files with the backed-up tested v1.8.2 files without deleting/uninstalling the plugin first. Restore database state from a consistent backup if any configuration or authored data changed. There is no v2.0.0 storage migration to reverse.

## Supported boundaries

Declared minimums remain WordPress 6.0 and PHP 8.1. The default automated WordPress baseline is WP 6.8.3, PHP 8.3 and MariaDB 10.11. The local PHP checks used PHP 8.4.24. These are not exhaustive tests of every compatible version or third-party configuration. Network-wide multisite lifecycle is not supported. Large-catalog native sitemap enumeration with active manual redirects, concurrent import/chain editing, and third-party compatibility remain the documented limits from `release-review.md`. No crawling, SEO scoring, automatic schema composition, request logging, background jobs or additional frontend assets are introduced.
