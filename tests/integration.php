<?php

if (PHP_SAPI !== 'cli') { exit(2); }
$options = getopt('', ['wp-root:']);
$root = $options['wp-root'] ?? (getenv('XSEO_WP_ROOT') ?: dirname(__DIR__, 4));
if (! is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "WordPress not found. Pass --wp-root=/path/to/wordpress.\n");
    exit(2);
}
require $root . '/wp-load.php';
if (wp_get_environment_type() !== 'local' || ! is_file(ABSPATH . '.xseo-test-ready') || ! class_exists('XeniosSEO\\Frontend')) {
    fwrite(STDERR, "Integration tests require the disposable Xenios SEO Docker environment.\n");
    exit(2);
}
require_once ABSPATH . 'wp-admin/includes/admin.php';
require __DIR__ . '/assertions.php';
use XeniosSEO\Meta;
use XeniosSEO\Frontend;
use XeniosSEO\Admin;
$t = new XseoTests();

// Keep unexpected exceptions visible in results.md even when WordPress logs
// PHP errors to a separate debug.log.
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'FAIL: Unhandled integration error: ' . $error . PHP_EOL);
    exit(1);
});

function fixture($args) {
    $id = wp_insert_post(wp_slash(array_merge([
        'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'SEO fixture',
    ], $args)), true);
    if (is_wp_error($id) || ! $id) {
        throw new RuntimeException('Unable to create fixture: ' . (is_wp_error($id) ? $id->get_error_message() : 'no ID'));
    }
    return $id;
}
function query_post($id) {
    $args = get_post_type($id) === 'page' ? ['page_id' => $id] : ['p' => $id, 'post_type' => get_post_type($id)];
    $GLOBALS['wp_query'] = new WP_Query($args);
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
}
function plugin_head() { ob_start(); Frontend::render_head_meta(); return ob_get_clean(); }
function image_fixture($name) {
    $upload = wp_upload_bits($name . '.png', null, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX2sAAAAASUVORK5CYII='));
    if ($upload['error']) { throw new RuntimeException($upload['error']); }
    $id = wp_insert_attachment(['post_title' => $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit', 'guid' => $upload['url']], $upload['file'], 0, true);
    if (is_wp_error($id) || ! $id) { throw new RuntimeException('Image fixture creation failed.'); }
    update_attached_file($id, $upload['file']);
    wp_update_attachment_metadata($id, ['width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path($upload['file']), 'sizes' => []]);
    update_post_meta($id, '_wp_attachment_image_alt', $name . ' alt');
    return $id;
}
function contains_meta($html, $attribute, $name, $value) {
    return strpos($html, '<meta ' . $attribute . '="' . $name . '" content="' . esc_attr($value) . '"') !== false;
}
function http_head($url) {
    $response = wp_remote_get($url, ['timeout' => 25]);
    if (is_wp_error($response)) { throw new RuntimeException($response->get_error_message()); }
    if (wp_remote_retrieve_response_code($response) !== 200) { throw new RuntimeException('HTTP status ' . wp_remote_retrieve_response_code($response) . ' for ' . $url); }
    $body = wp_remote_retrieve_body($response);
    if (! preg_match('~<head\b[^>]*>(.*?)</head>~is', $body, $matches)) { throw new RuntimeException('HTML head missing from ' . $url); }
    return $matches[1];
}

$admin = get_user_by('login', 'admin');
if (! $admin) { throw new RuntimeException('Bootstrap admin missing.'); }
wp_set_current_user($admin->ID);
update_option('blogname', 'Xenios Test');
$registered = get_registered_meta_keys('post');
$t->check(isset($registered[Meta::KEY_TITLE], $registered[Meta::KEY_DESCRIPTION]), 'Both SEO fields registered with WordPress');
$t->check($registered[Meta::KEY_TITLE]['show_in_rest'] && $registered[Meta::KEY_DESCRIPTION]['show_in_rest'], 'SEO fields REST-enabled');
$t->check(! array_key_exists('_xseo_thumbnail_id', $registered), 'No separate thumbnail meta registered');
$t->check(! in_array(Meta::OPTION_THUMBNAIL, array_keys(wp_load_alloptions()), true), 'Fallback option not autoloaded after activation');
$t->same(false, get_option('xseo_default_description'), 'Unused description option not created');

// Never store a fixture ID in WordPress's global $post or $page variables.
$fixture_id = fixture(['post_title' => 'Post & test', 'post_excerpt' => 'Manual excerpt', 'post_content' => '<p>First paragraph.</p><p>Second paragraph.</p>']);
query_post($fixture_id);
$t->same('Post &amp; test - Xenios Test', wp_get_document_title(), 'Default WordPress title override');
$t->check(! metadata_exists('post', $fixture_id, Meta::KEY_TITLE), 'Computed title not persisted');
$t->check(contains_meta(plugin_head(), 'name', 'description', 'Manual excerpt'), 'Manual excerpt fallback');
wp_update_post(['ID' => $fixture_id, 'post_excerpt' => '']);
query_post($fixture_id);
$t->check(contains_meta(plugin_head(), 'name', 'description', 'First paragraph. Second paragraph.'), 'Raw content fallback retains word boundaries');
$executions = 0;
add_shortcode('xseo_test_probe', function () use (&$executions) { $executions++; return 'SHOULD NOT RUN'; });
wp_update_post(['ID' => $fixture_id, 'post_content' => '[xseo_test_probe] <p>Static text.</p>']);
query_post($fixture_id);
$t->check(contains_meta(plugin_head(), 'name', 'description', 'Static text.'), 'Shortcode removed from fallback');
$t->same(0, $executions, 'Shortcode never executed for SEO fallback');
remove_shortcode('xseo_test_probe');

// Classic editor uses its own nonce and edit_post capability.
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_title' => wp_slash('Custom "title" & path \\test'), 'xseo_description' => wp_slash('<b>Custom</b> description')];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same('Custom "title" & path \\test', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Classic save preserves literal backslash');
$t->same('Custom description', get_post_meta($fixture_id, Meta::KEY_DESCRIPTION, true), 'Classic save sanitizes description');
$_POST['xseo_meta_nonce'] = 'invalid';
$_POST['xseo_title'] = 'Must not save';
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same('Custom "title" & path \\test', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Invalid nonce rejected');
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_title' => ['malformed']];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same('Custom "title" & path \\test', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Malformed classic input ignored');
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_title' => '', 'xseo_description' => ''];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->check(! metadata_exists('post', $fixture_id, Meta::KEY_TITLE) && ! metadata_exists('post', $fixture_id, Meta::KEY_DESCRIPTION), 'Clearing classic values deletes rows');
$_POST = [];

// Exercise WordPress's real REST controller, as used by Gutenberg.
$request = new WP_REST_Request('POST', '/wp/v2/posts/' . $fixture_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => '<b>REST Title</b>', Meta::KEY_DESCRIPTION => 'REST description']]);
$response = rest_do_request($request);
$t->same(200, $response->get_status(), 'REST metadata update succeeds');
$response_data = $response->get_data();
$t->same($fixture_id, $response_data['id'] ?? null, 'REST response identifies the fixture post');
$t->same('REST Title', $response_data['meta'][Meta::KEY_TITLE] ?? null, 'REST response returns sanitized title');
$t->same('REST description', $response_data['meta'][Meta::KEY_DESCRIPTION] ?? null, 'REST response returns description');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'REST title sanitized and stored');
$t->same('REST description', get_post_meta($fixture_id, Meta::KEY_DESCRIPTION, true), 'REST description stored');
$subscriber = wp_insert_user(['user_login' => 'xseo-subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
if (is_wp_error($subscriber)) { throw new RuntimeException($subscriber->get_error_message()); }
wp_set_current_user($subscriber);
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_title' => 'Unauthorized'];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Classic edit capability enforced');
$_POST = [];
$request = new WP_REST_Request('POST', '/wp/v2/posts/' . $fixture_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => 'Unauthorized']]);
$t->check(rest_do_request($request)->get_status() >= 400, 'REST edit denied to subscriber');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Unauthorized REST request did not change title');
wp_set_current_user($admin->ID);

