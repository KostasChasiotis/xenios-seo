<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class RentalReview extends NestedReview
{
    public static function slug(): string { return 'rental_review'; }
    public static function type(): string { return 'Review'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            ...parent::fields(), static::field('contentReferenceTime', 'Start date of stay', T::DateTime, I::Recommended),
        ];
    }
    public function validate(array $data): array
    {
        $errors = parent::validate($data);
        if (!(new ValueNormalizer())->normalize($data['datePublished'] ?? null, 'date')) { $errors[] = 'Vacation rental review requires a publication date.'; }
        return $errors;
    }
}
