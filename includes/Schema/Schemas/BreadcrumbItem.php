<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class BreadcrumbItem extends DefinedSchema
{
    public static function slug(): string { return 'breadcrumb_item'; }
    public static function type(): string { return 'ListItem'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('position', 'Position', T::Integer, I::Required, description: 'Leave unmapped to use the list order.'), static::field('name', 'Name', T::Text, I::Required),
            static::field('item', 'Page URL', T::Url, I::Required, description: 'Required except for the last breadcrumb.')];
    }
    public function validate(array $data): array
    {
        $position = (new ValueNormalizer())->normalize($data['position'] ?? null, 'integer');
        return $position !== null && $position > 0 && $this->cleanText($data['name'] ?? '') !== '' ? [] : ['Invalid breadcrumb position or name.'];
    }
}
