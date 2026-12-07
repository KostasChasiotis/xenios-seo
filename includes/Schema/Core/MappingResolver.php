<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\ValueObjects\EnumValue;

/** Resolve only declared properties. Recursion supports nested repeaters and static lists. */
final class MappingResolver
{
    private int $remaining = 20000;
    private int $remainingValueItems = 20000;
    private int $remainingValueBytes = 4194304;

    /** Count raw data before expensive transforms; the field count alone does
     * not bound dynamic text, galleries, or nested source arrays. */
    private function account(mixed $value, int $depth = 0): void {
        if ($depth > 12 || --$this->remainingValueItems < 0) {
            throw new \OverflowException('Schema source data exceeds its item or depth limit.');
        }
        if (is_string($value)) {
            $bytes = strlen($value);
            if ($bytes > ValueNormalizer::MAX_VALUE_BYTES || ($this->remainingValueBytes -= $bytes) < 0) {
                throw new \OverflowException('Schema source data exceeds its byte limit.');
            }
        } elseif (is_array($value)) {
            foreach ($value as $item) { $this->account($item, $depth + 1); }
        }
    }
    public function __construct(private readonly SourceResolver $sources = new SourceResolver(), private readonly ValueNormalizer $normalizer = new ValueNormalizer()) {}
    public function resolve(array $configs, array $blueprint, array $context, callable $reference, array $loop = [], int $depth = 0): array {
        if ($depth > 12) { return []; }
        $out = [];
        foreach ($blueprint as $field) {
            $config = $configs[$field->key] ?? null;
            if (! is_array($config)) { continue; }
            if (--$this->remaining < 0) { throw new \OverflowException('Schema resolution budget exceeded.'); }
            $mode = $config['mode'] ?? '';
            $type = $field->type->value;
            if ($type === 'object_list' && $field->allowSingle && in_array($mode, ['object', 'reference'], true)) { $type = 'object'; }
            if ($mode === AcfGoogleMap::MODE) {
                if (! AcfGoogleMap::supports($field)) { continue; }
                $raw = $this->sources->googleMap($config['source'] ?? [], $context, $loop);
                $this->account($raw);
                $value = AcfGoogleMap::adapt($field->schema, $raw, $this->normalizer);
            } elseif ($mode === 'reference' && $type === 'object') {
                $value = $reference($config['reference'] ?? '', $field->schema);
            } elseif ($mode === 'object' && $type === 'object') {
                $nested = $field->children === [] ? SchemaRegistry::get($config['schema'] ?? '') : null;
                $children = $nested ? $nested::blueprint()->fields : $field->children;
                $value = $this->resolve($config['children'] ?? [], $children, $context, $reference, $loop, $depth + 1);
                if ($nested) { $value = $nested->assemble($value); }
            } elseif ($mode === 'foreach' && $type === 'object_list') {
                $rows = $this->sources->resolve($config['source'] ?? [], $context, $loop);
                $value = [];
                foreach (is_array($rows) ? array_values(array_slice($rows, 0, 100)) : [] as $i => $row) {
                    if (! is_array($row)) { continue; }
                    $item = $this->resolve($config['children'] ?? [], $field->children, $context, $reference, ['row' => $row, 'index' => $i], $depth + 1);
                    if ($item !== []) { $value[] = $item; }
                }
            } elseif ($mode === 'items' && $type === 'object_list') {
                $value = [];
                foreach ($config['items'] ?? [] as $i => $item) {
                    $row = $this->resolve($item, $field->children, $context, $reference, ['index' => $i] + $loop, $depth + 1);
                    if ($row !== []) { $value[] = $row; }
                }
            } elseif ($mode === 'value' && ! in_array($type, ['object', 'object_list'], true)) {
                $value = $this->sources->resolve($config['source'] ?? [], $context, $loop);
                $this->account($value);
                $transform = $config['transform'] ?? 'none';
                if ($transform !== 'none') { $value = $this->normalizer->normalize($value, $transform); }
                $default = match ($type) { 'image' => 'image_url', 'image_list' => 'image_urls', 'url' => 'url', 'number' => 'number', 'integer' => 'integer', 'boolean' => 'boolean', 'text_or_boolean' => 'none', 'date' => $transform === 'date_w3c' ? 'date_w3c' : 'date', 'datetime' => 'date_w3c', 'time' => 'time', default => 'text' };
                // Apply blueprint type even if the chosen transformer was incompatible.
                if ($type === 'text_list') {
                    $value = array_values(array_unique(array_filter(array_map(fn($item) => $field->enumeration !== null ? EnumValue::normalize($field->enumeration, $item) : $this->normalizer->normalize($item, 'text'), is_array($value) ? array_slice($value, 0, ValueNormalizer::MAX_LIST_ITEMS) : [$value]), static fn($item) => $item !== null && $item !== '')));
                } elseif ($field->enumeration !== null) {
                    $value = EnumValue::normalize($field->enumeration, $value);
                } elseif ($type === 'url_list') {
                    $value = array_values(array_unique(array_filter(array_map(fn($item) => $this->normalizer->normalize($item, 'url'), is_array($value) ? array_slice($value, 0, ValueNormalizer::MAX_LIST_ITEMS) : [$value]))));
                } elseif ($transform !== $default) { $value = $this->normalizer->normalize($value, $default); }
            } else { continue; }
            if ($value !== null && $value !== '' && $value !== []) { $out[$field->key] = $value; }
        }
        return $out;
    }
}
