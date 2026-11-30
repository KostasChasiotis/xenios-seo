<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class ProfilePage extends DefinedSchema
{
    public static function slug(): string { return 'profile_page'; }
    public static function type(): string { return 'ProfilePage'; }
    protected static function fields(): array
    {
        return [
            static::child('mainEntity', 'Profile subject (Person or Organization)', ProfileEntity::class, I::Required),
            static::field('dateCreated', 'Profile creation date', T::DateTime, I::Recommended), static::field('dateModified', 'Profile modification date', T::DateTime, I::Recommended),
            static::child('hasPart', 'Published articles shown on this profile', Article::class, list: true, single: true),
            static::field('name', 'Page name'), static::field('url', 'Page URL', T::Url), static::field('description', 'Page description'),
        ];
    }
    public function validate(array $data): array
    {
        return is_array($data['mainEntity'] ?? null) && (new ProfileEntity())->validate($data['mainEntity']) === [] ? [] : ['ProfilePage requires a named Person or Organization.'];
    }
}
