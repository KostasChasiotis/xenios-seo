<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;
use XeniosSEO\Schema\Enums\Currency;
use XeniosSEO\Schema\Enums\ItemAvailability;
use XeniosSEO\Schema\ValueObjects\EnumValue;

/**
 * Defines and assembles a Schema.org Offer node.
 */
final class Offer extends Schema
{
	public static function slug(): string
	{
		return 'offer';
	}

	public static function type(): string
	{
		return 'Offer';
	}

	public static function label(): string
	{
		return __('Offer', 'xenios-seo');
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
					key: 'price',
					label: __('Price', 'xenios-seo'),
					type: FieldValueType::Number,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'priceCurrency',
					label: __('Price Currency', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					enumeration: Currency::class
				),
				new SchemaField(
					key: 'availability',
					label: __('Availability', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary,
					enumeration: ItemAvailability::class
				),
				new SchemaField(
					key: 'url',
					label: __('URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField('validFrom', 'Valid from', FieldValueType::DateTime, Importance::Recommended, Importance::Optional),
				new SchemaField(
					key: 'seller',
					label: __('Seller', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Organization::slug(),
					children: Organization::blueprint()->fields
				),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if (\XeniosSEO\Schema\ValueObjects\SchemaPrice::fromMixed($data['price'] ?? null) === null) {
			$errors[] = 'Offer requires a numeric price.';
		}

		if (\XeniosSEO\Schema\ValueObjects\SchemaCurrency::fromMixed($data['priceCurrency'] ?? null) === null) {
			$errors[] = 'Offer requires priceCurrency.';
		}

		return $errors;
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@type'         => self::type(),
			'price'         => \XeniosSEO\Schema\ValueObjects\SchemaPrice::fromMixed($data['price'])->value(),
			'priceCurrency' => \XeniosSEO\Schema\ValueObjects\SchemaCurrency::fromMixed($data['priceCurrency'])->value(),
		];

		$availability = EnumValue::normalize(ItemAvailability::class, $data['availability'] ?? null);
		if ($availability !== null) {
			$node['availability'] = $availability;
		}
        $validFrom = \XeniosSEO\Schema\ValueObjects\SchemaDateTime::fromMixed($data['validFrom'] ?? null);
        if ($validFrom !== null) { $node['validFrom'] = $validFrom->value(); }
		$url = $this->cleanText($data['url'] ?? '');
		if ($url !== '') {
			$node['url'] = $url;
		}

		if (! empty($data['seller']) && is_array($data['seller'])) {
			$seller = $this->nested(new Organization(), $data['seller']);

			if ($seller !== null) {
				$node['seller'] = $seller;
			}
		}

		return $node;
	}
}
