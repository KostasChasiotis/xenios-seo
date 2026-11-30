<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

class LocalBusiness extends Organization
{
    public static function slug(): string { return 'local_business'; }
    public static function type(): string { return 'LocalBusiness'; }

    protected static function businessFields(): array
    {
        $fields = array_column(parent::fields(), null, 'key');
        $fields['name'] = static::field('name', 'Name', T::Text, I::Required);
        $fields['address'] = static::child('address', 'Physical address', PostalAddress::class, I::Required);
        return [...array_values($fields),
            static::field('image', 'Images', T::ImageList, I::Recommended),
            static::child('geo', 'Geographic coordinates', GeoCoordinates::class, I::Recommended),
            static::child('openingHoursSpecification', 'Opening hours', OpeningHoursSpecification::class, I::Recommended, list: true, single: true),
            static::field('priceRange', 'Price range', T::Text, I::Recommended),
            static::field('menu', 'Menu URL (food businesses)', T::Url, I::Recommended),
            static::field('servesCuisine', 'Cuisine (food businesses)', T::TextList, I::Recommended),
            static::child('aggregateRating', 'Aggregate rating', AggregateRating::class, I::Recommended, description: 'Google only recommends reviews about other businesses; self-serving local business stars are not eligible.'),
            static::child('review', 'Reviews', NestedReview::class, I::Recommended, list: true, single: true, description: 'Only map genuine, visible reviews. Self-serving local business reviews are not eligible for Google stars.'),
        ];
    }
    protected static function fields(): array
    {
        // Departments are full business objects, one inline level. Separate mappings can reference a business.
        return [...static::businessFields(), static::child('department', 'Departments', self::class, I::Recommended, list: true, single: true, fields: self::businessFields())];
    }
    public function validate(array $data): array
    {
        $address = $data['address'] ?? null;
        return [...parent::validate($data), ...(is_array($address) && (new PostalAddress())->assemble($address) !== null ? [] : ['LocalBusiness requires a physical address.'])];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null && isset($node['priceRange']) && $this->textLength($node['priceRange']) >= 100) { unset($node['priceRange']); }
        return $node;
    }
}
