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
        if ($hook !== 'settings_page_xenios-seo-schema' || self::queried('view') === 'edit' || (self::queried('view') === 'add' && self::queried('schema') !== '')) {
            wp_enqueue_media();
            wp_enqueue_script('xseo-schema-admin', XSEO_URL . 'assets/schema-admin.js', ['media-editor'], XSEO_VERSION, true);
        }
        wp_enqueue_style('xseo-schema-admin', XSEO_URL . 'assets/schema-admin.css', [], XSEO_VERSION);
    }
    private static function posted(string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    private static function queried(string $key): string {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? wp_unslash($_GET[$key]) : '';
    }
    private static function url(array $args = []): string {
        return add_query_arg(['page' => 'xenios-seo-schema'] + $args, admin_url('options-general.php'));
    }
    public static function saveSettings(): void {
        if (! current_user_can('manage_options')) { wp_die('You cannot manage schema mappings.', '', ['response' => 403]); }
        $operation = self::posted('xseo_schema_operation');
        $id = self::posted('xseo_schema_id');
        check_admin_referer('xseo_schema_settings_' . $operation . '_' . $id);
        try {
            $mappings = MappingRepository::revise(
                MappingRepository::all(), self::posted('xseo_schema_revision'), $operation, $id,
                $operation === 'delete' ? [] : Config::decode(self::posted('xseo_schema_payload'))
            );
            MappingRepository::save($mappings);
        } catch (\Throwable $error) { wp_die(esc_html($error->getMessage()), 'Schema configuration not saved', ['back_link' => true, 'response' => 400]); }
        wp_safe_redirect(self::url(['updated' => $operation === 'delete' ? 'deleted' : 'saved']));
        exit;
    }
    public static function settings(): void {
        if (! current_user_can('manage_options')) { return; }
        $mappings = MappingRepository::all();
        $view = self::queried('view');
        $id = self::queried('mapping');
        $labels = SchemaRegistry::selectableLabels();
        echo '<div class="wrap xseo-schema-settings">';
        if (defined('XENIOS_SCHEMA_VERSION') || \XeniosSEO\Compat::conflicting_seo_active()) { echo '<div class="notice notice-warning"><p>Another SEO/schema plugin is active. Xenios SEO structured data will not be rendered until that plugin is deactivated.</p></div>'; }
        if ($view === 'add') {
            $slug = self::queried('schema');
            if (isset($labels[$slug])) {
                $id = 'm-' . bin2hex(random_bytes(16));
                self::mappingForm(['id' => $id, 'name' => $labels[$slug], 'schema' => $slug, 'scope' => 'global', 'target' => '', 'enabled' => true, 'fields' => []], $mappings, 'add');
            } else {
                self::heading('Add schema mapping');
                echo '<form method="get" action="' . esc_url(admin_url('options-general.php')) . '"><input type="hidden" name="page" value="xenios-seo-schema"><input type="hidden" name="view" value="add">';
                echo '<p><label for="xseo_schema_type">Schema type</label></p><select id="xseo_schema_type" name="schema" required><option value="">Choose a schema</option>';
                foreach ($labels as $key => $label) { echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>'; }
                echo '</select> ';
                submit_button('Continue', 'primary', 'submit', false);
                echo '</form>';
            }
        } elseif (in_array($view, ['edit', 'delete'], true)) {
            if (! isset($mappings[$id])) {
                self::heading('Mapping not found');
                echo '<p>This mapping no longer exists.</p>';
            } elseif ($view === 'delete') {
                self::heading('Delete schema mapping');
                echo '<p>Delete <strong>' . esc_html($mappings[$id]['name']) . '</strong>? This mapping will no longer be emitted. References to it will be omitted and inherited overrides will become inactive.</p>';
                self::openForm('delete', $id, $mappings);
                submit_button('Delete schema mapping', 'delete');
                echo '</form>';
            } elseif (! isset($labels[$mappings[$id]['schema']])) {
                self::heading('Schema unavailable');
                echo '<p>This schema type is no longer registered. Restore the schema class or delete the mapping from the list.</p>';
            } else {
                self::mappingForm($mappings[$id], $mappings, 'edit');
            }
        } else {
            self::mappingList($mappings, $labels);
        }
        echo '</div>';
    }
    private static function heading(string $title): void {
        echo '<h1>' . esc_html($title) . '</h1><p><a href="' . esc_url(self::url()) . '">Back to schema mappings</a></p>';
    }
    private static function openForm(string $operation, string $id, array $mappings): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('xseo_schema_settings_' . $operation . '_' . $id);
        echo '<input type="hidden" name="action" value="xseo_save_schemas"><input type="hidden" name="xseo_schema_operation" value="' . esc_attr($operation) . '"><input type="hidden" name="xseo_schema_id" value="' . esc_attr($id) . '"><input type="hidden" name="xseo_schema_revision" value="' . esc_attr(MappingRepository::revision($mappings)) . '">';
    }
    private static function mappingForm(array $mapping, array $mappings, string $operation): void {
        self::heading(($operation === 'add' ? 'Add' : 'Edit') . ' schema mapping');
        echo '<p>Only enabled mappings are emitted. Map only values intended for public disclosure.</p>';
        self::openForm($operation, $mapping['id'], $mappings);
        self::editor('single', [$mapping['id'] => $mapping], [], $mappings);
        submit_button('Save schema mapping');
        echo '</form>';
    }
    private static function scopeLabel(array $mapping): string {
        $target = $mapping['target'] ?? '';
        return match ($mapping['scope'] ?? '') {
            'global' => 'All supported pages',
            'homepage' => 'Homepage',
            'posts_index' => 'Posts index',
            'post_type' => 'Post type: ' . (get_post_type_object($target)->label ?? $target),
            'post_type_archive' => 'Post type archive: ' . (get_post_type_object($target)->label ?? $target),
            'taxonomy' => 'Taxonomy archive: ' . (get_taxonomy($target)->label ?? $target),
            default => 'Unknown scope',
        };
    }
    private static function mappingList(array $mappings, array $labels): void {
        echo '<h1 class="wp-heading-inline">Xenios SEO — Schema Mappings</h1> <a class="page-title-action" href="' . esc_url(self::url(['view' => 'add'])) . '">Add New Schema</a><hr class="wp-header-end">';
        $updated = self::queried('updated');
        if (in_array($updated, ['saved', 'deleted'], true)) { echo '<div class="notice notice-success is-dismissible"><p>' . ($updated === 'saved' ? 'Schema mapping saved.' : 'Schema mapping deleted.') . '</p></div>'; }
        echo '<p>Configure independent schemas for the same content type or all supported pages. Only enabled mappings are emitted.</p>';
        echo '<table class="wp-list-table widefat fixed striped table-view-list xseo-schema-table"><thead><tr><th scope="col" class="column-primary">Mapping name</th><th scope="col">Schema type</th><th scope="col">Applies to</th><th scope="col">Status</th><th scope="col">Mapped properties</th></tr></thead><tbody>';
        if ($mappings === []) { echo '<tr class="no-items"><td colspan="5">No schema mappings yet.</td></tr>'; }
        foreach ($mappings as $id => $mapping) {
            $edit = self::url(['view' => 'edit', 'mapping' => $id]);
            $delete = self::url(['view' => 'delete', 'mapping' => $id]);
            $name = $mapping['name'] !== '' ? $mapping['name'] : '(Untitled)';
            $available = isset($labels[$mapping['schema']]);
            echo '<tr><td class="column-primary" data-colname="Mapping name"><strong>' . ($available ? '<a class="row-title" href="' . esc_url($edit) . '">' . esc_html($name) . '</a>' : esc_html($name)) . '</strong>';
            echo '<div class="row-actions">' . ($available ? '<span class="edit"><a href="' . esc_url($edit) . '">Edit</a> | </span>' : '') . '<span class="trash"><a href="' . esc_url($delete) . '">Delete</a></span></div></td>';
            echo '<td data-colname="Schema type">' . esc_html($labels[$mapping['schema']] ?? $mapping['schema']) . '</td>';
            echo '<td data-colname="Applies to">' . esc_html(self::scopeLabel($mapping)) . '</td>';
            echo '<td data-colname="Status">' . ($available ? (! empty($mapping['enabled']) ? 'Enabled' : 'Disabled') : 'Unavailable') . '</td>';
            echo '<td data-colname="Mapped properties">' . count($mapping['fields']) . '</td></tr>';
        }
        echo '</tbody></table>';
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
        $value = wp_json_encode($mode === 'local' ? $local : $mappings, JSON_INVALID_UTF8_SUBSTITUTE);
        echo '<div class="xseo-schema-editor"><input type="hidden" name="xseo_schema_payload" value="' . esc_attr($value) . '"><script type="application/json" class="xseo-schema-state">' . wp_json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . '</script><div class="xseo-schema-ui"></div><noscript>Enable JavaScript to edit structured data.</noscript></div>';
    }
}
