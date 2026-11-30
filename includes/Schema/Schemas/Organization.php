<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

/** Shared identity fields for organizations and their business subtypes. */
class Organization extends DefinedSchema
{
    public static function slug(): string { return 'organization'; }
    public static function type(): string { return 'Organization'; }

    protected static function fields(): array
    {
        return [
            static::field('sameAs', 'Social profile URLs', T::UrlList, I::Recommended),
            static::field('name', 'Name', T::Text, I::Recommended),
            static::field('url', 'URL', T::Url, I::Recommended),
            static::field('logo', 'Logo', T::Image, I::Recommended),
            static::field('alternateName', 'Alternate name', T::Text, I::Recommended),
            static::field('legalName', 'Legal name', T::Text, I::Recommended),
            static::field('description', 'Description', T::Text, I::Recommended),
            static::child('address', 'Addresses', PostalAddress::class, I::Recommended, list: true, single: true),
            static::field('telephone', 'Telephone', T::Text, I::Recommended),
            static::field('email', 'Email', T::Text, I::Recommended),
            static::child('contactPoint', 'Contact points', ContactPoint::class, I::Recommended, list: true, single: true),
            static::field('foundingDate', 'Founding date', T::Date, I::Recommended),
            static::field('duns', 'DUNS number', T::Text, I::Recommended),
            static::field('globalLocationNumber', 'Global location number', T::Text, I::Recommended),
            static::field('iso6523Code', 'ISO 6523 code', T::Text, I::Recommended),
            static::field('leiCode', 'LEI code', T::Text, I::Recommended),
            static::field('naics', 'NAICS code', T::Text, I::Recommended),
            static::child('numberOfEmployees', 'Number of employees', QuantitativeValue::class, I::Recommended),
            static::field('taxID', 'Tax ID', T::Text, I::Recommended),
            static::field('vatID', 'VAT ID', T::Text, I::Recommended),
        ];
    }

    public function validate(array $data): array
    {
        return $this->cleanText($data['name'] ?? '') === '' ? ['Organization requires a name.'] : [];
    }
}
