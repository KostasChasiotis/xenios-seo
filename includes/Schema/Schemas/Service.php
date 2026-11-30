<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;

/** Semantic Service markup, not a standalone Google rich result type. */
final class Service extends DefinedSchema
{
    public static function slug(): string { return 'service'; }
    public static function type(): string { return 'Service'; }
    protected static function fields(): array
    {
        return [static::field('name', 'Name'), static::field('description', 'Description'), static::field('serviceType', 'Service type'),
            static::field('url', 'URL', T::Url), static::field('image', 'Images', T::ImageList), static::field('areaServed', 'Areas served', T::TextList),
            static::child('provider', 'Provider', Organization::class), static::child('offers', 'Offers', Offer::class, list: true, single: true),
            static::field('termsOfService', 'Terms of service URL', T::Url), static::field('category', 'Category', T::TextList)];
    }
    public function validate(array $data): array { return $this->cleanText($data['name'] ?? '') !== '' ? [] : ['Service requires a name.']; }
}
