<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

use XeniosSEO\Meta;

/** Only explicitly public core fields, registered ACF fields and opt-in custom meta. */
final class SourceResolver
{
    private array $cache = [];
    private int $remainingAcfItems = 20000;
    public function resolve(array $source, array $context, array $loop = []): mixed {
        $type = $source['type'] ?? '';
        $field = $source['field'] ?? '';
        $post = $context['post'] ?? null;
        $term = $context['term'] ?? null;
        $id = $post instanceof \WP_Post ? (int) $post->ID : 0;
        $value = match ($type) {
            'static' => $source['value'] ?? null,
            'post_field' => $id ? $this->postField($field, $post) : null,
            'post_meta' => $id && $field !== '' && ! str_starts_with($field, '_') && in_array($field, (array) apply_filters('xseo_schema_public_post_meta', [], $post), true) ? get_post_meta($id, $field, true) : null,
            'acf_field', 'acf_repeater' => $this->acf($field, $id ?: ($term instanceof \WP_Term ? 'term_' . $term->term_id : null)),
            'acf_sub_field' => $loop['row'][$field] ?? null,
            'loop_index' => isset($loop['index']) ? $loop['index'] + 1 : null,
            'taxonomy' => $id ? $this->terms($id, $field) : null,
            'author_field' => $id && in_array($field, Config::AUTHOR_FIELDS, true) ? get_the_author_meta($field, (int) $post->post_author) : null,
            'site_option' => $this->site($field),
            'term_field' => $term instanceof \WP_Term ? $this->termField($field, $term) : null,
            'seo' => $this->seo($field, $context),
            default => null,
        };
        // Never traverse object properties, magic accessors or user records.
        if (! empty($source['path'])) {
            foreach (explode('.', $source['path']) as $part) {
                if (! is_array($value) || ! array_key_exists($part, $value)) { return null; }
                $value = $value[$part];
            }
        }
        return $value;
    }
    /** Adapter-only sources; default ACF options storage is not a general option reader. */
    public function googleMap(array $source, array $context, array $loop = []): mixed {
        $field = $source['field'] ?? '';
        if (! is_string($field) || $field === '' || ! empty($source['path'])) { return null; }
        $post = $context['post'] ?? null;
        $term = $context['term'] ?? null;
        $object = $post instanceof \WP_Post ? (int) $post->ID : ($term instanceof \WP_Term ? 'term_' . $term->term_id : null);
        return match ($source['type'] ?? '') {
            'acf_field' => $this->acf($field, $object, 'google_map'),
            'acf_option_field' => $this->acf($field, 'option', 'google_map'),
            // Reuse the current row already filtered by the existing ACF traversal.
            'acf_sub_field' => $loop['row'][$field] ?? null,
            default => null,
        };
    }
    private function postField(string $field, \WP_Post $post): mixed {
        if (! in_array($field, Config::POST_FIELDS, true)) { return null; }
        return match ($field) {
            'permalink' => get_permalink($post), 'featured_image' => get_post_thumbnail_id($post->ID),
            'post_content', 'post_excerpt' => strip_shortcodes((string) get_post_field($field, $post->ID, 'raw')),
            'post_date' => get_post_time(DATE_W3C, false, $post),
            'post_modified' => get_post_modified_time(DATE_W3C, false, $post),
            default => get_post_field($field, $post->ID, 'raw'),
        };
    }
    private function site(string $field): mixed {
        if (! in_array($field, Config::SITE_OPTIONS, true)) { return null; }
        return match ($field) { 'home' => home_url('/'), 'siteurl' => site_url('/'), 'custom_logo' => get_theme_mod('custom_logo'), default => get_option($field) };
    }
    private function termField(string $field, \WP_Term $term): mixed {
        if (! in_array($field, Config::TERM_FIELDS, true)) { return null; }
        if ($field === 'url') { $url = get_term_link($term); return is_wp_error($url) ? null : $url; }
        return $term->{$field};
    }
    private function terms(int $id, string $field): array {
        if (! Meta::supports_taxonomy($field)) { return []; }
        $terms = get_the_terms($id, $field);
        return is_array($terms) ? array_column($terms, 'name') : [];
    }
    private function seo(string $field, array $context): mixed {
        if (! in_array($field, Config::SEO_FIELDS, true)) { return null; }
        if ($field !== 'image') {
            $value = $context[$field] ?? null;
            if ($value instanceof \Closure) {
                $key = 'seo:' . $field;
                if (! array_key_exists($key, $this->cache)) { $this->cache[$key] = $value(); }
                return $this->cache[$key];
            }
            return $value;
        }
        $post = $context['post'] ?? null;
        $id = $post ? (int) get_post_thumbnail_id($post->ID) : 0;
        if ($id && wp_get_attachment_image_url($id, 'full')) { return $id; }
        return (int) get_option(Meta::OPTION_THUMBNAIL, 0);
    }
    private function acf(string $selector, mixed $object, ?string $requiredType = null): mixed {
        if (! $object || $selector === '' || ! function_exists('get_field_object') || ! function_exists('get_field')) { return null; }
        $key = 'acf:' . serialize([$object, $selector, $requiredType]);
        if (array_key_exists($key, $this->cache)) { return $this->cache[$key]; }
        // A registered ACF field, never arbitrary options/meta. Raw mode avoids WYSIWYG filters and shortcode execution.
        $field = get_field_object($selector, $object, false, false);
        if (! is_array($field) || empty($field['key']) || empty($field['type']) || ! str_starts_with($field['key'], 'field_') || $field['type'] === 'password' || ($requiredType !== null && $field['type'] !== $requiredType)) { return $this->cache[$key] = null; }
        $value = get_field($field['key'], $object, false);
        return $this->cache[$key] = $this->acfValue($field, $value, 0);
    }
    private function acfValue(array $field, mixed $value, int $depth, bool $preserveKeys = false): mixed {
        if (--$this->remainingAcfItems < 0) { throw new \OverflowException('ACF source data exceeds its item limit.'); }
        $type = $field['type'] ?? '';
        if ($depth > 10 || $type === 'password') { return null; }
        if (! is_array($value)) { return is_object($value) || in_array($type, ['group', 'repeater', 'clone', 'flexible_content'], true) ? null : $value; }
        // Flexible content uses per-layout field definitions, not top-level
        // sub_fields. Never pass unfiltered layout rows through to a mapping.
        if ($type === 'flexible_content') {
            $layouts = [];
            foreach ($field['layouts'] ?? [] as $layout) {
                if (is_array($layout) && is_string($layout['name'] ?? null)) { $layouts[$layout['name']] = $layout['sub_fields'] ?? []; }
            }
            $rows = [];
            foreach (array_slice($value, 0, 100) as $item) {
                $name = is_array($item) ? ($item['acf_fc_layout'] ?? null) : null;
                $rows[] = is_string($name) && isset($layouts[$name]) && is_array($layouts[$name])
                    ? ['acf_fc_layout' => $name] + $this->acfRow($layouts[$name], $item, $depth, true) : [];
            }
            return $rows;
        }
        $subs = $field['sub_fields'] ?? [];
        if (! is_array($subs) || ! $subs) {
            // Compound fields with unavailable definitions cannot be safely traversed.
            return in_array($type, ['group', 'repeater', 'clone'], true) ? null : $value;
        }
        if ($type === 'repeater') {
            return array_map(fn($item) => is_array($item) ? $this->acfRow($subs, $item, $depth, $preserveKeys) : [], array_values(array_slice($value, 0, 100)));
        }
        return $this->acfRow($subs, $value, $depth, $preserveKeys);
    }
    private function acfRow(array $subs, array $data, int $depth, bool $preserveKeys): array {
        $out = [];
        foreach ($subs as $sub) {
            if (! is_array($sub) || ! is_string($sub['name'] ?? null) || ! is_string($sub['key'] ?? null)) { continue; }
            $name = $sub['name'];
            $out[$name] = $this->acfValue($sub, $data[$sub['key']] ?? $data[$name] ?? null, $depth + 1, $preserveKeys);
            if ($preserveKeys && array_key_exists($sub['key'], $data)) { $out[$sub['key']] = $out[$name]; }
        }
        return $out;
    }
}
