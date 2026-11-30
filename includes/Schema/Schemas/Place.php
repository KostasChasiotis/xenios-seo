<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Place extends DefinedSchema
{
    public static function slug(): string { return 'place'; }
    public static function type(): string { return 'Place'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Venue name', T::Text, I::Recommended),
            static::child('address', 'Physical address', PostalAddress::class, I::Required),
            static::child('geo', 'Coordinates', GeoCoordinates::class),
            static::field('url', 'URL', T::Url),
        ];
    }
    public function validate(array $data): array
    {
        return is_array($data['address'] ?? null) && (new PostalAddress())->assemble($data['address']) !== null ? [] : ['Place requires a physical address.'];
    }
}
