<?php
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
// Preserve user-authored post and term metadata; remove only plugin options
delete_option('xseo_default_thumbnail_id');

delete_option('xseo_default_description');

delete_option('xseo_schema_mappings');

delete_option('xseo_crawl');

delete_option('xseo_sitemap');

// Preserve authored redirect rules; a later activation verifies/reuses the table.
delete_option('xseo_redirects');
delete_option('xseo_redirects_db_version');
