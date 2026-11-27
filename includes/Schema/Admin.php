<?php
declare(strict_types=1);
namespace XeniosSEO\Schema;

use XeniosSEO\Meta;
use XeniosSEO\Schema\Core\{Config, MappingRepository, SchemaRegistry};
use XeniosSEO\Schema\Enums\ValueTransformer;

/** Admin-only schema authoring. A mapping can intentionally publish mapped values. */
final class Admin
{
    public static function init(): void {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_xseo_save_schemas', [self::class, 'saveSettings']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('add_meta_boxes', [self::class, 'postBox'], 10, 2);
        add_action('save_post', [self::class, 'savePost'], 20, 2);
        add_action('current_screen', [self::class, 'termScreen']);
        add_action('edited_term', [self::class, 'saveTerm'], 20, 3);
    }
    public static function menu(): void {
        add_options_page('Xenios SEO — Schema Mappings', 'Xenios SEO Schema', 'manage_options', 'xenios-seo-schema', [self::class, 'settings']);
    }
    public static function assets(string $hook): void {
        if (! current_user_can('manage_options')) { return; }
        $screen = get_current_screen();
        if ($hook !== 'settings_page_xenios-seo-schema') {
            if (! $screen) { return; }
            if ($screen->base === 'post') {
                $type = get_post_type_object($screen->post_type);
                if (! $type || ! $type->public) { return; }
            } elseif ($screen->base === 'term') {
                if (! Meta::supports_taxonomy($screen->taxonomy)) { return; }
            } else { return; }
        }
        wp_enqueue_script('xseo-schema-admin', XSEO_URL . 'assets/schema-admin.js', [], XSEO_VERSION, true);
        wp_enqueue_style('xseo-schema-admin', XSEO_URL . 'assets/schema-admin.css', [], XSEO_VERSION);
    }
    private static function hash(array $data): string { return hash('sha256', serialize($data)); }
    private static function posted(string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    public static function saveSettings(): void {
        if (! current_user_can('manage_options')) { wp_die('You cannot manage schema mappings.', '', ['response' => 403]); }
        check_admin_referer('xseo_schema_settings');
        try {
            if (! hash_equals(self::hash(MappingRepository::all()), self::posted('xseo_schema_revision'))) { throw new \RuntimeException('Mappings changed in another session. Reload before saving.'); }
            $mappings = Config::mappings(Config::decode(self::posted('xseo_schema_payload')));
            MappingRepository::save($mappings);
        } catch (\Throwable $error) { wp_die(esc_html($error->getMessage()), 'Schema configuration not saved', ['back_link' => true, 'response' => 400]); }
        wp_safe_redirect(add_query_arg(['page' => 'xenios-seo-schema', 'updated' => '1'], admin_url('options-general.php')));
        exit;
    }
    public static function settings(): void {
        if (! current_user_can('manage_options')) { return; }
        $mappings = MappingRepository::all();
        echo '<div class="wrap"><h1>Xenios SEO — Schema Mappings</h1><p>Only enabled mappings are emitted. Add multiple schemas to a post type or taxonomy, or use a global mapping. Map only values intended for public disclosure.</p>';
        if (defined('XENIOS_SCHEMA_VERSION') || \XeniosSEO\Compat::conflicting_seo_active()) { echo '<div class="notice notice-warning"><p>Another SEO/schema plugin is active. Xenios SEO structured data will not be rendered until that plugin is deactivated.</p></div>'; }
        if (isset($_GET['updated'])) { echo '<div class="notice notice-success is-dismissible"><p>Mappings saved.</p></div>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('xseo_schema_settings');
        echo '<input type="hidden" name="action" value="xseo_save_schemas"><input type="hidden" name="xseo_schema_revision" value="' . esc_attr(self::hash($mappings)) . '">';
        self::editor('central', $mappings, []);
        submit_button('Save schema mappings');
        echo '</form></div>';
    }
    public static function postBox(string $type, $post): void {
        $object = get_post_type_object($type);
        if (! $object || ! $object->public || ! current_user_can('manage_options') || ! current_user_can('edit_post', $post->ID)) { return; }
        add_meta_box('xseo_schema', 'Xenios SEO — Structured data', [self::class, 'postEditor'], $type, 'normal', 'default', ['__block_editor_compatible_meta_box' => true]);
    }
    public static function postEditor($post): void {
        if (! current_user_can('manage_options') || ! current_user_can('edit_post', $post->ID)) { return; }
        $kind = get_option('show_on_front') === 'page' && (int) get_option('page_for_posts') === (int) $post->ID ? 'index' : 'post';
        self::localEditor($post, ['kind' => $kind, 'post' => $post, 'front' => get_option('show_on_front') === 'page' && (int) get_option('page_on_front') === (int) $post->ID]);
    }
    public static function termScreen($screen): void {
        if ($screen->base === 'term' && Meta::supports_taxonomy($screen->taxonomy)) {
            add_action($screen->taxonomy . '_edit_form_fields', [self::class, 'termEditor']);
        }
    }
    public static function termEditor($term): void {
        if (! current_user_can('manage_options') || ! current_user_can('edit_term', $term->term_id)) { return; }
        echo '<tr class="form-field"><th scope="row">Xenios SEO — Structured data</th><td>';
        self::localEditor($term, ['kind' => 'term', 'term' => $term]);
        echo '</td></tr>';
    }
    private static function localEditor($object, array $context): void {
        $id = $object instanceof \WP_Post ? 'post_' . $object->ID : 'term_' . $object->term_id;
        wp_nonce_field('xseo_schema_' . $id, 'xseo_schema_nonce');
        $central = MappingRepository::all();
        $local = MappingRepository::local($object);
        $applicable = array_filter($central, fn($mapping) => MappingRepository::matches($mapping, $context));
        echo '<p>Inherit, disable or replace a mapping for this content only. You can also add independent local schemas.</p>';
        self::editor('local', $applicable, $local, $central);
    }
    public static function savePost(int $id, $post): void {
        if (wp_is_post_revision($id) || wp_is_post_autosave($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) { return; }
        $type = get_post_type_object($post->post_type);
        if ($type && $type->public && current_user_can('edit_post', $id)) { self::saveLocal($post, 'post_' . $id); }
    }
    public static function saveTerm(int $id, int $ttId, string $taxonomy): void {
        if (! Meta::supports_taxonomy($taxonomy) || ! current_user_can('edit_term', $id)) { return; }
        $term = get_term($id, $taxonomy);
        if ($term instanceof \WP_Term) { self::saveLocal($term, 'term_' . $id); }
    }
    private static function saveLocal($object, string $nonce): void {
        if (! current_user_can('manage_options') || ! wp_verify_nonce(self::posted('xseo_schema_nonce'), 'xseo_schema_' . $nonce) || ! isset($_POST['xseo_schema_payload'])) { return; }
        try {
            MappingRepository::saveLocal($object, Config::overrides(Config::decode(self::posted('xseo_schema_payload')), MappingRepository::all()));
        } catch (\Throwable $error) {
            // Fail explicitly rather than silently discarding author input.
            wp_die(esc_html($error->getMessage()), 'Schema overrides not saved', ['response' => 400, 'back_link' => true]);
        }
    }
    private static function editor(string $mode, array $mappings, array $local, array $central = []): void {
        $schemas = [];
        foreach (SchemaRegistry::adminSelectable() as $class) { $schemas[$class::slug()] = $class::blueprint()->toArray(); }
        $types = [];
        foreach (get_post_types(['public' => true], 'objects') as $type) { $types[$type->name] = $type->label; }
        $taxonomies = [];
        foreach (get_taxonomies(['public' => true], 'objects') as $tax) { if (Meta::supports_taxonomy($tax->name)) { $taxonomies[$tax->name] = $tax->label; } }
        $state = ['mode' => $mode, 'mappings' => (object) $mappings, 'local' => (object) $local, 'central' => (object) $central, 'schemas' => $schemas,
            'types' => $types, 'taxonomies' => $taxonomies, 'sources' => Config::SOURCES,
            'sourceFields' => ['post_field' => Config::POST_FIELDS, 'site_option' => Config::SITE_OPTIONS, 'author_field' => Config::AUTHOR_FIELDS, 'term_field' => Config::TERM_FIELDS, 'seo' => Config::SEO_FIELDS],
            'transforms' => array_map(fn($item) => $item->value, ValueTransformer::cases())];
        $value = wp_json_encode($mode === 'central' ? $mappings : $local, JSON_INVALID_UTF8_SUBSTITUTE);
        echo '<div class="xseo-schema-editor"><input type="hidden" name="xseo_schema_payload" value="' . esc_attr($value) . '"><script type="application/json" class="xseo-schema-state">' . wp_json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . '</script><div class="xseo-schema-ui"></div><noscript>Enable JavaScript to edit structured data.</noscript></div>';
    }
}
