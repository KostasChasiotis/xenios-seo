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
function term_fixture($name, $taxonomy, $args = []) {
    $result = wp_insert_term($name, $taxonomy, $args);
    if (is_wp_error($result)) { throw new RuntimeException($result->get_error_message()); }
    return (int) $result['term_id'];
}
function query_term($id, $taxonomy, $paged = 1) {
    $GLOBALS['wp_query'] = new WP_Query(['tax_query' => [['taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => [$id]]], 'paged' => $paged]);
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
}
function canonical_tags($html): array {
    $tags = [];
    $processor = new WP_HTML_Tag_Processor($html);
    while ($processor->next_tag('LINK')) {
        $rel = $processor->get_attribute('rel');
        if (is_string($rel) && strcasecmp(trim($rel), 'canonical') === 0) {
            $tags[] = $processor->get_attribute('href');
        }
    }
    return $tags;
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
/** Compare decoded HTML attributes, not the serialization chosen by esc_url/esc_attr. */
function meta_values($html, $attribute, $name): array {
    $values = [];
    $processor = new WP_HTML_Tag_Processor($html);
    while ($processor->next_tag('META')) {
        if ($processor->get_attribute($attribute) === $name) {
            $values[] = $processor->get_attribute('content');
        }
    }
    return $values;
}
function contains_meta($html, $attribute, $name, $value): bool {
    return in_array($value, meta_values($html, $attribute, $name), true);
}
/** Read robots directives from HTML, regardless of quoting or attribute order. */
function robots_tags($html): array {
    $tags = [];
    $processor = new WP_HTML_Tag_Processor($html);
    while ($processor->next_tag('META')) {
        $name = $processor->get_attribute('name');
        if (! is_string($name) || strcasecmp(trim($name), 'robots') !== 0) {
            continue;
        }
        $content = $processor->get_attribute('content');
        $directives = is_string($content) ? array_map('trim', explode(',', strtolower($content))) : [];
        $tags[] = array_values(array_filter($directives, static function ($value) { return $value !== ''; }));
    }
    return $tags;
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
$t->check(isset($registered[Meta::KEY_TITLE], $registered[Meta::KEY_DESCRIPTION], $registered[Meta::KEY_CANONICAL], $registered[Meta::KEY_NOINDEX]), 'All four SEO fields registered with WordPress');
$t->check($registered[Meta::KEY_TITLE]['show_in_rest'] && $registered[Meta::KEY_DESCRIPTION]['show_in_rest'] && $registered[Meta::KEY_CANONICAL]['show_in_rest'] && $registered[Meta::KEY_NOINDEX]['show_in_rest'], 'SEO fields REST-enabled');
$t->check(! array_key_exists('_xseo_thumbnail_id', $registered), 'No separate thumbnail meta registered');
$t->check(! in_array(Meta::OPTION_THUMBNAIL, array_keys(wp_load_alloptions()), true), 'Fallback option not autoloaded after activation');
$t->same(false, get_option('xseo_default_description'), 'Unused description option not created');
$t->same(get_file_data(XSEO_FILE, ['version' => 'Version'])['version'], XSEO_VERSION, 'Plugin header and loaded version agree');

// Never store a fixture ID in WordPress's global $post or $page variables.
$fixture_id = fixture(['post_title' => 'Post & test', 'post_excerpt' => 'Manual excerpt', 'post_content' => '<p>First paragraph.</p><p>Second paragraph.</p>']);
query_post($fixture_id);
$t->same('Post &amp; test - Xenios Test', wp_get_document_title(), 'Default WordPress title override');
$t->check(! metadata_exists('post', $fixture_id, Meta::KEY_TITLE), 'Computed title not persisted');
$t->check(! metadata_exists('post', $fixture_id, Meta::KEY_CANONICAL) && ! metadata_exists('post', $fixture_id, Meta::KEY_NOINDEX), 'Canonical and noindex defaults not persisted');
$t->same(get_permalink($fixture_id), wp_get_canonical_url($fixture_id), 'Default canonical remains WordPress permalink');
$t->same(['max-image-preview' => 'large'], Frontend::filter_robots(['max-image-preview' => 'large']), 'Default noindex leaves robots unchanged');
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

// Classic canonical and noindex save/reset; no default rows are added.
$canonical_override = 'https://example.test/preferred/?a=1&b=2';
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_canonical' => $canonical_override, 'xseo_noindex' => '1'];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same($canonical_override, get_post_meta($fixture_id, Meta::KEY_CANONICAL, true), 'Classic canonical override stored');
$t->check(Meta::sanitize_noindex(get_post_meta($fixture_id, Meta::KEY_NOINDEX, true)), 'Classic noindex stored');
$_POST = ['xseo_meta_nonce' => 'invalid', 'xseo_canonical' => 'https://invalid.example/', 'xseo_noindex' => '0'];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same($canonical_override, get_post_meta($fixture_id, Meta::KEY_CANONICAL, true), 'Invalid nonce cannot change canonical');
$t->check(Meta::sanitize_noindex(get_post_meta($fixture_id, Meta::KEY_NOINDEX, true)), 'Invalid nonce cannot change noindex');
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_canonical' => 'javascript:alert(1)', 'xseo_noindex' => '0'];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->check(! metadata_exists('post', $fixture_id, Meta::KEY_CANONICAL) && ! metadata_exists('post', $fixture_id, Meta::KEY_NOINDEX), 'Invalid canonical and disabled noindex do not leave Classic rows');
$_POST = [];

// Exercise WordPress's real REST controller, as used by Gutenberg.
$request = new WP_REST_Request('POST', '/wp/v2/posts/' . $fixture_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => '<b>REST Title</b>', Meta::KEY_DESCRIPTION => 'REST description', Meta::KEY_CANONICAL => $canonical_override, Meta::KEY_NOINDEX => true]]);
$response = rest_do_request($request);
$t->same(200, $response->get_status(), 'REST metadata update succeeds');
$response_data = $response->get_data();
$t->same($fixture_id, $response_data['id'] ?? null, 'REST response identifies the fixture post');
$t->same('REST Title', $response_data['meta'][Meta::KEY_TITLE] ?? null, 'REST response returns sanitized title');
$t->same('REST description', $response_data['meta'][Meta::KEY_DESCRIPTION] ?? null, 'REST response returns description');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'REST title sanitized and stored');
$t->same('REST description', get_post_meta($fixture_id, Meta::KEY_DESCRIPTION, true), 'REST description stored');
$t->same($canonical_override, $response_data['meta'][Meta::KEY_CANONICAL] ?? null, 'REST response returns canonical');
$t->same(true, $response_data['meta'][Meta::KEY_NOINDEX] ?? null, 'REST response returns boolean noindex');
$t->same($canonical_override, get_post_meta($fixture_id, Meta::KEY_CANONICAL, true), 'REST canonical persisted');
$t->check(Meta::sanitize_noindex(get_post_meta($fixture_id, Meta::KEY_NOINDEX, true)), 'REST noindex persisted');
$subscriber = wp_insert_user(['user_login' => 'xseo-subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
if (is_wp_error($subscriber)) { throw new RuntimeException($subscriber->get_error_message()); }
wp_set_current_user($subscriber);
$_POST = ['xseo_meta_nonce' => wp_create_nonce('xseo_meta_save'), 'xseo_title' => 'Unauthorized', 'xseo_canonical' => '', 'xseo_noindex' => '0'];
Admin::save_metabox($fixture_id, get_post($fixture_id));
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Classic edit capability enforced');
$_POST = [];
$request = new WP_REST_Request('POST', '/wp/v2/posts/' . $fixture_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => 'Unauthorized', Meta::KEY_CANONICAL => '', Meta::KEY_NOINDEX => false]]);
$t->check(rest_do_request($request)->get_status() >= 400, 'REST edit denied to subscriber');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Unauthorized REST request did not change title');
$t->same($canonical_override, get_post_meta($fixture_id, Meta::KEY_CANONICAL, true), 'Unauthorized changes cannot clear canonical');
$t->check(Meta::sanitize_noindex(get_post_meta($fixture_id, Meta::KEY_NOINDEX, true)), 'Unauthorized changes cannot clear noindex');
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
$t->check(strpos($metabox, 'id="xseo_canonical"') !== false && strpos($metabox, 'id="xseo_noindex"') !== false, 'Classic UI contains canonical and noindex controls');
$t->check(strpos($metabox, 'xseo_thumbnail_id') === false, 'No redundant classic image field');
$t->same(1, substr_count($metabox, 'class="xseo-content-editor"'), 'One native SEO and Schema editor');
$t->check(strpos($metabox, 'data-xseo-panel="preview:google"') < strpos($metabox, 'id="xseo_title"'), 'Post preview precedes metadata inputs');
$t->check(str_contains($metabox,'data-xseo-panel="editor:schema"') && str_contains($metabox,'xseo_schema_nonce'), 'Schema controls and nonce are inside unified metabox');
$t->check(str_contains($metabox,'data-xseo-panel="preview:google"') && str_contains($metabox,'data-xseo-panel="preview:meta"') && str_contains($metabox,'data-xseo-panel="preview:twitter"'), 'All three preview platforms rendered');
preg_match('~<script type="application/json" class="xseo-content-state">(.*?)</script>~s',$metabox,$snippet_match);
$snippet_state=json_decode($snippet_match[1]??'null',true);
$t->same(wp_get_attachment_image_url($featured,'full'),$snippet_state['image']??null,'Preview state shares frontend featured image');
$t->same(wp_get_attachment_image_url($default,'full'),$snippet_state['fallbackImage']??null,'Preview state supplies fallback image for unsaved featured-image removal');
$t->same(get_permalink($fixture_id),$snippet_state['url']??null,'Preview state uses saved permalink');
$editor_id=wp_insert_user(['user_login'=>'xseo-editor','user_pass'=>wp_generate_password(),'role'=>'editor']);
if (is_wp_error($editor_id)) throw new RuntimeException($editor_id->get_error_message());
wp_set_current_user($editor_id);
ob_start();Admin::render_metabox(get_post($fixture_id));$limited_box=ob_get_clean();
$t->check(str_contains($limited_box,'id="xseo_title"') && !str_contains($limited_box,'xseo_schema_nonce') && !str_contains($limited_box,'data-xseo-panel="editor:schema"'),'Editor role has SEO fields but no administrator-only schema controls');
wp_set_current_user($subscriber);
ob_start();Admin::render_metabox(get_post($fixture_id));$denied_box=ob_get_clean();
$t->same('',$denied_box,'Unauthorized post editor exposes neither tab');
wp_set_current_user($admin->ID);


// Guard the test parser itself against the native core format and variations.
// A URL may use numeric entities (esc_url) or named entities (esc_attr).
$parser_url = 'https://example.test/preferred/?a=1&b=2';
$t->same([$parser_url], meta_values('<meta property="og:url" content="' . esc_url($parser_url) . '">', 'property', 'og:url'), 'Meta parser decodes numeric URL entities');
$t->same([$parser_url], meta_values('<meta property="og:url" content="' . esc_attr($parser_url) . '">', 'property', 'og:url'), 'Meta parser decodes named URL entities');
$t->same(['A & B'], meta_values("<meta content='A &amp; B' name='twitter:title'>", 'name', 'twitter:title'), 'Meta parser accepts single quotes and reordered attributes');
$t->check(! contains_meta('<meta property="og:url" content="https://example.test/preferred/?a=1&amp;b=20">', 'property', 'og:url', $parser_url), 'Meta parser rejects incorrect URL rather than partial matching');
$t->same([], meta_values('<meta name="description" content="Other field">', 'property', 'og:url'), 'Meta parser detects missing tag');
$t->same(['First', 'Second'], meta_values('<meta name="twitter:title" content="First"><meta name="twitter:title" content="Second">', 'name', 'twitter:title'), 'Meta parser exposes duplicate tags');

$t->same([['max-image-preview:large', 'noindex']], robots_tags("<meta name='robots' content='max-image-preview:large, noindex' />"), 'Robots parser accepts native WordPress single quotes');
$t->same([['noindex', 'nofollow']], robots_tags('<meta content="NOINDEX, nofollow" name="ROBOTS">'), 'Robots parser accepts reordered double-quoted attributes');
$t->same([['max-image-preview:large']], robots_tags('<meta name="description" content="noindex"><meta name="robots" content="max-image-preview:large">'), 'Robots parser ignores other metadata');
$t->same([], robots_tags('<meta name="description" content="noindex">'), 'Robots parser detects missing tag');
$t->same([['noindex'], ['index']], robots_tags("<meta name='robots' content='noindex'><meta name='robots' content='index'>"), 'Robots parser detects duplicate tags');

// Public requests exercise the real theme, WordPress head hooks and core SEO tags.
$http = http_head(get_permalink($fixture_id));
$t->check(strpos($http, '<title>REST Title</title>') !== false, 'HTTP page emits custom document title');
$t->same(1, preg_match_all('~<meta\s+name=[\'"]description[\'"]~i', $http), 'HTTP page contains exactly one description');
$t->same(1, preg_match_all('~<link\s+rel=[\'"]canonical[\'"]~i', $http), 'WordPress provides exactly one canonical link');
$robots = robots_tags($http);
$t->same(1, count($robots), 'WordPress provides exactly one robots tag');
$t->check(contains_meta($http, 'property', 'og:image', wp_get_attachment_image_url($featured, 'full')), 'HTTP page uses featured image');
$t->check(strpos($http, '<link rel="canonical" href="' . esc_url($canonical_override) . '"') !== false, 'HTTP page uses custom canonical via core hook');
$t->same([$canonical_override], meta_values($http, 'property', 'og:url'), 'HTTP OG URL matches custom canonical');
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true), 'HTTP robots contains noindex');
// Clearing through REST must restore defaults and not require a redirect.
$request = new WP_REST_Request('POST', '/wp/v2/posts/' . $fixture_id);
$request->set_body_params(['meta' => [Meta::KEY_CANONICAL => '', Meta::KEY_NOINDEX => false]]);
$t->same(200, rest_do_request($request)->get_status(), 'REST resets canonical and noindex');
$http = http_head(get_permalink($fixture_id));
$t->check(strpos($http, '<link rel="canonical" href="' . esc_url(get_permalink($fixture_id)) . '"') !== false, 'HTTP canonical reset to core permalink');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && ! in_array('noindex', $robots[0], true) && in_array('max-image-preview:large', $robots[0], true), 'HTTP noindex removed after clearing');
update_option('blog_public', '0');
$http = http_head(get_permalink($fixture_id));
$robots = robots_tags($http);
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true) && in_array('nofollow', $robots[0], true), 'Site-wide discourage indexing remains effective');
update_option('blog_public', '1');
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
wp_set_current_user(0);
$privacy_request = new WP_REST_Request('GET', '/wp/v2/posts/' . $protected);
$privacy_request->set_query_params(['context'=>'view','_fields'=>'id,meta']);
$privacy_response = rest_do_request($privacy_request);
$t->same(200,$privacy_response->get_status(),'Public protected-post REST representation available');
$t->check(!isset($privacy_response->get_data()['meta'][Meta::KEY_DESCRIPTION]),'Anonymous REST response omits protected SEO metadata');
$privacy_request = new WP_REST_Request('GET', '/wp/v2/posts/' . $fixture_id);
$privacy_request->set_query_params(['context'=>'view','_fields'=>'id,meta']);
$t->same('REST Title',rest_do_request($privacy_request)->get_data()['meta'][Meta::KEY_TITLE]??null,'Public REST SEO fields remain available');
wp_set_current_user($admin->ID);
$privacy_request = new WP_REST_Request('GET', '/wp/v2/posts/' . $protected);
$privacy_request->set_query_params(['context'=>'edit','_fields'=>'id,meta']);
$t->same('Confidential SEO description',rest_do_request($privacy_request)->get_data()['meta'][Meta::KEY_DESCRIPTION]??null,'Authorized Gutenberg edit still receives protected metadata');

// Taxonomy metadata: native edit form, permissions, storage and real HTTP archives.
// CLI does not run Admin::init automatically; register its hooks explicitly here.
Admin::init();
$term_keys = [Meta::KEY_TITLE, Meta::KEY_DESCRIPTION, Meta::KEY_CANONICAL, Meta::KEY_NOINDEX, Meta::KEY_SITEMAP_EXCLUDE];
foreach (['category', 'post_tag'] as $taxonomy_name) {
    $term_registration = get_registered_meta_keys('term', $taxonomy_name);
    $t->same($term_keys, array_values(array_intersect($term_keys, array_keys($term_registration))), 'All five term keys registered for ' . $taxonomy_name);
}
register_taxonomy('xseo_destination', ['post'], ['public' => true, 'show_ui' => true, 'rewrite' => ['slug' => 'destination']]);
register_taxonomy('xseo_hidden', ['post'], ['public' => false, 'show_ui' => true]);
register_taxonomy('xseo_nonqueryable', ['post'], ['public' => true, 'publicly_queryable' => false]);
$t->same($term_keys, array_values(array_intersect($term_keys, array_keys(get_registered_meta_keys('term', 'xseo_destination')))), 'Late-registered public custom taxonomy has all five SEO/sitemap fields');
$t->check(! isset(get_registered_meta_keys('term', 'xseo_hidden')[Meta::KEY_TITLE]), 'Private taxonomy metadata not registered');
$t->check(! isset(get_registered_meta_keys('term', 'xseo_nonqueryable')[Meta::KEY_TITLE]), 'Non-queryable taxonomy metadata not registered');
$category_id = term_fixture('SEO category', 'category', ['description' => 'Category description &amp; details.']);
$tag_id = term_fixture('SEO tag', 'post_tag');
$destination_id = term_fixture('SEO destination', 'xseo_destination', ['description' => 'Destination description']);
$hidden_id = term_fixture('SEO hidden', 'xseo_hidden');
wp_set_object_terms($fixture_id, [$category_id], 'category');
wp_set_object_terms($fixture_id, [$tag_id], 'post_tag');
wp_set_object_terms($fixture_id, [$destination_id], 'xseo_destination');
$category_url = get_term_link($category_id, 'category');
$tag_url = get_term_link($tag_id, 'post_tag');
if (is_wp_error($category_url) || is_wp_error($tag_url)) { throw new RuntimeException('Unable to obtain term URLs'); }
foreach ($term_keys as $key) {
    $t->check(! metadata_exists('term', $category_id, $key), 'New term has no stored ' . $key);
}
Admin::register_term_editor((object) ['base' => 'term', 'taxonomy' => 'category']);
$t->check(has_action('category_edit_form_fields', [Admin::class, 'render_term_fields']) !== false, 'Category edit screen registers SEO fields');
Admin::register_term_editor((object) ['base' => 'term', 'taxonomy' => 'xseo_destination']);
$t->check(has_action('xseo_destination_edit_form_fields', [Admin::class, 'render_term_fields']) !== false, 'Custom taxonomy editor registers SEO fields');
Admin::register_term_editor((object) ['base' => 'term', 'taxonomy' => 'xseo_hidden']);
$t->same(false, has_action('xseo_hidden_edit_form_fields', [Admin::class, 'render_term_fields']), 'Private taxonomy editor has no SEO fields');
ob_start(); do_action('category_edit_form_fields', get_term($category_id, 'category')); $term_ui = ob_get_clean();
$t->check(strpos($term_ui, 'SEO category - Xenios Test') !== false && strpos($term_ui, 'id="xseo_use_placeholder"') !== false && strpos($term_ui, 'xseo_title_counter') !== false && strpos($term_ui, 'xseo_desc_counter') !== false, 'Term editor renders placeholder and counters');
$t->check(strpos($term_ui, 'name="xseo_term_nonce"') !== false && strpos($term_ui, 'id="xseo_canonical"') !== false && strpos($term_ui, 'id="xseo_noindex"') !== false, 'Term editor renders canonical, noindex and term nonce');
$t->check(strpos($term_ui, 'xseo_thumbnail_id') === false, 'No separate term image field');
$t->same(1,substr_count($term_ui,'class="xseo-content-editor"'),'Single native term editor');
$t->check(str_contains($term_ui,'data-xseo-panel="editor:schema"') && str_contains($term_ui,'xseo_schema_nonce'),'Term schema editor is nested within the SEO row');
$t->check(str_contains($term_ui,'data-xseo-panel="preview:twitter"'),'Native term editor includes social previews');

