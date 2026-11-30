<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Occupancy extends DefinedSchema
{
    public static function slug(): string { return 'occupancy'; }
    public static function type(): string { return 'QuantitativeValue'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('value', 'Maximum guests', T::Integer, I::Required),
        ];
    }
    public function validate(array $data): array
    {
        $value = (new ValueNormalizer())->normalize($data['value'] ?? null, 'integer');
        return $value !== null && $value > 0 ? [] : ['Occupancy requires a positive guest count.'];
    }
}
