<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

/** Central configuration is one non-autoloaded option; local records are sparse meta. */
final class MappingRepository
{
    public const OPTION = 'xseo_schema_mappings';
    public const META = '_xseo_schema_overrides';

    public static function all(): array {
        $value = get_option(self::OPTION, []);
        return is_array($value) ? $value : [];
    }
    public static function save(array $mappings): void {
        if ($mappings === []) { delete_option(self::OPTION); return; }
        update_option(self::OPTION, $mappings, false);
        if (function_exists('wp_set_option_autoload')) { wp_set_option_autoload(self::OPTION, false); }
    }
    public static function local($object): array {
        $value = $object instanceof \WP_Post ? get_post_meta($object->ID, self::META, true)
            : ($object instanceof \WP_Term ? get_term_meta($object->term_id, self::META, true) : []);
        return is_array($value) ? $value : [];
    }
    public static function saveLocal($object, array $value): void {
        if ($object instanceof \WP_Post) {
            if ($value === []) { delete_post_meta($object->ID, self::META); }
            else { update_post_meta($object->ID, self::META, wp_slash($value)); }
        } elseif ($object instanceof \WP_Term) {
            if ($value === []) { delete_term_meta($object->term_id, self::META); }
            else { update_term_meta($object->term_id, self::META, wp_slash($value)); }
        }
    }
    public static function matches(array $mapping, array $context): bool {
        if (empty($mapping['enabled'])) { return false; }
        $scope = $mapping['scope'] ?? '';
        $target = $mapping['target'] ?? '';
        return match ($scope) {
            'global' => true,
            'post_type' => isset($context['post']) && $context['kind'] === 'post' && $context['post']->post_type === $target,
            'taxonomy' => isset($context['term']) && $context['term']->taxonomy === $target,
            'posts_index' => $context['kind'] === 'index',
            'homepage' => ! empty($context['front']),
            'post_type_archive' => $context['kind'] === 'post_type_archive' && ($context['archive_type'] ?? '') === $target,
            default => false,
        };
    }
    /** Preserve mapping identity instead of merging unrelated schemas by type. */
    public static function effective(array $mappings, array $local, array $context): array {
        $result = [];
        foreach ($mappings as $mapping) {
            if (! is_array($mapping) || ! self::matches($mapping, $context)) { continue; }
            $id = $mapping['id'];
            $override = $local[$id] ?? [];
            if (($override['action'] ?? '') === 'disable') { continue; }
            if (($override['action'] ?? '') === 'replace' && isset($override['mapping']) && $override['mapping']['schema'] === $mapping['schema']) {
                $mapping['fields'] = $override['mapping']['fields'];
                $mapping['local'] = true;
            }
            $result[$id] = $mapping;
        }
        foreach ($local as $id => $entry) {
            if (($entry['action'] ?? '') === 'add' && isset($entry['mapping']) && ! isset($mappings[$id]) && ! isset($result[$id])) {
                $result[$id] = $entry['mapping'] + ['local' => true];
            }
        }
        return $result;
    }
}
