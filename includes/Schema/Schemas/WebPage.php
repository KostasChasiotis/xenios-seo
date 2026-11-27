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
 * Defines and assembles a Schema.org WebPage reference node.
 */
final class WebPage extends Schema
{
	public static function slug(): string
	{
		return 'web_page';
	}

	public static function type(): string
	{
		return 'WebPage';
	}

	public static function label(): string
	{
		return __('WebPage', 'xenios-seo');
	}

	public static function isAdminSelectable(): bool
	{
		return true;
	}

	public static function blueprint(): SchemaBlueprint
	{
		return new SchemaBlueprint(
			slug: self::slug(),
			type: self::type(),
			label: self::label(),
			adminSelectable: true,
			fields: [
                new SchemaField('name', 'Name', FieldValueType::Text, Importance::Recommended, Importance::Recommended),
                new SchemaField('description', 'Description', FieldValueType::Text, Importance::Optional, Importance::Optional),
                new SchemaField('url', 'URL', FieldValueType::Url, Importance::Recommended, Importance::Recommended),
				new SchemaField(
					key: '@id',
					label: __('Page URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		return $this->cleanText($data['@id'] ?? $data['url'] ?? '') === ''
			? ['WebPage requires @id.']
			: [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@type' => self::type(),
			'@id'   => $this->cleanText($data['@id'] ?? $data['url']),
		];
        foreach (['name', 'description', 'url'] as $key) { if ($this->cleanText($data[$key] ?? '') !== '') { $node[$key] = $this->cleanText($data[$key]); } }
        return $node;
	}
}
