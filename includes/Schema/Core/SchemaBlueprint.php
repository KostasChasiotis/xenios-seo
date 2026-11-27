<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

/**
 * Defines the mappable structure of a schema.
 *
 * A blueprint does not resolve values. It only describes the schema tree,
 * its fields, and which fields should appear as primary or secondary in
 * the mapping UI.
 */
final class SchemaBlueprint
{
    /**
     * @param array<int, SchemaField> $fields
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $type,
        public readonly string $label,
        public readonly bool $adminSelectable,
        public readonly array $fields,
    ) {}

    /**
     * Return primary fields for the right-side mapping tree.
     *
     * @return array<int, SchemaField>
     */
    public function primaryFields(): array
    {
        return array_values(array_filter(
            $this->fields,
            static fn(SchemaField $field): bool => $field->placement->value === 'primary'
        ));
    }

    /**
     * Return secondary fields for the left-side addable field list.
     *
     * @return array<int, SchemaField>
     */
    public function secondaryFields(): array
    {
        return array_values(array_filter(
            $this->fields,
            static fn(SchemaField $field): bool => $field->placement->value === 'secondary'
        ));
    }

    /**
     * Convert the blueprint to an array for admin UI use.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug'             => $this->slug,
            'type'             => $this->type,
            'label'            => $this->label,
            'adminSelectable'  => $this->adminSelectable,
            'fields'           => array_map(
                static fn(SchemaField $field): array => $field->toArray(),
                $this->fields
            ),
        ];
    }
}
