#!/usr/bin/env sh
set -eu
SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
php "$SCRIPT_DIR/unit.php"
php "$SCRIPT_DIR/schema-unit.php"

php "$SCRIPT_DIR/migration-unit.php"

php "$SCRIPT_DIR/sitemap-unit.php"

php "$SCRIPT_DIR/redirect-unit.php"