$http = http_head($category_url);
$t->check(strpos($http, '<title>SEO category - Xenios Test</title>') !== false, 'Category HTTP default title');
$t->check(contains_meta($http, 'name', 'description', 'Category description & details.'), 'Category HTTP description fallback');
$t->same([$category_url], canonical_tags($http), 'Exactly one default category canonical');
$t->check(contains_meta($http, 'property', 'og:url', $category_url) && contains_meta($http, 'property', 'og:type', 'website'), 'Category OG URL and type');
$t->check(contains_meta($http, 'property', 'og:image', wp_get_attachment_image_url($default, 'full')), 'Category uses global fallback, not featured loop post');
$http = http_head($tag_url);
$t->check(strpos($http, '<title>SEO tag - Xenios Test</title>') !== false, 'Tag HTTP default title');
$t->same([$tag_url], canonical_tags($http), 'Exactly one default tag canonical');
$t->same(0, preg_match_all('~<meta\s+name=[\'"]description[\'"]~i', $http), 'Empty tag description omitted');
query_term($destination_id, 'xseo_destination');
$t->same('SEO destination - Xenios Test', wp_get_document_title(), 'Public custom taxonomy title');
$t->check(contains_meta(plugin_head(), 'name', 'description', 'Destination description'), 'Custom taxonomy description fallback');
query_term($hidden_id, 'xseo_hidden');
$t->same('', plugin_head(), 'Private custom taxonomy head suppressed');

$term_override = 'https://example.test/preferred/?a=1&b=2';
$_POST = wp_slash(['xseo_term_nonce' => wp_create_nonce('xseo_term_save_' . $category_id), 'xseo_title' => ' <b>Custom category</b> ', 'xseo_description' => 'A \ category description.', 'xseo_canonical' => $term_override, 'xseo_noindex' => '1']);
$updated_term = wp_update_term($category_id, 'category', ['description' => 'Category description &amp; details.']);
if (is_wp_error($updated_term)) { throw new RuntimeException($updated_term->get_error_message()); }
$_POST = [];
$t->same('Custom category', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Native term save hook sanitizes and stores title');
$t->same('A \ category description.', get_term_meta($category_id, Meta::KEY_DESCRIPTION, true), 'Term save preserves literal backslash');
$t->same($term_override, get_term_meta($category_id, Meta::KEY_CANONICAL, true), 'Term canonical persisted');
$t->check(Meta::sanitize_noindex(get_term_meta($category_id, Meta::KEY_NOINDEX, true)), 'Term noindex persisted');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Term save does not change post metadata');
$_POST = ['xseo_term_nonce' => 'invalid', 'xseo_title' => 'Invalid'];
Admin::save_term($category_id, 0, 'category');
$t->same('Custom category', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Invalid term nonce rejected');
$_POST = ['xseo_term_nonce' => wp_create_nonce('xseo_term_save_' . $tag_id), 'xseo_title' => 'Wrong term'];
Admin::save_term($category_id, 0, 'category');
$t->same('Custom category', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Nonce bound to specific term');
$_POST = ['xseo_term_nonce' => wp_create_nonce('xseo_term_save_' . $category_id), 'xseo_title' => ['bad']];
Admin::save_term($category_id, 0, 'category');
$t->same('Custom category', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Malformed term input ignored');
wp_set_current_user($subscriber);
$_POST = ['xseo_term_nonce' => wp_create_nonce('xseo_term_save_' . $category_id), 'xseo_title' => 'Unauthorized', 'xseo_canonical' => '', 'xseo_noindex' => '0'];
Admin::save_term($category_id, 0, 'category');
$t->same('Custom category', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Term edit capability enforced');
$t->same($term_override, get_term_meta($category_id, Meta::KEY_CANONICAL, true), 'Unauthorized term editor cannot clear canonical');
$t->check(Meta::sanitize_noindex(get_term_meta($category_id, Meta::KEY_NOINDEX, true)), 'Unauthorized term editor cannot clear noindex');
wp_set_current_user($admin->ID);
$_POST = [];
$http = http_head($category_url);
$t->check(strpos($http, '<title>Custom category</title>') !== false && contains_meta($http, 'name', 'description', 'A \ category description.'), 'Category HTTP custom title and description');
$t->same([$term_override], canonical_tags($http), 'Category HTTP canonical override');
$t->same([$term_override], meta_values($http, 'property', 'og:url'), 'Category HTTP OG URL matches custom canonical');
$t->same(['Custom category'], meta_values($http, 'property', 'og:title'), 'Category HTTP OG title reflects custom value');
$t->same(['Custom category'], meta_values($http, 'name', 'twitter:title'), 'Category HTTP Twitter title reflects custom value');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true), 'Category HTTP noindex via native robots tag');
// Exercise real archive pagination with enough assigned posts for a second page.
$old_posts_per_page = get_option('posts_per_page');
update_option('posts_per_page', 1);
$second_id = fixture(['post_title' => 'Another term fixture']);
wp_set_object_terms($second_id, [$category_id], 'category');
global $wp_rewrite;
$page_two_url = user_trailingslashit(rtrim($category_url, '/') . '/' . $wp_rewrite->pagination_base . '/2', 'paged');
$http = http_head(add_query_arg('utm_source', 'test', $page_two_url));
$t->same([$page_two_url], canonical_tags($http), 'Paginated category self-canonical excludes tracking query and page-one override');
$t->check(strpos($http, '<title>Custom category - Page 2</title>') !== false, 'Paginated archive has distinct title');
$t->check(contains_meta($http, 'property', 'og:url', $page_two_url), 'Paginated OG URL follows canonical');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true), 'Term noindex applies to page two');
update_option('posts_per_page', $old_posts_per_page);
// Clear all four fields through the native term edit form; no empty metadata rows.
$_POST = ['xseo_term_nonce' => wp_create_nonce('xseo_term_save_' . $category_id), 'xseo_title' => '', 'xseo_description' => '', 'xseo_canonical' => 'javascript:alert(1)', 'xseo_noindex' => '0'];
Admin::save_term($category_id, 0, 'category');
$_POST = [];
foreach ($term_keys as $key) {
    $t->check(! metadata_exists('term', $category_id, $key), 'Cleared term row removed: ' . $key);
}
$http = http_head($category_url);
$t->same([$category_url], canonical_tags($http), 'Category canonical restored after clearing');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && ! in_array('noindex', $robots[0], true), 'Cleared term noindex restores core directives');
update_option('blog_public', '0');
$robots = robots_tags(http_head($category_url));
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true) && in_array('nofollow', $robots[0], true), 'Site-wide indexing restriction retained on taxonomy');
update_option('blog_public', '1');
// Save values for conflict and uninstall tests, and demonstrate core term deletion cleanup.
update_term_meta($category_id, Meta::KEY_TITLE, 'Preserved term SEO');
update_term_meta($category_id, Meta::KEY_CANONICAL, $term_override);
update_term_meta($category_id, Meta::KEY_NOINDEX, true);
update_term_meta($tag_id, Meta::KEY_DESCRIPTION, 'Deleted term SEO');
wp_delete_term($tag_id, 'post_tag');
$t->check(! metadata_exists('term', $tag_id, Meta::KEY_DESCRIPTION), 'WordPress deletes SEO metadata when deleting a term');

// Posts index: both Reading configurations, real HTTP metadata and pagination.
$old_tagline = get_option('blogdescription');
$old_posts_page = get_option('page_for_posts');
$posts_page_id = fixture(['post_type' => 'page', 'post_title' => 'Posts index fixture', 'post_excerpt' => 'Posts index excerpt', 'post_content' => 'Posts index content']);
update_option('page_for_posts', $posts_page_id);
$posts_page_url = get_permalink($posts_page_id);
query_post($posts_page_id);
$t->check(is_home() && ! is_singular(), 'Assigned posts page is a non-singular home query');
$t->same($posts_page_id, get_queried_object_id(), 'Queried object is the assigned posts page');
$t->same('Posts index fixture - Xenios Test', wp_get_document_title(), 'Posts index title derives from assigned page');
$http = http_head($posts_page_url);
$t->check(strpos($http, '<title>Posts index fixture - Xenios Test</title>') !== false, 'Posts page HTTP default title');
$t->same(['Posts index excerpt'], meta_values($http, 'name', 'description'), 'Posts page HTTP description fallback');
$t->same([$posts_page_url], canonical_tags($http), 'Posts page HTTP exactly one default canonical');
$t->same([$posts_page_url], meta_values($http, 'property', 'og:url'), 'Posts page default OG URL');
$t->same(['website'], meta_values($http, 'property', 'og:type'), 'Posts page social type website');
$t->same([wp_get_attachment_image_url($default, 'full')], meta_values($http, 'property', 'og:image'), 'Posts page uses global fallback instead of loop image');
foreach ($term_keys as $key) {
    $t->check(! metadata_exists('post', $posts_page_id, $key), 'Posts page defaults not stored: ' . $key);
}
set_post_thumbnail($posts_page_id, $featured);
// Use the normal post REST metadata API, with no additional fields or routes.
$posts_override = 'https://example.test/blog/?a=1&b=2';
$request = new WP_REST_Request('POST', '/wp/v2/pages/' . $posts_page_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => 'Custom blog title', Meta::KEY_DESCRIPTION => 'Custom blog description', Meta::KEY_CANONICAL => $posts_override, Meta::KEY_NOINDEX => true]]);
$t->same(200, rest_do_request($request)->get_status(), 'Posts page uses existing REST metadata controls');
$http = http_head($posts_page_url);
$t->check(strpos($http, '<title>Custom blog title</title>') !== false, 'Posts page HTTP custom title');
$t->same(['Custom blog description'], meta_values($http, 'name', 'description'), 'Posts page HTTP custom description');
$t->same([$posts_override], canonical_tags($http), 'Posts page HTTP custom canonical');
$t->same([$posts_override], meta_values($http, 'property', 'og:url'), 'Posts page HTTP OG URL follows override');
$t->same(['Custom blog title'], meta_values($http, 'name', 'twitter:title'), 'Posts page HTTP Twitter title');
$t->same(['Custom blog description'], meta_values($http, 'name', 'twitter:description'), 'Posts page HTTP Twitter description');
$t->same([wp_get_attachment_image_url($featured, 'full')], meta_values($http, 'property', 'og:image'), 'Posts page HTTP uses assigned featured image');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true), 'Posts page HTTP uses core noindex directive');
update_option('posts_per_page', 1);
$posts_page_two_url = user_trailingslashit(rtrim($posts_page_url, '/') . '/' . $wp_rewrite->pagination_base . '/2', 'paged');
$http = http_head(add_query_arg('utm_source', 'test', $posts_page_two_url));
$t->same([$posts_page_two_url], canonical_tags($http), 'Paginated posts page excludes tracking and page-one override');
$t->same([$posts_page_two_url], meta_values($http, 'property', 'og:url'), 'Paginated posts page social URL');
$t->check(strpos($http, '<title>Custom blog title - Page 2</title>') !== false, 'Paginated posts page distinct title');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true), 'Posts page noindex applies to page two');
// Protected assigned pages must not leak their metadata, even though the query is home.
wp_update_post(['ID' => $posts_page_id, 'post_password' => 'secret']);
query_post($posts_page_id);
$t->same('', plugin_head(), 'Protected posts page head suppressed');
$t->same('', Frontend::filter_document_title(''), 'Protected posts page title suppressed');
$t->same(['nofollow' => true], Frontend::filter_robots(['nofollow' => true]), 'Protected posts page robots unchanged');
wp_update_post(['ID' => $posts_page_id, 'post_password' => '']);
// Switch to latest-posts mode while retaining the previously configured posts page.
update_option('show_on_front', 'posts');
update_option('blogdescription', 'Latest news & updates');
$root_url = home_url('/');
$http = http_head($root_url);
$t->check(strpos($http, '<title>Xenios Test</title>') !== false, 'Latest-posts homepage HTTP uses site name only');
$t->same(['Latest news & updates'], meta_values($http, 'name', 'description'), 'Latest-posts homepage uses tagline');
$t->same([$root_url], canonical_tags($http), 'Latest-posts homepage exactly one canonical');
$t->same([$root_url], meta_values($http, 'property', 'og:url'), 'Latest-posts homepage social URL');
$t->same(['website'], meta_values($http, 'property', 'og:type'), 'Latest-posts homepage social type');
$t->same([wp_get_attachment_image_url($default, 'full')], meta_values($http, 'property', 'og:image'), 'Latest-posts homepage ignores assigned page and loop images');
$t->same(['Xenios Test'], meta_values($http, 'name', 'twitter:title'), 'Latest-posts homepage Twitter title');
$t->same(['Latest news & updates'], meta_values($http, 'name', 'twitter:description'), 'Latest-posts homepage Twitter description');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && ! in_array('noindex', $robots[0], true), 'Latest-posts homepage ignores previously assigned page noindex');
$root_two_url = user_trailingslashit(rtrim($root_url, '/') . '/' . $wp_rewrite->pagination_base . '/2', 'paged');
$http = http_head(add_query_arg('utm_source', 'test', $root_two_url));
$t->same([$root_two_url], canonical_tags($http), 'Latest-posts page two self-canonical excludes tracking');
$t->same([$root_two_url], meta_values($http, 'property', 'og:url'), 'Latest-posts page two social URL');
$t->check(strpos($http, '<title>Xenios Test - Page 2</title>') !== false, 'Latest-posts page two distinct title');
update_option('blog_public', '0');
$robots = robots_tags(http_head($root_url));
$t->check(count($robots) === 1 && in_array('noindex', $robots[0], true) && in_array('nofollow', $robots[0], true), 'Latest-posts homepage preserves site-wide indexing restriction');
update_option('blog_public', '1');
update_option('blogdescription', '');
$t->same([], meta_values(http_head($root_url), 'name', 'description'), 'Latest-posts homepage omits empty tagline');
// Switch back: the existing page settings are still available and clear normally.
update_option('show_on_front', 'page');
$http = http_head($posts_page_url);
$t->same([$posts_override], canonical_tags($http), 'Posts page metadata retained across Reading mode changes');
$request = new WP_REST_Request('POST', '/wp/v2/pages/' . $posts_page_id);
$request->set_body_params(['meta' => [Meta::KEY_TITLE => '', Meta::KEY_DESCRIPTION => '', Meta::KEY_CANONICAL => '', Meta::KEY_NOINDEX => false]]);
$t->same(200, rest_do_request($request)->get_status(), 'Posts page resets existing fields via REST');
$http = http_head($posts_page_url);
$t->same([$posts_page_url], canonical_tags($http), 'Posts page reset restores canonical');
$t->same(['Posts index excerpt'], meta_values($http, 'name', 'description'), 'Posts page reset restores description fallback');
$robots = robots_tags($http);
$t->check(count($robots) === 1 && ! in_array('noindex', $robots[0], true), 'Posts page reset restores robots defaults');
update_option('posts_per_page', $old_posts_per_page);
update_option('blogdescription', $old_tagline);
$http = http_head($root_url);
$t->check(strpos($http, '<title>Home fixture - Xenios Test</title>') !== false, 'Static homepage remains independent from posts index');
$t->same([$root_url], canonical_tags($http), 'Static homepage still has one native canonical');

// Mapping-driven structured data: real storage, editor permissions and HTTP JSON-LD.
$schema_repo = \XeniosSEO\Schema\Core\MappingRepository::class;
$schema_config = \XeniosSEO\Schema\Core\Config::class;
$schema_admin = \XeniosSEO\Schema\Admin::class;
$schema_manager = \XeniosSEO\Schema\Core\SchemaManager::class;
function schema_http_nodes(string $url): array {
    $head = http_head($url);
    if (! preg_match_all('~<script\b[^>]*class="xseo-schema"[^>]*>(.*?)</script>~is', $head, $matches)) { return []; }
    if (count($matches[1]) !== 1) { throw new RuntimeException('Expected one Xenios JSON-LD graph.'); }
    $graph = json_decode($matches[1][0], true, 64, JSON_THROW_ON_ERROR);
    if (($graph['@context'] ?? '') !== 'https://schema.org') { throw new RuntimeException('Missing Schema.org context.'); }
    return array_column($graph['@graph'], null, '@id');
}
$schema_fixture_id = fixture(['post_title'=>'Structured fixture', 'post_excerpt'=>'Schema excerpt']);
$schema_fixture_url = get_permalink($schema_fixture_id);
$t->same([], schema_http_nodes($schema_fixture_url), 'No schema graph emitted by default');
$t->same(false, get_option($schema_repo::OPTION), 'Unconfigured schema option does not exist');
$schema_static = fn($value) => ['mode'=>'value','source'=>['type'=>'static','value'=>$value],'transform'=>'none'];
$schema_source = fn($type,$field) => ['mode'=>'value','source'=>['type'=>$type,'field'=>$field],'transform'=>'none'];
$schema_mapping = fn($id,$schema,$fields,$scope='global',$target='') => ['id'=>$id,'schema'=>$schema,'name'=>$id,'fields'=>$fields,'scope'=>$scope,'target'=>$target,'enabled'=>true];
$schema_org = $schema_mapping('org-http1','organization',['name'=>$schema_source('site_option','blogname'),'url'=>$schema_source('site_option','home'),'logo'=>$schema_static((string)$default)]);
$schema_product = $schema_mapping('product-http','product',['name'=>$schema_source('post_field','post_title'),'description'=>$schema_source('seo','description'),'image'=>$schema_static([(string)$featured,(string)$default]),'offers'=>['mode'=>'object','children'=>['price'=>$schema_static('59.50'),'priceCurrency'=>$schema_static('EUR'),'availability'=>$schema_static('http://schema.org/InStock'),'seller'=>['mode'=>'reference','reference'=>'org-http1']]]],'post_type','post');
$schema_trip = $schema_mapping('trip-http1','tourist_trip',['name'=>$schema_source('post_field','post_title'),'provider'=>['mode'=>'reference','reference'=>'org-http1']],'post_type','post');
$schema_trip2 = $schema_mapping('trip-http2','tourist_trip',['name'=>$schema_static('Other trip')],'post_type','post');
$schema_term = $schema_mapping('term-http1','tourist_attraction',['name'=>$schema_source('term_field','name')],'taxonomy','category');
$schema_index = $schema_mapping('index-http1','collection_page',['name'=>$schema_source('seo','title'),'url'=>$schema_source('seo','url')],'posts_index');
$schema_home = $schema_mapping('home-http1','web_site',['name'=>$schema_source('site_option','blogname'),'url'=>$schema_source('site_option','home')],'homepage');
$schema_central = $schema_config::mappings([$schema_org,$schema_product,$schema_trip,$schema_trip2,$schema_term,$schema_index,$schema_home]);
$schema_repo::save($schema_central);
$t->same($schema_central, $schema_repo::all(), 'Schema mapping option round-trips through WordPress');
$map_adapter_source = static fn($type,$field) => ['mode'=>'acf_google_map','source'=>['type'=>$type,'field'=>$field]];
$schema_map_adapter = $schema_mapping('map-http01','tourist_attraction',['name'=>$schema_static('Map adapter fixture'),'address'=>$map_adapter_source('acf_field','xseo_missing_map_address'),'geo'=>$map_adapter_source('acf_field','xseo_missing_map_geo')],'post_type','post');
$schema_map_config = $schema_config::mappings([$schema_map_adapter]);
$schema_repo::save($schema_central + $schema_map_config);
// Config::mappings() normalizes record key order; compare the saved record to
// the validated input, not the differently ordered raw fixture.
$stored_map = $schema_repo::all()['map-http01'] ?? null;
$t->same($schema_map_config['map-http01'], $stored_map, 'Independent object adapter fields persist through WordPress options');
$t->same($schema_map_adapter['fields']['address'], $stored_map['fields']['address'] ?? null, 'Stored address adapter preserves the selected ACF source');
$t->same($schema_map_adapter['fields']['geo'], $stored_map['fields']['geo'] ?? null, 'Stored geo adapter preserves its independent ACF source');
$schema_repo::save($schema_central);
$t->same($schema_central, $schema_repo::all(), 'Map adapter fixture restoration preserves original central mappings');

