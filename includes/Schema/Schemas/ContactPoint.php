<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class ContactPoint extends DefinedSchema
{
    public static function slug(): string { return 'contact_point'; }
    public static function type(): string { return 'ContactPoint'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('telephone', 'Telephone', T::Text, I::Recommended), static::field('email', 'Email', T::Text, I::Recommended),
            static::field('contactType', 'Contact type'), static::field('url', 'Contact URL', T::Url), static::field('availableLanguage', 'Languages', T::TextList)];
    }
    public function validate(array $data): array
    {
        return $this->cleanText($data['telephone'] ?? '') !== '' || $this->cleanText($data['email'] ?? '') !== '' || $this->cleanText($data['url'] ?? '') !== '' ? [] : ['ContactPoint needs contact details.'];
    }
}
