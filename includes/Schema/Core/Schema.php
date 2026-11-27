<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

/**
 * Base contract for all schema definitions.
 *
 * In the mapping-first architecture, schemas define their blueprint,
 * validate resolved data, and assemble final JSON-LD output.
 */
abstract class Schema
{
    abstract public static function slug(): string;

    abstract public static function type(): string;

    abstract public static function label(): string;

    public static function isAdminSelectable(): bool
    {
        return true;
    }

    abstract public static function blueprint(): SchemaBlueprint;

    /**
     * Validate resolved schema data before rendering.
     *
     * @param array<string, mixed> $data
     * @return array<int, string> Validation error messages.
     */
    abstract public function validate(array $data): array;

    /**
     * Assemble final JSON-LD node from resolved data.
     *
     * Return null when data is not valid enough to render.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    abstract public function assemble(array $data): ?array;

    /** Nested mappings can reference an already validated graph node. */
    protected function nested(Schema $schema, array $data): ?array
    {
        if (isset($data['__xseo_ref'])) { return ['@id' => $data['__xseo_ref']]; }
        return $schema->assemble($data);
    }

    protected function cleanText(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $text = wp_strip_all_tags((string) $value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text);

        return trim((string) $text);
    }
}