$t->check(! array_key_exists($schema_repo::OPTION, wp_load_alloptions()), 'Schema mapping option is non-autoloaded');
$rejected_save = $schema_central;
$rejected_save['org-http1']['name'] = 'Rejected by storage filter';
$reject_option_update = static fn($new, $old) => $old;
add_filter('pre_update_option_' . $schema_repo::OPTION, $reject_option_update, 10, 2);
try { $schema_repo::save($rejected_save); $t->check(false, 'Rejected WordPress option write fails explicitly'); }
catch (RuntimeException $e) { $t->check(true, 'Rejected WordPress option write fails explicitly'); }
remove_filter('pre_update_option_' . $schema_repo::OPTION, $reject_option_update, 10);
$t->same($schema_central, $schema_repo::all(), 'Failed central write preserves existing mappings');
$schema_repo::save($schema_central); // Core returns false on unchanged values; this is not a failure.
$reject_meta_update = static fn($check, $id, $key) => $key === $schema_repo::META ? false : $check;
add_filter('update_post_metadata', $reject_meta_update, 10, 3);
try { $schema_repo::saveLocal(get_post($schema_fixture_id), ['product-http'=>['action'=>'disable']]); $t->check(false, 'Rejected WordPress local write fails explicitly'); }
catch (RuntimeException $e) { $t->check(true, 'Rejected WordPress local write fails explicitly'); }
remove_filter('update_post_metadata', $reject_meta_update, 10);
$t->check(!metadata_exists('post', $schema_fixture_id, $schema_repo::META), 'Failed override write creates no row');
// The settings list and single editor are server-rendered; test against real WordPress admin helpers.
$schema_get_before=$_GET;
$_GET=[];ob_start();$schema_admin::settings();$schema_list_html=ob_get_clean();
$t->check(str_contains($schema_list_html,'xseo-schema-table') && str_contains($schema_list_html,'Add New Schema'),'Schema settings show WordPress-style mapping list');
$t->check(str_contains($schema_list_html,'product-http') && str_contains($schema_list_html,'org-http1') && str_contains($schema_list_html,'All supported pages'),'Mapping list shows existing mappings and scope');
$t->check(!str_contains($schema_list_html,'xseo-schema-state'),'List does not initialize any field editor');

$t->check(str_contains($schema_list_html,'Import / Export') && str_contains($schema_list_html,'page=xenios-seo-transfer'),'Mapping list links to transfer screen');
$_GET=['view'=>'transfer'];ob_start();$schema_admin::settings();$schema_transfer_html=ob_get_clean();
$t->check(str_contains($schema_transfer_html,'xseo_export_schemas') && str_contains($schema_transfer_html,'xseo_import_schemas') && str_contains($schema_transfer_html,'multipart/form-data'),'Native transfer forms use download and upload actions');
$t->check(str_contains($schema_transfer_html,wp_create_nonce('xseo_schema_export')) && str_contains($schema_transfer_html,wp_create_nonce('xseo_schema_import')),'Both transfer forms have operation-specific nonces');
$t->check(str_contains($schema_transfer_html,$schema_repo::revision($schema_central)) && str_contains($schema_transfer_html,'xseo_retain_site_ids'),'Import form carries revision and optional same-database mode');
$t->check(!str_contains($schema_transfer_html,'xseo-schema-state'),'Transfer screen does not initialize schema editor');
$t->same($schema_central,$schema_repo::all(),'Transfer screen has no write side effects');

// Real admin-post HTTP endpoints: create disposable authenticated sessions using core cookie APIs.
function xseo_transfer_session(int $userId, array $nonceActions = []): array {
    $previousUser = get_current_user_id();
    $previousCookies = $_COOKIE;
    try {
        wp_set_current_user($userId);
        $expiry = time()+3600;
        $token = WP_Session_Tokens::get_instance($userId)->create($expiry);
        $auth = wp_generate_auth_cookie($userId,$expiry,'auth',$token);
        $loggedIn = wp_generate_auth_cookie($userId,$expiry,'logged_in',$token);
        $_COOKIE[LOGGED_IN_COOKIE] = $loggedIn;
        return ['cookie'=>AUTH_COOKIE.'='.rawurlencode($auth).'; '.LOGGED_IN_COOKIE.'='.rawurlencode($loggedIn),
            'export'=>wp_create_nonce('xseo_schema_export'),'import'=>wp_create_nonce('xseo_schema_import'),'preview'=>wp_create_nonce('xseo_schema_preview'),'nonces'=>array_combine($nonceActions,array_map('wp_create_nonce',$nonceActions))];
    } finally {
        $_COOKIE = $previousCookies;
        wp_set_current_user($previousUser);
    }
}
function xseo_transfer_request(array $session, array $fields, ?string $json = null): array {
    $headers=['Cookie'=>$session['cookie']];
    if ($json !== null) {
        $boundary='xseo-test-'.bin2hex(random_bytes(16));
        $body='';
        foreach ($fields as $key=>$value) { $body.="--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n"; }
        $body.="--$boundary\r\nContent-Disposition: form-data; name=\"xseo_schema_file\"; filename=\"mappings.json\"\r\nContent-Type: application/json\r\n\r\n$json\r\n--$boundary--\r\n";
        $headers['Content-Type']='multipart/form-data; boundary='.$boundary;
    } else {
        $body=$fields;
    }
    $response=wp_remote_post(admin_url('admin-post.php'),['headers'=>$headers,'body'=>$body,'redirection'=>0,'timeout'=>25]);
    if (is_wp_error($response)) { throw new RuntimeException($response->get_error_message()); }
    return $response;
}
$schema_transfer=\XeniosSEO\Schema\Core\MappingTransfer::class;
$transfer_session=xseo_transfer_session((int)$admin->ID);
$transfer_subscriber=xseo_transfer_session((int)$subscriber);
// Verify the actual admin URLs, capability boundaries and the legacy settings redirects.
$menu_get=static function(string $path,array $session): array {
    $response=wp_remote_get(admin_url($path),['headers'=>['Cookie'=>$session['cookie']],'redirection'=>0,'timeout'=>25]);
    if(is_wp_error($response))throw new RuntimeException($response->get_error_message());
    return $response;
};
$settings_response=$menu_get('admin.php?page=xenios-seo',$transfer_session);
$t->same(200,wp_remote_retrieve_response_code($settings_response),'Top-level SEO settings page opens');
$settings_html=wp_remote_retrieve_body($settings_response);
// Each tab owns exactly one outer card; inner sections remain flat and forms independent.
$check_tab_card=static function(string $html,string $label,int $dividers=0) use ($t): void {
    $card = '<section class="xseo-card xseo-tab-card">';
    $t->same(1,substr_count($html,$card),$label.' has one shared tab card');
    $t->same(1,substr_count($html,'class="nav-tab nav-tab-active" aria-current="page"'),$label.' has one accessible active page tab');
    $t->check(!str_contains($html,'class="xseo-redirect-panel"')&&!str_contains($html,'class="xseo-sitemap-settings xseo-card"'),$label.' has no separate outer section cards');
    if ($dividers) $t->check(substr_count(substr($html,strpos($html,$card)?:0),'<hr>') >= $dividers,$label.' separates sections with horizontal dividers');
};
$check_tab_card($settings_html,'SEO settings');
$t->check(str_contains($settings_html,'id="toplevel_page_xenios-seo-schema"') && str_contains($settings_html,'Schema Mappings') && str_contains($settings_html,'Redirect Rules') && str_contains($settings_html,'Import / Export'),'Top-level menu and renamed submenus appear');
$t->check(str_contains($settings_html,'id="xseo_default_thumbnail_id"'),'Existing settings form retained');
$t->check(str_contains(str_replace("'",'"',$settings_html),'name="option_page" value="xseo"')&&!str_contains($settings_html,'name="xseo_crawl['),'SEO tab only edits SEO options');
$crawl_html=wp_remote_retrieve_body($menu_get('admin.php?page=xenios-seo&tab=crawl',$transfer_session));
$check_tab_card($crawl_html,'Crawl settings',3);
$t->check(str_contains(str_replace("'",'"',$crawl_html),'name="option_page" value="xseo_crawl"')&&str_contains($crawl_html,'name="xseo_crawl[')&&!str_contains($crawl_html,'id="xseo_default_thumbnail_id"'),'Crawl settings are independently submitted');
$plugins_html=wp_remote_retrieve_body($menu_get('plugins.php',$transfer_session));
$t->check(!str_contains($plugins_html,'xseo-admin-ui-css')&&!str_contains($plugins_html,'xseo-admin-ui-js'),'Shared admin UI assets absent on unrelated plugin screen');
$schema_settings_response=$menu_get('admin.php?page=xenios-seo-schema&view=edit&mapping=product-http',$transfer_session);
$t->same(200,wp_remote_retrieve_response_code($schema_settings_response),'New schema edit URL opens');
$t->check(str_contains(wp_remote_retrieve_body($schema_settings_response),'xseo-schema-state'),'Existing mapping editor rendered at new URL');
$legacy_response=$menu_get('options-general.php?page=xenios-seo-schema&view=edit&mapping=product-http',$transfer_session);
$t->same(302,wp_remote_retrieve_response_code($legacy_response),'Legacy schema settings bookmark redirects');
$legacy_target=(string)wp_remote_retrieve_header($legacy_response,'location');
$t->check(str_contains($legacy_target,'admin.php?page=xenios-seo-schema') && str_contains($legacy_target,'mapping=product-http'),'Legacy bookmark retains mapping identifier');
$t->check(wp_remote_retrieve_response_code($menu_get('admin.php?page=xenios-seo',$transfer_subscriber))>=400,'Subscriber cannot open settings page');

$export_response=xseo_transfer_request($transfer_session,['action'=>'xseo_export_schemas','_wpnonce'=>$transfer_session['export']]);
$t->same(200,wp_remote_retrieve_response_code($export_response),'Authorized HTTP JSON export succeeds');
$t->check(str_contains((string)wp_remote_retrieve_header($export_response,'content-type'),'application/json'),'Export is JSON content');
$t->check(str_contains((string)wp_remote_retrieve_header($export_response,'content-disposition'),'xenios-seo-schema-mappings.json'),'Export is a downloadable JSON attachment');
$t->same($schema_transfer::export($schema_central),wp_remote_retrieve_body($export_response),'HTTP export includes exact central definitions only');
$export_denied=xseo_transfer_request($transfer_session,['action'=>'xseo_export_schemas','_wpnonce'=>'invalid']);
$t->same(403,wp_remote_retrieve_response_code($export_denied),'HTTP export requires valid nonce');
$export_denied=xseo_transfer_request($transfer_subscriber,['action'=>'xseo_export_schemas','_wpnonce'=>$transfer_subscriber['export']]);
$t->same(403,wp_remote_retrieve_response_code($export_denied),'HTTP export requires manage_options');
$import_org=$schema_org;$import_org['id']='import-org1';$import_org['name']='Imported Organization';
$import_product=$schema_product;$import_product['id']='import-prod1';$import_product['name']='Imported Product';$import_product['fields']['offers']['children']['seller']['reference']='import-org1';
$import_defs=$schema_config::mappings([$schema_org,$import_org,$import_product]);
$import_json=$schema_transfer::export($import_defs);
$import_fields=['action'=>'xseo_import_schemas','_wpnonce'=>$transfer_session['import'],'xseo_schema_revision'=>$schema_repo::revision($schema_central)];
$transfer_local=['product-http'=>['action'=>'disable']];
$schema_repo::saveLocal(get_post($schema_fixture_id),$transfer_local);
$import_denied=xseo_transfer_request($transfer_subscriber,array_merge($import_fields,['_wpnonce'=>$transfer_subscriber['import']]),$import_json);
$t->same(403,wp_remote_retrieve_response_code($import_denied),'HTTP import requires manage_options');
$import_denied=xseo_transfer_request($transfer_session,array_merge($import_fields,['_wpnonce'=>'invalid']),$import_json);
$t->same(403,wp_remote_retrieve_response_code($import_denied),'HTTP import requires valid nonce');
$import_bad=xseo_transfer_request($transfer_session,$import_fields,'invalid JSON');
$t->same(400,wp_remote_retrieve_response_code($import_bad),'HTTP malformed import rejected');
wp_cache_delete($schema_repo::OPTION,'options');
$t->same($schema_central,$schema_repo::all(),'Unauthorized and malformed uploads preserve all mappings');
$import_response=xseo_transfer_request($transfer_session,$import_fields,$import_json);
$t->same(302,wp_remote_retrieve_response_code($import_response),'HTTP multipart import redirects after save');
$import_location=(string)wp_remote_retrieve_header($import_response,'location');
$t->check(str_contains($import_location,'updated=imported') && str_contains($import_location,'added=2') && str_contains($import_location,'skipped=1') && str_contains($import_location,'reset=2'),'Import redirect reports added skipped and cleared counts');
wp_cache_delete($schema_repo::OPTION,'options');
$import_saved=$schema_repo::all();
$t->same($schema_central,array_intersect_key($import_saved,$schema_central),'HTTP import preserves existing mappings');
$t->same(false,$import_saved['import-org1']['enabled']??null,'HTTP imported Organization disabled');
$t->same(false,$import_saved['import-prod1']['enabled']??null,'HTTP imported Product disabled');
$t->same('', $import_saved['import-org1']['fields']['logo']['source']['value']??null,'HTTP imported static attachment ID cleared');
$t->same([], $import_saved['import-prod1']['fields']['image']['source']['value']??null,'HTTP imported static gallery IDs cleared');
$t->same('import-org1',$import_saved['import-prod1']['fields']['offers']['children']['seller']['reference']??null,'HTTP imported reference preserved');
$t->same($transfer_local,$schema_repo::local(get_post($schema_fixture_id)),'HTTP import leaves local overrides untouched');
$t->check(!array_key_exists($schema_repo::OPTION,wp_load_alloptions(true)),'HTTP import keeps configuration non-autoloaded');
$stale=xseo_transfer_request($transfer_session,$import_fields,$import_json);
$t->same(400,wp_remote_retrieve_response_code($stale),'HTTP import rejects stale revision');
$import_fields['xseo_schema_revision']=$schema_repo::revision($import_saved);
$repeat_response=xseo_transfer_request($transfer_session,$import_fields,$import_json);
$t->same(302,wp_remote_retrieve_response_code($repeat_response),'HTTP repeated import succeeds as a no-op');
$t->check(str_contains((string)wp_remote_retrieve_header($repeat_response,'location'),'added=0'),'Repeated import adds no duplicate mappings');
$conflicting_defs=$import_defs;$conflicting_defs['import-org1']['name']='Conflicting Organization';
$conflict_response=xseo_transfer_request($transfer_session,$import_fields,$schema_transfer::export($conflicting_defs));
$t->same(400,wp_remote_retrieve_response_code($conflict_response),'HTTP conflicting mapping import rejected');
wp_cache_delete($schema_repo::OPTION,'options');
$t->same($import_saved,$schema_repo::all(),'HTTP rejected and repeated imports leave configuration unchanged');
// Restore prior fixture configuration; subsequent tests exercise the original graph.
$schema_repo::save($schema_central);
$schema_repo::saveLocal(get_post($schema_fixture_id),[]);

$_GET=['view'=>'edit','mapping'=>'product-http'];ob_start();$schema_admin::settings();$schema_edit_html=ob_get_clean();
preg_match('~<script type="application/json" class="xseo-schema-state">(.*?)</script>~s',$schema_edit_html,$schema_state_match);
$schema_edit_state=json_decode($schema_state_match[1]??'null',true);
$t->same('single',$schema_edit_state['mode']??null,'Dedicated mapping editor mode');
$t->same(['product-http'],array_keys($schema_edit_state['mappings']??[]),'Only selected mapping editable');
$t->check(isset($schema_edit_state['central']['org-http1']),'Other mappings available for references');
$schema_product_fields=array_column($schema_edit_state['schemas']['product']['fields']??[],null,'key');
$schema_offer_fields=array_column($schema_product_fields['offers']['children']??[],null,'key');
$t->same(12,count($schema_offer_fields['availability']['choices']??[]),'Editor exposes all 12 availability enum choices');
$t->same('EUR',$schema_offer_fields['priceCurrency']['choices']['EUR']??null,'Nested currency dropdown choices are available in WordPress editor state');
$t->same('image_list',$schema_product_fields['image']['type']??null,'Editor exposes native image-list field type');
$t->same('aggregate_rating',$schema_product_fields['aggregateRating']['schema']??null,'Product editor exposes typed AggregateRating');
$schema_map_fields=array_column($schema_edit_state['schemas']['tourist_attraction']['fields']??[],null,'key');
$t->check(isset($schema_map_fields['address']['objectAdapters']['acf_google_map'],$schema_map_fields['geo']['objectAdapters']['acf_google_map']),'WordPress editor exposes both independent map adapter modes');
$t->check(!isset($schema_product_fields['offers']['objectAdapters']),'Unrelated objects do not offer Google Map adapter');

