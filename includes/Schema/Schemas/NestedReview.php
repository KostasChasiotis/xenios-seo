<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

/** Nested review inherits the reviewed item from the parent. */
class NestedReview extends DefinedSchema
{
    public static function slug(): string { return 'nested_review'; }
    public static function type(): string { return 'Review'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::child('author', 'Review author', Author::class, I::Required), static::child('reviewRating', 'Rating', Rating::class, I::Required),
            static::field('datePublished', 'Published date', T::Date, I::Recommended), static::field('name', 'Review title'), static::field('reviewBody', 'Review text')];
    }
    public function validate(array $data): array
    {
        $author = $data['author'] ?? null;
        $rating = $data['reviewRating'] ?? null;
        if (! is_array($author) || (new Author())->validate($author) !== [] || $this->textLength($this->cleanText($author['name'] ?? '')) >= 100) { return ['Review requires a valid author name shorter than 100 characters.']; }
        return is_array($rating) && (new Rating())->validate($rating) === [] ? [] : ['Review requires a valid rating.'];
    }
}
