<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class ProfileEntity extends DefinedSchema
{
    public static function slug(): string { return 'profile_entity'; }
    public static function type(): string { return 'Person'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('@type', 'Entity type', T::Text, I::Recommended, \XeniosSEO\Schema\Enums\AuthorType::class),
            static::field('name', 'Name', T::Text, I::Required), static::field('alternateName', 'Alternate name', T::Text, I::Recommended),
            static::field('identifier', 'Public identifier', T::Text, I::Recommended), static::field('description', 'Description', T::Text, I::Recommended),
            static::field('url', 'URL', T::Url, I::Recommended), static::field('sameAs', 'Other profile URLs', T::UrlList, I::Recommended),
            static::field('image', 'Profile images', T::ImageList, I::Recommended),
            static::child('interactionStatistic', 'Received interactions (followers, likes, friends)', InteractionCounter::class, I::Recommended, list: true, single: true),
            static::child('agentInteractionStatistic', 'Performed interactions (following, likes, posts, shares)', InteractionCounter::class, I::Recommended, list: true, single: true),
        ];
    }
    public function validate(array $data): array
    {
        return ($this->cleanText($data['name'] ?? '') !== '' || $this->cleanText($data['alternateName'] ?? '') !== '') && (!isset($data['@type']) || EnumValue::normalize(\XeniosSEO\Schema\Enums\AuthorType::class, $data['@type']) !== null) ? [] : ['Profile entity requires a name or alternate name and a supported type.'];
    }
}
