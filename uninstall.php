<?php
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
// Leave postmeta intact; only remove options we still use
delete_option('xseo_default_thumbnail_id');

delete_option('xseo_default_description');
