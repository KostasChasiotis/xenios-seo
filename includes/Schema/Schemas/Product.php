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
 * Defines and assembles a Schema.org Product node.
 */
final class Product extends Schema
{
	public static function slug(): string
	{
		return 'product';
	}

	public static function type(): string
	{
		return 'Product';
	}

	public static function label(): string
	{
		return __('Product', 'xenios-seo');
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
					google: Importance::Required,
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
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'brand',
					label: __('Brand', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary,
					schema: Brand::slug(),
					children: Brand::blueprint()->fields
				),
				new SchemaField(
					key: 'offers',
					label: __('Offer', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Offer::slug(),
					children: Offer::blueprint()->fields
				),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if ($this->cleanText($data['name'] ?? '') === '') {
			$errors[] = 'Product requires a name.';
		}

		if (empty($data['offers']) || ! is_array($data['offers'])) {
			$errors[] = 'Product requires offers.';
		} else {
			foreach ((new Offer())->validate($data['offers']) as $error) {
				$errors[] = 'Offer: ' . $error;
			}
		}

		return $errors;
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$offer = $this->nested(new Offer(), $data['offers']);

		if ($offer === null) {
			return null;
		}

		$node = [
			'@context' => 'https://schema.org',
			'@type'    => self::type(),
			'name'     => $this->cleanText($data['name']),
			'offers'   => $offer,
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

		if (! empty($data['brand']) && is_array($data['brand'])) {
			$brand = $this->nested(new Brand(), $data['brand']);

			if ($brand !== null) {
				$node['brand'] = $brand;
			}
		}

		return $node;
	}
}
