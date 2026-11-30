<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Enums\Importance as I;

final class Review extends NestedReview
{
    public static function slug(): string { return 'review'; }
    public static function isAdminSelectable(): bool { return true; }
    protected static function fields(): array
    {
        return [static::child('itemReviewed', 'Item reviewed', ReviewedItem::class, I::Required), ...parent::fields()];
    }
    public function validate(array $data): array
    {
        $item = $data['itemReviewed'] ?? null;
        $valid = is_array($item) && $this->cleanText($item['name'] ?? '') !== '' && (isset($item['__xseo_ref']) || (new ReviewedItem())->validate($item) === []);
        return [...parent::validate($data), ...($valid ? [] : ['Standalone review requires the reviewed item.'])];
    }
}
