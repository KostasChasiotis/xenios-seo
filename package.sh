#!/usr/bin/env bash
# Build a WordPress-installable Xenios SEO ZIP (production files only).
# Usage: ./package.sh [output.zip]
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SLUG='xenios-seo'
ENTRY="$ROOT/$SLUG.php"

if [[ "${1:-}" == '--help' || $# -gt 1 ]]; then
    printf 'Usage: ./package.sh [output.zip]\n' >&2
    exit 2
fi

for command in zip unzip; do
    if ! command -v "$command" >/dev/null 2>&1; then
        printf 'ERROR: Required command not found: %s\n' "$command" >&2
        exit 1
    fi
done

if [[ ! -f "$ENTRY" || ! -d "$ROOT/includes" || ! -d "$ROOT/assets" ]]; then
    printf 'ERROR: Run package.sh from the Xenios SEO repository (next to test.sh).\n' >&2
    exit 1
fi

# Read the version from the WordPress plugin header, keeping ZIP names in sync.
VERSION="$(awk '/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*/ {
    sub(/^.*Version:[[:space:]]*/, "");
    sub(/[[:space:]].*$/, "");
    print;
    exit;
}' "$ENTRY")"
if [[ -z "$VERSION" || "$VERSION" == *[!0-9A-Za-z._-]* ]]; then
    printf 'ERROR: Could not read a safe plugin version from %s\n' "$ENTRY" >&2
    exit 1
fi

OUTPUT="${1:-${SLUG}.zip}"
if [[ "$OUTPUT" != /* ]]; then
    OUTPUT="$ROOT/$OUTPUT"
fi
mkdir -p "$(dirname "$OUTPUT")"

# Package from a temporary staging directory, never from the working tree.
# This allowlist excludes tests, Docker, .env, artifacts, design docs, etc.
STAGING="$(mktemp -d "${TMPDIR:-/tmp}/xseo-package.XXXXXX")"
trap 'rm -rf -- "$STAGING"' EXIT
PACKAGE_DIR="$STAGING/$SLUG"
mkdir -p "$PACKAGE_DIR"

for file in "$SLUG.php" uninstall.php readme.txt LICENSE LICENSE.txt; do
    if [[ -L "$ROOT/$file" ]]; then
        printf 'ERROR: Runtime file is a symbolic link: %s\n' "$file" >&2
        exit 1
    fi
    if [[ -f "$ROOT/$file" ]]; then
        cp "$ROOT/$file" "$PACKAGE_DIR/"
    fi
done

# These directories contain runtime PHP, scripts, translations and/or assets.
# Missing optional directories are harmless (the current plugin uses includes/assets).
for directory in includes assets languages; do
    if [[ -d "$ROOT/$directory" ]]; then
        cp -R "$ROOT/$directory" "$PACKAGE_DIR/"
    fi
done

# Remove editor/OS debris and development artifacts within allowed directories.
find "$PACKAGE_DIR" -type d \( -name .git -o -name .github -o -name node_modules \
    -o -name tests -o -name __pycache__ \) -prune -exec rm -rf {} +
find "$PACKAGE_DIR" -type f \( -name .DS_Store -o -name '._*' -o -name Thumbs.db -o -name '*.map' \
    -o -name '*.log' -o -name '*.bak' -o -name '*~' -o -name '.env*' \) -exec rm -f {} +

# Never allow links in an installable release: they could point outside the repo.
if [[ -n "$(find "$PACKAGE_DIR" -type l -print)" ]]; then
    printf 'ERROR: Production files contain symbolic links. Refusing to package.\n' >&2
    exit 1
fi

# Replace any previous release of the same version only after staging succeeds.
ARCHIVE="$STAGING/release.zip"
(
    cd "$STAGING"
    zip -q -X -r "$ARCHIVE" "$SLUG"
)

# Verify the archive itself and the entry point's expected installation path.
# Save the complete listing first: grep -q on a pipe can close the reader early,
# causing unzip to exit with SIGPIPE under set -o pipefail (false failure).
unzip -tq "$ARCHIVE" >/dev/null
unzip -Z -1 "$ARCHIVE" > "$STAGING/archive-manifest.txt"
if ! grep -Fxq "$SLUG/$SLUG.php" "$STAGING/archive-manifest.txt"; then
    printf 'ERROR: Plugin entry point is missing from the archive.\n' >&2
    exit 1
fi

mv -f -- "$ARCHIVE" "$OUTPUT"

printf 'Production plugin: %s\n' "$OUTPUT"
printf 'Version: %s\n' "$VERSION"
printf 'Development files excluded (Docker, tests, reports and .env).\n'
