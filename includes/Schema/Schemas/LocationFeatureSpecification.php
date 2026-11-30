<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class LocationFeatureSpecification extends DefinedSchema
{
    public static function slug(): string { return 'location_feature_specification'; }
    public static function type(): string { return 'LocationFeatureSpecification'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Amenity name', T::Text, I::Recommended, \XeniosSEO\Schema\Enums\RentalAmenity::class),
            static::field('value', 'Amenity value', T::TextOrBoolean, I::Recommended, description: 'Use true/false for availability, or the documented detail for internetType, parkingType, poolType or licenseNum.'),
        ];
    }
    public function validate(array $data): array
    {
        $name = EnumValue::normalize(\XeniosSEO\Schema\Enums\RentalAmenity::class, $data['name'] ?? null); $value = $data['value'] ?? null;
        if ($name === 'licenseNum') { $valid = $this->cleanText($value) !== '' && !is_bool($value); }
        elseif (in_array($name, ['internetType','parkingType','poolType'], true)) { $valid = in_array($value, $name === 'poolType' ? ['Indoor','Outdoor','None'] : ['Free','Paid','None'], true); }
        else { $valid = is_bool($value) || in_array($value, ['true','false','1','0',1,0,'yes','no','on','off'], true); }
        return $name !== null && $valid ? [] : ['Amenity requires a supported name and matching boolean or detail value.'];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null && !in_array($node['name'], ['internetType','parkingType','poolType','licenseNum'], true)) { $node['value'] = (new ValueNormalizer())->normalize($node['value'], 'boolean'); }
        if ($node !== null && $node['name'] === 'licenseNum') { $node['value'] = $this->cleanText($node['value']); }
        return $node;
    }
}
