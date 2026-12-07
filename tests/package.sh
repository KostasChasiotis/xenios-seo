#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TEMP="$(mktemp -d "${TMPDIR:-/tmp}/xseo-package-test.XXXXXX")"
trap 'rm -rf -- "$TEMP"' EXIT
bash "$ROOT/package.sh" "$TEMP/plugin.zip"
unzip -tq "$TEMP/plugin.zip"
unzip -Z -1 "$TEMP/plugin.zip" > "$TEMP/list"
for file in xenios-seo.php uninstall.php readme.txt includes/Meta.php includes/Frontend.php includes/Compat.php includes/Admin.php includes/AdminUI.php assets/admin-ui.css assets/admin-ui.js includes/Migration.php includes/Crawl.php includes/Sitemap.php includes/SitemapAdmin.php includes/RedirectRule.php includes/Redirects.php includes/RedirectTransfer.php includes/RedirectChain.php includes/RedirectAdmin.php assets/redirect-admin.js assets/redirect-admin.css assets/sitemap-admin.js assets/sitemap-admin.css assets/migration.js assets/admin.js assets/admin.css assets/menu-icon.svg includes/Schema/bootstrap.php includes/Schema/Core/SchemaManager.php includes/Schema/Core/MappingTransfer.php includes/Schema/Core/Preview.php includes/Schema/Core/AcfGoogleMap.php includes/Schema/Schemas/TouristTrip.php includes/Schema/Schemas/AggregateRating.php includes/Schema/Core/DefinedSchema.php includes/Schema/Schemas/LocalBusiness.php includes/Schema/Schemas/Restaurant.php includes/Schema/Schemas/TravelAgency.php includes/Schema/Schemas/LodgingBusiness.php includes/Schema/Schemas/Hotel.php includes/Schema/Schemas/Article.php includes/Schema/Schemas/BlogPosting.php includes/Schema/Schemas/NewsArticle.php includes/Schema/Schemas/BreadcrumbList.php includes/Schema/Schemas/Service.php includes/Schema/Schemas/Review.php includes/Schema/Schemas/Rating.php includes/Schema/Schemas/OpeningHoursSpecification.php includes/Schema/Enums/DayOfWeek.php includes/Schema/Enums/ItemAvailability.php includes/Schema/ValueObjects/EnumValue.php includes/Schema/Schemas/Event.php includes/Schema/Schemas/EventOffer.php includes/Schema/Schemas/VideoObject.php includes/Schema/Schemas/VacationRental.php includes/Schema/Schemas/TouristDestination.php includes/Schema/Schemas/ProfilePage.php includes/Schema/Schemas/Accommodation.php includes/Schema/Schemas/InteractionCounter.php assets/schema-admin.js assets/schema-admin.css; do
    grep -Fxq "xenios-seo/$file" "$TEMP/list" || { echo "FAIL: missing runtime file $file"; exit 1; }
done
# Validate each entry with Bash glob patterns, not grep/awk regexes.
# This works with macOS Bash 3.2 and Linux without regex dialect differences.
while IFS= read -r entry || [[ -n "$entry" ]]; do
    case "$entry" in
        xenios-seo/|xenios-seo/xenios-seo.php|xenios-seo/uninstall.php|xenios-seo/readme.txt|xenios-seo/LICENSE|xenios-seo/LICENSE.txt|xenios-seo/includes/*|xenios-seo/assets/*|xenios-seo/languages/*)
            ;;
        *)
            printf 'FAIL: non-runtime path packaged: %s\n' "$entry" >&2
            exit 1
            ;;
    esac
    case "/${entry%/}/" in
        */.DS_Store/*|*/.git/*|*/.github/*|*/tests/*|*/node_modules/*|*/__pycache__/*|*/.env*/*|*/._*/*)
            printf 'FAIL: unwanted path packaged: %s\n' "$entry" >&2
            exit 1
            ;;
    esac
done < "$TEMP/list"
echo 'PASS: Installable ZIP structure and production-only allowlist.'

# Compare the actual installable payload to the source files, including all
# runtime modules and assets, not only the required-file smoke list.
unzip -q "$TEMP/plugin.zip" -d "$TEMP/extracted"
while IFS= read -r entry || [[ -n "$entry" ]]; do
    [[ "$entry" != */ ]] || continue
    if ! cmp -s "$ROOT/${entry#xenios-seo/}" "$TEMP/extracted/$entry"; then
        printf 'FAIL: packaged file differs from source: %s\n' "$entry" >&2
        exit 1
    fi
done < "$TEMP/list"
echo 'PASS: Packaged runtime files match the source.'

ENTRY="$TEMP/extracted/xenios-seo/xenios-seo.php"
README="$TEMP/extracted/xenios-seo/readme.txt"
HEADER_VERSION="$(awk '/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*/ {sub(/^.*Version:[[:space:]]*/, ""); sub(/[[:space:]].*$/, ""); print; exit}' "$ENTRY")"
RUNTIME_VERSION="$(sed -n "s/^define('XSEO_VERSION', '\\([^']*\\)');$/\\1/p" "$ENTRY")"
STABLE_VERSION="$(awk '/^Stable tag:[[:space:]]*/ {sub(/^Stable tag:[[:space:]]*/, ""); sub(/[[:space:]].*$/, ""); print; exit}' "$README")"
if [[ -z "$HEADER_VERSION" || "$HEADER_VERSION" != "$RUNTIME_VERSION" || "$HEADER_VERSION" != "$STABLE_VERSION" ]]; then
    printf 'FAIL: release versions differ (header=%s, runtime=%s, stable tag=%s)\n' "$HEADER_VERSION" "$RUNTIME_VERSION" "$STABLE_VERSION" >&2
    exit 1
fi
printf 'PASS: Packaged header, runtime version and stable tag agree (%s).\n' "$HEADER_VERSION"
