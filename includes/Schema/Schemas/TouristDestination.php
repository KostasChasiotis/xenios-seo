<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class TouristDestination extends DefinedSchema
{
    public static function slug(): string { return 'tourist_destination'; }
    public static function type(): string { return 'TouristDestination'; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Destination name'), static::field('description', 'Description'), static::field('url', 'URL', T::Url), static::field('image', 'Images', T::ImageList),
            static::child('address', 'Address', PostalAddress::class), static::child('geo', 'Coordinates', GeoCoordinates::class),
            static::field('touristType', 'Types of tourists', T::TextList), static::child('includesAttraction', 'Attractions', TouristAttraction::class, list: true, single: true),
            static::field('sameAs', 'Other URLs', T::UrlList),
        ];
    }
    public function validate(array $data): array
    {
        return $this->cleanText($data['name'] ?? '') !== '' ? [] : ['TouristDestination requires a name.'];
    }
}