$t->same(['ratingValue','ratingCount','reviewCount','bestRating','worstRating'],array_column($schema_product_fields['aggregateRating']['children']??[],'key'),'Product editor exposes five AggregateRating fields');
$t->check(str_contains($schema_edit_html,wp_create_nonce('xseo_schema_settings_edit_product-http')),'Edit form nonce is bound to mapping and operation');
$_GET=['view'=>'add'];ob_start();$schema_admin::settings();$schema_add_html=ob_get_clean();
$t->check(str_contains($schema_add_html,'name="schema"') && str_contains($schema_add_html,'TouristTrip'),'Add screen offers registered schema types');
$_GET=['view'=>'add','schema'=>'faq_page'];ob_start();$schema_admin::settings();$schema_new_html=ob_get_clean();
preg_match('~<script type="application/json" class="xseo-schema-state">(.*?)</script>~s',$schema_new_html,$schema_state_match);
$schema_new_state=json_decode($schema_state_match[1]??'null',true);
$t->same(1,count($schema_new_state['mappings']??[]),'New mapping has one unsaved editor');
$schema_new_mapping=array_values($schema_new_state['mappings']??[])[0]??[];
$t->same('faq_page',$schema_new_mapping['schema']??null,'New mapping uses selected type');
$t->same($schema_central,$schema_repo::all(),'Opening add screen does not persist configuration');
$_GET=['view'=>'delete','mapping'=>'product-http'];ob_start();$schema_admin::settings();$schema_delete_html=ob_get_clean();
$t->check(str_contains($schema_delete_html,'Delete schema mapping') && str_contains($schema_delete_html,wp_create_nonce('xseo_schema_settings_delete_product-http')),'Delete confirmation requires operation-bound nonce');
$t->same($schema_central,$schema_repo::all(),'GET delete confirmation cannot delete mapping');
$_GET=$schema_get_before;
$schema_temp=$schema_central['product-http'];$schema_temp['name']='Changed product';
$schema_repo::save($schema_repo::revise($schema_repo::all(),$schema_repo::revision($schema_central),'edit','product-http',[$schema_temp]));
$t->same($schema_temp,$schema_repo::all()['product-http'],'Single mapping edit persists in WordPress');
$t->same($schema_central['org-http1'],$schema_repo::all()['org-http1'],'Single edit preserves related mapping');
$schema_repo::save($schema_central);
// Actual admin-post saves use Post/Redirect/Get and keep the current mapping open.
$save_actions=['xseo_schema_settings_add_save-new01','xseo_schema_settings_edit_save-new01','xseo_schema_settings_delete_save-new01'];
$save_session=xseo_transfer_session((int)$admin->ID,$save_actions);
$save_new=$schema_mapping('save-new01','event',['name'=>$schema_static('Unsaved event')]);$save_new['enabled']=false;
$save_fixture=$schema_central;
foreach (['add','edit','delete'] as $operation) {
    if ($operation==='edit') {$save_new['name']='Edited event';}
    $save_resp=xseo_transfer_request($save_session,['action'=>'xseo_save_schemas','_wpnonce'=>$save_session['nonces']['xseo_schema_settings_'.$operation.'_save-new01'],
        'xseo_schema_operation'=>$operation,'xseo_schema_id'=>'save-new01','xseo_schema_revision'=>$schema_repo::revision($save_fixture),'xseo_schema_payload'=>wp_json_encode([$save_new])]);
    $t->same(302,wp_remote_retrieve_response_code($save_resp),'HTTP '.$operation.' redirects after save');
    parse_str((string)parse_url((string)wp_remote_retrieve_header($save_resp,'location'),PHP_URL_QUERY),$save_query);
    $t->same('xenios-seo-schema',$save_query['page']??null,'HTTP '.$operation.' stays within schema settings');
    if ($operation==='delete') {
        $t->same('deleted',$save_query['updated']??null,'Delete shows list confirmation');
        $t->check(!isset($save_query['view'],$save_query['mapping']),'Delete returns to list');unset($save_fixture['save-new01']);
    } else {
        $t->same('edit',$save_query['view']??null,'HTTP '.$operation.' opens edit screen');
        $t->same('save-new01',$save_query['mapping']??null,'HTTP '.$operation.' retains mapping ID');
        $t->same('saved',$save_query['updated']??null,'HTTP '.$operation.' shows saved status');
        $save_fixture['save-new01']=$schema_config::mappings([$save_new])['save-new01'];
    }
    wp_cache_delete($schema_repo::OPTION,'options');$t->same($save_fixture,$schema_repo::all(),'HTTP '.$operation.' preserves unrelated mappings');
    if ($operation!=='delete') {
        $_GET=$save_query;ob_start();$schema_admin::settings();$save_html=ob_get_clean();$_GET=$schema_get_before;
        $t->check(str_contains($save_html,'Schema mapping saved.')&&str_contains($save_html,'Edit schema mapping'),'Saved edit screen has success notice and fresh editor');
    }
}
$schema_org_id = home_url('/') . '#xseo-org-http1';
$schema_product_id = $schema_fixture_url . '#xseo-product-http';
$schema_trip_id = $schema_fixture_url . '#xseo-trip-http1';
$schema_nodes = schema_http_nodes($schema_fixture_url);
$t->same(4, count($schema_nodes), 'HTTP singular emits all matching schemas including repeated types');
$t->same('Xenios Test', $schema_nodes[$schema_org_id]['name'] ?? null, 'HTTP global Organization identity');
$t->same('Structured fixture', $schema_nodes[$schema_product_id]['name'] ?? null, 'HTTP Product maps current post title');
$t->same('Schema excerpt', $schema_nodes[$schema_product_id]['description'] ?? null, 'HTTP Product maps SEO description');
$t->same('59.50', $schema_nodes[$schema_product_id]['offers']['price'] ?? null, 'HTTP nested Offer price');
$t->same('https://schema.org/InStock',$schema_nodes[$schema_product_id]['offers']['availability']??null,'HTTP legacy availability normalized to canonical Schema.org URI');
$t->same(wp_get_attachment_image_url($default,'full'),$schema_nodes[$schema_org_id]['logo']??null,'HTTP static logo attachment ID resolves to current image URL');
$t->same([wp_get_attachment_image_url($featured,'full'),wp_get_attachment_image_url($default,'full')],$schema_nodes[$schema_product_id]['image']??null,'HTTP static image list resolves media IDs');
$t->same(['@id'=>$schema_org_id], $schema_nodes[$schema_product_id]['offers']['seller'] ?? null, 'HTTP nested reference points to global Organization');
$t->same(['@id'=>$schema_org_id], $schema_nodes[$schema_trip_id]['provider'] ?? null, 'HTTP TouristTrip references global Organization');
$t->same(2, count(array_filter($schema_nodes, fn($node)=>$node['@type']==='TouristTrip')), 'HTTP two independent TouristTrip instances');
$t->check(!metadata_exists('post',$schema_fixture_id,$schema_repo::META), 'Inherited schemas require no per-post metadata');
// Preview uses a separate authenticated read-only AJAX endpoint and current unsaved editor data.
$t->same('edit',$schema_edit_state['preview']['operation']??null,'Edit screen exposes preview operation');
$t->same('add',$schema_new_state['preview']['operation']??null,'Add screen exposes preview operation');
function xseo_preview_request(array $session,array $fields): array {
    $response=wp_remote_post(admin_url('admin-ajax.php'),['headers'=>['Cookie'=>$session['cookie']??''],
        'body'=>array_merge(['action'=>'xseo_schema_preview','nonce'=>$session['preview']??''],$fields),'redirection'=>0,'timeout'=>25]);
    if(is_wp_error($response)){throw new RuntimeException($response->get_error_message());}
    return ['code'=>wp_remote_retrieve_response_code($response),'body'=>json_decode(wp_remote_retrieve_body($response),true)];
}
function xseo_preview_storage(): array {
    global $wpdb;
    $opt=$wpdb->esc_like('xseo_').'%';$meta=$wpdb->esc_like('_xseo_').'%';
    return [
        $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s ORDER BY option_id",$opt,'%xseo%'),ARRAY_A),
        $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY meta_id",$meta),ARRAY_A),
        $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->termmeta} WHERE meta_key LIKE %s ORDER BY meta_id",$meta),ARRAY_A),
    ];
}
$draft_preview_id=fixture(['post_title'=>'Private preview fixture','post_status'=>'draft']);
$preview_storage_before=xseo_preview_storage();
$preview_fields=['task'=>'generate','kind'=>'post','sample'=>(string)$schema_fixture_id,'type'=>'post','revision'=>$schema_repo::revision($schema_central),'operation'=>'edit','mapping'=>'product-http','payload'=>wp_json_encode([$schema_central['product-http']])];
$preview_response=xseo_preview_request($transfer_session,$preview_fields);
$t->same(200,$preview_response['code'],'Authenticated AJAX preview succeeds');
$t->same(true,$preview_response['body']['success']??null,'Preview returns JSON success');
$t->same($schema_product_id,$preview_response['body']['data']['selected']??null,'Preview selected mapping has real graph ID');
$t->same(array_values($schema_nodes),$preview_response['body']['data']['graph']['@graph']??null,'Saved mapping preview equals actual HTTP frontend graph');
$unsaved_preview=$schema_central['product-http'];$unsaved_preview['fields']['name']=$schema_static('Unsaved product name');$unsaved_preview['fields']['offers']['children']['availability']=$schema_static('Bad value');
$preview_changed=xseo_preview_request($transfer_session,array_merge($preview_fields,['payload'=>wp_json_encode([$unsaved_preview])]));
$preview_changed_nodes=array_column($preview_changed['body']['data']['graph']['@graph']??[],null,'@id');
$t->same('Unsaved product name',$preview_changed_nodes[$schema_product_id]['name']??null,'Unsaved field changes included in AJAX preview');
$t->check(!isset($preview_changed_nodes[$schema_product_id]['offers']['availability']),'Invalid optional property omitted in preview');
$t->check(str_contains(wp_json_encode($preview_changed['body']['data']['status']??[]),'offers.availability'),'Preview explains omitted nested mapping');
$t->same('Structured fixture',schema_http_nodes($schema_fixture_url)[$schema_product_id]['name']??null,'Unsaved preview does not change public graph');
$map_preview=xseo_preview_request($transfer_session,array_merge($preview_fields,['operation'=>'add','mapping'=>'map-http01','payload'=>wp_json_encode([$schema_map_adapter])]));
$t->same(200,$map_preview['code'],'Unsaved map adapter configuration accepted by authenticated preview');
$map_preview_nodes=array_column($map_preview['body']['data']['graph']['@graph']??[],null,'@id');
$map_preview_node=$map_preview_nodes[$schema_fixture_url.'#xseo-map-http01']??[];
$t->same('Map adapter fixture',$map_preview_node['name']??null,'Map adapter preview renders other valid fields without ACF values');
$t->check(!isset($map_preview_node['address']) && !isset($map_preview_node['geo']),'Missing ACF fields do not fabricate address or geo nodes');
$t->check(!isset(schema_http_nodes($schema_fixture_url)[$schema_fixture_url.'#xseo-map-http01']),'Unsaved adapter preview never changes public graph');

$preview_search=xseo_preview_request($transfer_session,['task'=>'search','kind'=>'post','type'=>'post','query'=>(string)$schema_fixture_id]);
$t->same([$schema_fixture_id],array_column($preview_search['body']['data']['samples']??[],'id'),'AJAX sample search supports exact public content ID');
$preview_search=xseo_preview_request($transfer_session,['task'=>'search','kind'=>'post','type'=>'post','query'=>(string)$protected]);
$t->same([],$preview_search['body']['data']['samples']??null,'Protected content excluded from sample search');
$preview_search=xseo_preview_request($transfer_session,['task'=>'search','kind'=>'term','type'=>'category','query'=>(string)$category_id]);
$t->same([$category_id],array_column($preview_search['body']['data']['samples']??[],'id'),'AJAX term sample search supports exact ID');
foreach([$draft_preview_id,$protected] as $rejected_sample){
    $response=xseo_preview_request($transfer_session,array_merge($preview_fields,['sample'=>(string)$rejected_sample]));
    $t->same(400,$response['code'],'Preview rejects unpublished/protected sample '.$rejected_sample);
}
$t->same(400,xseo_preview_request($transfer_session,array_merge($preview_fields,['type'=>'page']))['code'],'Preview generation rejects post sample outside selected type');
$t->same(400,xseo_preview_request($transfer_session,array_merge($preview_fields,['kind'=>'term','sample'=>(string)$category_id,'type'=>'post_tag']))['code'],'Preview generation rejects term outside selected taxonomy');
$preview_term=xseo_preview_request($transfer_session,array_merge($preview_fields,['kind'=>'term','sample'=>(string)$category_id,'type'=>'category']));
$t->same(array_values(schema_http_nodes($category_url)),$preview_term['body']['data']['graph']['@graph']??null,'Term preview uses actual frontend graph and scope');
$t->same(null,$preview_term['body']['data']['selected']??null,'Post-type mapping is inapplicable to term sample');
$preview_index=xseo_preview_request($transfer_session,array_merge($preview_fields,['kind'=>'index','sample'=>'','type'=>'']));
$t->same(array_values(schema_http_nodes($posts_page_url)),$preview_index['body']['data']['graph']['@graph']??null,'Assigned posts page preview uses index graph');
$preview_home=xseo_preview_request($transfer_session,array_merge($preview_fields,['kind'=>'homepage','sample'=>'','type'=>'']));
$t->same(array_values(schema_http_nodes(home_url('/'))),$preview_home['body']['data']['graph']['@graph']??null,'Static homepage preview uses homepage graph');
$t->same(403,xseo_preview_request($transfer_session,array_merge($preview_fields,['nonce'=>'invalid']))['code'],'Invalid preview nonce rejected');
$t->same(403,xseo_preview_request($transfer_subscriber,$preview_fields)['code'],'Subscriber denied preview even with nonce');
$t->same(400,xseo_preview_request([],$preview_fields)['code'],'Anonymous preview action unavailable');
$t->same(400,xseo_preview_request($transfer_session,array_merge($preview_fields,['revision'=>'stale']))['code'],'Stale preview configuration rejected');
$t->same(400,xseo_preview_request($transfer_session,array_merge($preview_fields,['payload'=>'not JSON']))['code'],'Malformed preview JSON rejected');
$t->same($preview_storage_before,xseo_preview_storage(),'Preview search, generation and errors leave all Xenios options and metadata byte-for-byte unchanged');
$schema_repo::saveLocal(get_post($schema_fixture_id),['product-http'=>['action'=>'disable']]);
$preview_local_before=xseo_preview_storage();
$preview_disabled=xseo_preview_request($transfer_session,$preview_fields);
$t->same(null,$preview_disabled['body']['data']['selected']??null,'AJAX preview respects saved local disable');
$t->same(array_values(schema_http_nodes($schema_fixture_url)),$preview_disabled['body']['data']['graph']['@graph']??null,'Local override preview equals actual frontend');
$t->same($preview_local_before,xseo_preview_storage(),'Preview leaves local override storage intact');
$schema_repo::saveLocal(get_post($schema_fixture_id),[]);
$invalid_enum_mappings=$schema_central;$invalid_enum_mappings['product-http']['fields']['offers']['children']['availability']=$schema_static('https://example.test/NotAvailability');
$schema_repo::save($schema_config::mappings($invalid_enum_mappings));
$invalid_enum_nodes=schema_http_nodes($schema_fixture_url);
$t->check(isset($invalid_enum_nodes[$schema_product_id]['offers']['price']) && !isset($invalid_enum_nodes[$schema_product_id]['offers']['availability']),'HTTP invalid optional enum omitted without suppressing Product or Offer');
$rating_mappings=$schema_central;
$rating_mappings['product-http']['fields']['aggregateRating']=['mode'=>'object','children'=>['ratingValue'=>$schema_static('4.8'),'reviewCount'=>$schema_static('125')]];
$schema_repo::save($schema_config::mappings($rating_mappings));
$rating_nodes=schema_http_nodes($schema_fixture_url);
$t->same(['@type'=>'AggregateRating','ratingValue'=>4.8,'reviewCount'=>125],$rating_nodes[$schema_product_id]['aggregateRating']??null,'HTTP Product emits typed nested AggregateRating');
$t->same('59.50',$rating_nodes[$schema_product_id]['offers']['price']??null,'HTTP rating preserves Offer');
$rating_mappings['product-http']['fields']['aggregateRating']['children']['reviewCount']=$schema_static('2.5');
$schema_repo::save($schema_config::mappings($rating_mappings));
$rating_nodes=schema_http_nodes($schema_fixture_url);
$t->check(isset($rating_nodes[$schema_product_id]['offers']) && !isset($rating_nodes[$schema_product_id]['aggregateRating']),'HTTP invalid fractional count omits only rating');
$rating_mappings['product-http']['fields']['aggregateRating']['children']['reviewCount']=$schema_static('125');
unset($rating_mappings['product-http']['fields']['offers']);
$schema_repo::save($schema_config::mappings($rating_mappings));
$rating_nodes=schema_http_nodes($schema_fixture_url);
$t->check(isset($rating_nodes[$schema_product_id]['aggregateRating']) && !isset($rating_nodes[$schema_product_id]['offers']),'HTTP Product can render with rating and no Offer');
// Expanded schema families: test persisted config through a real HTTP render.
$schema_object = fn($fields) => ['mode'=>'object','children'=>$fields];
$schema_items = fn($rows) => ['mode'=>'items','items'=>$rows];
$schema_ref = fn($id) => ['mode'=>'reference','reference'=>$id];
$business_address = $schema_object(['streetAddress'=>$schema_static('10 Main Street'),'addressLocality'=>$schema_static('Kalambaka'),'addressCountry'=>$schema_static('GR')]);
$business_hours = $schema_items([['dayOfWeek'=>$schema_static(['Monday','Tuesday']),'opens'=>$schema_static('18:00'),'closes'=>$schema_static('01:30')]]);
$restaurant_http = $schema_mapping('restaurant-http','restaurant',['name'=>$schema_static('Restaurant fixture'),'address'=>$business_address,'image'=>$schema_static([(string)$featured]),'openingHoursSpecification'=>$business_hours,'menu'=>$schema_static('https://example.test/menu'),'servesCuisine'=>$schema_static(['Greek','Mediterranean'])]);
$article_http = $schema_mapping('article-http1','article',['headline'=>$schema_source('post_field','post_title'),'datePublished'=>$schema_source('post_field','post_date'),'dateModified'=>$schema_source('post_field','post_modified'),'image'=>$schema_static([(string)$featured]),'author'=>$schema_items([['name'=>$schema_static('Writer'),'@type'=>$schema_static('Person')],['name'=>$schema_static('Agency'),'@type'=>$schema_static('Organization')]]),'publisher'=>$schema_ref('restaurant-http')],'post_type','post');
$breadcrumbs_http = $schema_mapping('crumb-http01','breadcrumb_list',['itemListElement'=>$schema_items([['name'=>$schema_static('Home'),'item'=>$schema_source('site_option','home')],['name'=>$schema_source('post_field','post_title')]])],'post_type','post');
$review_http = $schema_mapping('review-http1','review',['itemReviewed'=>$schema_ref('restaurant-http'),'author'=>$schema_object(['name'=>$schema_static('Reviewer')]),'reviewRating'=>$schema_object(['ratingValue'=>$schema_static('4.5')]),'datePublished'=>$schema_static('2026-11-01')],'post_type','post');
$service_http = $schema_mapping('service-http','service',['name'=>$schema_static('Dinner service'),'provider'=>$schema_ref('restaurant-http'),'areaServed'=>$schema_static(['Kalambaka','Trikala'])]);
$family_config = $schema_config::mappings([$restaurant_http,$article_http,$breadcrumbs_http,$review_http,$service_http]);
$schema_repo::save($family_config);
$t->same($family_config,$schema_repo::all(),'New schema families persist without a new storage mechanism');
$family_nodes = array_column(schema_http_nodes($schema_fixture_url),null,'@type');
$t->same('Restaurant fixture',$family_nodes['Restaurant']['name']??null,'HTTP Restaurant subtype');
$t->same('PostalAddress',$family_nodes['Restaurant']['address']['@type']??null,'HTTP LocalBusiness inherited address');
$t->same(['https://schema.org/Monday','https://schema.org/Tuesday'],$family_nodes['Restaurant']['openingHoursSpecification'][0]['dayOfWeek']??null,'HTTP multi-day opening hours');
$t->same('01:30:00',$family_nodes['Restaurant']['openingHoursSpecification'][0]['closes']??null,'HTTP overnight opening hours');
$t->same(wp_get_attachment_image_url($featured,'full'),$family_nodes['Restaurant']['image'][0]??null,'HTTP restaurant attachment ID resolves to image URL');
$t->same(['Person','Organization'],array_column($family_nodes['Article']['author']??[],'@type'),'HTTP mixed Article authors');
$t->same(get_post_time(DATE_W3C,false,get_post($schema_fixture_id)),$family_nodes['Article']['datePublished']??null,'HTTP published timestamp preserves WordPress timezone');
$t->same(get_post_modified_time(DATE_W3C,false,get_post($schema_fixture_id)),$family_nodes['Article']['dateModified']??null,'HTTP modified timestamp preserves WordPress timezone');
$t->same(['@id'=>home_url('/').'#xseo-restaurant-http'],$family_nodes['Article']['publisher']??null,'HTTP Article publisher references Organization subtype');
$t->same([1,2],array_column($family_nodes['BreadcrumbList']['itemListElement']??[],'position'),'HTTP breadcrumbs have ordered positions');
$t->same(home_url('/'),$family_nodes['BreadcrumbList']['itemListElement'][0]['item']??null,'HTTP breadcrumb homepage URL');
$t->check(isset($family_nodes['BreadcrumbList']['itemListElement'][1])&&!isset($family_nodes['BreadcrumbList']['itemListElement'][1]['item']),'HTTP last breadcrumb can omit URL');
$t->same(4.5,$family_nodes['Review']['reviewRating']['ratingValue']??null,'HTTP standalone Review rating');
$t->same(['@id'=>home_url('/').'#xseo-restaurant-http'],$family_nodes['Review']['itemReviewed']??null,'HTTP reviewed item reference');
$t->same(['@id'=>home_url('/').'#xseo-restaurant-http'],$family_nodes['Service']['provider']??null,'HTTP service provider reference');
$family_config['restaurant-http']['fields']['address']=$schema_object([]);
$schema_repo::save($family_config);
$family_nodes = array_column(schema_http_nodes($schema_fixture_url),null,'@type');
$t->check(!isset($family_nodes['Restaurant'])&&!isset($family_nodes['Review']),'HTTP incomplete business and dependent Review suppressed');
$t->check(isset($family_nodes['Article'])&&!isset($family_nodes['Article']['publisher']),'HTTP invalid optional publisher reference omitted');

