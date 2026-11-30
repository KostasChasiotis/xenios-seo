<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

/** Shared Article family, including legacy single-author BlogPosting mappings. */
class Article extends DefinedSchema
{
    public static function slug(): string { return 'article'; }
    public static function type(): string { return 'Article'; }
    protected static function fields(): array
    {
        return [
            static::field('headline', 'Headline', T::Text, I::Recommended),
            static::child('mainEntityOfPage', 'Main entity of page', WebPage::class),
            static::field('image', 'Images', T::ImageList, I::Recommended),
            static::field('datePublished', 'Published date/time', T::DateTime, I::Recommended),
            static::field('dateModified', 'Modified date/time', T::DateTime, I::Recommended),
            static::child('author', 'Authors', Author::class, I::Recommended, list: true, single: true),
            static::child('publisher', 'Publisher', Organization::class),
            static::field('description', 'Description'), static::field('url', 'URL', T::Url),
            static::field('articleBody', 'Article body'), static::field('articleSection', 'Article section', T::TextList), static::field('inLanguage', 'Language'),
            static::field('keywords', 'Keywords', T::TextList),
        ];
    }
    public function validate(array $data): array
    {
        // Google does not require individual Article properties; do not emit an empty node.
        return $data !== [] ? [] : ['Article requires mapped content.'];
    }
}
