#!/usr/bin/env bash
set -Eeuo pipefail
WP_ROOT=/var/www/html
PLUGIN_DIR="$WP_ROOT/wp-content/plugins/xenios-seo"
wp_local() { wp --allow-root --path="$WP_ROOT" "$@"; }
rm -f "$WP_ROOT/.xseo-test-ready"
[[ -f "$PLUGIN_DIR/xenios-seo.php" && -f "$PLUGIN_DIR/tests/integration.php" ]]
if ! wp_local core is-installed --quiet; then
    wp_local core install --url="${WP_URL:?}" --title='Xenios SEO Test' \
        --admin_user=admin --admin_password=admin-local-only --admin_email=admin@example.test --skip-email
fi
wp_local option update home "$WP_URL" --quiet
wp_local option update siteurl "$WP_URL" --quiet
wp_local option update blog_public 1 --quiet
wp_local plugin activate xenios-seo --quiet
# Match public HTTP URLs and avoid a dependency on third-party themes/plugins.
wp_local rewrite structure '/%postname%/' --hard --quiet
wp_local rewrite flush --hard --quiet
wp_local plugin is-active xenios-seo
wp_local eval 'if (!class_exists("XeniosSEO\\Frontend") || wp_get_environment_type() !== "local") { exit(1); }'
touch "$WP_ROOT/.xseo-test-ready"
echo 'PASS: WordPress bootstrap and plugin activation.'
