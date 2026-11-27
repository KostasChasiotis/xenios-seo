#!/usr/bin/env bash
set -Eeuo pipefail
WP_ROOT=/var/www/html
PLUGIN_DIR="$WP_ROOT/wp-content/plugins/xenios-seo"
case "${1:-integration}" in
    unit) exec bash "$PLUGIN_DIR/tests/run-unit.sh" ;;
    integration|smoke)
        [[ -f "$WP_ROOT/.xseo-test-ready" ]] || { echo 'ERROR: bootstrap not complete'; exit 2; }
        wp --allow-root --path="$WP_ROOT" core is-installed --quiet
        wp --allow-root --path="$WP_ROOT" plugin is-active xenios-seo
        if [[ "$1" == smoke ]]; then
            echo 'PASS: WordPress and plugin ready.'
            exit 0
        fi
        exec bash "$PLUGIN_DIR/tests/run-integration.sh" "$WP_ROOT" ;;
    *) echo 'Usage: run.sh [unit|integration|smoke]' >&2; exit 2 ;;
esac