// Product brand and Offer seller can point at the same valid TravelAgency.
$brand_agency=$schema_mapping('brand-agency1','travel_agency',['name'=>$schema_static('Visit Meteora'),'address'=>$business_address]);
$brand_product=$schema_product;
$brand_product['fields']['brand']=$schema_ref('brand-agency1');
$brand_product['fields']['offers']['children']['seller']=$schema_ref('brand-agency1');
$brand_config=$schema_config::mappings([$brand_product,$brand_agency]);
$schema_repo::save($brand_config);
$brand_nodes=array_column(schema_http_nodes($schema_fixture_url),null,'@type');
$brand_reference=['@id'=>home_url('/').'#xseo-brand-agency1'];
$t->same($brand_reference,$brand_nodes['Product']['brand']??null,'HTTP Product brand references TravelAgency');
$t->same($brand_reference,$brand_nodes['Product']['offers']['seller']??null,'HTTP brand and seller share TravelAgency ID');
$t->same($brand_reference['@id'],$brand_nodes['TravelAgency']['@id']??null,'HTTP referenced TravelAgency remains independent');
$brand_config['brand-agency1']['enabled']=false;
$schema_repo::save($brand_config);
$brand_nodes=array_column(schema_http_nodes($schema_fixture_url),null,'@type');
$t->check(isset($brand_nodes['Product'])&&!isset($brand_nodes['Product']['brand'])&&!isset($brand_nodes['TravelAgency']),'HTTP disabled brand does not leave dangling reference');

// Additional schema families through real WordPress HTTP rendering.
$new_event=$schema_mapping('new-event01','event',['name'=>$schema_static('Festival'),'startDate'=>$schema_static('2027-05-01T18:00:00+03:00'),'location'=>$schema_object(['name'=>$schema_static('Venue'),'address'=>$business_address]),'offers'=>$schema_object(['price'=>$schema_static(0),'priceCurrency'=>$schema_static('EUR'),'availability'=>$schema_static('InStock')])]);
$new_video=$schema_mapping('new-video01','video_object',['name'=>$schema_static('Film'),'thumbnailUrl'=>$schema_static([(string)$featured]),'uploadDate'=>$schema_static('2026-11-30T10:00:00+02:00'),'hasPart'=>$schema_object(['name'=>$schema_static('Intro'),'startOffset'=>$schema_static(0),'url'=>$schema_static('https://example.test/watch?t=0')])]);
$new_rental=$schema_mapping('new-rental1','vacation_rental',['name'=>$schema_static('Villa'),'identifier'=>$schema_static('villa-1'),'image'=>$schema_static([(string)$featured]),'geo'=>$schema_object(['latitude'=>$schema_static(39.70001),'longitude'=>$schema_static(21.60001)]),'containsPlace'=>$schema_object(['occupancy'=>$schema_object(['value'=>$schema_static(5)]),'amenityFeature'=>$schema_object(['name'=>$schema_static('pool'),'value'=>$schema_static(false)])])]);
$new_destination=$schema_mapping('new-dest001','tourist_destination',['name'=>$schema_static('Meteora'),'includesAttraction'=>$schema_ref('new-attr001')]);
$new_attraction=$schema_mapping('new-attr001','tourist_attraction',['name'=>$schema_static('Monastery')]);
$new_profile=$schema_mapping('new-profile1','profile_page',['mainEntity'=>$schema_ref('org-http1'),'dateCreated'=>$schema_static('2026-01-01')]);
$new_config=$schema_config::mappings([$schema_org,$new_event,$new_video,$new_rental,$new_destination,$new_attraction,$new_profile]);$schema_repo::save($new_config);
$new_nodes=array_column(schema_http_nodes($schema_fixture_url),null,'@type');
foreach (['Event','VideoObject','VacationRental','TouristDestination','ProfilePage'] as $new_type) {$t->check(isset($new_nodes[$new_type]),'HTTP emits '.$new_type);}
$t->same('0.00',$new_nodes['Event']['offers']['price']??null,'HTTP event free ticket price');
$t->same(wp_get_attachment_image_url($featured,'full'),$new_nodes['VideoObject']['thumbnailUrl'][0]??null,'HTTP video native image source');
$t->same(0,$new_nodes['VideoObject']['hasPart']['startOffset']??null,'HTTP clip start zero');
$t->same(false,$new_nodes['VacationRental']['containsPlace']['amenityFeature']['value']??null,'HTTP rental false amenity retained');
$t->same(5,$new_nodes['VacationRental']['containsPlace']['occupancy']['value']??null,'HTTP rental occupancy');
$t->same(['@id'=>$new_nodes['TouristAttraction']['@id']??'missing'],$new_nodes['TouristDestination']['includesAttraction']??null,'HTTP destination explicit attraction reference');
$t->same(['@id'=>$new_nodes['Organization']['@id']??'missing'],$new_nodes['ProfilePage']['mainEntity']??null,'HTTP profile explicit organization reference');
$schema_repo::save($schema_central);
// Native metabox uses the same data-driven editor for Classic and Gutenberg.
ob_start(); $schema_admin::postEditor(get_post($schema_fixture_id)); $schema_ui = ob_get_clean();
$t->check(strpos($schema_ui,'xseo-schema-state')!==false && strpos($schema_ui,'xseo_schema_nonce')!==false && strpos($schema_ui,'product-http')!==false, 'Post schema editor contains inherited mapping and nonce');
$_POST=wp_slash(['xseo_meta_nonce'=>wp_create_nonce('xseo_meta_save'),'xseo_title'=>'Combined native form title','xseo_description'=>'Combined native form description','xseo_schema_nonce'=>wp_create_nonce('xseo_schema_post_'.$schema_fixture_id),'xseo_schema_payload'=>wp_json_encode(['product-http'=>['action'=>'disable']])]);
Admin::save_metabox($schema_fixture_id,get_post($schema_fixture_id));
$schema_admin::savePost($schema_fixture_id,get_post($schema_fixture_id));
$_POST=[];
$t->same('Combined native form title',get_post_meta($schema_fixture_id,Meta::KEY_TITLE,true),'Unified form saves SEO title');
$t->same(['product-http'=>['action'=>'disable']],$schema_repo::local(get_post($schema_fixture_id)),'Same form saves hidden schema tab override');
delete_post_meta($schema_fixture_id,Meta::KEY_TITLE);delete_post_meta($schema_fixture_id,Meta::KEY_DESCRIPTION);$schema_repo::saveLocal(get_post($schema_fixture_id),[]);

$schema_replace = $schema_trip; $schema_replace['fields']['name']=$schema_static('Custom local trip');
$schema_local = ['product-http'=>['action'=>'disable'],'trip-http1'=>['action'=>'replace','mapping'=>$schema_replace], 'local-http1'=>['action'=>'add','mapping'=>$schema_mapping('local-http1','person',['name'=>$schema_static('Local guide')])]];
$_POST = wp_slash(['xseo_schema_nonce'=>wp_create_nonce('xseo_schema_post_'.$schema_fixture_id), 'xseo_schema_payload'=>wp_json_encode($schema_local)]);
$schema_admin::savePost($schema_fixture_id,get_post($schema_fixture_id));
$_POST = [];
$t->same($schema_config::overrides($schema_local,$schema_central), $schema_repo::local(get_post($schema_fixture_id)), 'Authorized post override save');
$schema_nodes=schema_http_nodes($schema_fixture_url);
$t->check(!isset($schema_nodes[$schema_product_id]), 'HTTP local disable suppresses inherited Product');
$t->same('Custom local trip',$schema_nodes[$schema_trip_id]['name']??null,'HTTP local replacement');
$t->same('Local guide',$schema_nodes[$schema_fixture_url.'#xseo-local-http1']['name']??null,'HTTP independent local schema');
$t->check(count(schema_http_nodes(get_permalink($fixture_id)))===4,'Local overrides do not affect other posts');
$schema_before=$schema_repo::local(get_post($schema_fixture_id));
$_POST=['xseo_schema_nonce'=>'invalid','xseo_schema_payload'=>'{}'];
$schema_admin::savePost($schema_fixture_id,get_post($schema_fixture_id));
$t->same($schema_before,$schema_repo::local(get_post($schema_fixture_id)),'Invalid schema nonce rejected');
wp_set_current_user($subscriber);
$_POST=['xseo_schema_nonce'=>wp_create_nonce('xseo_schema_post_'.$schema_fixture_id),'xseo_schema_payload'=>'{}'];
$schema_admin::savePost($schema_fixture_id,get_post($schema_fixture_id));
$t->same($schema_before,$schema_repo::local(get_post($schema_fixture_id)),'Unauthorized schema override rejected');
wp_set_current_user($admin->ID);
$_POST=['xseo_schema_nonce'=>wp_create_nonce('xseo_schema_post_'.$schema_fixture_id),'xseo_schema_payload'=>'{}'];
$schema_admin::savePost($schema_fixture_id,get_post($schema_fixture_id));$_POST=[];
$t->check(!metadata_exists('post',$schema_fixture_id,$schema_repo::META),'Clearing all overrides removes metadata row');
$t->same(4,count(schema_http_nodes($schema_fixture_url)),'HTTP clearing restores inherited schemas');
$schema_nodes=schema_http_nodes($category_url);
$t->same(2,count($schema_nodes),'HTTP taxonomy scope selects term plus global only');
$t->same('SEO category',$schema_nodes[$category_url.'#xseo-term-http1']['name']??null,'HTTP term source resolves term, not loop post');
ob_start();$schema_admin::termEditor(get_term($category_id,'category'));$schema_term_ui=ob_get_clean();
$t->check(strpos($schema_term_ui,'term-http1')!==false && strpos($schema_term_ui,'xseo_schema_nonce')!==false,'Native term schema editor contains applicable mappings');
$_POST=wp_slash(['xseo_schema_nonce'=>wp_create_nonce('xseo_schema_term_'.$category_id),'xseo_schema_payload'=>wp_json_encode(['term-http1'=>['action'=>'disable']])]);
$schema_admin::saveTerm($category_id,0,'category');$_POST=[];
$t->same(['term-http1'=>['action'=>'disable']],$schema_repo::local(get_term($category_id,'category')),'Term override stored in termmeta');
$t->same([$schema_org_id],array_keys(schema_http_nodes($category_url)),'HTTP term override suppresses term schema only');
$schema_nodes=schema_http_nodes($posts_page_url);
$t->same(2,count($schema_nodes),'HTTP assigned posts index selects index mapping and global');
$t->check(isset($schema_nodes[$posts_page_url.'#xseo-index-http1']),'Posts index identity uses assigned page URL');
$schema_nodes=schema_http_nodes(home_url('/'));
$t->check(isset($schema_nodes[home_url('/').'#xseo-home-http1']),'Static homepage mapping emitted');
update_option('show_on_front','posts');
$schema_nodes=schema_http_nodes(home_url('/'));
$t->same(3,count($schema_nodes),'Latest-posts homepage selects homepage, index and global mappings');
update_option('show_on_front','page');
$t->same([],schema_http_nodes(get_permalink($protected)),'Password-protected content suppresses even global schema');
// Keep an authored override for uninstall verification; central option is removed, local values survive.
$schema_repo::saveLocal(get_post($schema_fixture_id),['product-http'=>['action'=>'disable']]);

// Real WordPress migration: inactive-source data, nonces, read-only scan, preservation.
wp_set_current_user($admin->ID);
$yoast_fixture=fixture(['post_title'=>'Yoast import fixture']);
$rank_fixture=fixture(['post_title'=>'Rank import fixture']);
$yoast_term=term_fixture('Yoast import category','category');
$rank_term=term_fixture('Rank import category','category');
$unrelated_fixture=fixture(['post_title'=>'Unrelated metadata fixture','post_name'=>'keep-existing-slug']);
$unrelated_term=term_fixture('Unrelated metadata category','category');
$old_slug=get_post_field('post_name',$unrelated_fixture);
$old_rank_permalink=get_permalink($rank_fixture);
$old_thumbnail=get_option(Meta::OPTION_THUMBNAIL);
update_option('wpseo_titles',['separator'=>'sc-dash']);
update_option('wpseo_taxonomy_meta',['category'=>[$yoast_term=>['wpseo_title'=>'%%term_title%%','wpseo_desc'=>'Imported term description','wpseo_noindex'=>'noindex'],$unrelated_term=>['wpseo_opengraph-image'=>'https://example.test/ignored.png']]]);
update_option('rank-math-options-titles',['title_separator'=>'-','open_graph_image_id'=>999]);
update_option('wpseo_social',['og_default_image_id'=>999]);
update_post_meta($yoast_fixture,'_yoast_wpseo_title','%%title%% %%sep%% %%sitename%%');
update_post_meta($yoast_fixture,'_yoast_wpseo_metadesc','Source description');
update_post_meta($yoast_fixture,'_yoast_wpseo_meta-robots-noindex','1');
update_post_meta($yoast_fixture,Meta::KEY_DESCRIPTION,'Keep my description');
update_post_meta($rank_fixture,'rank_math_title','%title% %sep% %sitename%');
update_post_meta($rank_fixture,'rank_math_canonical_url',home_url('/rank-canonical/'));
update_term_meta($rank_term,'rank_math_description','Rank term description');
update_term_meta($rank_term,'rank_math_robots',['noindex','nofollow']);
update_post_meta($rank_fixture,'rank_math_schema_Article',['name'=>'Ignore schema']);
update_post_meta($rank_fixture,'rank_math_facebook_title','Ignore social');
update_post_meta($unrelated_fixture,'rank_math_schema_Article',['name'=>'Ignore schema']);
update_post_meta($unrelated_fixture,'rank_math_facebook_image','https://example.test/ignored.png');
update_post_meta($unrelated_fixture,'_yoast_wpseo_opengraph-title','Ignore social');
update_term_meta($unrelated_term,'rank_math_facebook_image','https://example.test/ignored.png');
$migration_session=xseo_transfer_session((int)$admin->ID,['xseo_migrate']);
$migration_subscriber=xseo_transfer_session((int)$subscriber,['xseo_migrate']);
$migration_request=static function(array $session,array $fields):array {
    $response=wp_remote_post(admin_url('admin-ajax.php'),['headers'=>['Cookie'=>$session['cookie']],
        'body'=>array_merge(['action'=>'xseo_migrate','nonce'=>$session['nonces']['xseo_migrate'],'source'=>'yoast','mode'=>'scan','kind'=>'post','cursor'=>'0'],$fields),'timeout'=>25,'redirection'=>0]);
    if(is_wp_error($response))throw new RuntimeException($response->get_error_message());
    return ['code'=>wp_remote_retrieve_response_code($response),'body'=>json_decode(wp_remote_retrieve_body($response),true)];
};
$transfer_page=$menu_get('admin.php?page=xenios-seo-transfer',$migration_session);
$t->same(200,wp_remote_retrieve_response_code($transfer_page),'Dedicated Import / Export submenu accessible');
$check_tab_card(wp_remote_retrieve_body($transfer_page),'SEO metadata transfer');
$t->check(str_contains(wp_remote_retrieve_body($transfer_page),'xseo-migration') && !str_contains(wp_remote_retrieve_body($transfer_page),'xseo_export_schemas'),'Metadata transfer tab renders only metadata tools');
$schema_tab=$menu_get('admin.php?page=xenios-seo-transfer&tab=schema',$migration_session);
$check_tab_card(wp_remote_retrieve_body($schema_tab),'Schema transfer',1);
$t->check(wp_remote_retrieve_response_code($schema_tab)===200&&str_contains(wp_remote_retrieve_body($schema_tab),'xseo_export_schemas')&&!str_contains(wp_remote_retrieve_body($schema_tab),'id="xseo-migration"'),'Schema transfer tab renders only schema tools');
$schema_complete=$menu_get('admin.php?page=xenios-seo-transfer&tab=schema&updated=imported&added=2&skipped=1&reset=0',$migration_session);
$t->check(str_contains(wp_remote_retrieve_body($schema_complete),'xseo-result-card is-success')&&str_contains(wp_remote_retrieve_body($schema_complete),'Schema import completed'),'Schema completion summary visible on its tab');
$fields=['cursor'=>(string)($yoast_fixture-1)];
$storage_before=xseo_preview_storage();
$scan=$migration_request($migration_session,$fields);
$t->same(200,$scan['code'],'Authorized migration scan succeeds');
$t->check(!empty($scan['body']['success']) && ($scan['body']['data']['counts']['ready']??0)>=2 && ($scan['body']['data']['counts']['conflict']??0)>=1,'Dry run reports ready and conflicting fields');
$t->same($storage_before,xseo_preview_storage(),'Migration dry run does not write Xenios storage');
$t->same(403,$migration_request($migration_subscriber,$fields)['code'],'Subscriber cannot migrate metadata');
$t->same(403,$migration_request($migration_session,array_merge($fields,['nonce'=>'bad']))['code'],'Migration requires valid nonce');
$t->same(400,$migration_request($migration_session,['kind'=>'site','mode'=>'apply'])['code'],'Removed site import endpoint rejected');
$t->same(0,$scan['body']['data']['counts']['review']??null,'Yoast ignores unrelated source metadata');
$apply=$migration_request($migration_session,array_merge($fields,['mode'=>'apply']));
$t->check($apply['code']===200 && ($apply['body']['data']['counts']['imported']??0)>=2,'Yoast HTTP batch imports missing fields');
wp_cache_delete($yoast_fixture,'post_meta');
$t->same('Yoast import fixture - Xenios Test',get_post_meta($yoast_fixture,Meta::KEY_TITLE,true),'Yoast variables resolve to plain title');
$t->same('Keep my description',get_post_meta($yoast_fixture,Meta::KEY_DESCRIPTION,true),'Existing Xenios metadata is not overwritten');
$t->same('Source description',get_post_meta($yoast_fixture,'_yoast_wpseo_metadesc',true),'Source metadata preserved');
$t->check(Meta::sanitize_noindex(get_post_meta($yoast_fixture,Meta::KEY_NOINDEX,true)),'Yoast noindex imported');
$repeat=$migration_request($migration_session,array_merge($fields,['mode'=>'apply']));
$t->same(0,$repeat['body']['data']['counts']['imported']??null,'Repeat batch adds no duplicate rows');
foreach ([['yoast','term',$yoast_term],['rankmath','post',$rank_fixture],['rankmath','term',$rank_term]] as [$provider,$kind,$id]) {
    $response=$migration_request($migration_session,['source'=>$provider,'mode'=>'apply','kind'=>$kind,'cursor'=>(string)($id-1)]);
    $t->check($response['code']===200 && ($response['body']['data']['counts']['imported']??0)>0,"$provider $kind HTTP import succeeds");
    $t->same(0,$response['body']['data']['counts']['review']??null,"$provider $kind ignores unrelated source data");
    wp_cache_delete($id,$kind.'_meta');
}
$t->same('Yoast import category',get_term_meta($yoast_term,Meta::KEY_TITLE,true),'Yoast taxonomy option imported');
$t->same('Rank import fixture - Xenios Test',get_post_meta($rank_fixture,Meta::KEY_TITLE,true),'Rank Math post variables imported');
$t->same(home_url('/rank-canonical/'),get_post_meta($rank_fixture,Meta::KEY_CANONICAL,true),'Rank Math canonical imported');
$t->same('Rank term description',get_term_meta($rank_term,Meta::KEY_DESCRIPTION,true),'Rank Math term metadata imported');
$t->check(Meta::sanitize_noindex(get_term_meta($rank_term,Meta::KEY_NOINDEX,true)),'Rank Math term noindex imported');
$t->same($old_slug,get_post_field('post_name',$unrelated_fixture),'Native slug preserved');
$t->same($old_rank_permalink,get_permalink($rank_fixture),'Native permalink preserved even with custom canonical');
$t->same($old_thumbnail,get_option(Meta::OPTION_THUMBNAIL),'Global fallback image unchanged');
foreach ([['post',$unrelated_fixture],['term',$unrelated_term]] as [$kind,$id]) {
    wp_cache_delete($id,$kind.'_meta');
    foreach ([Meta::KEY_TITLE,Meta::KEY_DESCRIPTION,Meta::KEY_CANONICAL,Meta::KEY_NOINDEX] as $key) $t->check(!metadata_exists($kind,$id,$key),'Unrelated-only '.$kind.' receives no '.$key);
}
$t->same(['name'=>'Ignore schema'],get_post_meta($rank_fixture,'rank_math_schema_Article',true),'Source schema remains unchanged');

