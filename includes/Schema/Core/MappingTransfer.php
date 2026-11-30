<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

use InvalidArgumentException;
use RuntimeException;
use XeniosSEO\Schema\ValueObjects\SchemaUrl;

/** Versioned, configuration-only transfer. No database writes or network requests. */
final class MappingTransfer
{
    public const FORMAT = 'xenios-seo-schema-mappings';
    public const VERSION = 1;
    public const MAX_BYTES = Config::MAX_BYTES + 4096; // Allow the envelope over the saved configuration limit.
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION;

    public static function export(array $mappings): string {
        self::checkSize($mappings);
        // Export even unavailable custom schema types; importing them requires the module.
        $json = json_encode(['format' => self::FORMAT, 'version' => self::VERSION, 'mappings' => array_values($mappings)], self::FLAGS);
        if (strlen($json) > self::MAX_BYTES) { throw new InvalidArgumentException('The export is too large.'); }
        return $json;
    }

    /** Validate the whole import before producing a single new configuration. */
    public static function plan(array $current, string $revision, string $json, bool $retainIds = false): array {
        if (! hash_equals(MappingRepository::revision($current), $revision)) {
            throw new RuntimeException('Mappings changed in another session. Reload before importing.');
        }
        if (strlen($json) > self::MAX_BYTES) { throw new InvalidArgumentException('The import file is too large.'); }
        $document = json_decode($json, true, 48, JSON_THROW_ON_ERROR);
        if (! is_array($document) || ($document['format'] ?? null) !== self::FORMAT || ($document['version'] ?? null) !== self::VERSION
            || ! is_array($document['mappings'] ?? null) || ! array_is_list($document['mappings'])) {
            throw new InvalidArgumentException('Expected a Xenios SEO schema mapping export (format version 1).');
        }
        self::checkSize($document['mappings']);
        $incoming = Config::mappings($document['mappings']);
        $result = $current;
        $added = $skipped = $reset = 0;
        foreach ($incoming as $id => $mapping) {
            // The enabled flag is intentionally not part of identity comparison. Never change it on an existing mapping.
            if (isset($current[$id]) && self::sameDefinition($current[$id], $mapping)) { ++$skipped; continue; }
            $cleared = 0;
            if (! $retainIds) {
                $schema = SchemaRegistry::get($mapping['schema']);
                self::clearSiteIds($mapping['fields'], $schema::blueprint()->fields, $cleared);
            }
            if (isset($current[$id])) {
                if (self::sameDefinition($current[$id], $mapping)) { ++$skipped; continue; }
                throw new InvalidArgumentException('A different mapping already uses ID ' . $id . '. No mappings were imported.');
            }
            // Imported data may contain business information and site-specific values. Review before publishing.
            $mapping['enabled'] = false;
            $result[$id] = $mapping;
            ++$added;
            $reset += $cleared;
        }
        self::checkSize($result);
        return ['mappings' => $result, 'added' => $added, 'skipped' => $skipped, 'reset' => $reset];
    }

    private static function checkSize(array $mappings): void {
        if (count($mappings) > 100 || strlen(json_encode($mappings, self::FLAGS)) > Config::MAX_BYTES) {
            throw new InvalidArgumentException('Schema configuration is too large (maximum 100 mappings and 512 KiB).');
        }
    }

    private static function sameDefinition(array $left, array $right): bool {
        unset($left['enabled'], $right['enabled']);
        return self::ordered($left) === self::ordered($right);
    }

    /** Ignore object key ordering, never list ordering or types. */
    private static function ordered(array $value): array {
        if (! array_is_list($value)) { ksort($value, SORT_STRING); }
        foreach ($value as &$item) { if (is_array($item)) { $item = self::ordered($item); } }
        unset($item);
        return $value;
    }

    /** Clear non-URL static media values and static post-ID transformations, not dynamic sources or ordinary numeric properties. */
    private static function clearSiteIds(array &$fields, array $blueprint, int &$cleared): void {
        $known = array_column($blueprint, null, 'key');
        foreach ($fields as $key => &$config) {
            $field = $known[$key]; // Config already validated the field tree.
            $mode = $config['mode'];
            if ($mode === 'object' || $mode === 'foreach') {
                $children = $field->children;
                if ($mode === 'object' && $children === []) {
                    $nested = SchemaRegistry::get($config['schema']);
                    $children = $nested::blueprint()->fields;
                }
                self::clearSiteIds($config['children'], $children, $cleared);
            } elseif ($mode === 'items') {
                foreach ($config['items'] as &$item) { self::clearSiteIds($item, $field->children, $cleared); }
                unset($item);
            } elseif ($mode === 'value' && $config['source']['type'] === 'static') {
                $type = $field->type->value;
                $transform = $config['transform'];
                $image = in_array($type, ['image', 'image_list'], true) || in_array($transform, ['image_url', 'image_urls'], true);
                $post = in_array($transform, ['post_url', 'post_title'], true);
                $value = $config['source']['value'];
                if (($image || $post) && $value !== '' && $value !== [] && $value !== null) {
                    // Plain URLs are portable; never interpret an old attachment or post ID on a different database.
                    if ($post || ! empty($config['source']['path']) || ! self::onlyUrls($value)) {
                        $list = in_array($type, ['image_list', 'url_list', 'text_list'], true) || $transform === 'image_urls';
                        $replacement = $list ? [] : '';
                        if (! $post && $list && empty($config['source']['path']) && is_array($value) && array_is_list($value)) {
                            $replacement = array_values(array_filter($value, static fn($item) => is_string($item) && SchemaUrl::fromMixed($item) !== null));
                        }
                        $config['source'] = ['type' => 'static', 'value' => $replacement];
                        ++$cleared;
                    }
                }
            }
        }
        unset($config);
    }

    private static function onlyUrls(mixed $value): bool {
        if (is_array($value)) {
            if (! array_is_list($value)) { return false; }
            foreach ($value as $item) { if (! is_string($item) || SchemaUrl::fromMixed($item) === null) { return false; } }
            return true;
        }
        return is_string($value) && SchemaUrl::fromMixed($value) !== null;
    }
}
