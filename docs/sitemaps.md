# XML sitemaps (v1.6.0)

Xenios extends the native WordPress sitemap providers. Core owns rewrite rules, XML serialization, pagination, the index, and its advertisement in virtual robots.txt. No generated files, site crawling, background jobs or separate sitemap engine.

## Configure

Open **Xenios SEO > Sitemaps**. Defaults preserve core visibility (including authors), enable valid post modification dates, and allow the legacy index alias. Site privacy and known competing SEO providers take precedence. Changes to visibility and taxonomy filters require **Save sitemap settings**. Public registered post types and taxonomies are discovered automatically; attachments are not included. Other custom sitemap providers retain their own behavior.

- Hide a post type or taxonomy to remove its native sitemap from the index. Disable author archives separately. Disable XML sitemaps globally to disable core XML and its virtual robots advertisement.
- A post type can include all eligible content, include selected terms, or exclude selected terms. Select terms from its attached public taxonomies using the search dropdown. Multiple terms match **any** direct assignment; descendant terms are not automatically expanded. Select at least one valid term for either filtering mode (maximum 250 per type). Removing a term from the site can make an include rule empty in effect; review unavailable terms before saving.
- **Individual exclusions**: select post/page/CPT or taxonomy term, search by text or ID, then click Exclude from sitemap or Restore to sitemap. The optional excluded-only filter shows explicit flags, not automatically ineligible content. These changes apply immediately and update the same metadata as **Exclude from XML sitemap** in the unified SEO editor. Restoring explicit exclusion does not override other eligibility rules. Search returns at most 25 results and respects edit permissions. The term selector may include empty terms, although native XML normally omits them.

## Eligibility and URLs

Core post queries include published unprotected content. Xenios additionally excludes explicit noindex and sitemap-exclusion flags, valid custom canonicals that point elsewhere, and post types/terms filtered above. Invalid custom canonicals fall back to normal permalink; explicit self-canonicals remain. Scheme/host case and default ports compare equivalently; paths and queries are not silently rewritten. Native term archive eligibility (nonempty terms) remains in effect, with stable term-ID ordering. Filters operate before core counts and pagination. The latest-posts homepage is the native Pages sitemap's special entry; it has no individual editor, and the Pages visibility controls it. Author eligibility follows WordPress defaults. This does not inspect arbitrary third-party robots tags or external redirects. Integrate configured Xenios redirects in v1.7.0.

Valid `post_modified_gmt` provides UTC ISO 8601 `lastmod` for posts. No invented dates for terms, authors or the dynamic homepage. No priority/changefreq, image/video/news-specific sitemap extensions.

The index is `/wp-sitemap.xml` with pretty permalinks or `/?sitemap=index` with plain permalinks. The settings page links to it. Native child names and pagination remain unchanged. The optional `/sitemap_index.xml` alias returns 301 only for a GET/HEAD, query-free request reaching WordPress as a 404 without a recognized competing SEO provider or matching sitemap rewrite, and only when native sitemaps are enabled. It is not a general-purpose redirect rule; physical files, server rewrites, physical robots.txt, caches and unknown providers are outside its control. Check actual site output and update search-console submissions to the native index.

## Storage and performance

`xseo_sitemap` is non-autoloaded. It stores visibility, lastmod/alias options, and bounded taxonomy rules. `_xseo_sitemap_exclude` is sparse post/term metadata (`1` for explicit exclusion); clearing deletes the row. Noindex is independent. Post REST metadata retains existing protected-content privacy policy. Settings and AJAX writes require administrator capability and nonce; per-object changes also require edit permission. Search does not persist data. Uninstall removes global sitemap settings but preserves authored content metadata.

Native count/list queries use the same SQL exclusion predicates. Custom canonical candidates are read in 250-ID keyset batches only during sitemap queries, then compared with native permalinks using core caches; exclusions are request-local. This avoids scanning all content or filtering XML after pagination, but the canonical pass and exclusion list can grow with the number of custom canonical overrides. Profile large sites during final review. WordPress's normal query/object caching may still operate. Ordinary page queries do not run the canonical scan; no new frontend assets, persistent plugin cache or writes during normal requests.

## Verification

Run `./test.sh`. Unit tests exercise settings, eligibility SQL and permission checks; dependency-free JavaScript tests cover the search-select interaction; actual WordPress integration tests exercise native counts/pages, XML, legacy alias, privacy, robots.txt and administration. The full WordPress suite was not executed in the delivery environment because Docker is unavailable. Verify actual installed WordPress, competing plugins, and HTTP XML on the target website before release.