// Real WordPress crawl settings: feed endpoint versus discovery, virtual robots and live REST.
$crawl_option=\XeniosSEO\Crawl::OPTION;
$t->same([],get_option($crawl_option),'Crawl controls default to off');
$t->check(!array_key_exists($crawl_option,wp_load_alloptions()),'Crawl option not autoloaded');
$old_public=get_option('blog_public');update_option('blog_public','1');
update_option($crawl_option,['shortlink'=>true,'rest_discovery'=>true,'feed_global'=>true,'feed_atom_rdf'=>true,'robots_rest'=>true,'robots_search'=>true,'bot_gpt'=>true]);
$crawl_head=http_head(get_permalink($rank_fixture));
$t->check(!str_contains($crawl_head,'rel="https://api.w.org/"') && !str_contains($crawl_head,'rel="shortlink"'),'Configured discovery links removed');
$feed_response=wp_remote_get(get_feed_link('rss2'),['timeout'=>25,'redirection'=>0]);
$t->same(404,wp_remote_retrieve_response_code($feed_response),'Disabled global feed returns HTTP 404');
$category_feed=wp_remote_get(get_category_feed_link($category_id,'rss2'),['timeout'=>25]);
$t->same(200,wp_remote_retrieve_response_code($category_feed),'Unselected category feed remains accessible');
$atom_feed=wp_remote_get(get_category_feed_link($category_id,'atom'),['timeout'=>25,'redirection'=>0]);
$t->same(404,wp_remote_retrieve_response_code($atom_feed),'Atom format disabled across feed contexts');
$rest_response=wp_remote_get(get_rest_url(null,'wp/v2/types'),['timeout'=>25]);
$t->same(200,wp_remote_retrieve_response_code($rest_response),'REST API remains available after discovery/crawl cleanup');
$robot_response=wp_remote_get(home_url('/robots.txt'),['timeout'=>25]);
$robot_body=wp_remote_retrieve_body($robot_response);
$t->check(wp_remote_retrieve_response_code($robot_response)===200 && str_contains($robot_body,'User-agent: GPTBot') && str_contains($robot_body,'rest_route=') && str_contains($robot_body,'?s='),'Virtual robots file contains configured agent and path rules');
update_option($crawl_option,[]);update_option('blog_public',$old_public);
foreach(['wpseo_titles','wpseo_taxonomy_meta','wpseo_social','rank-math-options-titles'] as $source_option)delete_option($source_option);

// Native sitemap extension: real provider queries, page counts, XML and admin routes.
use XeniosSEO\Sitemap;
use XeniosSEO\SitemapAdmin;
// Preserve the raw database option separately from HTTP response fixtures.
$sm_original_option=get_option(Sitemap::OPTION);$sm_old_reading=get_option('show_on_front');$sm_old_public=get_option('blog_public');
$t->check(is_array($sm_original_option),'Original sitemap settings option is an array');
$t->check(!array_key_exists(Sitemap::OPTION,wp_load_alloptions()),'Sitemap option is not autoloaded');
$t->same(Sitemap::defaults(),Sitemap::settings(),'Existing native provider visibility defaults retained');
update_option('blog_public','1');update_option('show_on_front','page');
wp_set_current_user($admin->ID);
$sm_category=term_fixture('Sitemap test filter','category');
$sm_other_category=term_fixture('Sitemap other filter','category');
$sm_ids=[];
foreach (['first','self','canonical','noindex','excluded','protected','draft','private','last'] as $name) {
    $args=['post_title'=>'Sitemap fixture '.$name,'post_category'=>[$sm_category]];
    if($name==='protected')$args['post_password']='secret';
    if(in_array($name,['draft','private'],true))$args['post_status']=$name;
    $sm_ids[$name]=fixture($args);
}
$sm_outside=fixture(['post_title'=>'Sitemap outside filter','post_category'=>[$sm_other_category]]);
update_post_meta($sm_ids['self'],Meta::KEY_CANONICAL,get_permalink($sm_ids['self']));
update_post_meta($sm_ids['canonical'],Meta::KEY_CANONICAL,home_url('/another-canonical/'));
update_post_meta($sm_ids['noindex'],Meta::KEY_NOINDEX,true);
update_post_meta($sm_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true);
$sm_settings=['enabled'=>true,'authors'=>false,'lastmod'=>true,'legacy_alias'=>true,'disabled_posts'=>['page'],'disabled_terms'=>['post_tag'],'filters'=>['post'=>['mode'=>'include','terms'=>[$sm_category]]]];
update_option(Sitemap::OPTION,$sm_settings,false);
$sm_posts=new WP_Sitemaps_Posts();$sm_terms=new WP_Sitemaps_Taxonomies();
$sm_limit=static fn($max,$object)=>2;
add_filter('wp_sitemaps_max_urls',$sm_limit,100,2);
$t->same(2,$sm_posts->get_max_num_pages('post'),'Native post page count includes only eligible filtered content');
$sm_p1=$sm_posts->get_url_list(1,'post');$sm_p2=$sm_posts->get_url_list(2,'post');
$sm_expected=array_map('get_permalink',[$sm_ids['first'],$sm_ids['self'],$sm_ids['last']]);
$t->same(array_slice($sm_expected,0,2),array_column($sm_p1,'loc'),'Native first page contains expected URLs including self-canonical');
$t->same(array_slice($sm_expected,2),array_column($sm_p2,'loc'),'Native second page contains remaining eligible URL');
$t->same([],$sm_posts->get_url_list(3,'post'),'Excluded content does not leave extra post sitemap pages');
$t->same(get_post_modified_time(DATE_W3C,true,$sm_ids['first']),$sm_p1[0]['lastmod']??null,'Sitemap uses actual modified GMT date');
$t->same([],$sm_posts->get_url_list(1,'page'),'Hidden page sitemap returns no entries');
// Metadata changes in the same request must invalidate the canonical list and core query caches.
update_post_meta($sm_ids['self'],Meta::KEY_CANONICAL,home_url('/changed-canonical/'));
$t->same(1,$sm_posts->get_max_num_pages('post'),'Changed canonical immediately reduces page count');
update_post_meta($sm_ids['self'],Meta::KEY_CANONICAL,get_permalink($sm_ids['self']));
$t->same(2,$sm_posts->get_max_num_pages('post'),'Restored self-canonical immediately restores page count');
// Same shared flag works via the normal editor, and can be restored independently of noindex.
$_POST=['xseo_meta_nonce'=>wp_create_nonce('xseo_meta_save'),'xseo_sitemap_exclude'=>'1'];
Admin::save_metabox($sm_ids['first'],get_post($sm_ids['first']));$_POST=[];
$t->check(Meta::sanitize_noindex(get_post_meta($sm_ids['first'],Meta::KEY_SITEMAP_EXCLUDE,true)),'Native post save stores explicit exclusion');
$t->check(!Meta::sanitize_noindex(get_post_meta($sm_ids['first'],Meta::KEY_NOINDEX,true)),'Explicit sitemap exclusion does not set noindex');
$t->same(1,$sm_posts->get_max_num_pages('post'),'Saved exclusion immediately reduces native page count');
$_POST=['xseo_meta_nonce'=>wp_create_nonce('xseo_meta_save'),'xseo_sitemap_exclude'=>'0'];
Admin::save_metabox($sm_ids['first'],get_post($sm_ids['first']));$_POST=[];
$t->check(!metadata_exists('post',$sm_ids['first'],Meta::KEY_SITEMAP_EXCLUDE),'Restoring native checkbox deletes sparse row');
$sm_normal=get_posts(['post_type'=>'post','post_status'=>'publish','post__in'=>[$sm_ids['excluded'],$sm_ids['noindex']],'fields'=>'ids','suppress_filters'=>false]);
$t->same(2,count($sm_normal),'Ordinary post query is not sitemap-filtered');
$sm_term_ids=[];
foreach (['first','self','canonical','noindex','excluded','last','empty'] as $name) {
    $sm_term_ids[$name]=term_fixture('Sitemap archive '.$name,'category');
    if($name!=='empty')wp_set_object_terms($sm_outside,[$sm_term_ids[$name]],'category',true);
}
update_term_meta($sm_term_ids['self'],Meta::KEY_CANONICAL,get_term_link($sm_term_ids['self'],'category'));
update_term_meta($sm_term_ids['canonical'],Meta::KEY_CANONICAL,home_url('/another-archive/'));
update_term_meta($sm_term_ids['noindex'],Meta::KEY_NOINDEX,true);
update_term_meta($sm_term_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true);
$sm_limit_terms=static function($args,$tax)use($sm_term_ids){if($tax==='category')$args['include']=array_values($sm_term_ids);return $args;};
add_filter('wp_sitemaps_taxonomies_query_args',$sm_limit_terms,50,2);
$t->same(2,$sm_terms->get_max_num_pages('category'),'Native term count excludes noindex, canonicalized, explicitly excluded and empty terms');
$sm_term_expected=array_map(fn($id)=>get_term_link($id,'category'),[$sm_term_ids['first'],$sm_term_ids['self'],$sm_term_ids['last']]);
$t->same(array_slice($sm_term_expected,0,2),array_column($sm_terms->get_url_list(1,'category'),'loc'),'Native first term page contains expected archives');
$t->same(array_slice($sm_term_expected,2),array_column($sm_terms->get_url_list(2,'category'),'loc'),'Native second term page contains remaining archive');
$t->same([],$sm_terms->get_url_list(3,'category'),'No spurious term page after exclusions');
$t->same([],$sm_terms->get_url_list(1,'post_tag'),'Hidden taxonomy sitemap has no entries');
$_POST=['xseo_term_nonce'=>wp_create_nonce('xseo_term_save_'.$sm_term_ids['first']),'xseo_sitemap_exclude'=>'1'];
Admin::save_term($sm_term_ids['first'],0,'category');$_POST=[];
$t->check(Meta::sanitize_noindex(get_term_meta($sm_term_ids['first'],Meta::KEY_SITEMAP_EXCLUDE,true)),'Native term save stores explicit exclusion');
$t->same(1,$sm_terms->get_max_num_pages('category'),'Term metadata edit immediately changes count');
$_POST=['xseo_term_nonce'=>wp_create_nonce('xseo_term_save_'.$sm_term_ids['first']),'xseo_sitemap_exclude'=>'0'];Admin::save_term($sm_term_ids['first'],0,'category');$_POST=[];
$t->check(!metadata_exists('term',$sm_term_ids['first'],Meta::KEY_SITEMAP_EXCLUDE),'Term restore deletes sparse row');
$t->same(2,$sm_terms->get_max_num_pages('category'),'Term restore immediately restores count');
remove_filter('wp_sitemaps_taxonomies_query_args',$sm_limit_terms,50);
remove_filter('wp_sitemaps_max_urls',$sm_limit,100);
// Include/exclude filtering changes sitemap queries only, not the underlying content.
$sm_settings['filters']['post']=['mode'=>'exclude','terms'=>[$sm_category]];update_option(Sitemap::OPTION,$sm_settings,false);
$sm_exclude_urls=array_column($sm_posts->get_url_list(1,'post'),'loc');
$t->check(in_array(get_permalink($sm_outside),$sm_exclude_urls,true)&&!in_array(get_permalink($sm_ids['first']),$sm_exclude_urls,true),'Native exclude-term mode retains outside content and removes selected category');
$sm_settings['filters']['post']=['mode'=>'include','terms'=>[$sm_category]];update_option(Sitemap::OPTION,$sm_settings,false);
$sm_session=xseo_transfer_session((int)$admin->ID,['xseo_save_sitemap','xseo_sitemap_content']);
$sm_subscriber=xseo_transfer_session((int)$subscriber,['xseo_save_sitemap','xseo_sitemap_content']);
$sm_page=$menu_get('admin.php?page=xenios-seo&tab=sitemaps',$sm_session);
$check_tab_card(wp_remote_retrieve_body($sm_page),'Sitemap settings',4);
$t->same(200,wp_remote_retrieve_response_code($sm_page),'Sitemaps admin page opens');
$t->check(str_contains(wp_remote_retrieve_body($sm_page),'xseo-sitemap-config')&&str_contains(wp_remote_retrieve_body($sm_page),'Individual exclusions'),'Sitemap controls and search selector rendered');
$sm_legacy_response=$menu_get('admin.php?page=xenios-seo-sitemaps',$sm_session);
$t->same(302,wp_remote_retrieve_response_code($sm_legacy_response),'Old sitemap bookmark redirects');
$t->check(str_contains((string)wp_remote_retrieve_header($sm_legacy_response,'location'),'tab=sitemaps'),'Old sitemap bookmark lands on Settings tab');
$t->check(wp_remote_retrieve_response_code($menu_get('admin.php?page=xenios-seo&tab=sitemaps',$sm_subscriber))>=400,'Subscriber cannot access sitemap settings');
$sm_ajax=static function(array $session,array $fields):array{
    $response=wp_remote_post(admin_url('admin-ajax.php'),['headers'=>['Cookie'=>$session['cookie']],'body'=>array_merge(['action'=>'xseo_sitemap_content','nonce'=>$session['nonces']['xseo_sitemap_content'],'task'=>'search','kind'=>'post','type'=>'post'],$fields),'timeout'=>25,'redirection'=>0]);
    if(is_wp_error($response))throw new RuntimeException($response->get_error_message());
    return ['code'=>wp_remote_retrieve_response_code($response),'body'=>json_decode(wp_remote_retrieve_body($response),true)];
};
$sm_snapshot=xseo_preview_storage();
$sm_search=$sm_ajax($sm_session,['query'=>(string)$sm_ids['first']]);
$t->same(200,$sm_search['code'],'Authorized sitemap search succeeds');
$t->same($sm_ids['first'],$sm_search['body']['data']['items'][0]['id']??null,'Search finds exact post ID');
$t->same([],$sm_ajax($sm_session,['query'=>(string)$sm_ids['protected']])['body']['data']['items']??null,'Search does not expose protected content');
$t->same(403,$sm_ajax($sm_subscriber,['query'=>'fixture'])['code'],'Subscriber cannot search sitemap content');
$t->same(403,$sm_ajax($sm_session,['nonce'=>'bad'])['code'],'Sitemap search requires valid nonce');
$t->same($sm_snapshot,xseo_preview_storage(),'Sitemap search requests write no Xenios settings or metadata');
$sm_change=['task'=>'change','kind'=>'post','id'=>(string)$sm_ids['first'],'exclude'=>'1'];
$t->same(403,$sm_ajax($sm_subscriber,$sm_change)['code'],'Subscriber cannot change exclusions');
$t->same(400,$sm_ajax($sm_session,array_replace($sm_change,['id'=>(string)$sm_ids['draft']]))['code'],'Cannot exclude a draft through public selector');
$sm_changed=$sm_ajax($sm_session,$sm_change);$t->same(true,$sm_changed['body']['data']['item']['excluded']??null,'Central search selector saves shared post exclusion');
wp_cache_delete($sm_ids['first'],'post_meta');
$t->check(Meta::sanitize_noindex(get_post_meta($sm_ids['first'],Meta::KEY_SITEMAP_EXCLUDE,true)),'Central change persists same editor metadata');
$t->same(false,$sm_ajax($sm_session,array_replace($sm_change,['exclude'=>'0']))['body']['data']['item']['excluded']??null,'Central selector restores post');
wp_cache_delete($sm_ids['first'],'post_meta');
$t->check(!metadata_exists('post',$sm_ids['first'],Meta::KEY_SITEMAP_EXCLUDE),'Central restore deletes sparse row');
$sm_change_term=['task'=>'change','kind'=>'term','id'=>(string)$sm_term_ids['first'],'exclude'=>'1'];
$t->same(true,$sm_ajax($sm_session,$sm_change_term)['body']['data']['item']['excluded']??null,'Central selector saves term exclusion');
$t->same(false,$sm_ajax($sm_session,array_replace($sm_change_term,['exclude'=>'0']))['body']['data']['item']['excluded']??null,'Central selector restores term');
wp_cache_delete($sm_term_ids['first'],'term_meta');
$sm_form=['action'=>'xseo_save_sitemap','_wpnonce'=>$sm_session['nonces']['xseo_save_sitemap'],'xseo_sitemap_complete'=>'1','xseo_sitemap'=>['enabled'=>'1','lastmod'=>'1','legacy_alias'=>'1','disabled_posts'=>['page'],'disabled_terms'=>['post_tag'],'rules'=>['post'=>['mode'=>'include','terms'=>(string)$sm_category]]]];
$t->same(403,wp_remote_retrieve_response_code(xseo_transfer_request($sm_session,array_replace($sm_form,['_wpnonce'=>'bad']))),'Sitemap settings require a nonce');
$t->same(403,wp_remote_retrieve_response_code(xseo_transfer_request($sm_subscriber,array_replace($sm_form,['_wpnonce'=>$sm_subscriber['nonces']['xseo_save_sitemap']]))),'Sitemap settings require administrator access');
$t->same(400,wp_remote_retrieve_response_code(xseo_transfer_request($sm_session,array_replace($sm_form,['xseo_sitemap_complete'=>'0']))),'Truncated settings submission rejected');
$t->same(302,wp_remote_retrieve_response_code(xseo_transfer_request($sm_session,$sm_form)),'Authorized sitemap settings save redirects');
wp_cache_delete(Sitemap::OPTION,'options');
$t->same($sm_settings,Sitemap::settings(),'HTTP settings save persists validated filters');
$t->check(!array_key_exists(Sitemap::OPTION,wp_load_alloptions()),'Sitemap settings remain non-autoloaded after save');
// Core XML routes from an independent HTTP request.
$sm_get=static function($url){$res=wp_remote_get($url,['timeout'=>25,'redirection'=>0]);if(is_wp_error($res))throw new RuntimeException($res->get_error_message());return $res;};
$sm_xml=static function($res){$body=wp_remote_retrieve_body($res);$xml=simplexml_load_string($body,'SimpleXMLElement',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);return $xml?:null;};
$sm_locs=static function($xml){return $xml?array_map('strval',$xml->xpath('//*[local-name()="loc"]')?:[]):[];};
$sm_index=$sm_get(home_url('/wp-sitemap.xml'));$t->same(200,wp_remote_retrieve_response_code($sm_index),'Native sitemap index HTTP succeeds');
$sm_index_locs=$sm_locs($sm_xml($sm_index));
$t->check(in_array(home_url('/wp-sitemap-posts-post-1.xml'),$sm_index_locs,true),'Index advertises eligible post sitemap');
$t->check(!array_filter($sm_index_locs,fn($url)=>str_contains($url,'-page-')||str_contains($url,'-users-')||str_contains($url,'-post_tag-')),'Index omits hidden page, tag and author providers');
$sm_http_posts=$sm_get(home_url('/wp-sitemap-posts-post-1.xml'));
$t->same(200,wp_remote_retrieve_response_code($sm_http_posts),'Native post sitemap HTTP succeeds');
$t->same($sm_expected,$sm_locs($sm_xml($sm_http_posts)),'Actual HTTP XML has exactly eligible selected posts');
$t->check(str_contains(wp_remote_retrieve_body($sm_http_posts),'<lastmod>'),'Actual XML contains lastmod');
$sm_http_terms=$sm_get(home_url('/wp-sitemap-taxonomies-category-1.xml'));
$sm_term_urls=$sm_locs($sm_xml($sm_http_terms));
foreach($sm_term_expected as $url)$t->check(in_array($url,$sm_term_urls,true),'HTTP category sitemap contains eligible archive '.$url);
foreach(['canonical','noindex','excluded','empty'] as $key)$t->check(!in_array(get_term_link($sm_term_ids[$key],'category'),$sm_term_urls,true),'HTTP category sitemap omits '.$key.' archive');
$t->same(404,wp_remote_retrieve_response_code($sm_get(home_url('/wp-sitemap-posts-page-1.xml'))),'Hidden page sitemap route returns 404');
$t->same(404,wp_remote_retrieve_response_code($sm_get(home_url('/wp-sitemap-users-1.xml'))),'Disabled author sitemap route returns 404');
$t->same(404,wp_remote_retrieve_response_code($sm_get(home_url('/?sitemap=users&paged=1'))),'Disabled author sitemap query route returns 404');
$sm_settings['authors']=true;update_option(Sitemap::OPTION,$sm_settings,false);
$sm_author_response=$sm_get(home_url('/wp-sitemap-users-1.xml'));
$t->same(200,wp_remote_retrieve_response_code($sm_author_response),'Reenabled author sitemap route returns 200');
$t->check($sm_locs($sm_xml($sm_author_response))!==[],'Reenabled author sitemap contains native author URLs');
$sm_settings['authors']=false;update_option(Sitemap::OPTION,$sm_settings,false);
$sm_alias=$sm_get(home_url('/sitemap_index.xml'));
$t->same(301,wp_remote_retrieve_response_code($sm_alias),'Legacy sitemap alias redirects permanently');
$t->same(home_url('/wp-sitemap.xml'),wp_remote_retrieve_header($sm_alias,'location'),'Legacy alias targets native index');
$t->check(str_contains(wp_remote_retrieve_body($sm_get(home_url('/robots.txt'))),'Sitemap: '.home_url('/wp-sitemap.xml')),'Core robots.txt advertises native sitemap');
$sm_settings['lastmod']=false;update_option(Sitemap::OPTION,$sm_settings,false);
$t->check(!str_contains(wp_remote_retrieve_body($sm_get(home_url('/wp-sitemap-posts-post-1.xml'))),'<lastmod>'),'Lastmod toggle affects actual XML');
$sm_settings['enabled']=false;update_option(Sitemap::OPTION,$sm_settings,false);
$t->same(404,wp_remote_retrieve_response_code($sm_get(home_url('/wp-sitemap.xml'))),'Global toggle disables XML route');
$t->check(!str_contains(wp_remote_retrieve_body($sm_get(home_url('/robots.txt'))),'Sitemap:'),'Disabled sitemap not advertised in virtual robots.txt');
$t->check(wp_remote_retrieve_response_code($sm_get(home_url('/sitemap_index.xml')))!==301,'Disabled sitemap does not redirect legacy alias');
$sm_settings['enabled']=true;update_option(Sitemap::OPTION,$sm_settings,false);update_option('blog_public','0');
$t->same(404,wp_remote_retrieve_response_code($sm_get(home_url('/wp-sitemap.xml'))),'Private site not re-enabled by sitemap toggle');
update_option('blog_public',$sm_old_public);update_option('show_on_front',$sm_old_reading);update_option(Sitemap::OPTION,$sm_original_option,false);
$t->same($sm_original_option,get_option(Sitemap::OPTION),'Original sitemap option restored without HTTP response data');
// Keep one authored exclusion to verify uninstall preserves content metadata.
update_post_meta($sm_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true);
update_term_meta($sm_term_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true);

