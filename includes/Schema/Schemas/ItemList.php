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
 * Defines and assembles a Schema.org ItemList node.
 */
final class ItemList extends Schema
{
	public static function slug(): string
	{
		return 'item_list';
	}

	public static function type(): string
	{
		return 'ItemList';
	}

	public static function label(): string
	{
		return __('ItemList', 'xenios-seo');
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
					key: 'itemListElement',
					label: __('Items', 'xenios-seo'),
					type: FieldValueType::ObjectList,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: ListItem::slug(),
					loopable: true,
					children: ListItem::blueprint()->fields
				),
			]
		);
	}

	public function validate(array $data): array
	{
		if (empty($data['itemListElement']) || ! is_array($data['itemListElement'])) {
			return ['ItemList requires itemListElement.'];
		}

		return [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$items = [];

		foreach ($data['itemListElement'] as $itemData) {
			if (! is_array($itemData)) {
				continue;
			}

			$item = $this->nested(new ListItem(), $itemData);

			if ($item !== null) {
				$items[] = $item;
			}
		}

		if ($items === []) {
			return null;
		}

		return [
			'@type' => self::type(),
			'itemListElement' => $items,
		];
	}
}
