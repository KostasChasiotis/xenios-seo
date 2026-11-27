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
 * Defines and assembles a Schema.org PostalAddress node.
 */
final class PostalAddress extends Schema
{
	public static function slug(): string
	{
		return 'postal_address';
	}

	public static function type(): string
	{
		return 'PostalAddress';
	}

	public static function label(): string
	{
		return __('Postal Address', 'xenios-seo');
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
					key: 'streetAddress',
					label: __('Street Address', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'addressLocality',
					label: __('City', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'addressRegion',
					label: __('Region', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'postalCode',
					label: __('Postal Code', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'addressCountry',
					label: __('Country', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		return [];
	}

	public function assemble(array $data): ?array
	{
		$node = [
			'@type' => self::type(),
		];

		foreach (
			[
				'streetAddress',
				'addressLocality',
				'addressRegion',
				'postalCode',
				'addressCountry',
			] as $key
		) {
			$value = $this->cleanText($data[$key] ?? '');

			if ($value !== '') {
				$node[$key] = $value;
			}
		}

		return count($node) > 1 ? $node : null;
	}
}
