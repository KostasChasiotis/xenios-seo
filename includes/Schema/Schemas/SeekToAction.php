<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class SeekToAction extends DefinedSchema
{
    public static function slug(): string { return 'seek_to_action'; }
    public static function type(): string { return 'SeekToAction'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('target', 'Timestamp URL template', T::Text, I::Required, description: 'Include {seek_to_second_number} where the timestamp belongs.'),
            static::field('startOffset-input', 'Offset input', T::Text, I::Required, description: 'Use required name=seek_to_second_number.'),
        ];
    }
    public function validate(array $data): array
    {
        $target = $this->cleanText($data['target'] ?? '');
        return substr_count($target, '{seek_to_second_number}') === 1 && \XeniosSEO\Schema\ValueObjects\SchemaUrl::fromMixed(str_replace('{seek_to_second_number}', '0', $target)) !== null && !preg_match('/[{}]/', str_replace('{seek_to_second_number}', '', $target)) && $this->cleanText($data['startOffset-input'] ?? '') === 'required name=seek_to_second_number' ? [] : ['SeekToAction requires a valid timestamp template and offset input.'];
    }
}