// Media library option, featured image and fallback behavior.
$default = image_fixture('default-image');
$featured = image_fixture('featured-image');
Admin::register_settings();
Meta::prepare_settings();
update_option(Meta::OPTION_THUMBNAIL, $default);
$t->same($default, (int) get_option(Meta::OPTION_THUMBNAIL), 'Valid attachment ID saved through Settings API sanitizer');
$t->check(! array_key_exists(Meta::OPTION_THUMBNAIL, wp_load_alloptions()), 'Fallback remains non-autoloaded after settings save');
update_option(Meta::OPTION_THUMBNAIL, $fixture_id);
$t->same(0, (int) get_option(Meta::OPTION_THUMBNAIL), 'Non-attachment ID rejected');
update_option(Meta::OPTION_THUMBNAIL, $default);
query_post($fixture_id);
$t->check(contains_meta(plugin_head(), 'property', 'og:image', wp_get_attachment_image_url($default, 'full')), 'Default image used without featured image');
set_post_thumbnail($fixture_id, $featured);
query_post($fixture_id);
$html = plugin_head();
$t->check(contains_meta($html, 'property', 'og:image', wp_get_attachment_image_url($featured, 'full')), 'Featured image overrides default');
$t->check(contains_meta($html, 'property', 'og:image:alt', 'featured-image alt'), 'Featured image alt emitted');
$t->check(contains_meta($html, 'name', 'twitter:title', 'REST Title') && contains_meta($html, 'name', 'twitter:description', 'REST description'), 'Twitter tags match title and description');
$t->check(contains_meta($html, 'property', 'og:site_name', 'Xenios Test'), 'OG site name emitted');
ob_start(); Admin::field_default_thumbnail(); $settings = ob_get_clean();
$t->check(strpos($settings, 'type="hidden" id="xseo_default_thumbnail_id"') !== false && strpos($settings, 'wp.media(') !== false, 'Native media picker retains hidden attachment ID');
ob_start(); Admin::render_metabox(get_post($fixture_id)); $metabox = ob_get_clean();
$t->check(strpos($metabox, 'id="xseo_use_placeholder"') !== false && strpos($metabox, 'xseo_title_counter') !== false && strpos($metabox, 'xseo_desc_counter') !== false, 'Classic UI contains placeholder button and counters');
$t->check(strpos($metabox, 'xseo_thumbnail_id') === false, 'No redundant classic image field');

