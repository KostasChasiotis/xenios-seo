<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Meta
{
    const KEY_TITLE = '_xseo_title';
    const KEY_DESCRIPTION = '_xseo_description';
    const OPTION_THUMBNAIL = 'xseo_default_thumbnail_id';

    public static function register()
    {
        foreach ([self::KEY_TITLE => 'sanitize_title', self::KEY_DESCRIPTION => 'sanitize_description'] as $key => $sanitizer) {
            register_post_meta('', $key, [
                'type' => 'string',
                'single' => true,
                'default' => '',
                'sanitize_callback' => [__CLASS__, $sanitizer],
                'auth_callback' => [__CLASS__, 'auth_edit_post'],
                'show_in_rest' => true,
            ]);
        }
    }

    /** Only on activation or when opening our settings screen, never on init. */
    public static function prepare_settings()
    {
        add_option(self::OPTION_THUMBNAIL, 0, '', false);
        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload(self::OPTION_THUMBNAIL, false);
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
        $title = self::plain_text(html_entity_decode((string) get_post_field('post_title', $post_id, 'raw'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $site = self::site_name();
        return implode(' - ', array_filter([$title, $site], static function ($part) {
            return $part !== '';
        }));
    }

    public static function site_name(): string
    {
        return self::plain_text(html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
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
}
