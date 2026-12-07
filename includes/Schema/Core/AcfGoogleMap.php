<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

/** Adapt a saved ACF location to one declared nested schema, never to its siblings. */
final class AcfGoogleMap
{
    public const MODE = 'acf_google_map';
    public const SOURCES = ['acf_field', 'acf_sub_field', 'acf_option_field'];

    public static function supports(SchemaField $field): bool {
        return in_array($field->schema, ['postal_address', 'geo_coordinates'], true)
            && ($field->type->value === 'object' || ($field->type->value === 'object_list' && $field->allowSingle));
    }

    /** Return normalized child data; the existing schema assembler owns @type and validation. */
    public static function adapt(string $schema, mixed $raw, ValueNormalizer $normalizer): array {
        if (! is_array($raw)) { return []; }
        if ($schema === 'geo_coordinates') {
            $lat = $normalizer->normalize($raw['lat'] ?? null, 'number');
            $lng = $normalizer->normalize($raw['lng'] ?? null, 'number');
            return $lat !== null && $lng !== null && is_finite($lat) && is_finite($lng)
                && abs($lat) <= 90 && abs($lng) <= 180
                ? ['latitude' => $lat, 'longitude' => $lng] : [];
        }
        if ($schema !== 'postal_address') { return []; }
        $text = static function (string $key) use ($raw, $normalizer): string {
            $value = $raw[$key] ?? null;
            return is_string($value) || is_int($value) || is_float($value)
                ? $normalizer->normalize($value, 'text') : '';
        };
        $street = $text('street_name');
        if ($street === '') { $street = $text('street_name_short'); }
        $number = $text('street_number');
        $region = $text('state');
        if ($region === '') { $region = $text('state_short'); }
        $country = $text('country_short');
        $country = preg_match('/^[a-z]{2}$/iD', $country) ? strtoupper($country) : $text('country');
        return array_filter([
            'streetAddress' => $street === '' ? '' : trim($street . ' ' . $number),
            'addressLocality' => $text('city'),
            'addressRegion' => $region,
            'postalCode' => $text('post_code'),
            'addressCountry' => $country,
        ], static fn($value) => $value !== '');
    }
}
