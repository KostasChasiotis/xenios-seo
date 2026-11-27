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
 * Defines and assembles a Schema.org ListItem node.
 */
final class ListItem extends Schema
{
    public static function slug(): string
    {
        return 'list_item';
    }

    public static function type(): string
    {
        return 'ListItem';
    }

    public static function label(): string
    {
        return __('ListItem', 'xenios-seo');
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
                    key: 'position',
                    label: __('Position', 'xenios-seo'),
                    type: FieldValueType::Integer,
                    google: Importance::Recommended,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary
                ),
                new SchemaField(
                    key: 'name',
                    label: __('Name', 'xenios-seo'),
                    type: FieldValueType::Text,
                    google: Importance::Recommended,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary
                ),
                new SchemaField(
                    key: 'url',
                    label: __('URL', 'xenios-seo'),
                    type: FieldValueType::Url,
                    google: Importance::Optional,
                    schemaorg: Importance::Optional,
                    placement: FieldPlacement::Primary
                ),
                new SchemaField(
                    key: 'item',
                    label: __('Item', 'xenios-seo'),
                    type: FieldValueType::Object,
                    google: Importance::Optional,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Secondary
                ),
            ]
        );
    }

    public function validate(array $data): array
    {
        if ($this->cleanText($data['name'] ?? '') === '' && empty($data['item'])) {
            return ['ListItem requires either name or item.'];
        }

        return [];
    }

    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) {
            return null;
        }

        $node = [
            '@type' => self::type(),
        ];

        if (is_numeric($data['position'] ?? null)) {
            $node['position'] = (int) $data['position'];
        }

        foreach (['name', 'url'] as $key) {
            $value = $this->cleanText($data[$key] ?? '');

            if ($value !== '') {
                $node[$key] = $value;
            }
        }

        if (! empty($data['item']) && is_array($data['item'])) {
            $node['item'] = $data['item'];
        }

        return $node;
    }
}
