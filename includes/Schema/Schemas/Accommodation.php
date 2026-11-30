<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Accommodation extends DefinedSchema
{
    public static function slug(): string { return 'accommodation'; }
    public static function type(): string { return 'Accommodation'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::child('occupancy', 'Maximum occupancy', Occupancy::class, I::Required),
            static::field('additionalType', 'Room type', T::Text, I::Recommended, \XeniosSEO\Schema\Enums\RentalRoomType::class),
            static::child('amenityFeature', 'Amenities', LocationFeatureSpecification::class, I::Recommended, list: true, single: true),
            static::child('bed', 'Beds', BedDetails::class, I::Recommended, list: true, single: true), static::child('floorSize', 'Floor size', FloorSize::class, I::Recommended),
            static::field('numberOfBathroomsTotal', 'Bathrooms', T::Number, I::Recommended), static::field('numberOfBedrooms', 'Bedrooms', T::Integer, I::Recommended),
            static::field('numberOfRooms', 'Rooms', T::Integer, I::Recommended), static::field('petsAllowed', 'Pets allowed', T::Boolean), static::field('smokingAllowed', 'Smoking allowed', T::Boolean),
        ];
    }
    public function validate(array $data): array
    {
        return is_array($data['occupancy'] ?? null) && (new Occupancy())->validate($data['occupancy']) === [] ? [] : ['Accommodation requires maximum occupancy.'];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null) { foreach (['numberOfBathroomsTotal','numberOfBedrooms','numberOfRooms'] as $key) { if (isset($node[$key]) && $node[$key] < 0) { unset($node[$key]); } } }
        return $node;
    }
}