// Redirects: real storage, admin authorization, routing, native counts and migration.
use XeniosSEO\RedirectRule as RedirectRule;
use XeniosSEO\Redirects as Redirects;
use XeniosSEO\RedirectTransfer as RedirectTransfer;
use XeniosSEO\RedirectAdmin as RedirectAdmin;
global $wpdb;
wp_set_current_user($admin->ID);
$t->check(Redirects::ready(),'Redirect table installed at activation');
$t->check(Redirects::install(),'Database upgrade is idempotent');
$t->check(Redirects::validIndexes($wpdb->get_results('SHOW INDEX FROM '.Redirects::table(),ARRAY_A)),'Actual redirect table has full ordered indexes and unique source identity');
$t->check(!array_key_exists(Redirects::VERSION_OPTION,wp_load_alloptions()),'Redirect database version is not autoloaded');
$t->same(['enabled'=>true,'automatic'=>false],Redirects::settings(),'Default redirect settings are enabled with automatic creation off');
$r_session=xseo_transfer_session((int)$admin->ID,[RedirectAdmin::ACTION]);
$r_sub=xseo_transfer_session((int)$subscriber,[RedirectAdmin::ACTION]);
$r_page=$menu_get('admin.php?page=xenios-seo-redirects',$r_session);
$t->same(200,wp_remote_retrieve_response_code($r_page),'Redirects admin page opens');
$t->check(str_contains(wp_remote_retrieve_body($r_page),'Check redirect chains')&&!str_contains(wp_remote_retrieve_body($r_page),'xseo-redirect-transfer')&&!str_contains(wp_remote_retrieve_body($r_page),'xseo_test_url'),'Redirect Rules contains rule management and chain tool only');
$r_settings=$menu_get('admin.php?page=xenios-seo&tab=redirects',$r_session);
$check_tab_card(wp_remote_retrieve_body($r_settings),'Redirect settings',1);
$t->check(wp_remote_retrieve_response_code($r_settings)===200&&str_contains(wp_remote_retrieve_body($r_settings),'xseo_test_url')&&str_contains(wp_remote_retrieve_body($r_settings),'name="task" value="settings"'),'Redirect settings and URL tester moved together');
$r_transfer=$menu_get('admin.php?page=xenios-seo-transfer&tab=redirects',$r_session);
$check_tab_card(wp_remote_retrieve_body($r_transfer),'Redirect transfer',1);
$t->check(wp_remote_retrieve_response_code($r_transfer)===200&&str_contains(wp_remote_retrieve_body($r_transfer),'xseo-redirect-transfer')&&!str_contains(wp_remote_retrieve_body($r_transfer),'id="xseo-migration"'),'Redirect transfer isolated to its import tab');
$t->check(wp_remote_retrieve_response_code($menu_get('admin.php?page=xenios-seo-redirects',$r_sub))>=400,'Subscriber cannot access Redirects');
$r_form=['action'=>RedirectAdmin::ACTION,'task'=>'save','_wpnonce'=>$r_session['nonces'][RedirectAdmin::ACTION],'id'=>'0','source'=>'/xseo-old-route/','match_type'=>'exact','destination'=>'/xseo-new-route/','code'=>'301','enabled'=>'1','forward_query'=>'1'];
$t->same(403,wp_remote_retrieve_response_code(xseo_transfer_request($r_sub,array_replace($r_form,['_wpnonce'=>$r_sub['nonces'][RedirectAdmin::ACTION]]))),'Subscriber cannot save redirect');
$t->same(403,wp_remote_retrieve_response_code(xseo_transfer_request($r_session,array_replace($r_form,['_wpnonce'=>'bad']))),'Redirect save rejects bad nonce');
$t->same(302,wp_remote_retrieve_response_code(xseo_transfer_request($r_session,$r_form)),'Authorized redirect save returns to editor');
$r_lookup=static fn($url,bool $ignoreCase=false)=>Redirects::byKey(RedirectRule::normalize(['source'=>$url,'destination'=>'/xseo-dummy/','ignore_case'=>$ignoreCase])['source_key']);
$r_saved=$r_lookup('/xseo-old-route/');$t->check(is_array($r_saved)&&$r_saved['destination']==='/xseo-new-route/','Rule persisted to dedicated table');
$r_get=static function($url,$method='GET'){ $response=wp_remote_request($url,['method'=>$method,'timeout'=>25,'redirection'=>0]);if(is_wp_error($response))throw new RuntimeException($response->get_error_message());return $response; };
$r_http=$r_get(home_url('/xseo-old-route/?utm_source=test'));
$t->same(301,wp_remote_retrieve_response_code($r_http),'Actual public GET returns configured 301');
$t->same(home_url('/xseo-new-route/?utm_source=test'),wp_remote_retrieve_header($r_http,'location'),'Actual redirect forwards incoming query');
$t->same('Xenios SEO',wp_remote_retrieve_header($r_http,'x-redirect-by'),'Xenios owns redirect response');
$t->same(301,wp_remote_retrieve_response_code($r_get(home_url('/xseo-old-route/'),'HEAD')),'HEAD also redirects');
$t->check(wp_remote_retrieve_header($r_get(home_url('/xseo-old-route/?key=secret')),'x-redirect-by')!=='Xenios SEO','Payment/auth query bypasses redirect engine');
foreach (['%20key','+key','%20redirect.to','access%5Btoken'] as $key) $t->check(wp_remote_retrieve_header($r_get(home_url('/xseo-old-route/?'.$key.'=secret')),'x-redirect-by')!=='Xenios SEO','PHP-normalized sensitive query bypasses redirects: '.$key);
$t->check(wp_remote_retrieve_header($r_get(home_url('/xseo-old-route/'),'POST'),'x-redirect-by')!=='Xenios SEO','POST not redirected by Xenios');
$t->same($r_saved,$r_lookup('/xseo-old-route/'),'Frontend requests never update stored redirect');
$r_save=static function($source,$destination,$fields=[]){return Redirects::store(Redirects::prepare($fields+['source'=>$source,'destination'=>$destination,'code'=>301,'enabled'=>true])['row']);};
$r_gone=$r_save('/xseo-gone/','',['code'=>410]);$t->same(410,wp_remote_retrieve_response_code($r_get(home_url('/xseo-gone/'))),'Gone response status is 410');
$r_reg=$r_save('^xseo-legacy/(.*)$','/xseo-modern/$1',['match_type'=>'regex','code'=>308]);
$r_reg_http=$r_get(home_url('/xseo-legacy/item/'));$t->same(308,wp_remote_retrieve_response_code($r_reg_http),'Regex HTTP status respected');$t->same(home_url('/xseo-modern/item'),wp_remote_retrieve_header($r_reg_http,'location'),'Regex HTTP captures resolved');
$r_loop=$r_save('/xseo-loop-a/','/xseo-loop-b/');
try {$r_save('/xseo-loop-b/','/xseo-loop-a/');$t->check(false,'Prospective loop rejected');}catch(InvalidArgumentException $e){$t->check(str_contains($e->getMessage(),'loop'),'Prospective loop rejected');}
$r_pattern_loop=$r_save('^xseo-pattern-loop/(.*)$','/xseo-pattern-loop/$1',['match_type'=>'regex']);
$r_chain_b=$r_save('/xseo-audit-b/','/xseo-audit-end/');$r_chain_a=$r_save('/xseo-audit-a/','/xseo-audit-b/');
$r_chain_ajax=static function($session,array $fields){$response=wp_remote_post(admin_url('admin-ajax.php'),['headers'=>['Cookie'=>$session['cookie']],'body'=>array_merge(['action'=>'xseo_redirect_chains','nonce'=>$session['nonces'][RedirectAdmin::ACTION],'task'=>'scan','cursor'=>'0'],$fields),'timeout'=>25,'redirection'=>0]);if(is_wp_error($response))throw new RuntimeException($response->get_error_message());return ['code'=>wp_remote_retrieve_response_code($response),'json'=>json_decode(wp_remote_retrieve_body($response),true)];};
$t->same(403,$r_chain_ajax($r_sub,[])['code'],'Subscriber cannot inspect redirect chains');
$t->same(403,$r_chain_ajax($r_session,['nonce'=>'bad'])['code'],'Chain inspection requires nonce');
$r_chain_before=Redirects::get($r_chain_a);$r_chain_scan=$r_chain_ajax($r_session,[]);
$t->same(200,$r_chain_scan['code'],'Administrator chain scan succeeds');
$r_chain_plan=array_column($r_chain_scan['json']['data']['items']??[],null,'id')[$r_chain_a]??[];
$t->same(true,$r_chain_plan['safe']??null,'Local permanent chain identified as safe');
$t->same($r_chain_before,Redirects::get($r_chain_a),'Chain scan does not change stored rule');
$r_chain_apply=$r_chain_ajax($r_session,['task'=>'apply','plans'=>wp_json_encode([['id'=>$r_chain_a,'revision'=>$r_chain_plan['revision']??str_repeat('0',64)]])]);
$t->same(true,$r_chain_apply['json']['data']['results'][0]['saved']??null,'Explicit reviewed optimization succeeds');
$t->same(home_url('/xseo-audit-end/'),wp_remote_retrieve_header($r_get(home_url('/xseo-audit-a/')),'location'),'Optimized rule redirects directly to final destination');
$t->same('/xseo-audit-end/',Redirects::get($r_chain_b)['destination'],'Other chain rule unchanged');
$t->same(false,$r_chain_ajax($r_session,['task'=>'apply','plans'=>wp_json_encode([['id'=>$r_chain_a,'revision'=>$r_chain_plan['revision']??str_repeat('0',64)]])])['json']['data']['results'][0]['saved']??null,'Stale reviewed optimization cannot be applied twice');
// Real database comparison must be case-sensitive for URL paths, even when
// the site's database uses a case-insensitive text collation.
$r_case=$r_save('/xseo-case-write/','/xseo-Case-target/');$r_case_old=Redirects::get($r_case);
$wpdb->update(Redirects::table(),['destination'=>'/xseo-case-target/'],['id'=>$r_case],['%s'],['%d']);
$t->same(false,Redirects::replaceDestination($r_case_old,'/xseo-optimized/'),'Case-only concurrent redirect change rejects stale compare-and-swap');
$t->same('/xseo-case-target/',Redirects::get($r_case)['destination'],'Concurrent destination preserved by actual database');
$r_merge=$r_save('/xseo-query-merge/','/xseo-new-route/?fixed_value=1&filter%5Ba%5D=original#part',['forward_query'=>true]);
$t->same(home_url('/xseo-new-route/?fixed_value=1&filter%5Ba%5D=original&utm=x#part'),wp_remote_retrieve_header($r_get(home_url('/xseo-query-merge/?fixed.value=2&filter%5Bb%5D=other&utm=x')),'location'),'HTTP redirect preserves explicit query values against normalized aliases');


