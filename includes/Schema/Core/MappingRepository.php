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
        if ($mappings === []) {
            delete_option(self::OPTION);
            if (get_option(self::OPTION, null) !== null) { throw new \RuntimeException('Schema configuration could not be cleared.'); }
            return;
        } else {
            update_option(self::OPTION, $mappings, false);
            if (function_exists('wp_set_option_autoload')) { wp_set_option_autoload(self::OPTION, false); }
        }
        // Core may return false for unchanged values as well as failed writes.
        if (self::all() !== $mappings) { throw new \RuntimeException('The saved schema configuration could not be verified. Reload before retrying.'); }
    }
    public static function revision(array $mappings): string {
        return hash('sha256', serialize($mappings));
    }
    /** Validate a single-mapping operation, keeping all unrelated configuration intact. */
    public static function revise(array $current, string $revision, string $operation, string $id, array $payload = []): array {
        if (! hash_equals(self::revision($current), $revision)) {
            throw new \RuntimeException('Mappings changed in another session. Reload before saving.');
        }
        if (! preg_match('/^[a-z0-9][a-z0-9-]{7,63}$/D', $id)) {
            throw new \InvalidArgumentException('Invalid mapping identifier.');
        }
        if ($operation === 'delete') {
            if (! isset($current[$id])) { throw new \InvalidArgumentException('Mapping no longer exists.'); }
            unset($current[$id]);
            return $current;
        }
        if (! in_array($operation, ['add', 'edit'], true) || ($operation === 'add') === isset($current[$id])) {
            throw new \InvalidArgumentException('Invalid mapping operation. Reload the mapping list.');
        }
        $validated = Config::mappings($payload);
        if (count($validated) !== 1 || ! isset($validated[$id])) {
            throw new \InvalidArgumentException('Only the selected mapping can be saved.');
        }
        if ($operation === 'edit' && $current[$id]['schema'] !== $validated[$id]['schema']) {
            throw new \InvalidArgumentException('The schema type of an existing mapping cannot be changed.');
        }
        $current[$id] = $validated[$id];
        if (count($current) > 100 || strlen(json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)) > Config::MAX_BYTES) {
            throw new \InvalidArgumentException('Schema configuration is too large (maximum 100 mappings and 512 KiB).');
        }
        return $current;
    }
    public static function local($object): array {
        $value = $object instanceof \WP_Post ? get_post_meta($object->ID, self::META, true)
            : ($object instanceof \WP_Term ? get_term_meta($object->term_id, self::META, true) : []);
        return is_array($value) ? $value : [];
    }
    public static function saveLocal($object, array $value): void {
        if ($object instanceof \WP_Post) {
            $kind = 'post'; $id = $object->ID;
        } elseif ($object instanceof \WP_Term) {
            $kind = 'term'; $id = $object->term_id;
        } else { throw new \InvalidArgumentException('Invalid content for schema overrides.'); }
        if ($value === []) {
            if ($kind === 'post') { delete_post_meta($id, self::META); }
            else { delete_term_meta($id, self::META); }
            if (metadata_exists($kind, $id, self::META)) { throw new \RuntimeException('Schema overrides could not be cleared.'); }
        } else {
            if ($kind === 'post') { update_post_meta($id, self::META, wp_slash($value)); }
            else { update_term_meta($id, self::META, wp_slash($value)); }
            if (self::local($object) !== $value) { throw new \RuntimeException('The saved schema overrides could not be verified.'); }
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
    /** Cheap stored-record guard; full blueprint validation belongs to writes. */
    private static function usable(mixed $mapping): bool {
        return is_array($mapping) && is_string($mapping['id'] ?? null) && is_string($mapping['schema'] ?? null)
            && is_string($mapping['scope'] ?? null) && is_string($mapping['name'] ?? null) && is_array($mapping['fields'] ?? null);
    }
    /** Preserve mapping identity instead of merging unrelated schemas by type. */
    public static function effective(array $mappings, array $local, array $context): array {
        $result = [];
        foreach ($mappings as $mapping) {
            if (! self::usable($mapping) || ! self::matches($mapping, $context)) { continue; }
            $id = $mapping['id'];
            $override = is_array($local[$id] ?? null) ? $local[$id] : [];
            if (($override['action'] ?? '') === 'disable') { continue; }
            if (($override['action'] ?? '') === 'replace' && self::usable($override['mapping'] ?? null) && $override['mapping']['id'] === $id && $override['mapping']['schema'] === $mapping['schema']) {
                $mapping['fields'] = $override['mapping']['fields'];
                $mapping['local'] = true;
            }
            $result[$id] = $mapping;
        }
        foreach ($local as $id => $entry) {
            if (is_array($entry) && ($entry['action'] ?? '') === 'add' && self::usable($entry['mapping'] ?? null) && $entry['mapping']['id'] === (string) $id && ! isset($mappings[$id]) && ! isset($result[$id])) {
                $result[$id] = $entry['mapping'] + ['local' => true];
            }
        }
        return $result;
    }
}
