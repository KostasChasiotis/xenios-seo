<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

/** Stateless preview of a single unsaved central mapping in the real effective graph. */
final class Preview
{
    public static function generate(array $current, string $revision, string $operation, string $id, array $payload, array $context, array $local): array
    {
        if (! in_array($operation, ['add', 'edit'], true)) { throw new \InvalidArgumentException('Invalid preview operation.'); }
        // Reuse the same validation as Save, without calling the repository writer.
        $mappings = MappingRepository::revise($current, $revision, $operation, $id, $payload);
        $effective = MappingRepository::effective($mappings, $local, $context);
        $errors = [];
        $nodes = SchemaManager::graph($effective, $context, static function (string $key, array $messages) use (&$errors): void {
            $errors[$key] = array_slice($messages, 0, 20);
        });
        $byId = [];
        foreach ($nodes as $node) {
            $key = substr(strrchr($node['@id'], '#'), 6); // #xseo- + mapping ID
            $byId[$key] = $node;
        }
        $status = [];
        foreach ($effective as $key => $mapping) {
            $messages = $errors[$key] ?? [];
            $node = $byId[$key] ?? null;
            if ($node === null && $messages === []) { $messages[] = 'No node was emitted.'; }
            if ($node !== null) { self::omissions($mapping['fields'], $node, '', $messages); }
            $status[$key] = ['name' => $mapping['name'], 'emitted' => $node !== null, 'messages' => $messages];
        }
        if (! isset($effective[$id])) {
            $reason = empty($mappings[$id]['enabled']) ? 'Mapping is disabled. Enable it in the editor to preview its output (no save needed).'
                : (! MappingRepository::matches($mappings[$id], $context) ? 'Mapping scope does not match this sample.' : 'Mapping is disabled by a saved content override.');
            $status[$id] = ['name' => $mappings[$id]['name'], 'emitted' => false, 'messages' => [$reason]];
        } elseif (($local[$id]['action'] ?? '') === 'replace') {
            $status[$id]['messages'][] = 'This sample uses a saved local replacement instead of the central field configuration.';
        }
        return ['graph' => ['@context' => 'https://schema.org', '@graph' => $nodes], 'selected' => $byId[$id]['@id'] ?? null, 'status' => array_values($status)];
    }

    /** Explain missing configured properties; do not claim Google eligibility or infer why a source is empty. */
    private static function omissions(array $fields, array $node, string $prefix, array &$messages): void
    {
        foreach ($fields as $key => $config) {
            if (count($messages) >= 20) { return; }
            $path = $prefix . $key;
            if (! array_key_exists($key, $node)) {
                $messages[] = $path . ': mapped value was empty, invalid or omitted by schema validation.';
                continue;
            }
            $value = $node[$key];
            if (! is_array($value) || isset($value['@id']) && count($value) === 1) { continue; }
            $mode = $config['mode'] ?? '';
            if ($mode === 'object') { self::omissions($config['children'] ?? [], $value, $path . '.', $messages); }
            if ($mode === 'foreach') {
                foreach ($value as $index => $row) { if (is_array($row)) { self::omissions($config['children'] ?? [], $row, $path . '[' . ($index + 1) . '].', $messages); } }
            }
            if ($mode === 'items') {
                $items = $config['items'] ?? [];
                if (count($items) !== count($value)) { $messages[] = $path . ': one or more manual items were omitted.'; }
                else { foreach ($items as $index => $fields) { if (is_array($value[$index] ?? null)) { self::omissions($fields, $value[$index], $path . '[' . ($index + 1) . '].', $messages); } } }
            }
        }
    }
}
