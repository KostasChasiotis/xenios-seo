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
 * Defines and assembles a Schema.org TouristAttraction node.
 */
final class TouristAttraction extends Schema
{
	public static function slug(): string
	{
		return 'tourist_attraction';
	}

	public static function type(): string
	{
		return 'TouristAttraction';
	}

	public static function label(): string
	{
		return __('TouristAttraction', 'xenios-seo');
	}

	public static function blueprint(): SchemaBlueprint
	{
		return new SchemaBlueprint(
			slug: self::slug(),
			type: self::type(),
			label: self::label(),
			adminSelectable: true,
			fields: [
				new SchemaField(
					key: 'name',
					label: __('Name', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'description',
					label: __('Description', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'image',
					label: __('Images', 'xenios-seo'),
					type: FieldValueType::ImageList,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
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
					key: 'address',
					label: __('Address', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: PostalAddress::slug(),
					children: PostalAddress::blueprint()->fields
				),
				new SchemaField(
					key: 'geo',
					label: __('Geo Coordinates', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: GeoCoordinates::slug(),
					children: GeoCoordinates::blueprint()->fields
				),
			]
		);
	}

	public function validate(array $data): array
	{
		return $this->cleanText($data['name'] ?? '') === ''
			? ['TouristAttraction requires a name.']
			: [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@context' => 'https://schema.org',
			'@type' => self::type(),
			'name' => $this->cleanText($data['name']),
		];

		foreach (['description', 'url'] as $key) {
			$value = $this->cleanText($data[$key] ?? '');

			if ($value !== '') {
				$node[$key] = $value;
			}
		}

		if (! empty($data['image'])) {
			$images = is_array($data['image']) ? array_values(array_filter($data['image'])) : [$data['image']];
			$images = array_values(array_filter(array_map([$this, 'cleanText'], $images)));

			if ($images !== []) {
				$node['image'] = $images;
			}
		}

		if (! empty($data['address']) && is_array($data['address'])) {
			$address = $this->nested(new PostalAddress(), $data['address']);

			if ($address !== null) {
				$node['address'] = $address;
			}
		}

		if (! empty($data['geo']) && is_array($data['geo'])) {
			$geo = $this->nested(new GeoCoordinates(), $data['geo']);

			if ($geo !== null) {
				$node['geo'] = $geo;
			}
		}

		return $node;
	}
}
