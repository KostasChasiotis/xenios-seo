<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

/** Blueprint-controlled scalar values; UI and runtime share the enum definition. */
final class EnumValue
{
    /** @param class-string<\BackedEnum> $enum @return array<string, string> */
    public static function choices(string $enum): array
    {
        $choices = [];
        foreach ($enum::cases() as $case) {
            $choices[(string) $case->value] = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $case->name);
        }
        return $choices;
    }

    /** Accept enum values, member names and legacy http://schema.org URLs. */
    public static function normalize(string $enum, mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (str_starts_with($value, 'http://schema.org/')) {
            $value = 'https://' . substr($value, 7);
        }
        foreach ($enum::cases() as $case) {
            if ((string) $case->value === $value || strcasecmp($case->name, $value) === 0) {
                return (string) $case->value;
            }
        }
        return null;
    }
}
