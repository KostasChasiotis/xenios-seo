<?php

// No WordPress, database or Composer required. Small core-function doubles.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__ . '/assertions.php';
define('ABSPATH', __DIR__);
// The official WordPress runtime provides mbstring (or core compat shims).
// This narrow shim permits local unit tests on PHP installations with iconv only.
if (! function_exists('mb_substr')) {
    function mb_substr($text, $start, $length = null, $encoding = 'UTF-8') { return iconv_substr($text, $start, $length, $encoding); }
}
if (! function_exists('mb_strlen')) {
    function mb_strlen($text, $encoding = 'UTF-8') { return iconv_strlen($text, $encoding); }
}
$GLOBALS['meta'] = [];
$GLOBALS['options'] = ['xseo_default_thumbnail_id' => 8, 'xseo_default_description' => 'obsolete'];
$GLOBALS['registered'] = [];
$GLOBALS['post_fields'] = ['post_title' => 'Example &amp; Test', 'post_excerpt' => '', 'post_content' => ''];
$GLOBALS['site'] = 'Xenios';
$GLOBALS['calls'] = [];
class WP_Post { public $ID = 1; public $post_password = ''; }
$GLOBALS['post'] = new WP_Post();
$GLOBALS['singular'] = true;
$GLOBALS['public'] = true;
$GLOBALS['preview'] = false;
$GLOBALS['front'] = false;
$GLOBALS['thumbnail'] = 0;
$GLOBALS['type'] = 'post';
function wp_strip_all_tags($text) { return strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', $text)); }
function register_post_meta($type, $key, $args) { $GLOBALS['registered'][$key] = $args; }
function add_option($key, $value, $unused, $autoload) { $GLOBALS['calls'][] = ['add', $key, $autoload]; if (!isset($GLOBALS['options'][$key])) $GLOBALS['options'][$key] = $value; }
function wp_set_option_autoload($key, $autoload) { $GLOBALS['calls'][] = ['autoload', $key, $autoload]; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function get_option($key, $default = false) { $GLOBALS['calls'][] = ['get', $key]; return $GLOBALS['options'][$key] ?? $default; }
function get_bloginfo($key) { return $GLOBALS['site']; }
function get_post_field($key, $id, $context = 'display') { return $GLOBALS['post_fields'][$key] ?? ''; }
function wp_attachment_is_image($id) { return in_array($id, [7, 8], true); }
function user_can($id, $cap, $post_id) { return $id === 42 && $cap === 'edit_post' && $post_id === 1; }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function strip_shortcodes($text) { return str_replace('[demo]', '', $text); }
function is_singular() { return $GLOBALS['singular']; }
function is_preview() { return $GLOBALS['preview']; }
function is_front_page() { return $GLOBALS['front']; }
function get_queried_object() { return $GLOBALS['post']; }
function is_post_publicly_viewable($post) { return $GLOBALS['public']; }
function get_post_type($id) { return $GLOBALS['type']; }
function get_post_thumbnail_id($id) { return $GLOBALS['thumbnail']; }
function wp_get_attachment_image_url($id, $size) { return wp_attachment_is_image($id) ? "https://example.test/image-$id.jpg" : false; }
function wp_get_canonical_url($id) { return "https://example.test/post-$id/"; }
function get_permalink($id) { return "https://example.test/post-$id/"; }
function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false); }
function esc_attr($text) { return esc_html($text); }
function esc_url($text) { return esc_html($text); }
function wp_get_document_title() { return XeniosSEO\Frontend::filter_document_title(''); }
foreach (['Meta', 'Compat', 'Frontend'] as $class) { require dirname(__DIR__) . '/includes/' . $class . '.php'; }
use XeniosSEO\Meta;
use XeniosSEO\Frontend;
use XeniosSEO\Compat;
$t = new XseoTests();
class DescriptionTest extends Frontend { public static function description() { return parent::compute_description(1); } }
function head_html() { ob_start(); Frontend::render_head_meta(); return ob_get_clean(); }

