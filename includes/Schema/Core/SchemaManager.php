<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

use XeniosSEO\Frontend;

final class SchemaManager
{
    public static function render(): void {
        if (defined('XENIOS_SCHEMA_VERSION')) { return; } // Standalone Xenios Schema retains ownership until deactivated.
        $context = Frontend::schema_context();
        if (! $context) { return; }
        $mappings = MappingRepository::all();
        $local = MappingRepository::local($context['post'] ?? $context['term'] ?? null);
        if (! $mappings && ! $local) { return; }
        echo Renderer::markup(self::graph(MappingRepository::effective($mappings, $local, $context), $context));
    }
    private static function siteWide(array $fields): bool {
        foreach ($fields as $field) {
            if (isset($field['source']) && ! in_array($field['source']['type'], ['static', 'site_option'], true)
                && !(($field['mode'] ?? '') === AcfGoogleMap::MODE && $field['source']['type'] === 'acf_option_field')) { return false; }
            if (($field['mode'] ?? '') === 'reference') { return false; }
            if (isset($field['children']) && ! self::siteWide($field['children'])) { return false; }
            foreach ($field['items'] ?? [] as $item) { if (! self::siteWide($item)) { return false; } }
        }
        return true;
    }
    public static function graph(array $mappings, array $context, ?callable $diagnostic = null): array {
        $resolver = new MappingResolver();
        $nodes = $resolved = $visiting = [];
        $bytes = 64; // JSON-LD envelope and separators.
        $build = function (string $id) use (&$build, &$nodes, &$resolved, &$visiting, &$bytes, $mappings, $context, $resolver, $diagnostic): ?array {
            if (array_key_exists($id, $resolved)) { return $resolved[$id]; }
            if (isset($visiting[$id]) || ! isset($mappings[$id]) || count($visiting) > 12) { return null; }
            $mapping = $mappings[$id];
            $visiting[$id] = true;
            try {
                $schema = SchemaRegistry::get($mapping['schema']);
                if (! $schema) { if ($diagnostic) { $diagnostic($id, ['Schema definition is unavailable.']); } return $resolved[$id] = null; }
                // A reference is resolved only from a valid, active mapping of the expected schema.
                $data = $resolver->resolve($mapping['fields'], $schema::blueprint()->fields, $context,
                    function ($target, $expected) use (&$build, $mappings) {
                        if (! isset($mappings[$target]) || ($expected && ! SchemaRegistry::accepts($expected, $mappings[$target]['schema']))) { return null; }
                        $result = $build($target);
                        if (! $result) { return null; }
                        return $expected ? $result['data'] + ['__xseo_ref' => $result['node']['@id']] : ['@id' => $result['node']['@id']];
                    });
                $errors = $schema->validate($data);
                if ($errors !== []) { if ($diagnostic) { $diagnostic($id, $errors); } return $resolved[$id] = null; }
                $node = $schema->assemble($data);
                if (! is_array($node) || empty($node['@type'])) { if ($diagnostic) { $diagnostic($id, ['No valid schema node could be assembled.']); } return $resolved[$id] = null; }
                $rewrite = function (array $value) use (&$rewrite): array {
                    unset($value['@context'], $value['__xseo_ref']);
                    foreach ($value as $key => $child) { if (is_array($child)) { $value[$key] = $rewrite($child); } }
                    return $value;
                };
                $node = $rewrite($node);
                // Global templates with page-specific sources must not identify every page as the same entity.
                $siteWide = $mapping['scope'] === 'global' && empty($mapping['local']) && self::siteWide($mapping['fields']);
                $base = $siteWide ? home_url('/') : ($context['identity'] ?: $context['url']);
                if (! empty($node['@id']) && empty($node['url'])) { $node['url'] = $node['@id']; }
                $node['@id'] = explode('#', (string) $base, 2)[0] . '#xseo-' . $id;
                $encoded = Renderer::encode($node);
                if (! is_string($encoded) || $bytes + strlen($encoded) + 1 > Renderer::MAX_GRAPH_BYTES) {
                    if ($diagnostic) { $diagnostic($id, ['Schema omitted: graph exceeds the 2 MiB output limit or could not be encoded.']); }
                    return $resolved[$id] = null;
                }
                $bytes += strlen($encoded) + 1;
                $nodes[$id] = $node;
                return $resolved[$id] = ['data' => $data, 'node' => $node];
            } catch (\OverflowException $error) {
                if ($diagnostic) { $diagnostic($id, [$error->getMessage()]); }
                return $resolved[$id] = null;
            } catch (\Throwable $error) {
                // A malformed mapping or extension must not break the public page.
                if ($diagnostic) { $diagnostic($id, ['Schema resolution failed or exceeded its limit.']); }
                return $resolved[$id] = null;
            } finally { unset($visiting[$id]); }
        };
        foreach ($mappings as $id => $mapping) { $build((string) $id); }
        return array_values($nodes);
    }
}
