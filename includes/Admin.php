<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Admin
{
    public static function init()
    {
        // Gutenberg sidebar
        add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue_editor_assets']);
        // Classic metabox
        add_action('add_meta_boxes', [__CLASS__, 'add_metabox'], 10, 2);
        add_action('save_post', [__CLASS__, 'save_metabox'], 10, 2);
        // Native category, tag and custom taxonomy edit screens.
        add_action('current_screen', [__CLASS__, 'register_term_editor']);
        add_action('edited_term', [__CLASS__, 'save_term'], 10, 3);
        // Settings
        add_action('admin_menu', [__CLASS__, 'add_settings_page']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'maybe_enqueue_settings_media']);
        add_action('load-settings_page_xenios-seo', [Meta::class, 'prepare_settings']);
    }

    public static function enqueue_editor_assets()
    {
        $screen = get_current_screen();
        if (! $screen || ! self::supports_sidebar($screen->post_type)) {
            return;
        }
        wp_enqueue_script(
            'xseo-admin',
            XSEO_URL . 'assets/admin.js',
            ['wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-editor', 'wp-html-entities'],
            XSEO_VERSION,
            true
        );
        // Provide site name to JS for placeholders
        wp_localize_script('xseo-admin', 'XSEO_VARS', [
            'siteName' => Meta::site_name(),
        ]);
    }

    /** Enqueue media library only on our settings page */
    public static function maybe_enqueue_settings_media($hook)
    {
        if ($hook !== 'settings_page_xenios-seo') {
            return;
        }
        wp_enqueue_media(); // enables wp.media in the page
    }

    public static function add_settings_page()
    {
        add_options_page(
            __('Xenios SEO', 'xenios-seo'),
            __('Xenios SEO', 'xenios-seo'),
            'manage_options',
            'xenios-seo',
            [__CLASS__, 'render_settings_page']
        );
    }

    public static function register_settings()
    {
        // Keep only the site-wide fallback image (optional)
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
    }

    /** Settings field: Media Library picker with preview; stores attachment ID */
    public static function field_default_thumbnail()
    {
        $attachment_id = (int) get_option('xseo_default_thumbnail_id', 0);
        $img_url = $attachment_id ? wp_get_attachment_image_url($attachment_id, 'medium') : '';
?>
        <style>
            .xseo-media-wrap {
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .xseo-media-thumb {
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

            .xseo-media-thumb img {
                max-width: 100%;
                max-height: 100%;
                display: block;
            }

            .xseo-media-actions .button {
                margin-right: 6px;
            }

            .xseo-media-subtle {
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
    { ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Xenios SEO', 'xenios-seo'); ?></h1>
            <p><a href="<?php echo esc_url(admin_url('options-general.php?page=xenios-seo-schema')); ?>"><?php echo esc_html__('Manage structured data mappings', 'xenios-seo'); ?></a></p>
            <form action="options.php" method="post">
                <?php settings_fields('xseo');
                do_settings_sections('xseo');
                submit_button(); ?>
            </form>
        </div>
    <?php }

    /** The REST sidebar requires a public post type with custom-fields support. */
    private static function supports_sidebar($post_type): bool
    {
        $type = get_post_type_object($post_type);
        return $type && $type->public && $type->show_in_rest && post_type_supports($post_type, 'custom-fields');
    }

    public static function add_metabox($post_type, $post)
    {
        $type = get_post_type_object($post_type);
        if (! $type || ! $type->public) {
            return;
        }
        if (use_block_editor_for_post($post) && self::supports_sidebar($post_type)) {
            return;
        }
        // Classic editor, including a block-editor CPT without REST meta support.
        add_meta_box('xseo_meta', __('Xenios SEO', 'xenios-seo'), [__CLASS__, 'render_metabox'], $post_type, 'normal', 'default');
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
            || ! current_user_can('edit_term', $term->term_id)) {
            return;
        }
        $id = $term->term_id;
        $link = get_term_link($term);
        ?>
        <tr class="form-field">
            <th scope="row"><?php echo esc_html__('Xenios SEO', 'xenios-seo'); ?></th>
            <td>
                <?php
                wp_nonce_field('xseo_term_save_' . $id, 'xseo_term_nonce');
                self::render_fields(
                    get_term_meta($id, Meta::KEY_TITLE, true),
                    get_term_meta($id, Meta::KEY_DESCRIPTION, true),
                    Meta::format_title($term->name),
                    get_term_meta($id, Meta::KEY_CANONICAL, true),
                    is_wp_error($link) ? '' : $link,
                    Meta::sanitize_noindex(get_term_meta($id, Meta::KEY_NOINDEX, true)),
                    'name',
                    __('Leave empty to use the term archive URL. Paginated archives retain their own canonical URLs.', 'xenios-seo')
                );
                ?>
            </td>
        </tr>
        <?php
    }

    public static function render_metabox($post)
    {
        wp_nonce_field('xseo_meta_save', 'xseo_meta_nonce');
        self::render_fields(
            get_post_meta($post->ID, Meta::KEY_TITLE, true),
            get_post_meta($post->ID, Meta::KEY_DESCRIPTION, true),
            Meta::default_title($post->ID),
            get_post_meta($post->ID, Meta::KEY_CANONICAL, true),
            get_permalink($post->ID),
            Meta::sanitize_noindex(get_post_meta($post->ID, Meta::KEY_NOINDEX, true)),
            'title',
            __('Leave empty to use the default WordPress canonical URL.', 'xenios-seo')
        );
    }

    /** Shared native inputs for Classic Editor and term editing. */
    private static function render_fields($title, $desc, $placeholder_title, $canonical, $canonical_placeholder, $noindex, $source_id, $canonical_help)
    {
    ?>
        <style>
            .xseo-row {
                display: flex;
                gap: 6px;
                align-items: center;
            }

            .xseo-row input[type=text] {
                flex: 1;
                min-width: 0;
            }

            .xseo-counter {
                font-size: 12px;
                margin-top: 4px;
            }

            .xseo-ok {
                color: #1f7a1f;
            }

            .xseo-warn {
                color: #b26b00;
            }

            .xseo-bad {
                color: #b00020;
            }
        </style>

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

        <script>
            (function() {
                const titleInput = document.getElementById('xseo_title');
                const descInput = document.getElementById('xseo_description');
                const titleOut = document.getElementById('xseo_title_counter');
                const descOut = document.getElementById('xseo_desc_counter');
                const useBtn = document.getElementById('xseo_use_placeholder');
                const postTitle = document.getElementById(<?php echo wp_json_encode($source_id); ?>);
                const siteName = <?php echo wp_json_encode(Meta::site_name(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                if (postTitle) {
                    const refresh = () => { titleInput.placeholder = [postTitle.value.trim(), siteName].filter(Boolean).join(' - '); };
                    postTitle.addEventListener('input', refresh);
                }

                function cls(c, min, g, h) {
                    if (c === 0) return 'xseo-warn';
                    if (c > h) return 'xseo-bad';
                    if (c < min || c > g) return 'xseo-warn';
                    return 'xseo-ok';
                }

                function msg(c, min, g, h) {
                    if (c > h) return c + ' chars • too long';
                    if (c < min) return c + ' chars • short';
                    if (c > g) return c + ' chars • long';
                    return c + ' chars • good';
                }

                function update() {
                    const t = Array.from(titleInput.value).length,
                        d = Array.from(descInput.value).length;
                    titleOut.className = 'xseo-counter ' + cls(t, 30, 65, 300);
                    titleOut.textContent = msg(t, 30, 65, 300);
                    descOut.className = 'xseo-counter ' + cls(d, 120, 160, 1000);
                    descOut.textContent = msg(d, 120, 160, 1000);
                }
                if (useBtn) {
                    useBtn.addEventListener('click', function() {
                        titleInput.value = titleInput.placeholder || '';
                        titleInput.dispatchEvent(new Event('input'));
                        update();
                    });
                }
                titleInput.addEventListener('input', update);
                descInput.addEventListener('input', update);
                update();
            })();
        </script>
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
        foreach (['xseo_title' => [Meta::KEY_TITLE, 'sanitize_title'], 'xseo_description' => [Meta::KEY_DESCRIPTION, 'sanitize_description'], 'xseo_canonical' => [Meta::KEY_CANONICAL, 'sanitize_canonical'], 'xseo_noindex' => [Meta::KEY_NOINDEX, 'sanitize_noindex']] as $field => [$key, $sanitizer]) {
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