Meta::register();
$t->same([Meta::KEY_TITLE, Meta::KEY_DESCRIPTION], array_keys($GLOBALS['registered']), 'Only two SEO meta fields registered');
$t->same([], $GLOBALS['calls'], 'Meta registration has no option reads or writes');
$t->same(true, $GLOBALS['registered'][Meta::KEY_TITLE]['show_in_rest'], 'Title available to REST editor');
Meta::prepare_settings();
$t->same(8, $GLOBALS['options'][Meta::OPTION_THUMBNAIL], 'Existing fallback image preserved');
$t->check(!isset($GLOBALS['options']['xseo_default_description']), 'Obsolete description option removed');
$t->check(in_array(['autoload', Meta::OPTION_THUMBNAIL, false], $GLOBALS['calls'], true), 'Existing image option autoload disabled');
$t->same('Hello world', Meta::sanitize_title(" <b>Hello</b>\n world "), 'Title sanitized');
$t->same('', Meta::sanitize_description(['bad']), 'Array inputs rejected');
$t->same(300, mb_strlen(Meta::sanitize_title(str_repeat('α', 301))), 'Unicode title limited to 300 characters');
$t->same(1000, mb_strlen(Meta::sanitize_description(str_repeat('α', 1001))), 'Unicode description limited to 1000 characters');
$t->same(8, Meta::sanitize_thumbnail('8'), 'Image ID accepted');
$t->same(0, Meta::sanitize_thumbnail(-8), 'Negative attachment ID rejected');
$t->same(0, Meta::sanitize_thumbnail(9), 'Non-image ID rejected');
$t->same(0, Meta::sanitize_thumbnail(['8']), 'Malformed attachment ID rejected');
$t->same(true, Meta::auth_edit_post(false, Meta::KEY_TITLE, 1, 42, '', []), 'Authorized editor');
$t->same(false, Meta::auth_edit_post(false, Meta::KEY_TITLE, 1, 7, '', []), 'Unauthorized editor rejected');
$t->same('Example & Test - Xenios', Meta::default_title(1), 'Default title format and entities');
$GLOBALS['site'] = '';
$t->same('Example & Test', Meta::default_title(1), 'No dangling separator with empty site name');
$GLOBALS['site'] = 'Xenios';
$t->same('Example &amp; Test - Xenios', Frontend::filter_document_title(''), 'HTML-safe default document title');
$GLOBALS['meta'][1][Meta::KEY_TITLE] = 'Custom "Title" & Test';
$t->same('Custom &quot;Title&quot; &amp; Test', Frontend::filter_document_title(''), 'HTML-safe custom document title');
$t->same('Earlier title', Frontend::filter_document_title('Earlier title'), 'Earlier title override respected');
$GLOBALS['meta'][1][Meta::KEY_DESCRIPTION] = 'Custom description';
$GLOBALS['post_fields']['post_excerpt'] = 'Manual excerpt';
$t->same('Custom description', DescriptionTest::description(), 'Custom description wins');
unset($GLOBALS['meta'][1][Meta::KEY_DESCRIPTION]);
$t->same('Manual excerpt', DescriptionTest::description(), 'Manual excerpt wins over content');
$GLOBALS['post_fields']['post_excerpt'] = ' <p> </p> ';
$GLOBALS['post_fields']['post_content'] = '<!-- wp:paragraph --><p>First &amp; next.</p><p>Second</p>[demo]<script>alert(1)</script>';
$t->same('First & next. Second', DescriptionTest::description(), 'Stored content fallback removes tags, comments and shortcodes');
$GLOBALS['post_fields']['post_content'] = str_repeat('α', 200);
$t->same(160, mb_strlen(DescriptionTest::description()), 'Long single-word fallback respects limit');
$t->check(substr(DescriptionTest::description(), -3) === '…', 'Truncated fallback ends in ellipsis');
$GLOBALS['post_fields']['post_content'] = '';
$t->same('', DescriptionTest::description(), 'Empty description omitted');
$GLOBALS['meta'][1][Meta::KEY_DESCRIPTION] = 'Custom description';
$GLOBALS['thumbnail'] = 7;
$GLOBALS['meta'][7]['_wp_attachment_image_alt'] = 'Featured alt';
$GLOBALS['calls'] = [];
$html = head_html();
$t->check(strpos($html, 'image-7.jpg') !== false && strpos($html, 'image-8.jpg') === false, 'Featured image takes precedence');
$t->check(!in_array(['get', Meta::OPTION_THUMBNAIL], $GLOBALS['calls'], true), 'No default image lookup if featured image resolves');
$t->check(strpos($html, 'og:image:alt" content="Featured alt') !== false, 'Image alt included');
$t->check(strpos($html, 'twitter:title') !== false && strpos($html, 'twitter:description') !== false && strpos($html, 'og:site_name') !== false, 'Social tag parity');
$t->check(strpos($html, 'og:type" content="article') !== false, 'Posts use article type');
$GLOBALS['type'] = 'page';
$t->check(strpos(head_html(), 'og:type" content="website') !== false, 'Pages use website type');
$GLOBALS['thumbnail'] = 99;
$t->check(strpos(head_html(), 'image-8.jpg') !== false, 'Invalid featured image falls back to default');
$GLOBALS['options'][Meta::OPTION_THUMBNAIL] = 99;
$html = head_html();
$t->check(strpos($html, 'og:image') === false && strpos($html, 'twitter:card" content="summary"') !== false, 'Missing images omitted');
$GLOBALS['post']->post_password = 'secret';
$t->same('', head_html(), 'Password-protected metadata not exposed');
$t->same('', Frontend::filter_document_title(''), 'Password-protected title left to WordPress');
$GLOBALS['post']->post_password = '';
$GLOBALS['preview'] = true;
$t->same('', head_html(), 'Preview excluded');
$GLOBALS['preview'] = false;
$GLOBALS['public'] = false;
$t->same('', head_html(), 'Non-public post excluded');
$GLOBALS['public'] = true;
$GLOBALS['singular'] = false;
$t->same('', head_html(), 'Non-singular query excluded');
$GLOBALS['singular'] = true;
$t->same(false, Compat::conflicting_seo_active(), 'No SEO plugin detected');
if (true) { class WPSEO_Frontend {} }
$t->same(true, Compat::conflicting_seo_active(), 'Yoast class detection without version constant');
$t->same('Other SEO title', Frontend::filter_document_title('Other SEO title'), 'Conflicting SEO title unchanged');
$t->same('', head_html(), 'Conflicting SEO plugin suppresses all Xenios tags');
$t->finish();
