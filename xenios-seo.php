<?php

/**
 * Plugin Name: Xenios SEO
 * Description: Lightweight SEO controls: meta title, description, social previews, canonical URLs, noindex, XML sitemaps, redirects and configurable structured data. No crawling, no scoring.
 * Version: 2.1.0
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Kostas Chasiotis
 * Text Domain: xenios-seo
 */

if (! defined('ABSPATH')) {
    exit;
}

// Guard existing installs upgraded on an older PHP runtime.
if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', static function () { echo '<div class="notice notice-error"><p>Xenios SEO requires PHP 8.1 or newer.</p></div>'; });
    return;
}

// Constants
define('XSEO_VERSION', '2.1.0');
define('XSEO_FILE', __FILE__);
define('XSEO_DIR', plugin_dir_path(__FILE__));
define('XSEO_URL', plugin_dir_url(__FILE__));

// Includes
require_once XSEO_DIR . 'includes/Compat.php';
require_once XSEO_DIR . 'includes/Meta.php';
require_once XSEO_DIR . 'includes/Crawl.php';
require_once XSEO_DIR . 'includes/Migration.php';
require_once XSEO_DIR . 'includes/Frontend.php';
require_once XSEO_DIR . 'includes/Sitemap.php';
require_once XSEO_DIR . 'includes/RedirectRule.php';
require_once XSEO_DIR . 'includes/Redirects.php';
require_once XSEO_DIR . 'includes/RedirectTransfer.php';
require_once XSEO_DIR . 'includes/RedirectChain.php';
require_once XSEO_DIR . 'includes/RedirectAdmin.php';
require_once XSEO_DIR . 'includes/SitemapAdmin.php';
require_once XSEO_DIR . 'includes/AdminUI.php';
require_once XSEO_DIR . 'includes/Admin.php';
require_once XSEO_DIR . 'includes/Schema/bootstrap.php';

register_activation_hook(__FILE__, [\XeniosSEO\Meta::class, 'prepare_settings']);
register_activation_hook(__FILE__, [\XeniosSEO\Redirects::class, 'install']);

// Bootstrap
add_action('init', function () {
    \XeniosSEO\Meta::register_taxonomies();
    // Cover taxonomies registered after this initial scan.
    add_action('registered_taxonomy', [\XeniosSEO\Meta::class, 'register_taxonomy']);
}, 99);
add_action('init', function () {
    \XeniosSEO\Meta::register();
});

add_action('rest_api_init', [\XeniosSEO\Meta::class, 'register_rest_privacy'], PHP_INT_MAX);

add_action('plugins_loaded', function () {
    \XeniosSEO\Frontend::init();
    \XeniosSEO\Sitemap::init();
    \XeniosSEO\Redirects::init();
    add_action('init', [\XeniosSEO\Crawl::class, 'init'], 99);
    add_action('wp_head', [\XeniosSEO\Schema\Core\SchemaManager::class, 'render'], 20);
    if (is_admin()) {
        \XeniosSEO\Admin::init();
        \XeniosSEO\Schema\Admin::init();
        \XeniosSEO\Migration::init();
        \XeniosSEO\SitemapAdmin::init();
        \XeniosSEO\RedirectAdmin::init();
    }
});
