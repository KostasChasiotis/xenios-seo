<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Meta
{
    const KEY_TITLE = '_xseo_title';
    const KEY_DESCRIPTION = '_xseo_description';
    const KEY_CANONICAL = '_xseo_canonical';
    const KEY_NOINDEX = '_xseo_noindex';
    const KEY_SITEMAP_EXCLUDE = '_xseo_sitemap_exclude';
    const OPTION_THUMBNAIL = 'xseo_default_thumbnail_id';

    private static function fields(): array
    {
        return [
            self::KEY_TITLE => ['string', '', 'sanitize_title'],
            self::KEY_DESCRIPTION => ['string', '', 'sanitize_description'],
            self::KEY_CANONICAL => ['string', '', 'sanitize_canonical'],
            self::KEY_NOINDEX => ['boolean', false, 'sanitize_noindex'],
            self::KEY_SITEMAP_EXCLUDE => ['boolean', false, 'sanitize_noindex'],
        ];
    }

    private static function field_args($field, $auth, $rest): array
    {
        return [
            'type' => $field[0],
            'single' => true,
            'default' => $field[1],
            'sanitize_callback' => [__CLASS__, $field[2]],
            'auth_callback' => [__CLASS__, $auth],
            'show_in_rest' => $rest,
        ];
    }

    public static function register()
    {
        foreach (self::fields() as $key => $field) {
            register_post_meta('', $key, self::field_args($field, 'auth_edit_post', true));
        }
    }

    /** The REST meta auth callback protects writes, not reads. Keep protected
     * content's SEO fields out of public core REST representations as well. */
    public static function register_rest_privacy(): void
    {
        foreach (get_post_types(['show_in_rest' => true]) as $type) {
            add_filter('rest_prepare_' . $type, [__CLASS__, 'filter_rest_metadata'], PHP_INT_MAX, 3);
        }
    }

    public static function filter_rest_metadata($response, $post, $request)
    {
        if (! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post) {
            return $response;
        }
        if ($request->get_param('context') === 'edit' && current_user_can('edit_post', $post->ID)) {
            return $response;
        }
        if (is_post_publicly_viewable($post) && $post->post_password === '') {
            return $response;
        }
        $data = $response->get_data();
        if (is_array($data) && isset($data['meta']) && is_array($data['meta'])) {
            foreach (array_keys(self::fields()) as $key) {
                unset($data['meta'][$key]);
            }
            $response->set_data($data);
        }
        return $response;
    }

    public static function supports_taxonomy($taxonomy): bool
    {
        $type = get_taxonomy($taxonomy);
        return $type && $type->public && is_taxonomy_viewable($type);
    }

    public static function register_taxonomy($taxonomy)
    {
        if (! self::supports_taxonomy($taxonomy)) {
            return;
        }
        foreach (self::fields() as $key => $field) {
            // The native term editor uses a form, not the block editor REST API.
            register_term_meta($taxonomy, $key, self::field_args($field, 'auth_edit_term', false));
        }
    }

    public static function register_taxonomies()
    {
        foreach (get_taxonomies(['public' => true]) as $taxonomy) {
            self::register_taxonomy($taxonomy);
        }
    }

    /** Only on activation or when opening our settings screen, never on init. */
    public static function prepare_settings()
    {
        add_option(self::OPTION_THUMBNAIL, 0, '', false);
        add_option('xseo_crawl', [], '', false);
        add_option('xseo_sitemap', [], '', false);
        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload(self::OPTION_THUMBNAIL, false);
            wp_set_option_autoload('xseo_crawl', false);
            wp_set_option_autoload('xseo_sitemap', false);
        }
        delete_option('xseo_default_description');
    }

    public static function plain_text($value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = wp_strip_all_tags($value);
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }

    public static function sanitize_title($value): string
    {
        return mb_substr(self::plain_text($value), 0, 300, 'UTF-8');
    }

    public static function sanitize_description($value): string
    {
        return mb_substr(self::plain_text($value), 0, 1000, 'UTF-8');
    }

    public static function default_title($post_id): string
    {
        return self::format_title((string) get_post_field('post_title', $post_id, 'raw'));
    }

    public static function format_title($name): string
    {
        $title = self::plain_text(html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return implode(' - ', array_filter([$title, self::site_name()], static function ($part) {
            return $part !== '';
        }));
    }

    public static function site_name(): string
    {
        return self::plain_text(html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Only absolute HTTP(S) URLs; no fragments or embedded credentials. */
    public static function sanitize_canonical($value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim($value);
        if (! preg_match('~^https?://~i', $value) || preg_match('~[\x00-\x20\x7f<>"\\\\]~', $value)) {
            return '';
        }
        $url = esc_url_raw($value, ['http', 'https']);
        $parts = wp_parse_url($url);
        if (! is_array($parts) || empty($parts['host']) || empty($parts['scheme'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return '';
        }
        return $url;
    }

    public static function sanitize_noindex($value): bool
    {
        return in_array($value, [true, 1, '1'], true);
    }

    public static function sanitize_thumbnail($value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id && wp_attachment_is_image($id) ? $id : 0;
    }

    public static function auth_edit_post($allowed, $meta_key, $post_id, $user_id, $cap, $caps)
    {
        return user_can($user_id, 'edit_post', $post_id);
    }

    public static function auth_edit_term($allowed, $meta_key, $term_id, $user_id, $cap, $caps)
    {
        return user_can($user_id, 'edit_term', $term_id);
    }
}
