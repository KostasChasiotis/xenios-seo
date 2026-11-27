# Xenios SEO versions

## 1.0.1 — proposed maintenance release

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

Verification: PHP and Node local checks plus package validation passed during preparation. Full Docker integration and browser verification are required before publication.

## 1.0.0 — existing baseline

Initial plugin with editable meta title and description, default title format, automatic description fallback, featured-image social previews, default image Media Library settings, Classic/Gutenberg controls and basic Open Graph/Twitter output.
