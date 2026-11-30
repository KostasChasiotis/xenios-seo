<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Rating extends DefinedSchema
{
    public static function slug(): string { return 'rating'; }
    public static function type(): string { return 'Rating'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('ratingValue', 'Rating value', T::Text, I::Required, description: 'Number, fraction (6 / 10), or percentage (60%).'),
            static::field('bestRating', 'Best rating', T::Number, I::Recommended), static::field('worstRating', 'Worst rating', T::Number, I::Recommended)];
    }
    private function parse(array $data): ?array
    {
        $n = new ValueNormalizer();
        $raw = $data['ratingValue'] ?? null;
        $number = $n->normalize($raw, 'number');
        $min = 1.0; $max = 5.0; $output = $number;
        if ($number === null && is_string($raw)) {
            $raw = trim($raw);
            if (preg_match('/^(\d+(?:\.\d+)?)\s*\/\s*(\d+(?:\.\d+)?)$/D', $raw, $m)) {
                $number = (float) $m[1]; $max = (float) $m[2]; $min = 0.0; $output = $m[1] . ' / ' . $m[2];
            } elseif (preg_match('/^(\d+(?:\.\d+)?)\s*%$/D', $raw, $m)) {
                $number = (float) $m[1]; $max = 100.0; $min = 0.0; $output = $m[1] . '%';
            }
        }
        if ($number === null || ! is_finite($number) || ! is_finite($max) || $max <= $min) { return null; }
        $node = ['@type' => static::type(), 'ratingValue' => $output];
        foreach (['worstRating', 'bestRating'] as $key) {
            if (! array_key_exists($key, $data)) { continue; }
            $bound = $n->normalize($data[$key], 'number');
            if ($bound === null) { return null; }
            if ($key === 'worstRating') { $min = $bound; } else { if (is_string($output) && $bound !== $max) { return null; } $max = $bound; }
            $node[$key] = $bound;
        }
        return $min < $max && $number >= $min && $number <= $max ? $node : null;
    }
    public function validate(array $data): array { return $this->parse($data) === null ? ['Rating is missing or outside its scale.'] : []; }
    public function assemble(array $data): ?array { return $this->parse($data); }
}
