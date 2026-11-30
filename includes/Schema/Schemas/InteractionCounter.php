<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class InteractionCounter extends DefinedSchema
{
    public static function slug(): string { return 'interaction_counter'; }
    public static function type(): string { return 'InteractionCounter'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('interactionType', 'Interaction type', T::Text, I::Required, \XeniosSEO\Schema\Enums\InteractionType::class),
            static::field('userInteractionCount', 'Interaction count', T::Integer, I::Required),
        ];
    }
    public function validate(array $data): array
    {
        $count = (new ValueNormalizer())->normalize($data['userInteractionCount'] ?? null, 'integer');
        return $count !== null && $count >= 0 && EnumValue::normalize(\XeniosSEO\Schema\Enums\InteractionType::class, $data['interactionType'] ?? null) !== null ? [] : ['InteractionCounter requires a supported action and nonnegative count.'];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null) { $node['interactionType'] = ['@type' => basename($node['interactionType'])]; }
        return $node;
    }
}
