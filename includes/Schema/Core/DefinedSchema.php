<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\Enums\FieldPlacement as P;
use XeniosSEO\Schema\ValueObjects\EnumValue;

/** Reusable assembly of declared, normalized fields. Subclasses own validation. */
abstract class DefinedSchema extends Schema
{
    protected static function field(string $key, string $label, T $type = T::Text, I $google = I::Optional, ?string $enum = null, string $description = ''): SchemaField
    {
        return new SchemaField($key, __($label, 'xenios-seo'), $type, $google, I::Optional, P::Primary, description: $description, enumeration: $enum);
    }

    protected static function child(string $key, string $label, string $class, I $google = I::Optional, bool $list = false, bool $single = false, ?array $fields = null, string $description = ''): SchemaField
    {
        return new SchemaField($key, __($label, 'xenios-seo'), $list ? T::ObjectList : T::Object, $google, I::Optional, P::Primary,
            schema: $class::slug(), loopable: $list, children: $fields ?? $class::blueprint()->fields,
            description: $description, allowSingle: $single);
    }

    public static function blueprint(): SchemaBlueprint
    {
        return new SchemaBlueprint(static::slug(), static::type(), static::label(), static::isAdminSelectable(), static::fields());
    }

    abstract protected static function fields(): array;

    public static function label(): string { return __(static::type(), 'xenios-seo'); }

    protected function textLength(string $value): int
    {
        // WordPress can run without the mbstring extension.
        $count = preg_match_all('/./us', $value);
        return $count === false ? strlen($value) : $count;
    }

    protected function values(array $data, ?array $fields = null): array
    {
        $node = ['@type' => static::type()];
        $normalizer = new ValueNormalizer();
        foreach ($fields ?? static::fields() as $field) {
            if (! array_key_exists($field->key, $data)) { continue; }
            $value = $data[$field->key];
            $type = $field->type;
            if ($type === T::Object || $type === T::ObjectList) {
                $schema = $field->schema ? SchemaRegistry::get($field->schema) : null;
                if (! $schema || ! is_array($value)) { continue; }
                if ($type === T::Object || ($field->allowSingle && ! array_is_list($value))) {
                    $value = $this->nested($schema, $value);
                } else {
                    $items = [];
                    foreach ($value as $item) {
                        if (is_array($item) && ($child = $this->nested($schema, $item)) !== null) { $items[] = $child; }
                    }
                    $value = $items;
                }
            } elseif ($type === T::TextList || $type === T::UrlList) {
                $values = is_array($value) ? array_slice($value, 0, ValueNormalizer::MAX_LIST_ITEMS) : [$value];
                $value = array_values(array_unique(array_filter(array_map(static fn($v) => $field->enumeration
                    ? EnumValue::normalize($field->enumeration, $v) : $normalizer->normalize($v, $type === T::UrlList ? 'url' : 'text'), $values), static fn($v) => $v !== null && $v !== '')));
            } elseif ($field->enumeration !== null) {
                $value = EnumValue::normalize($field->enumeration, $value);
            } else {
                $value = $normalizer->normalize($value, match ($type) {
                    T::Image => 'image_url', T::ImageList => 'image_urls', T::Url => 'url', T::Number => 'number',
                    T::Integer => 'integer', T::Boolean => 'boolean', T::TextOrBoolean => 'none', T::Date => 'date', T::DateTime => 'date_w3c', T::Time => 'time', default => 'text',
                });
            }
            if ($value !== null && $value !== '' && $value !== []) { $node[$field->key] = $value; }
        }
        return $node;
    }

    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) { return null; }
        $node = $this->values($data);
        return count($node) > 1 ? $node : null;
    }
}
