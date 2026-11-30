<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class QuantitativeValue extends DefinedSchema
{
    public static function slug(): string { return 'quantitative_value'; }
    public static function type(): string { return 'QuantitativeValue'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('value', 'Value', T::Integer, I::Recommended), static::field('minValue', 'Minimum', T::Integer, I::Recommended), static::field('maxValue', 'Maximum', T::Integer, I::Recommended)];
    }
    public function validate(array $data): array
    {
        $n = new ValueNormalizer();
        $value = $n->normalize($data['value'] ?? null, 'integer');
        $min = $n->normalize($data['minValue'] ?? null, 'integer');
        $max = $n->normalize($data['maxValue'] ?? null, 'integer');
        if ($value !== null && $value >= 0 && ! array_key_exists('minValue', $data) && ! array_key_exists('maxValue', $data)) { return []; }
        return $value === null && $min !== null && $max !== null && $min >= 0 && $max >= $min ? [] : ['Provide an employee count or valid range.'];
    }
}
