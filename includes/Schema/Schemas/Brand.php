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
 * Defines and assembles a Schema.org Brand node.
 */
final class Brand extends Schema
{
	public static function slug(): string
	{
		return 'brand';
	}

	public static function type(): string
	{
		return 'Brand';
	}

	public static function label(): string
	{
		return __('Brand', 'xenios-seo');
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
					key: 'name',
					label: __('Name', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'logo',
					label: __('Logo', 'xenios-seo'),
					type: FieldValueType::Image,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Secondary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		return $this->cleanText($data['name'] ?? '') === ''
			? ['Brand requires a name.']
			: [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@type' => self::type(),
			'name'  => $this->cleanText($data['name']),
		];

		$logo = $this->cleanText($data['logo'] ?? '');

		if ($logo !== '') {
			$node['logo'] = $logo;
		}

		return $node;
	}
}
