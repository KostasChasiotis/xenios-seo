<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;

/** A rating summary for the parent item, not an independent review entity. */
final class AggregateRating extends Schema
{
    public static function slug(): string { return 'aggregate_rating'; }
    public static function type(): string { return 'AggregateRating'; }
    public static function label(): string { return __('Aggregate Rating', 'xenios-seo'); }
    public static function isAdminSelectable(): bool { return false; }

    public static function blueprint(): SchemaBlueprint
    {
        return new SchemaBlueprint(
            slug: self::slug(),
            type: self::type(),
            label: self::label(),
            adminSelectable: false,
            fields: [
                new SchemaField(
                    key: 'ratingValue',
                    label: __('Rating Value', 'xenios-seo'),
                    type: FieldValueType::Number,
                    google: Importance::Required,
                    schemaorg: Importance::Recommended,
                    description: __('Average rating shown on this page.', 'xenios-seo')
                ),
                new SchemaField(
                    key: 'ratingCount',
                    label: __('Rating Count', 'xenios-seo'),
                    type: FieldValueType::Integer,
                    google: Importance::Required,
                    schemaorg: Importance::Recommended,
                    description: __('Total ratings. At least one of Rating Count or Review Count must be positive.', 'xenios-seo')
                ),
                new SchemaField(
                    key: 'reviewCount',
                    label: __('Review Count', 'xenios-seo'),
                    type: FieldValueType::Integer,
                    google: Importance::Required,
                    schemaorg: Importance::Recommended,
                    description: __('Total reviews. At least one of Rating Count or Review Count must be positive.', 'xenios-seo')
                ),
                new SchemaField(
                    key: 'bestRating',
                    label: __('Best Rating', 'xenios-seo'),
                    type: FieldValueType::Number,
                    google: Importance::Recommended,
                    schemaorg: Importance::Optional,
                    description: __('Maximum of the rating scale. If unmapped, 5 is assumed.', 'xenios-seo')
                ),
                new SchemaField(
                    key: 'worstRating',
                    label: __('Worst Rating', 'xenios-seo'),
                    type: FieldValueType::Number,
                    google: Importance::Recommended,
                    schemaorg: Importance::Optional,
                    description: __('Minimum of the rating scale. If unmapped, 1 is assumed.', 'xenios-seo')
                ),
            ]
        );
    }

    public function validate(array $data): array
    {
        $errors = [];
        $normalizer = new ValueNormalizer();
        $rating = $normalizer->normalize($data['ratingValue'] ?? null, 'number');
        $best = $normalizer->normalize(array_key_exists('bestRating', $data) ? $data['bestRating'] : 5, 'number');
        $worst = $normalizer->normalize(array_key_exists('worstRating', $data) ? $data['worstRating'] : 1, 'number');
        if ($rating === null) {
            $errors[] = 'AggregateRating requires a numeric ratingValue.';
        }
        if ($best === null || $worst === null || $best <= $worst) {
            $errors[] = 'AggregateRating requires a valid rating scale.';
        } elseif ($rating !== null && ($rating < $worst || $rating > $best)) {
            $errors[] = 'AggregateRating ratingValue is outside the rating scale.';
        }
        $positiveCount = false;
        foreach (['ratingCount', 'reviewCount'] as $key) {
            if (! array_key_exists($key, $data)) { continue; }
            $count = $normalizer->normalize($data[$key], 'integer');
            if ($count === null || $count < 0) {
                $errors[] = 'AggregateRating ' . $key . ' must be a non-negative integer.';
            } elseif ($count > 0) {
                $positiveCount = true;
            }
        }
        if (! $positiveCount) {
            $errors[] = 'AggregateRating requires a positive ratingCount or reviewCount.';
        }
        return $errors;
    }

    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) { return null; }
        $normalizer = new ValueNormalizer();
        $node = ['@type' => self::type(), 'ratingValue' => $normalizer->normalize($data['ratingValue'], 'number')];
        foreach (['ratingCount', 'reviewCount', 'bestRating', 'worstRating'] as $key) {
            if (array_key_exists($key, $data)) {
                $node[$key] = $normalizer->normalize($data[$key], in_array($key, ['ratingCount', 'reviewCount'], true) ? 'integer' : 'number');
            }
        }
        return $node;
    }
}
