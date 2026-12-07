<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;
use XeniosSEO\Schema\ValueObjects\EnumValue;

/**
 * Defines a single mappable schema field.
 *
 * Schema fields are used by the mapping UI and resolver to understand:
 * - where a field belongs in the schema tree
 * - whether it is primary or secondary
 * - whether Google or Schema.org considers it important
 * - what kind of value it expects
 * - whether it has nested child fields
 */
final class SchemaField
{
    /**
     * @param array<int, SchemaField> $children
     * @param class-string<\BackedEnum>|null $enumeration Allowed values, independent of the underlying scalar type.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly FieldValueType $type,
        public readonly Importance $google,
        public readonly Importance $schemaorg,
        public readonly FieldPlacement $placement = FieldPlacement::Primary,
        public readonly ?string $schema = null,
        public readonly bool $loopable = false,
        public readonly array $children = [],
        public readonly string $description = '',
        public readonly ?string $enumeration = null,
        public readonly bool $allowSingle = false,
    ) {}

    /**
     * Convert the field definition to an array for admin UI use.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key'         => $this->key,
            'label'       => $this->label,
            'type'        => $this->type->value,
            'google'      => $this->google->value,
            'schemaorg'   => $this->schemaorg->value,
            'placement'   => $this->placement->value,
            'schema'      => $this->schema,
            'loopable'    => $this->loopable,
            'description' => $this->description,
            'allowSingle' => $this->allowSingle,
            'referenceSchemas' => $this->schema === null ? null : SchemaRegistry::referenceSlugs($this->schema),
            'choices'     => $this->enumeration === null ? [] : EnumValue::choices($this->enumeration),
            'children'    => array_map(
                static fn(SchemaField $field): array => $field->toArray(),
                $this->children
            ),
        ] + (AcfGoogleMap::supports($this) ? ['objectAdapters' => [AcfGoogleMap::MODE => __('ACF Google Map field', 'xenios-seo')]] : []);
    }
}
