<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\Enums\ValueTransformer;
use InvalidArgumentException;

/** Validate data structures on save. Unknown keys/sources cannot become executable configuration. */
final class Config
{
    public const MAX_BYTES = 524288;
    public const SOURCES = ['static', 'post_field', 'post_meta', 'acf_field', 'acf_repeater', 'acf_sub_field', 'taxonomy', 'author_field', 'site_option', 'term_field', 'seo', 'loop_index'];
    public const POST_FIELDS = ['ID', 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_date', 'post_modified', 'permalink', 'featured_image'];
    public const SITE_OPTIONS = ['blogname', 'blogdescription', 'home', 'siteurl', 'site_icon', 'custom_logo'];
    public const AUTHOR_FIELDS = ['display_name', 'description', 'user_url'];
    public const TERM_FIELDS = ['name', 'description', 'slug', 'url'];
    public const SEO_FIELDS = ['title', 'description', 'url', 'image'];
    public static function decode(string $json): array {
        if (strlen($json) > self::MAX_BYTES) { throw new InvalidArgumentException('Schema configuration is too large.'); }
        $value = json_decode($json, true, 48, JSON_THROW_ON_ERROR);
        if (! is_array($value)) { throw new InvalidArgumentException('Expected a JSON object or array.'); }
        return $value;
    }
    private static function id($id): string {
        if (! is_string($id) || ! preg_match('/^[a-z0-9][a-z0-9-]{7,63}$/D', $id)) { throw new InvalidArgumentException('Invalid mapping identifier.'); }
        return $id;
    }
    private static function text($value): string {
        if (! is_string($value) || strlen($value) > 512) { throw new InvalidArgumentException('Invalid mapping text.'); }
        return trim($value);
    }
    public static function mappings(array $input): array {
        if (count($input) > 100) { throw new InvalidArgumentException('At most 100 mappings are supported.'); }
        $result = [];
        foreach ($input as $record) {
            if (! is_array($record)) { throw new InvalidArgumentException('Invalid mapping.'); }
            $mapping = self::mapping($record);
            if (isset($result[$mapping['id']])) { throw new InvalidArgumentException('Duplicate mapping identifier.'); }
            $result[$mapping['id']] = $mapping;
        }
        return $result;
    }
    public static function overrides(array $input, array $central): array {
        if (count($input) > 100) { throw new InvalidArgumentException('Too many local mappings.'); }
        $result = [];
        foreach ($input as $id => $entry) {
            $id = self::id((string) $id); // PHP coerces numeric JSON object keys to integers.
            if (! is_array($entry)) { throw new InvalidArgumentException('Invalid override.'); }
            $action = $entry['action'] ?? '';
            if (in_array($action, ['disable', 'replace'], true) && ! isset($central[$id])) { continue; } // Removed central mappings no longer apply.
            if ($action === 'disable') { $result[$id] = ['action' => $action]; continue; }
            if (! in_array($action, ['replace', 'add'], true) || ! is_array($entry['mapping'] ?? null)) { throw new InvalidArgumentException('Invalid override action.'); }
            $mapping = self::mapping(array_merge($entry['mapping'], ['id' => $id, 'scope' => 'global', 'target' => '', 'enabled' => true]));
            if ($action === 'replace' && (! isset($central[$id]) || $central[$id]['schema'] !== $mapping['schema'])) { throw new InvalidArgumentException('Override does not match its inherited schema.'); }
            if ($action === 'add' && isset($central[$id])) { throw new InvalidArgumentException('Local mapping ID already exists.'); }
            $result[$id] = ['action' => $action, 'mapping' => $mapping];
        }
        if (strlen(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Schema overrides exceed 512 KiB.');
        }
        return $result;
    }
    private static function mapping(array $record): array {
        $id = self::id($record['id'] ?? null);
        $slug = self::text($record['schema'] ?? '');
        $schema = SchemaRegistry::get($slug);
        if (! $schema || ! $schema::isAdminSelectable()) { throw new InvalidArgumentException('Unknown schema: ' . $slug); }
        $scope = $record['scope'] ?? 'global';
        if (! in_array($scope, ['global', 'post_type', 'taxonomy', 'posts_index', 'homepage', 'post_type_archive'], true)) { throw new InvalidArgumentException('Unknown mapping scope.'); }
        $target = self::text($record['target'] ?? '');
        if (in_array($scope, ['post_type', 'taxonomy', 'post_type_archive'], true) && ! preg_match('/^[a-z0-9_-]{1,32}$/D', $target)) { throw new InvalidArgumentException('Choose a content type.'); }
        $fields = self::fields($record['fields'] ?? [], $schema::blueprint()->fields, 0);
        return ['id' => $id, 'name' => self::text($record['name'] ?? $schema::label()), 'schema' => $slug, 'scope' => $scope,
            'target' => $target, 'enabled' => ($record['enabled'] ?? true) === true, 'fields' => $fields];
    }
    private static function fields($input, array $blueprint, int $depth): array {
        if (! is_array($input) || $depth > 12) { throw new InvalidArgumentException('Invalid schema field tree.'); }
        $output = [];
        $known = array_column($blueprint, null, 'key');
        foreach ($input as $key => $config) {
            if (! isset($known[$key]) || ! is_array($config)) { throw new InvalidArgumentException('Unknown property: ' . $key); }
            $field = $known[$key];
            $type = $field->type->value;
            $mode = $config['mode'] ?? 'value';
            if ($mode === AcfGoogleMap::MODE) {
                $source = $config['source'] ?? null;
                if (! AcfGoogleMap::supports($field) || ! is_array($source) || ! in_array($source['type'] ?? '', AcfGoogleMap::SOURCES, true)) {
                    throw new InvalidArgumentException('Invalid ACF Google Map object mapping.');
                }
                // No arbitrary array paths, options, transformers or manual children in this mode.
                if (! empty($source['path'])) { throw new InvalidArgumentException('Choose an entire ACF Google Map field.'); }
                $output[$key] = ['mode' => AcfGoogleMap::MODE, 'source' => ['type' => $source['type'], 'field' => self::text($source['field'] ?? '')]];
                continue;
            }
            if ($type === 'object_list' && $field->allowSingle && in_array($mode, ['object', 'reference'], true)) { $type = 'object'; }
            if ($mode === 'reference' && $type === 'object') {
                $output[$key] = ['mode' => 'reference', 'reference' => ($config['reference'] ?? '') === '' ? '' : self::id($config['reference'])];
            } elseif ($type === 'object') {
                if ($mode !== 'object') { throw new InvalidArgumentException('Expected an object mapping.'); }
                $children = $field->children;
                $extra = [];
                if ($children === []) {
                    $slug = self::text($config['schema'] ?? '');
                    $nested = SchemaRegistry::get($slug);
                    if (! $nested || ! $nested::isAdminSelectable()) { throw new InvalidArgumentException('Choose a nested schema for this object.'); }
                    $children = $nested::blueprint()->fields;
                    $extra = ['schema' => $slug];
                }
                $output[$key] = ['mode' => 'object', 'children' => self::fields($config['children'] ?? [], $children, $depth + 1)] + $extra;
            } elseif ($type === 'object_list') {
                if ($mode === 'foreach' && $field->loopable) {
                    $output[$key] = ['mode' => 'foreach', 'source' => self::source($config['source'] ?? []), 'children' => self::fields($config['children'] ?? [], $field->children, $depth + 1)];
                } elseif ($mode === 'items' && is_array($config['items'] ?? null) && count($config['items']) <= 100) {
                    $output[$key] = ['mode' => 'items', 'items' => array_map(fn($item) => self::fields($item, $field->children, $depth + 1), array_values($config['items']))];
                } else { throw new InvalidArgumentException('Invalid object list mapping.'); }
            } else {
                $transform = $config['transform'] ?? 'none';
                if ($mode !== 'value' || ! is_string($transform) || ! ValueTransformer::tryFrom($transform)) { throw new InvalidArgumentException('Unknown field transformer.'); }
                $output[$key] = ['mode' => 'value', 'source' => self::source($config['source'] ?? []), 'transform' => $transform];
            }
        }
        return $output;
    }
    private static function source($source): array {
        if (! is_array($source) || ! in_array($source['type'] ?? '', self::SOURCES, true)) { throw new InvalidArgumentException('Unknown or restricted data source.'); }
        $type = $source['type'];
        $output = ['type' => $type];
        if ($type === 'static') {
            $value = $source['value'] ?? '';
            if (! is_scalar($value) && ! is_array($value) && $value !== null) { throw new InvalidArgumentException('Invalid static value.'); }
            $output['value'] = $value;
        } elseif ($type !== 'loop_index') {
            $field = self::text($source['field'] ?? '');
            $allowed = match ($type) {
                'post_field' => self::POST_FIELDS, 'site_option' => self::SITE_OPTIONS, 'author_field' => self::AUTHOR_FIELDS,
                'term_field' => self::TERM_FIELDS, 'seo' => self::SEO_FIELDS, default => null,
            };
            if ($allowed !== null && ! in_array($field, $allowed, true)) { throw new InvalidArgumentException('Restricted source field.'); }
            $output['field'] = $field;
        }
        if (! empty($source['path'])) { $output['path'] = self::text($source['path']); }
        return $output;
    }
}
