<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Admin
{
    private static $settings_hook = false;
    public static function init()
    {
        // One native form for both Classic and Gutenberg.
        add_action('add_meta_boxes', [__CLASS__, 'add_metabox'], 10, 2);
        add_action('save_post', [__CLASS__, 'save_metabox'], 10, 2);
        // Native category, tag and custom taxonomy edit screens.
        add_action('current_screen', [__CLASS__, 'register_term_editor']);
        add_action('edited_term', [__CLASS__, 'save_term'], 10, 3);
        // Settings
        add_action('admin_menu', [__CLASS__, 'add_settings_page']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'maybe_enqueue_settings_media']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_editor_assets']);
        // Run before WordPress checks permission for the old Settings URL.
        add_action('admin_menu', [__CLASS__, 'redirect_legacy_settings'], 1);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_style']);
    }

    public static function enqueue_editor_assets($hook)
    {
        $screen = get_current_screen();
        if (! $screen) return;
        if ($screen->base === 'post') {
            $type = get_post_type_object($screen->post_type);
            if (! $type || ! $type->public) return;
        } elseif ($screen->base !== 'term' || ! Meta::supports_taxonomy($screen->taxonomy)) {
            return;
        }
        // The block editor store supplies live title and featured-image changes.
        $deps = $screen->is_block_editor() ? ['wp-data', 'wp-editor', 'wp-core-data', 'wp-html-entities'] : [];
        wp_enqueue_script('xseo-admin', XSEO_URL . 'assets/admin.js', $deps, XSEO_VERSION, true);
        wp_enqueue_style('xseo-admin', XSEO_URL . 'assets/admin.css', [], XSEO_VERSION);
    }

    public static function maybe_enqueue_settings_media($hook)
    {
        if (self::$settings_hook && $hook === self::$settings_hook && self::settingsTab() === 'seo') wp_enqueue_media();
    }

    public static function settingsTab(): string { return AdminUI::tab(AdminUI::SETTINGS_TABS, 'seo'); }
    public static function isSettingsHook($hook): bool { return self::$settings_hook && $hook === self::$settings_hook; }
    public static function enqueue_admin_style($hook): void
    {
        if (! current_user_can('manage_options')) return;
        if (in_array($hook, [self::$settings_hook, \XeniosSEO\Schema\Admin::menuHook(), Migration::menuHook(), RedirectAdmin::menuHook()], true) && $hook) {
            wp_enqueue_style('xseo-admin-ui', XSEO_URL . 'assets/admin-ui.css', [], XSEO_VERSION);
            wp_enqueue_script('xseo-admin-ui', XSEO_URL . 'assets/admin-ui.js', [], XSEO_VERSION, true);
        }
    }

    public static function add_settings_page()
    {
        $icon_file = XSEO_DIR . 'assets/menu-icon.svg';
        $svg = is_readable($icon_file) ? file_get_contents($icon_file) : false;
        $hook = add_menu_page('Xenios SEO — Schema Mappings', 'Xenios SEO', 'manage_options', AdminUI::PARENT,
            [\XeniosSEO\Schema\Admin::class, 'settings'],
            $svg ? 'data:image/svg+xml;base64,' . base64_encode($svg) : 'dashicons-visibility');
        \XeniosSEO\Schema\Admin::menu($hook);
        RedirectAdmin::menu();
        Migration::menu();
        self::$settings_hook = add_submenu_page(AdminUI::PARENT, 'Xenios SEO — Settings', 'Settings', 'manage_options', AdminUI::SETTINGS, [__CLASS__, 'render_settings_page']);
        if (self::$settings_hook) add_action('load-' . self::$settings_hook, [Meta::class, 'prepare_settings']);
    }

    /** Keep old Settings bookmarks working, without redirecting POST operations. */
    public static function redirect_legacy_settings(): void
    {
        global $pagenow;
        if (!in_array($pagenow, ['options-general.php','admin.php'], true) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
            || ! current_user_can('manage_options')) return;
        $page = $_GET['page'] ?? '';
        if ($page === 'xenios-seo-sitemaps') { wp_safe_redirect(AdminUI::settingsUrl('sitemaps', isset($_GET['updated']) && $_GET['updated']==='1' ? ['updated'=>'1'] : [])); exit; }
        if ($pagenow !== 'options-general.php' || ! in_array($page, ['xenios-seo', 'xenios-seo-schema'], true)) return;
        $args = ['page' => $page];
        foreach (['tab', 'view', 'mapping', 'schema', 'updated', 'settings-updated', 'added', 'skipped', 'reset'] as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function register_settings()
    {
        // Site-wide fallback image (optional)
        register_setting('xseo', 'xseo_default_thumbnail_id', [
            'type' => 'integer',
            'sanitize_callback' => [Meta::class, 'sanitize_thumbnail']
        ]);

        add_settings_section('xseo_main', __('Global Defaults', 'xenios-seo'), function () {
            echo '<p>' . esc_html__('Fallback image used when no featured image is available, including taxonomy archives and the latest-posts homepage.', 'xenios-seo') . '</p>';
        }, 'xseo');

        add_settings_field(
            'xseo_default_thumbnail_id',
            __('Default Social Thumbnail', 'xenios-seo'),
            [__CLASS__, 'field_default_thumbnail'],
            'xseo',
            'xseo_main'
        );
        register_setting('xseo_crawl', Crawl::OPTION, ['type' => 'array', 'sanitize_callback' => [Crawl::class, 'sanitize']]);
        add_settings_section('xseo_crawl', __('Crawl Optimization', 'xenios-seo'), static function () {
            echo '<p>Optional cleanup of unused WordPress features. Enable only what your website does not need.</p>';
        }, 'xseo_crawl');
        add_settings_field('xseo_crawl_options', __('Cleanup settings', 'xenios-seo'), [Crawl::class, 'renderSettings'], 'xseo_crawl', 'xseo_crawl');
    }

    /** Settings field: Media Library picker with preview; stores attachment ID */
    public static function field_default_thumbnail()
    {
        $attachment_id = (int) get_option('xseo_default_thumbnail_id', 0);
        $img_url = $attachment_id ? wp_get_attachment_image_url($attachment_id, 'medium') : '';
?>
        <style>
            .xseo-admin .xseo-media-wrap {
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .xseo-admin .xseo-media-thumb {
                width: 80px;
                height: 80px;
                border: 1px solid #ccd0d4;
                background: #f6f7f7;
                display: flex;
                align-items: center;
                justify-content: center;
                overflow: hidden;
                border-radius: 4px;
            }

            .xseo-admin .xseo-media-thumb img {
                max-width: 100%;
                max-height: 100%;
                display: block;
            }

            .xseo-admin .xseo-media-actions .button {
                margin-right: 6px;
            }

            .xseo-admin .xseo-media-subtle {
                font-size: 12px;
                opacity: .8;
                margin-top: 4px;
            }
        </style>
        <div class="xseo-media-wrap">
            <div class="xseo-media-thumb" id="xseo_thumb_preview">
                <?php if ($img_url) : ?>
                    <img src="<?php echo esc_url($img_url); ?>" alt="" />
                <?php else: ?>
                    <span><?php echo esc_html__('No image', 'xenios-seo'); ?></span>
                <?php endif; ?>
            </div>
            <div class="xseo-media-actions">
                <input type="hidden" id="xseo_default_thumbnail_id" name="xseo_default_thumbnail_id" value="<?php echo esc_attr($attachment_id); ?>" />
                <button type="button" class="button" id="xseo_pick_image"><?php echo esc_html__('Select image', 'xenios-seo'); ?></button>
                <button type="button" class="button" id="xseo_remove_image" <?php disabled(! $attachment_id); ?>><?php echo esc_html__('Remove', 'xenios-seo'); ?></button>
                <div class="xseo-media-subtle"><?php echo esc_html__('Used for taxonomy archives, the latest-posts homepage and pages or posts without a Featured Image.', 'xenios-seo'); ?></div>
            </div>
        </div>

        <script>
            (function() {
                // Requires wp_enqueue_media() (enqueued on this page only)
                const pickBtn = document.getElementById('xseo_pick_image');
                const removeBtn = document.getElementById('xseo_remove_image');
                const hidden = document.getElementById('xseo_default_thumbnail_id');
                const preview = document.getElementById('xseo_thumb_preview');

                let frame;

                function setPreview(id, url) {
                    hidden.value = id || 0;
                    preview.textContent = '';
                    const node = document.createElement(url ? 'img' : 'span');
                    if (url) {
                        node.src = url;
                        node.alt = '';
                    } else {
                        node.textContent = <?php echo wp_json_encode(__('No image', 'xenios-seo'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    }
                    preview.appendChild(node);
                    if (removeBtn) removeBtn.disabled = !id;
                }

                if (pickBtn) {
                    pickBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        if (frame) {
                            frame.open();
                            return;
                        }

                        frame = wp.media({
                            title: '<?php echo esc_js(__('Select Default Social Thumbnail', 'xenios-seo')); ?>',
                            library: {
                                type: 'image'
                            },
                            button: {
                                text: '<?php echo esc_js(__('Use image', 'xenios-seo')); ?>'
                            },
                            multiple: false
                        });

                        frame.on('select', function() {
                            const selected = frame.state().get('selection').first();
                            if (!selected) return;
                            const attachment = selected.toJSON();
                            const url = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                            setPreview(attachment.id, url);
                        });

                        frame.open();
                    });
                }

                if (removeBtn) {
                    removeBtn.addEventListener('click', function(e) {
                        e.preventDefault();
                        setPreview(0, '');
                    });
                }
            })();
        </script>
    <?php
    }

    public static function render_settings_page()
    {
        if (! current_user_can('manage_options')) return;
        $tab=self::settingsTab();
        echo '<div class="wrap xseo-admin"><h1>Xenios SEO — Settings</h1>';
        AdminUI::tabs(AdminUI::SETTINGS,AdminUI::SETTINGS_TABS,$tab);
        echo '<section class="xseo-card xseo-tab-card">';
        if ($tab==='sitemaps') SitemapAdmin::render();
        elseif ($tab==='redirects') RedirectAdmin::renderSettings();
        else {
            $group=$tab==='crawl'?'xseo_crawl':'xseo';
            settings_errors();
            echo '<form action="options.php" method="post">';
            settings_fields($group);
            do_settings_sections($group);
            submit_button();
            echo '</form>';
        }
        echo '</section></div>';
    }

    public static function add_metabox($post_type, $post)
    {
        $type = get_post_type_object($post_type);
        if (! $type || ! $type->public || ! current_user_can('edit_post', $post->ID)) return;
        add_meta_box('xseo_meta', __('Xenios SEO', 'xenios-seo'), [__CLASS__, 'render_metabox'], $post_type,
            'normal', 'default', ['__block_editor_compatible_meta_box' => true]);
    }

    public static function register_term_editor($screen)
    {
        if ($screen->base === 'term' && Meta::supports_taxonomy($screen->taxonomy)) {
            add_action($screen->taxonomy . '_edit_form_fields', [__CLASS__, 'render_term_fields']);
        }
    }

    public static function render_term_fields($term)
    {
        if (! $term instanceof \WP_Term || ! Meta::supports_taxonomy($term->taxonomy)
            || ! current_user_can('edit_term', $term->term_id)) return;
        $id = $term->term_id;
        $link = get_term_link($term);
        echo '<tr class="form-field"><th scope="row">' . esc_html__('Xenios SEO', 'xenios-seo') . '</th><td>';
        wp_nonce_field('xseo_term_save_' . $id, 'xseo_term_nonce');
        self::open_editor('term', $id, current_user_can('manage_options'), is_wp_error($link) ? '' : $link,
            Frontend::description_from_text($term->description));
        self::render_fields(
            get_term_meta($id, Meta::KEY_TITLE, true), get_term_meta($id, Meta::KEY_DESCRIPTION, true),
            Meta::format_title($term->name), get_term_meta($id, Meta::KEY_CANONICAL, true),
            is_wp_error($link) ? '' : $link, Meta::sanitize_noindex(get_term_meta($id, Meta::KEY_NOINDEX, true)),
            __('Leave empty to use the term archive URL. Paginated archives retain their own canonical URLs.', 'xenios-seo'),
            Meta::sanitize_noindex(get_term_meta($id, Meta::KEY_SITEMAP_EXCLUDE, true))
        );
        self::render_preview();
        self::close_editor($term, current_user_can('manage_options'));
        echo '</td></tr>';
    }

    public static function render_metabox($post)
    {
        if (! current_user_can('edit_post', $post->ID)) return;
        wp_nonce_field('xseo_meta_save', 'xseo_meta_nonce');
        $schema = current_user_can('manage_options');
        self::open_editor('post', (int) $post->ID, $schema, get_permalink($post->ID) ?: '', Frontend::fallback_post_description($post->ID));
        self::render_preview();
        self::render_fields(
            get_post_meta($post->ID, Meta::KEY_TITLE, true), get_post_meta($post->ID, Meta::KEY_DESCRIPTION, true),
            Meta::default_title($post->ID), get_post_meta($post->ID, Meta::KEY_CANONICAL, true),
            get_permalink($post->ID) ?: '', Meta::sanitize_noindex(get_post_meta($post->ID, Meta::KEY_NOINDEX, true)),
            __('Leave empty to use the default WordPress canonical URL.', 'xenios-seo'),
            Meta::sanitize_noindex(get_post_meta($post->ID, Meta::KEY_SITEMAP_EXCLUDE, true))
        );
        self::close_editor($post, $schema);
    }

    private static function open_editor(string $kind, int $id, bool $schema, string $url, string $description): void
    {
        $source = $kind === 'post' ? $id : 0;
        $fallback = Frontend::social_image(0);
        $image = $source ? Frontend::social_image($source) : $fallback;
        $state = ['kind' => $kind, 'siteName' => Meta::site_name(), 'url' => $url, 'description' => $description,
            'featuredId' => $source ? (int) get_post_thumbnail_id($source) : 0,
            'image' => esc_url_raw($image['url'], ['http', 'https']),
            'fallbackImage' => esc_url_raw($fallback['url'], ['http', 'https'])];
        echo '<div class="xseo-content-editor"><script type="application/json" class="xseo-content-state">'
            . wp_json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
        if ($schema) {
            echo '<div class="xseo-tabs" data-xseo-tablist="editor" role="tablist" aria-label="' . esc_attr__('Xenios SEO settings', 'xenios-seo') . '" hidden>';
            self::tab('editor', 'seo', __('SEO', 'xenios-seo'));
            self::tab('editor', 'schema', __('Schema', 'xenios-seo'));
            echo '</div>';
        }
        self::panel('editor', 'seo');
    }

    private static function tab(string $group, string $key, string $label): void
    {
        $id = 'xseo-' . $group . '-' . $key;
        echo '<button type="button" role="tab" id="' . esc_attr($id . '-tab') . '" aria-controls="' . esc_attr($id . '-panel') . '" data-xseo-tab="' . esc_attr($key) . '">' . esc_html($label) . '</button>';
    }

    private static function panel(string $group, string $key): void
    {
        $id = 'xseo-' . $group . '-' . $key;
        echo '<div id="' . esc_attr($id . '-panel') . '" data-xseo-panel="' . esc_attr($group . ':' . $key) . '">';
    }

    private static function close_editor($object, bool $schema): void
    {
        echo '</div>';
        if ($schema) {
            self::panel('editor', 'schema');
            if ($object instanceof \WP_Term) \XeniosSEO\Schema\Admin::termEditor($object);
            else \XeniosSEO\Schema\Admin::postEditor($object);
            echo '</div>';
        }
        echo '</div>';
    }

    private static function render_preview(): void
    {
        echo '<section class="xseo-snippet-preview" hidden><h3>' . esc_html__('Preview', 'xenios-seo') . '</h3>';
        echo '<div class="xseo-tabs" data-xseo-tablist="preview" role="tablist" aria-label="' . esc_attr__('Preview platform', 'xenios-seo') . '" hidden>';
        self::tab('preview', 'google', 'Google');
        self::tab('preview', 'meta', 'Meta');
        self::tab('preview', 'twitter', 'X / Twitter');
        echo '</div>';
        self::panel('preview', 'google');
        echo '<div class="xseo-google-card"><div class="xseo-preview-site"></div><div class="xseo-preview-url"></div><div class="xseo-preview-title"></div><div class="xseo-preview-description"></div></div></div>';
        foreach (['meta', 'twitter'] as $platform) {
            self::panel('preview', $platform);
            echo '<div class="xseo-social-card xseo-social-' . esc_attr($platform) . '"><img class="xseo-preview-image" alt="" hidden><div class="xseo-preview-copy"><div class="xseo-preview-domain"></div><div class="xseo-preview-title"></div><div class="xseo-preview-description"></div></div></div></div>';
        }
        echo '<p class="description">' . esc_html__('Illustrative only. Search engines and social platforms may display different content. Empty descriptions use saved content; save the post or term to refresh that fallback. URLs reflect the saved permalink unless a canonical override is entered.', 'xenios-seo') . '</p></section>';
    }

    /** Shared native inputs for Classic Editor and term editing. */
    private static function render_fields($title, $desc, $placeholder_title, $canonical, $canonical_placeholder, $noindex, $canonical_help, $sitemap_exclude)
    {
    ?>
        <div style="margin: 1em 0;">
            <label for="xseo_title"><strong><?php echo esc_html__('Meta Title', 'xenios-seo'); ?></strong></label><br />
        <div class="xseo-row">
            <input type="text" id="xseo_title" name="xseo_title"
                value="<?php echo esc_attr($title); ?>"
                class="widefat"
                placeholder="<?php echo esc_attr($placeholder_title); ?>" />
            <button type="button" class="button" id="xseo_use_placeholder"><?php echo esc_html__('Use placeholder', 'xenios-seo'); ?></button>
        </div>
        <div id="xseo_title_counter" class="xseo-counter"></div>
        </div>

        <div style="margin: 1em 0;">
            <label for="xseo_description"><strong><?php echo esc_html__('Meta Description', 'xenios-seo'); ?></strong></label><br />
            <textarea id="xseo_description" name="xseo_description" class="widefat" rows="3"><?php echo esc_textarea($desc); ?></textarea>
        <div id="xseo_desc_counter" class="xseo-counter"></div>
        </div>

        <div style="margin: 1em 0;">
            <label for="xseo_canonical"><strong><?php echo esc_html__('Canonical URL', 'xenios-seo'); ?></strong></label><br />
            <input type="url" id="xseo_canonical" name="xseo_canonical" class="widefat"
                value="<?php echo esc_attr($canonical); ?>" placeholder="<?php echo esc_attr($canonical_placeholder); ?>" />
            <p class="description"><?php echo esc_html($canonical_help); ?></p>
        </div>
        <div style="margin: 1em 0;">
            <input type="hidden" name="xseo_noindex" value="0" />
            <label for="xseo_noindex">
                <input type="checkbox" id="xseo_noindex" name="xseo_noindex" value="1" <?php checked($noindex); ?> />
                <?php echo esc_html__('Noindex (discourage search engines from indexing this page)', 'xenios-seo'); ?>
            </label>
        </div>
        <div style="margin: 1em 0;">
            <input type="hidden" name="xseo_sitemap_exclude" value="0" />
            <label for="xseo_sitemap_exclude">
                <input type="checkbox" id="xseo_sitemap_exclude" name="xseo_sitemap_exclude" value="1" <?php checked($sitemap_exclude); ?> />
                <?php echo esc_html__('Exclude from XML sitemap', 'xenios-seo'); ?>
            </label>
            <p class="description"><?php echo esc_html__('Independent of noindex. Exclusion does not change the page URL or indexing directives.', 'xenios-seo'); ?></p>
        </div>
        <button type="button" class="button" id="xseo_clear_fields"><?php echo esc_html__('Clear Custom Fields', 'xenios-seo'); ?></button>

<?php
    }

    public static function save_metabox($post_id, $post)
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id)) return;
        if (! isset($_POST['xseo_meta_nonce']) || ! is_string($_POST['xseo_meta_nonce']) || ! wp_verify_nonce(wp_unslash($_POST['xseo_meta_nonce']), 'xseo_meta_save')) return;
        if (! current_user_can('edit_post', $post_id)) return;

        $type = get_post_type_object($post->post_type);
        if (! $type || ! $type->public || wp_is_post_autosave($post_id)) return;

        self::save_fields($post_id, 'update_post_meta', 'delete_post_meta');
    }

    public static function save_term($term_id, $tt_id, $taxonomy)
    {
        if (! Meta::supports_taxonomy($taxonomy)
            || ! isset($_POST['xseo_term_nonce']) || ! is_string($_POST['xseo_term_nonce'])
            || ! wp_verify_nonce(wp_unslash($_POST['xseo_term_nonce']), 'xseo_term_save_' . $term_id)
            || ! current_user_can('edit_term', $term_id)) {
            return;
        }
        $term = get_term($term_id, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return;
        }
        self::save_fields($term_id, 'update_term_meta', 'delete_term_meta');
    }

    private static function save_fields($id, $update, $delete)
    {
        foreach (['xseo_title' => [Meta::KEY_TITLE, 'sanitize_title'], 'xseo_description' => [Meta::KEY_DESCRIPTION, 'sanitize_description'], 'xseo_canonical' => [Meta::KEY_CANONICAL, 'sanitize_canonical'], 'xseo_noindex' => [Meta::KEY_NOINDEX, 'sanitize_noindex'], 'xseo_sitemap_exclude' => [Meta::KEY_SITEMAP_EXCLUDE, 'sanitize_noindex']] as $field => [$key, $sanitizer]) {
            if (! isset($_POST[$field]) || ! is_string($_POST[$field])) {
                continue;
            }
            $value = Meta::$sanitizer(wp_unslash($_POST[$field]));
            if ($value === '' || $value === false) {
                $delete($id, $key);
            } else {
                $update($id, $key, wp_slash($value));
            }
        }
    }
}
