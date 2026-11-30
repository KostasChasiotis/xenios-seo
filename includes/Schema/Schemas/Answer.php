<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;

/**
 * Defines and assembles a Schema.org Answer node.
 */
final class Answer extends Schema
{
    public static function slug(): string
    {
        return 'answer';
    }

    public static function type(): string
    {
        return 'Answer';
    }

    public static function label(): string
    {
        return __('Answer', 'xenios-seo');
    }

    public static function isAdminSelectable(): bool
    {
        return false;
    }

    public static function blueprint(): SchemaBlueprint
    {
        return new SchemaBlueprint(
            slug: self::slug(),
            type: self::type(),
            label: self::label(),
            adminSelectable: false,
            fields: [
                new SchemaField(
                    key: 'text',
                    label: __('Answer Text', 'xenios-seo'),
                    type: FieldValueType::Text,
                    google: Importance::Optional,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary,
                    description: __('The visible answer text.', 'xenios-seo')
                ),
            ]
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<int, string>
     */
    public function validate(array $data): array
    {
        if ($this->cleanText($data['text'] ?? '') === '') {
            return ['Answer requires text.'];
        }

        return [];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) {
            return null;
        }

        return [
            '@type' => self::type(),
            'text'  => $this->cleanText($data['text']),
        ];
    }
}
