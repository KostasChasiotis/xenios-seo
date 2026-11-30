<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\Enums\ReviewedType;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class ReviewedItem extends DefinedSchema
{
    public static function slug(): string { return 'reviewed_item'; }
    public static function type(): string { return 'Thing'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('@type', 'Reviewed item type', T::Text, I::Required, ReviewedType::class), static::field('name', 'Name', T::Text, I::Required), static::field('url', 'URL', T::Url), static::field('image', 'Images', T::ImageList)];
    }
    public function validate(array $data): array
    {
        return $this->cleanText($data['name'] ?? '') !== '' && EnumValue::normalize(ReviewedType::class, $data['@type'] ?? null) !== null ? [] : ['Review requires a named, supported item type.'];
    }
}
