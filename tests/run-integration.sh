#!/usr/bin/env sh
set -eu
SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
WP_ROOT=${1:-}
if [ -n "$WP_ROOT" ]; then
    exec php "$SCRIPT_DIR/integration.php" --wp-root="$WP_ROOT"
fi
exec php "$SCRIPT_DIR/integration.php"
