<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Clip extends DefinedSchema
{
    public static function slug(): string { return 'clip'; }
    public static function type(): string { return 'Clip'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Clip title', T::Text, I::Required), static::field('startOffset', 'Start offset (seconds)', T::Number, I::Required),
            static::field('endOffset', 'End offset (seconds)', T::Number, I::Recommended), static::field('url', 'Timestamp URL', T::Url, I::Required),
        ];
    }
    public function validate(array $data): array
    {
        $n = new ValueNormalizer(); $start = $n->normalize($data['startOffset'] ?? null, 'number'); $end = $n->normalize($data['endOffset'] ?? null, 'number');
        return $this->cleanText($data['name'] ?? '') !== '' && $start !== null && $start >= 0 && ($end === null || $end > $start) && $n->normalize($data['url'] ?? null, 'url') !== '' ? [] : ['Clip requires a name, nonnegative start offset, valid URL and later end offset if supplied.'];
    }
}
