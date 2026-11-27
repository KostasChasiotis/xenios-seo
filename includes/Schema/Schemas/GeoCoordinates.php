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
 * Defines and assembles a Schema.org GeoCoordinates node.
 */
final class GeoCoordinates extends Schema
{
	public static function slug(): string
	{
		return 'geo_coordinates';
	}

	public static function type(): string
	{
		return 'GeoCoordinates';
	}

	public static function label(): string
	{
		return __('Geo Coordinates', 'xenios-seo');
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
					key: 'latitude',
					label: __('Latitude', 'xenios-seo'),
					type: FieldValueType::Number,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'longitude',
					label: __('Longitude', 'xenios-seo'),
					type: FieldValueType::Number,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if (! is_numeric($data['latitude'] ?? null) || abs((float) $data['latitude']) > 90) {
			$errors[] = 'GeoCoordinates requires latitude.';
		}

		if (! is_numeric($data['longitude'] ?? null) || abs((float) $data['longitude']) > 180) {
			$errors[] = 'GeoCoordinates requires longitude.';
		}

		return $errors;
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		return [
			'@type' => self::type(),
			'latitude' => (float) $data['latitude'],
			'longitude' => (float) $data['longitude'],
		];
	}
}
