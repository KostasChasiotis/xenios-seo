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
 * Defines and assembles a Schema.org TouristTrip node.
 */
final class TouristTrip extends Schema
{
	public static function slug(): string
	{
		return 'tourist_trip';
	}

	public static function type(): string
	{
		return 'TouristTrip';
	}

	public static function label(): string
	{
		return __('TouristTrip', 'xenios-seo');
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
					key: 'url',
					label: __('URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'image',
					label: __('Images', 'xenios-seo'),
					type: FieldValueType::ImageList,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'departureTime',
					label: __('Departure Time', 'xenios-seo'),
					type: FieldValueType::Time,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'arrivalTime',
					label: __('Arrival Time', 'xenios-seo'),
					type: FieldValueType::Time,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'offers',
					label: __('Offer', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Optional,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Offer::slug(),
					children: Offer::blueprint()->fields
				),
				new SchemaField(
					key: 'provider',
					label: __('Provider', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Optional,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Organization::slug(),
					children: Organization::blueprint()->fields
				),
				new SchemaField(
					key: 'itinerary',
					label: __('Itinerary', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Optional,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: ItemList::slug(),
					children: ItemList::blueprint()->fields
				),
			]
		);
	}

	public function validate(array $data): array
	{
		return $this->cleanText($data['name'] ?? '') === ''
			? ['TouristTrip requires a name.']
			: [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@context' => 'https://schema.org',
			'@type'    => self::type(),
			'name'     => $this->cleanText($data['name']),
		];

		foreach (['description', 'url', 'departureTime', 'arrivalTime'] as $key) {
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

		if (! empty($data['offers']) && is_array($data['offers'])) {
			$offer = $this->nested(new Offer(), $data['offers']);

			if ($offer !== null) {
				$node['offers'] = $offer;
			}
		}

		if (! empty($data['provider']) && is_array($data['provider'])) {
			$provider = $this->nested(new Organization(), $data['provider']);

			if ($provider !== null) {
				$node['provider'] = $provider;
			}
		}

		if (! empty($data['itinerary']) && is_array($data['itinerary'])) {
			$itinerary = $this->nested(new ItemList(), $data['itinerary']);

			if ($itinerary !== null) {
				$node['itinerary'] = $itinerary;
			}
		}

		return $node;
	}
}
