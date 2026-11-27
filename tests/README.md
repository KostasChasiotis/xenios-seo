# Xenios SEO test suites

Run `./test.sh` from the repository root. All automated suites are repository-owned; `./package.sh` excludes them from the production ZIP.

| Suite | Coverage |
| --- | --- |
| `unit.php` | Metadata registration, sanitization, Unicode limits, option lifecycle, title fallback and escaping, description fallback and truncation, social metadata, privacy and conflict detection using core-function doubles |
| `admin-flow.cjs` | Dependency-free Gutenberg component/state smoke test: title placeholder updates, fill, counters, other-meta preservation and single-operation clear |
| `integration.php` | Real WordPress/MariaDB: registration, activation/autoload, classic nonce and capability checks, core REST writes and permissions, actual image fixtures, metadata and admin markup, HTTP page head, core canonical/robots, static homepage, protected content, conflict and uninstall |
| `package.sh` | Real production archive integrity, required paths and exclusion of development files |

The integration suite will not run outside the local bootstrap-marked test environment. `test.sh` creates fresh disposable volumes for each run, writes `results.md` and returns a nonzero exit code on any failing selected suite or failed cleanup.

## Manual browser release checks

The Node smoke test is not an actual browser or React/WordPress runtime. Use `make up` to verify the following before a release:

- Classic: select Classic Editor or disable Gutenberg, edit a post/page, type in both fields and check live counters; rename the post, use the inline placeholder, save, clear and save again. Verify rendered page source.
- Gutenberg: verify there is one SEO sidebar panel (no duplicate metabox), edit fields, change the post title, use placeholder, clear both, save and reload. Test a public CPT with and without `custom-fields` support.
- Settings: choose an existing or uploaded image via Media Library, save and reopen, change it, remove it and save; confirm featured-image priority and the fallback on a page without a featured image.
- Confirm the production ZIP can be uploaded and activated in a clean WordPress site; verify behavior with the site's theme and any installed SEO plugin.

Compatibility baseline: pinned WordPress 6.8.3 / PHP 8.3 / MariaDB 10.11, with configurable WordPress image. Additional WordPress/PHP combinations, real third-party plugins and actual browser UI are not automatically covered.
