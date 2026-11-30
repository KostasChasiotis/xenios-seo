<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class BedDetails extends DefinedSchema
{
    public static function slug(): string { return 'bed_details'; }
    public static function type(): string { return 'BedDetails'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('numberOfBeds', 'Number of beds', T::Integer, I::Recommended), static::field('typeOfBed', 'Bed type', T::Text, I::Recommended, description: 'Examples: King, Queen, Double, Single.'),
        ];
    }
    public function validate(array $data): array
    {
        $count = (new ValueNormalizer())->normalize($data['numberOfBeds'] ?? null, 'integer');
        return $count !== null && $count > 0 && $this->cleanText($data['typeOfBed'] ?? '') !== '' ? [] : ['Bed details require a positive count and bed type.'];
    }
}
