<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class Performer extends DefinedSchema
{
    public static function slug(): string { return 'performer'; }
    public static function type(): string { return 'Person'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('@type', 'Performer type', T::Text, I::Recommended, \XeniosSEO\Schema\Enums\PerformerType::class),
            static::field('name', 'Name', T::Text, I::Required), static::field('url', 'URL', T::Url),
        ];
    }
    public function validate(array $data): array
    {
        return $this->cleanText($data['name'] ?? '') !== '' && (!isset($data['@type']) || EnumValue::normalize(\XeniosSEO\Schema\Enums\PerformerType::class, $data['@type']) !== null) ? [] : ['Performer requires a name and valid type.'];
    }
}
