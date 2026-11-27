<?php

/**
 * Plugin Name: Xenios SEO
 * Description: Lightweight SEO controls: meta title, description, social previews, canonical URLs and noindex for posts, taxonomy archives and the posts index. No crawling, no scoring.
 * Version: 1.0.4
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Kostas Chasiotis
 * Text Domain: xenios-seo
 */

if (! defined('ABSPATH')) {
    exit;
}

// Constants
define('XSEO_VERSION', '1.0.4');
define('XSEO_FILE', __FILE__);
define('XSEO_DIR', plugin_dir_path(__FILE__));
define('XSEO_URL', plugin_dir_url(__FILE__));

// Includes
require_once XSEO_DIR . 'includes/Compat.php';
require_once XSEO_DIR . 'includes/Meta.php';
require_once XSEO_DIR . 'includes/Frontend.php';
require_once XSEO_DIR . 'includes/Admin.php';

register_activation_hook(__FILE__, [\XeniosSEO\Meta::class, 'prepare_settings']);

// Bootstrap
add_action('init', function () {
    \XeniosSEO\Meta::register_taxonomies();
    // Cover taxonomies registered after this initial scan.
    add_action('registered_taxonomy', [\XeniosSEO\Meta::class, 'register_taxonomy']);
}, 99);
add_action('init', function () {
    \XeniosSEO\Meta::register();
});

add_action('plugins_loaded', function () {
    \XeniosSEO\Frontend::init();
    if (is_admin()) {
        \XeniosSEO\Admin::init();
    }
});
