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
$GLOBALS['registered_terms'] = [];
$GLOBALS['term_meta'] = [];
$GLOBALS['archive'] = '';
$GLOBALS['paged'] = 1;
$GLOBALS['excluded_archive'] = '';
$GLOBALS['term_link'] = 'https://example.test/category/term/';
$GLOBALS['taxonomies'] = [
    'category' => (object) ['public' => true, 'publicly_queryable' => true],
    'post_tag' => (object) ['public' => true, 'publicly_queryable' => true],
    'destination' => (object) ['public' => true, 'publicly_queryable' => true],
    'hidden' => (object) ['public' => false, 'publicly_queryable' => false],
    'nonqueryable' => (object) ['public' => true, 'publicly_queryable' => false],
];
class WP_Term { public $term_id = 1; public $taxonomy = 'category'; public $name = 'Term &amp; Test'; public $description = '<p>First &amp; second.</p><p>More.</p>[demo]'; }
class WP_Error {}
class RewriteDouble { public $pagination_base = 'page'; public $pretty = true; public $index_permalinks = false; public $index = 'index.php'; public function using_permalinks() { return $this->pretty; } public function using_index_permalinks() { return $this->pretty && $this->index_permalinks; } }
$GLOBALS['wp_rewrite'] = new RewriteDouble();
$GLOBALS['trailing_slash'] = true;
$GLOBALS['post_fields'] = ['post_title' => 'Example &amp; Test', 'post_excerpt' => '', 'post_content' => ''];
$GLOBALS['site'] = 'Xenios';
$GLOBALS['calls'] = [];
class WP_Post { public $ID = 1; public $post_password = ''; public $post_type = 'post'; public $post_status = 'publish'; }
$GLOBALS['post'] = new WP_Post();
$GLOBALS['singular'] = true;
$GLOBALS['public'] = true;
$GLOBALS['preview'] = false;
$GLOBALS['front'] = false;
$GLOBALS['home'] = false;
$GLOBALS['home_url'] = 'https://example.test/';
$GLOBALS['tagline'] = '';
$GLOBALS['post_permalink'] = null;
$GLOBALS['thumbnail'] = 0;
$GLOBALS['type'] = 'post';
function wp_strip_all_tags($text) { return strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', $text)); }
function register_post_meta($type, $key, $args) { $GLOBALS['registered'][$key] = $args; }
function register_term_meta($taxonomy, $key, $args) { $GLOBALS['registered_terms'][$taxonomy][$key] = $args; }
function get_taxonomies($args) { return array_keys(array_filter($GLOBALS['taxonomies'], static function ($tax) { return $tax->public; })); }
function get_taxonomy($name) { return $GLOBALS['taxonomies'][$name] ?? false; }
function is_taxonomy_viewable($tax) { return $tax->publicly_queryable; }
function get_term_meta($id, $key, $single) { return $GLOBALS['term_meta'][$id][$key] ?? ''; }
function get_term_link($term) { return $GLOBALS['term_link']; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_query_var($key) { return $key === 'paged' ? $GLOBALS['paged'] : 0; }
function is_category() { return $GLOBALS['archive'] === 'category'; }
function is_tag() { return $GLOBALS['archive'] === 'post_tag'; }
function is_tax() { return $GLOBALS['archive'] === 'destination'; }
function is_search() { return $GLOBALS['excluded_archive'] === 'search'; }
function is_feed() { return $GLOBALS['excluded_archive'] === 'feed'; }
function is_404() { return $GLOBALS['excluded_archive'] === '404'; }
function is_embed() { return $GLOBALS['excluded_archive'] === 'embed'; }
function __($text, $domain) { return $text; }
function add_query_arg($key, $value, $url) { return $url . (strpos($url, '?') === false ? '?' : '&') . $key . '=' . $value; }
function user_trailingslashit($url, $context) { return rtrim($url, '/') . ($GLOBALS['trailing_slash'] ? '/' : ''); }
function add_option($key, $value, $unused, $autoload) { $GLOBALS['calls'][] = ['add', $key, $autoload]; if (!isset($GLOBALS['options'][$key])) $GLOBALS['options'][$key] = $value; }
function wp_set_option_autoload($key, $autoload) { $GLOBALS['calls'][] = ['autoload', $key, $autoload]; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function get_option($key, $default = false) { $GLOBALS['calls'][] = ['get', $key]; return $GLOBALS['options'][$key] ?? $default; }
function get_bloginfo($key) { return $key === 'description' ? $GLOBALS['tagline'] : $GLOBALS['site']; }
function home_url($path = '') { return rtrim($GLOBALS['home_url'], '/') . '/' . ltrim($path, '/'); }
function get_post_field($key, $id, $context = 'display') { return $GLOBALS['post_fields'][$key] ?? ''; }
function wp_attachment_is_image($id) { return in_array($id, [7, 8], true); }
function user_can($id, $cap, $post_id) { return $id === 42 && in_array($cap, ['edit_post', 'edit_term'], true) && $post_id === 1; }
function get_post_meta($id, $key, $single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function strip_shortcodes($text) { return str_replace('[demo]', '', $text); }
function is_singular() { return $GLOBALS['singular']; }
function is_home() { return $GLOBALS['home']; }
function is_preview() { return $GLOBALS['preview']; }
function is_front_page() { return $GLOBALS['front']; }
function get_queried_object() { return $GLOBALS['post']; }
function is_post_publicly_viewable($post) { return $GLOBALS['public']; }
function get_post_type($id) { return $GLOBALS['type']; }
function get_post_thumbnail_id($id) { return $GLOBALS['thumbnail']; }
function wp_get_attachment_image_url($id, $size) { return wp_attachment_is_image($id) ? "https://example.test/image-$id.jpg" : false; }
function wp_get_canonical_url($id) { $post = new WP_Post(); $post->ID = $id; return XeniosSEO\Frontend::filter_canonical_url("https://example.test/post-$id/", $post); }
function esc_url_raw($url, $protocols = []) { return $url; }
function wp_parse_url($url) { return parse_url($url); }
function get_permalink($id) { return $GLOBALS['post_permalink'] ?? "https://example.test/post-$id/"; }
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
$t->same([Meta::KEY_TITLE, Meta::KEY_DESCRIPTION, Meta::KEY_CANONICAL, Meta::KEY_NOINDEX, Meta::KEY_SITEMAP_EXCLUDE], array_keys($GLOBALS['registered']), 'Only five SEO/sitemap meta fields registered');
$t->same([], $GLOBALS['calls'], 'Meta registration has no option reads or writes');
$t->same(true, $GLOBALS['registered'][Meta::KEY_TITLE]['show_in_rest'], 'Title available to REST editor');
$t->same('', $GLOBALS['registered'][Meta::KEY_CANONICAL]['default'], 'Canonical defaults to empty');
$t->same(false, $GLOBALS['registered'][Meta::KEY_NOINDEX]['default'], 'Noindex defaults to false');
$t->same('boolean', $GLOBALS['registered'][Meta::KEY_NOINDEX]['type'], 'REST noindex is boolean');
$t->same(false, $GLOBALS['registered'][Meta::KEY_SITEMAP_EXCLUDE]['default'], 'Sitemap exclusion defaults to false');
$t->same('boolean', $GLOBALS['registered'][Meta::KEY_SITEMAP_EXCLUDE]['type'], 'REST sitemap exclusion is boolean');
Meta::prepare_settings();
$t->same(8, $GLOBALS['options'][Meta::OPTION_THUMBNAIL], 'Existing fallback image preserved');
$t->check(!isset($GLOBALS['options']['xseo_default_description']), 'Obsolete description option removed');
$t->check(in_array(['autoload', Meta::OPTION_THUMBNAIL, false], $GLOBALS['calls'], true), 'Existing image option autoload disabled');
$t->same('Hello world', Meta::sanitize_title(" <b>Hello</b>\n world "), 'Title sanitized');
$t->same('', Meta::sanitize_description(['bad']), 'Array inputs rejected');
$t->same(300, mb_strlen(Meta::sanitize_title(str_repeat('α', 301))), 'Unicode title limited to 300 characters');
$t->same(1000, mb_strlen(Meta::sanitize_description(str_repeat('α', 1001))), 'Unicode description limited to 1000 characters');
$t->same('https://example.test/path/?a=1&b=2', Meta::sanitize_canonical(' https://example.test/path/?a=1&b=2 '), 'Absolute canonical URL accepted with query string');
$t->same('http://example.test/path/', Meta::sanitize_canonical('http://example.test/path/'), 'HTTP canonical accepted');
foreach (['', '/relative', '//example.test', 'javascript:alert(1)', 'https://', 'https://example.test/#fragment', 'https://user:pass@example.test/', 'https://example.test/a b', 'https://example.test/a\\b', "https://example.test/\npath", ['bad']] as $bad_url) {
    $t->same('', Meta::sanitize_canonical($bad_url), 'Invalid canonical rejected: ' . json_encode($bad_url));
}
$t->same(true, Meta::sanitize_noindex('1'), 'Stored enabled noindex accepted');
$t->same(false, Meta::sanitize_noindex('0'), 'Disabled noindex recognized');
$t->same(false, Meta::sanitize_noindex(['1']), 'Malformed noindex rejected');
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
$default_canonical = 'https://example.test/post-1/';
$custom_canonical = 'https://other.example/primary/?a=1&b=2';
$robots = ['max-image-preview' => 'large', 'nofollow' => true];
$t->same($default_canonical, wp_get_canonical_url(1), 'Unset canonical leaves core URL unchanged');
$t->same($robots, Frontend::filter_robots($robots), 'Unset noindex preserves core robots');
$GLOBALS['meta'][1][Meta::KEY_CANONICAL] = $custom_canonical;
$GLOBALS['meta'][1][Meta::KEY_NOINDEX] = '1';
$t->same($custom_canonical, wp_get_canonical_url(1), 'Custom canonical replaces core canonical');
$t->same('https://example.test/post-2/', wp_get_canonical_url(2), 'Other post canonical remains unchanged');
$t->check(strpos(head_html(), 'og:url" content="' . esc_url($custom_canonical)) !== false, 'OG URL follows canonical override');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots + ['index' => true]), 'Noindex adds directive and preserves restrictions');
$GLOBALS['meta'][1][Meta::KEY_CANONICAL] = 'javascript:alert(1)';
$t->same($default_canonical, wp_get_canonical_url(1), 'Invalid stored canonical falls back safely');
$GLOBALS['meta'][1][Meta::KEY_CANONICAL] = $custom_canonical;
$GLOBALS['post']->post_password = 'secret';
$t->same('', head_html(), 'Password-protected metadata not exposed');
$t->same('', Frontend::filter_document_title(''), 'Password-protected title left to WordPress');
$t->same($default_canonical, wp_get_canonical_url(1), 'Protected canonical left to WordPress');
$t->same($robots, Frontend::filter_robots($robots), 'Protected robots left to WordPress');
$GLOBALS['post']->post_password = '';
$GLOBALS['preview'] = true;
$t->same('', head_html(), 'Preview excluded');
$GLOBALS['preview'] = false;
$GLOBALS['public'] = false;
$t->same('', head_html(), 'Non-public post excluded');
$GLOBALS['public'] = true;
$GLOBALS['singular'] = false;
$t->same('', head_html(), 'Non-singular query excluded');
$t->same($default_canonical, wp_get_canonical_url(1), 'Non-singular canonical unaffected');
$t->same($robots, Frontend::filter_robots($robots), 'Non-singular robots unaffected');
// Taxonomy support: storage, public context, output and pagination.
Meta::register_taxonomies();
$t->same(['category', 'post_tag', 'destination'], array_keys($GLOBALS['registered_terms']), 'Register metadata only for publicly viewable taxonomies');
foreach ($GLOBALS['registered_terms'] as $tax => $fields) {
    $t->same(array_keys($GLOBALS['registered']), array_keys($fields), 'Five SEO/sitemap keys registered for ' . $tax);
}
$t->same(false, $GLOBALS['registered_terms']['category'][Meta::KEY_TITLE]['show_in_rest'], 'Native term editor does not require REST metadata');
$t->same(true, Meta::auth_edit_term(false, Meta::KEY_TITLE, 1, 42, '', []), 'Term editor authorized');
$t->same(false, Meta::auth_edit_term(false, Meta::KEY_TITLE, 1, 7, '', []), 'Unauthorized term editor rejected');
$old_post = $GLOBALS['post'];
$GLOBALS['post'] = new WP_Term();
$GLOBALS['archive'] = 'category';
$GLOBALS['options'][Meta::OPTION_THUMBNAIL] = 8;
$GLOBALS['thumbnail'] = 7;
$t->same('Term &amp; Test - Xenios', Frontend::filter_document_title(''), 'Term title fallback and escaping');
$t->same('Earlier title', Frontend::filter_document_title('Earlier title'), 'Earlier term title override respected');
$html = head_html();
$t->check(strpos($html, 'name="description" content="First &amp; second. More."') !== false, 'Term description fallback sanitized with word boundaries');
$t->check(strpos($html, 'rel="canonical" href="https://example.test/category/term/"') !== false, 'Archive has default canonical');
$t->check(strpos($html, 'og:url" content="https://example.test/category/term/"') !== false, 'Archive OG URL matches canonical');
$t->check(strpos($html, 'image-8.jpg') !== false && strpos($html, 'image-7.jpg') === false, 'Term uses global social image, never loop post thumbnail');
$t->check(strpos($html, 'og:type" content="website"') !== false, 'Term OG type is website');
$t->same($robots, Frontend::filter_robots($robots), 'Unset term noindex leaves existing robots');
$GLOBALS['term_meta'][1] = [Meta::KEY_TITLE => 'Custom term', Meta::KEY_DESCRIPTION => 'Custom term description', Meta::KEY_CANONICAL => $custom_canonical, Meta::KEY_NOINDEX => '1'];
$t->same('Custom term', Frontend::filter_document_title(''), 'Term custom title wins over post metadata');
$html = head_html();
$t->check(strpos($html, 'name="description" content="Custom term description"') !== false, 'Term custom description wins');
$t->check(strpos($html, 'rel="canonical" href="' . esc_url($custom_canonical)) !== false && strpos($html, 'og:url" content="' . esc_url($custom_canonical)) !== false, 'Term canonical override and OG URL agree');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots + ['index' => true]), 'Term noindex preserves other robots directives');
$GLOBALS['paged'] = 2;
$t->same('Custom term - Page 2', Frontend::filter_document_title(''), 'Paginated archive gets distinct title');
$html = head_html();
$t->check(strpos($html, 'rel="canonical" href="https://example.test/category/term/page/2/"') !== false && strpos($html, 'og:url" content="https://example.test/category/term/page/2/"') !== false, 'Page two retains its canonical even with page-one override');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots), 'Noindex applies to paginated term');
$GLOBALS['wp_rewrite']->pagination_base = 'seite';
$GLOBALS['trailing_slash'] = false;
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/category/term/seite/2"') !== false, 'Archive honors custom pagination base and no trailing slash');
$GLOBALS['wp_rewrite']->pretty = false;
$GLOBALS['term_link'] = 'https://example.test/?cat=1';
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/?cat=1&amp;paged=2"') !== false, 'Plain permalink pagination canonical');
$GLOBALS['paged'] = 1;
$GLOBALS['term_meta'][1][Meta::KEY_CANONICAL] = 'invalid';
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/?cat=1"') !== false, 'Invalid term override falls back safely');
$GLOBALS['term_link'] = new WP_Error();
$t->check(strpos(head_html(), 'rel="canonical"') === false && strpos(head_html(), 'og:url') === false, 'Term-link error omits URL tags');
$GLOBALS['term_link'] = 'https://example.test/category/term/';
$GLOBALS['term_meta'] = [];
$GLOBALS['post']->description = '';
$t->check(strpos(head_html(), 'name="description"') === false, 'Empty term description omitted');
foreach (['post_tag', 'destination'] as $tax) {
    $GLOBALS['archive'] = $tax;
    $GLOBALS['post']->taxonomy = $tax;
    $t->same('Term &amp; Test - Xenios', Frontend::filter_document_title(''), 'Public archive supported: ' . $tax);
}
$GLOBALS['post']->taxonomy = 'hidden';
$t->same('', head_html(), 'Private taxonomy excluded');
$GLOBALS['post']->taxonomy = 'nonqueryable';
$t->same('', head_html(), 'Non-queryable taxonomy excluded');
$GLOBALS['post']->taxonomy = 'destination';
foreach (['search', 'feed', '404', 'embed'] as $context) {
    $GLOBALS['excluded_archive'] = $context;
    $t->same('', head_html(), 'Unsupported term query excluded: ' . $context);
}
$GLOBALS['excluded_archive'] = '';
$GLOBALS['post'] = $old_post;
$GLOBALS['archive'] = '';
$GLOBALS['singular'] = true;
// Posts index: reuse the assigned page, or derive metadata from existing site settings.
$GLOBALS['singular'] = false;
$GLOBALS['home'] = true;
$GLOBALS['archive'] = '';
$GLOBALS['paged'] = 1;
$GLOBALS['wp_rewrite'] = new RewriteDouble();
$GLOBALS['trailing_slash'] = true;
$GLOBALS['options']['show_on_front'] = 'page';
$GLOBALS['options']['page_for_posts'] = 3;
$GLOBALS['post'] = new WP_Post();
$GLOBALS['post']->ID = 3;
$GLOBALS['post']->post_type = 'page';
$GLOBALS['type'] = 'page';
$GLOBALS['post_fields'] = ['post_title' => 'Blog &amp; news', 'post_excerpt' => 'Blog excerpt', 'post_content' => 'Blog content'];
$GLOBALS['thumbnail'] = 7;
$GLOBALS['options'][Meta::OPTION_THUMBNAIL] = 8;
$t->same('Blog &amp; news - Xenios', Frontend::filter_document_title(''), 'Posts page default title uses assigned page');
$t->same('Earlier title', Frontend::filter_document_title('Earlier title'), 'Earlier posts index title respected');
$html = head_html();
$t->check(strpos($html, 'name="description" content="Blog excerpt"') !== false, 'Posts page description uses existing excerpt fallback');
$t->check(strpos($html, 'rel="canonical" href="https://example.test/post-3/"') !== false && substr_count($html, 'rel="canonical"') === 1, 'Posts page has exactly one archive canonical');
$t->check(strpos($html, 'og:type" content="website"') !== false, 'Posts page OG type website');
$t->check(strpos($html, 'image-7.jpg') !== false && strpos($html, 'image-8.jpg') === false, 'Posts page uses assigned page featured image');
$t->same($robots, Frontend::filter_robots($robots), 'Posts page default robots ignores loop post noindex');
$GLOBALS['meta'][3] = [Meta::KEY_TITLE => 'Custom blog', Meta::KEY_DESCRIPTION => 'Custom blog description', Meta::KEY_CANONICAL => $custom_canonical, Meta::KEY_NOINDEX => '1'];
$t->same('Custom blog', Frontend::filter_document_title(''), 'Posts page custom title wins');
$html = head_html();
$t->check(strpos($html, 'name="description" content="Custom blog description"') !== false, 'Posts page custom description wins');
$t->check(strpos($html, 'rel="canonical" href="' . esc_url($custom_canonical)) !== false && strpos($html, 'og:url" content="' . esc_url($custom_canonical)) !== false, 'Posts page custom canonical and social URL match');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots + ['index' => true]), 'Posts page noindex preserves existing robots');
$t->same('https://example.test/post-3/', wp_get_canonical_url(3), 'Archive override does not affect core canonical filter');
$GLOBALS['paged'] = 2;
$t->same('Custom blog - Page 2', Frontend::filter_document_title(''), 'Paginated posts page title');
$html = head_html();
$t->check(strpos($html, 'rel="canonical" href="https://example.test/post-3/page/2/"') !== false && strpos($html, 'og:url" content="https://example.test/post-3/page/2/"') !== false, 'Posts page pagination ignores page-one canonical override');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots), 'Posts page noindex applies to page two');
$GLOBALS['wp_rewrite']->pretty = false;
$GLOBALS['post_permalink'] = 'https://example.test/?page_id=3';
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/?page_id=3&amp;paged=2"') !== false, 'Plain posts page pagination');
$GLOBALS['post_permalink'] = null;
$GLOBALS['wp_rewrite'] = new RewriteDouble();
$GLOBALS['paged'] = 1;
$GLOBALS['meta'][3][Meta::KEY_CANONICAL] = 'invalid';
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/post-3/"') !== false, 'Invalid posts page override falls back');
$GLOBALS['thumbnail'] = 99;
$t->check(strpos(head_html(), 'image-8.jpg') !== false, 'Posts page invalid image falls back globally');
$GLOBALS['post']->post_password = 'secret';
$t->same('', head_html(), 'Protected posts page metadata excluded');
$t->same('', Frontend::filter_document_title(''), 'Protected posts page title excluded');
$t->same($robots, Frontend::filter_robots($robots), 'Protected posts page robots left to WordPress');
$GLOBALS['post']->post_password = '';
$GLOBALS['public'] = false;
$t->same('', head_html(), 'Non-public posts page excluded');
$GLOBALS['public'] = true;
$GLOBALS['post']->ID = 1;
$t->same('', head_html(), 'Unrelated queried post cannot supply posts page metadata');
$GLOBALS['post']->ID = 3;
$GLOBALS['post']->post_type = 'post';
$t->same('', head_html(), 'Invalid posts page type excluded');
$GLOBALS['post']->post_type = 'page';
$GLOBALS['options']['page_for_posts'] = 0;
$t->same('', head_html(), 'Missing posts page excluded');
$GLOBALS['options']['page_for_posts'] = 3;
// Latest-posts homepage ignores a stale assigned posts page and all loop metadata.
$GLOBALS['options']['show_on_front'] = 'posts';
$GLOBALS['post'] = $old_post;
$GLOBALS['thumbnail'] = 7;
$GLOBALS['tagline'] = 'News &amp; updates';
$t->same('Xenios', Frontend::filter_document_title(''), 'Latest-posts homepage uses site name only');
$html = head_html();
$t->check(strpos($html, 'name="description" content="News &amp; updates"') !== false, 'Homepage description uses sanitized tagline');
$t->check(strpos($html, 'rel="canonical" href="https://example.test/"') !== false && substr_count($html, 'rel="canonical"') === 1, 'Homepage canonical is the root');
$t->check(strpos($html, 'og:url" content="https://example.test/"') !== false && strpos($html, 'og:type" content="website"') !== false, 'Homepage OG URL and type');
$t->check(strpos($html, 'twitter:title" content="Xenios"') !== false && strpos($html, 'twitter:description" content="News &amp; updates"') !== false, 'Homepage social tag parity');
$t->check(strpos($html, 'image-8.jpg') !== false && strpos($html, 'image-7.jpg') === false, 'Latest-posts homepage uses global image, not loop image');
$t->same($robots, Frontend::filter_robots($robots), 'Latest-posts homepage leaves core robots unchanged');
$t->same($robots + ['noindex' => true], Frontend::filter_robots($robots + ['noindex' => true]), 'Latest-posts homepage preserves site-wide indexing restriction');
$GLOBALS['paged'] = 2;
$t->same('Xenios - Page 2', Frontend::filter_document_title(''), 'Latest-posts homepage paginated title');
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/page/2/"') !== false, 'Latest-posts homepage page two self-canonical');
$GLOBALS['home_url'] = 'https://example.test/subsite/';
$GLOBALS['wp_rewrite']->index_permalinks = true;
$GLOBALS['wp_rewrite']->pagination_base = 'seite';
$GLOBALS['trailing_slash'] = false;
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/subsite/index.php/seite/2"') !== false, 'Homepage honors subdirectory and index permalinks');
$GLOBALS['wp_rewrite']->pretty = false;
$t->check(strpos(head_html(), 'rel="canonical" href="https://example.test/subsite/?paged=2"') !== false, 'Latest-posts homepage plain pagination');
$GLOBALS['home_url'] = 'https://example.test/';
$GLOBALS['wp_rewrite'] = new RewriteDouble();
$GLOBALS['trailing_slash'] = true;
$GLOBALS['paged'] = 1;
$GLOBALS['tagline'] = '';
$t->check(strpos(head_html(), 'name="description"') === false, 'Empty site tagline omitted');
foreach (['search', 'feed', '404', 'embed'] as $context) {
    $GLOBALS['excluded_archive'] = $context;
    $t->same('', head_html(), 'Unsupported posts index query excluded: ' . $context);
}
$GLOBALS['excluded_archive'] = '';
$GLOBALS['preview'] = true;
$t->same('', head_html(), 'Posts index preview excluded');
$GLOBALS['preview'] = false;
$GLOBALS['home'] = false;
$GLOBALS['singular'] = true;
$GLOBALS['post'] = $old_post;
$t->same(false, Compat::conflicting_seo_active(), 'No SEO plugin detected');
// Preview context uses explicit public sample IDs and first-page metadata, not the main query.
function get_post($id) { $post = new WP_Post(); $post->ID=$id; $post->post_type=$id===2||$id===3?'page':($id===6?'attachment':($id===8?'internal':'post')); $post->post_status=$id===7?'draft':'publish'; $post->post_password=$id===4?'protected':''; return $id===99?null:$post; }
function get_term($id) { $term=new WP_Term(); $term->term_id=$id; $term->taxonomy=$id===2?'hidden':'category'; return $term; }
function current_user_can($cap,$id) { return $id!==5; }
function get_post_type_object($type) { return in_array($type,['tour','post','page','internal'],true)?(object)['public'=>$type!=='internal','has_archive'=>$type==='tour','labels'=>(object)['name'=>'Tours']]:null; }
function is_post_type_viewable($type) { return $type->public; }
function get_post_type_archive_link($type) { return 'https://example.test/tours/'; }
$GLOBALS['public']=true;$GLOBALS['singular']=false;$GLOBALS['preview']=false;$GLOBALS['home']=false;$GLOBALS['archive']='';$GLOBALS['paged']=4;
$GLOBALS['options']['show_on_front']='page';$GLOBALS['options']['page_on_front']=2;$GLOBALS['options']['page_for_posts']=3;
$GLOBALS['meta'][1][Meta::KEY_CANONICAL]='https://example.test/custom/';
$sampleBefore=$GLOBALS['post'];$sampleOptions=$GLOBALS['options'];$sampleMeta=$GLOBALS['meta'];
$sample=Frontend::schema_sample_context('post',1);
$t->same('post',$sample['kind'],'Preview resolves explicit public post');
$t->same('https://example.test/custom/',$sample['url'],'Preview applies stored canonical without singular query');
$t->same(1,$sample['post']->ID,'Preview never inherits unrelated loop post');
$t->same(null,Frontend::schema_sample_context('post',4),'Preview rejects password-protected post');
$t->same(null,Frontend::schema_sample_context('post',5),'Preview rejects unreadable post');
$t->same(null,Frontend::schema_sample_context('post',99),'Preview rejects missing post');
$t->same(null,Frontend::schema_sample_context('post',6),'Preview rejects direct attachment samples');
$t->same(null,Frontend::schema_sample_context('post',7),'Preview rejects unpublished samples');
$t->same(null,Frontend::schema_sample_context('post',8),'Preview rejects nonpublic content type even when viewable');
$t->same(null,Frontend::schema_sample_context('post',1,'page'),'Preview rejects post sample outside chosen type');
$t->same(null,Frontend::schema_sample_context('term',1,'post_tag'),'Preview rejects term outside chosen taxonomy');
$GLOBALS['public']=false;$t->same(null,Frontend::schema_sample_context('post',1),'Preview rejects non-public content');$GLOBALS['public']=true;
$t->same('term',Frontend::schema_sample_context('term',1)['kind'],'Preview resolves public taxonomy term');
$t->same(null,Frontend::schema_sample_context('term',2),'Preview rejects non-public taxonomy');
$t->check(!str_contains(Frontend::schema_sample_context('term',1)['title'](),'Page 4'),'Preview taxonomy title always first page');
$t->same('index',Frontend::schema_sample_context('post',3)['kind'],'Assigned posts page previews as index');
$t->same(3,Frontend::schema_sample_context('index')['post']->ID,'Index sample resolves assigned page');
$t->same(true,Frontend::schema_sample_context('homepage')['front'],'Static homepage sample recognized');
$t->same(2,Frontend::schema_sample_context('homepage')['post']->ID,'Homepage sample resolves assigned page');
$t->same('post_type_archive',Frontend::schema_sample_context('archive',0,'tour')['kind'],'Preview supports public post type archive');
$t->same(null,Frontend::schema_sample_context('archive',0,'missing'),'Preview rejects nonexistent archive');
$t->same($sampleBefore,$GLOBALS['post'],'Preview does not mutate current post');
$t->same($sampleOptions,$GLOBALS['options'],'Preview context does not persist options');
$t->same($sampleMeta,$GLOBALS['meta'],'Preview context does not persist metadata');
$GLOBALS['options']['show_on_front']='posts';
$t->same('index',Frontend::schema_sample_context('homepage')['kind'],'Latest posts homepage previews as index');
$t->same(null,Frontend::schema_sample_context('homepage')['post'],'Latest posts homepage has no loop post');
$GLOBALS['public']=true;$GLOBALS['singular']=true;$GLOBALS['preview']=false;$GLOBALS['home']=false;$GLOBALS['archive']='';$GLOBALS['paged']=1;
// Core REST uses the registered meta read path independently of the edit auth callback.
class WP_REST_Response {
    public function __construct(private array $data) {}
    public function get_data() { return $this->data; }
    public function set_data($data) { $this->data=$data; }
}
$restMeta=[Meta::KEY_TITLE=>'title',Meta::KEY_DESCRIPTION=>'private',Meta::KEY_CANONICAL=>'https://example.test/',Meta::KEY_NOINDEX=>true,Meta::KEY_SITEMAP_EXCLUDE=>true,'another_plugin'=>'keep'];
$restRequest=new class { public string $context='view'; public function get_param($key) { return $this->context; } };
$restFilter=fn($post)=>Meta::filter_rest_metadata(new WP_REST_Response(['meta'=>$restMeta,'title'=>'keep']),$post,$restRequest)->get_data();
$t->same($restMeta,$restFilter(get_post(1))['meta'],'Public REST metadata remains available');
$t->same(['another_plugin'=>'keep'],$restFilter(get_post(4))['meta'],'Protected REST response omits only Xenios metadata');
$restRequest->context='embed';
$t->same(['another_plugin'=>'keep'],$restFilter(get_post(4))['meta'],'Protected embed REST response does not disclose SEO fields');
$restRequest->context='edit';
$t->same($restMeta,$restFilter(get_post(4))['meta'],'Authorized protected post edit retains metadata');
$deniedPost=get_post(5);$deniedPost->post_password='secret';
$t->same(['another_plugin'=>'keep'],$restFilter($deniedPost)['meta'],'Unauthorized edit context cannot disclose protected metadata');
$GLOBALS['public']=false;$restRequest->context='view';
$t->same(['another_plugin'=>'keep'],$restFilter(get_post(1))['meta'],'Nonpublic REST representation omits SEO fields');
$GLOBALS['public']=true;
$t->same(['title'=>'keep'],Meta::filter_rest_metadata(new WP_REST_Response(['title'=>'keep']),get_post(4),$restRequest)->get_data(),'REST field projection without meta is untouched');
foreach (['feed','embed','404','search'] as $excluded) {
    $GLOBALS['excluded_archive']=$excluded;
    $t->same('',head_html(),'Singular excluded query emits no SEO head: '.$excluded);
}
$GLOBALS['excluded_archive']='';
// The editor and frontend now share these read-only fallback resolvers.
$GLOBALS['post_fields']['post_excerpt']='<p>Saved &amp; public excerpt.</p>[demo]';
$GLOBALS['meta'][1][Meta::KEY_DESCRIPTION]='Custom description';
$t->same('Saved & public excerpt.',Frontend::fallback_post_description(1),'Preview fallback ignores the current custom description');
$t->same('First & second. More.',Frontend::description_from_text('<p>First &amp; second.</p><p>More.</p>[demo]'),'Term preview fallback uses the same text sanitizer');
$GLOBALS['options'][Meta::OPTION_THUMBNAIL]=8;
$GLOBALS['thumbnail']=7;
$t->same(7,Frontend::social_image(1)['id'],'Shared social resolver prefers the featured attachment');
$t->same('https://example.test/image-7.jpg',Frontend::social_image(1)['url'],'Shared social resolver returns actual featured URL');
$t->same(8,Frontend::social_image(0)['id'],'Term preview uses site fallback instead of loop post');
$GLOBALS['thumbnail']=99;
$t->same(8,Frontend::social_image(1)['id'],'Missing featured attachment falls back to the site image');
$GLOBALS['options'][Meta::OPTION_THUMBNAIL]=0;
$t->same(['id'=>0,'url'=>'','alt'=>''],Frontend::social_image(1),'No image omits all image data');
if (true) { class WPSEO_Frontend {} }
$t->same(true, Compat::conflicting_seo_active(), 'Yoast class detection without version constant');
$t->same('Other SEO title', Frontend::filter_document_title('Other SEO title'), 'Conflicting SEO title unchanged');
$t->same('', head_html(), 'Conflicting SEO plugin suppresses all Xenios tags');
$t->same($default_canonical, wp_get_canonical_url(1), 'Conflicting SEO plugin canonical unchanged');
$t->same($robots, Frontend::filter_robots($robots), 'Conflicting SEO plugin robots unchanged');
$GLOBALS['singular'] = false;
$GLOBALS['post'] = new WP_Term();
$GLOBALS['archive'] = 'category';
$GLOBALS['term_meta'][1][Meta::KEY_NOINDEX] = '1';
$t->same('', head_html(), 'SEO conflict suppresses taxonomy output');
$t->same('', Frontend::filter_document_title(''), 'SEO conflict suppresses taxonomy title');
$t->same($robots, Frontend::filter_robots($robots), 'SEO conflict leaves taxonomy robots unchanged');
$GLOBALS['archive'] = '';
$GLOBALS['home'] = true;
$t->same('', head_html(), 'SEO conflict suppresses latest-posts homepage output');
$t->same('', Frontend::filter_document_title(''), 'SEO conflict suppresses latest-posts homepage title');
$GLOBALS['options']['show_on_front'] = 'page';
$GLOBALS['post'] = new WP_Post();
$GLOBALS['post']->ID = 3;
$GLOBALS['post']->post_type = 'page';
$t->same('', head_html(), 'SEO conflict suppresses dedicated posts page output');
$t->same($robots, Frontend::filter_robots($robots), 'SEO conflict leaves posts page robots unchanged');
$t->finish();
