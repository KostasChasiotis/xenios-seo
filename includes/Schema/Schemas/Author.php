<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\Enums\AuthorType;
use XeniosSEO\Schema\ValueObjects\EnumValue;

/** Union of Person/Organization for author mappings. Legacy author objects default to Person. */
final class Author extends DefinedSchema
{
    public static function slug(): string { return 'author'; }
    public static function type(): string { return 'Person'; }
    public static function label(): string { return 'Author (Person or Organization)'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('name', 'Name', T::Text, I::Recommended), static::field('@type', 'Author type', T::Text, I::Recommended, AuthorType::class),
            static::field('url', 'URL', T::Url, I::Recommended), static::field('sameAs', 'Profile URLs', T::UrlList, I::Recommended),
            static::field('jobTitle', 'Job title'), static::field('honorificPrefix', 'Honorific prefix'), static::field('honorificSuffix', 'Honorific suffix')];
    }
    public function validate(array $data): array
    {
        return $this->cleanText($data['name'] ?? '') === '' || (isset($data['@type']) && EnumValue::normalize(AuthorType::class, $data['@type']) === null) ? ['Author requires a name and a supported type.'] : [];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null && $node['@type'] === 'Organization') { unset($node['jobTitle'], $node['honorificPrefix'], $node['honorificSuffix']); }
        return $node;
    }
}
