<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class VacationRental extends LodgingBusiness
{
    public static function slug(): string { return 'vacation_rental'; }
    public static function type(): string { return 'VacationRental'; }
    protected static function fields(): array
    {
        return [
            ...array_values(array_filter(parent::fields(), static fn($f) => !in_array($f->key, ['name','address','image','geo','review','checkinTime','checkoutTime'], true))),
            static::field('name', 'Rental name', T::Text, I::Required), static::field('identifier', 'Stable property identifier', T::Text, I::Required),
            static::child('containsPlace', 'Accommodation', Accommodation::class, I::Required), static::field('image', 'Property images (Google requires at least eight)', T::ImageList, I::Required),
            static::child('geo', 'Coordinates', GeoCoordinates::class, I::Required), static::field('latitude', 'Latitude (alternative to geo)', T::Number, I::Required), static::field('longitude', 'Longitude (alternative to geo)', T::Number, I::Required),
            static::child('address', 'Physical address', PostalAddress::class, I::Recommended), static::field('additionalType', 'Rental category', T::Text, I::Recommended, description: 'Examples: Villa, Apartment, House, Cottage.'),
            static::child('brand', 'Brand', Brand::class, I::Recommended), static::field('checkinTime', 'Check-in time', T::Time, I::Recommended), static::field('checkoutTime', 'Check-out time', T::Time, I::Recommended),
            static::field('knowsLanguage', 'Host language codes', T::TextList, I::Recommended), static::child('review', 'Rental reviews', RentalReview::class, I::Recommended, list: true, single: true),
        ];
    }
    public function validate(array $data): array
    {
        $n = new ValueNormalizer(); $errors = [];
        foreach (['name','identifier'] as $key) { if ($this->cleanText($data[$key] ?? '') === '') { $errors[] = 'VacationRental requires '.$key.'.'; } }
        if (!$n->normalize($data['image'] ?? null, 'image_urls')) { $errors[] = 'VacationRental requires images.'; }
        if (!is_array($data['containsPlace'] ?? null) || (new Accommodation())->validate($data['containsPlace']) !== []) { $errors[] = 'VacationRental requires accommodation with occupancy.'; }
        if ((new GeoCoordinates())->validate($data) !== [] && (!is_array($data['geo'] ?? null) || (new GeoCoordinates())->validate($data['geo']) !== [])) { $errors[] = 'VacationRental requires valid coordinates.'; }
        return $errors;
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null) {
            if (isset($node['geo'])) { unset($node['latitude'], $node['longitude']); }
            // Prefer the complete nested pair; never emit a partial coordinate pair.
            if (!isset($node['latitude'], $node['longitude'])) { unset($node['latitude'], $node['longitude']); }
        }
        return $node;
    }
}