// Public requests exercise the real theme, WordPress head hooks and core SEO tags.
$http = http_head(get_permalink($fixture_id));
$t->check(strpos($http, '<title>REST Title</title>') !== false, 'HTTP page emits custom document title');
$t->same(1, preg_match_all('~<meta\s+name=[\'"]description[\'"]~i', $http), 'HTTP page contains exactly one description');
$t->same(1, preg_match_all('~<link\s+rel=[\'"]canonical[\'"]~i', $http), 'WordPress provides exactly one canonical link');
$t->same(1, preg_match_all('~<meta\s+name=[\'"]robots[\'"]~i', $http), 'WordPress provides exactly one robots tag');
$t->check(contains_meta($http, 'property', 'og:image', wp_get_attachment_image_url($featured, 'full')), 'HTTP page uses featured image');
$home_page_id = fixture(['post_type' => 'page', 'post_title' => 'Home fixture', 'post_content' => 'Home text']);
update_option('show_on_front', 'page');
update_option('page_on_front', $home_page_id);
$http = http_head(home_url('/'));
$t->check(strpos($http, '<title>Home fixture - Xenios Test</title>') !== false, 'Static homepage uses default title format');
$t->check(contains_meta($http, 'property', 'og:type', 'website'), 'Static homepage OG type website');
$protected = fixture(['post_title' => 'Protected fixture', 'post_content' => 'Private text', 'post_password' => 'secret']);
update_post_meta($protected, Meta::KEY_DESCRIPTION, 'Confidential SEO description');
$http = http_head(get_permalink($protected));
$t->check(strpos($http, 'Confidential SEO description') === false && strpos($http, 'Private text') === false && strpos($http, 'property="og:title"') === false, 'Protected content never exposed in SEO head');

// Confirm storage and uninstall contract without dropping any WordPress data.
global $wpdb;
$tables = $wpdb->get_col('SHOW TABLES');
$t->same([], array_values(array_diff($tables, $wpdb->tables('all', true))), 'No custom database tables');
add_option('xseo_default_description', 'legacy value', '', false);
Meta::prepare_settings();
$t->same(false, get_option('xseo_default_description'), 'Legacy global description removed when settings opened');
$t->same($default, (int) get_option(Meta::OPTION_THUMBNAIL), 'Existing image choice preserved by settings preparation');
query_post($fixture_id);
if (! defined('WPSEO_VERSION')) { define('WPSEO_VERSION', 'test-conflict'); }
$t->same('Other SEO title', Frontend::filter_document_title('Other SEO title'), 'Conflict respects other plugin title');
$t->same('', plugin_head(), 'Conflict suppresses Xenios head tags');
define('WP_UNINSTALL_PLUGIN', 'xenios-seo/xenios-seo.php');
require dirname(__DIR__) . '/uninstall.php';
$t->same(false, get_option(Meta::OPTION_THUMBNAIL), 'Uninstall removes default image option');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Uninstall preserves user-authored metadata');
$t->finish();
