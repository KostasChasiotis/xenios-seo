<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class FloorSize extends DefinedSchema
{
    public static function slug(): string { return 'floor_size'; }
    public static function type(): string { return 'QuantitativeValue'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('value', 'Floor area', T::Number, I::Recommended), static::field('unitCode', 'Area unit', T::Text, I::Recommended, \XeniosSEO\Schema\Enums\AreaUnit::class),
        ];
    }
    public function validate(array $data): array
    {
        $value = (new ValueNormalizer())->normalize($data['value'] ?? null, 'number');
        return $value !== null && $value > 0 && EnumValue::normalize(\XeniosSEO\Schema\Enums\AreaUnit::class, $data['unitCode'] ?? null) !== null ? [] : ['Floor size requires a positive area and supported unit.'];
    }
}
