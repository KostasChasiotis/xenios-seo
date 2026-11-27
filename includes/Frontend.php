<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Frontend
{
    public static function init()
    {
        add_filter('pre_get_document_title', [__CLASS__, 'filter_document_title'], 20);
        add_action('wp_head', [__CLASS__, 'render_head_meta'], 1);
    }

    /** Do not publish metadata for previews, protected or non-public content. */
    private static function public_post_id(): int
    {
        if (Compat::conflicting_seo_active() || ! is_singular() || is_preview()) {
            return 0;
        }
        $post = get_queried_object();
        return $post instanceof \WP_Post && is_post_publicly_viewable($post) && $post->post_password === ''
            ? (int) $post->ID : 0;
    }

    private static function compute_title($post_id): string
    {
        $custom = (string) get_post_meta($post_id, Meta::KEY_TITLE, true);
        return trim($custom) !== '' ? $custom : Meta::default_title($post_id);
    }

    public static function filter_document_title($title)
    {
        $post_id = self::public_post_id();
        if (! $post_id || $title !== '') {
            return $title;
        }
        $computed = self::compute_title($post_id);
        // A pre_get_document_title result bypasses the normal core title formatting.
        return $computed !== '' ? esc_html($computed) : $title;
    }

    /** Derive text from stored content only; never execute blocks or shortcodes. */
    protected static function compute_description($post_id): string
    {
        $custom = (string) get_post_meta($post_id, Meta::KEY_DESCRIPTION, true);
        if (trim($custom) !== '') {
            return $custom;
        }

        foreach (['post_excerpt', 'post_content'] as $field) {
            $text = (string) get_post_field($field, $post_id, 'raw');
            if ($text === '') {
                continue;
            }
            $text = strip_shortcodes($text);
            // Retain word boundaries between HTML blocks and remove block comments.
            $text = preg_replace('~<!--.*?-->|</(?:p|div|h[1-6]|li|ul|ol|blockquote|section|article|td|tr)\s*>|<br\b[^>]*>~is', ' ', $text) ?? '';
            $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
            if ($text !== '') {
                return self::trim_chars($text, 160);
            }
        }
        return '';
    }

    protected static function trim_chars($text, $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit - 1, 'UTF-8');
        $next = mb_substr($text, $limit - 1, 1, 'UTF-8');
        if (! preg_match('/\s/u', $next)) {
            $boundary = preg_replace('/\s+\S*$/u', '', $cut);
            if ($boundary !== '') {
                $cut = $boundary;
            }
        }
        return rtrim($cut, ' .,;:!?') . '…';
    }

    private static function tag($attribute, $name, $value, $url = false)
    {
        if ($value === '' || $value === false || $value === null) {
            return;
        }
        $escaped = $url ? esc_url($value) : esc_attr($value);
        if ($escaped !== '') {
            echo '<meta ' . $attribute . '="' . esc_attr($name) . '" content="' . $escaped . '" />' . "\n";
        }
    }

    public static function render_head_meta()
    {
        $post_id = self::public_post_id();
        if (! $post_id) {
            return;
        }

        $title = wp_get_document_title();
        $desc = self::compute_description($post_id);
        $thumb_id = (int) get_post_thumbnail_id($post_id);
        $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'full') : false;
        if (! $thumb_url) {
            $thumb_id = (int) get_option(Meta::OPTION_THUMBNAIL, 0);
            $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'full') : false;
        }
        $alt = $thumb_url ? Meta::plain_text(get_post_meta($thumb_id, '_wp_attachment_image_alt', true)) : '';

        self::tag('name', 'description', $desc);
        self::tag('property', 'og:type', is_front_page() || get_post_type($post_id) !== 'post' ? 'website' : 'article');
        self::tag('property', 'og:title', $title);
        self::tag('property', 'og:description', $desc);
        self::tag('property', 'og:site_name', Meta::site_name());
        self::tag('property', 'og:url', wp_get_canonical_url($post_id) ?: get_permalink($post_id), true);
        self::tag('property', 'og:image', $thumb_url, true);
        self::tag('property', 'og:image:alt', $alt);
        self::tag('name', 'twitter:card', $thumb_url ? 'summary_large_image' : 'summary');
        self::tag('name', 'twitter:title', $title);
        self::tag('name', 'twitter:description', $desc);
        self::tag('name', 'twitter:image', $thumb_url, true);
        self::tag('name', 'twitter:image:alt', $alt);
    }
}