$t->check(wp_remote_retrieve_header($r_get(home_url('/xseo-pattern-loop/a/')),'x-redirect-by')!=='Xenios SEO','Runtime pattern loop blocked');
$t->same(302,wp_remote_retrieve_response_code(xseo_transfer_request($r_session,['action'=>RedirectAdmin::ACTION,'task'=>'toggle','id'=>(string)$r_saved['id'],'_wpnonce'=>$r_session['nonces'][RedirectAdmin::ACTION]])),'Rule can be disabled');
$t->check(wp_remote_retrieve_header($r_get(home_url('/xseo-old-route/')),'x-redirect-by')!=='Xenios SEO','Disabled rule no longer redirects');
// Query-level sitemap exclusions occur before native pagination (post and term).
$r_sm_settings=$sm_settings;$r_sm_settings['enabled']=true;$r_sm_settings['lastmod']=true;$r_sm_settings['filters']['post']=['mode'=>'include','terms'=>[$sm_category]];
update_option('blog_public','1');update_option('show_on_front','page');update_option(Sitemap::OPTION,$r_sm_settings,false);
add_filter('wp_sitemaps_max_urls',$sm_limit,100,2);add_filter('wp_sitemaps_taxonomies_query_args',$sm_limit_terms,50,2);
$r_sm_post=$r_save(get_permalink($sm_ids['first']),'/xseo-destination/');
$r_sm_term=$r_save(get_term_link($sm_term_ids['first'],'category'),'/xseo-destination/');
$r_sm_excluded=$r_save(get_permalink($sm_ids['excluded']),'/xseo-destination/');
$r_sm_term_excluded=$r_save(get_term_link($sm_term_ids['excluded'],'category'),'/xseo-destination/');

$t->same(1,$sm_posts->get_max_num_pages('post'),'Redirected post excluded before native counts');
$t->check(!in_array(get_permalink($sm_ids['first']),array_column($sm_posts->get_url_list(1,'post'),'loc'),true),'Redirected post absent from sitemap URL list');
$t->same(1,$sm_terms->get_max_num_pages('category'),'Redirected term excluded before native counts');
$t->check(!in_array(get_term_link($sm_term_ids['first'],'category'),array_column($sm_terms->get_url_list(1,'category'),'loc'),true),'Redirected term absent from sitemap URL list');
Redirects::remove($r_sm_post);Redirects::remove($r_sm_term);Redirects::remove($r_sm_excluded);Redirects::remove($r_sm_term_excluded);
$t->same(2,$sm_posts->get_max_num_pages('post'),'Removing redirect restores post sitemap pagination');$t->same(2,$sm_terms->get_max_num_pages('category'),'Removing redirect restores term sitemap pagination');
remove_filter('wp_sitemaps_max_urls',$sm_limit,100);remove_filter('wp_sitemaps_taxonomies_query_args',$sm_limit_terms,50);
update_option('blog_public',$sm_old_public);update_option('show_on_front',$sm_old_reading);update_option(Sitemap::OPTION,$sm_original_option,false);
$t->same($sm_original_option,get_option(Sitemap::OPTION),'Original sitemap option restored without HTTP response data');
// Automatic aliases follow current object URL, but never override newly published content.
update_option(Redirects::OPTION,['enabled'=>true,'automatic'=>true],false);Redirects::clear();
$r_auto=fixture(['post_type'=>'page','post_name'=>'xseo-auto-first','post_title'=>'Automatic page']);$r_first=get_permalink($r_auto);
wp_update_post(['ID'=>$r_auto,'post_name'=>'xseo-auto-second']);$r_second=get_permalink($r_auto);
wp_update_post(['ID'=>$r_auto,'post_name'=>'xseo-auto-third']);$r_third=get_permalink($r_auto);
$t->check($r_first!==$r_second&&$r_second!==$r_third,'Fixture changes native page permalinks');
$t->same($r_third,wp_remote_retrieve_header($r_get($r_first),'location'),'First automatic alias points directly to newest permalink');
$t->same($r_third,wp_remote_retrieve_header($r_get($r_second),'location'),'Second automatic alias points directly to newest permalink');
$r_reuse=fixture(['post_type'=>'page','post_name'=>'xseo-auto-first','post_title'=>'Reused URL']);
$t->same($r_first,get_permalink($r_reuse),'Old source reused by another published page');$t->same(200,wp_remote_retrieve_response_code($r_get($r_first)),'Automatic alias does not intercept live reused page');
$r_term=term_fixture('Xenios redirect term','category',['slug'=>'xseo-term-before']);$r_term_old=get_term_link($r_term,'category');wp_update_term($r_term,'category',['slug'=>'xseo-term-after']);$r_term_new=get_term_link($r_term,'category');
$t->same($r_term_new,Redirects::decision(RedirectRule::local($r_term_old),true)['url']??null,'Taxonomy permalink change creates automatic alias');
$r_draft=fixture(['post_status'=>'draft','post_type'=>'page','post_title'=>'Draft alias','post_name'=>'xseo-draft-before']);wp_update_post(['ID'=>$r_draft,'post_name'=>'xseo-draft-after']);
$t->same(null,$r_lookup('/xseo-draft-before/'),'Draft changes never create aliases');
update_option(Redirects::OPTION,['enabled'=>true,'automatic'=>false],false);Redirects::clear();
$t->check(!array_key_exists(Redirects::OPTION,wp_load_alloptions()),'Redirect settings are non-autoloaded');
// Build a disposable Rank Math-compatible source table, not a bundled plugin.
$r_rank=RedirectTransfer::rankMathTable();
$t->check($wpdb->query("CREATE TABLE {$r_rank} (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,sources longtext NOT NULL,url_to text NOT NULL,header_code smallint NOT NULL,status varchar(20) NOT NULL) ".$wpdb->get_charset_collate())!==false,'Rank Math redirect fixture table created');
$wpdb->insert($r_rank,['sources'=>serialize([['pattern'=>'xseo-rank-old','comparison'=>'exact','ignore'=>'case'],['pattern'=>'xseo-rank-prefix','comparison'=>'start','ignore'=>'']]),'url_to'=>home_url('/xseo-rank-target/'),'header_code'=>301,'status'=>'active']);
$wpdb->insert($r_rank,['sources'=>serialize([['pattern'=>'xseo-rank-inactive','comparison'=>'exact','ignore'=>'']]),'url_to'=>'','header_code'=>410,'status'=>'inactive']);
$r_original_base='https://production.example.test/sub';
$wpdb->insert($r_rank,['sources'=>serialize([['pattern'=>'xseo-rank-production','comparison'=>'exact'],['pattern'=>'https://production.example.test/sub/xseo-rank-full-source/','comparison'=>'exact']]),'url_to'=>$r_original_base.'/xseo-rank-target/?fixed=1#section','header_code'=>301,'status'=>'active']);
$wpdb->insert($r_rank,['sources'=>serialize([['pattern'=>'xseo-rank-external','comparison'=>'exact'],['pattern'=>'xseo-rank-external-second','comparison'=>'exact']]),'url_to'=>'https://external.example.test/target/','header_code'=>302,'status'=>'active']);
$r_rank_before=$wpdb->get_results("SELECT * FROM {$r_rank} ORDER BY id",ARRAY_A);
$r_rank_ajax=static function($session,$mode,$originalBase=''){$response=wp_remote_post(admin_url('admin-ajax.php'),['headers'=>['Cookie'=>$session['cookie']],'body'=>['action'=>'xseo_redirect_migrate','nonce'=>$session['nonces'][RedirectAdmin::ACTION],'mode'=>$mode,'cursor'=>'0','offset'=>'0','original_base'=>$originalBase],'timeout'=>25,'redirection'=>0]);if(is_wp_error($response))throw new RuntimeException($response->get_error_message());return ['code'=>wp_remote_retrieve_response_code($response),'json'=>json_decode(wp_remote_retrieve_body($response),true)];};
$t->same(403,$r_rank_ajax($r_sub,'scan')['code'],'Rank Math redirect migration rejects subscriber');
$t->same(400,$r_rank_ajax($r_session,'scan','https://production.example.test/?invalid=1')['code'],'Rank Math migration rejects invalid original site URL');
$r_rank_scan=$r_rank_ajax($r_session,'scan',$r_original_base);$t->same(200,$r_rank_scan['code'],'Rank Math redirect dry run succeeds');$t->same(7,$r_rank_scan['json']['data']['counts']['ready']??null,'Dry run detects multiple sources and inactive rule');$t->same(4,$r_rank_scan['json']['data']['counts']['portable_destinations']??null,'Current and original site absolute destinations recognized as portable');$t->same(2,$r_rank_scan['json']['data']['counts']['external_query_disabled']??null,'External destinations counted in one aggregate');$t->check(isset($r_rank_scan['json']['data']['domains']['https://external.example.test']),'External origins returned for manual review');$t->same([],$r_rank_scan['json']['data']['issues']??null,'Repeated external notices omitted from details');$t->same(null,$r_lookup('/xseo-rank-old/',true),'Dry run makes no redirect writes');
$r_rank_apply=$r_rank_ajax($r_session,'apply',$r_original_base);$t->same(7,$r_rank_apply['json']['data']['counts']['imported']??null,'Rank Math import creates one row per source');
$t->same(7,$r_rank_ajax($r_session,'apply',$r_original_base)['json']['data']['counts']['unchanged']??null,'Repeated Rank Math import is idempotent');
$t->same('/xseo-rank-target/',$r_lookup('/xseo-rank-old/',true)['destination']??null,'Current site destination stored as relative path');
$t->same(1,(int)($r_lookup('/xseo-rank-old/',true)['ignore_case']??0),'Imported Rank Math case-insensitive identity preserved');
$t->same(null,$r_lookup('/xseo-rank-old/'),'No duplicate case-sensitive rule created during import');
$r_rank_ci=$r_get(home_url('/XSEO-RANK-OLD/?utm=x'));
$t->same(301,wp_remote_retrieve_response_code($r_rank_ci),'Imported case-insensitive redirect returns 301');
$t->same(home_url('/xseo-rank-target/?utm=x'),wp_remote_retrieve_header($r_rank_ci,'location'),'Imported current-site redirect works with uppercase path and forwarded query');
$t->same('/xseo-rank-target/?fixed=1#section',$r_lookup('/xseo-rank-production/')['destination']??null,'Original production destination stored as relative path');
$t->same(home_url('/xseo-rank-target/?fixed=1&utm=x#section'),wp_remote_retrieve_header($r_get(home_url('/xseo-rank-production/?utm=x')),'location'),'Imported production redirect resolves on current site with query and fragment');
$t->same(home_url('/xseo-rank-target/?fixed=1#section'),wp_remote_retrieve_header($r_get(home_url('/xseo-rank-full-source/')),'location'),'Imported original absolute source resolves on current site');
$t->same('https://external.example.test/target/',wp_remote_retrieve_header($r_get(home_url('/xseo-rank-external/?utm=x')),'location'),'True external redirect retains absolute URL without incoming query');
$t->same($r_rank_before,$wpdb->get_results("SELECT * FROM {$r_rank} ORDER BY id",ARRAY_A),'Original Rank Math data is untouched');
$t->same(0,(int)($r_lookup('/xseo-rank-inactive/')['enabled']??1),'Inactive Rank Math state preserved');
$wpdb->query("DROP TABLE {$r_rank}");
$r_csv=xseo_transfer_request($r_session,['action'=>RedirectAdmin::ACTION,'task'=>'export','_wpnonce'=>$r_session['nonces'][RedirectAdmin::ACTION]]);
$t->same(200,wp_remote_retrieve_response_code($r_csv),'CSV export returns success');$t->check(str_contains(wp_remote_retrieve_body($r_csv),implode(',',RedirectTransfer::COLUMNS)),'CSV export contains documented columns');
// Preserve an authored rule for the uninstall contract below.

// Confirm storage and uninstall contract without dropping any WordPress data.
global $wpdb;
$tables = $wpdb->get_col('SHOW TABLES');
$t->same([Redirects::table()], array_values(array_diff($tables, $wpdb->tables('all', true))), 'Only the dedicated redirect table is added');
add_option('xseo_default_description', 'legacy value', '', false);
Meta::prepare_settings();
$t->same(false, get_option('xseo_default_description'), 'Legacy global description removed when settings opened');
$t->same($default, (int) get_option(Meta::OPTION_THUMBNAIL), 'Existing image choice preserved by settings preparation');

// Release lifecycle: an existing installation with a missing readiness marker
// must repair/reuse its table without replacing authored configuration or rules.
wp_set_current_user($admin->ID);
// Exercise a deliberately non-default, valid sitemap configuration.
$release_sitemap_settings = array_replace(Sitemap::defaults(), ['authors' => false, 'lastmod' => false, 'disabled_posts' => ['page']]);
update_option(Sitemap::OPTION, $release_sitemap_settings, false);
$t->same($release_sitemap_settings, get_option(Sitemap::OPTION), 'Release upgrade fixture contains authored sitemap settings');
$release_options = [Meta::OPTION_THUMBNAIL, $schema_repo::OPTION, $crawl_option, Sitemap::OPTION, Redirects::OPTION];
$release_settings_before = [];
foreach ($release_options as $option_name) {
    // Compare fresh reads on both sides: WordPress may return a different
    // scalar type immediately after an option write versus a database read.
    wp_cache_delete($option_name, 'options');
    $release_settings_before[$option_name] = get_option($option_name, false);
}
$release_metadata_before = [get_post_meta($fixture_id), get_term_meta($category_id), get_post_meta($schema_fixture_id)];
$release_rules_before = $wpdb->get_results('SELECT * FROM '.Redirects::table().' ORDER BY id', ARRAY_A);
$t->check(is_array($release_rules_before) && count($release_rules_before)>0, 'Release upgrade fixture contains authored rules');
delete_option(Redirects::VERSION_OPTION);
Redirects::upgrade();
Meta::prepare_settings();
$t->check(Redirects::ready(), 'Admin upgrade restores missing redirect readiness marker');
foreach ($release_settings_before as $option_name => $expected_value) {
    wp_cache_delete($option_name, 'options');
    $t->same($expected_value, get_option($option_name, false), 'Upgrade preserves stored option ' . $option_name);
}
$t->same($release_metadata_before, [get_post_meta($fixture_id), get_term_meta($category_id), get_post_meta($schema_fixture_id)], 'Upgrade preserves existing post/term metadata and schema overrides');
$t->same($release_rules_before, $wpdb->get_results('SELECT * FROM '.Redirects::table().' ORDER BY id', ARRAY_A), 'Upgrade preserves all authored redirect rows');

query_post($fixture_id);
update_post_meta($fixture_id, Meta::KEY_CANONICAL, $canonical_override);
update_post_meta($fixture_id, Meta::KEY_NOINDEX, true);
if (! defined('WPSEO_VERSION')) { define('WPSEO_VERSION', 'test-conflict'); }
$t->same(false,Redirects::active(),'Known SEO provider conflict suspends Xenios redirects');
$t->same('Other SEO title', Frontend::filter_document_title('Other SEO title'), 'Conflict respects other plugin title');
$t->same('', plugin_head(), 'Conflict suppresses Xenios head tags');
ob_start(); $schema_manager::render(); $t->same('', ob_get_clean(), 'SEO plugin conflict suppresses structured data');
$t->same(get_permalink($fixture_id), wp_get_canonical_url($fixture_id), 'SEO conflict leaves canonical unchanged');
$t->same(['nofollow' => true], Frontend::filter_robots(['nofollow' => true]), 'SEO conflict leaves robots unchanged');
query_term($category_id, 'category');
$t->same('', Frontend::filter_document_title(''), 'SEO conflict suppresses term title');
$t->same('', plugin_head(), 'SEO conflict suppresses term canonical and head tags');
$t->same(['nofollow' => true], Frontend::filter_robots(['nofollow' => true]), 'SEO conflict leaves term robots unchanged');
query_post($posts_page_id);
$t->same('', Frontend::filter_document_title(''), 'SEO conflict suppresses posts page title');
$t->same('', plugin_head(), 'SEO conflict suppresses posts page canonical and head tags');
$t->same(['nofollow' => true], Frontend::filter_robots(['nofollow' => true]), 'SEO conflict leaves posts page robots unchanged');
update_option('page_for_posts', $old_posts_page);
update_option('show_on_front', 'posts');
$GLOBALS['wp_query'] = new WP_Query([]);
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
$t->same('', plugin_head(), 'SEO conflict suppresses latest-posts homepage output');
define('WP_UNINSTALL_PLUGIN', 'xenios-seo/xenios-seo.php');
require dirname(__DIR__) . '/uninstall.php';
$t->same(false, get_option(Meta::OPTION_THUMBNAIL), 'Uninstall removes default image option');
$t->same(false,get_option($crawl_option),'Uninstall removes crawl settings option');
$t->same(false,get_option(Sitemap::OPTION),'Uninstall removes sitemap settings option');
$t->same(false,get_option(Redirects::OPTION),'Uninstall removes redirect settings');
$t->same(false,get_option(Redirects::VERSION_OPTION),'Uninstall clears redirect schema marker');
$t->check(is_array(Redirects::get((int)$r_saved['id'])),'Uninstall preserves authored redirect records');
$t->check(Meta::sanitize_noindex(get_post_meta($sm_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true)),'Uninstall preserves authored post sitemap exclusion');
$t->check(Meta::sanitize_noindex(get_term_meta($sm_term_ids['excluded'],Meta::KEY_SITEMAP_EXCLUDE,true)),'Uninstall preserves authored term sitemap exclusion');
$t->same(false,get_option($schema_repo::OPTION),'Uninstall removes central schema mapping option');
$t->same(['product-http'=>['action'=>'disable']],$schema_repo::local(get_post($schema_fixture_id)),'Uninstall preserves post schema overrides');
$t->same(['term-http1'=>['action'=>'disable']],$schema_repo::local(get_term($category_id,'category')),'Uninstall preserves term schema overrides');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Uninstall preserves user-authored metadata');
$t->same($canonical_override, get_post_meta($fixture_id, Meta::KEY_CANONICAL, true), 'Uninstall preserves canonical');
$t->check(Meta::sanitize_noindex(get_post_meta($fixture_id, Meta::KEY_NOINDEX, true)), 'Uninstall preserves noindex');
$t->same('Preserved term SEO', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Uninstall preserves term metadata');
$t->same($term_override, get_term_meta($category_id, Meta::KEY_CANONICAL, true), 'Uninstall preserves term canonical');
$t->check(Meta::sanitize_noindex(get_term_meta($category_id, Meta::KEY_NOINDEX, true)), 'Uninstall preserves term noindex');
$t->same($release_rules_before, $wpdb->get_results('SELECT * FROM '.Redirects::table().' ORDER BY id', ARRAY_A), 'Uninstall preserves all authored redirect rows');

// Exercise the registered activation callbacks again after the uninstall routine.
// This is an in-process lifecycle check in the disposable integration environment;
// it does not remove or reinstall the plugin's files.
do_action('activate_'.plugin_basename(XSEO_FILE), false);
$t->check(Redirects::ready(), 'Activation callbacks restore redirect readiness after uninstall');
$t->same(0, (int)get_option(Meta::OPTION_THUMBNAIL, -1), 'Activation restores default thumbnail setting');
$t->same(false, get_option($schema_repo::OPTION), 'Activation does not restore deleted central mappings');
$t->same($release_rules_before, $wpdb->get_results('SELECT * FROM '.Redirects::table().' ORDER BY id', ARRAY_A), 'Activation reuses authored redirect rows without changes');
$t->same('REST Title', get_post_meta($fixture_id, Meta::KEY_TITLE, true), 'Activation preserves authored post SEO');
$t->same('Preserved term SEO', get_term_meta($category_id, Meta::KEY_TITLE, true), 'Activation preserves authored term SEO');
$t->finish();
